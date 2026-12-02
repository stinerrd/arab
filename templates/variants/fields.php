<?php
/**
 * @var string $action
 * @var array<string, mixed>|null $variant
 * @var list<array<string, mixed>> $dialects
 * @var string $submit
 */
use Arab\View;
?>
<form class="form" method="post" action="<?= View::e($action) ?>">
    <?= View::csrf() ?>
    <label>
        Диалект
        <select name="dialect_id" required>
            <?php foreach ($dialects as $dialect): ?>
                <option value="<?= (int) $dialect['id'] ?>" <?= $variant !== null && (int) $variant['dialect_id'] === (int) $dialect['id'] ? 'selected' : '' ?>><?= View::e($dialect['name_ru']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>
        Как пишется
        <input class="ar-input" type="text" name="arabic" lang="ar" dir="rtl" required maxlength="300" value="<?= View::e($variant['arabic'] ?? '') ?>">
    </label>
    <label>
        Транслитерация
        <input type="text" name="transliteration" maxlength="300" value="<?= View::e($variant['transliteration'] ?? '') ?>">
    </label>
    <label>
        Заметка
        <input type="text" name="note" maxlength="2000" value="<?= View::e($variant['note'] ?? '') ?>">
    </label>
    <button type="submit"><?= View::e($submit) ?></button>
</form>
