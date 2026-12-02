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

3. **Клон и `.env`**:

   ```bash
   cd ~ && git clone git@github.com:stinerrd/arab.git
   cd arab && cp .env.example .env && chmod 600 .env
   docker inspect -f '{{.NetworkSettings.Networks.traefik.IPAddress}}' traefik
   id -u; id -g
   ```

   В `.env` **удалить** строку `ARAB_DEV_USER`, раскомментировать серверный
   блок: `ARAB_HOST=arab.drepp.de`, `ARAB_DATA_DIR=/home/stiner/arab-data`,
   `ARAB_UID`/`ARAB_GID` (из `id`), `ARAB_TRUSTED_PROXIES` (адрес Traefik
   выше), `ARAB_SSO_LOGIN_URL=https://login.drepp.de/`.

4. **Первый деплой руками**: `./deploy.sh --dry-run`, затем `./deploy.sh`.
   Он создаст `ARAB_DATA_DIR`, поднимет контейнеры, применит миграции и
   проверит, что без входа и с поддельным `Remote-User` страница не отдаёт 200.

5. **Ключ для GitHub Actions** — может только запустить `deploy.sh`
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

6. **Проверка цепочки**: пустой коммит в `main` или «Run workflow» в Actions —
   job Deploy должен пройти зелёным.

## После деплоя

`deploy.sh` сам падает, если страница без входа отдаёт 200. Решение Authelia
для адреса можно спросить напрямую (`drepp.de/docs/sso.md`, «Проверка»).

## Откат

`git checkout <sha> && ./deploy.sh --no-pull`. Миграции не откатываются, но
перед каждым применением рядом с базой лежит копия
`arab.sqlite.before-<миграция>.<время>.sqlite`.

## Не переименовывать каталог

Имя каталога `~/arab` — имя compose-проекта и путь в forced command ключа.
