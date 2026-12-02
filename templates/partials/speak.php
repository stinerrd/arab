<?php
/**
 * Кнопка озвучки. Видна только с JS (класс js на <html>).
 *
 * @var string $text
 * @var string|null $lang BCP 47, по умолчанию литературный арабский
 * @var int|null $recording id записи носителя — играется она, а не синтез
 */
use Arab\View;
?>
<?php $recordingId = $recording ?? null; ?>
<button type="button" class="speak<?= $recordingId !== null ? ' speak-native' : '' ?>" data-speak="<?= View::e($text) ?>" data-lang="<?= View::e($lang ?? 'ar') ?>"<?= $recordingId !== null ? ' data-audio="/audio/recordings/' . (int) $recordingId . '"' : '' ?> aria-label="Озвучить" title="<?= $recordingId !== null ? 'Запись носителя' : 'Озвучить' ?>">🔊</button>
