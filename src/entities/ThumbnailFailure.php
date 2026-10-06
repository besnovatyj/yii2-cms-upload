<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\entities;

use Besnovatyj\Upload\heap\ThumbnailMode;
use Besnovatyj\Upload\heap\ThumbnailProfile;
use Besnovatyj\Upload\thumbnails\ThumbnailTarget;
use Besnovatyj\Upload\thumbnails\ThumbnailTask;
use yii\db\ActiveRecord;

/**
 * Запись журнала сбоев генерации превью: одна строка на путь превью.
 *
 * Хранит всё, что нужно для повтора без модели-владельца: путь оригинала, путь превью
 * и параметры профиля. Строка удаляется, как только превью успешно создано.
 *
 * @property int $id
 * @property string $path
 * @property string $source_path
 * @property string $profile
 * @property array $profile_config
 * @property string $reason
 * @property string $message
 * @property int $attempts
 * @property int $created_at
 * @property int $updated_at
 */
class ThumbnailFailure extends ActiveRecord
{
    /** Генерация упала, повторы исчерпаны */
    public const string REASON_ERROR = 'error';

    /** Превью не появилось вовремя после постановки в очередь (воркер не работает, задание потеряно) */
    public const string REASON_STALE = 'stale';

    /**
     * Параметры профиля для колонки `profile_config`.
     *
     * @return array<string, int|string|null>
     */
    public static function profileConfig(ThumbnailProfile $profile): array
    {
        return [
            'name' => $profile->name,
            'width' => $profile->width,
            'height' => $profile->height,
            'quality' => $profile->quality,
            'mode' => $profile->mode->value,
            'format' => $profile->format,
        ];
    }

    /**
     * Задание на повтор генерации этого превью.
     */
    public function toTask(): ThumbnailTask
    {
        $config = $this->profile_config;
        $profile = new ThumbnailProfile(
            name: (string)$config['name'],
            width: (int)$config['width'],
            height: (int)$config['height'],
            quality: (int)$config['quality'],
            mode: ThumbnailMode::from((string)$config['mode']),
            format: isset($config['format']) ? (string)$config['format'] : null,
        );

        return new ThumbnailTask($this->source_path, [new ThumbnailTarget($profile, $this->path)]);
    }

    /**
     * Причина сбоя для показа в админке.
     */
    public function reasonLabel(): string
    {
        return match ($this->reason) {
            self::REASON_ERROR => 'Ошибка генерации',
            self::REASON_STALE => 'Не появилось вовремя',
            default => $this->reason,
        };
    }

    /**
     * {@inheritdoc}
     */
    public static function tableName(): string
    {
        return '{{%upload_thumbnail_failures}}';
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels(): array
    {
        return [
            'id' => 'ID',
            'path' => 'Превью',
            'source_path' => 'Оригинал',
            'profile' => 'Профиль',
            'reason' => 'Причина',
            'message' => 'Сообщение',
            'attempts' => 'Попыток',
            'created_at' => 'Впервые',
            'updated_at' => 'Последний раз',
        ];
    }
}
