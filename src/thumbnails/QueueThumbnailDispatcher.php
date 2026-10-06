<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\thumbnails;

use Besnovatyj\Upload\queue\GenerateThumbnailsJob;
use yii\queue\Queue;

/**
 * Фоновая генерация превью: задание уходит в очередь, превью создаёт воркер.
 */
final readonly class QueueThumbnailDispatcher implements ThumbnailDispatcherInterface
{
    public function __construct(private Queue $queue)
    {
    }

    /**
     * {@inheritdoc}
     */
    public function dispatch(ThumbnailTask $task): void
    {
        $this->queue->push(new GenerateThumbnailsJob($task));
    }
}
