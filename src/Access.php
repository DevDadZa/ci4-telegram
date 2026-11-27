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

final class Access
{
    public function __construct(private Telegram $config, private StateStore $store) {}

    public static function id(mixed $id): ?string
    {
        if ((! is_int($id) && ! is_string($id)) || ! preg_match('/^-?[1-9]\d*$/D', (string) $id)) {
            return null;
        }
        return (string) $id;
    }

    public static function phone(string $number): ?string
    {
        if (! preg_match('/^\+?[\d ()-]+$/D', $number)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $number);
        return preg_match('/^[1-9]\d{6,14}$/D', $digits) ? '+' . $digits : null;
    }

    public function allows(string $chatId): bool
    {
        if (self::id($chatId) === null) {
            return false;
        }
        if (in_array($chatId, array_map('strval', $this->config->allowedChatIds), true)) {
            return true;
        }
        $record = $this->store->transaction(static fn (array &$state) => $state['verified'][$chatId] ?? null);
        if (! is_array($record) || ! is_int($record['expires'] ?? null) || $record['expires'] <= time()
            || ($record['bot'] ?? null) !== explode(':', $this->config->botToken)[0]
            || ($record['user'] ?? null) !== $chatId || ! $this->userAllowed($chatId)) {
            return false;
        }
        foreach ($this->config->allowedPhoneNumbers as $number) {
            $phone = is_string($number) ? self::phone($number) : null;
            if ($phone !== null && hash_equals(hash('sha256', $phone), (string) ($record['phoneHash'] ?? ''))) {
                return true;
            }
        }
        return false;
    }

    public function userAllowed(string $userId): bool
    {
        return $this->config->allowedUserIds === []
            || in_array($userId, array_map('strval', $this->config->allowedUserIds), true);
    }

    /** Only call with an authenticated Telegram update; Webhook enforces the secret header. */
    public function verifyContact(array $message): bool
    {
        if (! $this->config->enrollmentEnabled || $this->config->verificationTtl < 1
            || ($message['chat']['type'] ?? null) !== 'private'
            || ($message['from']['is_bot'] ?? true) !== false) {
            return false;
        }
        $user = self::id($message['from']['id'] ?? null);
        $chat = self::id($message['chat']['id'] ?? null);
        $contactUser = self::id($message['contact']['user_id'] ?? null);
        $phone = is_string($message['contact']['phone_number'] ?? null)
            ? self::phone($message['contact']['phone_number']) : null;
        if ($user === null || str_starts_with($user, '-') || $chat !== $user || $contactUser !== $user || $phone === null
            || ! $this->userAllowed($user) || ! in_array($phone, array_map(
                static fn ($n) => is_string($n) ? self::phone($n) : null, $this->config->allowedPhoneNumbers), true)
            || isset($message['forward_origin']) || isset($message['forward_from'])) {
            return false;
        }
        $this->store->transaction(function (array &$state) use ($user, $phone): void {
            $state['verified'] ??= [];
            foreach ($state['verified'] as $id => $record) {
                if (! is_array($record) || ($record['expires'] ?? 0) <= time()) {
                    unset($state['verified'][$id]);
                }
            }
            if (count($state['verified']) >= 1000 && ! isset($state['verified'][$user])) {
                throw new \RuntimeException('Telegram enrollment capacity reached.');
            }
            $state['verified'][$user] = ['user' => $user, 'phoneHash' => hash('sha256', $phone),
                'bot' => explode(':', $this->config->botToken)[0],
                'expires' => time() + $this->config->verificationTtl];
        });
        return true;
    }

    public function revoke(string $chatId): void
    {
        $this->store->transaction(static function (array &$state) use ($chatId): void {
            unset($state['verified'][$chatId]);
        });
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
