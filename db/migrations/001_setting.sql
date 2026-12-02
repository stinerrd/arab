-- Настройки пользователя: язык перевода, лимит новых карточек, скорость речи.
-- Значения — JSON, чтобы новая настройка не требовала миграции.
CREATE TABLE setting (
    owner TEXT NOT NULL,
    name  TEXT NOT NULL,
    value TEXT NOT NULL,
    PRIMARY KEY (owner, name)
) WITHOUT ROWID;
