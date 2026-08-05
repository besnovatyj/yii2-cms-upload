<?php


/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\heap;

use yii\helpers\Inflector;

/**
 * Утилита генерации и санитизации имён файлов.
 */
final class NameGenerator
{
    /**
     * Очищает имя файла от небезопасных символов.
     *
     * Кириллица (и прочие не-ASCII) транслитерируется в латиницу, а не
     * заменяется на дефисы: старый вариант бил по строке побайтово (в
     * preg_replace не было модификатора /u), из-за чего «Расчёт» превращался
     * в цепочку дефисов. Флаг /u делает замену посимвольной.
     *
     * @param string $filename Имя файла без расширения
     * @return string Очищенное имя
     */
    public static function sanitize(string $filename): string
    {
        $filename = Inflector::transliterate($filename);
        $filename = preg_replace('/[^\w\-.]+/u', '-', $filename);
        $filename = trim($filename, '-');

        return $filename !== '' ? $filename : 'file';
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
