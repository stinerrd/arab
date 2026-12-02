-- Повторение: карточки и журнал ответов.

-- Карточка = запись + направление. Узнать слово и вспомнить его самому —
-- разные навыки, поэтому у одной записи до трёх карточек.
CREATE TABLE card (
    id            INTEGER PRIMARY KEY,
    entry_id      INTEGER NOT NULL REFERENCES entry (id) ON DELETE CASCADE,
    direction     TEXT    NOT NULL CHECK (direction IN ('AR_TO_NATIVE', 'AUDIO_TO_NATIVE', 'NATIVE_TO_AR')),
    -- Состояние SM-2. due_at NULL — карточка новая, ещё ни разу не показана.
    ease          REAL    NOT NULL DEFAULT 2.5 CHECK (ease >= 1.3),
    interval_days INTEGER NOT NULL DEFAULT 0 CHECK (interval_days >= 0),
    due_at        INTEGER,
    reps          INTEGER NOT NULL DEFAULT 0 CHECK (reps >= 0),
    lapses        INTEGER NOT NULL DEFAULT 0 CHECK (lapses >= 0),
    -- Выключенное направление: карточка и её история остаются, в очередь
    -- не попадает. Включат обратно — прогресс не потерян.
    suspended     INTEGER NOT NULL DEFAULT 0 CHECK (suspended IN (0, 1)),
    created_at    INTEGER NOT NULL,
    UNIQUE (entry_id, direction)
) STRICT;

-- Очередь на сегодня: due_at <= конец дня, сначала просроченные.
CREATE INDEX card_due ON card (due_at) WHERE suspended = 0 AND due_at IS NOT NULL;
-- Новые карточки в порядке добавления.
CREATE INDEX card_new ON card (created_at) WHERE suspended = 0 AND due_at IS NULL;

-- Каждый ответ. Источник правды для статистики и для пересчёта расписания
-- при переходе с SM-2 на FSRS, поэтому хранится и состояние до, и после.
CREATE TABLE review_log (
    id            INTEGER PRIMARY KEY,
    card_id       INTEGER NOT NULL REFERENCES card (id) ON DELETE CASCADE,
    reviewed_at   INTEGER NOT NULL,
    -- 1 снова, 2 трудно, 3 хорошо, 4 легко.
    rating        INTEGER NOT NULL CHECK (rating BETWEEN 1 AND 4),
    -- Как спрашивали: самооценка по карточке или упражнения этапа 5.
    mode          TEXT    NOT NULL DEFAULT 'flashcard' CHECK (mode IN ('flashcard', 'choice', 'assemble', 'typing')),
    ease_before   REAL    NOT NULL,
    ease_after    REAL    NOT NULL,
    interval_before INTEGER NOT NULL,
    interval_after  INTEGER NOT NULL,
    -- Сколько думал над ответом; NULL, если не измерено.
    duration_ms   INTEGER CHECK (duration_ms IS NULL OR duration_ms >= 0)
) STRICT;

CREATE INDEX review_log_card ON review_log (card_id, reviewed_at);
CREATE INDEX review_log_time ON review_log (reviewed_at);
