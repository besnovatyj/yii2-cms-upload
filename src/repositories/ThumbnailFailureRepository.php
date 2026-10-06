<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\repositories;

use Besnovatyj\Upload\entities\ThumbnailFailure;
use Besnovatyj\Upload\thumbnails\ThumbnailTarget;
use yii\data\ActiveDataProvider;
use yii\db\Exception;
use yii\web\NotFoundHttpException;

/**
 * Журнал сбоев генерации превью в БД.
 */
class ThumbnailFailureRepository
{
    /**
     * Записывает сбой по пути превью: новая строка или обновление существующей.
     *
     * @throws Exception
     */
    public function upsert(string $sourcePath, ThumbnailTarget $target, string $reason, string $message, int $attempts): void
    {
        $now = time();

        ThumbnailFailure::getDb()->createCommand()->upsert(
            ThumbnailFailure::tableName(),
            [
                'path' => $target->path,
                'source_path' => $sourcePath,
                'profile' => $target->profile->name,
                'profile_config' => ThumbnailFailure::profileConfig($target->profile),
                'reason' => $reason,
                'message' => $message,
                'attempts' => $attempts,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'source_path' => $sourcePath,
                'profile' => $target->profile->name,
                'profile_config' => ThumbnailFailure::profileConfig($target->profile),
                'reason' => $reason,
                'message' => $message,
                'attempts' => $attempts,
                'updated_at' => $now,
            ],
        )->execute();
    }

    /**
     * Удаляет записи по путям превью.
     *
     * @param string[] $paths
     */
    public function deleteByPaths(array $paths): void
    {
        if ($paths !== []) {
            ThumbnailFailure::deleteAll(['path' => $paths]);
        }
    }

    /**
     * @throws NotFoundHttpException
     */
    public function get(int $id): ThumbnailFailure
    {
        return ThumbnailFailure::findOne($id)
            ?? throw new NotFoundHttpException("Запись о сбое превью #$id не найдена.");
    }

    /**
     * Все записи пачками — для повтора всех сбоев.
     *
     * @return iterable<ThumbnailFailure>
     */
    public function each(): iterable
    {
        return ThumbnailFailure::find()->orderBy(['id' => SORT_ASC])->each(200);
    }

    /**
     * Последние сбои — для монитора очереди.
     *
     * @return ThumbnailFailure[]
     */
    public function latest(int $limit): array
    {
        return ThumbnailFailure::find()
            ->orderBy(['updated_at' => SORT_DESC, 'id' => SORT_DESC])
            ->limit($limit)
            ->all();
    }

    /**
     * Список для админки: свежие сбои сверху.
     */
    public function dataProvider(): ActiveDataProvider
    {
        return new ActiveDataProvider([
            'query' => ThumbnailFailure::find(),
            'sort' => ['defaultOrder' => ['updated_at' => SORT_DESC]],
            'pagination' => ['pageSize' => 50],
        ]);
    }

    /**
     * Количество записей по причинам.
     *
     * @return array<string, int> причина => количество
     */
    public function countByReason(): array
    {
        $rows = ThumbnailFailure::find()
            ->select(['reason', 'cnt' => 'COUNT(*)'])
            ->groupBy('reason')
            ->asArray()
            ->all();

        return array_map('intval', array_column($rows, 'cnt', 'reason'));
    }
}
