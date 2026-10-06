<?php

/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\thumbnails;

/**
 * Журнал сбоев генерации превью.
 *
 * Сбой превью нельзя терять в логах: на фронте вместо превью отдаётся оригинал, и без журнала
 * никто не узнает, что превью не появились. Реализация по умолчанию пишет только в лог приложения;
 * установленный модуль Upload подменяет её журналом в БД со страницей в админке.
 */
interface ThumbnailFailureLogInterface
{
    /**
     * Генерация окончательно не удалась (повторы исчерпаны).
     *
     * @param ThumbnailTask $task Задание, которое не удалось выполнить
     * @param array<string, string> $errors Путь превью => сообщение об ошибке
     * @param int $attempts Сколько попыток было сделано
     */
    public function failed(ThumbnailTask $task, array $errors, int $attempts): void;

    /**
     * Превью так и не появилось за отведённое время после постановки в очередь.
     *
     * Ловит случаи, когда ошибок в заданиях нет вовсе: воркер не запущен, задание выброшено
     * очередью после падения процесса или превышения TTR.
     *
     * @param ThumbnailTask $task Задание, по которому ждали превью
     * @param string $path Относительный путь превью, которого нет
     * @param int $waitedSeconds Сколько секунд прошло с постановки в очередь
     */
    public function stale(ThumbnailTask $task, string $path, int $waitedSeconds): void;

    /**
     * Превью получены: записи о сбоях по этим путям больше не актуальны.
     *
     * @param string[] $paths Относительные пути превью
     */
    public function resolved(array $paths): void;
}
