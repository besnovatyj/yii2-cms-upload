<?php


/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\heap;

/**
 * Режим создания превью.
 */
enum ThumbnailMode: string
{
    /** Обрезка до точных размеров (crop) */
    case Crop = 'crop';

    /** Масштабирование с сохранением пропорций */
    case Resize = 'resize';
}
