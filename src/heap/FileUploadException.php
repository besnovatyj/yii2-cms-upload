<?php


/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

declare(strict_types=1);

namespace Besnovatyj\Upload\heap;

use RuntimeException;
use Throwable;

/**
 * Исключение при ошибке загрузки файла.
 *
 * Маппит PHP UPLOAD_ERR_* коды в человекочитаемые сообщения.
 */
class FileUploadException extends RuntimeException
{
    private const array ERROR_MESSAGES = [
        UPLOAD_ERR_OK => 'Файл загружен успешно.',
        UPLOAD_ERR_INI_SIZE => 'Размер файла превышает upload_max_filesize в php.ini.',
        UPLOAD_ERR_FORM_SIZE => 'Размер файла превышает MAX_FILE_SIZE в HTML-форме.',
        UPLOAD_ERR_PARTIAL => 'Файл загружен частично.',
        UPLOAD_ERR_NO_FILE => 'Файл не был загружен.',
        UPLOAD_ERR_NO_TMP_DIR => 'Отсутствует временная директория.',
        UPLOAD_ERR_CANT_WRITE => 'Не удалось записать файл на диск.',
        UPLOAD_ERR_EXTENSION => 'PHP-расширение остановило загрузку.',
    ];

    public readonly int $errorCode;

    public function __construct(int $errorCode, string $fallbackMessage = 'Неизвестная ошибка загрузки.', ?Throwable $previous = null)
    {
        $this->errorCode = $errorCode;
        $message = self::ERROR_MESSAGES[$errorCode] ?? $fallbackMessage;

        parent::__construct("{$message} (код: {$errorCode})", $errorCode, $previous);
    }
}
