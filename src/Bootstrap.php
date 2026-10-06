<?php


/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload;

use Besnovatyj\Upload\heap\Storage\LocalStorage;
use Besnovatyj\Upload\heap\Storage\StorageInterface;
use Besnovatyj\Upload\heap\ThumbnailGenerator;
use Besnovatyj\Upload\queue\ThumbnailJobErrorListener;
use Besnovatyj\Upload\thumbnails\LoggingFailureLog;
use Besnovatyj\Upload\thumbnails\QueueThumbnailDispatcher;
use Besnovatyj\Upload\thumbnails\SyncThumbnailDispatcher;
use Besnovatyj\Upload\thumbnails\ThumbnailCoordinator;
use Besnovatyj\Upload\thumbnails\ThumbnailDispatcherInterface;
use Besnovatyj\Upload\thumbnails\ThumbnailFailureLogInterface;
use Yii;
use yii\base\BootstrapInterface;
use yii\base\Event;
use yii\caching\CacheInterface;
use yii\di\Container;
use yii\queue\Queue;

/**
 * Bootstrap — регистрирует зависимости ядра загрузки в DI-контейнере.
 *
 * Это L1-bootstrap (`extra.bootstrap`), он работает независимо от установки модуля Upload:
 * `UploadBehavior` используют модули, которые от модуля Upload не зависят. Под гейтом модуля
 * (его `config/common.php`) — только журнал сбоев в БД, страница админки и плитка дашборда.
 *
 * Все регистрации — «по умолчанию»: если проект или модуль Upload уже задали реализацию
 * (`container.singletons` применяется раньше bootstrap), она не перезаписывается. Фоновая генерация
 * включается сама при наличии компонента `queue`; проект может задать диспетчер явно.
 */
class Bootstrap implements BootstrapInterface
{
    public function bootstrap($app): void
    {
        $this->registerDependencies();

        // Подписка на уровне класса: экземпляр очереди не создаётся, пока его не попросят.
        Event::on(Queue::class, Queue::EVENT_AFTER_ERROR, [ThumbnailJobErrorListener::class, 'onAfterError']);
    }

    private function registerDependencies(): void
    {
        $container = Yii::$container;

        if (!$container->has(StorageInterface::class)) {
            $container->setSingleton(StorageInterface::class, static fn() => new LocalStorage(
                [
                    'basePath' => '@static',
                    'baseUrl' => '@staticHostName',
                ]
            ));
        }

        // Есть компонент очереди — превью генерирует воркер; нет — сразу, в текущем процессе.
        // Проверка ленивая: выполняется при первом обращении к диспетчеру, а не на каждом запросе.
        if (!$container->has(ThumbnailDispatcherInterface::class)) {
            $container->setSingleton(
                ThumbnailDispatcherInterface::class,
                static fn(Container $c): ThumbnailDispatcherInterface => Yii::$app->has('queue')
                    ? $c->get(QueueThumbnailDispatcher::class)
                    : $c->get(SyncThumbnailDispatcher::class),
            );
        }

        if (!$container->has(ThumbnailFailureLogInterface::class)) {
            $container->setSingleton(ThumbnailFailureLogInterface::class, LoggingFailureLog::class);
        }

        if (!$container->has(Queue::class)) {
            $container->setSingleton(Queue::class, static fn() => Yii::$app->get('queue'));
        }

        if (!$container->has(CacheInterface::class)) {
            $container->setSingleton(CacheInterface::class, static fn() => Yii::$app->getCache());
        }

        // Без состояния между вызовами: один экземпляр на процесс, а не на каждую AR-запись с behavior.
        if (!$container->has(ThumbnailCoordinator::class)) {
            $container->setSingleton(ThumbnailCoordinator::class);
        }

        if (!$container->has(ThumbnailGenerator::class)) {
            $container->setSingleton(ThumbnailGenerator::class);
        }
    }
}
