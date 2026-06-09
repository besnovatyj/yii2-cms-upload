<?php


/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\heap;

use Closure;
use Besnovatyj\Upload\heap\Storage\StorageInterface;
use Yii;
use yii\base\Behavior;
use yii\base\InvalidCallException;
use yii\base\InvalidConfigException;
use yii\db\ActiveRecord;
use yii\imagine\BaseImage;
use yii\imagine\Image;
use yii\web\UploadedFile;

/**
 * Behavior загрузки файлов и изображений для ActiveRecord.
 *
 * Единый behavior для файлов и изображений. Если превью не нужны — не указывайте thumbnails.
 *
 * Пример конфигурации (только файл):
 * ```php
 * [
 *     'class' => UploadBehavior::class,
 *     'attribute' => 'document',
 *     'pathTemplate' => 'documents/{attr.user_id}/{pk}.{extension}',
 * ]
 * ```
 *
 * Пример конфигурации (изображение с превью):
 * ```php
 * [
 *     'class' => UploadBehavior::class,
 *     'attribute' => 'photo',
 *     'pathTemplate' => 'origin/users/{attr.user_id}/{pk}.{extension}',
 *     'thumbnails' => [
 *         new ThumbnailProfile('admin', width: 100, height: 70),
 *         new ThumbnailProfile('thumb', width: 370, height: 370, format: 'webp'),
 *     ],
 *     'thumbPathTemplate' => 'cache/users/{attr.user_id}/{profile}_{pk}.{extension}',
 * ]
 * ```
 *
 * @property ActiveRecord $owner
 */
final class UploadBehavior extends Behavior
{
    /** @event Event — событие после сохранения файла */
    public const string EVENT_AFTER_FILE_SAVE = 'afterFileSave';

    // --- Конфигурация ---

    /** @var string Имя атрибута модели для файла */
    public string $attribute = 'file';

    /** @var string Шаблон относительного пути для сохранения файла */
    public string $pathTemplate = '';

    /** @var bool Удалять старый файл, если атрибут пуст при обновлении */
    public bool $deleteOnEmpty = false;

    /** @var Closure|bool Генерация имени: true = uniqid, Closure = кастом, false = оригинальное (с санитизацией) */
    public Closure|bool $generateName = false;

    /** @var ThumbnailProfile[] Профили превью (пусто = без превью) */
    public array $thumbnails = [];

    /** @var string|null Шаблон относительного пути для превью (обязателен если thumbnails не пуст) */
    public ?string $thumbPathTemplate = null;

    /** @var bool Генерировать превью при сохранении модели */
    public bool $createThumbsOnSave = true;

    /** @var bool Генерировать превью при первом запросе URL */
    public bool $createThumbsOnRequest = true;

    /** @var string Драйвер обработки изображений: Image::DRIVER_IMAGICK, Image::DRIVER_GD2 или Image::DRIVER_GMAGICK */
    public string $imageDriver = BaseImage::DRIVER_IMAGICK;

    // --- Внутреннее состояние ---

    /** @var UploadedFile|null Захваченный экземпляр загруженного файла */
    private ?UploadedFile $file = null;

    /** @var StorageInterface Экземпляр хранилища из DIC */
    private StorageInterface $storage;

    public function __construct(StorageInterface $storage, $config = [])
    {
        $this->storage = $storage;
        parent::__construct($config);
    }

    /**
     * {@inheritdoc}
     * @throws InvalidConfigException
     */
    public function init(): void
    {
        parent::init();

        if ($this->pathTemplate === '') {
            throw new InvalidConfigException('UploadBehavior: свойство "pathTemplate" должно быть задано.');
        }
        if (!empty($this->thumbnails) && $this->thumbPathTemplate === null) {
            throw new InvalidConfigException('UploadBehavior: свойство "thumbPathTemplate" обязательно при наличии thumbnails.');
        }
    }

    /**
     * {@inheritdoc}
     */
    public function events(): array
    {
        return [
            ActiveRecord::EVENT_BEFORE_VALIDATE => 'beforeValidate',
            ActiveRecord::EVENT_BEFORE_INSERT => 'beforeSave',
            ActiveRecord::EVENT_BEFORE_UPDATE => 'beforeSave',
            ActiveRecord::EVENT_AFTER_INSERT => 'afterSave',
            ActiveRecord::EVENT_AFTER_UPDATE => 'afterSave',
            ActiveRecord::EVENT_BEFORE_DELETE => 'beforeDelete',
        ];
    }

