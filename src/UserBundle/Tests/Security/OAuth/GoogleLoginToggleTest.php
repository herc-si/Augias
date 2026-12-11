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

namespace Augias\UserBundle\Tests\Security\OAuth;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Toggler\ToggleInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use function putenv;

/**
 * The Google buttons show only once both credentials hold a value: an
 * empty line in .env counts as no credential, not as a broken one.
 */
#[CoversNothing]
final class GoogleLoginToggleTest extends KernelTestCase
{
    private const array VARIABLES = ['AUGIAS_OAUTH_CLIENT_GOOGLE_CLIENT_ID', 'AUGIAS_OAUTH_CLIENT_GOOGLE_CLIENT_SECRET'];

    protected function tearDown(): void
    {
        foreach (self::VARIABLES as $name) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);
        }

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{?string, ?string, bool}>
     */
    public static function credentials(): iterable
    {
        yield 'neither set' => [null, null, false];
        yield 'both empty' => ['', '', false];
        yield 'secret empty' => ['1234-abc.apps.googleusercontent.com', '', false];
        yield 'ID empty' => ['', 'GOCSPX-secret', false];
        yield 'both set' => ['1234-abc.apps.googleusercontent.com', 'GOCSPX-secret', true];
    }

    #[DataProvider('credentials')]
    public function testGoogleSignInNeedsBothCredentials(?string $clientId, ?string $secret, bool $active): void
    {
        foreach (array_combine(self::VARIABLES, [$clientId, $secret]) as $name => $value) {
            if ($value !== null) {
                $_ENV[$name] = $_SERVER[$name] = $value;
            }
        }

        $toggle = self::getContainer()->get(ToggleInterface::class);
        self::assertInstanceOf(ToggleInterface::class, $toggle);

        self::assertSame($active, $toggle->isActive('google_oauth_login'));
    }
}
