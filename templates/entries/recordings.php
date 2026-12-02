<?php
/**
 * Записи носителей на странице слова: список с ▶ и форма загрузки. Запись
 * с микрофона добавляет app.js в ту же форму.
 *
 * @var array<string, mixed> $entry
 * @var array<string, list<array<string, mixed>>> $recordings
 * @var list<string> $sources
 */
use Arab\Audio\Recordings;
use Arab\View;

$targets = ['arabic' => 'Слово: ' . $entry['arabic']];
if ($entry['plural'] !== null) {
    $targets['plural'] = 'Мн. число: ' . $entry['plural'];
}
foreach ($entry['variants'] as $variant) {
    $targets['variant:' . (int) $variant['id']] = $variant['dialect_name'] . ': ' . $variant['arabic'];
}
?>
<section class="recordings" id="recordings">
    <h2>Произношение</h2>

    <?php if ($recordings === []): ?>
        <p class="muted">Записей носителей пока нет — кнопка 🔊 говорит синтезированным голосом.</p>
    <?php endif; ?>

    <?php foreach ($targets as $key => $label): ?>
        <?php if (!isset($recordings[$key])) { continue; } ?>
        <h3 lang="ar" dir="auto"><?= View::e($label) ?></h3>
        <ul class="recording-list">
            <?php foreach ($recordings[$key] as $recording): ?>
                <li>
                    <audio controls preload="none" src="/audio/recordings/<?= (int) $recording['id'] ?>"></audio>
                    <span>
                        <?= View::e($recording['source'] ?? 'без подписи') ?>
                        <?php if ($recording['duration_ms'] !== null): ?><span class="muted"><?= number_format($recording['duration_ms'] / 1000, 1, ',', '') ?> с</span><?php endif; ?>
                        <?php if ($recording['note'] !== null): ?><span class="muted">— <?= View::e($recording['note']) ?></span><?php endif; ?>
                    </span>
                    <form method="post" action="/recordings/<?= (int) $recording['id'] ?>/delete" data-confirm="Удалить запись<?= $recording['source'] !== null ? ' «' . View::e($recording['source']) . '»' : '' ?>?">
                        <?= View::csrf() ?>
                        <button type="submit" class="link-button">удалить</button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endforeach; ?>

    <details class="recording-add">
        <summary>Добавить запись</summary>
        <form class="form" method="post" action="/entries/<?= (int) $entry['id'] ?>/recordings" enctype="multipart/form-data" data-recorder>
            <?= View::csrf() ?>
            <label>
                Что звучит
                <select name="target">
                    <?php foreach ($targets as $key => $label): ?>
                        <option value="<?= View::e($key) ?>"><?= View::e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="recording-file">
                Файл (mp3, m4a, ogg, wav, webm — до <?= Recordings::MAX_UPLOAD_BYTES >> 20 ?> МБ, до минуты)
                <input type="file" name="audio" accept="audio/*,.m4a,.mp3,.ogg,.opus,.wav,.webm">
            </label>
            <label>
                Кто говорит
                <input type="text" name="source" maxlength="200" list="recording-sources" placeholder="учитель Ахмед, Forvo: …, сам" autocomplete="off">
                <datalist id="recording-sources">
                    <?php foreach ($sources as $source): ?>
                        <option value="<?= View::e($source) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
            </label>
            <label>
                Заметка
                <input type="text" name="note" maxlength="1000" autocomplete="off">
            </label>
            <button type="submit">Загрузить</button>
        </form>
    </details>
</section>
