# Photogram — стенд проб VK API

Диагностический стенд для проверки возможностей VK API перед построением продукта.
Не продакшн-платформа.

Принципы:
- фотографии пользователей не хранятся;
- токены VK не хранятся на сервере (транзитная выдача клиенту, максимум 60 секунд);
- имена, email, телефоны не хранятся — профиль берётся из соцсети;
- в БД только псевдоним (HMAC от VK ID), индексы постов, веса тегов и журнал проб;
- авторизация — только VK ID (OAuth 2.1 + PKCE), своих паролей нет.

## Стек

- PHP 8.1+ (`strict_types`, PSR-12, PSR-4 `App\` → `src/`, автозагрузчик без Composer)
- расширения PHP: `pdo_sqlite`, `sqlite3`, `curl`, `json`, `mbstring`
- SQLite в режиме WAL
- фронтенд — ES-модули (`vk-api.js` — транспорт, `app-view.js` — рендеринг,
  `app-core.js` — логика), без внешних зависимостей и CDN
- docroot — только `public/`

## Установка (владелец)

1. Склонируйте репозиторий.
2. Создайте приложение VK ID, получите `client_id` и `client_secret`.
3. Зарегистрируйте `redirect_uri` (например,
   `http://192.168.31.119:8000/photogram/api/auth_callback.php`).
4. Скопируйте `.env.example` в `.env`, заполните значения, выставьте права:
   ```bash
   cp .env.example .env
   chmod 600 .env
   ```
5. Сгенерируйте соль и внесите в `VK_ID_HASH_SALT`:
   ```bash
   php -r "echo bin2hex(random_bytes(32)).PHP_EOL;"
   ```
6. Запустите миграцию (идемпотентна, можно повторять):
   ```bash
   php migrations/001_init.php
   ```

`APP_BASE_PATH` — префикс пути: `/photogram` для подкаталога, пустое значение
для корня домена. Все ссылки строятся через `App\Support\Url` и этот префикс.

## Запуск

```bash
php -S 0.0.0.0:8000 -t public public/router.php
```

Откройте `http://<хост>:8000<APP_BASE_PATH>/` (при дефолтном `.env` —
`http://192.168.31.119:8000/photogram/`).

`public/router.php` блокирует приватные пути (`src`, `config`, `data`,
`storage`, `migrations`, `.env`, `*.sqlite`, `*.log` и т.п.) ответом 403.
Под nginx/apache docroot указывает на `public/` — те же каталоги физически
недоступны.

## Порядок проб

1. **Вход.** «Войти через VK ID» → редирект на `id.vk.ru/authorize`
   (PKCE S256, state, device_id) → callback обменивает код, псевдонимизирует
   VK ID (HMAC), кладёт токены в транзитный блок сессии.
2. **Токен.** После редиректа `/?auth=ok` клиент один раз забирает токены через
   `token_fetch.php` (CSRF, окно 60 секунд) и хранит их в `sessionStorage`.
   Сервер свою копию удаляет сразу.
3. **Ключи VK ID.** Блок «Ключи ответов» показывает, какие поля реально вернули
   обмен кода и профиль (значения чувствительных полей не передаются).
4. **Базовые методы.** `utils.getServerTime`, `users.get`, `friends.get`,
   `groups.get`, `wall.get`, `newsfeed.get`, `stories.get`.
5. **Цепочка фото.** `photos.getAlbums` → выбор альбома → `photos.get` →
   выбор фото → `photos.getComments`, `likes.isLiked`, `likes.getList`,
   при необходимости `likes.add` / `likes.delete`, `photos.createComment`,
   `photos.edit` (эти методы меняют данные в VK — стенд спросит подтверждение).
6. **Прямые ссылки.** В блоке «Результат» превью грузит найденные URL фото
   с `referrerPolicy="no-referrer"` и помечает OK/FAIL — так проверяется
   доступность ссылок постороннему браузеру.
7. **Журнал.** Каждая проба пишется в `api_probe_log` (метод, OK/FAIL, код
   ошибки, мс, время); последние 20 видны в панели.

Ручной вызов: поле «Метод» + JSON-объект параметров, Ctrl/Cmd+Enter.
Вне белого списка методы доступны только при `APP_DEBUG=true`.
Секции `secure`, `ads`, `account`, `auth`, `apps`, `payments`, `orders`,
`market`, `donut`, `calls`, `storage` запрещены всегда.

## Что стенд проверяет (гипотезы, не факты)

- какие скоупы реально выдаются приложению;
- работают ли `likes.*` и `photos.*Comment` для фото личного альбома;
- отдают ли приватные альбомы прямые ссылки постороннему браузеру;
- фактический срок жизни `refresh_token`.

Подтверждённые факты: эндпоинты `id.vk.ru/authorize`, `id.vk.ru/oauth2/auth`,
`id.vk.ru/oauth2/user_info`, `api.vk.com/method/{method}`; версия API `5.199`;
пользовательский токен — около 3 запросов/сек (клиент троттлит и повторяет
при ошибке 6).

## Контракт API

Успех: `{"ok":true,"data":...}`. Ошибка: `{"ok":false,"error":"текст","code":"КОД"}`.
Все POST защищены CSRF-токеном, лимит тела — 2 МБ.

## Безопасность

- секреты только в `.env` (права 600), в репозитории — `.env.example`;
- сырой VK ID не попадает в БД, логи и ответы API;
- логи маскируют токены и коды, ротация при 5 МБ, до 5 архивов;
- CSP без inline-скриптов и внешних источников; cookie сессии
  `httponly`, `samesite=Lax`, `secure` при HTTPS;
- cURL проверяет TLS-сертификаты, таймауты 30/10 с.

## Проверки перед коммитом

```bash
find public src config migrations -name '*.php' -exec php -l {} \;
node --check public/assets/js/vk-api.js
node --check public/assets/js/app-view.js
node --check public/assets/js/app-core.js
php migrations/001_init.php
```
