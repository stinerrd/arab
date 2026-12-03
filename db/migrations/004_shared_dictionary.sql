-- Словарь общий на всех пользователей: одни и те же слова учат в обе
-- стороны (stiner — арабский, douna — русский). owner переименован в
-- created_by — кто добавил, для справки; видят и правят запись все.
-- Индексы по владельцу заменены общими, категории уникальны во всём словаре.
--
-- На 2026-12-03 все записи и категории — stiner, поэтому общая
-- уникальность категорий не встречает дублей.

ALTER TABLE entry
    RENAME COLUMN owner TO created_by,
    DROP INDEX entry_owner_plain,
    DROP INDEX entry_owner_created,
    DROP INDEX entry_owner_root,
    ADD KEY entry_plain (arabic_plain, kind),
    ADD KEY entry_created (created_at),
    ADD KEY entry_root (root);

ALTER TABLE category
    RENAME COLUMN owner TO created_by,
    DROP INDEX category_owner_ru,
    DROP INDEX category_owner_ar,
    ADD UNIQUE KEY category_ru (name_ru_key),
    ADD UNIQUE KEY category_ar (name_ar_plain);
