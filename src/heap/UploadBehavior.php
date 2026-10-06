<?php


/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\heap;

use Closure;
use Besnovatyj\Upload\db\AfterCommit;
use Besnovatyj\Upload\heap\Storage\StorageInterface;
use Besnovatyj\Upload\thumbnails\ThumbnailCoordinator;
use Besnovatyj\Upload\thumbnails\ThumbnailDispatcherInterface;
use Besnovatyj\Upload\thumbnails\ThumbnailTarget;
use Besnovatyj\Upload\thumbnails\ThumbnailTask;
use Yii;
use yii\base\Behavior;
use yii\base\InvalidCallException;
use yii\base\InvalidConfigException;
use yii\db\ActiveRecord;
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
 * Файловые операции (сохранение оригинала, удаление старых файлов) и постановка превью выполняются
 * после коммита внешней транзакции ({@see AfterCommit}): при откате диск остаётся согласованным с БД.
 * Когда генерировать превью — сразу или в очереди — решает {@see ThumbnailDispatcherInterface} из DI.
 *
 * @property ActiveRecord $owner
 */
final class UploadBehavior extends Behavior
{
    /** @event Event — событие после сохранения файла (срабатывает после коммита транзакции) */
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

    /** @var bool Ставить генерацию превью при сохранении модели */
    public bool $createThumbsOnSave = true;

    /**
     * @var bool Проверять наличие превью при запросе URL: если превью нет — отдать URL оригинала
     *           и поставить генерацию ({@see ThumbnailCoordinator}). false — URL превью без обращения к ФС.
     */
    public bool $createThumbsOnRequest = true;

    // --- Внутреннее состояние ---

    /** @var UploadedFile|null Захваченный экземпляр загруженного файла */
    private ?UploadedFile $file = null;

    /** @var StorageInterface Экземпляр хранилища из DIC */
    private StorageInterface $storage;

    /** @var ThumbnailCoordinator Постановка генерации превью и URL превью с фолбэком на оригинал */
    private ThumbnailCoordinator $coordinator;

