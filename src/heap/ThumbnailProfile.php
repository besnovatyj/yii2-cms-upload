<?php


/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\heap;

/**
 * Value object — профиль превью изображения.
 *
 * Пример:
 * ```php
 * new ThumbnailProfile('admin', width: 100, height: 70)
 * new ThumbnailProfile('thumb', width: 370, height: 370, mode: ThumbnailMode::Crop)
 * new ThumbnailProfile('thumb', width: 370, height: 370, format: 'webp')
 * ```
 */
final readonly class ThumbnailProfile
{
    /**
     * @param string|null $format Целевой формат превью ('webp', 'avif', 'jpg', 'png', ...);
     *                            null — формат оригинала. Определяет энкодер при генерации и
     *                            подставляется в {extension} шаблона thumbPathTemplate.
     *                            Оригинал изображения НЕ перекодируется — формат касается
     *                            только отдачи превью.
     */
    public function __construct(
        public string $name,
        public int $width,
        public int $height,
        public int $quality = 80,
        public ThumbnailMode $mode = ThumbnailMode::Resize,
        public ?string $format = null,
    ) {
    }
}
