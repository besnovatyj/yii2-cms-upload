<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload;

use Besnovatyj\Contracts\dashboard\DashboardWidgetDescriptor;
use Besnovatyj\Contracts\dashboard\ProvidesDashboardWidgets;
use Besnovatyj\Contracts\module\DeclaresModule;
use Besnovatyj\Contracts\module\ProvidesMigrations;
use Besnovatyj\Kernel\module\CmsModule;
use Besnovatyj\Upload\widgets\dashboard\ThumbnailsTile;

/**
 * Модуль обслуживания превью изображений.
 *
 * Ядро загрузки (`UploadBehavior`, хранилище, генерация превью и очередь) работает и без этого
 * модуля — его проводит L1 {@see Bootstrap}. Установленный модуль добавляет то, что требует
 * таблицы и админки:
 *  - журнал сбоев генерации превью в БД вместо одного лога;
 *  - страницу со сбоями и повтором генерации;
 *  - сквозной прогрев и перегенерацию превью по всем модулям, реализующим
 *    {@see \Besnovatyj\Contracts\upload\ThumbnailSourceProvider};
 *  - плитку дашборда и консольную команду `Upload/thumbnails`.
 */
class Module extends CmsModule implements
    DeclaresModule, ProvidesMigrations, ProvidesDashboardWidgets
{
    public const bool EDITABLE = true;
    public const string MODULE_ID = 'Upload';

    public static function moduleId(): string { return self::MODULE_ID; }
    public static function isEditable(): bool { return self::EDITABLE; }
    public static function moduleConfig(): array { return require __DIR__ . '/config/config.php'; }
    public static function migrationPath(): string { return __DIR__ . '/migrations'; }
    public static function migrationNamespace(): ?string { return __NAMESPACE__ . '\\migrations'; }

    /** @return DashboardWidgetDescriptor[] */
    public static function dashboardWidgets(): array
    {
        return [
            new DashboardWidgetDescriptor(
                id: self::MODULE_ID . '.thumbnails',
                title: 'Превью изображений',
                tileClass: ThumbnailsTile::class,
                iconClass: 'bi bi-images',
                priority: 310,
            ),
        ];
    }
}
