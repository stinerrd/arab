<?php
/**
 * Главная — сводка по словарю. Части речи — горизонтальные полосы одного
 * цвета с подписью и числом; ширина — классом bar-w-N (шаг 5 %): CSP не
 * пускает style="".
 *
 * @var array{total: int, words: int, phrases: int, partsOfSpeech: array<string, int>, withoutHarakat: int, lastWeek: int, categories: int, uncategorized: int, audio: array{native: int, synthesized: int, missing: int, failed: int}} $stats
 * @var array{learned: int, learning: int, new: int, total: int} $progress прогресс вошедшего (Progress\Answers::summary)
 */
use Arab\Auth;
use Arab\Dictionary\EntryFilter;
use Arab\Dictionary\Grammar;
use Arab\I18n;
use Arab\Progress\Score;
use Arab\View;

$barClass = static function (int $value, int $max): string {
    $percent = $max > 0 ? (int) (round($value / $max * 20) * 5) : 0;

    return 'bar-w-' . max($value > 0 ? 5 : 0, $percent);
};
$posLabel = static fn(string $pos): string => $pos === EntryFilter::POS_NONE ? I18n::t('не указана') : I18n::t(Grammar::PARTS_OF_SPEECH[$pos] ?? $pos);
$maxPos = $stats['partsOfSpeech'] === [] ? 0 : max($stats['partsOfSpeech']);
$entries = static fn(int $n): string => I18n::plural($n, 'запись', 'записи', 'записей');
?>
<div class="page-head">
    <h1><?= View::t('Обзор') ?></h1>
</div>
<p class="signed-in"><?= View::t('Вы вошли как {name}', ['name' => (string) Auth::user()]) ?> · <a href="/logout"><?= View::t('Выйти') ?></a></p>

<?php if ($stats['total'] === 0): ?>
    <p class="empty"><?= View::t('Словарь пуст.') ?> <a href="/entries/new"><?= View::t('Добавь первое слово') ?></a>.</p>
<?php else: ?>
    <div class="tiles">
        <a class="tile" href="/entries">
            <span class="tile-value"><?= $stats['total'] ?></span>
            <span class="tile-label"><?= View::t('в словаре') ?></span>
            <span class="tile-note muted"><?= View::t('{words} {wordsLabel}, {phrases} {phrasesLabel}', ['words' => $stats['words'], 'wordsLabel' => I18n::plural($stats['words'], 'слово', 'слова', 'слов'), 'phrases' => $stats['phrases'], 'phrasesLabel' => I18n::plural($stats['phrases'], 'фраза', 'фразы', 'фраз')]) ?></span>
        </a>
        <div class="tile">
            <span class="tile-value"><?= $stats['lastWeek'] ?></span>
            <span class="tile-label"><?= View::t('новых за 7 дней') ?></span>
        </div>
        <a class="tile" href="/entries/categories">
            <span class="tile-value"><?= $stats['categories'] ?></span>
            <span class="tile-label"><?= View::plural($stats['categories'], 'категория', 'категории', 'категорий') ?></span>
            <?php if ($stats['uncategorized'] > 0): ?>
                <span class="tile-note muted"><?= View::t('{n} без категории', ['n' => $stats['uncategorized']]) ?></span>
            <?php endif; ?>
        </a>
    </div>

    <h2><?= View::t('Прогресс') ?></h2>
    <div class="tiles">
        <a class="tile" href="<?= View::e(View::url('/entries', ['progress' => Score::LEARNED])) ?>">
            <span class="tile-value"><?= $progress['learned'] ?></span>
            <span class="tile-label"><?= View::t('изучено из {total}', ['total' => $progress['total']]) ?></span>
        </a>
        <a class="tile" href="<?= View::e(View::url('/entries', ['progress' => Score::LEARNING])) ?>">
            <span class="tile-value"><?= $progress['learning'] ?></span>
            <span class="tile-label"><?= View::t('в работе') ?></span>
        </a>
        <a class="tile" href="<?= View::e(View::url('/entries', ['progress' => Score::NEW])) ?>">
            <span class="tile-value"><?= $progress['new'] ?></span>
            <span class="tile-label"><?= View::t('ещё не встречались') ?></span>
        </a>
    </div>

    <h2><?= View::t('Части речи') ?></h2>
    <ul class="bars">
        <?php foreach ($stats['partsOfSpeech'] as $pos => $count): ?>
            <li>
                <a class="bar-row" href="<?= View::e(View::url('/entries', ['pos' => $pos])) ?>" title="<?= View::e($posLabel($pos) . ': ' . $count . ' ' . $entries($count)) ?>">
                    <span class="bar-label<?= $pos === EntryFilter::POS_NONE ? ' muted' : '' ?>"><?= View::e($posLabel($pos)) ?></span>
                    <span class="bar-track"><span class="bar <?= $barClass($count, $maxPos) ?><?= $pos === EntryFilter::POS_NONE ? ' bar-muted' : '' ?>"></span></span>
                    <span class="bar-value"><?= $count ?></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <h2><?= View::t('Звук') ?></h2>
    <ul class="facts">
        <li><strong><?= $stats['audio']['native'] ?></strong> — <?= View::t('запись носителя') ?></li>
        <li><strong><?= $stats['audio']['synthesized'] ?></strong> — <?= View::t('синтез на сервере') ?></li>
        <li class="<?= $stats['audio']['missing'] > 0 ? 'fact-warn' : '' ?>">
            <?php if ($stats['audio']['missing'] > 0): ?>
                <a href="<?= View::e(View::url('/entries', ['audio' => EntryFilter::AUDIO_NONE])) ?>"><strong><?= $stats['audio']['missing'] ?></strong> — <?= View::t('без звукового файла') ?></a>, <?= View::t('🔊 читает голосом браузера') ?><?php if ($stats['audio']['failed'] > 0): ?>; <?= View::t('из них {n} не прошли самопроверку синтеза', ['n' => $stats['audio']['failed']]) ?><?php endif; ?>
            <?php else: ?>
                <strong>0</strong> — <?= View::t('без звукового файла') ?>
            <?php endif; ?>
        </li>
    </ul>

    <?php if ($stats['withoutHarakat'] > 0): ?>
        <p class="hint"><?= View::t('Без огласовок: {n} {label} — озвучка у них угадывает чтение.', ['n' => $stats['withoutHarakat'], 'label' => $entries($stats['withoutHarakat'])]) ?></p>
    <?php endif; ?>
<?php endif; ?>
