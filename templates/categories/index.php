<?php
/**
 * @var list<array<string, mixed>> $categories
 * @var int $missingArabic сколько категорий без арабского имени (0 — нет ключа Gemini)
 */
use Arab\Dictionary\Categories;
use Arab\View;
?>
<h1>Категории <span class="muted"><?= count($categories) ?></span></h1>

<form class="form category-row" method="post" action="/entries/categories">
    <?= View::csrf() ?>
    <input type="text" name="name_ru" maxlength="100" placeholder="по-русски" aria-label="Имя по-русски">
    <input class="ar-input" type="text" name="name_ar" lang="ar" dir="rtl" maxlength="100" placeholder="بالعربية" aria-label="Имя по-арабски">
    <button type="submit">Добавить</button>
</form>

<p class="hint">Арабское имя можно не вводить — его предложит модель, потом поправишь.</p>

<?php if ($missingArabic > 0): ?>
    <form method="post" action="/entries/categories/translate" class="translate-categories">
        <?= View::csrf() ?>
        <button type="submit" class="button-secondary">Перевести на арабский (<?= $missingArabic ?>)</button>
    </form>
<?php endif; ?>

<?php if ($categories === []): ?>
    <p class="empty">Категорий пока нет. Их можно завести здесь или прямо в форме слова.</p>
<?php else: ?>
    <ul class="category-list">
        <?php foreach ($categories as $category): ?>
            <?php $count = (int) $category['entry_count']; ?>
            <li id="category-<?= (int) $category['id'] ?>">
                <form class="category-row" method="post" action="/entries/categories/<?= (int) $category['id'] ?>">
                    <?= View::csrf() ?>
                    <input type="text" name="name_ru" maxlength="100" value="<?= View::e($category['name_ru']) ?>" placeholder="по-русски" aria-label="Имя по-русски">
                    <input class="ar-input" type="text" name="name_ar" lang="ar" dir="rtl" maxlength="100" value="<?= View::e($category['name_ar']) ?>" placeholder="بالعربية" aria-label="Имя по-арабски">
                    <button type="submit" class="button-secondary">Сохранить</button>
                </form>
                <span class="row-actions">
                    <a href="<?= View::e(View::url('/entries', ['category' => (int) $category['id']])) ?>"><?= $count ?> <?= View::e(View::plural($count, 'слово', 'слова', 'слов')) ?></a>
                    <form method="post" action="/entries/categories/<?= (int) $category['id'] ?>/delete"
                          data-confirm="Удалить категорию «<?= View::e(Categories::label($category)) ?>»?<?= $count > 0 ? ' Слова (' . $count . ') останутся, пропадёт только привязка.' : '' ?>">
                        <?= View::csrf() ?>
                        <button type="submit" class="link-button">удалить</button>
                    </form>
                </span>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
