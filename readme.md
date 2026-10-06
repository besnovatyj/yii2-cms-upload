# Upload Component — Система загрузки файлов

## Обзор

Переработанная система загрузки файлов и изображений для Yii2 ActiveRecord.
Один behavior для файлов и изображений. Чёткое разделение ответственностей.

## Структура

```
upload/
├── UploadBehavior.php          — единый behavior, lifecycle-хуки модели
├── PathResolver.php            — резолвинг шаблонов путей
├── NameGenerator.php           — генерация и санитизация имён файлов
├── ThumbnailProfile.php        — value object профиля превью
├── ThumbnailMode.php           — enum режимов превью (crop/resize)
├── ThumbnailGenerator.php      — генерация превью изображений
├── FileUploadException.php     — исключение загрузки
├── UrlDownloader.php           — скачивание файлов по URL
├── DownloadResult.php          — value object результата скачивания
└── Storage/
    ├── StorageInterface.php    — контракт хранилища
    ├── StorageException.php    — исключение хранилища
    └── LocalStorage.php        — локальная файловая система
```

## Интеграция в проект

### 1. Регистрация компонента хранилища

Через DIC, смотри `\Besnovatyj\Upload\Bootstrap`

### 2. Обновление модели Profile

Было:

```php
use common\components\upload\behaviors\ImageUploadBehavior;

public function behaviors(): array
{
    return [
        [
            'class' => ImageUploadBehavior::class,
            'attribute' => 'photo',
            'filePath' => '@static/origin/users/[[attribute_user_id]]/[[id]].[[extension]]',
            'fileUrl' => '@staticHostName/origin/users/[[attribute_user_id]]/[[id]].[[extension]]',
            'thumbPath' => '@static/cache/users/[[attribute_user_id]]/[[profile]]_[[id]].[[extension]]',
            'thumbUrl' => '@staticHostName/cache/users/[[attribute_user_id]]/[[profile]]_[[id]].[[extension]]',
            'thumbs' => [
                'admin' => ['width' => 100, 'height' => 70],
                'thumb' => ['width' => 370, 'height' => 370],
            ],
        ],
        ...parent::behaviors(),
    ];
}
```

Стало:

```php
use Besnovatyj\Upload\heap\UploadBehavior;
use Besnovatyj\Upload\heap\ThumbnailProfile;

public function behaviors(): array
{
    return [
        'photoUpload' => [
            'class' => UploadBehavior::class,
            'attribute' => 'photo',
            'pathTemplate' => 'origin/users/{attr.user_id}/{pk}.{extension}',
            'thumbnails' => [
                new ThumbnailProfile('admin', width: 100, height: 70),
                new ThumbnailProfile('thumb', width: 370, height: 370),
            ],
            'thumbPathTemplate' => 'cache/users/{attr.user_id}/{profile}_{pk}.{extension}',
        ],
        ...parent::behaviors(),
    ];
}
```

### 3. Обновление view-файлов и сервисов

Методы получения URL:

```php
// Было:
$model->getImageFileUrl('photo');
$model->getThumbFileUrl('photo', 'admin');
$model->getUploadedFileUrl('photo');
$model->getUploadedFilePath('photo');

// Стало:
$model->getUploadUrl('photo');
$model->getThumbUrl('photo', 'admin');
$model->getUploadPath('photo');
$model->getThumbPath('photo', 'admin');
```

Все методы поддерживают fallback URL:

```php
$model->getUploadUrl('photo', '/images/no-photo.png');
$model->getThumbUrl('photo', 'admin', '/images/no-photo-sm.png');
```

### 4. Удаление старых файлов

После миграции удалить:

- `app/common/components/upload/behaviors/FileUploadBehavior.php`
- `app/common/components/upload/behaviors/ImageUploadBehavior.php`
- `app/common/components/upload/behaviors/FileUploadException.php`
- `app/common/components/upload/behaviors/TODO.MD`
- `app/common/components/upload/behaviors/` (директория)
- `app/common/components/upload/UploadFromUrl.php`
- `app/common/components/upload/UploadFileFromUrl.php`

### 5. Поиск всех использований в проекте

Найти и обновить все файлы, ссылающиеся на старые классы:

```bash
grep -r "common\\\\components\\\\upload\\\\behaviors" app/ --include="*.php"
grep -r "ImageUploadBehavior\|FileUploadBehavior" app/ --include="*.php"
grep -r "getImageFileUrl\|getThumbFileUrl\|getUploadedFileUrl\|getUploadedFilePath" app/ --include="*.php"
```

---

