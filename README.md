# AML Screening

Данные рисков — GoPlus Security. Балансы и поступления по Tron — [TronGrid](https://www.trongrid.io/).

## Стек

- PHP 8.2+, Laravel 12, Blade, MySQL
- Vite 6, Axios, Tailwind, Alpine
- Queue: `database`
- PHPUnit 11, Pint, Collision, Sail

## Локальный запуск (XAMPP)

1. Создайте БД `aml_gnd` в MySQL.
2. Скопируйте `.env.example` → `.env`, заполните `GOPLUS_APP_KEY` / `GOPLUS_APP_SECRET`, `php artisan key:generate`.
3. `composer install` (или `php path\to\composer.phar install`)
4. `npm install && npm run build`
5. `php artisan migrate --seed`
6. Порт **8000 на этой машине занят GAMIMED Hub**. AML поднимайте отдельно:
   - `php artisan serve --host=127.0.0.1 --port=8088`
   - `php artisan queue:work database`
7. Откройте **http://127.0.0.1:8088/login** (не `localhost:8000` и не `http://localhost` без порта).
8. Вход: `ADMIN_EMAIL` / `ADMIN_PASSWORD` из `.env` (по умолчанию `admin@localhost` / `ChangeMe123!`). В шапке страницы должно быть «AML-скрининг», не «GAMIMED Hub».

Публичной регистрации нет. Новый пользователь: страница «Пользователи» (админ) или `php artisan user:create "Name" email@host password --admin`.

## Sail

```bash
./vendor/bin/sail up -d
./vendor/bin/sail artisan migrate --seed
./vendor/bin/sail npm run dev
```

Mailpit UI: http://localhost:8025. На Windows порт MySQL 3306 может быть занят XAMPP — смените `FORWARD_DB_PORT`.

## API

Токен выпускается в кабинете (API tokens), затем:

```http
Authorization: Bearer {token}
POST /api/v1/checks/address
{ "address": "0x...", "chain_id": "1" }
```

Остальные маршруты: `/token`, `/phishing`, `/dapp`, `/scan`, `GET /api/v1/checks/{id}`, `GET /api/v1/checks/{id}/pdf`.

Глубокий scan ставится в очередь (`202`) и доходит до `completed` воркером.

## Тесты и стиль

```bash
php artisan test
vendor/bin/pint
```

## Прод (VDS + nginx + Cloudflare)

См. `deploy/nginx.conf` и `deploy/aml-queue.service`.

- Cloudflare: proxy, SSL Full (strict), HTTPS redirect
- `QUEUE_CONNECTION=database`
- systemd: `deploy/aml-queue.service` + `deploy/aml-scheduler.timer`
- Не коммитить `.env`

### Хостинг без systemd: cron для очереди и планировщика

Для shared-хостинга, где нельзя оставить `queue:work` запущенным в терминале,
Laravel Scheduler запускает обработчик очереди раз в минуту и завершается после
обработки доступных заданий. Параллельные запуски Scheduler не создают несколько
таких worker-процессов одновременно. Эта настройка также запускает ежедневные
задания приложения.

1. Проверьте абсолютные пути в панели хостинга или командами `pwd` и
   `command -v php8.2`. Обычно проект находится в `/home/USER/aml.gnd-net.com`.
2. Убедитесь, что в `.env` задано `QUEUE_CONNECTION=database`, затем один раз
   выполните миграции: `php8.2 artisan migrate --force`.
3. Добавьте cron-задание (в `crontab -e` или разделе Cron Jobs хостинга), заменив
   путь к проекту и PHP на значения своего сервера:

   ```cron
   * * * * * cd /home/USER/aml.gnd-net.com && /usr/bin/php8.2 artisan schedule:run >> /dev/null 2>&1
   ```

4. Не запускайте одновременно отдельный постоянный worker из systemd/Supervisor,
   если используете этот cron-режим. Для VDS предпочтительнее постоянный worker
   из `deploy/aml-queue.service`; cron для `schedule:run` всё равно нужен для
   расписания приложения, если не используется `deploy/aml-scheduler.timer`.

Проверка из консоли:

```bash
php8.2 artisan schedule:list
php8.2 artisan queue:failed
```

Cron с `schedule:run` должен работать каждую минуту. Для проверки можно временно
направить вывод команды в файл в каталоге `storage/logs`, затем вернуть
`/dev/null`. Не запускайте `queue:work` вручную в интерактивном терминале как
постоянный способ: он остановится при завершении сессии.
