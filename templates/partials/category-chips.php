<?php
/**
 * @var list<array<string, mixed>> $categories
 */
use Arab\Dictionary\Categories;
use Arab\View;
?>
<?php if ($categories !== []): ?>
    <span class="chips">
        <?php foreach ($categories as $category): ?>
            <a class="chip" dir="auto" href="<?= View::e(View::url('/entries', ['category' => (int) $category['id']])) ?>"><?= View::e(Categories::label($category)) ?></a>
        <?php endforeach; ?>
    </span>
<?php endif; ?>
