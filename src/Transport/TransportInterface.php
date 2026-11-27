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

interface TransportInterface
{
    /** @return array{status: int, body: string} */
    public function send(string $token, string $method, array $payload): array;
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
