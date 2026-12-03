<?php
/**
 * @var string $title
 * @var string $content
 * @var string|null $user
 * @var list<array{type: string, message: string}> $flash
 */
use Arab\View;

$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
// Разделы: адрес => [иконка, подпись, подпункты]. Подпункт — раздел внутри
// раздела (категории — часть словаря).
$menu = [
    '/' => ['📊', 'Обзор', []],
    '/entries' => ['📖', 'Словарь', [
        '/entries/categories' => ['🏷️', 'Категории'],
    ]],
    '/practice' => ['🎯', 'Практика', []],
];
$section = match (true) {
    $path === '/' => '/',
    str_starts_with($path, '/practice') => '/practice',
    str_starts_with($path, '/entries/categories') => '/entries/categories',
    default => '/entries',
};
$current = $menu[$section] ?? $menu['/entries'][2][$section];
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= View::e($title) ?> · عربي</title>
    <link rel="stylesheet" href="<?= View::e(View::asset('app.css')) ?>">
    <script src="<?= View::e(View::asset('app.js')) ?>" defer></script>
</head>
<body data-speech-rate="0.8">
<header class="top">
    <a class="brand" href="/" lang="ar">عربي</a>
    <?php if ($user !== null): ?>
        <details class="menu" data-menu>
            <summary class="menu-toggle">
                <span class="menu-icon" aria-hidden="true">☰</span>
                <span><?= View::e($current[1]) ?></span>
                <span class="sr-only">— меню</span>
            </summary>
            <nav class="menu-list" aria-label="Разделы">
                <?php foreach ($menu as $href => [$icon, $label, $children]): ?>
                    <a href="<?= View::e($href) ?>"<?= $href === $section ? ' aria-current="page"' : '' ?>><span class="menu-item-icon" aria-hidden="true"><?= $icon ?></span><?= View::e($label) ?></a>
                    <?php foreach ($children as $childHref => [$childIcon, $childLabel]): ?>
                        <a class="menu-sub" href="<?= View::e($childHref) ?>"<?= $childHref === $section ? ' aria-current="page"' : '' ?>><span class="menu-item-icon" aria-hidden="true"><?= $childIcon ?></span><?= View::e($childLabel) ?></a>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </nav>
        </details>
    <?php endif; ?>
</header>
<main>
    <div class="voice-banner" id="voice-banner" hidden>
        <strong>В этом браузере нет арабского голоса</strong> — озвучка молчит не из-за ошибки.
        На Android: «Настройки → Синтез речи → Google» и скачать арабский язык.
        В Windows: «Параметры → Время и язык → Речь → Добавить голоса» → арабский.
        Firefox в Linux голосов не имеет вовсе.
    </div>
    <?php foreach ($flash as $message): ?>
        <p class="flash flash-<?= View::e($message['type']) ?>" role="status"><?= View::e($message['message']) ?></p>
    <?php endforeach; ?>
<?= $content ?>
</main>
</body>
</html>
