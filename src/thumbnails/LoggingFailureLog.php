<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\thumbnails;

use Yii;

/**
 * Журнал сбоев превью по умолчанию: только лог приложения.
 *
 * Работает без установленного модуля Upload. Установленный модуль подменяет его журналом в БД.
 */
final class LoggingFailureLog implements ThumbnailFailureLogInterface
{
    /**
     * {@inheritdoc}
     */
    public function failed(ThumbnailTask $task, array $errors, int $attempts): void
    {
        foreach ($errors as $path => $message) {
            Yii::error("Превью $path не создано после $attempts попыток (оригинал $task->sourcePath): $message", __METHOD__);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function stale(ThumbnailTask $task, string $path, int $waitedSeconds): void
    {
        Yii::warning(
            "Превью $path не появилось за $waitedSeconds с после постановки в очередь (оригинал $task->sourcePath). "
            . 'Проверьте, что воркер очереди запущен.',
            __METHOD__,
        );
    }

    /**
     * {@inheritdoc}
     */
    public function resolved(array $paths): void
    {
        // В логе снимать нечего.
    }
}
