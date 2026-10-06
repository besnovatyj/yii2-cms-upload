/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

import QueueMonitor from './QueueMonitor';
import type {MonitorOptions} from './types';

/**
 * Точка входа: запускает монитор очереди на каждом `[data-upload-queue-monitor]`.
 *
 * Монитор считает ВСЮ очередь приложения, а не только задания превью (см. {@link QueueMonitor}).
 *
 * Атрибуты контейнера (выставляет PHP-виджет `QueueMonitorWidget`):
 *  - `data-endpoint`    — URL эндпоинта `status` (обязателен);
 *  - `data-interval`    — интервал опроса, мс (по умолчанию 1000);
 *  - `data-stall-after` — порог «воркер стоит», мс (по умолчанию 30000);
 *  - `data-max-backoff` — предельная задержка после ошибок, мс (по умолчанию 30000).
 */
function readOptions(element: HTMLElement): MonitorOptions | null {
    const endpoint = element.dataset.endpoint;
    if (!endpoint) {
        element.textContent = '⚠ Монитор очереди: не задан data-endpoint.';
        element.classList.add('text-danger');
        return null;
    }

    const number = (value: string | undefined, fallback: number): number => {
        const parsed = Number(value);
        return Number.isFinite(parsed) && parsed > 0 ? parsed : fallback;
    };

    return {
        endpoint,
        interval: number(element.dataset.interval, 1000),
        stallAfter: number(element.dataset.stallAfter, 30000),
        maxBackoff: number(element.dataset.maxBackoff, 30000),
    };
}

function boot(): void {
    document.querySelectorAll<HTMLElement>('[data-upload-queue-monitor]').forEach(element => {
        if (element.dataset.monitorReady === '1') {
            return;
        }
        element.dataset.monitorReady = '1';

        const options = readOptions(element);
        if (options !== null) {
            new QueueMonitor(element, options).start();
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
} else {
    boot();
}
