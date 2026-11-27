<?php
/**
 * @package     DevDad CI4 Telegram
 * @author      Alwyn C. Joubert (DevDad)
 * @title       Telegram Operations for CodeIgniter 4
 * @copyright   Copyright (c) 2026 Alwyn C. Joubert (DevDad)
 * @license     Proprietary License
 */
declare(strict_types=1);

namespace DevDad\Telegram\Transport;

use DevDad\Telegram\Exception\TelegramException;

final class CurlTransport implements TransportInterface
{
    public function __construct(private int $timeout = 3, private int $connectTimeout = 2,
        private string $caBundle = '')
    {
        if ($timeout < 1 || $connectTimeout < 1) {
            throw new \InvalidArgumentException('Timeouts must be positive.');
        }
        if ($caBundle !== '' && (! is_file($caBundle) || ! is_readable($caBundle))) {
            throw new \InvalidArgumentException('CA bundle must be a readable file.');
        }
    }

    public function send(string $token, string $method, array $payload): array
    {
        if (! preg_match('/^\d+:[A-Za-z0-9_-]+$/D', $token)
            || ! in_array($method, ['sendMessage', 'getMe', 'setWebhook'], true)) {
            throw new \InvalidArgumentException('Invalid bot token or unsupported Telegram method.');
        }
        $body = json_encode($payload === [] ? (object) [] : $payload, JSON_THROW_ON_ERROR);
        $handle = curl_init('https://api.telegram.org/bot' . $token . '/' . $method);
        if ($handle === false) {
            throw new TelegramException('Could not initialize Telegram HTTP transport.');
        }
        try {
            curl_setopt_array($handle, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_TIMEOUT => $this->timeout, CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
                CURLOPT_POSTFIELDS => $body, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2]);
            if ($this->caBundle !== '') {
                curl_setopt($handle, CURLOPT_CAINFO, $this->caBundle);
            }
            $response = curl_exec($handle);
            if ($response === false) {
                // Never expose curl_error(): the Bot API URL contains the secret token.
                throw new TelegramException('Telegram connection failed or timed out.', 0, true);
            }
            return ['status' => (int) curl_getinfo($handle, CURLINFO_HTTP_CODE), 'body' => $response];
        } finally {
            curl_close($handle);
        }
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
