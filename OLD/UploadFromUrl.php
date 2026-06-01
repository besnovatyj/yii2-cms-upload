<?php


/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

namespace common\components\upload;

use Besnovatyj\Helpers\FilesystemHelper;
use Yii;
use yii\base\Component;
use yii\base\Event;
use yii\base\Exception;
use yii\helpers\FileHelper;

// TODO смотри рядом старый класс UploadFileFromUrl

/**
 * Class UploadFromUrl
 * Handles downloading and saving files from a given URL.
 * Provides functionality similar to Yii's UploadedFile but for remote files.
 *
 * @author Original: igogo5yo/yii2-upload-from-url
 */
class UploadFromUrl extends Component
{
    // Events
    const string EVENT_BEFORE_SAVE = 'beforeSave';
    const string EVENT_AFTER_SAVE = 'afterSave';

    /**
     * @var string|null The URL of the file to download.
     */
    public ?string $url;

    /**
     * @var string|null The referer URL, if any.
     */
    public ?string $referer;

    /**
     * @var string|null The redirected URL, if applicable.
     */
    public ?string $location;

    /**
     * @var string|null The name of the file (with extension).
     */
    public ?string $name;

    /**
     * @var string|null The base name of the file (without extension).
     */
    public ?string $baseName;

    /**
     * @var string|null The file extension (lowercase).
     */
    public ?string $extension;

    /**
     * @var string|null The MIME type of the file.
     */
    public ?string $type;

    /**
     * @var int The size of the file in bytes.
     */
    public int $size = 0;

    /**
     * @var int The error code (UPLOAD_ERR_* constants).
     */
    public int $error = UPLOAD_ERR_NO_FILE;

    /**
     * @var array Allowed file extensions (e.g., ['jpg', 'png', 'pdf']).
     */
    public array $allowedExtensions = [];

    /**
     * @var int Maximum file size in bytes (default: 10MB).
     */
    public int $maxSize = 10485760;

    /**
     * @var int cURL timeout in seconds (default: 30 seconds).
     */
    public int $timeout = 30;

    /**
     * @var string User-Agent for HTTP requests.
     */
    public string $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0';

    /**
     * @var array Stores file metadata for URLs.
     */
    private static array $_file = [];

    /**
     * Returns the string representation of the object (file name).
     *
     * @return string The file name.
     */
    public function __toString()
    {
        return (string)$this->name;
    }

    /**
     * Creates an instance from a given URL.
     *
     * @param string $url The URL of the file to load.
     * @return static|null The UploadFromUrl instance or null if loading fails.
     */
    public static function getInstancesByUrl(string $url): null|static
    {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $file = self::loadFileFromUrl($url);
        return isset($file[$url]) ? new static($file[$url]) : null;
    }

    /**
     * Resets the stored file metadata.
     * Mainly used for testing purposes to clear the static cache.
     */
    public static function reset(): void
    {
        self::$_file = [];
    }

    /**
     * Saves the downloaded file to the specified path.
     *
     * @param string $file The target file path or path alias.
     * @return bool Whether the file was saved successfully.
     * @throws Exception If the directory cannot be created or file cannot be saved.
     */
    public function saveAs(string $file): bool
    {
        if ($this->getHasError()) {
            return false;
        }

        // Trigger beforeSave event
        $event = new Event();
        $this->trigger(self::EVENT_BEFORE_SAVE, $event);
        if (!$event->handled) {
            $targetFile = Yii::getAlias($file);
            $directory = pathinfo($targetFile, PATHINFO_DIRNAME);

            // Create directory if it doesn't exist
            if (!is_dir($directory)) {
                FilesystemHelper::createDirectoryRecursively($directory);
            }

            // Validate file extension and size
            if (!$this->validateFile()) {
                return false;
            }

            // Save file based on whether it's a resource or URL
            $result = is_resource($this->url)
                ? $this->copyTempFile($targetFile)
                : $this->downloadAndSave($targetFile);

            if ($result) {
                // Trigger afterSave event
                $this->trigger(self::EVENT_AFTER_SAVE, new Event());
                return true;
            }
        }

        return false;
    }

