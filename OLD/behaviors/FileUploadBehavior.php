<?php


/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

namespace common\components\upload\behaviors;

use Besnovatyj\Helpers\FilesystemHelper;
use Exception;
use ReflectionClass;
use ReflectionException;
use Yii;
use yii\base\InvalidCallException;
use yii\base\InvalidConfigException;
use yii\db\ActiveRecord;
use yii\helpers\ArrayHelper;
use yii\helpers\FileHelper;
use yii\helpers\VarDumper;
use yii\web\UploadedFile;

/**
 * UploadBehavior автоматически загружает файл и заполняет указанный атрибут значением имени загруженного файла.
 * @property ActiveRecord $owner
 */
class FileUploadBehavior extends \yii\base\Behavior
{
    /** @event Event - событие, которое триггерится после загрузки файла. */
    public const string EVENT_AFTER_FILE_SAVE = 'afterFileSave';

    /** @var string - Имя атрибута, содержащего вложение. */
    public string $attribute = 'file';

    /** @var string|null - Псевдоним пути или шаблон пути к каталогу, в котором следует сохранять файлы. */
    public string|null $filePath = null; // '@webroot/uploads/[[pk]].[[extension]]';

    /** @var string|null - Псевдоним пути или шаблон URL для сохраненного файла. */
    public string|null $fileUrl = null; // '/uploads/[[pk]].[[extension]]';

    /** @var boolean|callable Генерация уникального имени для загруженного файла. */
    public $generateNewName = false;

    /** @var bool - Разрешить удаление старых файлов, если атрибут пуст во время обновления. */
    public bool $deleteOldOnEmpty = false;

    /** @var int - Разрешения для созданных каталогов (по умолчанию: 0755 для большей безопасности). */
    public int $directoryPermissions = 0755;

    /** @var UploadedFile|null - Экземпляр загруженного файла. */
    protected UploadedFile|null $file = null;

    /**
     * Initializes the behavior and validates configuration.
     * @throws InvalidConfigException
     */
    public function init(): void
    {
        parent::init();

        if ($this->filePath === null) {
            throw new InvalidConfigException('The "filePath" property must be set.');
        }
        if ($this->fileUrl === null) {
            throw new InvalidConfigException('The "fileUrl" property must be set.');
        }
    }

    /**
     * Declares the events this behavior listens to.
     * @return array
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

    /**
     * Handles validation before the model is validated.
     * @throws Exception
     */
    public function beforeValidate(): void
    {
        if ($this->owner->{$this->attribute} instanceof UploadedFile) {
            $this->file = $this->owner->{$this->attribute};
            return;
        }
        $this->file = UploadedFile::getInstance($this->owner, $this->attribute);
        if (empty($this->file)) {
            $this->file = UploadedFile::getInstanceByName($this->attribute);
        }
        if ($this->file instanceof UploadedFile) {
            $this->owner->{$this->attribute} = $this->file;
        }
    }

    /**
     * Обрабатываем случаи обновления модели
     *
     * @throws ReflectionException
     * @throws Exception
     */
    public function beforeSave(): void
    {
        if ($this->file instanceof UploadedFile) {
            // Загрузили новый файл
            if (!$this->owner->isNewRecord) {
                // Если новый файл загружен, то старый удаляем (при обновлении)
                /** @var ActiveRecord $oldModel */
                $oldModel = $this->owner->findOne($this->owner->primaryKey);
                $behavior = static::getInstance($oldModel, $this->attribute);
                $behavior->cleanFiles();
            }
            // Если новый загружен, то его имя присваиваем в аттрибут (и при обновлении и при вставке)
            $this->owner->{$this->attribute} = implode('.',
                array_filter([$this->file->baseName, $this->file->extension])
            );
        } else {
            // Не загружали новый файл.
            if (!$this->owner->isNewRecord && empty($this->owner->{$this->attribute})) {
                if ($this->deleteOldOnEmpty) {
                    // Если при обновлении модели без загрузки нового файла, надо удалять старый файл
                    /** @var ActiveRecord $oldModel */
                    $oldModel = $this->owner->findOne($this->owner->primaryKey);
                    $behavior = static::getInstance($oldModel, $this->attribute);
                    $behavior->cleanFiles();
                    $this->owner->{$this->attribute} = null;
                } else {
                    // Если при обновлении модели без загрузки нового файла, надо сохранить старый файл
                    $this->owner->{$this->attribute} = ArrayHelper::getValue($this->owner->oldAttributes, $this->attribute, null);
                }
            }
        }
    }

