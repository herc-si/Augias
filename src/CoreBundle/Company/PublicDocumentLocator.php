<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\CoreBundle\Company;

use Augias\InvoiceBundle\Entity\Invoice;
use Augias\QuoteBundle\Entity\Quote;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Ulid;
use function assert;

/**
 * Finds the document behind a client's link (/view/quote/{uuid},
 * /view/invoice/{uuid}, its answer, payment and attachments).
 *
 * The uuid is the credential, whichever company the browser's session has
 * open: under that company's filter, another company's document would look
 * missing, and the link answered a 404 to anyone signed in elsewhere. Once
 * found, the document's company becomes the active one, since everything the
 * page reads next (its users, settings, lines) belongs to it.
 *
 * @see \Augias\CoreBundle\Tests\Functional\DocumentActivityTest
 */
final readonly class PublicDocumentLocator
{
    public function __construct(
        private ManagerRegistry $registry,
        private CompanySelector $companySelector,
    ) {
    }

    /**
     * @template T of Invoice|Quote
     *
     * @param class-string<T> $class
     * @return T|null
     */
    public function find(string $class, string $uuid): Invoice | Quote | null
    {
        $em = $this->registry->getManagerForClass($class);
        assert($em instanceof EntityManagerInterface);

        $active = $this->companySelector->getCompany();
        $filters = $em->getFilters();

        if ($filters->isEnabled('company')) {
            $filters->disable('company');
        }

        $document = $em->getRepository($class)->findOneBy(['uuid' => $uuid]);

        // Re-enabling a filter builds a fresh one without its parameter, so a
        // company is selected again instead: the document's, or the one the
        // session had when there is no such document.
        if ($document instanceof $class) {
            $this->companySelector->switchCompany($document->getCompany()->getId());

            return $document;
        }

        if ($active instanceof Ulid) {
            $this->companySelector->switchCompany($active);
        }

        return null;
    }
}
