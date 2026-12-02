<?php
/**
 * Кнопка озвучки. Видна только с JS (класс js на <html>).
 *
 * @var string $text
 * @var string|null $lang BCP 47, по умолчанию литературный арабский
 * @var int|null $recording id записи носителя — играется она, а не синтез
 * @var string|null $tts ключ кэша синтеза — если записи носителя нет
 * @var bool|null $ttsFailed синтез не прошёл самопроверку — звучит голос браузера
 */
use Arab\View;
?>
<?php
$recordingId = $recording ?? null;
$audioUrl = $recordingId !== null ? '/audio/recordings/' . (int) $recordingId : (($tts ?? null) !== null ? '/audio/tts/' . $tts : null);
$fallback = $audioUrl === null && ($ttsFailed ?? false);
$class = $recordingId !== null ? ' speak-native' : ($fallback ? ' speak-fallback' : '');
$title = $recordingId !== null ? 'Запись носителя' : ($fallback ? 'Синтез не прошёл проверку — голос браузера' : 'Озвучить');
?>
<button type="button" class="speak<?= $class ?>" data-speak="<?= View::e($text) ?>" data-lang="<?= View::e($lang ?? 'ar') ?>"<?= $audioUrl !== null ? ' data-audio="' . View::e($audioUrl) . '"' : '' ?> aria-label="<?= View::e($title) ?>" title="<?= View::e($title) ?>">🔊</button>