    /**
     * Returns an instance of the behavior for the specified model and attribute.
     * Возвращает экземпляр поведения для указанного объекта и атрибута.
     *
     * @param ActiveRecord $model
     * @param string $attribute
     * @return static
     */
    protected static function getInstance(ActiveRecord $model, string $attribute): static
    {
        foreach ($model->behaviors as $behavior) {
            if ($behavior instanceof self && $behavior->attribute === $attribute) {
                return $behavior;
            }
        }

        throw new InvalidCallException('Missing behavior for attribute ' . VarDumper::dumpAsString($attribute));
    }

    /**
     * Resolves placeholders in the path and sanitizes the result.
     *
     * @param string $path
     * @return string
     * @throws ReflectionException
     * @throws Exception
     */
    protected function resolvePath(string $path): string
    {
        $path = Yii::getAlias($path);

        if ($this->owner->{$this->attribute} === null) {
            return '';
        }

        $pi = pathinfo($this->owner->{$this->attribute});
        // Если загружаем, то из `UploadedFile`, иначе из строки с именем файла в аттрибуте хозяина поведения
        $extension = ($this->file instanceof UploadedFile) ? $this->file->getExtension() : ArrayHelper::getValue($pi, 'extension');
        $fileName = ($this->file instanceof UploadedFile) ? $this->getFileName($this->file) : ArrayHelper::getValue($pi, 'filename');

        $resolvedPath = preg_replace_callback('|\[\[([\w_/]+)\]\]|', function ($matches) use ($fileName, $extension) {
            $name = $matches[1];
            switch ($name) {
                case 'extension':
                    return $extension;
                case 'filename':
                    return $fileName;
                case 'basename':
                    return implode('.', array_filter([$fileName, $extension]));
                case 'model':
                    $r = new ReflectionClass($this->owner::class);
                    return lcfirst($r->getShortName());
                case 'attribute':
                    return lcfirst($this->attribute);
                case 'id':
                case 'pk':
                    $pk = implode('_', $this->owner->getPrimaryKey(true));
                    return lcfirst($pk);
                case 'id_path':
                    return static::makeIdPath($this->owner->getPrimaryKey());
                case 'parent_id':
                    // return $this->owner->{$this->parentRelationAttribute}; // было так
                    // Хуйня, это для случая когда загружаемый файл принадлежит, например, объекту Image,
                    // а у Image есть родитель Gallery, вот 'parent_id' должен раскрываться в Gallery::id.
                    return $this->owner->getAttribute('parent_id') ?? '';
            }
            if (preg_match('|^attribute_(\w+)$|', $name, $am)) {
                return $this->owner->{$am[1]} ?? ''; // $am[1] - название аттрибута
            }
            if (preg_match('|^md5_attribute_(\w+)$|', $name, $am)) {
                return md5($this->owner->{$am[1]} ?? ''); // $am[1] - название аттрибута
            }
            return '[[' . $name . ']]';
        }, $path);

        // Санитизация путей после замены placeholders. (недопустимые символы, уязвимости (например, directory traversal))
        return FileHelper::normalizePath($resolvedPath);
    }

    /**
     * Deletes files associated with the attribute.
     *
     * @throws ReflectionException
     */
    protected function cleanFiles(): void
    {
        $path = $this->resolvePath($this->filePath);
        if (is_file($path)) {
            unlink($path);
        }
    }

