<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\controllers\backend;

use Besnovatyj\Kernel\controller\ControllerTrait;
use Besnovatyj\Upload\entities\ThumbnailFailure;
use Besnovatyj\Upload\repositories\ThumbnailFailureRepository;
use Besnovatyj\Upload\services\QueueStatistics;
use Besnovatyj\Upload\services\ThumbnailMaintenanceService;
use DomainException;
use Yii;
use yii\filters\VerbFilter;
use yii\web\BadRequestHttpException;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Страница обслуживания превью: сквозной прогрев по модулям и журнал сбоев генерации.
 *
 * Действия только ставят задания в очередь и возвращают на страницу с flash-сообщением:
 * сама генерация идёт в воркере, её итог виден в журнале сбоев и на плитке дашборда.
 */
class ThumbnailsController extends Controller
{
    use ControllerTrait;

    /** Сколько последних сбоев отдавать монитору очереди */
    private const int STATUS_LATEST_FAILURES = 10;

    public function __construct(
        $id,
        $module,
        private readonly ThumbnailMaintenanceService $service,
        private readonly ThumbnailFailureRepository $failures,
        private readonly QueueStatistics $queue,
        $config = [],
    ) {
        parent::__construct($id, $module, $config);
    }

    /**
     * {@inheritdoc}
     */
    public function behaviors(): array
    {
        return [
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'status' => ['GET'],
                    'warm' => ['POST'],
                    'retry' => ['POST'],
                    'retry-all' => ['POST'],
                ],
            ],
        ];
    }

    /**
     * Источники превью и журнал сбоев.
     */
    public function actionIndex(): string
    {
        return $this->render('index', [
            'sources' => $this->service->sources(),
            'dataProvider' => $this->failures->dataProvider(),
            'counts' => $this->failures->countByReason(),
        ]);
    }

    /**
     * Состояние для монитора очереди (опрашивается виджетом раз в секунду).
     *
     * Счётчики очереди — по ВСЕЙ очереди приложения, не только по превью ({@see QueueStatistics}).
     * Ошибки — нативным ErrorHandler (HTTP 4xx/5xx + JSON-тело Yii), успех — `{status: 'success', data}`.
     *
     * @return array{status: string, data: array<string, mixed>}
     * @throws BadRequestHttpException
     */
    public function actionStatus(): array
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        if (!Yii::$app->request->getIsAjax()) {
            throw new BadRequestHttpException('Ожидается AJAX-запрос.');
        }

        $counts = $this->failures->countByReason();
        $latest = array_map(
            static fn(ThumbnailFailure $failure): array => [
                'id' => $failure->id,
                'path' => $failure->path,
                'profile' => $failure->profile,
                'reason' => $failure->reason,
                'reasonLabel' => $failure->reasonLabel(),
                'message' => $failure->message,
                'attempts' => $failure->attempts,
                'updatedAt' => $failure->updated_at,
            ],
            $this->failures->latest(self::STATUS_LATEST_FAILURES),
        );

        return [
            'status' => 'success',
            'data' => [
                'time' => time(),
                'queue' => $this->queue->counts(),
                'failures' => [
                    'error' => $counts[ThumbnailFailure::REASON_ERROR] ?? 0,
                    'stale' => $counts[ThumbnailFailure::REASON_STALE] ?? 0,
                    'latest' => $latest,
                ],
            ],
        ];
    }

    /**
     * Ставит прогрев одного источника (`key`) или всех (без `key`); `force=1` — перегенерация.
     */
    public function actionWarm(): Response
    {
        $request = Yii::$app->request;
        $key = $request->post('key');
        $force = (bool)$request->post('force');

        try {
            $sources = $this->service->warm(is_string($key) && $key !== '' ? $key : null, $force);
            $labels = implode(', ', array_map(static fn($source): string => $source->label, $sources));
            Yii::$app->session->setFlash(
                'success',
                ($force ? 'Перегенерация' : 'Прогрев') . ' превью поставлен в очередь: ' . ($labels !== '' ? $labels : 'источников нет') . '.',
            );
        } catch (DomainException $e) {
            $this->handleDomainException($e, 'Не удалось поставить прогрев превью.');
        }

        return $this->redirect(['index']);
    }

    /**
     * Повторяет генерацию одного превью из журнала.
     *
     * @throws NotFoundHttpException
     */
    public function actionRetry(int $id): Response
    {
        $this->service->retry($id);
        Yii::$app->session->setFlash('success', 'Повтор генерации поставлен в очередь. Запись исчезнет, когда превью будет создано.');

        return $this->goReferer();
    }

    /**
     * Повторяет генерацию всех превью из журнала.
     */
    public function actionRetryAll(): Response
    {
        $count = $this->service->retryAll();
        Yii::$app->session->setFlash('success', "Повтор генерации поставлен в очередь: $count превью.");

        return $this->redirect(['index']);
    }
}
