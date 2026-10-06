<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\thumbnails;

/**
 * Value object — задание на генерацию превью одного файла.
 *
 * Содержит только данные: относительные пути и профили. Ничего не знает о моделях и behavior-ах,
 * поэтому сериализуется в очередь как есть, а воркеру не нужна БД. Пути вычисляет behavior
 * в момент постановки, пока модель у него в руках.
 *
 * Задание идемпотентно: занятые пути генератор пропускает (кроме режима `force`), а если оригинала
 * уже нет (запись удалена), генерация просто не выполняется.
 */
final readonly class ThumbnailTask
{
    /**
     * @param string $sourcePath Относительный путь оригинала в хранилище
     * @param ThumbnailTarget[] $targets Превью, которые нужно получить
     * @param bool $force Пересоздать превью, даже если они уже есть (после смены размеров профиля)
     */
    public function __construct(
        public string $sourcePath,
        public array $targets,
        public bool $force = false,
    ) {
    }

    /**
     * Копия задания только с указанными превью.
     *
     * @param ThumbnailTarget[] $targets
     */
    public function withTargets(array $targets): self
    {
        return new self($this->sourcePath, $targets, $this->force);
    }

    /**
     * Относительные пути всех превью задания.
     *
     * @return string[]
     */
    public function paths(): array
    {
        return array_map(static fn(ThumbnailTarget $target): string => $target->path, $this->targets);
    }
}
