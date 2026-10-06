<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\queue;

use Yii;
use yii\base\InvalidConfigException;
use yii\di\NotInstantiableException;
use yii\queue\JobInterface;

/**
 * Базовое задание очереди: только данные, работу делает обработчик из DI.
 *
 * Обработчик ищется по соглашению `<КлассЗадания>Handler` и получает зависимости через конструктор,
 * поэтому задание остаётся сериализуемым набором данных без сервисов внутри.
 */
abstract class Job implements JobInterface
{
    /**
     * {@inheritdoc}
     *
     * @throws InvalidConfigException
     * @throws NotInstantiableException
     */
    public function execute($queue): void
    {
        Yii::$container->get(static::class . 'Handler')->handle($this);
    }
}
