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

namespace Augias\ClientBundle\Tests\Registry;

use Augias\ClientBundle\Registry\Addresses;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use function json_encode;
use function parse_str;
use function parse_url;

#[CoversClass(Addresses::class)]
final class AddressesTest extends TestCase
{
    /**
     * As the IGN's service answers (30/11/2026), trimmed.
     */
    private const string ANSWER = <<<'JSON'
        {"type":"FeatureCollection","features":[
          {"type":"Feature","properties":{"label":"4 Boulevard de Mons 59650 Villeneuve-d'Ascq","name":"4 Boulevard de Mons","postcode":"59650","city":"Villeneuve-d'Ascq","type":"housenumber"}},
          {"type":"Feature","properties":{"label":"4 Boulevard de Villeneuve 44160 Pontchâteau","name":"4 Boulevard de Villeneuve","postcode":"44160","city":"Pontchâteau"}},
          {"type":"Feature","properties":{"label":"Sans code postal","name":"Quelque part"}}
        ]}
        JSON;

    public function testWhatIsTypedGivesStreetPostcodeAndCity(): void
    {
        $asked = [];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$asked): MockResponse {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $asked[] = $query;

            return new MockResponse(self::ANSWER);
        });

        $addresses = new Addresses($client, new ArrayAdapter(), new NullLogger())->search('4 bd de mons  villen');

        self::assertSame([
            ['label' => "4 Boulevard de Mons 59650 Villeneuve-d'Ascq", 'street' => '4 Boulevard de Mons', 'postcode' => '59650', 'city' => "Villeneuve-d'Ascq"],
            ['label' => '4 Boulevard de Villeneuve 44160 Pontchâteau', 'street' => '4 Boulevard de Villeneuve', 'postcode' => '44160', 'city' => 'Pontchâteau'],
        ], $addresses);
        self::assertSame('4 bd de mons villen', $asked[0]['q']);
        self::assertSame('1', $asked[0]['autocomplete']);
    }

    public function testTooShortIsNotAsked(): void
    {
        $client = new MockHttpClient(static fn (): MockResponse => self::fail('asked'));

        self::assertSame([], new Addresses($client, new ArrayAdapter(), new NullLogger())->search('4 b'));
    }

    /**
     * Down, nothing is offered — and the next search asks again.
     */
    public function testAFailureIsNotKept(): void
    {
        $responses = [new MockResponse('', ['http_code' => 503]), new MockResponse(self::ANSWER)];
        $addresses = new Addresses(new MockHttpClient($responses), new ArrayAdapter(), new NullLogger());

        self::assertSame([], $addresses->search('4 boulevard de mons'));
        self::assertCount(2, $addresses->search('4 boulevard de mons'));
    }

    public function testAnAnswerIsKept(): void
    {
        $count = 0;
        $client = new MockHttpClient(static function () use (&$count): MockResponse {
            ++$count;

            return new MockResponse((string) json_encode(['features' => []]));
        });
        $addresses = new Addresses($client, new ArrayAdapter(), new NullLogger());

        $addresses->search('rue inconnue');
        $addresses->search('rue inconnue');

        self::assertSame(1, $count);
    }
}
