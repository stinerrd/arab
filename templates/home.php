<?php
/**
 * Главная — сводка по словарю. Части речи — горизонтальные полосы одного
 * цвета с подписью и числом; ширина — классом bar-w-N (шаг 5 %): CSP не
 * пускает style="".
 *
 * @var array{total: int, words: int, phrases: int, partsOfSpeech: array<string, int>, withoutHarakat: int, lastWeek: int, categories: int, uncategorized: int, audio: array{native: int, synthesized: int, missing: int, failed: int}} $stats
 */
use Arab\Dictionary\EntryFilter;
use Arab\Dictionary\Grammar;
use Arab\View;

$barClass = static function (int $value, int $max): string {
    $percent = $max > 0 ? (int) (round($value / $max * 20) * 5) : 0;

    return 'bar-w-' . max($value > 0 ? 5 : 0, $percent);
};
$posLabel = static fn(string $pos): string => $pos === EntryFilter::POS_NONE ? 'не указана' : (Grammar::PARTS_OF_SPEECH[$pos] ?? $pos);
$maxPos = $stats['partsOfSpeech'] === [] ? 0 : max($stats['partsOfSpeech']);
$entries = static fn(int $n): string => View::plural($n, 'запись', 'записи', 'записей');
?>
<div class="page-head">
    <h1>Обзор</h1>
    <a class="button" href="/entries/new">+ Слово</a>
</div>

<?php if ($stats['total'] === 0): ?>
    <p class="empty">Словарь пуст. <a href="/entries/new">Добавь первое слово</a>.</p>
<?php else: ?>
    <div class="tiles">
        <a class="tile" href="/entries">
            <span class="tile-value"><?= $stats['total'] ?></span>
            <span class="tile-label">в словаре</span>
            <span class="tile-note muted"><?= $stats['words'] ?> <?= View::plural($stats['words'], 'слово', 'слова', 'слов') ?>, <?= $stats['phrases'] ?> <?= View::plural($stats['phrases'], 'фраза', 'фразы', 'фраз') ?></span>
        </a>
        <div class="tile">
            <span class="tile-value"><?= $stats['lastWeek'] ?></span>
            <span class="tile-label">новых за 7 дней</span>
        </div>
        <a class="tile" href="/categories">
            <span class="tile-value"><?= $stats['categories'] ?></span>
            <span class="tile-label"><?= View::plural($stats['categories'], 'категория', 'категории', 'категорий') ?></span>
            <?php if ($stats['uncategorized'] > 0): ?>
                <span class="tile-note muted"><?= $stats['uncategorized'] ?> без категории</span>
            <?php endif; ?>
        </a>
    </div>

    <h2>Части речи</h2>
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

    <h2>Звук</h2>
    <ul class="facts">
        <li><strong><?= $stats['audio']['native'] ?></strong> — запись носителя</li>
        <li><strong><?= $stats['audio']['synthesized'] ?></strong> — синтез на сервере</li>
        <li class="<?= $stats['audio']['missing'] > 0 ? 'fact-warn' : '' ?>">
            <?php if ($stats['audio']['missing'] > 0): ?>
                <a href="<?= View::e(View::url('/entries', ['audio' => EntryFilter::AUDIO_NONE])) ?>"><strong><?= $stats['audio']['missing'] ?></strong> — без звукового файла</a>, 🔊 читает голосом браузера<?php if ($stats['audio']['failed'] > 0): ?>; из них <?= $stats['audio']['failed'] ?> не прошли самопроверку синтеза<?php endif; ?>
            <?php else: ?>
                <strong>0</strong> — без звукового файла
            <?php endif; ?>
        </li>
    </ul>

    <?php if ($stats['withoutHarakat'] > 0): ?>
        <p class="hint">Без огласовок: <?= $stats['withoutHarakat'] ?> <?= $entries($stats['withoutHarakat']) ?> — озвучка у них угадывает чтение.</p>
    <?php endif; ?>
<?php endif; ?>
