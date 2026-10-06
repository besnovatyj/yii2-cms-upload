<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\thumbnails;

use Besnovatyj\Upload\heap\Storage\StorageInterface;
use Closure;
use yii\caching\CacheInterface;

/**
 * URL превью для отображения: превью, а пока его нет — оригинал.
 *
 * Посетитель всегда видит правильное изображение: если превью ещё не создано (идёт фоновая
 * генерация, кеш статики очищен, проект переехал), отдаётся URL оригинала, а задание ставится
 * в очередь. Цена — одно обращение к ФС на вызов и только для запрошенного профиля.
 *
 * Дедупликация: задание ставится один раз на оригинал за `$pendingTtl` (маркер в кеше), а не на
 * каждый просмотр страницы. Когда маркер истекает, а превью всё ещё нет, задание ставится заново.
 *
 * Сторож: если превью нет дольше `$staleAfter` секунд после постановки, это не «очередь занята»,
 * а сбой (воркер не запущен, задание выброшено очередью). Такой путь один раз за `$pendingTtl`
 * уходит в журнал сбоев.
 *
 * URL готового превью несёт `?v=<mtime>`: путь превью строится из первичного ключа и не меняется
 * при замене картинки, без версии браузер и CDN показывали бы старое превью.
 */
final readonly class ThumbnailCoordinator
{
    /**
     * @param StorageInterface $storage Хранилище файлов
     * @param ThumbnailDispatcherInterface $dispatcher Куда отдавать задание на генерацию
     * @param CacheInterface $cache Кеш для маркеров ожидания
     * @param ThumbnailFailureLogInterface $failureLog Журнал сбоев
     * @param int $staleAfter Через сколько секунд ожидания считать превью пропавшим
     * @param int $pendingTtl Время жизни маркера ожидания: не чаще этого задание ставится повторно
     */
    public function __construct(
        private StorageInterface $storage,
        private ThumbnailDispatcherInterface $dispatcher,
        private CacheInterface $cache,
        private ThumbnailFailureLogInterface $failureLog,
        private int $staleAfter = 600,
        private int $pendingTtl = 3600,
    ) {
    }

    /**
     * URL превью с версией или, если превью нет, URL оригинала с постановкой задания.
     *
     * @param string $path Относительный путь превью
     * @param Closure(): ThumbnailTask $taskFactory Строит задание на все превью файла; вызывается,
     *                                              только если превью нет (горячий путь его не строит)
     */
    public function url(string $path, Closure $taskFactory): string
    {
        $modified = $this->storage->lastModified($path);
        if ($modified !== null) {
            return $this->storage->getUrl($path) . '?v=' . $modified;
        }

        $task = $taskFactory();
        $this->schedule($task, $path);

        return $this->storage->getUrl($task->sourcePath);
    }

    /**
     * Ставит генерацию превью нового файла (при сохранении) и отмечает ожидание.
     *
     * Маркер ожидания перезаписывается: новый файл — новый отсчёт для сторожа. Пока маркер жив,
     * чтение URL не ставит дублирующее задание.
     */
    public function dispatch(ThumbnailTask $task): void
    {
        $this->cache->set($this->pendingKey($task), time(), $this->pendingTtl);
        $this->dispatcher->dispatch($task);
    }

    /**
     * Ставит задание один раз на оригинал; при затянувшемся ожидании сообщает в журнал сбоев.
     */
    private function schedule(ThumbnailTask $task, string $path): void
    {
        $now = time();
        $pendingKey = $this->pendingKey($task);

        if ($this->cache->add($pendingKey, $now, $this->pendingTtl)) {
            $this->dispatcher->dispatch($task);
            return;
        }

        $since = $this->cache->get($pendingKey);
        if (!is_int($since) || $now - $since < $this->staleAfter) {
            return;
        }

        if ($this->cache->add([self::class, 'stale', $path], $now, $this->pendingTtl)) {
            $this->failureLog->stale($task, $path, $now - $since);
        }
    }

    /**
     * Ключ маркера ожидания: один на оригинал (задание покрывает все его превью).
     *
     * @return string[]
     */
    private function pendingKey(ThumbnailTask $task): array
    {
        return [self::class, 'pending', $task->sourcePath];
    }
}
