<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\services;

use Besnovatyj\Contracts\upload\ThumbnailSource;
use Besnovatyj\Contracts\upload\ThumbnailSourceProvider;
use Besnovatyj\Kernel\module\ModuleFinder;
use Besnovatyj\Upload\repositories\ThumbnailFailureRepository;
use Besnovatyj\Upload\thumbnails\ThumbnailDispatcherInterface;
use Besnovatyj\Upload\thumbnails\ThumbnailRegenerator;
use DomainException;
use yii\web\NotFoundHttpException;

/**
 * Обслуживание превью по всей системе: сквозной прогрев по модулям-источникам и повтор сбоев.
 */
final readonly class ThumbnailMaintenanceService
{
    public function __construct(
        private ThumbnailRegenerator $regenerator,
        private ThumbnailDispatcherInterface $dispatcher,
        private ThumbnailFailureRepository $failures,
    ) {
    }

    /**
     * Источники превью всех модулей, реализующих {@see ThumbnailSourceProvider}.
     *
     * Инстанцируются только модули-провайдеры ({@see ModuleFinder}).
     *
     * @return array<string, ThumbnailSource> ключ источника => источник
     */
    public function sources(): array
    {
        $sources = [];
        foreach (ModuleFinder::implementing(ThumbnailSourceProvider::class) as $module) {
            foreach ($module->thumbnailSources() as $source) {
                $sources[$source->key()] = $source;
            }
        }

        return $sources;
    }

    /**
     * Ставит в очередь прогрев одного источника или всех.
     *
     * @param string|null $key Ключ источника ({@see ThumbnailSource::key()}); null — все источники
     * @param bool $force Пересоздать существующие превью
     * @return ThumbnailSource[] Источники, для которых поставлено задание
     * @throws DomainException Если источник с таким ключом не объявлен ни одним модулем
     */
    public function warm(?string $key, bool $force): array
    {
        $sources = $this->sources();

        if ($key !== null) {
            $sources = isset($sources[$key])
                ? [$sources[$key]]
                : throw new DomainException("Источник превью '$key' не объявлен ни одним модулем.");
        }

        foreach ($sources as $source) {
            $this->regenerator->enqueue($source->modelClass, $source->attribute, $force);
        }

        return array_values($sources);
    }

    /**
     * Повторяет генерацию одного превью из журнала сбоев.
     *
     * Запись удаляется, когда превью будет создано.
     *
     * @throws NotFoundHttpException
     */
    public function retry(int $id): void
    {
        $this->dispatcher->dispatch($this->failures->get($id)->toTask());
    }

    /**
     * Повторяет генерацию всех превью из журнала сбоев.
     *
     * @return int Сколько заданий поставлено
     */
    public function retryAll(): int
    {
        $count = 0;
        foreach ($this->failures->each() as $failure) {
            $this->dispatcher->dispatch($failure->toTask());
            $count++;
        }

        return $count;
    }
}
