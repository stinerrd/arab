# Деплой на drepp.de

Обычный деплой — GitHub Actions (`.github/workflows/deploy.yml`): на каждый
push и PR идут lint и тесты, а push в `main` после них делает
`ssh stiner@drepp.de` → `~/arab/deploy.sh`. Деплой выключен, пока у
репозитория не задана переменная `DEPLOY_ENABLED=true`; любое другое значение
ставит его на паузу.

Общая инфраструктура (Traefik, Authelia, TLS, бэкапы) — в репозитории
`drepp.de`: `docs/network.md`, `docs/sso.md`, `docs/services.md`.

## Первый запуск

Порядок важен: правило Authelia должно появиться раньше контейнера с метками
Traefik, иначе на любой запрос будет 403.

1. **Правило Authelia** — уже в `drepp.de/authelia/configuration.yml`
   (`arab.drepp.de`, группы `admins` и `arab`). Выкатить:
   `cd ~/drepp.de && git pull && sudo ./install.sh`.
   Владелец входит в группу `admins`, отдельная группа `arab` нужна только
   для второго пользователя.

2. **DNS и TLS** ничего не требуют: в зоне wildcard, сертификат
   `*.drepp.de`.

3. **База в MySQL на хосте** (8.0, как у stinercut-web и tandemlp):

   ```sql
   CREATE DATABASE arab CHARACTER SET utf8mb4 COLLATE utf8mb4_bin;
   CREATE USER 'arab'@'%' IDENTIFIED BY '<пароль>';
   GRANT ALL PRIVILEGES ON arab.* TO 'arab'@'%';
   ```

   `utf8mb4_bin` обязательно: регистр и огласовки приводит код, collation
   с `_ci` склеила бы «Оружие» и «оружие» там, где код их различает
   (`SchemaTest::testStringsCompareByteWise`). `'%'`, а не `localhost`:
   контейнер ходит из адреса сети Docker. Добавить `arab` в
   `MYSQL_BACKUP_DATABASES` в `/etc/mysql-backup/backup.env` — иначе база не
   попадёт в ночной бэкап.

4. **Клон и `.env`**:

   ```bash
   cd ~ && git clone git@github.com:stinerrd/arab.git
   cd arab && cp .env.example .env && chmod 600 .env
   docker inspect -f '{{.NetworkSettings.Networks.traefik.IPAddress}}' traefik
   id -u; id -g
   ```

   В `.env` **удалить** строку `ARAB_DEV_USER`, раскомментировать серверный
   блок: `ARAB_HOST=arab.drepp.de`, `ARAB_DATA_DIR=/home/stiner/arab-data`,
   `ARAB_UID`/`ARAB_GID` (из `id`), `ARAB_TRUSTED_PROXIES` (адрес Traefik
   выше), `ARAB_SSO_LOGIN_URL=https://login.drepp.de/`, `ARAB_DB_USER=arab`,
   `ARAB_DB_PASSWORD` (пароль из шага 3). Локальные `ARAB_DB_ROOT_PASSWORD`
   на сервере не нужны.

5. **Первый деплой руками**: `./deploy.sh --dry-run`, затем `./deploy.sh`.
   Он создаст `ARAB_DATA_DIR`, поднимет контейнеры, применит миграции и
   проверит, что `/health` достаёт до базы, а без входа и с поддельным
   `Remote-User` страница не отдаёт 200.

6. **Ключ для GitHub Actions** — может только запустить `deploy.sh`
   (forced command), какую бы команду ни прислали:

   ```bash
   ssh-keygen -t ed25519 -N '' -C "github-actions arab $(date +%Y-%m)" -f ~/.ssh/arab_deploy
   printf 'restrict,command="cd /home/stiner/arab && bash deploy.sh" %s\n' \
     "$(cat ~/.ssh/arab_deploy.pub)" >> ~/.ssh/authorized_keys
   cat ~/.ssh/arab_deploy
   ```

   Приватный ключ → секрет репозитория `ARAB_DEPLOY`
   (GitHub → Settings → Secrets and variables → Actions → Secrets), затем
   **удалить его с сервера**: `rm ~/.ssh/arab_deploy` (`.pub` остаётся).
   Там же во вкладке Variables: `DEPLOY_ENABLED=true`.

7. **Проверка цепочки**: пустой коммит в `main` или «Run workflow» в Actions —
   job Deploy должен пройти зелёным.

## После деплоя

`deploy.sh` сам падает, если страница без входа отдаёт 200. Решение Authelia
для адреса можно спросить напрямую (`drepp.de/docs/sso.md`, «Проверка»).

## Откат

