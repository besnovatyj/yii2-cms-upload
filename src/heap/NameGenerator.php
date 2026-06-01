<?php


/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\heap;

/**
 * Утилита генерации и санитизации имён файлов.
 */
final class NameGenerator
{
    /**
     * Очищает имя файла от небезопасных символов.
     *
     * @param string $filename Имя файла без расширения
     * @return string Очищенное имя
     */
    public static function sanitize(string $filename): string
    {
        return preg_replace('/[^\w\-.]/', '-', $filename);
    }

    /**
     * Генерирует уникальное имя файла.
     *
     * @param string $extension Расширение файла
     * @return string Уникальное имя с расширением
     */
    public static function unique(string $extension): string
    {
        return uniqid(more_entropy: true) . '.' . $extension;
    }
}
