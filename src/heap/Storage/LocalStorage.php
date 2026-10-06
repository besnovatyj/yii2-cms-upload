<?php


/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\heap\Storage;

use Yii;
use yii\base\Component;
use yii\base\InvalidConfigException;

/**
 * Локальное файловое хранилище.
 *
 * Все файловые операции в системе загрузки проходят через этот класс.
 * Ни один другой класс не трогает файловую систему напрямую.
 *
 * Регистрируется в DI-контейнере через Bootstrap::registerDependencies()
 * как реализация StorageInterface.
 */
class LocalStorage extends Component implements StorageInterface
{
    /** @var string Базовый путь хранилища (поддерживает Yii-алиасы, например '@static') */
    public string $basePath = '';

    /** @var string Базовый URL для публичного доступа (например 'https://files.example.com') */
    public string $baseUrl = '';

    /** @var int Права на создаваемые директории */
    public int $directoryPermissions = 0755;

    /**
     * {@inheritdoc}
     * @throws InvalidConfigException
     */
    public function init(): void
    {
        parent::init();

        $this->basePath = rtrim(Yii::getAlias($this->basePath), '/');
        $this->baseUrl = rtrim(Yii::getAlias($this->baseUrl), '/');

        if ($this->basePath === '') {
            throw new InvalidConfigException('LocalStorage: свойство "basePath" должно быть задано.');
        }
    }

    /**
     * {@inheritdoc}
     */
    public function save(string $relativePath, string $sourcePath): void
    {
        $absolutePath = $this->getAbsolutePath($relativePath);
        $directory = dirname($absolutePath);

        if (!is_dir($directory) && !mkdir($directory, $this->directoryPermissions, true) && !is_dir($directory)) {
            throw new StorageException("Не удалось создать директорию: {$directory}");
        }

        if (!copy($sourcePath, $absolutePath)) {
            throw new StorageException("Не удалось сохранить файл: {$absolutePath}");
        }
    }

    /**
     * {@inheritdoc}
     */
    public function delete(string $relativePath): void
    {
        $absolutePath = $this->getAbsolutePath($relativePath);

        if (is_file($absolutePath)) {
            unlink($absolutePath);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function exists(string $relativePath): bool
    {
        return is_file($this->getAbsolutePath($relativePath));
    }

    /**
     * {@inheritdoc}
     */
    public function lastModified(string $relativePath): ?int
    {
        $absolutePath = $this->getAbsolutePath($relativePath);

        // filemtime() берёт данные из stat-кеша PHP, заполненного is_file(): второго обращения к ФС нет.
        return is_file($absolutePath) ? filemtime($absolutePath) : null;
    }

    /**
     * {@inheritdoc}
     */
    public function getAbsolutePath(string $relativePath): string
    {
        return $this->basePath . '/' . ltrim($relativePath, '/');
    }

    /**
     * {@inheritdoc}
     */
    public function getUrl(string $relativePath): string
    {
        return $this->baseUrl . '/' . ltrim($relativePath, '/');
    }
}