## Шаблоны путей

Пути — относительные, без Yii-алиасов. Хранилище само добавляет `basePath` и `baseUrl`.

### Плейсхолдеры

| Плейсхолдер   | Описание                 | Пример значения           |
|---------------|--------------------------|---------------------------|
| `{pk}`        | Primary key модели       | `42`                      |
| `{model}`     | Имя класса (lcfirst)     | `profile`                 |
| `{attribute}` | Имя атрибута             | `photo`                   |
| `{extension}` | Расширение файла         | `jpg`                     |
| `{filename}`  | Имя без расширения       | `my-photo`                |
| `{basename}`  | Полное имя файла         | `my-photo.jpg`            |
| `{profile}`   | Профиль превью           | `admin`                   |
| `{attr.xxx}`  | Значение атрибута модели | `{attr.user_id}` → `5`    |
| `{md5.xxx}`   | MD5 от атрибута модели   | `{md5.email}` → `ab12...` |

### Примеры

```php
// Файл документа
'pathTemplate' => 'documents/{attr.user_id}/{pk}.{extension}'
// → documents/5/42.pdf

// Изображение с превью
'pathTemplate' => 'origin/gallery/{attr.gallery_id}/{pk}.{extension}'
'thumbPathTemplate' => 'cache/gallery/{attr.gallery_id}/{profile}_{pk}.{extension}'
// → origin/gallery/10/42.jpg
// → cache/gallery/10/admin_42.jpg
```

---

## Примеры конфигураций

### Простая загрузка файла (без превью)

```php
[
    'class' => UploadBehavior::class,
    'attribute' => 'document',
    'pathTemplate' => 'documents/{attr.user_id}/{pk}.{extension}',
]
```

### Изображение с превью

```php
use Besnovatyj\Upload\heap\ThumbnailProfile;
use Besnovatyj\Upload\heap\ThumbnailMode;

[
    'class' => UploadBehavior::class,
    'attribute' => 'photo',
    'pathTemplate' => 'origin/users/{attr.user_id}/{pk}.{extension}',
    'generateName' => true, // уникальные имена
    'thumbnails' => [
        new ThumbnailProfile('small', width: 100, height: 100, mode: ThumbnailMode::Crop),
        new ThumbnailProfile('medium', width: 400, height: 300),
        new ThumbnailProfile('large', width: 800, height: 600, quality: 90),
    ],
    'thumbPathTemplate' => 'cache/users/{attr.user_id}/{profile}_{pk}.{extension}',
]
```

### Превью в webp/avif (параметр `format`)

Формат превью задаётся per-профильно и не зависит от формата оригинала:

```php
'thumbnails' => [
    // формат оригинала (как раньше)
    new ThumbnailProfile('admin', width: 100, height: 70),
    // современный формат отдачи: энкодер + {extension} в пути превью станут webp
    new ThumbnailProfile('thumb', width: 370, height: 370, format: 'webp'),
    new ThumbnailProfile('hero', width: 1600, height: 900, format: 'avif', quality: 60),
],
```

Принципы:

- **Оригинал не перекодируется** — `format` касается только превью (оригинал остаётся
  источником для регенерации и скачивания).
- `format` определяет энкодер imagine/Imagick и подставляется в `{extension}` шаблона
  `thumbPathTemplate` — `getThumbUrl()` автоматически вернёт URL с новым расширением
  (`cache/users/5/thumb_1.webp`).
- Поддерживаемые значения зависят от сборки Imagick: проверить —
  `php -r "print_r(Imagick::queryFormats('WEBP')); print_r(Imagick::queryFormats('AVIF'));"`.
- `null` (дефолт) — прежнее поведение: формат оригинала.
- Рекомендация: `webp` — безопасный дефолт для превью (поддержка браузерами ~98%);
  `avif` — точечно для тяжёлых изображений (энкодинг заметно дороже, поддержка ~95%).

### Кастомная генерация имени

```php
[
    'class' => UploadBehavior::class,
    'attribute' => 'avatar',
    'pathTemplate' => 'avatars/{pk}.{extension}',
    'generateName' => fn(\yii\web\UploadedFile $file) => 'avatar_' . time(),
    'deleteOnEmpty' => true, // удалять файл если атрибут очищен
]
```

### Загрузка файла по URL

```php
use Besnovatyj\Upload\heap\UrlDownloader;

$downloader = new UrlDownloader(timeout: 60);
$result = $downloader->download(
    url: 'https://example.com/photo.jpg',
    allowedExtensions: ['jpg', 'png', 'webp'],
    maxSize: 5 * 1024 * 1024, // 5 MB
);

// Использование результата в модели
$model->photo = /* создать UploadedFile из $result->tempPath */;
$model->save();
$result->cleanup(); // удалить временный файл
```

