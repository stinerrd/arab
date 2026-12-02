-- Звук: записи носителей и кэш синтеза.
--
-- Файлы лежат в каталоге audio рядом с базой (ARAB_DB_PATH), путь в таблицах —
-- относительно него. Записи носителей невосстановимы и входят в бэкап
-- сервера; кэш синтеза — нет.

-- Записи носителей, загруженные или записанные с микрофона. Относятся к слову,
-- его мн. числу или конкретному варианту диалекта.
CREATE TABLE recording (
    id          INTEGER PRIMARY KEY,
    entry_id    INTEGER NOT NULL REFERENCES entry (id) ON DELETE CASCADE,
    variant_id  INTEGER REFERENCES entry_variant (id) ON DELETE CASCADE,
    target      TEXT    NOT NULL CHECK (target IN ('arabic', 'plural', 'variant')),
    -- Кто говорит: «учитель Ахмед», «Forvo: …», «сам». Свободный текст.
    source      TEXT,
    note        TEXT,
    -- Относительно каталога audio: native/ab/<случайное имя>.mp3
    path        TEXT    NOT NULL UNIQUE,
    bytes       INTEGER NOT NULL CHECK (bytes > 0),
    duration_ms INTEGER CHECK (duration_ms IS NULL OR duration_ms > 0),
    created_at  INTEGER NOT NULL,
    CHECK ((target = 'variant') = (variant_id IS NOT NULL))
) STRICT;

CREATE INDEX recording_entry ON recording (entry_id, target);
CREATE INDEX recording_variant ON recording (variant_id) WHERE variant_id IS NOT NULL;

-- Синтезированный звук по тексту. Ключ — sha256 от модели, стиля и текста с
-- огласовками: поправил огласовки — новый ключ, новый звук. Не привязан к
-- записи: одинаковый текст в двух словах синтезируется один раз.
CREATE TABLE tts_cache (
    key          TEXT    NOT NULL PRIMARY KEY,
    text         TEXT    NOT NULL,
    -- NULL — литературный арабский, иначе dialect.code.
    style        TEXT,
    model        TEXT    NOT NULL,
    path         TEXT    NOT NULL UNIQUE,
    bytes        INTEGER NOT NULL CHECK (bytes > 0),
    duration_ms  INTEGER,
    -- Что услышало распознавание при самопроверке.
    transcript   TEXT,
    created_at   INTEGER NOT NULL,
    last_used_at INTEGER NOT NULL
) STRICT, WITHOUT ROWID;

-- Тексты, синтез которых не прошёл самопроверку: не просить заново каждую
-- ночь. Снимается правкой текста (другой ключ) или вручную.
CREATE TABLE tts_failure (
    key        TEXT    NOT NULL PRIMARY KEY,
    text       TEXT    NOT NULL,
    reason     TEXT    NOT NULL,
    attempts   INTEGER NOT NULL DEFAULT 1,
    failed_at  INTEGER NOT NULL
) STRICT, WITHOUT ROWID;
