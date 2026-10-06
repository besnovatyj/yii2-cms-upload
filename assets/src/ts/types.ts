/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

// types.ts — типы монитора очереди

/**
 * Счётчики очереди заданий.
 *
 * ВНИМАНИЕ: это счётчики ВСЕЙ очереди приложения (письма, доменные события, превью и т.д.),
 * а не только заданий генерации превью — см. `QueueStatistics` на сервере.
 * null — драйвер очереди это число не поддерживает (или очередь недоступна).
 */
export interface QueueCounts {
    /** Ожидают выполнения */
    waiting: number | null;
    /** Отложены (поставлены с задержкой или ждут повтора) */
    delayed: number | null;
    /** Взяты воркером и выполняются */
    reserved: number | null;
    /** Выполнено всего за жизнь очереди */
    done: number | null;
}

/** Запись журнала сбоев генерации превью */
export interface FailureRow {
    id: number;
    path: string;
    profile: string;
    reason: string;
    reasonLabel: string;
    message: string;
    attempts: number;
    /** Unix time последнего сбоя */
    updatedAt: number;
}

/** Данные эндпоинта `status` */
export interface StatusData {
    /** Серверное время ответа, Unix time */
    time: number;
    queue: QueueCounts;
    failures: {
        error: number;
        stale: number;
        latest: FailureRow[];
    };
}

/** Успешный ответ эндпоинта `status` */
export interface StatusResponse {
    status: 'success';
    data: StatusData;
}

/** Нативное JSON-тело ошибки Yii (ErrorHandler) */
export interface YiiErrorBody {
    name?: string;
    message?: string;
    code?: number;
    status?: number;
}

/** Настройки монитора (из data-атрибутов контейнера) */
export interface MonitorOptions {
    /** URL эндпоинта `status` */
    endpoint: string;
    /** Интервал опроса, мс */
    interval: number;
    /** Через сколько мс без роста «выполнено» при непустой очереди считать воркер остановленным */
    stallAfter: number;
    /** Предельная задержка повтора после ошибок, мс */
    maxBackoff: number;
}
