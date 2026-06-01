<?php


/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

namespace common\components\upload\behaviors;

use Besnovatyj\Helpers\FilesystemHelper;
use Exception;
use ReflectionException;
use Yii;
use yii\base\InvalidConfigException;
use yii\db\ActiveRecord;
use yii\helpers\ArrayHelper;
use yii\helpers\FileHelper;
use yii\imagine\Image;

/**
 * ImageUploadBehavior extends FileUploadBehavior to handle image uploads and thumbnail generation.
 *
 * @property ActiveRecord $owner
 */
class ImageUploadBehavior extends FileUploadBehavior
{
    /** @var string Name of attribute which holds the image. */
    public string $attribute = 'image';

    /** @var int Качество по умолчанию, если не задано индивидуально в $this->thumbs */
    public int $quality = 80;

    /** @var bool Whether to create thumbnails when saving the model. */
    public bool $createThumbsOnSave = true;

    /** @var bool Whether to create thumbnails on request. */
    public bool $createThumbsOnRequest = true;

    /**
     * (old value) @var array Thumbnail profiles, array of [width, height, quality, ... Imagine options]
     * @var array Thumbnail profiles, where each profile is an array with:
     * - `width`: int, required, thumbnail width.
     * - `height`: int, required, thumbnail height.
     * - `quality`: int, optional, quality (0-100, defaults to $this->quality).
     * - `thumbsType`: string, optional, either 'thumbnail' (crop) or 'resize' (scale).
     */
    public array $thumbs = [];

    /** @var string|null Path template for thumbnails. Please use the [[profile]] placeholder. */
    public string|null $thumbPath = null; // '@webroot/images/[[profile]]_[[pk]].[[extension]]';

    /** @var string|null URL template for thumbnails. Please use the [[profile]] placeholder. */
    public string|null $thumbUrl = null; //  '/images/[[profile]]_[[pk]].[[extension]]';

    /** @var string|null Default path for the original image. */
    public string|null $filePath = null; // '@webroot/images/[[pk]].[[extension]]';

    /** @var string|null Default URL for the original image. */
    public string|null $fileUrl = null; // '/images/[[pk]].[[extension]]';

    /**
     * Initializes the behavior and validates configuration.
     *
     * @throws InvalidConfigException
     */
    public function init(): void
    {
        parent::init();
        // Обязательно должны существовать $thumbPath, $thumbUrl, ($filePath, $fileUrl, $attribute - проверяются в parent).
        if ($this->thumbPath === null) {
            throw new InvalidConfigException('The "thumbPath" property must be set.');
        }
        if ($this->thumbUrl === null) {
            throw new InvalidConfigException('The "thumbUrl" property must be set.');
        }
        if ($this->createThumbsOnSave && empty($this->thumbs)) {
            // Если генерим превью при создании записи, хотя бы один профиль должен существовать в настройках поведения.
            throw new InvalidConfigException('At least one profile must be defined in "thumbs" when createThumbsOnSave is enabled.');
        }
        if ($this->quality < 0 || $this->quality > 100) {
            throw new InvalidConfigException('The "quality" property must be between 0 and 100.');
        }
    }

    /**
     * Returns the URL for the image, or a fallback if the attribute is empty.
     *
     * @param string $attribute
     * @param string|null $emptyUrl
     * @return string|null
     * @throws ReflectionException
     */
    public function getImageFileUrl(string $attribute, ?string $emptyUrl = null): ?string
    {
        return $this->owner->{$attribute} ? $this->getUploadedFileUrl($attribute) : $emptyUrl;
    }

    /**
     * Returns the URL for a thumbnail, generating it if needed.
     *
     * @param string $attribute
     * @param string $profile
     * @param string|null $emptyUrl
     * @return string|null
     * @throws Exception|ReflectionException
     */
    public function getThumbFileUrl(string $attribute, string $profile = 'thumb', ?string $emptyUrl = null): ?string
    {
        if (!$this->owner->{$attribute}) {
            return $emptyUrl;
        }
        $behavior = static::getInstance($this->owner, $attribute);
        if ($behavior->createThumbsOnRequest) {
            $behavior->createThumbs();
        }
        return $behavior->resolveProfilePath($behavior->thumbUrl, $profile);
    }

