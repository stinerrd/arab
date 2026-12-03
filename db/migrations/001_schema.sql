-- Схема под MySQL 8.0. Переезд с SQLite 2026-12: прежние миграции 001–004
-- лежат в db/sqlite/ — по ним был создан файл, который переносит
-- bin/sqlite-to-mysql.php.
--
-- utf8mb4_bin: строки сравниваются побайтно, как в SQLite. Регистр и
-- огласовки приводит код (*_key, *_plain, search_text), не collation.
-- Время — unix-секунды UTC.
-- Поля *_plain и *_key вычисляет код при сохранении, руками не правятся:
--   *_plain — арабский без огласовок и татвиля, алифы приведены к ا
--             (Arab\ArabicText);
--   *_key   — mb_strtolower.

-- Настройки пользователя: язык перевода, лимит новых карточек, скорость речи.
-- Значения — JSON, чтобы новая настройка не требовала миграции.
CREATE TABLE setting (
    owner VARCHAR(64) NOT NULL,
    name  VARCHAR(64) NOT NULL,
    value TEXT        NOT NULL,
    PRIMARY KEY (owner, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE entry (
    id              INT          NOT NULL AUTO_INCREMENT PRIMARY KEY,
    owner           VARCHAR(64)  NOT NULL,
    kind            VARCHAR(16)  NOT NULL CHECK (kind IN ('word', 'phrase')),
    -- Как введено. Огласовки желательны, но не обязательны: запись без них
    -- помечается в интерфейсе.
    arabic          VARCHAR(300) NOT NULL CHECK (arabic <> ''),
    arabic_plain    VARCHAR(300) NOT NULL CHECK (arabic_plain <> ''),
    transliteration VARCHAR(300),
    translation_ru  VARCHAR(500) NOT NULL CHECK (translation_ru <> ''),
    translation_de  VARCHAR(500),
    note            TEXT,

    -- Грамматика, всё необязательно.
    -- Корень — только буквы, без пробелов и огласовок: «ك ت ب» → «كتب».
    root            VARCHAR(16),
    -- Множественное число как введено (ломаное, с огласовками); несколько
    -- форм — через «،».
    plural          VARCHAR(300),
    part_of_speech  VARCHAR(16)  CHECK (part_of_speech IN ('noun', 'verb', 'adjective', 'adverb', 'pronoun', 'preposition', 'particle')),
    gender          VARCHAR(1)   CHECK (gender IN ('m', 'f')),

    -- Строка для поиска: *_key переводов и транслитерации плюс *_plain
    -- арабского, мн. числа и вариантов диалектов. Пересчитывается и при
    -- изменении варианта.
    search_text     TEXT         NOT NULL,
    created_at      BIGINT       NOT NULL,
    updated_at      BIGINT       NOT NULL,

    -- Не UNIQUE: у омографов одна форма без огласовок (كَتَبَ и كُتُب),
    -- это разные слова. Дубль — предупреждение в форме, не запрет.
    KEY entry_owner_plain (owner, arabic_plain, kind),
    KEY entry_owner_created (owner, created_at),
    KEY entry_owner_root (owner, root)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Категории: плоский список, имя по-русски и/или по-арабски.
-- Не удаляются сами, когда пустеют: арабское имя набирали руками.
CREATE TABLE category (
    id            INT          NOT NULL AUTO_INCREMENT PRIMARY KEY,
    owner         VARCHAR(64)  NOT NULL,
    name_ru       VARCHAR(100) CHECK (name_ru <> ''),
    name_ru_key   VARCHAR(100),
    name_ar       VARCHAR(100) CHECK (name_ar <> ''),
    name_ar_plain VARCHAR(100),
    created_at    BIGINT       NOT NULL,
    CHECK (name_ru IS NOT NULL OR name_ar IS NOT NULL),
    CHECK ((name_ru IS NULL) = (name_ru_key IS NULL)),
    CHECK ((name_ar IS NULL) = (name_ar_plain IS NULL)),
    -- «Оружие» и «оружие» — одна категория; то же для арабского без огласовок.
    -- NULL в уникальном индексе MySQL не сравнивает, поэтому категория без
    -- одного из имён ограничений не нарушает.
    UNIQUE KEY category_owner_ru (owner, name_ru_key),
    UNIQUE KEY category_owner_ar (owner, name_ar_plain)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE entry_category (
    entry_id    INT NOT NULL,
    category_id INT NOT NULL,
    PRIMARY KEY (entry_id, category_id),
    KEY entry_category_category (category_id),
    CONSTRAINT entry_category_entry FOREIGN KEY (entry_id) REFERENCES entry (id) ON DELETE CASCADE,
    CONSTRAINT entry_category_cat FOREIGN KEY (category_id) REFERENCES category (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Справочник диалектов. Новый диалект — строка здесь, не новая таблица.
CREATE TABLE dialect (
    id         INT          NOT NULL AUTO_INCREMENT PRIMARY KEY,
    code       VARCHAR(16)  NOT NULL UNIQUE,
    name_ru    VARCHAR(100) NOT NULL,
    -- BCP 47 для speechSynthesis; NULL — голоса нет, озвучка литературным.
    tts_lang   VARCHAR(16),
    sort_order INT          NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

INSERT INTO dialect (id, code, name_ru, tts_lang, sort_order) VALUES
    (1, 'egy', 'египетский', 'ar-EG', 10),
    (2, 'lev', 'левантийский', NULL, 20);

-- Как то же слово звучит в диалекте. Справка в карточке слова, своих
-- карточек повторения у вариантов нет. Несколько вариантов на диалект можно.
CREATE TABLE entry_variant (
    id              INT          NOT NULL AUTO_INCREMENT PRIMARY KEY,
    entry_id        INT          NOT NULL,
    dialect_id      INT          NOT NULL,
    arabic          VARCHAR(300) NOT NULL CHECK (arabic <> ''),
    arabic_plain    VARCHAR(300) NOT NULL CHECK (arabic_plain <> ''),
    transliteration VARCHAR(300),
    note            TEXT,
    created_at      BIGINT       NOT NULL,
    updated_at      BIGINT       NOT NULL,
    KEY entry_variant_entry (entry_id, dialect_id),
    CONSTRAINT entry_variant_entry FOREIGN KEY (entry_id) REFERENCES entry (id) ON DELETE CASCADE,
    -- Без каскада: диалект с вариантами удалить нельзя.
    CONSTRAINT entry_variant_dialect FOREIGN KEY (dialect_id) REFERENCES dialect (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Карточка = запись + направление. Узнать слово и вспомнить его самому —
-- разные навыки, поэтому у одной записи до трёх карточек.
CREATE TABLE card (
    id            INT         NOT NULL AUTO_INCREMENT PRIMARY KEY,
    entry_id      INT         NOT NULL,
    direction     VARCHAR(16) NOT NULL CHECK (direction IN ('AR_TO_NATIVE', 'AUDIO_TO_NATIVE', 'NATIVE_TO_AR')),
    -- Состояние SM-2. due_at NULL — карточка новая, ещё ни разу не показана.
    ease          DOUBLE      NOT NULL DEFAULT 2.5 CHECK (ease >= 1.3),
    interval_days INT         NOT NULL DEFAULT 0 CHECK (interval_days >= 0),
    due_at        BIGINT,
    reps          INT         NOT NULL DEFAULT 0 CHECK (reps >= 0),
    lapses        INT         NOT NULL DEFAULT 0 CHECK (lapses >= 0),
    -- Выключенное направление: карточка и её история остаются, в очередь
    -- не попадает. Включат обратно — прогресс не потерян.
    suspended     TINYINT     NOT NULL DEFAULT 0 CHECK (suspended IN (0, 1)),
    created_at    BIGINT      NOT NULL,
    UNIQUE KEY card_entry_direction (entry_id, direction),
    -- Очередь на сегодня (due_at <= конец дня) и новые в порядке добавления.
    KEY card_due (suspended, due_at),
    KEY card_new (suspended, created_at),
    CONSTRAINT card_entry FOREIGN KEY (entry_id) REFERENCES entry (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Каждый ответ. Источник правды для статистики и для пересчёта расписания
-- при переходе с SM-2 на FSRS, поэтому хранится и состояние до, и после.
CREATE TABLE review_log (
    id              INT         NOT NULL AUTO_INCREMENT PRIMARY KEY,
    card_id         INT         NOT NULL,
    reviewed_at     BIGINT      NOT NULL,
    -- 1 снова, 2 трудно, 3 хорошо, 4 легко.
    rating          TINYINT     NOT NULL CHECK (rating BETWEEN 1 AND 4),
    mode            VARCHAR(16) NOT NULL DEFAULT 'flashcard' CHECK (mode IN ('flashcard', 'choice', 'assemble', 'typing')),
    ease_before     DOUBLE      NOT NULL,
    ease_after      DOUBLE      NOT NULL,
    interval_before INT         NOT NULL,
    interval_after  INT         NOT NULL,
    -- Сколько думал над ответом; NULL, если не измерено.
    duration_ms     INT         CHECK (duration_ms IS NULL OR duration_ms >= 0),
    KEY review_log_card (card_id, reviewed_at),
    KEY review_log_time (reviewed_at),
    CONSTRAINT review_log_card FOREIGN KEY (card_id) REFERENCES card (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Записи носителей, загруженные или записанные с микрофона. Относятся к слову,
-- его мн. числу или конкретному варианту диалекта. Файлы — в каталоге audio
-- (ARAB_DATA_DIR), путь относительно него. Невосстановимы, входят в бэкап.
--
-- Правило «variant_id задан тогда и только тогда, когда target = 'variant'»
-- проверяет Recordings: MySQL не разрешает CHECK на колонке с ON DELETE
-- CASCADE.
CREATE TABLE recording (
    id          INT          NOT NULL AUTO_INCREMENT PRIMARY KEY,
    entry_id    INT          NOT NULL,
    variant_id  INT,
    target      VARCHAR(16)  NOT NULL CHECK (target IN ('arabic', 'plural', 'variant')),
    -- Кто говорит: «учитель Ахмед», «Forvo: …», «сам». Свободный текст.
    source      VARCHAR(200),
    note        VARCHAR(1000),
    -- native/ab/<случайное имя>.mp3
    path        VARCHAR(255) NOT NULL UNIQUE,
    bytes       INT          NOT NULL CHECK (bytes > 0),
    duration_ms INT          CHECK (duration_ms IS NULL OR duration_ms > 0),
    created_at  BIGINT       NOT NULL,
    KEY recording_entry (entry_id, target),
    CONSTRAINT recording_entry FOREIGN KEY (entry_id) REFERENCES entry (id) ON DELETE CASCADE,
    CONSTRAINT recording_variant FOREIGN KEY (variant_id) REFERENCES entry_variant (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Синтезированный звук по тексту. Ключ — sha256 от модели, стиля и текста с
-- огласовками: поправил огласовки — новый ключ, новый звук. Не привязан к
-- записи: одинаковый текст в двух словах синтезируется один раз. Кэш, в
-- бэкап файлы не входят. Колонка hash — в SQLite она называлась key, а KEY в
-- MySQL зарезервировано.
CREATE TABLE tts_cache (
    hash         CHAR(64)     NOT NULL PRIMARY KEY,
    text         TEXT         NOT NULL,
    -- NULL — литературный арабский, иначе dialect.code.
    style        VARCHAR(16),
    model        VARCHAR(100) NOT NULL,
    path         VARCHAR(255) NOT NULL UNIQUE,
    bytes        INT          NOT NULL CHECK (bytes > 0),
    duration_ms  INT,
    -- Что услышало распознавание при самопроверке.
    transcript   TEXT,
    created_at   BIGINT       NOT NULL,
    last_used_at BIGINT       NOT NULL,
    -- «Есть ли у слова звук» — поиск по тексту (Entries::withoutAudioSql).
    KEY tts_cache_text (text(100), style)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Тексты, синтез которых не прошёл самопроверку: не просить заново каждую
-- ночь. Снимается правкой текста (другой ключ) или вручную.
CREATE TABLE tts_failure (
    hash      CHAR(64) NOT NULL PRIMARY KEY,
    text      TEXT     NOT NULL,
    reason    TEXT     NOT NULL,
    attempts  INT      NOT NULL DEFAULT 1,
    failed_at BIGINT   NOT NULL,
    KEY tts_failure_text (text(100))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
