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

/** Local single-host state. Keep outside the document root; corruption fails closed. */
final class StateStore
{
    public function __construct(private string $path) {}

    public function transaction(callable $callback): mixed
    {
        $dir = dirname($this->path);
        if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new \RuntimeException('Cannot create Telegram state directory.');
        }
        $handle = @fopen($this->path, 'c+');
        if ($handle === false) {
            throw new \RuntimeException('Cannot open Telegram state.');
        }
        @chmod($this->path, 0600);
        try {
            if (! flock($handle, LOCK_EX)) {
                throw new \RuntimeException('Cannot lock Telegram state.');
            }
            $raw = stream_get_contents($handle, 2097153);
            if ($raw === false || strlen($raw) > 2097152) {
                throw new \RuntimeException('Telegram state is unreadable or too large.');
            }
            try {
                $state = $raw === '' ? [] : json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw new \RuntimeException('Telegram state is corrupt; restore it before continuing.');
            }
            if (! is_array($state)) {
                throw new \RuntimeException('Invalid Telegram state.');
            }
            $result = $callback($state);
            $encoded = json_encode($state, JSON_THROW_ON_ERROR);
            if (strlen($encoded) > 2097152 || ! ftruncate($handle, 0) || ! rewind($handle)
                || fwrite($handle, $encoded) !== strlen($encoded) || ! fflush($handle)) {
                throw new \RuntimeException('Cannot persist Telegram state.');
            }
            return $result;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
