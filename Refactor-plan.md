# Редизайн системы загрузки файлов

## Контекст

Текущий код в `app/common/components/upload/` — запутанный, сложный для понимания и доработки. Два behavior-класса (~610 строк) смешивают 5+ ответственностей: lifecycle-хуки модели, резолвинг путей через regex, файловые операции, генерацию имён, генерацию превью. Каждый раз при необходимости разобраться тратится много времени. Обратная совместимость не нужна — проект в бете.

**Цель:** Переписать с нуля — чисто, понятно, удобно в работе и поддержке.

---

## Новая архитектура

### Структура файлов

```
app/common/components/upload/
├── UploadBehavior.php           (~130 строк) — единый behavior, lifecycle-хуки
├── PathResolver.php             (~50 строк)  — резолвинг шаблонов путей
├── NameGenerator.php            (~25 строк)  — стратегии именования файлов
├── ThumbnailProfile.php         (~20 строк)  — value object профиля превью
├── ThumbnailMode.php            (~10 строк)  — enum режимов превью
├── ThumbnailGenerator.php       (~70 строк)  — генерация превью (Imagine)
├── FileUploadException.php      (~20 строк)  — исключение (модернизация текущего)
├── UrlDownloader.php            (~70 строк)  — скачивание файлов по URL
└── Storage/
    ├── StorageInterface.php     (~15 строк)  — контракт хранилища
    └── LocalStorage.php         (~50 строк)  — реализация для локальной ФС
```

**Итого:** ~460 строк вместо ~610, но разбито на 10 классов с чёткой ответственностью каждого.

---

### 1. `StorageInterface` — контракт хранилища

**Файл:** `app/common/components/upload/Storage/StorageInterface.php`
**Namespace:** `common\components\upload\Storage`

```php
interface StorageInterface
{
    public function save(string $relativePath, string $sourcePath): void;
    public function delete(string $relativePath): void;
    public function exists(string $relativePath): bool;
    public function getAbsolutePath(string $relativePath): string;
    public function getUrl(string $relativePath): string;
}
```

Все пути в системе — **относительные** (например `origin/users/5/1.jpg`). Хранилище добавляет базовый путь/URL. Это шов для будущего S3, но сейчас реализуем только локальное хранилище.

### 2. `LocalStorage` — локальная файловая система

**Файл:** `app/common/components/upload/Storage/LocalStorage.php`
**Namespace:** `common\components\upload\Storage`

Yii2-компонент с двумя свойствами:
- `basePath` — абсолютный путь (`@static`)
- `baseUrl` — URL-префикс (`@staticHostName`)

Все файловые операции (`save`, `delete`, `exists`) работают относительно `basePath`. Создание директорий — внутри `save()`. **Ни один другой класс не трогает файловую систему напрямую.**

**Регистрация в конфиге приложения:**
```php
'components' => [
    'uploadStorage' => [
        'class' => \common\components\upload\Storage\LocalStorage::class,
        'basePath' => '@static',
        'baseUrl' => $params['staticHostName'],
    ],
],
```

### 3. `PathResolver` — резолвинг шаблонов путей

**Файл:** `app/common/components/upload/PathResolver.php`
**Namespace:** `common\components\upload`

Заменяет 30-строчный regex-callback из `FileUploadBehavior::resolvePath()`.

```php
final class PathResolver
{
    public static function resolve(
        string $template,
        ActiveRecord $model,
        string $attribute,
        ?string $extension = null,
        ?string $profile = null,
    ): string
```

**Ключевые решения:**
- Синтаксис `{placeholder}` вместо `[[placeholder]]` — стандартнее, однозначнее
- Динамические атрибуты через `{attr.user_id}` — явно, без магии `attribute_`
- Реализация через `strtr()` + один `preg_replace_callback` только для `{attr.*}` — проще, быстрее
- Чистая статическая функция без состояния — легко тестировать

**Поддерживаемые плейсхолдеры:**
| Плейсхолдер | Значение |
|---|---|
| `{pk}` | Primary key модели |
| `{model}` | Имя класса модели (lcfirst) |
| `{attribute}` | Имя атрибута |
| `{extension}` | Расширение файла |
| `{filename}` | Имя файла без расширения |
| `{basename}` | Имя файла с расширением |
| `{profile}` | Имя профиля превью |
| `{attr.xxx}` | Значение атрибута `xxx` модели |
| `{md5.xxx}` | MD5 от атрибута `xxx` модели |

### 4. `ThumbnailMode` — enum режимов

**Файл:** `app/common/components/upload/ThumbnailMode.php`

```php
enum ThumbnailMode: string
{
    case Crop = 'crop';       // обрезка до точных размеров
    case Resize = 'resize';   // масштабирование с сохранением пропорций
}
```

### 5. `ThumbnailProfile` — value object

