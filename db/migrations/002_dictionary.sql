-- Словарь: записи (слова и фразы), категории, варианты для диалектов.
--
-- STRICT: SQLite иначе молча кладёт строку в INTEGER-колонку.
-- Время — unix-секунды UTC.
-- Поля *_plain и *_key вычисляет код при сохранении, руками не правятся:
--   *_plain — арабский без огласовок и татвиля, алифы приведены к ا
--             (Arab\ArabicText);
--   *_key   — mb_strtolower, LIKE и lower() в SQLite не знают кириллицы.

CREATE TABLE entry (
    id              INTEGER PRIMARY KEY,
    owner           TEXT    NOT NULL,
    kind            TEXT    NOT NULL CHECK (kind IN ('word', 'phrase')),
    -- Как введено. Огласовки желательны, но не обязательны: запись без них
    -- помечается в интерфейсе.
    arabic          TEXT    NOT NULL CHECK (arabic <> ''),
    arabic_plain    TEXT    NOT NULL CHECK (arabic_plain <> ''),
    transliteration TEXT,
    translation_ru  TEXT    NOT NULL CHECK (translation_ru <> ''),
    translation_de  TEXT,
    note            TEXT,

    -- Грамматика, всё необязательно.
    -- Корень — только буквы, без пробелов и огласовок: «ك ت ب» → «كتب».
    root            TEXT,
    -- Множественное число как введено (ломаное, с огласовками); несколько
    -- форм — через «،».
    plural          TEXT,
    part_of_speech  TEXT    CHECK (part_of_speech IN ('noun', 'verb', 'adjective', 'adverb', 'pronoun', 'preposition', 'particle')),
    gender          TEXT    CHECK (gender IN ('m', 'f')),

    -- Строка для поиска: *_key переводов и транслитерации плюс *_plain
    -- арабского, мн. числа и вариантов диалектов. Пересчитывается и при
    -- изменении варианта.
    search_text     TEXT    NOT NULL,
    created_at      INTEGER NOT NULL,
    updated_at      INTEGER NOT NULL
) STRICT;

-- Не UNIQUE: у омографов одна форма без огласовок (كَتَبَ и كُتُب),
-- это разные слова. Дубль — предупреждение в форме, не запрет.
CREATE INDEX entry_owner_plain ON entry (owner, arabic_plain, kind);
CREATE INDEX entry_owner_created ON entry (owner, created_at);
CREATE INDEX entry_owner_root ON entry (owner, root) WHERE root IS NOT NULL;

-- Категории: плоский список, имя по-русски и/или по-арабски.
-- Не удаляются сами, когда пустеют: арабское имя набирали руками.
CREATE TABLE category (
    id            INTEGER PRIMARY KEY,
    owner         TEXT NOT NULL,
    name_ru       TEXT CHECK (name_ru <> ''),
    name_ru_key   TEXT,
    name_ar       TEXT CHECK (name_ar <> ''),
    name_ar_plain TEXT,
    created_at    INTEGER NOT NULL,
    CHECK (name_ru IS NOT NULL OR name_ar IS NOT NULL),
    CHECK ((name_ru IS NULL) = (name_ru_key IS NULL)),
    CHECK ((name_ar IS NULL) = (name_ar_plain IS NULL))
) STRICT;

-- «Оружие» и «оружие» — одна категория; то же для арабского без огласовок.
CREATE UNIQUE INDEX category_owner_ru ON category (owner, name_ru_key) WHERE name_ru_key IS NOT NULL;
CREATE UNIQUE INDEX category_owner_ar ON category (owner, name_ar_plain) WHERE name_ar_plain IS NOT NULL;

CREATE TABLE entry_category (
    entry_id    INTEGER NOT NULL REFERENCES entry (id) ON DELETE CASCADE,
    category_id INTEGER NOT NULL REFERENCES category (id) ON DELETE CASCADE,
    PRIMARY KEY (entry_id, category_id)
) STRICT, WITHOUT ROWID;

CREATE INDEX entry_category_category ON entry_category (category_id);

-- Справочник диалектов. Новый диалект — строка здесь, не новая таблица.
CREATE TABLE dialect (
    id         INTEGER PRIMARY KEY,
    code       TEXT    NOT NULL UNIQUE,
    name_ru    TEXT    NOT NULL,
    -- BCP 47 для speechSynthesis; NULL — голоса нет, озвучка литературным.
    tts_lang   TEXT,
    sort_order INTEGER NOT NULL DEFAULT 0
) STRICT;

INSERT INTO dialect (code, name_ru, tts_lang, sort_order) VALUES
    ('egy', 'египетский', 'ar-EG', 10),
    ('lev', 'левантийский', NULL, 20);

-- Как то же слово звучит в диалекте. Справка в карточке слова, своих
-- карточек повторения у вариантов нет. Несколько вариантов на диалект можно.
CREATE TABLE entry_variant (
    id              INTEGER PRIMARY KEY,
    entry_id        INTEGER NOT NULL REFERENCES entry (id) ON DELETE CASCADE,
    -- Без каскада: диалект с вариантами удалить нельзя.
    dialect_id      INTEGER NOT NULL REFERENCES dialect (id),
    arabic          TEXT    NOT NULL CHECK (arabic <> ''),
    arabic_plain    TEXT    NOT NULL CHECK (arabic_plain <> ''),
    transliteration TEXT,
    note            TEXT,
    created_at      INTEGER NOT NULL,
    updated_at      INTEGER NOT NULL
) STRICT;

CREATE INDEX entry_variant_entry ON entry_variant (entry_id, dialect_id);
CREATE INDEX entry_variant_dialect ON entry_variant (dialect_id);
