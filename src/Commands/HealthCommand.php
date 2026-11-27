<?php
/**
 * @package     DevDad CI4 Telegram
 * @author      Alwyn C. Joubert (DevDad)
 * @title       Telegram Operations for CodeIgniter 4
 * @copyright   Copyright (c) 2026 Alwyn C. Joubert (DevDad)
 * @license     Proprietary License
 */
declare(strict_types=1);

namespace DevDad\Telegram\Commands;

use CodeIgniter\CLI\{BaseCommand, CLI};

final class HealthCommand extends BaseCommand
{
    protected $group = 'Telegram';
    protected $name = 'telegram:health';
    protected $description = 'Run configured health checks and send permitted Telegram alerts when enabled.';

    public function run(array $params)
    {
        $result = service('telegramHealth')->run();
        CLI::write(json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        if (($result['healthy'] ?? true) === false || in_array('failed', $result['notifications'], true)) {
            return EXIT_ERROR;
        }
        return EXIT_SUCCESS;
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
