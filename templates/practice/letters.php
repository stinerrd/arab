<?php
/**
 * Разбор набранного по буквам — каждая буква в своей клетке, без соединения:
 * так видно, какая именно не та. Пропущенная буква не называется.
 *
 * @var list<array{char: string, state: string}> $letters
 */
use Arab\View;
?>
<?php foreach ($letters as $letter): ?><span class="letter letter-<?= View::e($letter['state']) ?>"><?= $letter['char'] === '' ? '&nbsp;' : View::e($letter['char']) ?></span><?php endforeach; ?>
