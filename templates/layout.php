<?php
/**
 * @var string $title
 * @var string $content
 * @var string|null $user
 * @var list<array{type: string, message: string}> $flash
 */
use Arab\Http\PlanController;
use Arab\I18n;
use Arab\StudyLanguage;
use Arab\View;

$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
// Разделы: адрес => [иконка, подпись, подпункты]. Подпункт — раздел внутри
// раздела (категории — часть словаря).
$menu = [
    '/' => ['📊', I18n::t('Обзор'), []],
    '/entries' => ['📖', I18n::t('Словарь'), [
        '/entries/categories' => ['🏷️', I18n::t('Категории')],
    ]],
    '/practice' => ['🎯', I18n::t('Практика'), []],
    '/settings' => ['⚙️', I18n::t('Настройки'), []],
];
if ($user !== null && PlanController::visible()) {
    $menu = array_slice($menu, 0, 3, true) + ['/plan' => ['🗺️', I18n::t('План'), []]] + $menu;
}
$section = match (true) {
    $path === '/' => '/',
    str_starts_with($path, '/practice') => '/practice',
    $path === '/plan' || str_starts_with($path, '/plan/') => '/plan',
    $path === '/settings' => '/settings',
    str_starts_with($path, '/entries/categories') => '/entries/categories',
    default => '/entries',
};
$current = $menu[$section] ?? $menu['/entries'][2][$section] ?? $menu['/entries'];
$otherLang = I18n::lang() === 'ar' ? 'ru' : 'ar';
$otherStudy = StudyLanguage::other(StudyLanguage::current());
?>
<!doctype html>
<html lang="<?= I18n::lang() ?>" dir="<?= I18n::isRtl() ? 'rtl' : 'ltr' ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= View::t($title) ?> · عربي</title>
    <link rel="icon" href="/favicon.ico" sizes="16x16 32x32 48x48">
    <link rel="icon" href="<?= View::e(View::asset('favicon.svg')) ?>" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="stylesheet" href="<?= View::e(View::asset('app.css')) ?>">
    <script src="<?= View::e(View::asset('app.js')) ?>" defer></script>
</head>
<body data-speech-rate="0.8" data-i18n="<?= View::e(json_encode(I18n::subset(I18n::JS), JSON_UNESCAPED_UNICODE)) ?>">
<header class="top">
    <a class="brand" href="/" lang="ar">عربي</a>
    <?php if ($user !== null): ?>
        <details class="menu" data-menu>
            <summary class="menu-toggle">
                <span class="menu-icon" aria-hidden="true">☰</span>
                <span><?= View::e($current[1]) ?></span>
                <span class="sr-only">— <?= View::t('меню') ?></span>
            </summary>
            <nav class="menu-list" aria-label="<?= View::t('Разделы') ?>">
                <?php foreach ($menu as $href => [$icon, $label, $children]): ?>
                    <a href="<?= View::e($href) ?>"<?= $href === $section ? ' aria-current="page"' : '' ?>><span class="menu-item-icon" aria-hidden="true"><?= $icon ?></span><?= View::e($label) ?></a>
                    <?php foreach ($children as $childHref => [$childIcon, $childLabel]): ?>
                        <a class="menu-sub" href="<?= View::e($childHref) ?>"<?= $childHref === $section ? ' aria-current="page"' : '' ?>><span class="menu-item-icon" aria-hidden="true"><?= $childIcon ?></span><?= View::e($childLabel) ?></a>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                <form class="menu-lang" method="post" action="/settings/language">
                    <?= View::csrf() ?>
                    <input type="hidden" name="lang" value="<?= $otherLang ?>">
                    <input type="hidden" name="back" value="<?= View::e((string) ($_SERVER['REQUEST_URI'] ?? '/')) ?>">
                    <button type="submit" lang="<?= $otherLang ?>"><span class="menu-item-icon" aria-hidden="true">🌐</span><?= View::e(I18n::name($otherLang)) ?></button>
                </form>
                <form class="menu-lang" method="post" action="/settings/study-language">
                    <?= View::csrf() ?>
                    <input type="hidden" name="lang" value="<?= $otherStudy ?>">
                    <input type="hidden" name="back" value="<?= View::e((string) ($_SERVER['REQUEST_URI'] ?? '/')) ?>">
                    <button type="submit"><span class="menu-item-icon" aria-hidden="true">📚</span><?= $otherStudy === 'ru' ? View::t('Учить русский') : View::t('Учить арабский') ?></button>
                </form>
                <a class="menu-user" href="/logout"><span class="menu-item-icon" aria-hidden="true">👤</span><span dir="auto"><?= View::e($user) ?></span> — <?= View::t('Выйти') ?></a>
            </nav>
        </details>
    <?php endif; ?>
</header>
<main>
    <?php foreach ($flash as $message): ?>
        <p class="flash flash-<?= View::e($message['type']) ?>" role="status" dir="auto"><?= View::t($message['message']) ?></p>
    <?php endforeach; ?>
<?= $content ?>
</main>
</body>
</html>
