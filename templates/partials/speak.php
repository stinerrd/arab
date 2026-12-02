<?php
/**
 * Кнопка озвучки. Видна только с JS (класс js на <html>).
 *
 * @var string $text
 * @var string|null $lang BCP 47, по умолчанию литературный арабский
 * @var int|null $recording id записи носителя — играется она, а не синтез
 * @var string|null $tts ключ кэша синтеза — если записи носителя нет
 */
use Arab\View;
?>
<?php
$recordingId = $recording ?? null;
$audioUrl = $recordingId !== null ? '/audio/recordings/' . (int) $recordingId : (($tts ?? null) !== null ? '/audio/tts/' . $tts : null);
?>
<button type="button" class="speak<?= $recordingId !== null ? ' speak-native' : '' ?>" data-speak="<?= View::e($text) ?>" data-lang="<?= View::e($lang ?? 'ar') ?>"<?= $audioUrl !== null ? ' data-audio="' . View::e($audioUrl) . '"' : '' ?> aria-label="Озвучить" title="<?= $recordingId !== null ? 'Запись носителя' : 'Озвучить' ?>">🔊</button>
