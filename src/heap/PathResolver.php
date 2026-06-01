<?php


/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\heap;

use ReflectionClass;
use yii\db\ActiveRecord;
use yii\helpers\FileHelper;

/**
 * Резолвинг шаблонов путей для загруженных файлов.
 *
 * Поддерживаемые плейсхолдеры:
 * - {pk}        — primary key модели
 * - {model}     — имя класса модели (lcfirst)
 * - {attribute} — имя атрибута (lcfirst)
 * - {extension} — расширение файла
 * - {filename}  — имя файла без расширения
 * - {basename}  — имя файла с расширением
 * - {profile}   — имя профиля превью
 * - {attr.xxx}  — значение атрибута xxx модели
 * - {md5.xxx}   — MD5 от атрибута xxx модели
 *
 * Пример шаблона: 'origin/users/{attr.user_id}/{pk}.{extension}'
 */
final class PathResolver
{
    /**
     * Разрешает плейсхолдеры в шаблоне пути.
     *
     * @param string $template Шаблон пути
     * @param ActiveRecord $model Модель-владелец
     * @param string $attribute Имя атрибута файла
     * @param string|null $extension Расширение файла
     * @param string|null $filename Имя файла без расширения
     * @param string|null $profile Имя профиля превью
     * @return string Разрешённый путь
     */
    public static function resolve(
        string $template,
        ActiveRecord $model,
        string $attribute,
        ?string $extension = null,
        ?string $filename = null,
        ?string $profile = null,
    ): string {
        $pk = implode('_', (array)$model->getPrimaryKey());
        $basename = implode('.', array_filter([$filename, $extension]));

        // Статические плейсхолдеры
        $replacements = [
            '{pk}' => $pk,
            '{model}' => lcfirst(new ReflectionClass($model)->getShortName()),
            '{attribute}' => lcfirst($attribute),
            '{extension}' => $extension ?? '',
            '{filename}' => $filename ?? '',
            '{basename}' => $basename,
            '{profile}' => $profile ?? '',
        ];

        $result = strtr($template, $replacements);

        // Динамические плейсхолдеры: {attr.xxx} и {md5.xxx}
        $result = preg_replace_callback(
            '/\{(attr|md5)\.(\w+)}/',
            static function (array $matches) use ($model): string {
                $value = (string)($model->getAttribute($matches[2]) ?? '');
                return $matches[1] === 'md5' ? md5($value) : $value;
            },
            $result,
        );

        return FileHelper::normalizePath($result);
    }
}
