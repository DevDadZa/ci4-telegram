<?php
/**
 * @package     DevDad CI4 Telegram
 * @author      Alwyn C. Joubert (DevDad)
 * @title       Telegram Operations for CodeIgniter 4
 * @copyright   Copyright (c) 2026 Alwyn C. Joubert (DevDad)
 * @license     Proprietary License
 */
declare(strict_types=1);

namespace DevDad\Telegram\Config;

use CodeIgniter\Config\BaseService;
use DevDad\Telegram\{Access, Client, Health, Operations, StateStore, Webhook};
use DevDad\Telegram\Transport\CurlTransport;

class Services extends BaseService
{
    public static function telegramStore(bool $getShared = true): StateStore
    {
        if ($getShared) { return static::getSharedInstance('telegramStore'); }
        $config = config('Telegram');
        return new StateStore($config->statePath !== '' ? $config->statePath : WRITEPATH . 'telegram/state.json');
    }

    public static function telegramAccess(bool $getShared = true): Access
    {
        if ($getShared) { return static::getSharedInstance('telegramAccess'); }
        return new Access(config('Telegram'), static::telegramStore());
    }

    public static function telegram(bool $getShared = true): Client
    {
        if ($getShared) { return static::getSharedInstance('telegram'); }
        $config = config('Telegram');
        return new Client($config, new CurlTransport($config->timeout, $config->connectTimeout, $config->caBundle), static::telegramAccess());
    }

    public static function telegramOps(bool $getShared = true): Operations
    {
        if ($getShared) { return static::getSharedInstance('telegramOps'); }
        return new Operations(config('Telegram'), static::telegram(), static::telegramStore());
    }

    public static function telegramHealth(bool $getShared = true): Health
    {
        if ($getShared) { return static::getSharedInstance('telegramHealth'); }
        return new Health(config('Telegram'), static::telegramOps(), static::telegramStore());
    }

    public static function telegramWebhook(bool $getShared = true): Webhook
    {
        if ($getShared) { return static::getSharedInstance('telegramWebhook'); }
        return new Webhook(config('Telegram'), static::telegramAccess(), static::telegram(), static::telegramStore());
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
