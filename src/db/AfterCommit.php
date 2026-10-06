<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\db;

use yii\db\Connection;

/**
 * Откладывает действие до фиксации внешней транзакции соединения.
 *
 * Файловые операции и постановка заданий в очередь не откатываются вместе с БД, поэтому их нельзя
 * выполнять внутри транзакции: при откате на диске остаётся файл без записи (или запись ссылается
 * на удалённый файл), а воркер может забрать задание раньше, чем данные станут видны.
 *
 * Опирается на штатные события соединения: `Connection::EVENT_COMMIT_TRANSACTION` и
 * `EVENT_ROLLBACK_TRANSACTION` срабатывают только на ВНЕШНЕМ коммите/откате (уровень вложенности 0,
 * см. `yii\db\Transaction::commit()`/`rollBack()`), поэтому вложенные транзакции и savepoint'ы
 * обрабатываются корректно. Как именно открыта транзакция (`beginTransaction()`,
 * `ActiveRecord::transactions()`, `Connection::transaction()`), значения не имеет.
 *
 * Действия выполняются в порядке регистрации (обработчики событий добавляются в конец).
 */
final class AfterCommit
{
    /**
     * Выполняет `$onCommit` после фиксации активной транзакции или сразу, если транзакции нет.
     *
     * @param Connection $db Соединение, в транзакции которого идёт работа
     * @param callable(): void $onCommit Действие после успешного коммита
     * @param (callable(): void)|null $onRollback Действие при откате (необязательно)
     */
    public static function run(Connection $db, callable $onCommit, ?callable $onRollback = null): void
    {
        if ($db->getTransaction() === null) {
            $onCommit();
            return;
        }

        $commitHandler = null;
        $rollbackHandler = null;

        $detach = static function () use ($db, &$commitHandler, &$rollbackHandler): void {
            $db->off(Connection::EVENT_COMMIT_TRANSACTION, $commitHandler);
            $db->off(Connection::EVENT_ROLLBACK_TRANSACTION, $rollbackHandler);
        };

        $commitHandler = static function () use ($detach, $onCommit): void {
            $detach();
            $onCommit();
        };

        $rollbackHandler = static function () use ($detach, $onRollback): void {
            $detach();
            if ($onRollback !== null) {
                $onRollback();
            }
        };

        $db->on(Connection::EVENT_COMMIT_TRANSACTION, $commitHandler);
        $db->on(Connection::EVENT_ROLLBACK_TRANSACTION, $rollbackHandler);
    }
}
