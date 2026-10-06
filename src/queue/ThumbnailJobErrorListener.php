<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\queue;

use Besnovatyj\Upload\thumbnails\ThumbnailFailureLogInterface;
use Yii;
use yii\queue\ExecEvent;

/**
 * Записывает в журнал сбоев окончательно упавшие задания генерации превью.
 *
 * Слушает `Queue::EVENT_AFTER_ERROR` на уровне класса (подписка в {@see \Besnovatyj\Upload\Bootstrap}).
 * Срабатывает только когда повторов больше не будет. Задания, выброшенные очередью без ошибки
 * (упал процесс воркера, превышен TTR — `yii\queue\Queue::handleMessage()`), сюда не попадают:
 * их ловит сторож в {@see \Besnovatyj\Upload\thumbnails\ThumbnailCoordinator}.
 */
final class ThumbnailJobErrorListener
{
    /**
     * Обработчик события `Queue::EVENT_AFTER_ERROR`.
     */
    public static function onAfterError(ExecEvent $event): void
    {
        if ($event->retry || !$event->job instanceof GenerateThumbnailsJob) {
            return;
        }

        $task = $event->job->task;
        $errors = $event->error instanceof ThumbnailGenerationException
            ? $event->error->errors
            : array_fill_keys($task->paths(), (string)$event->error?->getMessage());

        Yii::$container->get(ThumbnailFailureLogInterface::class)->failed($task, $errors, (int)$event->attempt);
    }
}
