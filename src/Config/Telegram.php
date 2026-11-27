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

use CodeIgniter\Config\BaseConfig;

class Telegram extends BaseConfig
{
    public string $botToken = '';
    public string $webhookSecret = '';
    public string $appName = 'CI4 Application';
    public int $timeout = 3;
    public int $connectTimeout = 2;
    public string $caBundle = '';
    public string $statePath = ''; // Empty uses WRITEPATH . 'telegram/state.json'.

    /** Use numeric IDs as strings. Negative IDs are allowed for approved groups. */
    public array $allowedChatIds = [];
    /** Optional extra restriction for private-chat phone enrollment. */
    public array $allowedUserIds = [];
    /** International numbers including country code, e.g. '+15555550100'. */
    public array $allowedPhoneNumbers = [];
    public bool $enrollmentEnabled = false;
    public int $verificationTtl = 2592000;
    /** Receiving ops alerts requires both this list AND recipient authorization. */
    public array $alertChatIds = [];

    public bool $healthAlertsEnabled = false;
    public bool $healthDatabaseCheck = false;
    public int $healthMinDiskFreeMb = 256;
    public string $healthPath = ''; // Empty uses WRITEPATH.
    public int $healthCooldownSeconds = 900;
    /** Additional name => callable checks returning strict true when healthy. */
    public array $healthChecks = [];

    public bool $logForwardingEnabled = false;
    public array $logLevels = ['emergency', 'alert', 'critical', 'error'];
    public int $logCooldownSeconds = 60;
    /** Additional exact secret strings to remove from forwarded content. */
    public array $redactValues = [];
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
