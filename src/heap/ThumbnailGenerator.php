<?php


/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\heap;

use Besnovatyj\Upload\heap\Storage\StorageInterface;
use Besnovatyj\Upload\thumbnails\ThumbnailReport;
use Besnovatyj\Upload\thumbnails\ThumbnailTarget;
use Besnovatyj\Upload\thumbnails\ThumbnailTask;
use Imagine\Image\ImageInterface;
use Imagine\Image\ImagineInterface;
use Throwable;
use Yii;
use yii\base\InvalidConfigException;
use yii\imagine\BaseImage;
use yii\imagine\Image;

/**
 * Генератор превью изображений.
 *
 * Ничего не знает о Yii2-моделях или behavior-ах — чистый сервис обработки изображений.
 * Делегирует файловые операции хранилищу (StorageInterface).
 *
 * Глобальное состояние yii2-imagine (`Image::$driver`) не трогает: оригинал открывается собственным
 * экземпляром Imagine, а в `Image::thumbnail()`/`Image::resize()` передаётся уже открытый
 * `ImageInterface` — в этом случае хелперы сами драйвер не выбирают (режим THUMBNAIL_OUTBOUND,
 * которым пользуется Crop, к `Image::getImagine()` не обращается). Оригинал открывается один раз
 * на все профили задания.
 */
final class ThumbnailGenerator
{
    private readonly StorageInterface $storage;
    private readonly string $driver;
    private ?ImagineInterface $imagine = null;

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
     * Генерирует превью по заданию.
     *
     * Существующие превью пропускаются, в режиме `force` — пересоздаются.
     * Ошибка одного профиля не останавливает генерацию остальных и попадает в отчёт.
     */
    public function generate(ThumbnailTask $task): ThumbnailReport
    {
        if (!$this->storage->exists($task->sourcePath)) {
            Yii::warning("Оригинал не найден: $task->sourcePath", __METHOD__);
            return new ThumbnailReport(sourceMissing: true);
        }

        $ready = [];
        $pending = [];
        foreach ($task->targets as $target) {
            if (!$task->force && $this->storage->exists($target->path)) {
                $ready[] = $target->path;
            } else {
                $pending[] = $target;
            }
        }

        if ($pending === []) {
            return new ThumbnailReport(ready: $ready);
        }

        $sourceAbsolutePath = $this->storage->getAbsolutePath($task->sourcePath);

        try {
            $source = $this->getImagine()->open($sourceAbsolutePath);
        } catch (Throwable $e) {
            $message = "Не удалось открыть оригинал $task->sourcePath: {$e->getMessage()}";
            Yii::error($message, __METHOD__);
            $failed = [];
            foreach ($pending as $target) {
                $failed[$target->path] = $message;
            }
            return new ThumbnailReport(ready: $ready, failed: $failed);
        }

        $failed = [];
        foreach ($pending as $target) {
            $error = $this->generateOne($source, $sourceAbsolutePath, $target, $task->force);
            if ($error === null) {
                $ready[] = $target->path;
            } else {
                $failed[$target->path] = $error;
            }
        }

        return new ThumbnailReport(ready: $ready, failed: $failed);
    }

    /**
     * Генерирует одно превью.
     *
     * @return string|null Сообщение об ошибке или null при успехе
     */
    private function generateOne(ImageInterface $source, string $sourceAbsolutePath, ThumbnailTarget $target, bool $force): ?string
    {
        $profile = $target->profile;

        if ($profile->width <= 0 || $profile->height <= 0) {
            $message = "Невалидные размеры профиля '$profile->name': {$profile->width}x$profile->height";
            Yii::warning($message, __METHOD__);
            return $message;
        }

        $tempPath = null;
        try {
            if ($force) {
                $this->storage->delete($target->path);
            }

            $image = $profile->mode === ThumbnailMode::Crop
                ? Image::thumbnail($source, $profile->width, $profile->height)
                : Image::resize($source, $profile->width, $profile->height);

            // Сохраняем во временный файл, затем через storage.
            // Формат задаём ЯВНО (а не расширением пути): tempnam() даёт файл без расширения,
            // по которому imagine не смог бы определить энкодер. Формат профиля (webp/avif/...)
            // переопределяет формат оригинала.
            $tempPath = tempnam(sys_get_temp_dir(), 'thumb_');
            $image->save($tempPath, [
                'format' => $this->resolveFormat($profile, $sourceAbsolutePath),
                'quality' => $profile->quality,
            ]);

            $this->storage->save($target->path, $tempPath);

            Yii::info("Превью создано: $target->path (профиль: $profile->name)", __METHOD__);
            return null;
        } catch (Throwable $e) {
            $message = "Ошибка генерации превью '$profile->name' ($target->path): {$e->getMessage()}";
            Yii::error($message, __METHOD__);
            return $message;
        } finally {
            if (is_string($tempPath) && is_file($tempPath)) {
                @unlink($tempPath);
            }
        }
    }

    /**
     * Собственный экземпляр Imagine под настроенный драйвер (лениво, один на генератор).
     *
     * @throws InvalidConfigException
     */
    private function getImagine(): ImagineInterface
    {
        return $this->imagine ??= match ($this->driver) {
            BaseImage::DRIVER_IMAGICK => new \Imagine\Imagick\Imagine(),
            BaseImage::DRIVER_GMAGICK => new \Imagine\Gmagick\Imagine(),
            BaseImage::DRIVER_GD2 => new \Imagine\Gd\Imagine(),
            default => throw new InvalidConfigException("ThumbnailGenerator: неизвестный драйвер '$this->driver'."),
        };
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
