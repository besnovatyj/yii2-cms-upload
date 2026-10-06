<?php


/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\heap\Storage;

/**
 * Контракт хранилища файлов (шов для будущего S3).
 *
 * Все пути — относительные (например, 'origin/users/5/1.jpg').
 * Реализация добавляет базовый путь и URL.
 */
interface StorageInterface
{
    /**
     * Сохраняет файл из sourcePath в хранилище по указанному относительному пути.
     *
     * @param string $relativePath Относительный путь в хранилище
     * @param string $sourcePath Абсолютный путь к исходному файлу
     * @throws StorageException
     */
    public function save(string $relativePath, string $sourcePath): void;

    /**
     * Удаляет файл из хранилища. Молча пропускает, если файл не существует.
     *
     * @param string $relativePath Относительный путь в хранилище
     */
    public function delete(string $relativePath): void;

    /**
     * Проверяет существование файла в хранилище.
     *
     * @param string $relativePath Относительный путь в хранилище
     * @return bool
     */
    public function exists(string $relativePath): bool;

    /**
     * Возвращает время последнего изменения файла (Unix timestamp) или null, если файла нет.
     *
     * Одним обращением отвечает и на «есть ли файл», и на «какой версии» — используется для
     * cache-busting URL превью.
     *
     * @param string $relativePath Относительный путь в хранилище
     * @return int|null
     */
    public function lastModified(string $relativePath): ?int;

    /**
     * Возвращает абсолютный путь к файлу в файловой системе.
     *
     * @param string $relativePath Относительный путь в хранилище
     * @return string
     */
    public function getAbsolutePath(string $relativePath): string;

    /**
     * Возвращает публичный URL файла.
     *
     * @param string $relativePath Относительный путь в хранилище
     * @return string
     */
    public function getUrl(string $relativePath): string;
}
