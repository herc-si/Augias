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

namespace Augias\McpBundle\Tests\Documentation;

use Augias\McpBundle\Documentation\DocumentationPages;
use Augias\McpBundle\Documentation\DocumentationSearch;
use Augias\McpBundle\Documentation\DocumentationSection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use function array_filter;
use function array_map;
use function implode;
use function str_contains;

/**
 * What people ask, and the page that answers, on the documentation itself:
 * a page rewritten so that it is no longer found fails here.
 */
#[CoversClass(DocumentationSearch::class)]
final class DocumentationSearchTest extends TestCase
{
    private static ?DocumentationSearch $search = null;

    #[DataProvider('questions')]
    public function testThePageThatAnswersIsFound(string $question, string $page, string $language = 'fr'): void
    {
        $urls = array_map(static fn (DocumentationSection $s): string => $s->url, $this->search()->search($question, $language));

        self::assertNotSame([], array_filter($urls, static fn (string $url): bool => str_contains($url, $page)), $question . ' => ' . implode(', ', $urls));
    }

    /**
     * @return iterable<array{0: string, 1: string, 2?: string}>
     */
    public static function questions(): iterable
    {
        yield ['annuler une facture émise', 'credit-notes'];
        yield ['avoir partiel', 'credit-notes'];
        yield ['rembourser un client', 'credit-notes'];
        yield ['supprimer un client', 'managing-clients'];
        yield ['ajouter un fournisseur', 'supplier-invoices'];
        yield ['avoir fournisseur', 'supplier-invoices'];
        yield ['saisir un achat', 'supplier-invoices'];
        yield ['facture d\'acompte', 'deposit-invoices'];
        yield ['relance automatique impayé', 'payment-reminders'];
        yield ['changer mon IBAN', 'bank-details'];
        yield ['changer le logo sur les factures', 'customising-documents'];
        yield ['inviter mon comptable', 'team-and-roles'];
        yield ['numérotation des factures', 'numbering'];
        yield ['reprendre ma numérotation', 'numbering'];
        yield ['changer d\'abonnement', 'subscription'];
        yield ['résilier mon abonnement', 'subscription'];
        yield ['facturation électronique activer', 'electronic-invoicing'];
        yield ['e-reporting particuliers', 'e-reporting'];
        yield ['exporter mes données', 'exporting-data'];
        yield ['fichier FEC', 'fec'];
        yield ['importer un relevé bancaire', 'importing-bank-statements'];
        yield ['double authentification', 'two-factor'];
        yield ['installer sur mon téléphone', 'installing-on-your-phone'];
        yield ['payer en ligne par carte', 'online-payments'];
        yield ['facture récurrente mensuelle', 'recurring-invoices'];
        yield ['transformer un devis en facture', 'following-up-a-quote'];
        yield ['taux de TVA par défaut', 'tax'];
        yield ['franchise de TVA', 'accounting'];
        yield ['débours refacturer frais', 'disbursements'];
        yield ['enregistrer un paiement reçu', 'recording-a-payment'];
        yield ['clôturer une période', 'closing-a-period'];
        yield ['supprimer mon entreprise', 'deleting-a-company'];
        yield ['connecter Claude MCP', 'mcp-server'];
        yield ['importer des clients CSV', 'import-clients'];
        yield ['conditions de paiement par défaut', 'default-terms'];
        yield ['contacter le support', 'asking-for-help'];
        yield ['cancel an issued invoice', 'credit-notes', 'en'];
        yield ['automatic payment reminder', 'payment-reminders', 'en'];
    }

    #[DataProvider('offTopic')]
    public function testAQuestionAboutSomethingElseFindsNothing(string $question): void
    {
        self::assertSame([], $this->search()->search($question));
    }

    /**
     * @return iterable<array{string}>
     */
    public static function offTopic(): iterable
    {
        yield ['capitale de l\'Australie'];
        yield ['recette tarte aux pommes'];
        yield ['météo demain Lyon'];
        yield ['meilleur film de l\'année'];
        yield ['horaires du train'];
        // Nothing but words that say nothing.
        yield ['comment faire pour'];
        yield [''];
    }

    private function search(): DocumentationSearch
    {
        return self::$search ??= new DocumentationSearch(new DocumentationPages(__DIR__ . '/../../../../docs'));
    }
}
