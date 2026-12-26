<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\McpBundle\Mcp\Tool;

use Augias\ClientBundle\Entity\Address;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Entity\Contact;
use Augias\ClientBundle\Repository\ClientRepository;
use Augias\ClientBundle\Validator\Constraints\WithinPlanClientLimit;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Exception\DocumentMustBeKept;
use Augias\CoreBundle\Repository\CompanyRepository;
use Augias\McpBundle\Mcp\Attribute\McpScopeRequired;
use Augias\McpBundle\Mcp\McpScopeGuard;
use Augias\McpBundle\Security\McpScope;
use Augias\TaxBundle\Entity\Tax;
use BackedEnum;
use Doctrine\ORM\EntityManagerInterface;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Exception\ToolCallException;
use ReflectionClass;
use ReflectionNamedType;
use Symfony\Component\PropertyAccess\Exception\InvalidTypeException;
use Symfony\Component\PropertyAccess\Exception\NoSuchPropertyException;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Generic create / update / delete tools for safe, flat business resources.
 * Complex resources (invoice, quote, payment) use dedicated tools that route
 * through the existing managers and workflows.
 *
 * Company is always set server-side from the active company; any client-supplied
 * "company" field is ignored.
 */
final readonly class ResourceWriteTools
{
    /**
     * @var array<string, class-string>
     */
    private const array CREATABLE = [
        'client' => Client::class,
        'contact' => Contact::class,
        'tax' => Tax::class,
    ];

    /**
     * @var array<string, class-string>
     */
    private const array UPDATABLE = [
        'client' => Client::class,
        'contact' => Contact::class,
        'tax' => Tax::class,
    ];

    /**
     * @var array<string, class-string>
     */
    private const array DELETABLE = [
        'client' => Client::class,
        'contact' => Contact::class,
        'tax' => Tax::class,
    ];

    /**
     * Allowlist of settable fields per resource. Anything outside this list
     * is rejected — AI agents cannot reach framework fields like setCreatedBy,
     * timestamp traits, or any future audit field by guessing setter names.
     *
     * @var array<string, list<string>>
     */
    private const array SETTABLE_FIELDS = [
        // A business client has a SIRET; an individual is said with is_company false.
        Client::class => ['name', 'website', 'status', 'currency_code', 'is_company', 'is_client', 'is_supplier', 'siret', 'siren', 'vat_number'],
        Contact::class => ['first_name', 'last_name', 'email'],
        Tax::class => ['name', 'rate', 'type'],
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ValidatorInterface $validator,
        private EntityNormalizer $normalizer,
        private CompanySelector $companySelector,
        private CompanyRepository $companyRepository,
        private McpScopeGuard $scopeGuard,
        private PropertyAccessorInterface $propertyAccessor,
        private PlanLimits $planLimits,
        private ClientRepository $clientRepository,
    ) {
    }

    /**
     * Create a new record of a safe, flat business resource.
     *
     * Supported: client, contact, tax.
     *
     * @param string               $resource Resource name (client, contact, tax)
     * @param array<string, mixed> $data     Field values. "company" is always ignored; the token's bound company is used.
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'create_resource', description: 'Create a client, contact or tax: data is an object of fields. Client: name, currency_code, is_company, is_client, is_supplier (a supplier is a client record with is_supplier true), siret, siren, vat_number, website, status, address {street1, street2, zip, city, country}. A business client needs a siret.')]
    #[McpScopeRequired(McpScope::Write)]
    public function createResource(string $resource, #[Schema(type: 'object', additionalProperties: true)] array $data): array
    {
        $this->scopeGuard->require(McpScope::Write);
        $class = $this->resolveCreatable($resource);

        $company = $this->requireActiveCompany();

        $entity = $this->hydrateNew($class, $data, $company);
        $this->assertValid($entity);

        $this->entityManager->persist($entity);
        $this->entityManager->flush();

        return $this->normalizer->normalize($entity);
    }

    /**
     * Why creating this record would fail, if it would, without creating
     * it: the assistant asks before showing the person a change to confirm,
     * so that they do not confirm one that is then refused (Rémi,
     * 26/11/2026: a client confirmed three times).
     *
     * @param array<string, mixed> $data
     */
    public function creationProblem(string $resource, array $data): ?string
    {
        try {
            $entity = $this->hydrateNew($this->resolveCreatable($resource), $data, $this->requireActiveCompany());
        } catch (ToolCallException $e) {
            return $e->getMessage();
        }

        try {
            $this->assertValid($entity);
        } catch (ToolCallException $e) {
            return $e->getMessage();
        } finally {
            // A contact is added to its client, which would save it on the next flush.
            if ($entity instanceof Contact) {
                $entity->getClient()?->removeContact($entity);
            }
        }

        return null;
    }

    /**
     * The client these fields describe, not saved: to check the document
     * made with it before either is.
     *
     * @param array<string, mixed> $data
     */
    public function unsavedClient(array $data): Client
    {
        return $this->buildClient($data, $this->requireActiveCompany());
    }

    /**
     * Update scalar fields on an existing record. "company" cannot be changed.
     *
     * @param string               $resource Resource name (client, contact, tax)
     * @param string               $id       ULID of the record
     * @param array<string, mixed> $data     Partial field values (only provided fields are changed)
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'update_resource', description: 'Update fields of a client, contact or tax: data is an object of the fields to change (client: name, currency_code, is_company, is_client, is_supplier, siret, siren, vat_number, website, status).')]
    #[McpScopeRequired(McpScope::Write)]
    public function updateResource(string $resource, string $id, #[Schema(type: 'object', additionalProperties: true)] array $data): array
    {
        $this->scopeGuard->require(McpScope::Write);
        $class = $this->resolveUpdatable($resource);

        $ulid = UlidParser::parse($id);
        $entity = $this->entityManager->getRepository($class)->find($ulid);

        if ($entity === null) {
            throw new ToolCallException(sprintf('%s with id %s not found.', $resource, $id));
        }

        $this->applyFields($entity, $data);

        $errors = $this->validator->validate($entity);

        if (\count($errors) > 0) {
            $messages = [];

            foreach ($errors as $error) {
                $messages[] = sprintf('%s: %s', $error->getPropertyPath(), $error->getMessage());
            }

            throw new ToolCallException(sprintf('Validation failed: %s', implode('; ', $messages)));
        }

        $this->entityManager->flush();

        return $this->normalizer->normalize($entity);
    }

    /**
     * Delete a record.
     *
     * @param string $resource Resource name (client, contact, tax)
     * @param string $id       ULID of the record
     *
     * @return array{deleted: bool, resource: string, id: string}
     */
    #[McpTool(name: 'delete_resource', description: 'Delete a record (client, contact, tax) belonging to the active company.')]
    #[McpScopeRequired(McpScope::Write)]
    public function deleteResource(string $resource, string $id): array
    {
        $this->scopeGuard->require(McpScope::Write);
        $class = $this->resolveDeletable($resource);

        $ulid = UlidParser::parse($id);
        $entity = $this->entityManager->getRepository($class)->find($ulid);

        if ($entity === null) {
            throw new ToolCallException(sprintf('%s with id %s not found.', $resource, $id));
        }

        // A client that was sent invoices takes them with it, and issued
        // invoices are kept: the assistant is told why, rather than handed a
        // server error.
        try {
            $this->entityManager->remove($entity);
            $this->entityManager->flush();
        } catch (DocumentMustBeKept $refusal) {
            throw new ToolCallException($refusal->getMessage(), previous: $refusal);
        }

        return [
            'deleted' => true,
            'resource' => $resource,
            'id' => $id,
        ];
    }

    /**
     * Why the built-in assistant does not delete this client or supplier, if
     * it does not: one with any document stays, even where delete_resource
     * would take its drafts away with it (Rémi, 17/12/2026).
     */
    public function clientDeletionProblem(string $id): ?string
    {
        try {
            $client = $this->entityManager->getRepository(Client::class)->find(UlidParser::parse($id));
        } catch (ToolCallException $e) {
            return $e->getMessage();
        }

        if (! $client instanceof Client) {
            return sprintf('client with id %s not found.', $id);
        }

        return $this->clientRepository->hasDocuments($client)
            ? sprintf('"%s" has documents (a quote, invoice, credit note, purchase, payment or credit, drafts and archived ones included), so the assistant does not delete it. It can be archived in Augias, from the list of clients.', $client->getName())
            : null;
    }

    private function assertValid(object $entity): void
    {
        $errors = $this->validator->validate($entity);

        if (\count($errors) > 0) {
            $messages = [];

            foreach ($errors as $error) {
                // Nothing to put right in the fields: the plan takes no more clients.
                if ($error->getConstraint() instanceof WithinPlanClientLimit) {
                    throw new ToolCallException($error->getMessage() . $this->planLimits->seePlans());
                }

                $messages[] = sprintf('%s: %s', $error->getPropertyPath(), $error->getMessage());
            }

            throw new ToolCallException(sprintf('Validation failed: %s', implode('; ', $messages)));
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function hydrateNew(string $class, array $data, Company $company): object
    {
        return match ($class) {
            Client::class => $this->buildClient($data, $company),
            Contact::class => $this->buildContact($data, $company),
            Tax::class => $this->buildTax($data, $company),
            default => throw new ToolCallException(sprintf('Cannot create resource of class %s.', $class)),
        };
    }

    /**
     * @param array<string, mixed> $data
     */
    private function buildClient(array $data, Company $company): Client
    {
        $client = new Client();
        $client->setCompany($company);

        // Its address in the same change: one confirmation for a company
        // found in the register, not two (Rémi, 27/11/2026).
        $address = $data['address'] ?? null;
        unset($data['address']);

        $this->applyFields($client, $data);

        if ($address !== null) {
            $client->addAddress($this->address($address));
        }

        return $client;
    }

    private function address(mixed $fields): Address
    {
        if (! \is_array($fields)) {
            throw new ToolCallException('address must be an object: street1, street2, zip, city, country.');
        }

        $address = new Address();

        foreach ($fields as $field => $value) {
            if ($value !== null && ! \is_string($value)) {
                throw new ToolCallException(sprintf('address.%s must be a string.', (string) $field));
            }

            $value = $value === null || trim($value) === '' ? null : trim($value);

            match ($field) {
                'street1' => $address->setStreet1($value),
                'street2' => $address->setStreet2($value),
                'zip' => $address->setZip($value),
                'city' => $address->setCity($value),
                'country' => $address->setCountry($value === null ? null : strtoupper($value)),
                default => throw new ToolCallException(sprintf('Unknown address field "%s". Accepted: street1, street2, zip, city, country.', (string) $field)),
            };
        }

        $address->setCountry($address->getCountry() ?? 'FR');

        if (preg_match('/^[A-Z]{2}$/', (string) $address->getCountry()) !== 1) {
            throw new ToolCallException('address.country must be an ISO 3166-1 alpha-2 code, such as FR or BE.');
        }

        return $address;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function buildContact(array $data, Company $company): Contact
    {
        $contact = new Contact();
        $contact->setCompany($company);

        $clientId = $data['client_id'] ?? null;

        if (! \is_string($clientId) || $clientId === '') {
            throw new ToolCallException('Contact requires a "client_id".');
        }

        $client = $this->entityManager->getRepository(Client::class)->find(UlidParser::parse($clientId, 'client_id'));

        if (! $client instanceof Client) {
            throw new ToolCallException(sprintf('Client %s not found.', $clientId));
        }

        $contact->setClient($client);
        $client->addContact($contact);

        unset($data['client_id'], $data['client']);

        $this->applyFields($contact, $data);

        return $contact;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function buildTax(array $data, Company $company): Tax
    {
        $tax = new Tax();
        $tax->setCompany($company);

        $this->applyFields($tax, $data);

        return $tax;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function applyFields(object $entity, array $data): void
    {
        // Never accept client-supplied company / ID. These are system-managed.
        unset($data['company'], $data['company_id'], $data['id']);

        $allowed = self::SETTABLE_FIELDS[$entity::class] ?? [];

        foreach ($data as $field => $value) {
            if (! \is_string($field)) {
                continue;
            }

            if (! \in_array($field, $allowed, true)) {
                throw new ToolCallException(sprintf(
                    'Field "%s" is not settable on this resource. Allowed fields: %s.',
                    $field,
                    implode(', ', $allowed),
                ));
            }

            $value = $this->coerceFieldValue($entity, $field, $value);

            try {
                // PropertyAccess resolves snake_case -> camelCase property/setter,
                // handles method-style setters, constructor-promoted properties,
                // and public properties uniformly.
                $this->propertyAccessor->setValue($entity, $field, $value);
            } catch (NoSuchPropertyException $exception) {
                throw new ToolCallException(sprintf(
                    'Field "%s" is not settable on this resource: %s',
                    $field,
                    $exception->getMessage(),
                ), $exception->getCode(), $exception);
            } catch (InvalidTypeException $exception) {
                // « "website": null » from the model means none: left out
                // rather than a crash (bench of 26/11/2026).
                if ($value === null) {
                    continue;
                }

                throw new ToolCallException(sprintf(
                    'Field "%s" does not take %s: leave it out, or give a value of the right type.',
                    $field,
                    get_debug_type($value),
                ), 0, $exception);
            }
        }
    }

    /**
     * Coerces string input into BackedEnum values so PropertyAccess can call
     * the typed setter without a TypeError. Other types pass through
     * unchanged — the setter's own signature handles final validation.
     */
    private function coerceFieldValue(object $entity, string $field, mixed $value): mixed
    {
        $camelProperty = lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $field))));

        $reflection = new ReflectionClass($entity);

        if (! $reflection->hasProperty($camelProperty)) {
            return $value;
        }

        $type = $reflection->getProperty($camelProperty)->getType();

        if (! $type instanceof ReflectionNamedType) {
            return $value;
        }

        $typeName = $type->getName();

        if ($value === null && $type->allowsNull()) {
            return null;
        }

        if (enum_exists($typeName) && is_subclass_of($typeName, BackedEnum::class) && \is_string($value)) {
            $enumValue = $typeName::tryFrom($value);

            if ($enumValue === null) {
                throw new ToolCallException(sprintf('Invalid value "%s" for %s.', $value, $typeName));
            }

            return $enumValue;
        }

        return $value;
    }

    private function requireActiveCompany(): Company
    {
        $companyId = $this->companySelector->getCompany();

        if (! $companyId instanceof Ulid) {
            throw new ToolCallException('No active company on this request.');
        }

        $company = $this->companyRepository->find($companyId);

        if (! $company instanceof Company) {
            throw new ToolCallException('Active company not found.');
        }

        return $company;
    }

    /**
     * @return class-string
     */
    private function resolveCreatable(string $resource): string
    {
        if (! isset(self::CREATABLE[$resource])) {
            throw new ToolCallException(sprintf(
                'Resource "%s" cannot be created via create_resource. Supported: %s.',
                $resource,
                implode(', ', array_keys(self::CREATABLE)),
            ));
        }

        return self::CREATABLE[$resource];
    }

    /**
     * @return class-string
     */
    private function resolveUpdatable(string $resource): string
    {
        if (! isset(self::UPDATABLE[$resource])) {
            throw new ToolCallException(sprintf(
                'Resource "%s" cannot be updated via update_resource. Supported: %s.',
                $resource,
                implode(', ', array_keys(self::UPDATABLE)),
            ));
        }

        return self::UPDATABLE[$resource];
    }

    /**
     * @return class-string
     */
    private function resolveDeletable(string $resource): string
    {
        if (! isset(self::DELETABLE[$resource])) {
            throw new ToolCallException(sprintf(
                'Resource "%s" cannot be deleted via delete_resource. Supported: %s.',
                $resource,
                implode(', ', array_keys(self::DELETABLE)),
            ));
        }

        return self::DELETABLE[$resource];
    }
}
