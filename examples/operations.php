<?php
/**
 * @package     DevDad CI4 Telegram
 * @author      Alwyn C. Joubert (DevDad)
 * @title       Telegram Operations for CodeIgniter 4
 * @copyright   Copyright (c) 2026 Alwyn C. Joubert (DevDad)
 * @license     Proprietary License
 */
declare(strict_types=1);

// Bootstrap CI4's bundled test application so BaseConfig works outside an app.
require dirname(__DIR__) . '/vendor/codeigniter4/framework/system/Test/bootstrap.php';

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

use DevDad\Telegram\{Access, Client, Health, Operations, StateStore};
use DevDad\Telegram\Config\Telegram;
use DevDad\Telegram\Transport\TransportInterface;

$config = new Telegram();
$config->botToken = '123456:offline_demo_only';
$config->allowedChatIds = ['42'];
$config->alertChatIds = ['42'];
$config->healthAlertsEnabled = true;
$config->healthMinDiskFreeMb = 0;
$config->healthPath = sys_get_temp_dir();
$config->healthChecks = ['queue_worker' => static fn () => false];
$config->logForwardingEnabled = true;
$path = sys_get_temp_dir() . '/telegram-demo-' . bin2hex(random_bytes(8)) . '.json';
$store = new StateStore($path);
$transport = new class implements TransportInterface {
    public function send(string $token, string $method, array $payload): array
    {
        echo "OFFLINE TELEGRAM MESSAGE\n" . $payload['text'] . "\n\n";
        return ['status' => 200, 'body' => '{"ok":true,"result":{"message_id":1}}'];
    }
};
try {
    $client = new Client($config, $transport, new Access($config, $store));
    $ops = new Operations($config, $client, $store);
    (new Health($config, $ops, $store))->run();
    $ops->forwardLog('error', 'Example connection failed; password=example-secret');
    $result = $ops->forwardLog('error', 'Repeat error suppressed by cooldown.');
    echo 'Repeat result: ' . json_encode($result, JSON_THROW_ON_ERROR) . "\n";
    echo "No network requests were made. No Telegram message was sent.\n";
} finally {
    if (is_file($path)) { unlink($path); }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
