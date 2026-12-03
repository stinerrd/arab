<?php
/**
 * @var string $name
 */
use Arab\View;
?>
<h1><?= View::t('Нет доступа') ?></h1>
<p><?= View::t('Пользователь {name} не зарегистрирован в arab. Попроси владельца добавить тебя.', ['name' => $name]) ?></p>
<p><a href="/logout"><?= View::t('Войти под другим именем') ?></a></p>