    // ==================== Lifecycle хуки ====================

    /**
     * Захватывает UploadedFile из запроса перед валидацией.
     */
    public function beforeValidate(): void
    {
        if ($this->owner->{$this->attribute} instanceof UploadedFile) {
            $this->file = $this->owner->{$this->attribute};
            return;
        }

        $this->file = UploadedFile::getInstance($this->owner, $this->attribute);
        if ($this->file === null) {
            $this->file = UploadedFile::getInstanceByName($this->attribute);
        }

        if ($this->file instanceof UploadedFile) {
            $this->owner->{$this->attribute} = $this->file;
        }
    }

    /**
     * Подготавливает имя файла перед сохранением модели.
     * При обновлении с новым файлом — удаляет старый.
     */
    public function beforeSave(): void
    {
        if ($this->file instanceof UploadedFile) {
            // Новый файл загружен
            if (!$this->owner->getIsNewRecord()) {
                $this->deleteOldFiles();
            }
            $this->owner->{$this->attribute} = $this->resolveFileName($this->file);
        } else {
            // Новый файл НЕ загружен
            if (!$this->owner->getIsNewRecord() && empty($this->owner->{$this->attribute})) {
                if ($this->deleteOnEmpty) {
                    $this->deleteOldFiles();
                    $this->owner->{$this->attribute} = null;
                } else {
                    // Восстанавливаем старое значение
                    $this->owner->{$this->attribute} = $this->owner->getOldAttribute($this->attribute);
                }
            }
        }
    }

    /**
     * Физически сохраняет файл и генерирует превью после сохранения модели.
     *
     * @throws FileUploadException
     */
    public function afterSave(): void
    {
        if (!($this->file instanceof UploadedFile) || $this->owner->hasErrors()) {
            return;
        }

        $relativePath = $this->resolveFilePath();

        // Сохраняем загруженный файл через storage
        $tempPath = $this->file->tempName;
        $this->storage->save($relativePath, $tempPath);

        // Генерируем превью если нужно
        if ($this->createThumbsOnSave && !empty($this->thumbnails)) {
            $this->generateThumbnails();
        }

        $this->owner->trigger(self::EVENT_AFTER_FILE_SAVE);
        $this->file = null;
    }

    /**
     * Удаляет файл и превью перед удалением модели.
     */
    public function beforeDelete(): void
    {
        $this->deleteCurrentFiles();
    }

    // ==================== Публичный API ====================

    /**
     * Возвращает публичный URL загруженного файла.
     *
     * @param string $attribute Имя атрибута
     * @param string|null $emptyUrl URL по умолчанию, если файл не загружен
     * @return string|null
     */
    public function getUploadUrl(string $attribute, ?string $emptyUrl = null): ?string
    {
        $behavior = self::findBehavior($this->owner, $attribute);
        if (!$this->owner->{$attribute}) {
            return $emptyUrl;
        }
        $relativePath = $behavior->resolveFilePath();
        return $behavior->storage->getUrl($relativePath);
    }

    /**
     * Возвращает абсолютный путь к загруженному файлу.
     *
     * @param string $attribute Имя атрибута
     * @return string|null
     */
    public function getUploadPath(string $attribute): ?string
    {
        $behavior = self::findBehavior($this->owner, $attribute);
        if (!$this->owner->{$attribute}) {
            return null;
        }
        $relativePath = $behavior->resolveFilePath();
        return $behavior->storage->getAbsolutePath($relativePath);
    }

    /**
     * Возвращает публичный URL превью.
     *
     * @param string $attribute Имя атрибута
     * @param string $profile Имя профиля превью
     * @param string|null $emptyUrl URL по умолчанию, если файл не загружен
     * @return string|null
     */
    public function getThumbUrl(string $attribute, string $profile = 'thumb', ?string $emptyUrl = null): ?string
    {
        $behavior = self::findBehavior($this->owner, $attribute);
        if (!$this->owner->{$attribute}) {
            return $emptyUrl;
        }

        // Генерируем превью по запросу, если нужно
        if ($behavior->createThumbsOnRequest && !empty($behavior->thumbnails)) {
            $behavior->generateThumbnails();
        }

        $relativePath = $behavior->resolveThumbPath($profile);
        return $behavior->storage->getUrl($relativePath);
    }

