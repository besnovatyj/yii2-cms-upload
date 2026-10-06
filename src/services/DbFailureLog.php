<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\services;

use Besnovatyj\Upload\entities\ThumbnailFailure;
use Besnovatyj\Upload\repositories\ThumbnailFailureRepository;
use Besnovatyj\Upload\thumbnails\LoggingFailureLog;
use Besnovatyj\Upload\thumbnails\ThumbnailFailureLogInterface;
use Besnovatyj\Upload\thumbnails\ThumbnailTask;
use Throwable;
use Yii;

/**
 * Журнал сбоев превью в БД (подключается установленным модулем Upload).
 *
 * Пишет и в таблицу, и в лог приложения: таблица — для страницы и плитки в админке, лог — для
 * обычного мониторинга. Сбой записи в таблицу не роняет генерацию: он уходит в лог.
 */
final readonly class DbFailureLog implements ThumbnailFailureLogInterface
{
    public function __construct(
        private ThumbnailFailureRepository $repository,
        private LoggingFailureLog $log,
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public function failed(ThumbnailTask $task, array $errors, int $attempts): void
    {
        $this->log->failed($task, $errors, $attempts);

        foreach ($task->targets as $target) {
            if (isset($errors[$target->path])) {
                $this->write(fn() => $this->repository->upsert(
                    $task->sourcePath,
                    $target,
                    ThumbnailFailure::REASON_ERROR,
                    $errors[$target->path],
                    $attempts,
                ));
            }
        }
    }

    /**
     * {@inheritdoc}
     */
    public function stale(ThumbnailTask $task, string $path, int $waitedSeconds): void
    {
        $this->log->stale($task, $path, $waitedSeconds);

        foreach ($task->targets as $target) {
            if ($target->path === $path) {
                $this->write(fn() => $this->repository->upsert(
                    $task->sourcePath,
                    $target,
                    ThumbnailFailure::REASON_STALE,
                    "Превью не появилось за $waitedSeconds с после постановки в очередь. Проверьте, что воркер очереди запущен.",
                    0,
                ));
            }
        }
    }

    /**
     * {@inheritdoc}
     */
    public function resolved(array $paths): void
    {
        $this->write(fn() => $this->repository->deleteByPaths($paths));
    }

    /**
     * Выполняет запись в журнал; ошибка БД уходит в лог, а не наверх.
     *
     * @param callable(): void $operation
     */
    private function write(callable $operation): void
    {
        try {
            $operation();
        } catch (Throwable $e) {
            Yii::error('Журнал сбоев превью: не удалось записать в БД: ' . $e->getMessage(), __METHOD__);
        }
    }
}