    /**
     * Validates the file's extension and size.
     *
     * @return bool Whether the file is valid.
     */
    protected function validateFile(): bool
    {
        if (!empty($this->allowedExtensions) && !in_array($this->extension, $this->allowedExtensions, true)) {
            $this->error = UPLOAD_ERR_EXTENSION;
            return false;
        }

        if ($this->size > $this->maxSize) {
            $this->error = UPLOAD_ERR_INI_SIZE;
            return false;
        }

        return true;
    }

    /**
     * Copies a temporary file (resource) to the target path.
     *
     * @param string $targetFile The path to save the file to.
     * @return bool|int The number of bytes copied or false on failure.
     */
    protected function copyTempFile(string $targetFile): bool|int
    {
        if (!is_resource($this->url)) {
            $this->error = UPLOAD_ERR_NO_FILE;
            return false;
        }

        $target = fopen($targetFile, 'wb');
        if ($target === false) {
            $this->error = UPLOAD_ERR_CANT_WRITE;
            return false;
        }

        $result = stream_copy_to_stream($this->url, $target);
        fclose($target);

        if ($result === false) {
            $this->error = UPLOAD_ERR_CANT_WRITE;
            return false;
        }

        return $result;
    }

    /**
     * Downloads and saves the file from the URL to the target path.
     *
     * @param string $targetFile The path to save the file to.
     * @return bool Whether the file was saved successfully.
     */
    protected function downloadAndSave(string $targetFile): bool
    {
        $ch = curl_init($this->location ?? $this->url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($ch, CURLOPT_USERAGENT, $this->userAgent);
        curl_setopt($ch, CURLOPT_FILE, $fp = fopen($targetFile, 'wb'));

        if ($fp === false) {
            $this->error = UPLOAD_ERR_CANT_WRITE;
            return false;
        }

        $result = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        fclose($fp);

        if ($result === false || $httpCode < 200 || $httpCode >= 300) {
            $this->error = UPLOAD_ERR_NO_FILE;
            @unlink($targetFile);
            return false;
        }

        return true;
    }

    /**
     * Checks if there is an error with the file.
     *
     * @return bool Whether an error exists.
     */
    public function getHasError(): bool
    {
        return $this->error !== UPLOAD_ERR_OK;
    }

    /**
     * Loads file metadata from the given URL.
     *
     * @param string $url The URL of the file.
     * @return array The file metadata.
     */
    private static function loadFileFromUrl(string $url): array
    {
        self::$_file[$url] = [];
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            self::$_file[$url] = ['error' => UPLOAD_ERR_NO_FILE];
            return self::$_file;
        }

        self::extendOptions(['url' => $url]);
        return self::$_file;
    }

    /**
     * Extends options with file metadata retrieved via cURL.
     *
     * @param array $options Initial options containing the URL.
     */
    protected static function extendOptions(array $options): void
    {
        $ch = curl_init($options['url']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
        curl_setopt($ch, CURLOPT_HEADER, true);
        curl_setopt($ch, CURLOPT_NOBODY, true);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0');
        curl_exec($ch);

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $contentLength = curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
        $effectiveUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);

        $options['error'] = ($httpCode >= 200 && $httpCode < 300) ? UPLOAD_ERR_OK : UPLOAD_ERR_NO_FILE;

        $parsedUrl = parse_url($effectiveUrl);
        $options['name'] = basename($parsedUrl['path'] ?? '');
        $options['baseName'] = pathinfo($options['name'], PATHINFO_FILENAME);
        $options['extension'] = mb_strtolower(pathinfo($options['name'], PATHINFO_EXTENSION));
        $options['size'] = max($contentLength, 0);
        $options['type'] = $contentType ?: FileHelper::getMimeTypeByExtension($options['name']);
        $options['location'] = $effectiveUrl !== $options['url'] ? $effectiveUrl : null;

        self::$_file[$options['url']] = $options;
    }
}