    /**
     * Returns the file path for a thumbnail.
     *
     * @param string $attribute
     * @param string $profile
     * @return string
     * @throws ReflectionException
     */
    protected function getThumbFilePath(string $attribute, string $profile = 'thumb'): string
    {
        // TODO Если нет файла когда и не должно его быть, то здесь ошибка вылетает..
//        if (!$this->owner->{$attribute}) {
//            throw new InvalidCallException('Not existed attribute ' . VarDumper::dumpAsString($attribute));
//        }

        $behavior = static::getInstance($this->owner, $attribute);
        return $behavior->resolveProfilePath($behavior->thumbPath, $profile);
    }

    /**
     * Resolves placeholders in the path, including [[profile]].
     *
     * @param string $path
     * @param string $profile
     * @return string
     * @throws ReflectionException
     */
    protected function resolveProfilePath(string $path, string $profile): string
    {
        $path = $this->resolvePath($path);
        $resolvedPath = str_replace('[[profile]]', $profile, $path);
        return FileHelper::normalizePath($resolvedPath);
        // =============== OLD Variant
//        return preg_replace_callback('|\[\[([\w\_/]+)\]\]|', static function ($matches) use ($profile) {
//            $name = $matches[1];
//            return match ($name) {
//                'profile' => $profile,
//                default => '[[' . $name . ']]',
//            };
//        }, $path);
        // ===============
    }

    /**
     * Creates image thumbnails based on defined profiles.
     *
     * @throws Exception|ReflectionException
     * @throws Exception
     */
    public function createThumbs(): void
    {
        // TODO Метод createThumbs не обрабатывает возможные ошибки, связанные с библиотекой Imagine
        //  (например, если изображение повреждено). Рекомендация: Добавить try-catch блок для обработки исключений и логирования ошибок.
        //  Для больших изображений или множества thumbnails метод createThumbs может быть ресурсоёмким.
        //  Рассмотрите возможность асинхронной обработки (например, через очереди задач, такие как Yii Queue).
        $path = $this->getUploadedFilePath($this->attribute);

        if (!is_file($path)) {
            Yii::warning("Source file not found: {$path}", __METHOD__);
            return;
        }

        Image::$driver = Image::DRIVER_IMAGICK;

        foreach ($this->thumbs as $profile => $config) {

            $width = ArrayHelper::getValue($config, 'width');
            $height = ArrayHelper::getValue($config, 'height');
            $quality = ArrayHelper::getValue($config, 'quality', $this->quality);
            $thumbsType = ArrayHelper::getValue($config, 'thumbsType', 'resize');

            if ($width <= 0 || $height <= 0) {
                Yii::warning("Invalid dimensions for profile {$profile}: width={$width}, height={$height}", __METHOD__);
                continue;
            }

            $thumbPath = $this->getThumbFilePath($this->attribute, $profile);
            if (!is_file($thumbPath)) {
                // !is_file($thumbPath) - чтобы не перезаписывать каждый раз.
                $dirname = pathinfo($thumbPath, PATHINFO_DIRNAME);
                if (!is_dir($dirname)) {
                    FilesystemHelper::createDirectoryRecursively($dirname);
                }
                $image = $thumbsType === 'thumbnail'
                    ? Image::thumbnail($path, $width, $height)
                    : Image::resize($path, $width, $height);
                $image->save($thumbPath, ['quality' => $quality]);
                Yii::info("Thumbnail created: {$thumbPath} (profile: {$profile})", __METHOD__);
            }
        }
    }


    /**
     * Переопределяет родительский метод, добавляя очистку от thumbnails.
     * @throws ReflectionException
     */
    protected function cleanFiles(): void
    {
        parent::cleanFiles();
        foreach (array_keys($this->thumbs) as $profile) {
            $path = $this->getThumbFilePath($this->attribute, $profile);
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * Invoked after uploading an image, creating thumbnails if configured.
     *
     * @throws Exception|ReflectionException
     * @throws Exception
     */
    public function afterUpload(): void
    {
        parent::afterUpload();
        if ($this->createThumbsOnSave) {
            $this->createThumbs();
        }
    }
}
