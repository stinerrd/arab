<?php
/**
 * Кнопка озвучки. Видна только с JS (класс js на <html>).
 *
 * @var string $text
 * @var string|null $lang BCP 47, по умолчанию литературный арабский
 */
use Arab\View;
?>
<button type="button" class="speak" data-speak="<?= View::e($text) ?>" data-lang="<?= View::e($lang ?? 'ar') ?>" aria-label="Озвучить" title="Озвучить">🔊</button>
