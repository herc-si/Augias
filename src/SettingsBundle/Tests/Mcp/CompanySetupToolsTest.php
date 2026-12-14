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

namespace Augias\SettingsBundle\Tests\Mcp;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\McpBundle\Security\McpOAuthAuthenticator;
use Augias\McpBundle\Security\McpScope;
use Augias\McpBundle\Tests\Functional\SignsInMember;
use Augias\SettingsBundle\Mcp\CompanySetupTools;
use Augias\SettingsBundle\Mcp\SettingsReadTools;
use Augias\SettingsBundle\SystemConfig;
use Augias\UserBundle\Enum\CompanyRole;
use Mcp\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use function array_column;
use function array_combine;

/**
 * « Peux-tu vérifier que ma société est bien paramétrée ? » (14/12/2026):
 * the assistant said the currency of a company in euros was missing, could
 * not say where anything was set, and could change nothing.
 */
#[Group('functional')]
#[CoversClass(CompanySetupTools::class)]
#[CoversClass(SettingsReadTools::class)]
final class CompanySetupToolsTest extends KernelTestCase
{
    use SignsInMember;
    use EnsureApplicationInstalled;

    public function testTheCurrencyIsTheOneTheSettingsHold(): void
    {
        $this->activateScopes([McpScope::Read->value]);
        $currency = self::getContainer()->get(SystemConfig::class)->get(SystemConfig::CURRENCY_CONFIG_PATH);
        self::assertNotEmpty($currency);

        self::assertSame($currency, self::getContainer()->get(SettingsReadTools::class)->getCompanyInfo()['currency']);
    }

    public function testTheCheckSaysWhatIsMissingAndWhereToSetIt(): void
    {
        $this->activateScopes([McpScope::Read->value]);

        $setup = $this->tool()->checkCompanySetup();
        $checks = array_combine(array_column($setup['checks'], 'item'), $setup['checks']);

        self::assertSame(CompanySetupTools::MISSING, $checks['SIRET']['status']);
        self::assertStringEndsWith('/electronic-invoicing/setup', $checks['SIRET']['url']);
        self::assertSame(CompanySetupTools::ADVISED, $checks['IBAN (affiché sur les factures)']['status']);
        self::assertStringContainsString('section=system', $checks['IBAN (affiché sur les factures)']['url']);
        self::assertSame(CompanySetupTools::OK, $checks['Devise']['status']);
        self::assertStringContainsString('missing', $setup['summary']);
    }

    public function testAConfirmedChangeIsWrittenAndSeenByTheCheck(): void
    {
        $this->activateScopes([McpScope::Write->value]);

        $changed = $this->tool()->updateCompanySettings(
            email: 'contact@example.fr',
            address: ['street1' => '3 rue des Lilas', 'zip' => '75011', 'city' => 'Paris'],
            iban: 'fr76 3000 6000 0112 3456 7890 189',
            default_markup: '1,4',
        );

        self::assertSame(['email', 'iban', 'default_markup', 'address'], $changed['changed']);

        $config = self::getContainer()->get(SystemConfig::class);
        self::assertSame('FR7630006000011234567890189', $config->get('system/company/bank_details/iban'));
        self::assertSame('1.4', $config->get('quote/default_markup'));

        $checks = array_combine(array_column($this->tool()->checkCompanySetup()['checks'], 'item'), $this->tool()->checkCompanySetup()['checks']);
        self::assertSame(CompanySetupTools::OK, $checks['IBAN (affiché sur les factures)']['status']);
        self::assertSame(CompanySetupTools::OK, $checks['Adresse de l\'entreprise']['status']);
        self::assertSame('3 rue des Lilas, 75011 Paris, FR', $checks['Adresse de l\'entreprise']['value']);
    }

    /**
     * Said before the card is shown: the person confirms only what will go through.
     */
    public function testAWrongValueIsRefusedBeforeAnythingIsWritten(): void
    {
        $this->activateScopes([McpScope::Write->value]);

        self::assertNotNull($this->tool()->updateProblem(['iban' => 'FR76 1234']));
        self::assertNotNull($this->tool()->updateProblem(['currency' => 'EURO']));
        self::assertNotNull($this->tool()->updateProblem(['default_markup' => 'beaucoup']));
        self::assertNotNull($this->tool()->updateProblem(['address' => ['rue' => 'x']]));
        self::assertNotNull($this->tool()->updateProblem([]));
        self::assertNull($this->tool()->updateProblem(['currency' => 'eur']));

        self::assertEmpty(self::getContainer()->get(SystemConfig::class)->get('system/company/bank_details/iban'));
    }

    /**
     * Billing may write invoices, not the company's settings.
     */
    public function testARoleWithoutTheSettingsIsRefused(): void
    {
        $this->signInMember(CompanyRole::Billing);
        $this->activateScopes([McpScope::Write->value]);

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('Your role');

        $this->tool()->updateCompanySettings(iban: 'FR7630006000011234567890189');
    }

    private function tool(): CompanySetupTools
    {
        return self::getContainer()->get(CompanySetupTools::class);
    }

    /**
     * @param list<string> $scopes
     */
    private function activateScopes(array $scopes): void
    {
        $container = self::getContainer();
        $stack = $container->get(RequestStack::class);
        self::assertInstanceOf(RequestStack::class, $stack);

        while ($stack->getMainRequest() instanceof Request) {
            $stack->pop();
        }

        $request = new Request();
        $request->attributes->set(McpOAuthAuthenticator::ATTR_SCOPES, $scopes);
        $request->setLocale('fr');
        $stack->push($request);

        $container->get('translator')->setLocale('fr');
        $container->get(CompanySelector::class)->switchCompany($this->company->getId());
        $this->signInMember();
    }
}
