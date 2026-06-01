<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\heap;

/**
 * Value object — результат скачивания файла по URL.
 */
final readonly class DownloadResult
{
    public function __construct(
        /** @var string Абсолютный путь к временному файлу */
        public string $tempPath,
        /** @var string Оригинальное имя файла (с расширением) */
        public string $originalName,
        /** @var string Расширение файла (lowercase) */
        public string $extension,
        /** @var string MIME-тип файла */
        public string $mimeType,
        /** @var int Размер файла в байтах */
        public int $size,
    ) {
    }

    /**
     * Удаляет временный файл.
     */
    public function cleanup(): void
    {
        if (is_file($this->tempPath)) {
            @unlink($this->tempPath);
        }
    }
}
