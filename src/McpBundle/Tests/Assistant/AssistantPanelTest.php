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

namespace Augias\McpBundle\Tests\Assistant;

use Augias\CatalogBundle\Entity\Product;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Entity\Company;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\McpBundle\Action\AssistantMessagesAction;
use Augias\McpBundle\Action\AssistantTranscribeAction;
use Augias\McpBundle\Assistant\AssistantClient;
use Augias\McpBundle\Assistant\AssistantJournal;
use Augias\McpBundle\Assistant\AssistantToolbox;
use Augias\McpBundle\Assistant\AssistantTranscriber;
use Augias\McpBundle\Entity\AssistantEvent;
use Augias\McpBundle\Enum\AssistantEventKind;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RequestStack;
use function array_key_last;
use function array_map;
use function array_shift;
use function file_put_contents;
use function is_array;
use function json_decode;
use function sys_get_temp_dir;
use function tempnam;

/**
 * The side panel: on every page once a model is configured, and the
 * conversation it shows, the same as the page's.
 */
#[CoversClass(AssistantMessagesAction::class)]
#[CoversClass(AssistantTranscribeAction::class)]
#[Group('functional')]
final class AssistantPanelTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    public function testNoPanelUntilAModelIsConfigured(): void
    {
        $client = $this->client();

        $client->request('GET', '/clients/');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#assistant-panel');

        $client->request('GET', '/assistant/messages');
        self::assertResponseStatusCodeSame(404);
    }

    public function testThePanelIsOnEveryPage(): void
    {
        $client = $this->client();
        $this->configure(['Aucune facture en retard.']);

        $client->request('GET', '/clients/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#assistant-panel[data-controller="assistant-panel"]');
        self::assertSelectorExists('header [data-assistant-toggle]');
        // Why no more question can be asked is said under the conversation, where the panel is scrolled to.
        self::assertSelectorExists('[data-assistant-panel-target="messages"] ~ [data-assistant-panel-target="notice"]');
    }

    public function testAQuestionAskedFromThePanelIsAnsweredAndKept(): void
    {
        $client = $this->client();
        $this->configure(['Aucune facture en retard.']);

        $crawler = $client->request('GET', '/clients/');
        $token = (string) $crawler->filter('#assistant-panel')->attr('data-assistant-panel-token-value');

        $client->request('POST', '/assistant/messages', ['question' => 'Des factures en retard ?', '_token' => $token]);

        self::assertResponseIsSuccessful();
        $state = $this->state($client);
        self::assertFalse($state['pending']);
        self::assertSame([
            ['role' => 'user', 'content' => 'Des factures en retard ?'],
            ['role' => 'assistant', 'content' => 'Aucune facture en retard.'],
        ], $state['messages']);

        // Another page, the same conversation.
        $client->request('GET', '/assistant/messages');
        self::assertCount(2, $this->state($client)['messages']);

        $client->request('POST', '/assistant/messages', ['reset' => '1', '_token' => $token]);
        self::assertSame([], $this->state($client)['messages']);
    }

    public function testWhatAQuestionUsesIsKeptForTheOperator(): void
    {
        $client = $this->client();
        $journal = self::getContainer()->get(AssistantJournal::class);
        self::assertInstanceOf(AssistantJournal::class, $journal);
        self::getContainer()->set(AssistantClient::class, new AssistantClient(
            new MockHttpClient([new JsonMockResponse([
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'Aucune.']]],
                'usage' => ['prompt_tokens' => 1200, 'completion_tokens' => 80, 'total_tokens' => 1280],
            ])]),
            'https://ai.example/v1',
            'key',
            'qwen3.5-397b-a17b',
            $journal,
        ));

        $crawler = $client->request('GET', '/clients/');
        $token = (string) $crawler->filter('#assistant-panel')->attr('data-assistant-panel-token-value');
        $client->request('POST', '/assistant/messages', ['question' => 'Des factures en retard ?', '_token' => $token]);
        self::assertResponseIsSuccessful();

        $call = self::getContainer()->get('doctrine')->getManager()->getRepository(AssistantEvent::class)->findOneBy(['kind' => AssistantEventKind::Completion]);
        self::assertInstanceOf(AssistantEvent::class, $call);
        self::assertSame('qwen3.5-397b-a17b', $call->getModel());
        self::assertSame(1200, $call->getInputTokens());
        self::assertSame(80, $call->getOutputTokens());
        self::assertNull($call->getTool());
        self::assertNotNull($call->getUser());
    }

    public function testTheLengthOfADictationIsKeptForTheOperator(): void
    {
        $client = $this->client();
        $this->configure([]);
        $journal = self::getContainer()->get(AssistantJournal::class);
        self::assertInstanceOf(AssistantJournal::class, $journal);
        self::getContainer()->set(AssistantTranscriber::class, new AssistantTranscriber(
            new MockHttpClient([new JsonMockResponse(['text' => 'Bonjour', 'usage' => ['type' => 'duration', 'seconds' => 7.2]])]),
            new MockClock(),
            'https://ai.example/v1/audio/transcriptions',
            'key',
            'whisper-large-v3',
            $journal,
        ));

        $crawler = $client->request('GET', '/clients/');
        $token = (string) $crawler->filter('#assistant-panel')->attr('data-assistant-panel-token-value');
        $path = (string) tempnam(sys_get_temp_dir(), 'voice');
        file_put_contents($path, 'not really opus');
        $client->request('POST', '/assistant/transcribe', ['_token' => $token], ['audio' => new UploadedFile($path, 'voice', 'audio/webm;codecs=opus', null, true)]);
        self::assertResponseIsSuccessful();

        $dictation = self::getContainer()->get('doctrine')->getManager()->getRepository(AssistantEvent::class)->findOneBy(['kind' => AssistantEventKind::Transcription]);
        self::assertInstanceOf(AssistantEvent::class, $dictation);
        self::assertSame('whisper-large-v3', $dictation->getModel());
        self::assertSame(8, $dictation->getAudioSeconds());
    }

    public function testAQuestionWithoutAValidTokenIsNotAsked(): void
    {
        $client = $this->client();
        $this->configure([]);

        $client->request('POST', '/assistant/messages', ['question' => 'Des factures en retard ?', '_token' => 'nope']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->state($client)['messages']);
    }

    public function testAModelThatDoesNotAnswerGivesTheQuestionBack(): void
    {
        $client = $this->client();
        $this->configure([new JsonMockResponse([], ['http_code' => 503])]);

        $crawler = $client->request('GET', '/clients/');
        $token = (string) $crawler->filter('#assistant-panel')->attr('data-assistant-panel-token-value');

        $client->request('POST', '/assistant/messages', ['question' => 'Des factures en retard ?', '_token' => $token]);

        self::assertResponseStatusCodeSame(503);
        $state = $this->state($client);
        self::assertSame([], $state['messages']);
        self::assertFalse($state['pending']);
        self::assertNotNull($state['error']);
    }

    public function testAChangeIsShownThenMadeOnlyOnceConfirmed(): void
    {
        $client = $this->client();
        $this->configure([
            ['content' => null, 'tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'create_product', 'arguments' => '{"name":"Conseil","sale_price":8000,"unit":"hour"}']]]],
            'One item to add.',
            '"Conseil" is in the catalogue.',
        ]);
        $token = $this->token($client);

        $client->request('POST', '/assistant/messages', ['question' => 'Add Conseil at 80 an hour', '_token' => $token]);

        self::assertResponseIsSuccessful();
        $state = $this->state($client);
        self::assertNotNull($state['action']);
        self::assertSame('Add to the catalogue', $state['action']['title']);
        self::assertContains(['label' => 'Sale price excl. tax', 'value' => '80.00'], $state['action']['details']);
        self::assertSame(0, $this->products('Conseil'));

        // A confirmation naming another proposal makes nothing.
        $client->request('POST', '/assistant/messages', ['confirm' => 'someotherid', '_token' => $token]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(0, $this->products('Conseil'));

        $client->request('POST', '/assistant/messages', ['confirm' => $state['action']['id'], '_token' => $token]);

        self::assertResponseIsSuccessful();
        $state = $this->state($client);
        self::assertNull($state['action']);
        self::assertSame(1, $this->products('Conseil'));
        self::assertSame('"Conseil" is in the catalogue.', $state['messages'][array_key_last($state['messages'])]['content']);
    }

    /**
     * A step refused once confirmed leaves nothing behind for the next step,
     * nor for the assistant's journal, to save (trial of 27/12/2026).
     */
    public function testARefusedStepIsNotSavedByTheNextOne(): void
    {
        $client = $this->client();
        $record = ClientFactory::createOne(['company' => $this->company, 'name' => 'Durand SARL', 'website' => 'https://example.com']);
        $toolbox = self::getContainer()->get(AssistantToolbox::class);
        self::assertInstanceOf(AssistantToolbox::class, $toolbox);
        $client->request('GET', '/clients/');
        self::assertResponseIsSuccessful();
        self::getContainer()->get(RequestStack::class)->push($client->getRequest());

        $outcomes = array_column($toolbox->runAll([
            ['tool' => 'update_resource', 'arguments' => ['resource' => 'client', 'id' => (string) $record->getId(), 'data' => ['name' => 'Refused', 'website' => 'not a site']]],
            ['tool' => 'create_product', 'arguments' => ['name' => 'Conseil', 'sale_price' => 8000]],
        ]), 'outcome');

        self::assertStringStartsWith('Error:', $outcomes[0]);
        self::assertStringStartsNotWith('Error:', $outcomes[1]);
        self::assertSame(1, $this->products('Conseil'));
        self::assertSame('Durand SARL', self::getContainer()->get('doctrine.dbal.default_connection')->fetchOne('SELECT name FROM clients'));
    }

    public function testACancelledChangeIsNotMade(): void
    {
        $client = $this->client();
        $this->configure([
            ['content' => null, 'tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'create_product', 'arguments' => '{"name":"Conseil","sale_price":8000}']]]],
        ]);
        $token = $this->token($client);

        $client->request('POST', '/assistant/messages', ['question' => 'Add Conseil at 80', '_token' => $token]);
        $id = $this->state($client)['action']['id'] ?? '';

        $client->request('POST', '/assistant/messages', ['cancel' => $id, '_token' => $token]);

        self::assertResponseIsSuccessful();
        $state = $this->state($client);
        self::assertNull($state['action']);
        // Named, so that the model reading the history sees that request closed.
        self::assertStringStartsWith('Cancelled: ', $state['messages'][array_key_last($state['messages'])]['content']);
        self::assertStringContainsString('Conseil', $state['messages'][array_key_last($state['messages'])]['content']);
        self::assertSame(0, $this->products('Conseil'));

        // Settled once: confirming it afterwards makes nothing either.
        $client->request('POST', '/assistant/messages', ['confirm' => $id, '_token' => $token]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(0, $this->products('Conseil'));
    }

    public function testWhatIsSaidIsWrittenOut(): void
    {
        $client = $this->client();
        $this->configure([]);
        self::getContainer()->set(AssistantTranscriber::class, new AssistantTranscriber(
            new MockHttpClient([
                new JsonMockResponse(['batch_id' => 'b1']),
                function (string $method, string $url): JsonMockResponse {
                    self::assertSame('https://ai.example/1/ai/7/results/b1', $url);

                    return new JsonMockResponse(['status' => 'pending', 'data' => null]);
                },
                new JsonMockResponse(['status' => 'success', 'data' => '{"text":" Quel est mon chiffre d\'affaires ? "}']),
            ]),
            new MockClock(),
            'https://ai.example/1/ai/7/openai/audio/transcriptions',
            'key',
            'whisper',
        ));

        $crawler = $client->request('GET', '/clients/');
        self::assertSelectorExists('#assistant-panel[data-assistant-panel-transcribe-url-value]');
        $token = (string) $crawler->filter('#assistant-panel')->attr('data-assistant-panel-token-value');

        $path = (string) tempnam(sys_get_temp_dir(), 'voice');
        file_put_contents($path, 'not really opus');
        $client->request('POST', '/assistant/transcribe', ['_token' => $token], ['audio' => new UploadedFile($path, 'voice', 'audio/webm;codecs=opus', null, true)]);

        self::assertResponseIsSuccessful();
        self::assertSame(['text' => 'Quel est mon chiffre d\'affaires ?'], json_decode((string) $client->getResponse()->getContent(), true));

        // Anything but audio is not passed on.
        file_put_contents($path, '<?php');
        $client->request('POST', '/assistant/transcribe', ['_token' => $token], ['audio' => new UploadedFile($path, 'voice.php', 'application/x-php', null, true)]);
        self::assertResponseStatusCodeSame(400);
    }

    public function testNoMicrophoneUntilTranscriptionIsConfigured(): void
    {
        $client = $this->client();
        $this->configure([]);

        $client->request('GET', '/clients/');
        self::assertSelectorNotExists('#assistant-panel[data-assistant-panel-transcribe-url-value]');

        $client->request('POST', '/assistant/transcribe');
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheAssistantIsOffUntilTheOwnerTurnsItOn(): void
    {
        $client = $this->client(CompanyRole::Admin, false);
        $this->configure(['Aucune facture en retard.']);
        $token = $this->token($client);

        $client->request('GET', '/assistant/messages');
        $state = $this->state($client);
        self::assertNotNull($state['notice']);
        self::assertStringContainsString('Only its owner can turn it on', $state['notice']['text']);

        // No question, no switch for a member who is not the owner.
        $client->request('POST', '/assistant/messages', ['question' => 'Des factures en retard ?', '_token' => $token]);
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', '/assistant/messages', ['activate' => '1', '_token' => $token]);
        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->company()->isAssistantEnabled());
    }

    public function testTheOwnerIsToldWhereTheDataGoesAndTurnsItOnAndOff(): void
    {
        $client = $this->client(CompanyRole::Owner, false);
        $this->configure(['Aucune facture en retard.']);
        $token = $this->token($client);

        $client->request('GET', '/assistant/messages');
        $notice = $this->state($client)['notice'];
        self::assertNotNull($notice);
        self::assertStringContainsString('Scaleway', $notice['text']);
        self::assertSame('activate', $notice['button']['action'] ?? null);

        $client->request('POST', '/assistant/messages', ['activate' => '1', '_token' => $token]);
        self::assertResponseIsSuccessful();
        $state = $this->state($client);
        self::assertNull($state['notice']);
        self::assertTrue($state['canDeactivate']);
        self::assertTrue($this->company()->isAssistantEnabled());

        $client->request('POST', '/assistant/messages', ['question' => 'Des factures en retard ?', '_token' => $token]);
        self::assertResponseIsSuccessful();

        $client->request('POST', '/assistant/messages', ['deactivate' => '1', '_token' => $token]);
        self::assertResponseIsSuccessful();
        self::assertFalse($this->company()->isAssistantEnabled());
        self::assertSame([], $this->state($client)['messages']);

        // Who did what is kept; what was asked and answered is not.
        self::assertSame(['activated', 'question', 'deactivated'], $this->journal());
    }

    /**
     * Rémi's trial of 26/12/2026: the history kept only what was said, so
     * « Non » had the whole request before made a second time.
     */
    public function testTheNextQuestionKnowsWhatWasMade(): void
    {
        $client = $this->client();
        $client->disableReboot();
        $sent = [];
        $call = static fn (string $id, string $name, string $arguments): array => ['content' => null, 'tool_calls' => [['id' => $id, 'type' => 'function', 'function' => ['name' => $name, 'arguments' => $arguments]]]];
        $replies = [
            $call('call_1', 'create_product', '{"name":"Conseil","sale_price":8000}'),
            $call('call_2', 'create_product', '{"name":"Audit","sale_price":9000}'),
            ['content' => 'Deux articles.'],
            ['content' => 'Fait. Autre chose ?'],
            ['content' => 'Entendu.'],
        ];
        self::getContainer()->set(AssistantClient::class, new AssistantClient(new MockHttpClient(static function (string $method, string $url, array $options) use (&$sent, &$replies): JsonMockResponse {
            $sent[] = json_decode((string) $options['body'], true);

            return new JsonMockResponse(['choices' => [['message' => ['role' => 'assistant'] + (array) array_shift($replies)]]]);
        }), 'https://ai.example/v1', 'key', 'mistral-small'));
        $token = $this->token($client);

        $client->request('POST', '/assistant/messages', ['question' => 'Ajoute Conseil et Audit', '_token' => $token]);
        self::assertStringNotContainsString('Déjà fait', $sent[0]['messages'][0]['content']);
        $client->request('POST', '/assistant/messages', ['confirm' => $this->state($client)['action']['id'] ?? '', '_token' => $token]);
        $client->request('POST', '/assistant/messages', ['question' => 'Non', '_token' => $token]);

        self::assertResponseIsSuccessful();
        self::assertCount(5, $sent);
        $system = $sent[4]['messages'][0]['content'];
        self::assertStringContainsString('Déjà fait dans cette conversation', $system);
        self::assertStringContainsString('create_product : name Conseil', $system);
        self::assertStringContainsString('create_product : name Audit', $system);
        self::assertStringNotContainsString('Déjà fait', (string) $client->getResponse()->getContent());
    }

    private function token(KernelBrowser $client): string
    {
        $crawler = $client->request('GET', '/clients/');

        return (string) $crawler->filter('#assistant-panel')->attr('data-assistant-panel-token-value');
    }

    private function products(string $name): int
    {
        return self::getContainer()->get('doctrine')->getManager()->getRepository(Product::class)->count(['name' => $name]);
    }

    /**
     * @param list<string|array<string, mixed>|JsonMockResponse> $answers a reply, the model's message, or the response itself
     */
    private function configure(array $answers): void
    {
        $responses = [];
        foreach ($answers as $answer) {
            $responses[] = match (true) {
                $answer instanceof JsonMockResponse => $answer,
                is_array($answer) => new JsonMockResponse(['choices' => [['message' => ['role' => 'assistant'] + $answer]]]),
                default => new JsonMockResponse(['choices' => [['message' => ['role' => 'assistant', 'content' => $answer]]]]),
            };
        }

        self::getContainer()->set(AssistantClient::class, new AssistantClient(new MockHttpClient($responses), 'https://ai.example/v1', 'key', 'mistral-small'));
    }

    /**
     * @return array{messages: list<array{role: string, content: string}>, pending: bool, action: ?array{id: string, title: string, details: list<array{label: string, value: string}>}, notice: ?array{text: string, button: ?array{label: string, action?: string, href?: string}}, usage: ?string, canDeactivate: bool, error: ?string}
     */
    private function state(KernelBrowser $client): array
    {
        /** @var array{messages: list<array{role: string, content: string}>, pending: bool, action: ?array{id: string, title: string, details: list<array{label: string, value: string}>}, notice: ?array{text: string, button: ?array{label: string, action?: string, href?: string}}, usage: ?string, canDeactivate: bool, error: ?string} */
        return json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * A member signed in, the assistant turned on unless said otherwise.
     */
    private function client(CompanyRole $role = CompanyRole::Admin, bool $enabled = true): KernelBrowser
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->disableReboot();

        $em = self::getContainer()->get('doctrine')->getManager();
        $user = UserFactory::createOne(['companies' => []]);
        $user = $em->find(User::class, $user->getId());
        $company = $em->find(Company::class, $this->company->getId());
        self::assertInstanceOf(User::class, $user);
        self::assertInstanceOf(Company::class, $company);
        $user->addCompany($company, $role);

        if ($enabled) {
            $company->enableAssistant(new DateTimeImmutable(), 'owner@example.com');
        }

        $em->flush();
        $client->loginUser($user);

        return $client;
    }

    private function company(): Company
    {
        $company = self::getContainer()->get('doctrine')->getManager()->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);

        return $company;
    }

    /**
     * @return list<string>
     */
    private function journal(): array
    {
        $events = self::getContainer()->get('doctrine')->getManager()->getRepository(AssistantEvent::class)->findBy([], ['id' => 'ASC']);

        return array_map(static fn (AssistantEvent $e): string => $e->getKind()->value . ($e->getTool() !== null ? ':' . $e->getTool() : ''), $events);
    }
}
