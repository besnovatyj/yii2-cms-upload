/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

import type {FailureRow, QueueCounts} from './types';

/** Ключи плиток-счётчиков */
type StatKey = 'waiting' | 'delayed' | 'reserved' | 'done' | 'rate' | 'errors' | 'stale';

/**
 * Представление монитора очереди: строит разметку один раз и обновляет значения на месте.
 *
 * Весь текст выводится через `textContent` — данные журнала (пути, сообщения об ошибках)
 * не интерпретируются как HTML. Оформление — классы Bootstrap 5 админки, без своих стилей.
 */
export default class MonitorView {
    private readonly stats = new Map<StatKey, HTMLElement>();
    private readonly statusLine: HTMLElement;
    private readonly stallAlert: HTMLElement;
    private readonly failuresBody: HTMLElement;
    private readonly failuresEmpty: HTMLElement;

    constructor(private readonly root: HTMLElement) {
        root.replaceChildren();

        // Счётчики — по всей очереди приложения, а не только по превью: подпись говорит об этом прямо.
        const caption = this.el('div', 'small text-muted mb-2',
            'Очередь приложения: все задания (письма, события, превью и т.д.), не только превью.');

        this.stallAlert = this.el('div', 'alert alert-warning py-2 mb-2 d-none');

        const grid = this.el('div', 'row g-2 mb-2');
        grid.append(
            this.stat('waiting', 'Ожидают'),
            this.stat('delayed', 'Отложены'),
            this.stat('reserved', 'Выполняются'),
            this.stat('done', 'Выполнено'),
            this.stat('rate', 'Скорость, задан./с'),
            this.stat('errors', 'Ошибки превью'),
            this.stat('stale', 'Превью не появились'),
        );

        this.statusLine = this.el('div', 'small text-muted mb-3');

        const failuresTitle = this.el('div', 'fw-semibold small mb-1', 'Последние сбои генерации превью');
        this.failuresEmpty = this.el('div', 'small text-success', 'Сбоев нет.');
        const table = this.el('table', 'table table-sm small align-middle mb-0 d-none');
        const head = this.el('thead');
        const headRow = this.el('tr');
        for (const title of ['Причина', 'Профиль', 'Превью', 'Сообщение', 'Попыток', 'Когда']) {
            headRow.append(this.el('th', '', title));
        }
        head.append(headRow);
        this.failuresBody = this.el('tbody');
        table.append(head, this.failuresBody);

        root.append(caption, this.stallAlert, grid, this.statusLine, failuresTitle, this.failuresEmpty, table);
    }

    /** Обновить счётчики очереди и сбоев. */
    renderCounts(queue: QueueCounts, errors: number, stale: number, rate: number | null): void {
        this.setStat('waiting', queue.waiting);
        this.setStat('delayed', queue.delayed);
        this.setStat('reserved', queue.reserved);
        this.setStat('done', queue.done);
        this.setStat('rate', rate === null ? null : Math.round(rate * 10) / 10);
        this.setStat('errors', errors, errors > 0 ? 'text-danger' : 'text-success');
        this.setStat('stale', stale, stale > 0 ? 'text-warning' : 'text-success');
    }

    /** Обновить таблицу последних сбоев. */
    renderFailures(rows: FailureRow[]): void {
        const table = this.failuresBody.closest('table') as HTMLElement;
        table.classList.toggle('d-none', rows.length === 0);
        this.failuresEmpty.classList.toggle('d-none', rows.length > 0);

        this.failuresBody.replaceChildren(...rows.map(row => {
            const tr = this.el('tr');
            const reason = this.el('span', `badge ${row.reason === 'error' ? 'text-bg-danger' : 'text-bg-warning'}`, row.reasonLabel);
            const reasonCell = this.el('td');
            reasonCell.append(reason);
            const pathCell = this.el('td', 'text-break');
            pathCell.append(this.el('code', '', row.path));
            tr.append(
                reasonCell,
                this.el('td', '', row.profile),
                pathCell,
                this.el('td', 'text-break', row.message),
                this.el('td', '', String(row.attempts)),
                this.el('td', 'text-nowrap', new Date(row.updatedAt * 1000).toLocaleString('ru-RU')),
            );
            return tr;
        }));
    }

    /** Строка состояния опроса: время обновления, пауза или ошибка. */
    renderStatus(text: string, kind: 'muted' | 'danger' = 'muted'): void {
        this.statusLine.className = `small mb-3 text-${kind}`;
        this.statusLine.textContent = text;
    }

    /** Предупреждение «воркер, похоже, не работает»; null — скрыть. */
    renderStall(text: string | null): void {
        this.stallAlert.classList.toggle('d-none', text === null);
        this.stallAlert.textContent = text ?? '';
    }

    private stat(key: StatKey, label: string): HTMLElement {
        const col = this.el('div', 'col-6 col-md-4 col-xl');
        const box = this.el('div', 'border rounded p-2 text-center h-100');
        const value = this.el('div', 'fs-4 fw-semibold', '—');
        box.append(value, this.el('div', 'small text-muted', label));
        col.append(box);
        this.stats.set(key, value);
        return col;
    }

    private setStat(key: StatKey, value: number | null, colorClass: string = ''): void {
        const element = this.stats.get(key);
        if (!element) {
            return;
        }
        element.textContent = value === null ? '—' : value.toLocaleString('ru-RU');
        element.className = `fs-4 fw-semibold ${value === null ? 'text-muted' : colorClass}`;
        element.title = value === null ? 'Драйвер очереди не отдаёт это значение' : '';
    }

    private el<K extends keyof HTMLElementTagNameMap>(tag: K, className: string = '', text?: string): HTMLElementTagNameMap[K] {
        const element = document.createElement(tag);
        if (className !== '') {
            element.className = className;
        }
        if (text !== undefined) {
            element.textContent = text;
        }
        return element;
    }
}
