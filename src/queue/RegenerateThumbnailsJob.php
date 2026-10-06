<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\queue;

use yii\queue\RetryableJobInterface;

/**
 * Задание очереди: прогреть или перегенерировать превью всех записей модели.
 *
 * Лёгкое fan-out задание: обработчик ({@see RegenerateThumbnailsJobHandler}) обходит записи
 * и ставит по {@see GenerateThumbnailsJob} на каждую. Так запрос из админки не перебирает записи
 * и отвечает сразу, сколько бы картинок ни было.
 *
 * Не повторяется: повторный обход поставил бы задания на все записи второй раз. Если обход упал,
 * прогрев запускается заново кнопкой — уже созданные превью при этом пропускаются.
 */
final class RegenerateThumbnailsJob extends Job implements RetryableJobInterface
{
    /** Время на обход, с: постановка заданий для десятков тысяч записей */
    public const int TTR = 1800;

    /**
     * @param string $modelClass FQCN ActiveRecord-модели с UploadBehavior
     * @param string $attribute Атрибут файла
     * @param bool $force Пересоздать существующие превью (иначе — только недостающие)
     */
    public function __construct(
        public string $modelClass,
        public string $attribute,
        public bool $force = false,
    ) {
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
        return false;
    }
}
