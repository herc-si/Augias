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

namespace Augias\AccountingBundle\Menu;

use Augias\AccountingBundle\Model\AccountingProfile;
use Augias\AccountingBundle\Regime\RegimeRegistry;
use Augias\AccountingBundle\Service\AccountingProfileProvider;
use Augias\AccountingBundle\Service\CompanyBooks;
use Augias\AccountingBundle\Service\CurrentCompany;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Enum\Menu\MenuPriority;
use Augias\CoreBundle\Icon;
use Augias\CoreBundle\Menu\SidebarSection;
use Knp\Menu\ItemInterface;
use SolidWorx\Platform\PlatformBundle\Attributes\Menu\MenuBuilder;

/**
 * Accounting in the sidebar: the books themselves, not a door to them.
 *
 * It used to be one entry leading to the accounting home page, from which the
 * book, and then the form, were two more clicks away. The daily act of a
 * micro-entrepreneur — writing down the payment that just arrived — was
 * therefore the least reachable thing in the application, and it was called
 * "new entry", which is the word of whoever keeps books for a living.
 *
 * The books a company actually keeps are decided by its regime, so they are
 * asked for rather than listed: a micro-entrepreneur selling services keeps a
 * livre des recettes and nothing else, and a purchase register in their menu
 * would be an invitation to keep a book the law does not ask of them.
 *
 * Before a regime is chosen there are no books to list: the section holds the
 * page that asks for one, and e-reporting, which runs regardless.
 */
final readonly class AccountingMenu
{
    public function __construct(
        private CurrentCompany $currentCompany,
        private AccountingProfileProvider $profileProvider,
        private CompanyBooks $books,
        private RegimeRegistry $regimes,
    ) {
    }

    #[MenuBuilder(name: 'sidebar', priority: MenuPriority::PRIORITY_ACCOUNTING->value)]
    public function sidebar(ItemInterface $menu): void
    {
        $profile = $this->profile();
        $books = $profile instanceof AccountingProfile ? $this->books->all($profile) : [];

        $section = SidebarSection::Management->in($menu)->addChild(
            'accounting.menu.main',
            [
                'extras' => ['icon' => Icon::ACCOUNTING],
            ],
        );

        $section->addChild(
            'accounting.menu.overview',
            [
                'route' => '_accounting_index',
                'extras' => ['icon' => 'chart-line'],
            ],
        );

        // Without a regime there are no books to list, but e-reporting does
        // not wait for one: sales to private individuals are declared anyway.
        if ($books === [] || ! $profile instanceof AccountingProfile) {
            self::ereporting($section);

            return;
        }

        foreach ($books as $book) {
            $section->addChild(
                $book->translationKey(),
                [
                    'label' => $this->books->labelKey($profile, $book),
                    'route' => '_accounting_book',
                    'routeParameters' => ['book' => $book->value],
                    'extras' => ['icon' => 'book'],
                ],
            );
        }

        $section->addChild(
            'accounting.menu.bank',
            [
                'route' => '_accounting_bank',
                'extras' => ['icon' => 'building-bank'],
            ],
        );

        if ($this->books->filesForm2035($profile)) {
            $section->addChild(
                'accounting.menu.form_2035',
                [
                    'route' => '_accounting_form_2035',
                    'extras' => ['icon' => 'file-text'],
                ],
            );
        }

        // Nothing to declare from these books: neither VAT, nor contributions
        // on turnover.
        if ($this->regimes->declares($profile)) {
            $section->addChild(
                'accounting.menu.declarations',
                [
                    'route' => '_accounting_declarations',
                    'extras' => ['icon' => 'file-text', 'owns' => ['_accounting_declaration_view']],
                ],
            );
        }

        self::ereporting($section);
    }

    /**
     * A declaration too: what the platform sends the tax administration of
     * the sales to private individuals.
     */
    private static function ereporting(ItemInterface $section): void
    {
        $section->addChild(
            'accounting.menu.ereporting',
            [
                'route' => '_einvoicing_ereporting',
                'extras' => ['icon' => 'file-report'],
            ],
        );
    }

    private function profile(): ?AccountingProfile
    {
        $company = $this->currentCompany->get();

        return $company instanceof Company ? $this->profileProvider->forCompany($company) : null;
    }
}
