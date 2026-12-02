<?php
/**
 * @var string $title
 * @var string $content
 * @var string|null $user
 */
use Arab\View;
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= View::e($title) ?></title>
    <link rel="stylesheet" href="<?= View::e(View::asset('app.css')) ?>">
</head>
<body>
<header class="top">
    <a class="brand" href="/">عربي</a>
    <?php if ($user !== null): ?>
        <span class="user"><?= View::e($user) ?></span>
    <?php endif; ?>
</header>
<main>
<?= $content ?>
</main>
</body>
</html>