    /**
     * Возвращает абсолютный путь к превью.
     *
     * @param string $attribute Имя атрибута
     * @param string $profile Имя профиля превью
     * @return string|null
     */
    public function getThumbPath(string $attribute, string $profile = 'thumb'): ?string
    {
        $behavior = self::findBehavior($this->owner, $attribute);
        if (!$this->owner->{$attribute}) {
            return null;
        }
        $relativePath = $behavior->resolveThumbPath($profile);
        return $behavior->storage->getAbsolutePath($relativePath);
    }

    // ==================== Внутренние методы ====================

    /**
     * Определяет имя файла для сохранения в атрибут модели.
     *
     * @param UploadedFile $file Загруженный файл
     * @return string Имя файла с расширением
     */
    private function resolveFileName(UploadedFile $file): string
    {
        $extension = $file->getExtension();

        if ($this->generateName instanceof Closure) {
            $name = ($this->generateName)($file);
        } elseif ($this->generateName === true) {
            return NameGenerator::unique($extension);
        } else {
            $name = NameGenerator::sanitize($file->getBaseName());
        }

        return implode('.', array_filter([$name, $extension]));
    }

    /**
     * Разрешает относительный путь к файлу через PathResolver.
     *
     * @return string Относительный путь
     */
    private function resolveFilePath(): string
    {
        [$filename, $extension] = $this->parseAttributeValue();
        return PathResolver::resolve($this->pathTemplate, $this->owner, $this->attribute, $extension, $filename);
    }

    /**
     * Разрешает относительный путь к превью через PathResolver.
     *
     * @param string $profile Имя профиля
     * @return string Относительный путь
     */
    private function resolveThumbPath(string $profile): string
    {
        [$filename, $extension] = $this->parseAttributeValue();

        // Формат профиля (webp/avif/...) переопределяет {extension} оригинала в пути превью.
        $extension = $this->findProfile($profile)?->format ?? $extension;

        return PathResolver::resolve($this->thumbPathTemplate, $this->owner, $this->attribute, $extension, $filename, $profile);
    }

    /**
     * Находит профиль превью по имени.
     */
    private function findProfile(string $name): ?ThumbnailProfile
    {
        foreach ($this->thumbnails as $profile) {
            if ($profile->name === $name) {
                return $profile;
            }
        }
        return null;
    }

    /**
     * Извлекает имя файла и расширение из текущего значения атрибута.
     *
     * @return array{string, string|null} [filename, extension]
     */
    private function parseAttributeValue(): array
    {
        $value = $this->owner->{$this->attribute};
        if ($value === null || $value === '') {
            return ['', null];
        }

        $info = pathinfo($value);
        return [$info['filename'] ?? '', $info['extension'] ?? null];
    }

    /**
     * Генерирует превью для текущего файла.
     */
    private function generateThumbnails(): void
    {
        $filePath = $this->resolveFilePath();
        $sourceAbsolutePath = $this->storage->getAbsolutePath($filePath);

        $generator = new ThumbnailGenerator($this->storage, $this->imageDriver);
        $generator->generate(
            $sourceAbsolutePath,
            $this->thumbnails,
            fn(ThumbnailProfile $profile): string => $this->resolveThumbPath($profile->name),
        );
    }

    /**
     * Удаляет файлы текущей записи (оригинал + все превью).
     */
    private function deleteCurrentFiles(): void
    {
        if (!$this->owner->{$this->attribute}) {
            return;
        }

        $this->storage->delete($this->resolveFilePath());

        foreach ($this->thumbnails as $profile) {
            $this->storage->delete($this->resolveThumbPath($profile->name));
        }
    }

    /**
     * Удаляет файлы старой версии записи (при обновлении).
     */
    private function deleteOldFiles(): void
    {
        /** @var ActiveRecord|null $oldModel */
        $oldModel = $this->owner::findOne($this->owner->getPrimaryKey());
        if ($oldModel === null) {
            return;
        }

        $oldBehavior = self::findBehavior($oldModel, $this->attribute);
        $oldBehavior->deleteCurrentFiles();
    }

    /**
     * Находит behavior для указанного атрибута на модели.
     *
     * @param ActiveRecord $model
     * @param string $attribute
     * @return self
     */
    private static function findBehavior(ActiveRecord $model, string $attribute): self
    {
        foreach ($model->getBehaviors() as $behavior) {
            if ($behavior instanceof self && $behavior->attribute === $attribute) {
                return $behavior;
            }
        }

        throw new InvalidCallException("UploadBehavior для атрибута '{$attribute}' не найден.");
    }
}
