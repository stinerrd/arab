<?php
/**
 * @var int $code
 * @var string $message
 */
use Arab\View;
?>
<h1>Ошибка <?= (int) $code ?></h1>
<p><?= View::e($message) ?></p>
<p><a href="/">На главную</a></p>
