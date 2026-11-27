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

final class WebhookCommand extends BaseCommand
{
    protected $group = 'Telegram';
    protected $name = 'telegram:webhook';
    protected $description = 'Register the supplied public HTTPS receiver with Telegram using the configured secret.';
    protected $usage = 'telegram:webhook <https-url>';

    public function run(array $params)
    {
        if (count($params) !== 1) {
            CLI::error('Supply exactly one public HTTPS webhook URL.');
            return EXIT_ERROR;
        }
        if (! service('telegram')->setWebhook($params[0])) {
            CLI::error('Telegram did not confirm webhook registration.');
            return EXIT_ERROR;
        }
        CLI::write('Telegram webhook registered.');
        return EXIT_SUCCESS;
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
