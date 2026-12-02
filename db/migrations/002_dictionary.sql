-- Словарь: записи (слова и фразы), теги и связь между ними.
--
-- STRICT: SQLite иначе молча кладёт строку в INTEGER-колонку.
-- Время — unix-секунды UTC.

CREATE TABLE entry (
    id              INTEGER PRIMARY KEY,
    owner           TEXT    NOT NULL,
    kind            TEXT    NOT NULL CHECK (kind IN ('word', 'phrase')),
    -- Как введено, с огласовками или без.
    arabic          TEXT    NOT NULL CHECK (arabic <> ''),
    -- Без огласовок и татвиля, алифы приведены к ا (Arab\ArabicText).
    -- Вычисляется при сохранении, руками не правится.
    arabic_plain    TEXT    NOT NULL CHECK (arabic_plain <> ''),
    transliteration TEXT,
    translation_ru  TEXT,
    translation_de  TEXT,
    note            TEXT,
    -- Строка для поиска: mb_strtolower переводов и транслитерации плюс
    -- arabic_plain. LIKE в SQLite не знает регистра кириллицы и умлаутов.
    search_text     TEXT    NOT NULL,
    created_at      INTEGER NOT NULL,
    updated_at      INTEGER NOT NULL,
    CHECK (translation_ru IS NOT NULL OR translation_de IS NOT NULL)
) STRICT;

-- Не UNIQUE: у омографов одна форма без огласовок (كَتَبَ и كُتُب),
-- это разные слова. Дубль — предупреждение в форме, не запрет.
CREATE INDEX entry_owner_plain ON entry (owner, arabic_plain, kind);
CREATE INDEX entry_owner_created ON entry (owner, created_at);

CREATE TABLE tag (
    id       INTEGER PRIMARY KEY,
    owner    TEXT NOT NULL,
    -- Как ввели в первый раз — так и показывается.
    name     TEXT NOT NULL CHECK (name <> ''),
    -- mb_strtolower(name): «Еда» и «еда» — один тег.
    name_key TEXT NOT NULL CHECK (name_key <> ''),
    UNIQUE (owner, name_key)
) STRICT;

CREATE TABLE entry_tag (
    entry_id INTEGER NOT NULL REFERENCES entry (id) ON DELETE CASCADE,
    tag_id   INTEGER NOT NULL REFERENCES tag (id) ON DELETE CASCADE,
    PRIMARY KEY (entry_id, tag_id)
) STRICT, WITHOUT ROWID;

CREATE INDEX entry_tag_tag ON entry_tag (tag_id);
