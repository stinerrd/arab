<?php
/**
 * Настройки прогресса изучения (Progress\Settings).
 *
 * @var int $required N — сколько засчитанных дней нужно упражнению
 * @var int $newPerDay сколько новых слов в день
 */
use Arab\Progress\Settings;
use Arab\View;
?>
<div class="page-head">
    <h1><?= View::t('Настройки') ?></h1>
</div>

<form class="form settings-form" method="post" action="/settings">
    <?= View::csrf() ?>
    <label>
        <span><?= View::t('Сколько раз засчитать слово в упражнении') ?></span>
        <input type="number" name="progress_required" min="<?= Settings::REQUIRED_MIN ?>" max="<?= Settings::REQUIRED_MAX ?>" step="1" value="<?= $required ?>" required>
        <span class="hint"><?= View::t('Верный ответ с первой попытки и без подсказки засчитывается не чаще раза в день, ошибка отнимает один. Набрал столько по всем упражнениям — слово изучено.') ?></span>
    </label>
    <label>
        <span><?= View::t('Новых слов в день') ?></span>
        <input type="number" name="new_per_day" min="<?= Settings::NEW_PER_DAY_MIN ?>" max="<?= Settings::NEW_PER_DAY_MAX ?>" step="1" value="<?= $newPerDay ?>" required>
        <span class="hint"><?= View::t('Сколько ещё не встречавшихся слов упражнения подмешивают за день.') ?></span>
    </label>
    <div>
        <button type="submit"><?= View::t('Сохранить') ?></button>
    </div>
</form>
