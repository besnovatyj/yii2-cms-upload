<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\thumbnails;

/**
 * Стратегия «когда генерировать превью»: сразу ({@see SyncThumbnailDispatcher})
 * или в фоне через очередь ({@see QueueThumbnailDispatcher}).
 *
 * Выбирается в DI-контейнере, вызывающий код от выбора не зависит. Вызывать вне транзакции:
 * behavior откладывает постановку до коммита сам (см. {@see \Besnovatyj\Upload\db\AfterCommit}).
 */
interface ThumbnailDispatcherInterface
{
    /**
     * Передаёт задание на генерацию превью.
     */
    public function dispatch(ThumbnailTask $task): void;
}
