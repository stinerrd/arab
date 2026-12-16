-- douna заводит в общий словарь не больше трёх новых записей за
-- берлинские сутки (Dictionary\EntryLimit). У остальных настройки нет —
-- без лимита. В /settings не выводится: поменять может только владелец.
INSERT INTO user_setting (user_id, name, value)
SELECT id, 'entry_daily_limit', '3' FROM user WHERE name = 'douna'
ON DUPLICATE KEY UPDATE value = '3';
