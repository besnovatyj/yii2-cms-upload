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
 * ```
 */
final readonly class ThumbnailProfile
{
    public function __construct(
        public string $name,
        public int $width,
        public int $height,
        public int $quality = 80,
        public ThumbnailMode $mode = ThumbnailMode::Resize,
    ) {
    }
}
