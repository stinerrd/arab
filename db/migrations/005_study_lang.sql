-- douna учит русский по общему словарю, интерфейс у неё арабский.
-- Остальные учат арабский: study_lang нет — значит ar (StudyLanguage).
INSERT INTO user_setting (user_id, name, value)
SELECT id, 'study_lang', '"ru"' FROM user WHERE name = 'douna'
ON DUPLICATE KEY UPDATE value = '"ru"';

INSERT INTO user_setting (user_id, name, value)
SELECT id, 'ui_lang', '"ar"' FROM user WHERE name = 'douna'
ON DUPLICATE KEY UPDATE value = '"ar"';
