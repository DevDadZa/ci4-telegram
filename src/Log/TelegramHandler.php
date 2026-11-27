<?php
/**
 * @package     DevDad CI4 Telegram
 * @author      Alwyn C. Joubert (DevDad)
 * @title       Telegram Operations for CodeIgniter 4
 * @copyright   Copyright (c) 2026 Alwyn C. Joubert (DevDad)
 * @license     Proprietary License
 */
declare(strict_types=1);

namespace DevDad\Telegram\Log;

use CodeIgniter\Log\Handlers\BaseHandler;

final class TelegramHandler extends BaseHandler
{
    private static bool $busy = false;

    public function __construct(array $config)
    {
        $settings = config('Telegram');
        parent::__construct(['handles' => $config['handles'] ?? $settings->logLevels]);
    }

    public function handle($level, $message): bool
    {
        if (self::$busy) {
            return true;
        }
        self::$busy = true;
        try {
            service('telegramOps')->forwardLog((string) $level, (string) $message);
        } catch (\Throwable) {
            // Never log a Telegram logger failure through CI4's logger: that would recurse.
        } finally {
            self::$busy = false;
        }
        // Returning false would stop CI4's remaining handlers, including its file logger.
        return true;
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
