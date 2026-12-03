-- Прогресс изучения (этап 2, TODO.md): повторение — это сами упражнения,
-- оценка — по факту ответа. Пустые card и review_log прежнего плана (SM-2
-- с самооценкой) убираются: на проде 2026-12-03 в обеих 0 строк.
DROP TABLE IF EXISTS review_log;

DROP TABLE IF EXISTS card;

-- Справочник упражнений. Новое упражнение — строка здесь и класс в
-- src/Practice/ (реестр Arab\Practice\Exercises); answer и word_progress не
-- меняются. Строка без класса в прогрессе не участвует.
--   applies_to         — к каким записям: word / phrase / any;
--   needs_audio        — только к записям со звуком изучаемого языка;
--   weight             — доля в прогрессе слова;
--   counts_to_progress — 0: упражнение для разминки, прогресс не двигает.
CREATE TABLE exercise (
    id                 INT          NOT NULL AUTO_INCREMENT PRIMARY KEY,
    code               VARCHAR(32)  NOT NULL,
    name_ru            VARCHAR(100) NOT NULL CHECK (name_ru <> ''),
    name_ar            VARCHAR(100) NOT NULL CHECK (name_ar <> ''),
    applies_to         VARCHAR(8)   NOT NULL DEFAULT 'any' CHECK (applies_to IN ('word', 'phrase', 'any')),
    needs_audio        TINYINT      NOT NULL DEFAULT 0 CHECK (needs_audio IN (0, 1)),
    weight             INT          NOT NULL DEFAULT 1 CHECK (weight BETWEEN 1 AND 10),
    counts_to_progress TINYINT      NOT NULL DEFAULT 1 CHECK (counts_to_progress IN (0, 1)),
    active             TINYINT      NOT NULL DEFAULT 1 CHECK (active IN (0, 1)),
    sort_order         INT          NOT NULL DEFAULT 0,
    UNIQUE KEY exercise_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Пул «выбери» — слова и фразы, «напиши» — только слова.
INSERT INTO exercise (id, code, name_ru, name_ar, applies_to, needs_audio, weight, counts_to_progress, active, sort_order) VALUES
    (1, 'choice', 'выбор', 'اِخْتِيَار', 'any', 0, 1, 1, 1, 10),
    (2, 'typing', 'письмо', 'كِتَابَة', 'word', 0, 1, 1, 1, 20);

-- Журнал ответов, источник правды: одна строка на вопрос, в первый
-- решающий момент (Arab\Progress\Answers::record). Не правится и не
-- удаляется, кроме каскада от пользователя и слова.
--   result          — correct (сам, с первой попытки, без подсказки),
--                     wrong (неверно или «Сдаться»), hinted (с подсказкой);
--   chosen_entry_id — что выбрал вместо верного («выбери»): из таких
--                     берутся неверные варианты. Слово удалили — NULL.
--   duration_ms     — от показа вопроса до ответа, не больше 10 минут.
CREATE TABLE answer (
    id              BIGINT      NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id         INT         NOT NULL,
    entry_id        INT         NOT NULL,
    exercise_id     INT         NOT NULL,
    result          VARCHAR(8)  NOT NULL CHECK (result IN ('correct', 'wrong', 'hinted')),
    chosen_entry_id INT,
    duration_ms     INT         CHECK (duration_ms IS NULL OR duration_ms >= 0),
    answered_at     BIGINT      NOT NULL,
    -- Новые слова и первые ответы за день; «новое ли слово» в фильтре словаря.
    KEY answer_user_entry (user_id, entry_id, answered_at),
    -- Кого путал с кем: неверные варианты «выбери».
    KEY answer_user_exercise (user_id, exercise_id, chosen_entry_id),
    KEY answer_entry (entry_id),
    KEY answer_chosen (chosen_entry_id),
    CONSTRAINT answer_user FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE,
    CONSTRAINT answer_entry FOREIGN KEY (entry_id) REFERENCES entry (id) ON DELETE CASCADE,
    CONSTRAINT answer_exercise FOREIGN KEY (exercise_id) REFERENCES exercise (id),
    CONSTRAINT answer_chosen FOREIGN KEY (chosen_entry_id) REFERENCES entry (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Когда прогресс слова обнулён правкой (форма без огласовок или перевод
-- изменились): ответы до этого — о прежнем слове. Сводка, «новое ли слово»
-- и спутанные варианты берут из answer только ответы не раньше этой метки.
ALTER TABLE entry ADD COLUMN progress_reset_at BIGINT NULL;

-- Сводка на пользователя × слово × упражнение, пересобирается из answer
-- (правила — Arab\Progress\Tally) по ответам не раньше
-- entry.progress_reset_at. counted — засчитанные верные, не больше
-- одного в берлинский день, до N (настройка progress_required); ошибка —
-- минус один. Слово исправили по существу — строки слова удаляются.
CREATE TABLE word_progress (
    user_id          INT    NOT NULL,
    entry_id         INT    NOT NULL,
    exercise_id      INT    NOT NULL,
    counted          INT    NOT NULL DEFAULT 0 CHECK (counted >= 0),
    correct          INT    NOT NULL DEFAULT 0 CHECK (correct >= 0),
    wrong            INT    NOT NULL DEFAULT 0 CHECK (wrong >= 0),
    last_counted_at  BIGINT,
    last_wrong_at    BIGINT,
    last_answered_at BIGINT NOT NULL,
    PRIMARY KEY (user_id, entry_id, exercise_id),
    KEY word_progress_entry (entry_id),
    KEY word_progress_exercise (exercise_id),
    CONSTRAINT word_progress_user FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE,
    CONSTRAINT word_progress_entry FOREIGN KEY (entry_id) REFERENCES entry (id) ON DELETE CASCADE,
    CONSTRAINT word_progress_exercise FOREIGN KEY (exercise_id) REFERENCES exercise (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
