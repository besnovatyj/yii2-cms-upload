<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\widgets\dashboard;

use Besnovatyj\Upload\entities\ThumbnailFailure;
use Besnovatyj\Upload\repositories\ThumbnailFailureRepository;
use Throwable;
use yii\base\Widget;
use yii\helpers\Html;
use yii\queue\interfaces\WaitingCountInterface;
use yii\queue\Queue;

/**
 * Плитка дашборда: состояние генерации превью.
 *
 * Показывает сбои из журнала (ошибки и «не появились вовремя») и число заданий, ожидающих
 * в очереди. Очередь общая для всех заданий приложения, поэтому число — по всей очереди,
 * а не только по превью; растущее значение при пустом журнале — признак остановленного воркера.
 * Рендерит только тело карточки — «каркас» рисует модуль дашборда.
 */
class ThumbnailsTile extends Widget
{
    public function __construct(
        private readonly ThumbnailFailureRepository $failures,
        private readonly Queue $queue,
        $config = [],
    ) {
        parent::__construct($config);
    }

    public function run(): string
    {
        $counts = $this->failures->countByReason();
        $errors = $counts[ThumbnailFailure::REASON_ERROR] ?? 0;
        $stale = $counts[ThumbnailFailure::REASON_STALE] ?? 0;

        $rows = [
            $this->row('Ошибки генерации', (string)$errors, $errors > 0 ? 'text-danger' : 'text-success'),
            $this->row('Не появились вовремя', (string)$stale, $stale > 0 ? 'text-warning' : 'text-success'),
            $this->row('Заданий в очереди (всего)', $this->waitingCount() ?? '—', 'text-body'),
        ];

        $link = Html::a('Открыть журнал и прогрев', ['/Upload/backend/thumbnails/index'], ['class' => 'small']);

        return Html::tag('ul', implode('', $rows), ['class' => 'list-unstyled mb-2']) . $link;
    }

    /**
     * Строка плитки: подпись и значение.
     */
    private function row(string $label, string $value, string $valueClass): string
    {
        return Html::tag(
            'li',
            Html::encode($label) . Html::tag('strong', Html::encode($value), ['class' => $valueClass]),
            ['class' => 'd-flex justify-content-between'],
        );
    }

    /**
     * Число ожидающих заданий, если драйвер очереди его отдаёт.
     *
     * Статистика есть не у базового `Queue`, а у драйверов (redis, db, file), поэтому проверяется
     * наличие метода. Недоступная очередь не должна ронять плитку.
     */
    private function waitingCount(): ?string
    {
        try {
            if (!method_exists($this->queue, 'getStatisticsProvider')) {
                return null;
            }
            $statistics = $this->queue->getStatisticsProvider();

            return $statistics instanceof WaitingCountInterface ? (string)$statistics->getWaitingCount() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
