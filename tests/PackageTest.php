<?php
/**
 * @package     DevDad CI4 Telegram
 * @author      Alwyn C. Joubert (DevDad)
 * @title       Telegram Operations for CodeIgniter 4
 * @copyright   Copyright (c) 2026 Alwyn C. Joubert (DevDad)
 * @license     Proprietary License
 */
declare(strict_types=1);

namespace DevDad\Telegram\Tests;

use DevDad\Telegram\{Access, Client, Health, Operations, StateStore, Webhook};
use DevDad\Telegram\Config\Telegram;
use DevDad\Telegram\Exception\TelegramException;
use DevDad\Telegram\Transport\TransportInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PackageTest extends TestCase
{
    private Telegram $config;
    private StateStore $store;
    private Access $access;
    private TransportInterface $transport;
    private Client $client;
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/devdad-telegram-test-' . bin2hex(random_bytes(8)) . '.json';
        $this->config = new Telegram();
        $this->config->botToken = '123456:fixture_only_not_a_real_token';
        $this->config->webhookSecret = str_repeat('s', 40);
        $this->config->allowedChatIds = ['42', '-10099'];
        $this->config->alertChatIds = ['42'];
        $this->config->healthPath = sys_get_temp_dir();
        $this->store = new StateStore($this->path);
        $this->access = new Access($this->config, $this->store);
        $this->transport = new class implements TransportInterface {
            public array $calls = [];
            public int $status = 200;
            public ?string $body = null;
            public mixed $callback = null;
            public function send(string $token, string $method, array $payload): array
            {
                $this->calls[] = [$method, $payload];
                if ($this->callback !== null) { ($this->callback)(); }
                return ['status' => $this->status, 'body' => $this->body ?? json_encode([
                    'ok' => true, 'result' => ['message_id' => 12, 'id' => 123456, 'is_bot' => true],
                ], JSON_THROW_ON_ERROR)];
            }
        };
        $this->client = new Client($this->config, $this->transport, $this->access);
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) { unlink($this->path); }
    }

    private function message(): array
    {
        return ['chat' => ['id' => 77, 'type' => 'private'], 'from' => ['id' => 77, 'is_bot' => false],
            'contact' => ['user_id' => 77, 'phone_number' => '+1 (555) 555-0100']];
    }

    private function enroll(): void
    {
        $this->config->enrollmentEnabled = true;
        $this->config->allowedPhoneNumbers = ['+15555550100'];
    }

    public function testAuthorizedMessageContract(): void
    {
        self::assertSame(12, $this->client->sendMessage('42', '<b>Plain text</b>')['message_id']);
        self::assertSame('sendMessage', $this->transport->calls[0][0]);
        $payload = $this->transport->calls[0][1];
        self::assertSame('42', $payload['chat_id']);
        self::assertTrue($payload['protect_content']);
        self::assertArrayNotHasKey('parse_mode', $payload);
        $this->client->sendMessage('-10099', 'Group alert');
        self::assertCount(2, $this->transport->calls);
    }

    public function testUnknownRecipientCannotReceiveMessage(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        try { $this->client->sendMessage('77', 'Secret'); }
        finally { self::assertCount(0, $this->transport->calls); }
    }

    public static function invalidTexts(): array
    {
        return [[''], [' '], [str_repeat('a', 4097)], ["\xFF"]];
    }

    #[DataProvider('invalidTexts')]
    public function testInvalidMessageIsNotSent(string $text): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->client->sendMessage('42', $text);
    }

    public function testUnicodeBoundary(): void
    {
        $this->client->sendMessage('42', str_repeat('é', 4096));
        self::assertCount(1, $this->transport->calls);
    }

    public static function apiFailures(): array
    {
        return [[401, '{"ok":false}', false], [429, '{"ok":false,"parameters":{"retry_after":7}}', false],
            [500, 'gateway', true], [200, 'broken', true], [200, '{"ok":true,"result":null}', true]];
    }

    #[DataProvider('apiFailures')]
    public function testApiFailuresAreSanitizedAndNeverRetried(int $status, string $body, bool $unknown): void
    {
        $this->transport->status = $status;
        $this->transport->body = $body;
        try {
            $this->client->sendMessage('42', 'Secret text');
            self::fail('Expected API failure.');
        } catch (TelegramException $e) {
            self::assertSame($unknown, $e->outcomeUnknown);
            self::assertStringNotContainsString('Secret text', $e->getMessage());
            self::assertStringNotContainsString($this->config->botToken, $e->getMessage());
            self::assertCount(1, $this->transport->calls);
            if ($status === 429) { self::assertSame(7, $e->retryAfter); }
        }
    }

    public function testOwnAllowedContactCanEnrollAndBeRevoked(): void
    {
        $this->enroll();
        self::assertTrue($this->access->verifyContact($this->message()));
        self::assertTrue($this->access->allows('77'));
        self::assertStringNotContainsString('15555550100', file_get_contents($this->path));
        $this->client->sendMessage('77', 'Authorized');
        $this->access->revoke('77');
        self::assertFalse($this->access->allows('77'));
    }

    public static function badContacts(): array
    {
        return [['foreign'], ['group'], ['forwarded'], ['bot'], ['differentChat'], ['notAllowed'], ['missingOwner']];
    }

    #[DataProvider('badContacts')]
    public function testForgedOrUnapprovedContactCannotEnroll(string $case): void
    {
        $this->enroll();
        $m = $this->message();
        match ($case) {
            'foreign' => $m['contact']['user_id'] = 88,
            'group' => $m['chat']['type'] = 'group',
            'forwarded' => $m['forward_origin'] = ['type' => 'user'],
            'bot' => $m['from']['is_bot'] = true,
            'differentChat' => $m['chat']['id'] = 88,
            'notAllowed' => $m['contact']['phone_number'] = '+15555550199',
            'missingOwner' => $m['contact']['user_id'] = null,
        };
        self::assertFalse($this->access->verifyContact($m));
        self::assertFalse($this->access->allows('77'));
    }

    public function testChangedAllowlistAndExpiredRecordsRevokeAccess(): void
    {
        $this->enroll();
        $this->access->verifyContact($this->message());
        $this->config->allowedPhoneNumbers = [];
        self::assertFalse($this->access->allows('77'));
        $this->enroll();
        $this->config->allowedUserIds = ['88'];
        self::assertFalse($this->access->allows('77'));
        $this->config->allowedUserIds = [];
        $this->store->transaction(static function (array &$s): void { $s['verified'][77]['expires'] = 1; });
        self::assertFalse($this->access->allows('77'));
    }

    public function testEnrollmentCannotCarryOverToAnotherBot(): void
    {
        $this->enroll();
        $this->access->verifyContact($this->message());
        $this->config->botToken = '999999:other_bot';
        self::assertFalse($this->access->allows('77'));
    }

    public function testDisabledEnrollmentDoesNothing(): void
    {
        self::assertFalse($this->access->verifyContact($this->message()));
        $this->expectException(\InvalidArgumentException::class);
        $this->client->enrollmentPrompt('77');
    }

    public function testWebhookAuthenticatesBeforeProcessing(): void
    {
        $hook = new Webhook($this->config, $this->access, $this->client, $this->store);
        $this->expectException(\InvalidArgumentException::class);
        try { $hook->handle('{"update_id":1}', 'wrong'); }
        finally { self::assertFileDoesNotExist($this->path); }
    }

    public function testWebhookVerifiesOnceAndHandlesOutOfOrderIds(): void
    {
        $this->enroll();
        $hook = new Webhook($this->config, $this->access, $this->client, $this->store);
        $body = json_encode(['update_id' => 10, 'message' => $this->message()]);
        self::assertSame('verified', $hook->handle($body, $this->config->webhookSecret)['status']);
        self::assertSame('duplicate', $hook->handle($body, $this->config->webhookSecret)['status']);
        $body = json_encode(['update_id' => 9, 'message' => $this->message()]);
        self::assertSame('verified', $hook->handle($body, $this->config->webhookSecret)['status']);
    }

    public function testStartSendsOnlyFixedContactKeyboard(): void
    {
        $this->enroll();
        $hook = new Webhook($this->config, $this->access, $this->client, $this->store);
        $m = $this->message(); unset($m['contact']); $m['text'] = '/start';
        self::assertSame('enrollment_requested', $hook->handle(json_encode(['update_id' => 1, 'message' => $m]), $this->config->webhookSecret)['status']);
        self::assertTrue($this->transport->calls[0][1]['reply_markup']['keyboard'][0][0]['request_contact']);
        self::assertFalse($this->access->allows('77'));
    }

    public function testLogLevelSwitchAndCooldown(): void
    {
        $ops = new Operations($this->config, $this->client, $this->store);
        self::assertSame([], $ops->forwardLog('error', 'Test'));
        $this->config->logForwardingEnabled = true;
        self::assertSame([], $ops->forwardLog('debug', 'Test'));
        self::assertSame('sent', $ops->forwardLog('error', 'Test')[42]);
        self::assertSame('suppressed', $ops->forwardLog('error', 'Different error')[42]);
        self::assertCount(1, $this->transport->calls);
    }

    public function testLogSecretsAreRemovedAndMessageIsBounded(): void
    {
        $this->config->redactValues = ['extra-secret'];
        $ops = new Operations($this->config, $this->client, $this->store);
        $text = $ops->redact($this->config->botToken . ' ' . $this->config->webhookSecret
            . ' password=letmein Bearer abc123 extra-secret ' . str_repeat('é', 5000));
        foreach ([$this->config->botToken, $this->config->webhookSecret, 'letmein', 'abc123', 'extra-secret'] as $secret) {
            self::assertStringNotContainsString($secret, $text);
        }
        self::assertLessThanOrEqual(3500, mb_strlen($text));
    }

    public function testAlertCannotLeakToUnapprovedChat(): void
    {
        $this->config->alertChatIds = ['88'];
        $ops = new Operations($this->config, $this->client, $this->store);
        self::assertSame('failed', $ops->notify('test', 'Private', 60)[88]);
        self::assertCount(0, $this->transport->calls);
    }

    public function testHealthIsOptInAndReportsFailureAndRecovery(): void
    {
        $health = new Health($this->config, new Operations($this->config, $this->client, $this->store), $this->store);
        self::assertFalse($health->run()['enabled']);
        $this->config->healthAlertsEnabled = true;
        $this->config->healthMinDiskFreeMb = 0;
        self::assertTrue($health->run()['healthy']);
        self::assertCount(0, $this->transport->calls);
        $this->config->healthChecks = ['queue' => static fn () => false];
        self::assertSame('sent', $health->run()['notifications'][42]);
        self::assertSame('suppressed', $health->run()['notifications'][42]);
        $this->config->healthChecks = ['queue' => static fn () => true];
        self::assertSame('sent', $health->run()['notifications'][42]);
        self::assertSame([], $health->run()['notifications']);
        self::assertCount(2, $this->transport->calls);
    }

    public function testThrowingHealthCheckBecomesFailureWithoutDetails(): void
    {
        $this->config->healthAlertsEnabled = true;
        $this->config->healthMinDiskFreeMb = 0;
        $this->config->healthChecks = ['custom' => static fn () => throw new \RuntimeException('private detail')];
        $health = new Health($this->config, new Operations($this->config, $this->client, $this->store), $this->store);
        self::assertFalse($health->run()['checks']['custom']);
        self::assertStringNotContainsString('private detail', $this->transport->calls[0][1]['text']);
    }

    public function testCorruptStateFailsClosed(): void
    {
        file_put_contents($this->path, 'broken JSON');
        $this->expectException(\RuntimeException::class);
        $this->access->allows('77');
    }

    public function testFrameworkServicesDiscoverable(): void
    {
        self::assertInstanceOf(Client::class, service('telegram'));
        self::assertSame(service('telegram'), service('telegram'));
        self::assertInstanceOf(Health::class, service('telegramHealth'));
        self::assertInstanceOf(Webhook::class, service('telegramWebhook'));
        $handler = new \DevDad\Telegram\Log\TelegramHandler([]);
        self::assertTrue($handler->canHandle('error'));
        self::assertTrue($handler->handle('error', 'Disabled forwarding must not block later handlers.'));
    }

    public static function invalidUpdates(): array
    {
        return [['bad'], ['[]'], ['{}'], ['{"update_id":"1"}'], ['{"update_id":-1}'], [str_repeat('x', 1048577)]];
    }

    #[DataProvider('invalidUpdates')]
    public function testInvalidUpdatesAreRejected(string $body): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Webhook($this->config, $this->access, $this->client, $this->store))
            ->handle($body, $this->config->webhookSecret);
    }

    public function testGroupWebhookDoesNotTriggerEnrollmentOrMessages(): void
    {
        $this->enroll();
        $m = $this->message(); $m['chat']['type'] = 'group';
        $result = (new Webhook($this->config, $this->access, $this->client, $this->store))
            ->handle(json_encode(['update_id' => 1, 'message' => $m]), $this->config->webhookSecret);
        self::assertSame('ignored', $result['status']);
        self::assertCount(0, $this->transport->calls);
    }

    public function testSetWebhookUsesSecretAndKeepsPendingUpdates(): void
    {
        $this->transport->body = '{"ok":true,"result":true}';
        self::assertTrue($this->client->setWebhook('https://example.com/telegram/webhook'));
        [$method, $payload] = $this->transport->calls[0];
        self::assertSame('setWebhook', $method);
        self::assertSame($this->config->webhookSecret, $payload['secret_token']);
        self::assertFalse($payload['drop_pending_updates']);
        self::assertSame(['message'], $payload['allowed_updates']);
    }

    public function testShortWebhookSecretCannotRegister(): void
    {
        $this->config->webhookSecret = 'short';
        $this->expectException(\InvalidArgumentException::class);
        $this->client->setWebhook('https://example.com/telegram/webhook');
    }

    public function testHttpWebhookCannotRegister(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->client->setWebhook('http://example.com/telegram/webhook');
    }

    public function testBotInformationDoesNotSendAMessage(): void
    {
        self::assertSame(123456, $this->client->getMe()['id']);
        self::assertSame(['getMe', []], $this->transport->calls[0]);
    }

    public function testLoggerFailureDoesNotRecurseOrStopOtherHandlers(): void
    {
        $this->config->logForwardingEnabled = true;
        $ops = new Operations($this->config, $this->client, $this->store);
        \CodeIgniter\Config\Services::injectMock('telegramOps', $ops);
        try {
            $handler = new \DevDad\Telegram\Log\TelegramHandler(['handles' => ['error']]);
            $this->transport->callback = static function () use ($handler): void {
                self::assertTrue($handler->handle('error', 'Nested logging must be suppressed.'));
                throw new \RuntimeException('Simulated transport failure.');
            };
            self::assertTrue($handler->handle('error', 'Outer log'));
            self::assertCount(1, $this->transport->calls);
        } finally {
            \CodeIgniter\Config\Services::resetSingle('telegramOps');
        }
    }

    public function testRecoveryIsRetriedAfterCooldownIfTelegramFailed(): void
    {
        $this->config->healthAlertsEnabled = true;
        $this->config->healthMinDiskFreeMb = 0;
        $this->config->healthChecks = ['worker' => static fn () => false];
        $health = new Health($this->config, new Operations($this->config, $this->client, $this->store), $this->store);
        $health->run();
        $this->transport->status = 500;
        $this->config->healthChecks = ['worker' => static fn () => true];
        self::assertSame('failed', $health->run()['notifications'][42]);
        self::assertSame('suppressed', $health->run()['notifications'][42]);
        $this->store->transaction(static function (array &$state): void { $state['cooldowns'] = []; });
        $this->transport->status = 200;
        self::assertSame('sent', $health->run()['notifications'][42]);
        self::assertSame([], $health->run()['notifications']);
    }

    public function testInvalidCustomCheckIsRejected(): void
    {
        $this->config->healthAlertsEnabled = true;
        $this->config->healthChecks = ['database' => 'not-a-function'];
        $this->expectException(\InvalidArgumentException::class);
        (new Health($this->config, new Operations($this->config, $this->client, $this->store), $this->store))->run();
    }

    public function testDisabledEnrollmentDoesNotPromptOnStart(): void
    {
        $m = $this->message(); unset($m['contact']); $m['text'] = '/start';
        $result = (new Webhook($this->config, $this->access, $this->client, $this->store))
            ->handle(json_encode(['update_id' => 1, 'message' => $m]), $this->config->webhookSecret);
        self::assertSame('denied', $result['status']);
        self::assertCount(0, $this->transport->calls);
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
