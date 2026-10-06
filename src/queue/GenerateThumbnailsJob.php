<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\queue;

use Besnovatyj\Upload\thumbnails\ThumbnailTask;
use yii\queue\RetryableJobInterface;

/**
 * Задание очереди: сгенерировать превью одного файла.
 *
 * Обработчик — {@see GenerateThumbnailsJobHandler}. Повторяется до {@see self::MAX_ATTEMPTS} раз:
 * Imagick изредка падает на нехватке памяти, а превью, созданные в прошлых попытках, пропускаются.
 * Когда повторы исчерпаны, сбой записывается в журнал ({@see ThumbnailJobErrorListener}).
 */
final class GenerateThumbnailsJob extends Job implements RetryableJobInterface
{
    /** Сколько всего попыток выполнить задание */
    public const int MAX_ATTEMPTS = 3;

    /** Время на одну попытку, с: крупный оригинал и несколько профилей, в том числе avif */
    public const int TTR = 120;

    public function __construct(public ThumbnailTask $task)
    {
    }

    /**
     * {@inheritdoc}
     */
    public function getTtr(): int
    {
        return self::TTR;
    }

    /**
     * {@inheritdoc}
     */
    public function canRetry($attempt, $error): bool
    {
        return $attempt < self::MAX_ATTEMPTS;
    }
}
