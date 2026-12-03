#!/usr/bin/env bash
#
# Деплой arab на drepp.de.
#
#   ./deploy.sh            pull + up + миграции (с копией базы) + проверки
#   ./deploy.sh --no-pull  без git pull
#   ./deploy.sh --dry-run  показать, что будет сделано, ничего не меняя
#
# Тело в main(): git pull перезаписывает этот же файл, а bash читает скрипт
# порциями — без функции выполнение поехало бы с середины новой версии
# (приём из pomojka/deploy.sh).

set -euo pipefail

main() {

REPO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
COMPOSE_FILE="docker-compose.prod.yml"

PULL=1
DRY_RUN=0

for arg in "$@"; do
  case "$arg" in
    --no-pull) PULL=0 ;;
    --dry-run) DRY_RUN=1 ;;
    -h|--help) sed -n '2,12p' "$0"; exit 0 ;;
    *) echo "Unknown option: $arg"; exit 2 ;;
  esac
done

cd "$REPO_DIR"

echo "Step 1: docker compose..."
if docker compose version &>/dev/null; then
  DC=(docker compose -f "$COMPOSE_FILE")
else
  echo "ERROR: docker compose не установлен"
  exit 1
fi

echo "Step 2: .env..."
if [ ! -f .env ]; then
  echo "ERROR: .env нет. cp .env.example .env && chmod 600 .env && nano .env"
  exit 1
fi
missing=""
for var in ARAB_HOST ARAB_DATA_DIR ARAB_UID ARAB_GID ARAB_TRUSTED_PROXIES ARAB_DB_USER ARAB_DB_PASSWORD; do
  grep -qE "^${var}=.+" .env || missing="$missing $var"
done
if [ -n "$missing" ]; then
  echo "ERROR: в .env не заполнено:$missing"
  exit 1
fi
if grep -qE '^ARAB_DEV_USER=.+' .env; then
  echo "ERROR: в .env задан ARAB_DEV_USER — это обход единого входа. Убери строку."
  exit 1
fi
ARAB_HOST="$(grep -E '^ARAB_HOST=' .env | cut -d= -f2-)"
ARAB_DATA_DIR="$(grep -E '^ARAB_DATA_DIR=' .env | cut -d= -f2-)"
PUBLIC_URL="https://${ARAB_HOST}/"
echo "  OK"

if [ "$PULL" -eq 1 ]; then
  echo "Step 3: git pull..."
  if [ "$DRY_RUN" -eq 0 ]; then
    git pull --ff-only origin main
  else
    git fetch origin main
  fi
fi

echo "Step 4: PHP syntax..."
lint_failed=0
while IFS= read -r f; do
  if ! php -l "$f" > /dev/null 2>&1; then
    echo "  SYNTAX ERROR: $f"
    lint_failed=1
  fi
done < <(find . -name "*.php" -not -path "./.git/*" -not -path "./vendor/*")
if [ "$lint_failed" -ne 0 ]; then
  echo "ERROR: синтаксические ошибки, деплой остановлен"
  exit 1
fi
echo "  OK"

if [ "$DRY_RUN" -eq 1 ]; then
  echo "Would run:"
  echo "  mkdir -p ${ARAB_DATA_DIR} (chmod 700)"
  echo "  ${DC[*]} up -d --build"
  echo "  ${DC[*]} exec -T php php /app/bin/migrate.php"
  if [ -f "$ARAB_DATA_DIR/arab.sqlite" ] && [ ! -f "$ARAB_DATA_DIR/.migrated-to-mysql" ]; then
    echo "  ${DC[*]} exec -T php php /app/bin/sqlite-to-mysql.php /data/arab.sqlite (переезд словаря)"
  fi
  exit 0
fi

echo "Step 5: каталог данных ${ARAB_DATA_DIR}..."
if [ ! -d "$ARAB_DATA_DIR" ]; then
  mkdir -p "$ARAB_DATA_DIR"
  chmod 700 "$ARAB_DATA_DIR"
  echo "  создан"
else
  echo "  есть"
fi
# Каталоги звука — до запуска контейнеров: иначе Docker создаст точку
# монтирования nginx от root, и php (под uid владельца) не сможет в неё писать.
mkdir -p "$ARAB_DATA_DIR/audio/native" "$ARAB_DATA_DIR/audio/tts" "$ARAB_DATA_DIR/backup"
chmod 700 "$ARAB_DATA_DIR/backup"

