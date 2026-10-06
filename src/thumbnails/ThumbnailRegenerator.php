<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\thumbnails;

use Besnovatyj\Upload\heap\UploadBehavior;
use Besnovatyj\Upload\queue\RegenerateThumbnailsJob;
use InvalidArgumentException;
use yii\db\ActiveRecord;
use yii\queue\Queue;

/**
 * Прогрев и перегенерация превью всех записей модели.
 *
 * Единая логика для кнопок в админке и консольной команды. Веб-запрос вызывает {@see enqueue()} —
 * в очередь уходит одно лёгкое задание; обход записей ({@see run()}) выполняет воркер.
 */
final readonly class ThumbnailRegenerator
{
    /** Размер пачки при обходе записей */
    private const int BATCH_SIZE = 200;

    public function __construct(
        private Queue $queue,
        private ThumbnailDispatcherInterface $dispatcher,
    ) {
    }

    /**
     * Ставит в очередь прогрев (или перегенерацию) превью всех записей модели.
     *
     * @param string $modelClass FQCN ActiveRecord-модели с UploadBehavior
     * @param string $attribute Атрибут файла
     * @param bool $force Пересоздать существующие превью (после смены размеров профиля)
     * @throws InvalidArgumentException Если класс не является ActiveRecord
     */
    public function enqueue(string $modelClass, string $attribute, bool $force = false): void
    {
        $this->assertModelClass($modelClass);
        $this->queue->push(new RegenerateThumbnailsJob($modelClass, $attribute, $force));
    }

    /**
     * Обходит записи модели и передаёт диспетчеру задание на каждую запись с файлом.
     *
     * @param string $modelClass FQCN ActiveRecord-модели с UploadBehavior
     * @param string $attribute Атрибут файла
     * @param bool $force Пересоздать существующие превью
     * @return int Сколько заданий поставлено
     * @throws InvalidArgumentException Если класс не является ActiveRecord
     */
    public function run(string $modelClass, string $attribute, bool $force = false): int
    {
        $this->assertModelClass($modelClass);

        $count = 0;
        /** @var ActiveRecord $model */
        foreach ($modelClass::find()->each(self::BATCH_SIZE) as $model) {
            $task = UploadBehavior::thumbnailTaskOf($model, $attribute, $force);
            if ($task !== null) {
                $this->dispatcher->dispatch($task);
                $count++;
            }
        }

        return $count;
    }

    /**
     * @throws InvalidArgumentException
     */
    private function assertModelClass(string $modelClass): void
    {
        if (!is_subclass_of($modelClass, ActiveRecord::class)) {
            throw new InvalidArgumentException("ThumbnailRegenerator: '$modelClass' не является ActiveRecord.");
        }
    }
}
