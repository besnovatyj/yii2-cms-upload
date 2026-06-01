<?php


/*
 * Copyright (c) 2026 Besnovatyj. Licensed under the MIT License.
 */

namespace common\components\upload;

use Besnovatyj\Helpers\FilesystemHelper;
use Yii;
use yii\base\Component;
use yii\base\Exception;
use yii\helpers\FileHelper;

// TODO смотри рядом новый класс UploadFromUrl

/**
 * Class UploadedFileFromUrl
 *
 * @author Original: igogo5yo/yii2-upload-from-url
 */
class UploadFileFromUrl extends Component
{
    public $url;
    public $referer;
    public $location;
    public $name;
    public $baseName;
    public $extension;
    public $type;
    public $size;
    public $error;

    private static $_file;

    /**
     * String output.
     * This is PHP magic method that returns string representation of an object.
     * The implementation here returns the uploaded file's name.
     * @return string the string representation of the object
     */
    public function __toString()
    {
        return $this->name;
    }

    public static function getInstancesByUrl($url)
    {
        $file = self::loadFileFromUrl($url);
        return isset($file[$url]) ? new static($file[$url]) : null;
    }

    /**
     * Cleans up the loaded UploadedFile instances.
     * This method is mainly used by test scripts to set up a fixture.
     */
    public static function reset()
    {
        self::$_file = null;
    }

    /**
     * Saves the uploaded file.
     * If the target file `$file` already exists, it will be overwritten.
     * @param string $file the file path or a path alias used to save the uploaded file.
     * If true, you will not be able to save the uploaded file again in the current request.
     * @return bool true whether the file is saved successfully
     * @throws Exception
     * @see error
     */
    public function saveAs($file)
    {
        if ($this->getHasError()) {
            return false;
        }
        if (!is_dir($file = Yii::getAlias($file))) {
            FilesystemHelper::createDirectoryRecursively(pathinfo($file, PATHINFO_DIRNAME));
        }

        $targetFile = Yii::getAlias($file);
        if (is_resource($this->url)) {
            $result = $this->copyTempFile($targetFile);
            return (bool)$result;
        }

        if (isset($this->location) && !empty($this->location)) {
            return copy($this->location, $targetFile);
        }

        return copy($this->url, $targetFile);
//      return file_put_contents($this->url, file_get_contents($targetFile));
    }

    /**
     * Copy temporary file into file specified
     *
     * @param string $targetFile path of the file to copy to
     * @return bool|int the total count of bytes copied, or false on failure
     * @since 2.0.32
     */
    protected function copyTempFile($targetFile)
    {
        // TODO GD imagejpeg - https://www.php.net/manual/ru/function.imagejpeg.php Если требуется вывести Progressive JPEG (прогрессивное представление данных), то необходимо использовать функцию imageinterlace() для активации соответствующего режима.
        // TODO https://www.intechgrity.com/automatically-copy-images-png-jpeg-gif-from-remote-server-http-to-your-local-server-using-php/#
        // TODO https://php.he.net/manual/en/ref.image.php
        $target = fopen($targetFile, 'wb');
        if ($target === false) {
            return false;
        }
        $result = stream_copy_to_stream($this->url, $target);
        @fclose($target);
        return $result;
    }

    /**
     * @return bool whether there is an error with the uploaded file.
     * Check [[error]] for detailed error code information.
     */
    public function getHasError()
    {
        return $this->error != UPLOAD_ERR_OK;
    }

    /**
     * Creates UploadedFile instances from url.
     * @param string $url
     * @return array the UploadedFile instances
     */
    private static function loadFileFromUrl($url)
    {
//        if (self::$_file === null) {
        self::$_file = [];
        if (is_string($url)) {
            self::extendOptions(['url' => $url]);
        }
//        }
        return self::$_file;
    }

    protected static function extendOptions(array $options)
    {
        $headers = get_headers($options['url'], 1);

        if (isset($headers['Location'])) {
            $options['referer'] = $options['url'];
            $options['location'] = $headers['Location'];
            $parsed_url = parse_url($options['location']);
            $headers = get_headers($options['location'], 1);
        } else {
            $parsed_url = parse_url($options['url']);
        }

        if (!$parsed_url || !$headers || !preg_match('/^(HTTP)(.*)(200)(.*)/i', $headers[0])) {
            $options['error'] = UPLOAD_ERR_NO_FILE;
        }

        $options['name'] = isset($parsed_url['path']) ? pathinfo($parsed_url['path'], PATHINFO_BASENAME) : '';
        $options['baseName'] = isset($parsed_url['path']) ? pathinfo($parsed_url['path'], PATHINFO_FILENAME) : '';
        $options['extension'] = isset($parsed_url['path'])
            ? mb_strtolower(pathinfo($parsed_url['path'], PATHINFO_EXTENSION))
            : '';
        $options['size'] = $headers['Content-Length'] ?? 0;
        $options['type'] = $headers['Content-Type'] ?? FileHelper::getMimeTypeByExtension($options['name']);

        self::$_file[$options['url']] = $options;
    }
}
