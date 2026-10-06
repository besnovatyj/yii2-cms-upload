/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

import {fetchStatus} from './api';
import MonitorView from './MonitorView';
import type {MonitorOptions, StatusData} from './types';

/**
 * Монитор очереди заданий на странице модуля Upload.
 *
 * ВНИМАНИЕ: считается ВСЯ очередь приложения (письма, доменные события, превью и т.д.),
 * а не только задания генерации превью. Отделить задания превью можно только разбором каждого
 * сообщения на сервере — слишком дорого для опроса раз в секунду. Во время прогрева почти все
 * задания в очереди — превью, поэтому картина всё равно показательна. Счётчики сбоев и таблица
 * последних сбоев — только по превью (журнал модуля Upload).
 *
 * Опрос:
 *  - раз в `interval` мс; следующий запрос — только после завершения предыдущего;
 *  - пауза, пока вкладка скрыта (`visibilitychange`): фоновая вкладка не нагружает сервер;
 *  - после ошибки — экспоненциальная задержка до `maxBackoff`, ошибка показывается в виджете.
 *
 * Скорость — по приросту «выполнено» между опросами (сглаженная). Если очередь не пуста,
 * а «выполнено» не растёт дольше `stallAfter`, показывается предупреждение об остановленном воркере.
 */
export default class QueueMonitor {
    /** Вес нового замера в сглаженной скорости */
    private static readonly RATE_SMOOTHING = 0.3;

    private readonly view: MonitorView;
    private timer: number | null = null;
    private controller: AbortController | null = null;
    private errorCount = 0;

    private lastDone: number | null = null;
    private lastSampleAt: number | null = null;
    private lastProgressAt: number = Date.now();
    private rate: number | null = null;

    constructor(root: HTMLElement, private readonly options: MonitorOptions) {
        this.view = new MonitorView(root);
    }

    /** Запустить опрос и следить за видимостью вкладки. */
    start(): void {
        document.addEventListener('visibilitychange', () => this.onVisibilityChange());
        this.view.renderStatus('Загрузка…');
        void this.poll();
    }

    private onVisibilityChange(): void {
        if (document.hidden) {
            this.stop();
            this.view.renderStatus('Пауза: вкладка не активна.');
            return;
        }
        // После паузы прирост «выполнено» за паузу не должен попасть в скорость.
        this.lastDone = null;
        this.lastSampleAt = null;
        this.lastProgressAt = Date.now();
        void this.poll();
    }

    private stop(): void {
        if (this.timer !== null) {
            window.clearTimeout(this.timer);
            this.timer = null;
        }
        this.controller?.abort();
        this.controller = null;
    }

    private schedule(delay: number): void {
        if (document.hidden) {
            return;
        }
        this.timer = window.setTimeout(() => {
            this.timer = null;
            void this.poll();
        }, delay);
    }

    private async poll(): Promise<void> {
        this.stop();
        const controller = new AbortController();
        this.controller = controller;

        try {
            const data = await fetchStatus(this.options.endpoint, controller.signal);
            this.errorCount = 0;
            this.apply(data);
            this.view.renderStatus(`Обновлено ${new Date().toLocaleTimeString('ru-RU')}`);
            this.schedule(this.options.interval);
        } catch (error: unknown) {
            if (controller.signal.aborted) {
                return; // Остановлено паузой — не ошибка.
            }
            this.errorCount++;
            const delay = Math.min(this.options.interval * 2 ** this.errorCount, this.options.maxBackoff);
            const message = error instanceof Error ? error.message : String(error);
            this.view.renderStatus(`⚠ Ошибка обновления: ${message}. Повтор через ${Math.round(delay / 1000)} с.`, 'danger');
            this.schedule(delay);
        } finally {
            if (this.controller === controller) {
                this.controller = null;
            }
        }
    }

    private apply(data: StatusData): void {
        const now = Date.now();
        const {queue, failures} = data;

        this.updateRate(queue.done, now);
        this.view.renderCounts(queue, failures.error, failures.stale, this.rate);
        this.view.renderFailures(failures.latest);
        this.view.renderStall(this.stallMessage(queue.waiting, queue.done, now));
    }

    /** Сглаженная скорость по приросту «выполнено» между замерами. */
    private updateRate(done: number | null, now: number): void {
        if (done === null) {
            this.rate = null;
            return;
        }

        if (this.lastDone !== null && this.lastSampleAt !== null && now > this.lastSampleAt) {
            const instant = Math.max(0, done - this.lastDone) / ((now - this.lastSampleAt) / 1000);
            this.rate = this.rate === null
                ? instant
                : this.rate + QueueMonitor.RATE_SMOOTHING * (instant - this.rate);
        }

        if (this.lastDone === null || done !== this.lastDone) {
            this.lastProgressAt = now;
        }
        this.lastDone = done;
        this.lastSampleAt = now;
    }

    /** Текст предупреждения, если очередь стоит, или null. */
    private stallMessage(waiting: number | null, done: number | null, now: number): string | null {
        if (waiting === null || done === null || waiting === 0) {
            this.lastProgressAt = waiting === 0 ? now : this.lastProgressAt;
            return null;
        }

        const idleSeconds = Math.floor((now - this.lastProgressAt) / 1000);
        if (now - this.lastProgressAt < this.options.stallAfter) {
            return null;
        }

        return `В очереди ${waiting.toLocaleString('ru-RU')} заданий, но за ${idleSeconds} с ни одно не выполнено. `
            + 'Похоже, воркер очереди не запущен.';
    }
}