echo "Step 6: контейнеры..."
"${DC[@]}" up -d --build
# Смонтированный файл конфигурации привязан к inode, а git pull заменяет файл
# новым: без пересоздания nginx остался бы на старой версии.
"${DC[@]}" up -d --force-recreate --no-deps nginx
"${DC[@]}" exec -T nginx nginx -t

echo "Step 7: ожидание php..."
for i in $(seq 1 15); do
  if "${DC[@]}" exec -T php php -r 'exit(0);' &>/dev/null; then
    break
  fi
  sleep 1
done

echo "Step 8: миграции..."
"${DC[@]}" exec -T php php /app/bin/migrate.php

# Первый деплой на MySQL переносит словарь из SQLite сам: перенос идёт одной
# транзакцией со сверкой каждой строки и отказывается писать в непустую базу.
# Метка — чтобы не пытаться снова; arab.sqlite остаётся как путь назад
# (docs/deploy.md, «Откат переезда на MySQL»).
if [ -f "$ARAB_DATA_DIR/arab.sqlite" ] && [ ! -f "$ARAB_DATA_DIR/.migrated-to-mysql" ]; then
  echo "Step 8b: переезд словаря из SQLite в MySQL..."
  "${DC[@]}" exec -T php php /app/bin/sqlite-to-mysql.php /data/arab.sqlite
  date -u +%Y-%m-%dT%H:%M:%SZ > "$ARAB_DATA_DIR/.migrated-to-mysql"
fi

echo "Step 8a: ночные задачи в crontab..."
# Добавляются по метке, существующие строки не трогаются. Проверка длины —
# защита от того, чтобы пустой вывод `crontab -l` (сбой) не затёр чужие
# задания (приём из tandemlp/deploy.sh).
install_cron() {
  local mark="$1" line="$2" existing new_crontab before after
  existing=$(crontab -l 2>/dev/null || true)
  if printf '%s' "$existing" | grep -qF "$mark"; then
    echo "  уже есть: $mark"
    return 0
  fi
  new_crontab=$(printf '%s\n%s\n%s\n' "$existing" "$mark" "$line" | sed '/^$/d')
  before=$(printf '%s' "$existing" | grep -c '' || true)
  after=$(printf '%s' "$new_crontab" | grep -c '' || true)
  if [ "$after" -lt "$((before + 2))" ]; then
    echo "  ОШИБКА: новый crontab короче прежнего — не записываю. Добавь вручную:"
    echo "    $mark"
    echo "    $line"
    return 1
  fi
  printf '%s\n' "$new_crontab" | crontab -
  echo "  установлено: $line"
}
install_cron "# arab: досинтезация звука" \
  "17 3 * * * docker exec arab_php php /app/bin/tts-prefill.php 2>&1 | logger -t arab-tts"
install_cron "# arab: уборка звука" \
  "47 4 * * * docker exec arab_php php /app/bin/audio-gc.php 2>&1 | logger -t arab-audio-gc"

echo "Step 9: healthcheck..."
sleep 1
code=$(docker exec arab_nginx sh -c \
  'wget -q -S -O /dev/null http://127.0.0.1/health 2>&1 | awk "/^  HTTP/ {print \$2; exit}"' \
  2>/dev/null || echo "000")
echo "  контейнер: HTTP ${code:-000}"
if [ "${code:-000}" != "200" ]; then
  "${DC[@]}" logs --tail 30 php nginx || true
  exit 1
fi

echo "Step 10: без входа страница закрыта..."
public_code=$(curl -sS -o /dev/null -w "%{http_code}" --max-time 10 "$PUBLIC_URL" || echo "000")
forged_code=$(curl -sS -o /dev/null -w "%{http_code}" --max-time 10 -H 'Remote-User: intruder' "$PUBLIC_URL" || echo "000")
echo "  без входа: HTTP $public_code, с поддельным Remote-User: HTTP $forged_code"
for c in "$public_code" "$forged_code"; do
  if [ "$c" = "200" ]; then
    echo "ОШИБКА: страница отдала 200 без входа. Проверь метки Traefik (strip-remote@file первым)."
    exit 1
  fi
done

echo "Готово: $PUBLIC_URL"

}

main "$@"
