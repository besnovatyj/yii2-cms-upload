/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

import type {StatusData, StatusResponse, YiiErrorBody} from './types';

/**
 * Запрашивает состояние очереди.
 *
 * Контракт с сервером: ошибка — настоящий HTTP 4xx/5xx с нативным JSON-телом Yii
 * (`{name, message, ...}`), успех — `{status: 'success', data}`. Ошибка приходит исключением
 * с текстом сервера, чтобы монитор показал её пользователю.
 *
 * @throws Error текст ошибки сервера или сети
 */
export async function fetchStatus(endpoint: string, signal: AbortSignal): Promise<StatusData> {
    const response = await fetch(endpoint, {
        method: 'GET',
        headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
        credentials: 'same-origin',
        cache: 'no-store',
        signal,
    });

    const body: unknown = await response.json().catch(() => null);

    if (!response.ok) {
        const error = (body ?? {}) as YiiErrorBody;
        throw new Error(error.message || error.name || `HTTP ${response.status}`);
    }

    if (!isStatusResponse(body)) {
        throw new Error('Неожиданный ответ сервера.');
    }

    return body.data;
}

/** Проверка формы ответа: сервер мог вернуть HTML (редирект на логин, страница ошибки прокси). */
function isStatusResponse(body: unknown): body is StatusResponse {
    if (typeof body !== 'object' || body === null) {
        return false;
    }
    const candidate = body as Partial<StatusResponse>;
    return candidate.status === 'success'
        && typeof candidate.data === 'object'
        && candidate.data !== null
        && typeof candidate.data.queue === 'object'
        && typeof candidate.data.failures === 'object';
}
