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

use Augias\CoreBundle\Entity\Company;
use Augias\SettingsBundle\SystemConfig;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Translation\LocaleSwitcher;
use function trim;

/**
 * The language a company writes to its clients in: its own, whichever one the
 * member at the keyboard reads the application in. An invoice, a quote or an
 * e-mail must not change language with whoever prints or sends it.
 *
 * @see \Augias\CoreBundle\Tests\Company\DocumentLanguageTest
 */
final readonly class DocumentLanguage
{
    public function __construct(
        private LocaleSwitcher $localeSwitcher,
        private SystemConfig $systemConfig,
        #[Autowire(param: 'kernel.default_locale')]
        private string $default,
    ) {
    }

    public function of(Company $company): string
    {
        $locale = trim((string) $this->systemConfig->get(SystemConfig::LOCALE_CONFIG_PATH, $company));

        return '' === $locale ? $this->default : $locale;
    }

    /**
     * Writes one document in the company's language, then goes back to the reader's.
     *
     * @template T
     *
     * @param callable(): T $write
     *
     * @return T
     */
    public function in(Company $company, callable $write): mixed
    {
        return $this->localeSwitcher->runWithLocale($this->of($company), static fn (): mixed => $write());
    }

    /**
     * For a page the client opens: the whole of it, to the end of the request.
     */
    public function speak(Company $company): void
    {
        $this->localeSwitcher->setLocale($this->of($company));
    }
}
