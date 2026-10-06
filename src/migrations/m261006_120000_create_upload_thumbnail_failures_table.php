<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

namespace Besnovatyj\Upload\migrations;

use Besnovatyj\Kernel\migration\BaseMigration;
use yii\base\NotSupportedException;

/** 'm<YYMMDD_HHMMSS>_<n>' */
class m261006_120000_create_upload_thumbnail_failures_table extends BaseMigration
{
    public const string TABLE_NAME = '{{%upload_thumbnail_failures}}';

    /**
     * @throws NotSupportedException
     */
    public function safeUp(): void
    {
        parent::safeUp();

        if ($this->existTable(static::TABLE_NAME)) {
            return;
        }

        $this->createTable(static::TABLE_NAME, [
            'id' => $this->primaryKey(),
            'path' => $this->string(512)->notNull()
                ->comment('Относительный путь превью в хранилище'),
            'source_path' => $this->string(512)->notNull()
                ->comment('Относительный путь оригинала в хранилище'),
            'profile' => $this->string(64)->notNull()
                ->comment('Имя профиля превью'),
            'profile_config' => $this->json()->notNull()
                ->comment('Параметры профиля превью для повтора генерации'),
            'reason' => $this->string(16)->notNull()
                ->comment('Причина: error — генерация упала, stale — превью не появилось вовремя'),
            'message' => $this->text()->notNull()
                ->comment('Сообщение об ошибке'),
            'attempts' => $this->integer()->notNull()->defaultValue(0)
                ->comment('Сколько попыток генерации было сделано'),
            'created_at' => $this->integer()->notNull()
                ->comment('Первый сбой по этому пути (Unix time)'),
            'updated_at' => $this->integer()->notNull()
                ->comment('Последний сбой по этому пути (Unix time)'),
        ], $this->tableOptions);
        $this->addCommentOnTable(static::TABLE_NAME, 'Сбои генерации превью изображений');

        $this->createIndexes(static::TABLE_NAME, 'path', unique: true);
        $this->createIndexes(static::TABLE_NAME, 'reason');

        parent::safeUp();
    }

    public function safeDown(): void
    {
        parent::safeDown();
    }
}
