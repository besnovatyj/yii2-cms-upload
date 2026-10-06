<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\widgets\queue;

use Besnovatyj\Upload\assets\QueueMonitorAsset;
use yii\base\Widget;
use yii\helpers\Html;
use yii\helpers\Url;

/**
 * Монитор очереди заданий с автообновлением (TypeScript, `assets/src/ts`).
 *
 * ВНИМАНИЕ: счётчики очереди — по ВСЕЙ очереди приложения (письма, доменные события, превью и т.д.),
 * а не только по заданиям генерации превью. Сбои и таблица последних сбоев — только по превью.
 *
 * Виджет выводит пустой контейнер с настройками в data-атрибутах; разметку строит и обновляет
 * скрипт. Опрос раз в секунду, на скрытой вкладке — пауза.
 */
class QueueMonitorWidget extends Widget
{
    /** @var array|string Маршрут или URL эндпоинта состояния */
    public array|string $endpoint = ['/Upload/backend/thumbnails/status'];

    /** @var int Интервал опроса, мс */
    public int $interval = 1000;

    /** @var int Через сколько мс без выполненных заданий при непустой очереди предупреждать об остановке воркера */
    public int $stallAfter = 30000;

    /** @var int Предельная задержка повтора после ошибок, мс */
    public int $maxBackoff = 30000;

    public function run(): string
    {
        QueueMonitorAsset::register($this->view);

        return Html::tag('div', Html::tag('span', 'Загрузка монитора очереди…', ['class' => 'small text-muted']), [
            'id' => $this->getId(),
            'data' => [
                'upload-queue-monitor' => true,
                'endpoint' => Url::to($this->endpoint),
                'interval' => $this->interval,
                'stall-after' => $this->stallAfter,
                'max-backoff' => $this->maxBackoff,
            ],
        ]);
    }
}
