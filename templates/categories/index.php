<?php
/**
 * @var list<array<string, mixed>> $categories
 * @var int $missingArabic сколько категорий без арабского имени (0 — нет ключа Gemini)
 */
use Arab\Dictionary\Categories;
use Arab\View;
?>
<h1><?= View::t('Категории') ?> <span class="muted"><?= count($categories) ?></span></h1>

<form class="form category-row" method="post" action="/entries/categories">
    <?= View::csrf() ?>
    <input type="text" name="name_ru" maxlength="100" placeholder="<?= View::t('по-русски') ?>" aria-label="<?= View::t('Имя по-русски') ?>">
    <input class="ar-input" type="text" name="name_ar" lang="ar" dir="rtl" maxlength="100" placeholder="بالعربية" aria-label="<?= View::t('Имя по-арабски') ?>">
    <button type="submit"><?= View::t('Добавить') ?></button>
</form>

<p class="hint"><?= View::t('Арабское имя можно не вводить — его предложит модель, потом поправишь.') ?></p>

<?php if ($missingArabic > 0): ?>
    <form method="post" action="/entries/categories/translate" class="translate-categories">
        <?= View::csrf() ?>
        <button type="submit" class="button-secondary"><?= View::t('Перевести на арабский ({n})', ['n' => $missingArabic]) ?></button>
    </form>
<?php endif; ?>

<?php if ($categories === []): ?>
    <p class="empty"><?= View::t('Категорий пока нет. Их можно завести здесь или прямо в форме слова.') ?></p>
<?php else: ?>
    <ul class="category-list">
        <?php foreach ($categories as $category): ?>
            <?php $count = (int) $category['entry_count']; ?>
            <li id="category-<?= (int) $category['id'] ?>">
                <form class="category-row" method="post" action="/entries/categories/<?= (int) $category['id'] ?>">
                    <?= View::csrf() ?>
                    <input type="text" name="name_ru" maxlength="100" value="<?= View::e($category['name_ru']) ?>" placeholder="<?= View::t('по-русски') ?>" aria-label="<?= View::t('Имя по-русски') ?>">
                    <input class="ar-input" type="text" name="name_ar" lang="ar" dir="rtl" maxlength="100" value="<?= View::e($category['name_ar']) ?>" placeholder="بالعربية" aria-label="<?= View::t('Имя по-арабски') ?>">
                    <button type="submit" class="button-secondary"><?= View::t('Сохранить') ?></button>
                </form>
                <span class="row-actions">
                    <a href="<?= View::e(View::url('/entries', ['category' => (int) $category['id']])) ?>"><?= $count ?> <?= View::plural($count, 'слово', 'слова', 'слов') ?></a>
                    <form method="post" action="/entries/categories/<?= (int) $category['id'] ?>/delete"
                          data-confirm="<?= View::t('Удалить категорию «{name}»?', ['name' => Categories::label($category)]) ?><?= $count > 0 ? ' ' . View::t('Слова ({n}) останутся, пропадёт только привязка.', ['n' => $count]) : '' ?>">
                        <?= View::csrf() ?>
                        <button type="submit" class="link-button"><?= View::t('удалить') ?></button>
                    </form>
                </span>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