    /**
     * Creates a hierarchical path based on the ID.
     *
     * @param int|array $id
     * @return string
     */
    protected static function makeIdPath(int|array $id): string
    {
        $id = is_array($id) ? implode('', $id) : $id;
        $length = 10;
        $id = str_pad($id, $length, '0', STR_PAD_RIGHT);
        $result = [];
        for ($i = 0; $i < $length; $i++) {
            $result[] = substr($id, $i, 1);
        }
        return implode('/', $result);
    }

    /**
     * Обработка сохранения файлов после сохранения модели.
     * @throws FileUploadException|ReflectionException
     * @throws Exception
     */
    public function afterSave(): void
    {
        if ($this->file instanceof UploadedFile !== true) {
            return;
        }
        // Сохраняем файл только если хозяин сохранился без ошибок.
        if (!$this->owner->hasErrors()) {

            $path = $this->getUploadedFilePath($this->attribute);
            FilesystemHelper::createDirectoryRecursively(pathinfo($path, PATHINFO_DIRNAME));

            if (!$this->file->saveAs($path)) {
                throw new FileUploadException($this->file->error, 'File saving error.');
            }

            $this->afterUpload();
        }
//        else {
//            $ownerErrors = $this->owner->getErrors();
//            foreach ($ownerErrors as $e) {
//                Yii::$app->session->setFlash('error', VarDumper::dumpAsString($e->getMessage()));
//                Yii::$app->errorHandler->logException($e);
//                Yii::error(VarDumper::dumpAsString($e));
//            }
//        }
    }

    /**
     * Returns the file path for the attribute.
     *
     * @param string $attribute
     * @return string|null
     * @throws ReflectionException
     */
    public function getUploadedFilePath(string $attribute): ?string
    {
        // TODO Если нет файла когда и не должно его быть, то здесь ошибка вылетает..
//        if (!$this->owner->{$attribute}) {
//            throw new InvalidCallException('Not existed attribute ' . VarDumper::dumpAsString($attribute));
//        }

        $behavior = static::getInstance($this->owner, $attribute);
        return $behavior->resolvePath($behavior->filePath);
    }

    /**
     * Deletes files before the model is deleted.
     *
     * @throws ReflectionException
     */
    public function beforeDelete(): void
    {
        $this->cleanFiles();
    }

    /**
     * Generates or sanitizes the file name based on configuration.
     *
     * @param UploadedFile $file
     * @return string
     */
    protected function getFileName(UploadedFile $file): string
    {
        if ($this->generateNewName) {
            return $this->generateNewName instanceof \Closure
                ? call_user_func($this->generateNewName, $file)
                : $this->generateFileName($file);
        } else {
            return $this->sanitize($file->getBaseName());
        }
    }

    /**
     * Generates random filename.
     * @param UploadedFile $file
     * @return string
     */
    protected function generateFileName(UploadedFile $file): string
    {
        return uniqid() . '.' . $file->getExtension();
    }

    /**
     * Sanitizes the filename by replacing unsafe characters.
     *
     * @param string $filename
     * @return string
     */
    protected function sanitize(string $filename): string
    {
        return str_replace([' ', '"', '\'', '&', '/', '\\', '?', '#'], '-', $filename);
    }

    /**
     * This method is invoked after uploading a file.
     * The default implementation raises the [[EVENT_AFTER_UPLOAD]] event.
     * You may override this method to do postprocessing after the file is uploaded.
     * Make sure you call the parent implementation so that the event is raised properly.
     * @throws Exception
     */
    public function afterUpload(): void
    {
        $this->owner->trigger(self::EVENT_AFTER_FILE_SAVE);
    }

    /**
     * Returns the URL for the file associated with the attribute.
     * @param string $attribute
     * @return string|null
     * @throws ReflectionException
     */
    public function getUploadedFileUrl(string $attribute): ?string
    {
        // TODO Если нет файла когда и не должно его быть, то здесь ошибка вылетает..
//        if (!$this->owner->{$attribute}) {
//            throw new InvalidCallException('Not existed attribute ' . VarDumper::dumpAsString($attribute));
//        }

        $behavior = static::getInstance($this->owner, $attribute);
        return $behavior->resolvePath($behavior->fileUrl);
    }

}
