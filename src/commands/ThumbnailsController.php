<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\commands;

use Besnovatyj\Upload\services\ThumbnailMaintenanceService;
use Besnovatyj\Upload\thumbnails\ThumbnailRegenerator;
use InvalidArgumentException;
use DomainException;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\helpers\Console;

/**
 * Консольный прогрев и перегенерация превью.
 *
 *  - `php yii Upload/thumbnails/sources` — источники превью, объявленные модулями
 *  - `php yii Upload/thumbnails/warm [<ключ источника>] [--force]` — прогрев одного источника или всех
 *  - `php yii Upload/thumbnails/regenerate <класс модели> [<атрибут>] [--force]` — прогрев любой модели
 *    с UploadBehavior, в том числе не объявленной источником
 *
 * Команды только ставят задания в очередь — генерацию выполняет воркер. На проде запускать
 * от пользователя веб-сервера (`sudo -u www-data php yii ...`), иначе процесс не прочитает
 * секреты подключения к базе.
 */
final class ThumbnailsController extends Controller
{
    /** @var bool Пересоздать существующие превью (после смены размеров профилей) */
    public bool $force = false;

    public function __construct(
        $id,
        $module,
        private readonly ThumbnailMaintenanceService $service,
        private readonly ThumbnailRegenerator $regenerator,
        $config = [],
    ) {
        parent::__construct($id, $module, $config);
    }

    /**
     * {@inheritdoc}
     */
    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), in_array($actionID, ['warm', 'regenerate'], true) ? ['force'] : []);
    }

    /**
     * Показать источники превью, объявленные модулями.
     */
    public function actionSources(): int
    {
        $sources = $this->service->sources();
        if ($sources === []) {
            $this->stdout("Ни один установленный модуль не объявил источники превью.\n");
            return ExitCode::OK;
        }

        foreach ($sources as $key => $source) {
            $this->stdout($source->label, Console::BOLD);
            $this->stdout("  $key\n");
        }

        return ExitCode::OK;
    }

    /**
     * Поставить прогрев одного источника (по ключу из `sources`) или всех.
     *
     * @param string $key Ключ источника; пусто — все источники
     */
    public function actionWarm(string $key = ''): int
    {
        try {
            $sources = $this->service->warm($key !== '' ? $key : null, $this->force);
        } catch (DomainException $e) {
            $this->stderr('Ошибка: ' . $e->getMessage() . "\n", Console::FG_RED);
            return ExitCode::DATAERR;
        }

        foreach ($sources as $source) {
            $this->stdout(($this->force ? 'Перегенерация' : 'Прогрев') . " поставлен в очередь: $source->label\n", Console::FG_GREEN);
        }

        return ExitCode::OK;
    }

    /**
     * Поставить прогрев всех записей модели.
     *
     * @param string $modelClass FQCN ActiveRecord-модели с UploadBehavior
     * @param string $attribute Атрибут файла
     */
    public function actionRegenerate(string $modelClass, string $attribute = 'file'): int
    {
        try {
            $this->regenerator->enqueue($modelClass, $attribute, $this->force);
        } catch (InvalidArgumentException $e) {
            $this->stderr('Ошибка: ' . $e->getMessage() . "\n", Console::FG_RED);
            return ExitCode::DATAERR;
        }

        $this->stdout(($this->force ? 'Перегенерация' : 'Прогрев') . " поставлен в очередь: $modelClass::$attribute\n", Console::FG_GREEN);

        return ExitCode::OK;
    }
}
