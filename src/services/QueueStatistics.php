<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\services;

use Throwable;
use yii\queue\interfaces\DelayedCountInterface;
use yii\queue\interfaces\DoneCountInterface;
use yii\queue\interfaces\ReservedCountInterface;
use yii\queue\interfaces\StatisticsProviderInterface;
use yii\queue\interfaces\WaitingCountInterface;
use yii\queue\Queue;

/**
 * Счётчики очереди заданий приложения.
 *
 * ВНИМАНИЕ: очередь общая для всех заданий приложения (письма, доменные события, превью и т.д.),
 * поэтому числа — по ВСЕЙ очереди, а не только по превью. Отделить задания превью можно только
 * разбором каждого сообщения, что слишком дорого для частого опроса.
 *
 * Статистику отдают драйверы (redis, db, file), а не базовый `Queue`; каждое число — отдельный
 * интерфейс, поэтому неподдерживаемое драйвером значение возвращается как null.
 */
final readonly class QueueStatistics
{
    public function __construct(private Queue $queue)
    {
    }

    /**
     * Текущие счётчики очереди или null для каждого, что драйвер не поддерживает.
     *
     * Недоступная очередь (redis упал) не роняет страницу: все значения null.
     *
     * @return array{waiting: int|null, delayed: int|null, reserved: int|null, done: int|null}
     */
    public function counts(): array
    {
        $counts = ['waiting' => null, 'delayed' => null, 'reserved' => null, 'done' => null];

        if (!$this->queue instanceof StatisticsProviderInterface) {
            return $counts;
        }

        try {
            $statistics = $this->queue->getStatisticsProvider();

            if ($statistics instanceof WaitingCountInterface) {
                $counts['waiting'] = (int)$statistics->getWaitingCount();
            }
            if ($statistics instanceof DelayedCountInterface) {
                $counts['delayed'] = (int)$statistics->getDelayedCount();
            }
            if ($statistics instanceof ReservedCountInterface) {
                $counts['reserved'] = (int)$statistics->getReservedCount();
            }
            if ($statistics instanceof DoneCountInterface) {
                $counts['done'] = (int)$statistics->getDoneCount();
            }
        } catch (Throwable) {
            return ['waiting' => null, 'delayed' => null, 'reserved' => null, 'done' => null];
        }

        return $counts;
    }
}