    public function __construct(StorageInterface $storage, ThumbnailCoordinator $coordinator, $config = [])
    {
        $this->storage = $storage;
        $this->coordinator = $coordinator;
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
     * При обновлении с новым файлом — удаляет старый (после коммита).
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
     * Сохраняет файл и ставит генерацию превью после сохранения модели.
     *
     * Сами операции выполняются после коммита транзакции: пути вычисляются сейчас, пока модель
     * в актуальном состоянии, а запись на диск и постановка превью — когда запись точно в БД.
     * Временный файл загрузки живёт до конца запроса, поэтому к моменту коммита он ещё на месте.
     */
    public function afterSave(): void
    {
        if (!($this->file instanceof UploadedFile) || $this->owner->hasErrors()) {
            return;
        }

        $tempPath = $this->file->tempName;
        $this->file = null;

        $relativePath = $this->resolveFilePath();
        $task = $this->createThumbsOnSave ? $this->buildThumbnailTask() : null;
        $owner = $this->owner;

        AfterCommit::run($owner::getDb(), function () use ($relativePath, $tempPath, $task, $owner): void {
            $this->storage->save($relativePath, $tempPath);

            if ($task !== null) {
                $this->coordinator->dispatch($task);
            }

            $owner->trigger(self::EVENT_AFTER_FILE_SAVE);
        });
    }

    /**
     * Удаляет файл и превью при удалении модели (после коммита).
     */
    public function beforeDelete(): void
    {
        $this->deleteFilesAfterCommit($this->currentFilePaths());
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
     * Если превью ещё нет (идёт фоновая генерация, кеш статики очищен), возвращается URL оригинала,
     * а генерация ставится в очередь — посетитель всегда видит правильное изображение.
     * URL готового превью несёт версию `?v=<mtime>` (см. {@see ThumbnailCoordinator}).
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

        $relativePath = $behavior->resolveThumbPath($profile);

        $isKnownProfile = $behavior->findProfile($profile) !== null;
        if (!$isKnownProfile) {
            // Задание такой путь не создаст, а сторож считал бы его вечно пропавшим.
            Yii::warning("UploadBehavior: профиль превью '$profile' не настроен для атрибута '$attribute'.", __METHOD__);
        }

        if (!$isKnownProfile || !$behavior->createThumbsOnRequest) {
            return $behavior->storage->getUrl($relativePath);
        }

        return $behavior->coordinator->url($relativePath, $behavior->buildThumbnailTask(...));
    }

    /**
     * Готово ли превью профиля (файл превью есть в хранилище).
     *
     * Для интерфейсов, которым нужно показать статус генерации (например, админский виджет коллекции).
     *
     * @param string $attribute Имя атрибута
     * @param string $profile Имя профиля превью
     * @return bool
     */
    public function hasThumb(string $attribute, string $profile = 'thumb'): bool
    {
        $behavior = self::findBehavior($this->owner, $attribute);
        if (!$this->owner->{$attribute}) {
            return false;
        }

        return $behavior->storage->exists($behavior->resolveThumbPath($profile));
    }

    /**
     * Задание на генерацию всех превью файла записи или null, если файла или профилей нет.
     *
     * Статический вход для сервисов (прогрев, повтор из журнала сбоев), работающих с моделью снаружи.
     *
     * @param ActiveRecord $model Запись с UploadBehavior
     * @param string $attribute Имя атрибута
     * @param bool $force Пересоздать существующие превью
     * @throws InvalidCallException Если у модели нет UploadBehavior для атрибута
     */
    public static function thumbnailTaskOf(ActiveRecord $model, string $attribute, bool $force = false): ?ThumbnailTask
    {
        $behavior = self::findBehavior($model, $attribute);
        if (!$model->{$attribute} || $behavior->thumbnails === []) {
            return null;
        }

        return $behavior->buildThumbnailTask($force);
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
     * Задание на генерацию всех превью текущего файла.
     *
     * Пути вычисляются сейчас, по текущему состоянию модели: воркеру не нужны ни модель, ни БД.
     *
     * @param bool $force Пересоздать существующие превью
     */
    private function buildThumbnailTask(bool $force = false): ThumbnailTask
    {
        $targets = array_map(
            fn(ThumbnailProfile $profile): ThumbnailTarget => new ThumbnailTarget($profile, $this->resolveThumbPath($profile->name)),
            $this->thumbnails,
        );

        return new ThumbnailTask($this->resolveFilePath(), $targets, $force);
    }

    /**
     * Относительные пути файлов текущей записи (оригинал + все превью).
     *
     * @return string[]
     */
    private function currentFilePaths(): array
    {
        if (!$this->owner->{$this->attribute}) {
            return [];
        }

        $paths = [$this->resolveFilePath()];
        foreach ($this->thumbnails as $profile) {
            $paths[] = $this->resolveThumbPath($profile->name);
        }

        return $paths;
    }

    /**
     * Удаляет файлы после коммита транзакции; при откате файлы остаются на месте.
     *
     * @param string[] $paths Относительные пути
     */
    private function deleteFilesAfterCommit(array $paths): void
    {
        if ($paths === []) {
            return;
        }

        AfterCommit::run($this->owner::getDb(), function () use ($paths): void {
            foreach ($paths as $path) {
                $this->storage->delete($path);
            }
        });
    }

    /**
     * Удаляет файлы старой версии записи (при обновлении, после коммита).
     *
     * Пути берутся из записи в БД, а не из owner: в owner атрибут уже содержит новый файл.
     * Если новый файл ляжет по тому же пути, порядок сохранится: удаление зарегистрировано
     * в beforeSave раньше, чем сохранение в afterSave.
     */
    private function deleteOldFiles(): void
    {
        /** @var ActiveRecord|null $oldModel */
        $oldModel = $this->owner::findOne($this->owner->getPrimaryKey());
        if ($oldModel === null) {
            return;
        }

        $oldBehavior = self::findBehavior($oldModel, $this->attribute);
        $this->deleteFilesAfterCommit($oldBehavior->currentFilePaths());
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
