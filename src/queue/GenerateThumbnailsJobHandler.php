<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\queue;

use Besnovatyj\Upload\heap\ThumbnailGenerator;
use Besnovatyj\Upload\thumbnails\ThumbnailFailureLogInterface;

/**
 * Обработчик {@see GenerateThumbnailsJob}: генерирует превью и снимает старые записи о сбоях.
 */
final readonly class GenerateThumbnailsJobHandler
{
    public function __construct(
        private ThumbnailGenerator $generator,
        private ThumbnailFailureLogInterface $failureLog,
    ) {
    }

    /**
     * @throws ThumbnailGenerationException Если часть превью не создана — очередь повторит задание
     */
    public function handle(GenerateThumbnailsJob $job): void
    {
        $report = $this->generator->generate($job->task);

        // Оригинала нет (запись удалена) — по этим путям ждать больше нечего.
        $this->failureLog->resolved($report->sourceMissing ? $job->task->paths() : $report->ready);

        if (!$report->isSuccessful()) {
            throw new ThumbnailGenerationException($report->failed);
        }
    }
}
