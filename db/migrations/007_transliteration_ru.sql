-- Транскрипция русского перевода латиницей с ударением: «я́блоко» →
-- «yábloko». Нужна тому, кто учит русский (douna), как transliteration —
-- тому, кто учит арабский. Входит в search_text; старые строки получают её
-- через bin/translit-ru-fill.php, который сохраняет обычным путём
-- (Entries::refreshSearch).
ALTER TABLE entry
    ADD COLUMN transliteration_ru VARCHAR(300) NULL AFTER transliteration;
