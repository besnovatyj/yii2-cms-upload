Может, перейти на формат для указания разрешения фотографий в виде `150*250*80*thumbnail`?
`width*height*quality*thumbsType`

---

Идея взята у
[voskobovich/yii2-upload-behavior](https://github.com/voskobovich/yii2-upload-behavior)
и [yii-dream-team/yii2-upload-behavior](https://github.com/yii-dream-team/yii2-upload-behavior)

### Использование

Пример конфигурации поведения в модели:

```php
public function behaviors()
{
    return [
        'imageUpload' => [
            'class' => 'behaviors\upload\my_old_to_delete\ImageUploadBehavior',
            'attribute' => 'image',
            'filePath' => '@webroot/images/[[pk]].[[extension]]',
            'fileUrl' => '/images/[[pk]].[[extension]]',
            'thumbPath' => '@webroot/images/thumbs/[[profile]]_[[pk]].[[extension]]',
            'thumbUrl' => '/images/thumbs/[[profile]]_[[pk]].[[extension]]',
            'thumbs' => [
                'thumb' => ['width' => 200, 'height' => 200, 'quality' => 80, 'thumbsType' => 'thumbnail'],
                'medium' => ['width' => 800, 'height' => 600, 'quality' => 90, 'thumbsType' => 'resize'],
            ],
            'createThumbsOnSave' => true,
            'createThumbsOnRequest' => true,
            'deleteOldOnEmpty' => true,
            'directoryPermissions' => 0755,
        ],
    ];
}
```

---

### Дополнительные шаги

1. **Тестирование**:
  - Рекомендуется написать модульные тесты с использованием `Codeception` или `PHPUnit` для проверки загрузки файлов, создания thumbnails, удаления файлов и обработки ошибок.
  - Пример теста:
    ```php
    public function testImageUpload()
    {
        $model = new MyModel();
        $model->image = UploadedFile::getInstanceByName('image');
        $model->save();
        $this->assertTrue(is_file($model->getImageFileUrl('image')));
        $this->assertTrue(is_file($model->getThumbFileUrl('image', 'thumb')));
    }
    ```

2. **Локализация**:
  - Сообщения об ошибках (например, в `FileUploadException` и валидации MIME-типов) используют `Yii::t()` для поддержки локализации.

3. **Асинхронная обработка**:
  - Для больших изображений или множества thumbnails рассмотрите использование очередей (`Yii Queue`) для асинхронного создания thumbnails.
