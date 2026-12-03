<?php
/**
 * Кнопка озвучки. Видна только с JS (класс js на <html>).
 *
 * @var string $text
 * @var string|null $lang BCP 47, по умолчанию литературный арабский
 * @var int|null $recording id записи носителя — играется она, а не синтез
 * @var string|null $tts ключ кэша синтеза — если записи носителя нет
 * @var bool|null $ttsFailed синтез не прошёл самопроверку (уточняет подсказку)
 * @var bool|null $markMissing красить ли кнопку без звука; по умолчанию да.
 *     Нет — у кнопок не изучаемого языка (StudyLanguage): отсутствие звука
 *     помечается только там, где смотрящему он нужен.
 */
use Arab\I18n;
use Arab\View;
?>
<?php
$recordingId = $recording ?? null;
$audioUrl = $recordingId !== null ? '/audio/recordings/' . (int) $recordingId : (($tts ?? null) !== null ? '/audio/tts/' . $tts : null);
// Нет звукового файла — кнопка красная: читает голос браузера, а он угадывает.
$missing = $audioUrl === null && ($markMissing ?? true);
$class = $recordingId !== null ? ' speak-native' : ($missing ? ' speak-missing' : '');
$title = match (true) {
    $recordingId !== null => I18n::t('Запись носителя'),
    $missing && ($ttsFailed ?? false) => I18n::t('Нет звукового файла: синтез не прошёл проверку — голос браузера'),
    $missing => I18n::t('Нет звукового файла — голос браузера'),
    default => I18n::t('Озвучить'),
};
?>
<button type="button" class="speak<?= $class ?>" data-speak="<?= View::e($text) ?>" data-lang="<?= View::e($lang ?? 'ar') ?>"<?= $audioUrl !== null ? ' data-audio="' . View::e($audioUrl) . '"' : '' ?> aria-label="<?= View::e($title) ?>" title="<?= View::e($title) ?>">🔊</button>
