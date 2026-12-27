<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\AccountingBundle\Twig;

use Augias\AccountingBundle\Enum\LedgerBook;
use Augias\AccountingBundle\Service\AccountingProfileProvider;
use Augias\AccountingBundle\Service\CompanyBooks;
use Twig\Attribute\AsTwigFunction;

/**
 * The name of a book, and of writing in it, as the open company calls them.
 */
final readonly class LedgerBookExtension
{
    public function __construct(
        private AccountingProfileProvider $profileProvider,
        private CompanyBooks $books,
    ) {
    }

    #[AsTwigFunction('ledger_book_label')]
    public function label(LedgerBook $book): string
    {
        return $this->books->labelKey($this->profileProvider->forCompany(), $book);
    }

    #[AsTwigFunction('ledger_book_add_label')]
    public function addLabel(LedgerBook $book): string
    {
        return $this->books->addLabelKey($this->profileProvider->forCompany(), $book);
    }
}
