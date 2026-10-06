<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\thumbnails;

/**
 * Value object — итог генерации превью по одному заданию.
 *
 * Генератор не бросает исключений на отдельном профиле: ошибка одного превью не должна мешать
 * остальным. Что делать с ошибками (записать в лог, повторить задание), решает вызывающий код.
 */
final readonly class ThumbnailReport
{
    /**
     * @param string[] $ready Пути превью, которые есть после генерации (созданы сейчас или уже были)
     * @param array<string, string> $failed Пути превью, которые создать не удалось: путь => сообщение об ошибке
     * @param bool $sourceMissing Оригинала нет в хранилище — генерировать не из чего
     */
    public function __construct(
        public array $ready = [],
        public array $failed = [],
        public bool $sourceMissing = false,
    ) {
    }

    /**
     * Все превью задания получены (или генерировать было не из чего).
     */
    public function isSuccessful(): bool
    {
        return $this->failed === [];
    }
}
