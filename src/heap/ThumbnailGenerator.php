<?php


/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\heap;

use Besnovatyj\Upload\heap\Storage\StorageInterface;
use Throwable;
use Yii;
use yii\imagine\BaseImage;
use yii\imagine\Image;

/**
 * Генератор превью изображений.
 *
 * Ничего не знает о Yii2-моделях или behavior-ах — чистый сервис обработки изображений.
 * Делегирует файловые операции хранилищу (StorageInterface).
 */
final readonly class ThumbnailGenerator
{
    private StorageInterface $storage;
    private string $driver;

    /**
     * @param StorageInterface $storage Хранилище для сохранения превью
     * @param string $driver Драйвер обработки изображений: 'imagick', 'gd2' или 'gmagick'
     * @see Image::DRIVER_IMAGICK
     * @see Image::DRIVER_GD2
     * @see Image::DRIVER_GMAGICK
     */
    public function __construct(StorageInterface $storage, string $driver = BaseImage::DRIVER_IMAGICK)
    {
        $this->storage = $storage;
        $this->driver = $driver;
    }

    /**
     * Генерирует превью для изображения.
     *
     * Пропускает генерацию, если превью уже существует.
     * Ошибка одного профиля не останавливает генерацию остальных.
     *
     * @param string $sourceAbsolutePath Абсолютный путь к оригиналу изображения
     * @param ThumbnailProfile[] $profiles Профили превью
     * @param callable(ThumbnailProfile): string $pathFactory Возвращает относительный путь для каждого профиля
     */
    public function generate(string $sourceAbsolutePath, array $profiles, callable $pathFactory): void
    {
        if (!is_file($sourceAbsolutePath)) {
            Yii::warning("Оригинал не найден: $sourceAbsolutePath", __METHOD__);
            return;
        }

        Image::$driver = $this->driver;

        foreach ($profiles as $profile) {
            $this->generateOne($sourceAbsolutePath, $profile, $pathFactory);
        }
    }

    /**
     * Генерирует одно превью.
     *
     * @param string $sourceAbsolutePath Абсолютный путь к оригиналу
     * @param ThumbnailProfile $profile Профиль превью
     * @param callable(ThumbnailProfile): string $pathFactory Возвращает относительный путь
     */
    private function generateOne(string $sourceAbsolutePath, ThumbnailProfile $profile, callable $pathFactory): void
    {
        try {
            $relativePath = $pathFactory($profile);

            if ($this->storage->exists($relativePath)) {
                return;
            }

            if ($profile->width <= 0 || $profile->height <= 0) {
                Yii::warning("Невалидные размеры профиля '$profile->name': {$profile->width}x$profile->height", __METHOD__);
                return;
            }

            $image = $profile->mode === ThumbnailMode::Crop
                ? Image::thumbnail($sourceAbsolutePath, $profile->width, $profile->height)
                : Image::resize($sourceAbsolutePath, $profile->width, $profile->height);

            // Сохраняем во временный файл, затем через storage.
            // Формат задаём ЯВНО (а не расширением пути): tempnam() даёт файл без расширения,
            // по которому imagine не смог бы определить энкодер. Формат профиля (webp/avif/...)
            // переопределяет формат оригинала.
            $tempPath = tempnam(sys_get_temp_dir(), 'thumb_');
            $image->save($tempPath, [
                'format' => $this->resolveFormat($profile, $sourceAbsolutePath),
                'quality' => $profile->quality,
            ]);

            $this->storage->save($relativePath, $tempPath);
            @unlink($tempPath);

            Yii::info("Превью создано: $relativePath (профиль: $profile->name)", __METHOD__);
        } catch (Throwable $e) {
            Yii::error("Ошибка генерации превью '$profile->name': {$e->getMessage()}", __METHOD__);
        }
    }

    /**
     * Формат энкодера для превью: формат профиля (webp/avif/...) либо формат оригинала.
     * Нормализован под imagine ('jpg' → 'jpeg').
     */
    private function resolveFormat(ThumbnailProfile $profile, string $sourceAbsolutePath): string
    {
        $format = strtolower($profile->format ?? pathinfo($sourceAbsolutePath, PATHINFO_EXTENSION));

        return match ($format) {
            '', 'jpg' => 'jpeg',
            default => $format,
        };
    }
}
