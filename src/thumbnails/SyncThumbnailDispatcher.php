<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\thumbnails;

use Besnovatyj\Upload\heap\ThumbnailGenerator;

/**
 * Синхронная генерация превью в текущем процессе (поведение без очереди).
 *
 * Повторов нет: ошибка сразу считается окончательной и уходит в журнал сбоев.
 */
final readonly class SyncThumbnailDispatcher implements ThumbnailDispatcherInterface
{
    public function __construct(
        private ThumbnailGenerator $generator,
        private ThumbnailFailureLogInterface $failureLog,
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public function dispatch(ThumbnailTask $task): void
    {
        $report = $this->generator->generate($task);

        $this->failureLog->resolved($report->sourceMissing ? $task->paths() : $report->ready);
        if (!$report->isSuccessful()) {
            $this->failureLog->failed($task, $report->failed, 1);
        }
    }
}
