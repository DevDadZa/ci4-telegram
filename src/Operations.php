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

final class Operations
{
    public function __construct(private Telegram $config, private Client $client, private StateStore $store) {}

    public function redact(string $text): string
    {
        foreach (array_merge([$this->config->botToken, $this->config->webhookSecret], $this->config->redactValues) as $secret) {
            if (is_string($secret) && $secret !== '') {
                $text = str_replace($secret, '[REDACTED]', $text);
            }
        }
        $text = preg_replace('/\b\d{5,}:[A-Za-z0-9_-]{20,}\b/', '[REDACTED_BOT_TOKEN]', $text);
        $text = preg_replace('/\bBearer\s+[^\s,;]+/i', 'Bearer [REDACTED]', $text);
        $text = preg_replace('/\b(password|passwd|token|api[_-]?key|secret|authorization)\b([\s"\x27]*[:=][\s"\x27]*)([^\s"\x27,;&]+)/i', '$1$2[REDACTED]', $text);
        return mb_substr(mb_convert_encoding($text, 'UTF-8', 'UTF-8'), 0, 3500, 'UTF-8');
    }

    public function forwardLog(string $level, string $message): array
    {
        if (! $this->config->logForwardingEnabled || ! in_array($level, $this->config->logLevels, true)) {
            return [];
        }
        return $this->notify('log:' . $level, '[' . $this->config->appName . '] ' . strtoupper($level) . "\n" . $message,
            $this->config->logCooldownSeconds);
    }

    /** Returns per-recipient status; failures do not call the application logger. */
    public function notify(string $category, string $message, int $cooldown): array
    {
        if ($cooldown < 1) {
            throw new \InvalidArgumentException('Alert cooldown must be at least one second.');
        }
        $results = [];
        foreach (array_unique(array_map('strval', $this->config->alertChatIds)) as $chat) {
            try {
                $key = hash('sha256', explode(':', $this->config->botToken)[0] . ':' . $chat . ':' . $category);
                $claimed = $this->store->transaction(static function (array &$state) use ($key, $cooldown): bool {
                    $state['cooldowns'] ??= [];
                    foreach ($state['cooldowns'] as $id => $expires) {
                        if (! is_int($expires) || $expires <= time()) {
                            unset($state['cooldowns'][$id]);
                        }
                    }
                    if (isset($state['cooldowns'][$key]) || count($state['cooldowns']) >= 2000) {
                        return false;
                    }
                    // Reserve before sending: parallel workers must not all send the same alert.
                    $state['cooldowns'][$key] = time() + $cooldown;
                    return true;
                });
                if (! $claimed) {
                    $results[$chat] = 'suppressed';
                    continue;
                }
                $this->client->sendMessage($chat, $this->redact($message));
                $results[$chat] = 'sent';
            } catch (\Throwable) {
                $results[$chat] = 'failed';
            }
        }
        return $results;
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
