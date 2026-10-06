<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

use Besnovatyj\Upload\Module;
use Besnovatyj\Upload\services\DbFailureLog;
use Besnovatyj\Upload\thumbnails\ThumbnailFailureLogInterface;

/**
 * Yii2-конфиг модуля для движка yiisoft/config (группа `common` — общий для всех приложений).
 *
 * Объявляется через `extra.config-plugin`, собирается modman в merge-plan и мёржится в рантайме
 * только для установленного модуля. Содержит регистрацию модуля и то, что требует его таблицы:
 * журнал сбоев превью в БД. Ядро загрузки проводит L1 {@see \Besnovatyj\Upload\Bootstrap}, он не
 * перезаписывает уже заданные здесь реализации (`container.singletons` применяется раньше bootstrap).
 * Меню админки — `adminMenu.php` (группа `admin-menu`), миграции — вклад modman.
 */
return [
    'modules' => [
        Module::moduleId() => array_merge(
            ['class' => Module::class],
            Module::moduleConfig(),
        ),
    ],
    'container' => [
        'singletons' => [
            ThumbnailFailureLogInterface::class => DbFailureLog::class,
        ],
    ],
];
