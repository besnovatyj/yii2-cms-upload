<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\assets;

use yii\web\AssetBundle;
use yii\web\View;

/**
 * Бандл монитора очереди: собранный `assets/dist/js/queue-monitor.js` пакета.
 *
 * Исходники — `assets/src/ts`, сборка — `npm run build` в каталоге `assets` пакета.
 */
class QueueMonitorAsset extends AssetBundle
{
    public $sourcePath = __DIR__ . '/../../assets/dist/js';

    public $js = ['queue-monitor.js'];

    public $jsOptions = ['position' => View::POS_END];
}
