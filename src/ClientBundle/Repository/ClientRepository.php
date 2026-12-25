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

namespace Augias\ClientBundle\Repository;

use Augias\AccountingBundle\Entity\LedgerEntry;
use Augias\BillBundle\Entity\Bill;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Enum\ClientStatus;
use Augias\CoreBundle\Exception\DocumentMustBeKept;
use Augias\CoreBundle\Util\ArrayUtil;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\RecurringInvoice;
use Augias\InvoiceBundle\Enum\CreditNoteStatus;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\PaymentBundle\Entity\Payment;
use Augias\QuoteBundle\Entity\Quote;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Exception;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use function array_filter;
use function array_map;
use function sprintf;

/**
 * @extends EntityRepository<Client>
 */
class ClientRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Client::class);
    }

    /**
     * Private individuals invoiced as customers — who make a VAT-registered
     * company's payment records a cash register unless its books are kept
     * (see \Augias\CoreBundle\Contracts\CashRegisterGateInterface).
     */
    public function countPrivateCustomers(): int
    {
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->where('c.isClient = true')
            ->andWhere('c.isCompany = false')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function getTotalClients(?ClientStatus $status = null): int
    {
        $qb = $this->createQueryBuilder('c');

        $qb->select('COUNT(c.id)')
            // A pure supplier (isClient = false) isn't a real client and shouldn't
            // count towards client-facing stats or the plan's client limit.
            ->where('c.isClient = true');

        if ($status instanceof ClientStatus) {
            $qb->andWhere('c.status = :status')
                ->setParameter('status', $status->value);
        }

        $query = $qb->getQuery();

        try {
            return (int) $query->getSingleScalarResult();
        } catch (NoResultException | NonUniqueResultException) {
            return 0;
        }
    }

    /**
     * Matches an existing client/supplier by one of its tax identifiers'
     * value (e.g. a SIRET from a received electronic invoice), scoped to the
     * given company since tax identifier values aren't globally unique.
     */
    /**
     * Company-scoped on purpose: the incoming-invoice poll runs with the
     * Doctrine company filter disabled so it can walk every company, which
     * means an unscoped lookup here would happily match another tenant's
     * client and attach it as this company's supplier.
     */
    public function findOneByName(Ulid $companyId, string $name): ?Client
    {
        return $this->createQueryBuilder('c')
            ->where('c.company = :companyId')
            ->andWhere('c.name = :name')
            ->setParameter('companyId', $companyId, UlidType::NAME)
            ->setParameter('name', $name)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findOneByTaxIdentifierValue(Ulid $companyId, string $value): ?Client
    {
        $qb = $this->createQueryBuilder('c');

        $qb->join('c.taxIdentifiers', 't')
            ->where('c.company = :companyId')
            ->andWhere('t.value = :value')
            ->setParameter('companyId', $companyId, UlidType::NAME)
            ->setParameter('value', $value)
            ->setMaxResults(1);

        return $qb->getQuery()->getOneOrNullResult();
    }

    /**
     * @return Client[]
     */
    public function getRecentClients(int $limit = 5): array
    {
        $qb = $this->createQueryBuilder('c');

        $qb->select(
            [
                'c.id',
                'c.name',
                'c.created',
                'c.status',
            ]
        )
            ->orderBy('c.created', 'DESC')
            ->setMaxResults($limit);

        return $qb->getQuery()->getArrayResult();
    }

    /**
     * @return string[]
     * @throws Exception
     */
    public function getStatusList(): array
    {
        $qb = $this->createQueryBuilder('c');

        $qb->select('DISTINCT c.status');

        return ArrayUtil::column($qb->getQuery()->getResult(), 'status');
    }

    public function getGridQuery(): QueryBuilder
    {
        $qb = $this->createQueryBuilder('c');

        $qb->select('c');

        return $qb;
    }

    public function getArchivedGridQuery(): QueryBuilder
    {
        $this->getEntityManager()->getFilters()->suspend('archivable');

        $qb = $this->createQueryBuilder('c');

        $qb->select('c')
            ->where('c.archived is not null');

        return $qb;
    }

    /**
     * @param list<int> $ids
     */
    public function archiveClients(array $ids): void
    {
        $em = $this->getEntityManager();

        foreach ($ids as $id) {
            $client = $this->find($id);

            if (! $client instanceof Client) {
                continue;
            }

            $client
                ->setArchived(true)
                ->setStatus(ClientStatus::Archived);

            $em->persist($client);
        }

        $em->flush();
    }

    /**
     * @param list<int> $ids
     */
    public function restoreClients(array $ids): void
    {
        $em = $this->getEntityManager();

        $em->getFilters()->disable('archivable');

        foreach ($ids as $id) {
            $client = $this->find($id);

            if (! $client instanceof Client) {
                continue;
            }

            $client
                ->setArchived(null)
                ->setStatus(ClientStatus::Active);

            $em->persist($client);
        }

        $em->flush();

        $em->getFilters()->enable('archivable');
    }

    /**
     * @param list<string> $ids
     */
    public function deleteClients(array $ids): void
    {
        $em = $this->getEntityManager();

        $em->getFilters()->disable('archivable');

        try {
            $clients = array_filter(array_map($this->find(...), $ids), static fn (mixed $entity): bool => $entity instanceof Client);

            // Every client is checked before any goes: a selection with one
            // that has to stay deletes none of them.
            foreach ($clients as $client) {
                $this->assertHoldsNoIssuedDocument($client);
            }

            foreach ($clients as $client) {
                $em->remove($client);
            }

            $em->flush();
        } finally {
            $em->getFilters()->enable('archivable');
        }
    }

    /**
     * @param list<int> $ids
     */
    public function removeSupplierRole(array $ids): void
    {
        $em = $this->getEntityManager();

        foreach ($ids as $id) {
            $client = $this->find($id);

            if (! $client instanceof Client) {
                continue;
            }

            $client->setIsSupplier(false);
        }

        $em->flush();
    }

    /**
     * A business before an individual of the same name.
     */
    public function findOneByNameIncludingArchived(string $name): ?Client
    {
        return $this->namedIncludingArchived(['name' => $name])[0] ?? null;
    }

    /**
     * What makes a name already used, for the rule on {@see Client}: only a
     * business's name is its own.
     *
     * @param array{name: string|null, isCompany: bool} $criteria
     *
     * @return list<Client>
     */
    public function findBusinessesNamed(array $criteria): array
    {
        return $criteria['isCompany'] ? $this->namedIncludingArchived($criteria) : [];
    }

    /**
     * @param array<string, mixed> $criteria
     *
     * @return list<Client>
     */
    private function namedIncludingArchived(array $criteria): array
    {
        $filters = $this->getEntityManager()->getFilters();
        $archivable = $filters->isEnabled('archivable');

        if ($archivable) {
            $filters->disable('archivable');
        }

        try {
            return $this->findBy($criteria, ['isCompany' => 'DESC']);
        } finally {
            if ($archivable) {
                $filters->enable('archivable');
            }
        }
    }

    public function delete(Client $client): void
    {
        $this->assertHoldsNoIssuedDocument($client);

        $this->getEntityManager()->remove($client);
        $this->getEntityManager()->flush();
    }

    /**
     * Whether anything was ever made with this client or supplier, drafts
     * and archived documents included: a quote, an invoice, a credit note,
     * a payment, a purchase, an entry in the books, a credit.
     */
    public function hasDocuments(Client $client): bool
    {
        if (! $client->getCredit()->getValue()->isZero()) {
            return true;
        }

        $em = $this->getEntityManager();
        $filters = $em->getFilters();
        $archivable = $filters->isEnabled('archivable');

        if ($archivable) {
            $filters->suspend('archivable');
        }

        try {
            foreach ([Invoice::class => 'client', Quote::class => 'client', CreditNote::class => 'client', RecurringInvoice::class => 'client', Payment::class => 'client', Bill::class => 'supplier', LedgerEntry::class => 'counterparty'] as $class => $field) {
                $count = (int) $em->createQuery(sprintf('SELECT COUNT(d.id) FROM %s d WHERE d.%s = :client', $class, $field))
                    ->setParameter('client', $client->getId(), UlidType::NAME)
                    ->getSingleScalarResult();

                if ($count > 0) {
                    return true;
                }
            }
        } finally {
            if ($archivable) {
                $filters->restore('archivable');
            }
        }

        return false;
    }

    /**
     * A client goes with everything it owns, and among that may be invoices
     * and credit notes it was sent — which have to be kept. Such a client is
     * archived instead; the message says so.
     *
     * Archived documents count: archiving hides a document, it does not end
     * the time it is kept for.
     */
    private function assertHoldsNoIssuedDocument(Client $client): void
    {
        $em = $this->getEntityManager();
        $filters = $em->getFilters();
        $archivable = $filters->isEnabled('archivable');

        if ($archivable) {
            $filters->disable('archivable');
        }

        try {
            $invoices = (int) $em->createQuery(sprintf('SELECT COUNT(i.id) FROM %s i WHERE i.client = :client AND i.status NOT IN (:never)', Invoice::class))
                ->setParameter('client', $client->getId(), UlidType::NAME)
                ->setParameter('never', [InvoiceStatus::New->value, InvoiceStatus::Draft->value])
                ->getSingleScalarResult();

            $creditNotes = (int) $em->createQuery(sprintf('SELECT COUNT(c.id) FROM %s c WHERE c.client = :client AND c.status <> :draft', CreditNote::class))
                ->setParameter('client', $client->getId(), UlidType::NAME)
                ->setParameter('draft', CreditNoteStatus::Draft->value)
                ->getSingleScalarResult();
        } finally {
            if ($archivable) {
                $filters->enable('archivable');
            }
        }

        if ($invoices + $creditNotes > 0) {
            throw new DocumentMustBeKept(sprintf('Client %s has issued invoices or credit notes, which must be kept. Archive the client instead.', $client->getName()), 'client.delete.has_issued_documents', ['%name%' => (string) $client->getName()]);
        }
    }
}
