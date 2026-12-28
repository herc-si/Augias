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

namespace Augias\ClientBundle\Twig\Components;

use Augias\ClientBundle\Entity\Address;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Entity\Contact;
use Augias\ClientBundle\Form\Type\ClientType;
use Augias\ClientBundle\Registry\CompanyRegistry;
use Augias\ClientBundle\Registry\RegistryCompany;
use Augias\CoreBundle\Enum\CustomFieldTarget;
use Augias\CoreBundle\Service\CustomField\CustomFieldFormWriter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\LiveCollectionTrait;
use Symfony\UX\TwigComponent\Attribute\PostMount;
use function array_any;
use function array_filter;

/**
 * @see \Augias\ClientBundle\Tests\Twig\Components\ClientFormTest
 */
#[AsLiveComponent]
class ClientForm extends AbstractController
{
    use DefaultActionTrait;
    use LiveCollectionTrait;

    #[LiveProp(fieldName: 'formData')]
    public ?Client $client = null;

    /**
     * Whether the record being added is a supplier only, to title the page.
     * Kept from the first display on: a record not saved yet does not survive
     * a new render, and the page then turned into "Add a client" (26/12/2026).
     */
    #[LiveProp]
    public bool $addingASupplier = false;

    /**
     * What is typed in the register search: a name, a SIREN or a SIRET.
     */
    #[LiveProp(writable: true, onUpdated: 'forgetTheMiss')]
    public string $registryQuery = '';

    /** The company picked could not be read from the register. */
    #[LiveProp]
    public bool $registryMissed = false;

    /** A new search: the company that was missed is no longer in view. */
    public function forgetTheMiss(): void
    {
        $this->registryMissed = false;
    }

    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly CustomFieldFormWriter $customFieldFormWriter,
        private readonly CompanyRegistry $registry,
    ) {
    }

    /**
     * Whether an existing record is being edited. Not "has an id": a new
     * record is handed its ULID on construction, and the supplier add page
     * passes one in already marked as a supplier.
     */
    public function isEditing(): bool
    {
        return $this->client instanceof Client && $this->manager->contains($this->client);
    }

    #[PostMount]
    public function rememberASupplier(): void
    {
        $this->addingASupplier = ! $this->isEditing() && $this->client instanceof Client && $this->client->isSupplier() && ! $this->client->isClient();
    }

    /**
     * The companies of the French register matching the search.
     *
     * @return list<RegistryCompany>
     */
    public function getRegistryResults(): array
    {
        return $this->registry->search($this->registryQuery);
    }

    /**
     * Fills in the client from the register: its name, SIREN, SIRET (the
     * head office's), VAT number and head office address, as far as the
     * register gives them. What was typed in the other fields stays.
     */
    #[LiveAction]
    public function fillFromRegistry(#[LiveArg] string $siren, #[LiveArg] string $siret = ''): void
    {
        // An establishment picked by its SIRET: that one, not the head office.
        $company = $siret !== '' ? $this->registry->findEstablishment($siret) : $this->registry->find($siren);

        // Not read: said, with the list left to pick again. It used to close
        // the list and fill nothing in, unsaid (app-test, 02/12/2026).
        if (! $company instanceof RegistryCompany) {
            $this->registryMissed = true;

            return;
        }

        $this->registryQuery = '';
        $this->registryMissed = false;

        $this->formValues['isCompany'] = '1';
        // An entrepreneur not listed by name keeps the name typed.
        if ($company->name !== null) {
            $this->formValues['name'] = $company->name;
        }
        $this->formValues['siren'] = $company->siren;
        $this->formValues['siret'] = $company->siret ?? '';
        $this->formValues['vatNumber'] = $company->vatNumber();

        $addresses = is_array($this->formValues['addresses'] ?? null) ? $this->formValues['addresses'] : [];
        $key = array_key_first($addresses) ?? 0;
        $address = is_array($addresses[$key] ?? null) ? $addresses[$key] : [];
        $addresses[$key] = array_merge($address, [
            'street1' => $company->street1 ?? '',
            'street2' => $company->street2 ?? '',
            'zip' => $company->zip ?? '',
            'city' => $company->city ?? '',
            'country' => 'FR',
        ]);
        $this->formValues['addresses'] = $addresses;
    }

    /**
     * @return FormInterface<mixed>
     */
    protected function instantiateForm(): FormInterface
    {
        return $this->createForm(
            ClientType::class,
            $this->client ?? new Client()
                ->addContact(new Contact())
                ->addAddress(new Address()),
            ['validation_groups' => ['Default', 'form']]
        );
    }

    /**
     * The page opens with a contact to fill in. A supplier may have none, a
     * shop for one: left wholly blank, it is not a contact missing its e-mail.
     */
    private function dropBlankContactsOfASupplier(): void
    {
        $contacts = $this->formValues['contacts'] ?? null;

        if (! is_array($contacts) || ! (bool) ($this->formValues['isSupplier'] ?? false) || (bool) ($this->formValues['isClient'] ?? false)) {
            return;
        }

        $this->formValues['contacts'] = array_filter($contacts, $this->isFilledIn(...));
    }

    private function isFilledIn(mixed $value): bool
    {
        return is_array($value) ? array_any($value, $this->isFilledIn(...)) : trim((string) $value) !== '';
    }

    #[LiveAction]
    public function save(): RedirectResponse | null
    {
        $this->dropBlankContactsOfASupplier();
        $this->submitForm();

        if (! $this->getForm()->isValid()) {
            return null;
        }

        /** @var Client $client */
        $client = $this->getForm()->getData();
        foreach ($client->getAddresses() as $address) {
            if ($address->isEmpty()) {
                $client->removeAddress($address);
            }
        }

        $this->manager->persist($client);
        $this->manager->flush();

        $form = $this->getForm();

        if ($form->has('customFields')) {
            $this->customFieldFormWriter->write(
                $form->get('customFields'),
                CustomFieldTarget::CLIENT,
                $client->getId(),
                $client,
            );
        }

        foreach ($form->get('contacts') as $contactForm) {
            if ($contactForm->has('customFields')) {
                /** @var Contact $contact */
                $contact = $contactForm->getData();
                $this->customFieldFormWriter->write(
                    $contactForm->get('customFields'),
                    CustomFieldTarget::CONTACT,
                    $contact->getId(),
                    $contact,
                );
            }
        }

        $this->manager->flush();

        $this->addFlash('success', $client->isClient() ? 'client.create.success' : 'client.create.success_supplier');
        return $this->redirectToRoute('_clients_view', [
            'id' => $client->getId(),
        ]);
    }
}
