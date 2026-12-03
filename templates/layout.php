<?php
/**
 * @var string $title
 * @var string $content
 * @var string|null $user
 * @var list<array{type: string, message: string}> $flash
 */
use Arab\View;

$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$menu = [
    '/' => 'Обзор',
    '/entries' => 'Словарь',
    '/practice' => 'Практика',
    '/categories' => 'Категории',
];
$section = match (true) {
    $path === '/' => '/',
    str_starts_with($path, '/practice') => '/practice',
    str_starts_with($path, '/categories') => '/categories',
    default => '/entries',
};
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
                <span><?= View::e($menu[$section]) ?></span>
                <span class="sr-only">— меню</span>
            </summary>
            <nav class="menu-list" aria-label="Разделы">
                <?php foreach ($menu as $href => $label): ?>
                    <a href="<?= View::e($href) ?>"<?= $href === $section ? ' aria-current="page"' : '' ?>><?= View::e($label) ?></a>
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
