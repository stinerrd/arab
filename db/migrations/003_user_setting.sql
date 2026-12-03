-- Настройки пользователя по user.id вместо setting по имени-строке.
-- Значения — JSON, чтобы новая настройка не требовала миграции. Сейчас:
--   ui_lang       — язык интерфейса ("ru" / "ar");
--   suggest_quota — сколько автозаполнений сделано сегодня ({date, count}).
-- Удаление пользователя уносит его настройки.
CREATE TABLE user_setting (
    user_id INT         NOT NULL,
    name    VARCHAR(64) NOT NULL,
    value   TEXT        NOT NULL,
    PRIMARY KEY (user_id, name),
    CONSTRAINT user_setting_user FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Строки владельцев, которых нет в user, не переносятся: войти такой
-- владелец всё равно не может (Router). На 2026-12-03 на проде в setting
-- только stiner.
INSERT INTO user_setting (user_id, name, value)
SELECT u.id, s.name, s.value FROM setting s JOIN user u ON u.name = s.owner;

DROP TABLE setting;
