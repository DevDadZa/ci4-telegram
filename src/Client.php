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
use DevDad\Telegram\Exception\TelegramException;
use DevDad\Telegram\Transport\TransportInterface;

final class Client
{
    public function __construct(private Telegram $config, private TransportInterface $transport,
        private Access $access) {}

    public function sendMessage(string $chatId, string $text): array
    {
        if (! $this->access->allows($chatId)) {
            throw new \InvalidArgumentException('Telegram chat is not authorized.');
        }
        return $this->message($chatId, $text);
    }

    /** Only the fixed onboarding prompt bypasses outbound authorization. No custom text is accepted. */
    public function enrollmentPrompt(string $privateUserId): array
    {
        if (! $this->config->enrollmentEnabled || Access::id($privateUserId) === null
            || str_starts_with($privateUserId, '-') || ! $this->access->userAllowed($privateUserId)) {
            throw new \InvalidArgumentException('Telegram enrollment is disabled or not permitted.');
        }
        return $this->message($privateUserId,
            'Your Telegram ID: ' . $privateUserId . '. Share your own contact to request access. Only configured numbers are accepted.',
            ['keyboard' => [[['text' => 'Verify my number', 'request_contact' => true]]],
                'resize_keyboard' => true, 'one_time_keyboard' => true]);
    }

    public function getMe(): array
    {
        $result = $this->request('getMe', []);
        if (! is_array($result)) {
            throw new TelegramException('Telegram returned invalid bot information.', 200);
        }
        return $result;
    }

    public function setWebhook(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false || parse_url($url, PHP_URL_SCHEME) !== 'https'
            || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_FRAGMENT) !== null) {
            throw new \InvalidArgumentException('Webhook URL must be a public HTTPS URL without credentials or fragment.');
        }
        self::validateSecret($this->config->webhookSecret);
        return $this->request('setWebhook', ['url' => $url, 'secret_token' => $this->config->webhookSecret,
            'allowed_updates' => ['message'], 'drop_pending_updates' => false]) === true;
    }

    public static function validateSecret(string $secret): void
    {
        if (! preg_match('/^[A-Za-z0-9_-]{32,256}$/D', $secret)) {
            throw new \InvalidArgumentException('Configure a webhook secret of 32–256 letters, digits, underscores or hyphens.');
        }
    }

    private function message(string $chatId, string $text, ?array $keyboard = null): array
    {
        if (! mb_check_encoding($text, 'UTF-8') || trim($text) === '' || mb_strlen($text, 'UTF-8') > 4096) {
            throw new \InvalidArgumentException('Telegram text must contain 1–4096 UTF-8 characters.');
        }
        $payload = ['chat_id' => $chatId, 'text' => $text,
            'link_preview_options' => ['is_disabled' => true], 'protect_content' => true];
        if ($keyboard !== null) {
            $payload['reply_markup'] = $keyboard;
        }
        $result = $this->request('sendMessage', $payload);
        if (! is_array($result) || ! is_int($result['message_id'] ?? null)) {
            throw new TelegramException('Telegram returned an unverified send outcome.', 200, true);
        }
        return $result;
    }

    private function request(string $method, array $payload): mixed
    {
        if (! preg_match('/^\d+:[A-Za-z0-9_-]+$/D', $this->config->botToken)) {
            throw new \InvalidArgumentException('Configure the raw BotFather token on the server.');
        }
        $response = $this->transport->send($this->config->botToken, $method, $payload);
        $status = $response['status'];
        try {
            $data = json_decode($response['body'], true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new TelegramException('Telegram returned an unreadable response.', $status,
                $status < 400 || $status >= 500);
        }
        if ($status < 200 || $status >= 300 || ! is_array($data) || ($data['ok'] ?? null) !== true) {
            $retry = is_array($data) && is_int($data['parameters']['retry_after'] ?? null)
                ? $data['parameters']['retry_after'] : null;
            throw new TelegramException('Telegram rejected the request. Check bot access, chat permissions or rate limits.',
                $status, $status >= 500 || $status < 100, $retry);
        }
        return $data['result'] ?? null;
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
