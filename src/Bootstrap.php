<?php


/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload;

use Besnovatyj\Upload\heap\Storage\LocalStorage;
use Besnovatyj\Upload\heap\Storage\StorageInterface;
use yii\base\BootstrapInterface;

/**
 * Bootstrap — регистрирует зависимости модуля загрузки в DI-контейнере.
 *
 * Регистрируется в bootstrap секции приложения и автоматически
 * вызывается при инициализации Yii.
 */
class Bootstrap implements BootstrapInterface
{
    public function bootstrap($app): void
    {
        $this->registerDependencies();
    }

    private function registerDependencies(): void
    {
        $container = \Yii::$container;

        if (!$container->has(StorageInterface::class)) {
            $container->setSingleton(StorageInterface::class, static fn() => new LocalStorage(
                [
                    'basePath' => '@static',
                    'baseUrl' => '@staticHostName',
                ]
            ));
        }
    }
}