**Файл:** `app/common/components/upload/ThumbnailProfile.php`

```php
final readonly class ThumbnailProfile
{
    public function __construct(
        public string $name,
        public int $width,
        public int $height,
        public int $quality = 80,
        public ThumbnailMode $mode = ThumbnailMode::Resize,
    ) {}
}
```

Заменяет сырые массивы `['width' => 100, 'height' => 70]` — типизированный, самодокументирующийся объект с именованными аргументами.

### 6. `ThumbnailGenerator` — генерация превью

**Файл:** `app/common/components/upload/ThumbnailGenerator.php`
**Namespace:** `common\components\upload`

```php
final class ThumbnailGenerator
{
    public function __construct(
        private readonly StorageInterface $storage,
        private readonly string $driver = 'imagick',
    ) {}

    /** @param ThumbnailProfile[] $profiles */
    public function generate(
        string $sourcePath,
        array $profiles,
        callable $pathFactory,  // fn(ThumbnailProfile): string — возвращает относительный путь
    ): void
```

**Ключевые решения:**
- Получает `StorageInterface` — сохраняет превью через хранилище, не напрямую на диск
- Драйвер настраивается в конструкторе, не хардкодится при каждом вызове
- `$pathFactory` — вызывающий код контролирует где хранить превью, генератор не знает о шаблонах путей
- Каждый профиль оборачивается в try/catch — ошибка одного не крашит остальные
- Пропускает генерацию если `$storage->exists()` вернул true
- **Ничего не знает о Yii2-моделях или behavior-ах** — чистый сервис обработки изображений

### 7. `NameGenerator` — утилита именования

**Файл:** `app/common/components/upload/NameGenerator.php`

```php
final class NameGenerator
{
    public static function sanitize(string $filename): string;  // preg_replace небезопасных символов
    public static function unique(string $extension): string;    // uniqid + расширение
}
```

### 8. `UploadBehavior` — единый behavior

**Файл:** `app/common/components/upload/UploadBehavior.php`
**Namespace:** `common\components\upload`

Заменяет ОБА старых behavior-а (`FileUploadBehavior` + `ImageUploadBehavior`). Наследования нет — `final` класс. Если превью не нужны — просто не указываешь `thumbnails`.

```php
final class UploadBehavior extends \yii\base\Behavior
{
    // --- Конфигурация ---
    public string $attribute = 'file';
    public string $pathTemplate;                     // 'origin/users/{attr.user_id}/{pk}.{extension}'
    public bool $deleteOnEmpty = false;
    public \Closure|bool $generateName = false;       // true = uniqid, Closure = кастом

    /** @var ThumbnailProfile[] */
    public array $thumbnails = [];
    public ?string $thumbPathTemplate = null;         // обязателен если thumbnails не пуст
    public bool $createThumbsOnSave = true;
    public bool $createThumbsOnRequest = true;

    // --- Зависимости ---
    public string|StorageInterface $storage = 'uploadStorage';  // ID компонента или инстанс
```

**Lifecycle-хуки (единственное что behavior делает как behavior):**

| Событие | Что происходит |
|---|---|
| `beforeValidate` | Захватывает `UploadedFile`, присваивает атрибуту |
| `beforeSave` | Если новый файл: имя в атрибут, старый файл на удаление. Если нет файла при update: восстановить старое значение или очистить |
| `afterSave` | Сохраняет файл через storage. Если есть thumbnails — генерирует. Тригерит event |
| `beforeDelete` | Удаляет файл и все превью через storage |

**Публичный API (доступен на owner-модели через Yii2 behavior injection):**
```php
$model->getUploadUrl('photo');                    // URL оригинала
$model->getUploadPath('photo');                   // путь оригинала
$model->getThumbUrl('photo', 'admin');            // URL превью профиля 'admin'
$model->getThumbPath('photo', 'admin');           // путь превью
```

**Внутри behavior делегирует:**
- `PathResolver::resolve()` — вычисление путей
- `NameGenerator` — генерация/санитизация имён
- `StorageInterface` — все файловые операции
- `ThumbnailGenerator` — генерация превью (lazy-инициализация при необходимости)

### 9. `UrlDownloader` — скачивание по URL

**Файл:** `app/common/components/upload/UrlDownloader.php`

Заменяет оба текущих класса (`UploadFromUrl` + `UploadFileFromUrl`). Standalone-утилита, не связана с behavior.

```php
final class UrlDownloader
{
    public function download(string $url): DownloadResult;
    // DownloadResult: tempPath, originalName, extension, mimeType, size
}
```

Вызывающий код (контроллер/сервис) использует результат как обычный upload.

---

## Пример использования: Profile

**Конфиг модели (было → стало):**

