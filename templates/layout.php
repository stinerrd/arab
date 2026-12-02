<?php
/**
 * @var string $title
 * @var string $content
 * @var string|null $user
 * @var list<array{type: string, message: string}> $flash
 */
use Arab\View;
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
        <nav class="nav">
            <a href="/">Словарь</a>
            <a href="/categories">Категории</a>
            <a class="button button-small" href="/entries/new">+ Слово</a>
        </nav>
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
