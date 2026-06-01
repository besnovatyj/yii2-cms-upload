<?php


/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\heap;

use RuntimeException;
use yii\helpers\FileHelper;

/**
 * Утилита скачивания файлов по URL.
 *
 * Standalone-класс, не связан с behavior. Скачивает файл во временную директорию,
 * возвращает результат как DownloadResult. Вызывающий код использует результат
 * как обычный upload.
 *
 * Пример:
 * ```php
 * $downloader = new UrlDownloader();
 * $result = $downloader->download('https://example.com/photo.jpg');
 * // $result->tempPath — путь к скачанному файлу
 * // $result->originalName — 'photo.jpg'
 * // $result->extension — 'jpg'
 * ```
 */
final class UrlDownloader
{
    /** @var int Таймаут cURL в секундах */
    private int $timeout;

    /** @var string User-Agent для HTTP-запросов */
    private string $userAgent;

    /** @var int Максимальное количество редиректов */
    private int $maxRedirects;

    public function __construct(
        int $timeout = 30,
        string $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Gecko/20100101 Firefox/133.0',
        int $maxRedirects = 5,
    ) {
        $this->timeout = $timeout;
        $this->userAgent = $userAgent;
        $this->maxRedirects = $maxRedirects;
    }

    /**
     * Скачивает файл по URL во временную директорию.
     *
     * @param string $url URL файла
     * @param string[] $allowedExtensions Допустимые расширения (пустой массив = все)
     * @param int $maxSize Максимальный размер в байтах (0 = без ограничений)
     * @return DownloadResult Результат скачивания
     * @throws RuntimeException Если URL невалиден, скачивание не удалось, или файл не прошёл валидацию
     */
    public function download(string $url, array $allowedExtensions = [], int $maxSize = 0): DownloadResult
    {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new RuntimeException("Невалидный URL: {$url}");
        }

        // Получаем метаданные через HEAD-запрос
        $meta = $this->fetchMetadata($url);

        // Валидируем
        if (!empty($allowedExtensions) && !in_array($meta['extension'], $allowedExtensions, true)) {
            throw new RuntimeException("Расширение '{$meta['extension']}' не разрешено.");
        }
        if ($maxSize > 0 && $meta['size'] > $maxSize) {
            throw new RuntimeException("Размер файла ({$meta['size']} байт) превышает лимит ({$maxSize} байт).");
        }

        // Скачиваем во временный файл
        $tempPath = tempnam(sys_get_temp_dir(), 'dl_');
        $this->downloadToFile($meta['effectiveUrl'], $tempPath);

        return new DownloadResult(
            tempPath: $tempPath,
            originalName: $meta['name'],
            extension: $meta['extension'],
            mimeType: $meta['mimeType'],
            size: $meta['size'] > 0 ? $meta['size'] : (int)filesize($tempPath),
        );
    }

    /**
     * Получает метаданные файла через HEAD-запрос.
     *
     * @param string $url
     * @return array{name: string, extension: string, mimeType: string, size: int, effectiveUrl: string}
     */
    private function fetchMetadata(string $url): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => $this->maxRedirects,
            CURLOPT_HEADER => true,
            CURLOPT_NOBODY => true,
            CURLOPT_USERAGENT => $this->userAgent,
            CURLOPT_TIMEOUT => $this->timeout,
        ]);
        curl_exec($ch);

        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($httpCode < 200 || $httpCode >= 300) {
            curl_close($ch);
            throw new RuntimeException("HTTP-ошибка: {$httpCode} для URL: {$url}");
        }

        $contentType = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $contentLength = (int)curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
        $effectiveUrl = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);

        $parsedUrl = parse_url($effectiveUrl);
        $name = basename($parsedUrl['path'] ?? 'download');
        $extension = mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));

        // Если расширения нет — пробуем определить из MIME
        if ($extension === '') {
            $extensions = FileHelper::getExtensionsByMimeType($contentType);
            $extension = $extensions[0] ?? '';
        }

        return [
            'name' => $name,
            'extension' => $extension,
            'mimeType' => $contentType,
            'size' => max($contentLength, 0),
            'effectiveUrl' => $effectiveUrl,
        ];
    }

    /**
     * Скачивает файл в указанный путь через cURL.
     *
     * @param string $url URL для скачивания
     * @param string $targetPath Путь для сохранения
     * @throws RuntimeException
     */
    private function downloadToFile(string $url, string $targetPath): void
    {
        $fp = fopen($targetPath, 'wb');
        if ($fp === false) {
            throw new RuntimeException("Не удалось открыть файл для записи: {$targetPath}");
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => $this->maxRedirects,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_USERAGENT => $this->userAgent,
            CURLOPT_FILE => $fp,
        ]);

        $result = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        fclose($fp);

        if ($result === false || $httpCode < 200 || $httpCode >= 300) {
            @unlink($targetPath);
            throw new RuntimeException("Не удалось скачать файл: HTTP {$httpCode}");
        }
    }
}
