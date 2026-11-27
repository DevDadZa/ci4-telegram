<?php
/**
 * @package     DevDad CI4 Telegram
 * @author      Alwyn C. Joubert (DevDad)
 * @title       Telegram Operations for CodeIgniter 4
 * @copyright   Copyright (c) 2026 Alwyn C. Joubert (DevDad)
 * @license     Proprietary License
 */
declare(strict_types=1);

namespace DevDad\Telegram;

use DevDad\Telegram\Config\Telegram;

final class Webhook
{
    public function __construct(private Telegram $config, private Access $access,
        private Client $client, private StateStore $store) {}

    public function handle(string $body, string $secretHeader): array
    {
        Client::validateSecret($this->config->webhookSecret);
        if (! hash_equals($this->config->webhookSecret, $secretHeader)) {
            throw new \InvalidArgumentException('Telegram webhook authentication failed.');
        }
        if (strlen($body) > 1048576) {
            throw new \InvalidArgumentException('Telegram update exceeds the size limit.');
        }
        try {
            $update = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \InvalidArgumentException('Invalid Telegram update JSON.');
        }
        if (! is_array($update) || ! is_int($update['update_id'] ?? null) || $update['update_id'] < 0) {
            throw new \InvalidArgumentException('Expected a Telegram update_id.');
        }
        // No global monotonic offset: Telegram may retry or deliver updates out of order.
        $key = explode(':', $this->config->botToken)[0] . ':' . $update['update_id'];
        $claimed = $this->store->transaction(static function (array &$state) use ($key): bool {
            $state['updates'] ??= [];
            foreach ($state['updates'] as $id => $expiry) {
                if (! is_int($expiry) || $expiry <= time()) {
                    unset($state['updates'][$id]);
                }
            }
            if (isset($state['updates'][$key])) {
                return false;
            }
            if (count($state['updates']) >= 5000) {
                throw new \RuntimeException('Telegram update capacity reached.');
            }
            $state['updates'][$key] = time() + 86400;
            return true;
        });
        if (! $claimed) {
            return ['status' => 'duplicate'];
        }
        try {
            $message = $update['message'] ?? null;
            if (! is_array($message) || ($message['chat']['type'] ?? null) !== 'private'
                || ($message['from']['is_bot'] ?? true) !== false) {
                return ['status' => 'ignored'];
            }
            $chat = Access::id($message['chat']['id'] ?? null);
            $user = Access::id($message['from']['id'] ?? null);
            if ($chat === null || $user !== $chat || ! $this->access->userAllowed($user)) {
                return ['status' => 'denied'];
            }
            if (isset($message['contact'])) {
                return ['status' => $this->access->verifyContact($message) ? 'verified' : 'denied'];
            }
            if (($message['text'] ?? '') === '/start' && $this->config->enrollmentEnabled) {
                $this->client->enrollmentPrompt($chat);
                return ['status' => 'enrollment_requested'];
            }
            return ['status' => $this->access->allows($chat) ? 'authorized' : 'denied'];
        } catch (\Throwable $e) {
            // Let a provider retry re-attempt failed processing. Sending itself is not exactly-once.
            $this->store->transaction(static function (array &$state) use ($key): void { unset($state['updates'][$key]); });
            throw $e;
        }
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
