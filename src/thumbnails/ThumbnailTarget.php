<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\thumbnails;

use Besnovatyj\Upload\heap\ThumbnailProfile;

/**
 * Value object — одно превью: профиль и относительный путь в хранилище, куда его положить.
 */
final readonly class ThumbnailTarget
{
    /**
     * @param ThumbnailProfile $profile Профиль превью
     * @param string $path Относительный путь превью в хранилище
     */
    public function __construct(
        public ThumbnailProfile $profile,
        public string $path,
    ) {
    }
}