```php
// БЫЛО: 15 строк запутанной конфигурации с [[attribute_user_id]], [[id]], [[profile]]
// СТАЛО:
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
    ];
}
```

**Что изменилось:**
- Нет `filePath`/`fileUrl`/`thumbPath`/`thumbUrl` — только `pathTemplate` и `thumbPathTemplate` (URL вычисляет storage)
- Нет `@static`/`@staticHostName` в модели — это забота storage
- `ThumbnailProfile` вместо сырых массивов — типизированно, самодокументирующийся
- Пути относительные — проще читать

---

## Схема зависимостей

```
Profile (ActiveRecord)
    │
    └── UploadBehavior
            ├── PathResolver          (static, без состояния)
            ├── NameGenerator         (static, без состояния)
            ├── StorageInterface
            │       └── LocalStorage  (basePath, baseUrl)
            └── ThumbnailGenerator
                    ├── StorageInterface (тот же инстанс)
                    ├── Imagine library
                    └── ThumbnailProfile[] (value objects)
```

Нет циклических зависимостей. Чёткое владение. Storage переиспользуется.

---

## План реализации

### Шаг 1: Storage-слой
- Создать `Storage/StorageInterface.php`
- Создать `Storage/LocalStorage.php`
- Добавить `uploadStorage` компонент в конфиг приложения (`app/common/config/main.php` или `main-local.php`)

### Шаг 2: Утилиты
- Создать `ThumbnailMode.php` (enum)
- Создать `ThumbnailProfile.php` (value object)
- Создать `PathResolver.php`
- Создать `NameGenerator.php`
- Модернизировать `FileUploadException.php`

### Шаг 3: ThumbnailGenerator
- Создать `ThumbnailGenerator.php`
- Настраиваемый драйвер, try/catch на каждый профиль, делегирование storage

### Шаг 4: UploadBehavior
- Создать новый `UploadBehavior.php` (final, без наследования)
- Lifecycle-хуки: beforeValidate, beforeSave, afterSave, beforeDelete
- Делегирование PathResolver, NameGenerator, Storage, ThumbnailGenerator
- Публичные методы: getUploadUrl, getUploadPath, getThumbUrl, getThumbPath

### Шаг 5: UrlDownloader
- Создать `UrlDownloader.php` — замена обоих старых URL-классов

### Шаг 6: Миграция потребителей
- Обновить `modules/user/entities/Profile.php` — новый формат конфигурации behavior
- Обновить `modules/user/forms/frontend/ProfileEditForm.php` если нужно
- Поиск и обновление любых других использований в `packages`

### Шаг 7: Очистка
- Удалить `behaviors/FileUploadBehavior.php`
- Удалить `behaviors/ImageUploadBehavior.php`
- Удалить `UploadFileFromUrl.php` (deprecated)
- Удалить `UploadFromUrl.php`
- Удалить `behaviors/TODO.MD`
- Удалить директорию `behaviors/` если пуста

---

## Верификация

1. **Статическая проверка**: `docker-compose exec php vendor/bin/phpstan` (если настроен)
2. **Загрузка фото профиля**: через форму редактирования профиля — файл должен сохраниться в `@static/origin/users/{user_id}/{id}.{ext}`
3. **Превью**: проверить что генерируются два профиля (`admin` 100x70, `thumb` 370x370) в `@static/cache/users/...`
4. **Обновление фото**: загрузить новое — старое и его превью должны удалиться
5. **Удаление модели**: при удалении Profile все файлы должны удалиться
6. **Отображение URL**: `$profile->getUploadUrl('photo')` и `$profile->getThumbUrl('photo', 'admin')` возвращают корректные URL

---

## Ключевые файлы для модификации

| Файл | Действие |
|---|---|
| `app/common/components/upload/Storage/StorageInterface.php` | Создать |
| `app/common/components/upload/Storage/LocalStorage.php` | Создать |
| `app/common/components/upload/ThumbnailMode.php` | Создать |
| `app/common/components/upload/ThumbnailProfile.php` | Создать |
| `app/common/components/upload/PathResolver.php` | Создать |
| `app/common/components/upload/NameGenerator.php` | Создать |
| `app/common/components/upload/ThumbnailGenerator.php` | Создать |
| `app/common/components/upload/UploadBehavior.php` | Создать |
| `app/common/components/upload/UrlDownloader.php` | Создать |
| `app/common/components/upload/FileUploadException.php` | Переместить из `behaviors/`, модернизировать |
| `app/modules/user/entities/Profile.php` | Обновить конфигурацию behavior |
| `app/common/config/main.php` (или аналог) | Добавить компонент `uploadStorage` |
| `app/common/components/upload/behaviors/` | Удалить всю директорию |
| `app/common/components/upload/UploadFromUrl.php` | Удалить |
| `app/common/components/upload/UploadFileFromUrl.php` | Удалить |
