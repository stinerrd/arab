-- Учебный план (plan/, страница /plan): что из задания дня отмечено
-- сделанным. Строка — пункт задания в берлинский день; code — пункт
-- Arab\Plan\Curriculum (letters, practice, shadowing, …). Учебный день
-- фазы = число прошлых дней с отметками, поэтому пропуск дня не съедает
-- урок. Фаза и наличие репетитора — в user_setting (plan_phase,
-- plan_phase_since, plan_tutor).
CREATE TABLE plan_done (
    user_id INT         NOT NULL,
    day     DATE        NOT NULL,
    code    VARCHAR(40) NOT NULL CHECK (code <> ''),
    done_at BIGINT      NOT NULL,
    PRIMARY KEY (user_id, day, code),
    CONSTRAINT plan_done_user FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
