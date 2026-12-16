<?php
/**
 * @var Arab\Dictionary\EntryForm $form
 * @var int|null $id
 * @var list<array<string, mixed>> $duplicates
 * @var list<array<string, mixed>> $categories
 * @var bool $suggestEnabled
 * @var list<array<string, mixed>> $suggestedVariants
 * @var list<array<string, mixed>> $dialects
 * @var int|null $entriesLeft сколько новых записей ещё можно сегодня; null — без лимита
 */
use Arab\ArabicText;
use Arab\Dictionary\Categories;
use Arab\Dictionary\Grammar;
use Arab\Text;
use Arab\View;

$v = $form->values;
$errors = $form->errors;
$selected = array_flip($form->categoryIds);
$grammarOpen = $v['root'] !== null || $v['plural'] !== null || $v['part_of_speech'] !== null || $v['gender'] !== null
    || isset($errors['root']) || isset($errors['plural']);

$dialectNames = array_column($dialects, 'name_ru', 'id');

$error = static function (string $field) use ($errors): string {
    return isset($errors[$field]) ? '<span class="field-error">' . View::t($errors[$field]) . '</span>' : '';
};
?>
<h1><?= $id === null ? View::t('Новое слово') : View::t('Правка') ?></h1>

<?php if ($entriesLeft !== null && $entriesLeft > 0): ?>
    <p class="hint"><?= View::t('Сегодня можно добавить ещё: {n}', ['n' => $entriesLeft]) ?></p>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <p class="flash flash-error" role="alert"><?= View::t('Не сохранено — проверь отмеченные поля.') ?></p>
<?php endif; ?>