---

## Фоновая генерация превью

Когда генерировать превью, решает `ThumbnailDispatcherInterface` из DI:

- `QueueThumbnailDispatcher` — в фоне через yii2-queue; выбирается по умолчанию, если в приложении
  есть компонент `queue`;
- `SyncThumbnailDispatcher` — сразу, в текущем процессе; по умолчанию, если компонента `queue` нет.

Выбор можно задать явно в `container.singletons` проекта — `Bootstrap` его не перезапишет:

```php
ThumbnailDispatcherInterface::class => SyncThumbnailDispatcher::class,
```

Очередь без запущенного воркера не ломает сайт (показываются оригиналы), но превью не появятся —
через 10 минут это попадёт в журнал сбоев.

Поведение:

- **Сохранение.** Оригинал записывается, старые файлы удаляются, генерация ставится — после коммита
  внешней транзакции (`db\AfterCommit`). При откате диск не меняется.
- **Задание — только данные** (`ThumbnailTask`: пути + профили), воркеру не нужна БД. Повторяется
  до 3 раз, существующие превью пропускаются.
- **`getThumbUrl()`** — одно обращение к ФС для запрошенного профиля. Превью есть → его URL с `?v=<mtime>`
  (cache-busting при замене картинки). Превью нет → URL оригинала и постановка генерации (не чаще раза
  в час на файл). `createThumbsOnRequest = false` — URL превью без обращения к ФС.
- **Сторож.** Если превью не появилось за 10 минут после постановки — это сбой, а не занятая очередь
  (воркер не запущен, задание выброшено очередью после падения процесса или превышения TTR): запись
  в журнал сбоев.
- **`hasThumb('file', 'thumb')`** — готово ли превью (для интерфейсов со статусом генерации).

Журнал сбоев (`ThumbnailFailureLogInterface`) по умолчанию пишет только в лог приложения.

## Модуль Upload

Ядро выше работает без установки модуля (L1 `Bootstrap`). Установленный модуль добавляет:

- таблицу `upload_thumbnail_failures` — журнал сбоев в БД (ошибки и «не появились вовремя»);
- страницу `/Upload/backend/thumbnails/index` — журнал с повтором и сквозной прогрев/перегенерация
  по модулям, реализующим `Besnovatyj\Contracts\upload\ThumbnailSourceProvider`;
- монитор очереди на той же странице (TypeScript, опрос раз в секунду, пауза на скрытой вкладке,
  предупреждение об остановленном воркере). **Счётчики — по всей очереди приложения, не только
  по превью.** Исходники — `assets/src/ts`, сборка — `npm install && npm run build` в `assets/`,
  `assets/dist` коммитится;
- плитку дашборда «Превью изображений»;
- консоль: `php yii Upload/thumbnails/sources`, `Upload/thumbnails/warm [<ключ>] [--force]`,
  `Upload/thumbnails/regenerate <класс модели> [<атрибут>] [--force]`.

Прогрев только ставит задания: веб-запрос и консоль отвечают сразу, обход записей делает воркер.

## Разница со старой системой

| Аспект                  | Было                                      | Стало                                 |
|-------------------------|-------------------------------------------|---------------------------------------|
| Классы behavior         | 2 (наследование)                          | 1 (final, без наследования)           |
| Файловые операции       | Разбросаны по behavior-ам                 | Изолированы в `LocalStorage`          |
| Резолвинг путей         | 30-строчный regex callback                | `PathResolver` с `strtr()`            |
| Конфигурация превью     | Сырые массивы                             | `ThumbnailProfile` (typed VO)         |
| Формат превью           | Только формат оригинала                   | Per-профильный `format` (webp/avif/…) |
| Режим превью            | Магическая строка `'thumbsType'`          | `ThumbnailMode` enum                  |
| Драйвер изображений     | Хардкод IMAGICK каждый вызов              | Настраивается в конструкторе          |
| Обработка ошибок превью | Нет (crash)                               | try/catch на каждый профиль           |
| Скачивание по URL       | 2 дублирующихся класса                    | 1 класс `UrlDownloader`               |
| Пути в модели           | `@static/...`, `@staticHostName/...`      | Относительные, storage добавляет базу |
| Конфиг в модели         | filePath + fileUrl + thumbPath + thumbUrl | pathTemplate + thumbPathTemplate      |
