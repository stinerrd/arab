<?php
/**
 * @var int $code
 * @var string $message
 */
use Arab\View;
?>
<h1><?= View::t('Ошибка {code}', ['code' => (int) $code]) ?></h1>
<p><?= View::e($message) ?></p>
<p><a href="/"><?= View::t('На главную') ?></a></p>
