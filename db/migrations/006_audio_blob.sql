-- Звук переезжает из файлов в базу (BLOB) и появляется русский: записи и
-- синтез перевода translation_ru.
--
-- audio NULL допускается, пока bin/audio-to-db.php не перенёс в базу старые
-- файлы (path). Новые строки пишутся сразу с audio и без path. Удалить path
-- и файлы — отдельный шаг позже, когда перенос проверен.
--
-- recording.target: + translation — запись русского перевода. Прежний CHECK
-- MySQL назвал сам (recording_chk_1, по порядку в 001_schema.sql).
ALTER TABLE recording
    DROP CHECK recording_chk_1,
    ADD CONSTRAINT recording_target CHECK (target IN ('arabic', 'plural', 'variant', 'translation')),
    MODIFY path VARCHAR(255) NULL,
    ADD COLUMN audio MEDIUMBLOB NULL;

-- lang — язык текста. Ключ (hash) русского включает язык, арабского — нет:
-- старые ключи остаются верными без пересчёта (TtsCache::key).
ALTER TABLE tts_cache
    MODIFY path VARCHAR(255) NULL,
    ADD COLUMN audio MEDIUMBLOB NULL,
    ADD COLUMN lang VARCHAR(2) NOT NULL DEFAULT 'ar',
    ADD CONSTRAINT tts_cache_lang CHECK (lang IN ('ar', 'ru'));

ALTER TABLE tts_failure
    ADD COLUMN lang VARCHAR(2) NOT NULL DEFAULT 'ar',
    ADD CONSTRAINT tts_failure_lang CHECK (lang IN ('ar', 'ru'));
