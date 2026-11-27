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

final class Health
{
    public function __construct(private Telegram $config, private Operations $ops, private StateStore $store) {}

    /** Runs only when enabled. Call periodically using the supplied Spark command. */
    public function run(): array
    {
        if (! $this->config->healthAlertsEnabled) {
            return ['enabled' => false, 'checks' => [], 'notifications' => []];
        }
        if ($this->config->healthMinDiskFreeMb < 0) {
            throw new \InvalidArgumentException('Disk free threshold cannot be negative.');
        }
        $path = $this->config->healthPath !== '' ? $this->config->healthPath : WRITEPATH;
        $checks = [
            'writable_directory' => static fn () => is_dir($path) && is_writable($path),
            'disk_space' => function () use ($path): bool {
                $free = @disk_free_space($path);
                return $free !== false && $free >= $this->config->healthMinDiskFreeMb * 1048576;
            },
        ];
        if ($this->config->healthDatabaseCheck) {
            $checks['database'] = static fn () => \Config\Database::connect()->simpleQuery('SELECT 1') === true;
        }
        foreach ($this->config->healthChecks as $name => $check) {
            if (! is_string($name) || ! preg_match('/^[a-zA-Z0-9_-]{1,50}$/D', $name)
                || isset($checks[$name]) || ! is_callable($check)) {
                throw new \InvalidArgumentException('Custom health checks need unique short names and callables.');
            }
            $checks[$name] = $check;
        }
        $results = [];
        foreach ($checks as $name => $check) {
            try {
                $results[$name] = $check() === true;
            } catch (\Throwable) {
                $results[$name] = false;
            }
        }
        $healthy = ! in_array(false, $results, true);
        $scope = hash('sha256', explode(':', $this->config->botToken)[0] . ':' . $this->config->appName);
        $needsRecovery = $this->store->transaction(static function (array &$state) use ($scope, $healthy): bool {
            $pending = ! $healthy || ($state['health'][$scope]['needsRecovery'] ?? false) === true;
            $state['health'][$scope] = ['healthy' => $healthy, 'needsRecovery' => $pending];
            return $pending;
        });
        $notifications = [];
        if (! $healthy || $needsRecovery) {
            $failed = array_keys(array_filter($results, static fn ($ok) => ! $ok));
            $notifications = $this->ops->notify('health:' . ($healthy ? 'recovered' : 'failed'),
                '[' . $this->config->appName . '] ' . ($healthy ? 'HEALTH RECOVERED' : 'HEALTH ALERT')
                . ($healthy ? '' : "\nFailed checks: " . implode(', ', $failed)),
                $this->config->healthCooldownSeconds);
            if ($healthy && $notifications !== [] && count(array_filter($notifications,
                static fn ($status) => $status !== 'sent')) === 0) {
                $this->store->transaction(static function (array &$state) use ($scope): void {
                    $state['health'][$scope]['needsRecovery'] = false;
                });
            }
        }
        return ['enabled' => true, 'healthy' => $healthy, 'checks' => $results, 'notifications' => $notifications];
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
