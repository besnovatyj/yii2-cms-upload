<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

use Besnovatyj\Backend\Widgets\pagination\LinkPager;
use Besnovatyj\Contracts\upload\ThumbnailSource;
use Besnovatyj\Upload\entities\ThumbnailFailure;
use Besnovatyj\Upload\widgets\queue\QueueMonitorWidget;
use yii\data\ActiveDataProvider;
use yii\grid\GridView;
use yii\helpers\Html;
use yii\web\View;

/* @var $this View */
/* @var $sources array<string, ThumbnailSource> */
/* @var $dataProvider ActiveDataProvider */
/* @var $counts array<string, int> */

$this->title = 'Превью изображений';
$this->params['breadcrumbs'][] = $this->title;

/**
 * POST-кнопка прогрева: без `key` — все источники, `force` — перегенерация с подтверждением.
 */
$warmButton = static function (?string $key, bool $force, string $label, string $class): string {
    $form = Html::beginForm(['warm'], 'post', ['class' => 'd-inline']);
    if ($key !== null) {
        $form .= Html::hiddenInput('key', $key);
    }
    $form .= Html::hiddenInput('force', $force ? '1' : '0');
    $form .= Html::submitButton($label, [
        'class' => $class,
        'data-confirm' => $force
            ? 'Существующие превью будут удалены и созданы заново. Продолжить?'
            : null,
    ]);
    return $form . Html::endForm();
};

$errorCount = $counts[ThumbnailFailure::REASON_ERROR] ?? 0;
$staleCount = $counts[ThumbnailFailure::REASON_STALE] ?? 0;
?>

<div class="card mb-3">
    <div class="card-header">Очередь заданий</div>
    <div class="card-body">
        <?= QueueMonitorWidget::widget() ?>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <span class="me-auto">Источники превью</span>
        <?= $warmButton(null, false, 'Прогреть всё', 'btn btn-sm btn-primary') ?>
        <?= $warmButton(null, true, 'Перегенерировать всё', 'btn btn-sm btn-outline-danger') ?>
    </div>
    <div class="card-body">
        <p class="text-muted small">
            «Прогреть» создаёт недостающие превью (после очистки кеша статики или переезда).
            «Перегенерировать» пересоздаёт все превью (после смены размеров профилей).
            Задания выполняет воркер очереди; пока превью нет, на сайте показывается оригинал.
        </p>
        <?php if ($sources === []): ?>
            <p class="mb-0">Ни один установленный модуль не объявил источники превью.</p>
        <?php else: ?>
            <table class="table table-sm align-middle mb-0">
                <thead>
                <tr>
                    <th>Источник</th>
                    <th>Модель</th>
                    <th>Атрибут</th>
                    <th class="text-end">Действия</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($sources as $key => $source): ?>
                    <tr>
                        <td><?= Html::encode($source->label) ?></td>
                        <td><code><?= Html::encode($source->modelClass) ?></code></td>
                        <td><code><?= Html::encode($source->attribute) ?></code></td>
                        <td class="text-end text-nowrap">
                            <?= $warmButton($key, false, 'Прогреть', 'btn btn-sm btn-outline-primary') ?>
                            <?= $warmButton($key, true, 'Перегенерировать', 'btn btn-sm btn-outline-danger') ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <span class="me-auto">
            Сбои генерации:
            <span class="badge text-bg-danger"><?= $errorCount ?> ошибок</span>
            <span class="badge text-bg-warning"><?= $staleCount ?> не появились</span>
        </span>
        <?php if ($errorCount + $staleCount > 0): ?>
            <?= Html::beginForm(['retry-all'], 'post', ['class' => 'd-inline'])
            . Html::submitButton('Повторить все', ['class' => 'btn btn-sm btn-primary'])
            . Html::endForm() ?>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <p class="text-muted small">
            «Не появились» — превью не создано за отведённое время после постановки в очередь, а ошибок нет:
            обычно это значит, что воркер очереди не запущен. Запись исчезает, когда превью успешно создано.
        </p>
        <?= GridView::widget([
            'dataProvider' => $dataProvider,
            'layout' => "{summary}\n{items}",
            'columns' => [
                [
                    'attribute' => 'reason',
                    'value' => static fn(ThumbnailFailure $model): string => $model->reasonLabel(),
                ],
                'profile',
                [
                    'attribute' => 'path',
                    'format' => 'raw',
                    'value' => static fn(ThumbnailFailure $model): string => Html::tag('code', Html::encode($model->path))
                        . Html::tag('div', 'Оригинал: ' . Html::encode($model->source_path), ['class' => 'text-muted small']),
                ],
                [
                    'attribute' => 'message',
                    'contentOptions' => ['class' => 'small text-break'],
                ],
                'attempts',
                'updated_at:datetime',
                [
                    'format' => 'raw',
                    'value' => static fn(ThumbnailFailure $model): string => Html::beginForm(['retry', 'id' => $model->id], 'post')
                        . Html::submitButton('Повторить', ['class' => 'btn btn-sm btn-outline-primary'])
                        . Html::endForm(),
                ],
            ],
        ]) ?>
    </div>
    <div class="card-footer clearfix">
        <nav aria-label="" class="nav-pagination">
            <?= LinkPager::widget([
                'pagination' => $dataProvider->getPagination(),
            ]) ?>
        </nav>
    </div>
</div>
