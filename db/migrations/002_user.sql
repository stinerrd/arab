-- Пользователи arab. Вход решает Authelia (Remote-User), но в приложение
-- пускается только тот, чьё имя есть здесь: учётка в Authelia общая на все
-- сервисы drepp.de, а не всякий её владелец — ученик arab.
--
-- name — логин Authelia как пришёл в Remote-User. role — пока не
-- используется (NULL); под неё — функции только для части пользователей.
CREATE TABLE user (
    id         INT         NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(64) NOT NULL CHECK (name <> ''),
    role       VARCHAR(32),
    created_at BIGINT      NOT NULL,
    UNIQUE KEY user_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

INSERT INTO user (name, role, created_at) VALUES
    ('stiner', NULL, UNIX_TIMESTAMP()),
    ('douna', NULL, UNIX_TIMESTAMP());