`git checkout <sha> && ./deploy.sh --no-pull`. Миграции не откатываются, а
DDL в MySQL не транзакционный: упавшая на середине миграция оставляет схему
наполовину. Перед каждым применением `bin/migrate.php` кладёт копию в
`ARAB_DATA_DIR/backup/before-<миграция>.<время>.sql` (600), восстановление:

```bash
mysql -u arab -p arab < ~/arab-data/backup/before-….sql
```

Плюс ночной дамп `mysql-backup.sh` (03:20, 14 дней локально, Google Drive).

## Переезд с SQLite на MySQL (2026-12)

До декабря 2026 словарь жил в `ARAB_DATA_DIR/arab.sqlite`. Переезд делает
сам деплой — первый, где в коде уже MySQL:

1. На сервере: база и учётка (шаг 3 первого запуска), `arab` в
   `MYSQL_BACKUP_DATABASES`, `ARAB_DB_USER`/`ARAB_DB_PASSWORD` в `.env`.
2. Push в `main`, затем **на сервере `./deploy.sh --no-pull`**. Деплой из
   Actions выполняет ещё старое тело `deploy.sh` (`git pull` подменяет файл,
   а новое работает со следующего запуска): он применяет схему MySQL, но
   переноса не знает — сайт открывается на пустой базе. Второй запуск видит
   `arab.sqlite` без метки `.migrated-to-mysql` и запускает
   `bin/sqlite-to-mysql.php`: одна транзакция, каждая таблица сверяется
   построчно с SQLite, при расхождении или непустой базе — откат и красный
   деплой. После успеха пишет метку, повторно не запускается.
   Так и было 2026-12-03: схема в 08:19, перенос вторым запуском в 08:29
   (18 слов, 15 категорий, 41 синтез), между ними словарь выглядел пустым.
3. `drepp.de`: `git pull` и `sudo install -m 755 backup/services-backup.sh
   /usr/local/bin/services-backup.sh` — systemd запускает установленную копию.
   Новая больше не ищет `arab.sqlite` и копирует только `audio/native`.

Скрипт переноса и шаг 8b удалены после переезда (миграция 003 убрала
таблицу `setting`, в которую он писал); найти — в git, коммит b16274d.

**Откат переезда.** `arab.sqlite` не трогается (открыт только на чтение):
`git checkout <sha до переезда> && ./deploy.sh --no-pull`. Всё, что внесено
после переезда, есть только в MySQL — переносить руками.

## Звук в базу (миграция 006, 2026-12)

Звук переехал из файлов `ARAB_DATA_DIR/audio` в BLOB (`recording.audio`,
`tts_cache.audio`), nginx его больше не отдаёт. Деплой из Actions применяет
миграцию 006, но файлы в базу сам не переносит: до шага 1 старые записи и
синтез отвечают 404, а 🔊 читает голосом браузера.

Миграция 006 — три `ALTER TABLE` без транзакции (DDL в MySQL не
откатывается). Упала посередине — доделать оставшиеся операторы руками по
файлу миграции (например, `recording_chk_1` может быть уже снят) и
записать `006_audio_blob.sql` в `migrations`, либо восстановить копию из
`backup/before-006_…sql`.

1. Сразу после деплоя, на сервере:

   ```bash
   docker exec arab_php php /app/bin/audio-to-db.php --dry-run
   docker exec arab_php php /app/bin/audio-to-db.php
   ```

   Каждая строка с `path` и без `audio` получает файл, если его размер
   совпал с `bytes`; пропавшие и не того размера перечисляются (код выхода
   1), остальные переносятся. Такие строки синтеза удаляются (ночью
   озвучатся заново), записи носителей остаются без звука и не играются. Повторный запуск ничего не делает.
2. Проверка: страница слова с записью носителя играет; в базе
   `SELECT COUNT(*) FROM recording WHERE audio IS NULL` и то же для
   `tts_cache` — 0 (или только перечисленные в шаге 1). Отдача с Range:
   `curl -sI -H 'Range: bytes=0-99' …/audio/recordings/<id>` внутри сети
   (через `docker exec arab_nginx wget …` или из браузера) — 206.
3. Звук теперь в ночном `mysqldump` (`mysql-backup.sh`): дамп вырос на
   размер звука.

Файлы `ARAB_DATA_DIR/audio`, колонки `path` и секция arab в
`services-backup.sh` остаются, пока перенос не проверен; убрать их —
отдельный шаг (новая миграция: `audio NOT NULL`, `DROP COLUMN path`).
`deploy.sh` каталоги `audio/` больше не создаёт; это заработает со
следующего деплоя.

## Не переименовывать каталог

Имя каталога `~/arab` — имя compose-проекта и путь в forced command ключа.
