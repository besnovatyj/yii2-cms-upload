<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\queue;

use Besnovatyj\Upload\thumbnails\ThumbnailRegenerator;

/**
 * Обработчик {@see RegenerateThumbnailsJob}: обходит записи модели и ставит задания на каждую.
 */
final readonly class RegenerateThumbnailsJobHandler
{
    public function __construct(private ThumbnailRegenerator $regenerator)
    {
    }

    public function handle(RegenerateThumbnailsJob $job): void
    {
        $this->regenerator->run($job->modelClass, $job->attribute, $job->force);
    }
}
