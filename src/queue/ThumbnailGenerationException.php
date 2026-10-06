<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\queue;

use RuntimeException;

/**
 * Часть превью задания не создана: бросается обработчиком, чтобы очередь повторила задание.
 */
final class ThumbnailGenerationException extends RuntimeException
{
    /**
     * @param array<string, string> $errors Путь превью => сообщение об ошибке
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Не созданы превью: ' . implode('; ', $errors));
    }
}