<form class="form entry-form" method="post" action="<?= $id === null ? '/entries' : '/entries/' . (int) $id ?>">
    <?= View::csrf() ?>

    <?php if ($duplicates !== []): ?>
        <div class="duplicates" role="alert">
            <p><?= View::t('Похожая запись уже есть — то же написание без огласовок:') ?></p>
            <ul>
                <?php foreach ($duplicates as $dup): ?>
                    <li><a href="/entries/<?= (int) $dup['id'] ?>" target="_blank"><span class="ar-inline" lang="ar" dir="rtl"><?= View::e($dup['arabic']) ?></span> — <span dir="auto"><?= View::e($dup['translation_ru']) ?></span></a></li>
                <?php endforeach; ?>
            </ul>
            <label class="check">
                <input type="checkbox" name="confirm_duplicate" value="1" required>
                <?= View::t('Это другое слово (омограф) — сохранить всё равно') ?>
            </label>
        </div>
    <?php endif; ?>

    <fieldset class="kind">
        <legend class="sr-only"><?= View::t('Тип') ?></legend>
        <?php foreach (Grammar::KINDS as $kind => $label): ?>
            <label class="check">
                <input type="radio" name="kind" value="<?= View::e($kind) ?>" <?= $v['kind'] === $kind ? 'checked' : '' ?>>
                <?= View::t($label) ?>
            </label>
        <?php endforeach; ?>
    </fieldset>

    <label>
        <?= View::t('По-арабски') ?>
        <span class="with-speak">
            <input class="ar-input ar-input-big" id="arabic" type="text" name="arabic" lang="ar" dir="rtl" required maxlength="300"
                   value="<?= View::e($v['arabic']) ?>" <?= $id === null ? 'autofocus' : '' ?> autocomplete="off">
            <button type="button" class="speak" data-speak-from="#arabic" data-lang="ar" aria-label="<?= View::t('Послушать') ?>" title="<?= View::t('Послушать') ?>">🔊</button>
        </span>
        <?= $error('arabic') ?>
        <span class="hint"><?= View::t('С огласовками (харакат) — так озвучка прочитает верно. Без них тоже сохранится.') ?></span>
    </label>

    <label>
        <?= View::t('Перевод') ?>
        <input type="text" name="translation_ru" lang="ru" dir="auto" required maxlength="500" value="<?= View::e($v['translation_ru']) ?>" autocomplete="off">
        <?= $error('translation_ru') ?>
    </label>

    <?php if ($suggestEnabled): ?>
        <div class="suggest" data-suggest-url="/api/suggest">
            <div class="suggest-row">
                <button type="button" class="button-secondary" data-suggest>✨ <?= View::t('Заполнить') ?></button>
                <span class="hint"><?= View::t('По арабскому слову, а если его нет — по переводу. Заполняются только пустые поля, огласовки добавляются.') ?></span>
            </div>
            <div class="suggest-status" role="status" hidden></div>
            <fieldset class="suggest-variants" <?= $suggestedVariants === [] ? 'hidden' : '' ?>>
                <legend><?= View::t('Диалекты из подсказки — сохранятся вместе со словом') ?></legend>
                <div class="suggest-variant-list">
                    <?php foreach ($suggestedVariants as $variant): ?>
                        <label class="check">
                            <input type="checkbox" name="suggested_variants[]" checked
                                   value="<?= View::e(json_encode($variant, JSON_UNESCAPED_UNICODE)) ?>">
                            <span>
                                <?= View::t($dialectNames[(int) ($variant['dialect_id'] ?? 0)] ?? '?') ?>:
                                <span class="ar-inline" lang="ar" dir="rtl"><?= View::e($variant['arabic']) ?></span>
                                <?php if (is_string($variant['transliteration'] ?? null)): ?>(<?= View::e($variant['transliteration']) ?>)<?php endif; ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
        </div>
    <?php endif; ?>

    <label>
        <?= View::t('Транслитерация') ?>
        <input type="text" name="transliteration" maxlength="300" value="<?= View::e($v['transliteration']) ?>" autocomplete="off">
        <?= $error('transliteration') ?>
    </label>

    <label>
        <?= View::t('Транскрипция русского') ?>
        <input type="text" name="transliteration_ru" lang="ru-Latn" dir="ltr" maxlength="300" value="<?= View::e($v['transliteration_ru']) ?>"
               placeholder="yábloko" autocomplete="off">
        <?= $error('transliteration_ru') ?>
        <span class="hint"><?= View::t('Латиницей, с ударением: яблоко → yábloko.') ?></span>
    </label>

    <fieldset class="category-picker" data-category-picker>
        <legend><?= View::t('Категории') ?></legend>
        <div class="category-options">
            <?php foreach ($categories as $category): ?>
                <label class="check category-option" data-search="<?= View::e(trim(Text::key($category['name_ru']) . ' ' . ArabicText::plain($category['name_ar']))) ?>">
                    <input type="checkbox" name="categories[]" value="<?= (int) $category['id'] ?>" <?= isset($selected[(int) $category['id']]) ? 'checked' : '' ?>>
                    <span dir="auto"><?= View::e(Categories::label($category)) ?></span>
                </label>
            <?php endforeach; ?>
        </div>
        <label class="new-categories">
            <?= View::t('Новые категории') ?>
            <input type="text" name="new_categories[]" maxlength="500" value="<?= View::e(implode(', ', $form->newCategories)) ?>"
                   placeholder="<?= View::t('через запятую; два языка — через «/»: оружие / سلاح') ?>" autocomplete="off">
        </label>
        <?= $error('categories') ?>
    </fieldset>

    <details class="grammar-fields" <?= $grammarOpen ? 'open' : '' ?>>
        <summary><?= View::t('Грамматика') ?></summary>
        <label>
            <?= View::t('Корень') ?>
            <input class="ar-input" type="text" name="root" lang="ar" dir="rtl" maxlength="30" value="<?= View::e($v['root'] === null ? '' : implode(' ', mb_str_split($v['root']))) ?>" placeholder="ك ت ب" autocomplete="off">
            <?= $error('root') ?>
        </label>
        <label>
            <?= View::t('Множественное число') ?>
            <input class="ar-input" type="text" name="plural" lang="ar" dir="rtl" maxlength="300" value="<?= View::e($v['plural']) ?>" placeholder="<?= View::t('несколько форм — через «،»') ?>" autocomplete="off">
            <?= $error('plural') ?>
        </label>
        <label>
            <?= View::t('Часть речи') ?>
            <select name="part_of_speech">
                <option value="">—</option>
                <?php foreach (Grammar::PARTS_OF_SPEECH as $key => $label): ?>
                    <option value="<?= View::e($key) ?>" <?= $v['part_of_speech'] === $key ? 'selected' : '' ?>><?= View::t($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            <?= View::t('Род') ?>
            <select name="gender">
                <option value="">—</option>
                <?php foreach (Grammar::GENDERS as $key => $label): ?>
                    <option value="<?= View::e($key) ?>" <?= $v['gender'] === $key ? 'selected' : '' ?>><?= View::t($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </details>

    <details <?= $v['translation_de'] !== null || $v['note'] !== null || isset($errors['translation_de']) || isset($errors['note']) ? 'open' : '' ?>>
        <summary><?= View::t('Ещё') ?></summary>
        <label>
            <?= View::t('Перевод на немецкий') ?>
            <input type="text" name="translation_de" lang="de" maxlength="500" value="<?= View::e($v['translation_de']) ?>" autocomplete="off">
            <?= $error('translation_de') ?>
        </label>
        <label>
            <?= View::t('Заметка') ?>
            <textarea name="note" rows="3" maxlength="4000"><?= View::e($v['note']) ?></textarea>
            <?= $error('note') ?>
        </label>
    </details>

    <div class="actions">
        <button type="submit"><?= View::t('Сохранить') ?></button>
        <?php if ($id === null): ?>
            <button type="submit" name="next" value="new" class="button-secondary"><?= View::t('Сохранить и добавить ещё') ?></button>
        <?php endif; ?>
        <a href="<?= $id === null ? '/entries' : '/entries/' . (int) $id ?>"><?= View::t('Отмена') ?></a>
    </div>
</form>
