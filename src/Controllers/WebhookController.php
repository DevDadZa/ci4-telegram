<?php
/**
 * @package     DevDad CI4 Telegram
 * @author      Alwyn C. Joubert (DevDad)
 * @title       Telegram Operations for CodeIgniter 4
 * @copyright   Copyright (c) 2026 Alwyn C. Joubert (DevDad)
 * @license     Proprietary License
 */
declare(strict_types=1);

namespace DevDad\Telegram\Controllers;

use CodeIgniter\Controller;

/** Opt-in route only. It exposes no health checks, logs or bot token to the caller. */
final class WebhookController extends Controller
{
    public function receive()
    {
        try {
            service('telegramWebhook')->handle($this->request->getBody(),
                $this->request->getHeaderLine('X-Telegram-Bot-Api-Secret-Token'));
            return $this->response->setJSON(['ok' => true]);
        } catch (\InvalidArgumentException) {
            return $this->response->setStatusCode(400)->setJSON(['ok' => false]);
        } catch (\Throwable) {
            return $this->response->setStatusCode(503)->setJSON(['ok' => false]);
        }
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
