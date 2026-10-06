/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

/**
 * ESBuild configuration for yii2-cms-upload widgets
 *
 * src/ts/index.ts → dist/js/queue-monitor.js
 *
 * Бандл — монитор очереди на странице модуля Upload. Самозапускается на элементах
 * `[data-upload-queue-monitor]`, ничего не экспортирует в window.
 */

import * as esbuild from 'esbuild';

const isWatch = process.argv.includes('--watch');

const buildOptions = {
    entryPoints: ['src/ts/index.ts'],
    outfile: 'dist/js/queue-monitor.js',
    bundle: true,
    format: 'iife',
    target: 'es2020',
    sourcemap: true,
    minify: true,
    treeShaking: true,
    platform: 'browser',
    tsconfig: './tsconfig.json',
    logLevel: 'info',
};

const build = async () => {
    if (isWatch) {
        const ctx = await esbuild.context(buildOptions);
        await ctx.watch();
        console.log('Watching TS... (queue-monitor.js)');
    } else {
        await esbuild.build(buildOptions);
        console.log('Build completed: dist/js/queue-monitor.js');
    }
};

build().catch(() => process.exit(1));
