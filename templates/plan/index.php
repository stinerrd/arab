<?php
/**
 * Учебный план: задание на сегодня с отметками, неделя, фаза, файлы плана.
 *
 * @var int $phase
 * @var bool $tutor
 * @var int $studyDay
 * @var array{focus: string, topic: ?string, checkpointDue: bool, items: list<array{code: string, title: string, details: string, minutes: int, kind: string, letters: list<int>}>} $plan
 * @var array<string, int> $done отмеченные сегодня коды
 * @var int $minutesToday
 * @var int $minutesWeek
 * @var int $daysWeek
 * @var list<array{arabic: string, translation_ru: string, transliteration: ?string, recording: ?int, tts: ?string}> $shadowing
 * @var array<string, string> $docs
 */
use Arab\Plan\Curriculum;
use Arab\Plan\Letters;
use Arab\View;

$formLabels = ['isolated' => View::t('отдельно'), 'initial' => View::t('в начале'), 'medial' => View::t('в середине'), 'final' => View::t('в конце')];
$total = array_sum(array_column($plan['items'], 'minutes'));
?>
<div class="page-head">
    <h1><?= View::t('План') ?></h1>
</div>

<p class="plan-phase">
    <strong dir="auto"><?= View::t('Фаза {n} из 4: {name}', ['n' => $phase, 'name' => Curriculum::PHASES[$phase]['name']]) ?></strong>
    · <?= View::t('учебный день {day}', ['day' => $studyDay]) ?>
    · <?= View::t('контрольная точка: {name}', ['name' => Curriculum::PHASES[$phase]['checkpoint']]) ?>
</p>
<p class="muted"><?= View::t('За 7 дней: {minutes} мин упражнений, дней с отметками: {days}', ['minutes' => $minutesWeek, 'days' => $daysWeek]) ?></p>

<section class="plan-today">
    <h2><?= View::t('Задание на сегодня') ?> <span class="muted">· ~<?= View::t('{minutes} мин', ['minutes' => $total]) ?></span></h2>
    <p class="plan-focus" dir="auto"><?= View::e($plan['focus']) ?></p>

    <ol class="plan-items">
        <?php foreach ($plan['items'] as $item): ?>
            <?php
            $auto = $item['kind'] === 'practice' && $minutesToday >= $item['minutes'];
            $isDone = $auto || isset($done[$item['code']]);
            ?>
            <li id="task-<?= View::e($item['code']) ?>" class="plan-item<?= $isDone ? ' plan-item-done' : '' ?>">
                <div class="plan-item-head">
                    <strong dir="auto"><?= View::e($item['title']) ?></strong>
                    <span class="muted"><?= View::t('{minutes} мин', ['minutes' => $item['minutes']]) ?></span>
                </div>
                <?php if ($item['details'] !== ''): ?>
                    <p dir="auto"><?= View::e($item['details']) ?></p>
                <?php endif; ?>

                <?php if ($item['kind'] === 'letters'): ?>
                    <div class="plan-letters">
                        <?php foreach ($item['letters'] as $letter): ?>
                            <div class="plan-letter">
                                <div class="plan-letter-main" lang="ar"><?= View::e(mb_chr($letter)) ?> <?php View::partial('partials/speak', ['text' => mb_chr($letter), 'lang' => null, 'markMissing' => false]); ?></div>
                                <dl class="plan-forms">
                                    <?php foreach (Letters::forms($letter) as $form => $text): ?>
                                        <div><dt><?= $formLabels[$form] ?></dt><dd lang="ar" dir="rtl"><?= View::e($text) ?></dd></div>
                                    <?php endforeach; ?>
                                </dl>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php elseif ($item['kind'] === 'shadowing'): ?>
                    <?php if ($shadowing === []): ?>
                        <p class="empty"><?= View::t('Словарь пуст.') ?></p>
                    <?php else: ?>
                        <ul class="plan-shadowing">
                            <?php foreach ($shadowing as $word): ?>
                                <li>
                                    <span class="ar" lang="ar" dir="rtl"><?= View::e($word['arabic']) ?></span>
                                    <?php View::partial('partials/speak', ['text' => $word['arabic'], 'lang' => null, 'recording' => $word['recording'], 'tts' => $word['tts']]); ?>
                                    <span class="muted" dir="auto"><?= View::e($word['transliteration'] ?? '') ?></span>
                                    <span dir="auto"><?= View::e($word['translation_ru']) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                <?php elseif ($item['kind'] === 'practice'): ?>
                    <p>
                        <?= View::t('Упражнения сегодня: {done} из {target} мин', ['done' => $minutesToday, 'target' => $item['minutes']]) ?>
                        · <a href="/practice"><?= View::t('Практика') ?></a>
                    </p>
                <?php endif; ?>

                <?php if (!$auto): ?>
                    <form method="post" action="/plan/done" class="plan-mark">
                        <?= View::csrf() ?>
                        <input type="hidden" name="code" value="<?= View::e($item['code']) ?>">
                        <input type="hidden" name="done" value="<?= $isDone ? '0' : '1' ?>">
                        <button type="submit" class="button-small<?= $isDone ? ' button-secondary' : '' ?>"><?= $isDone ? View::t('Снять отметку') : View::t('Сделано') ?></button>
                    </form>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
</section>

<section class="plan-settings">
    <h2><?= View::t('Репетитор') ?></h2>
    <p><?= $tutor ? View::t('Есть: по средам вместо аудиокурса — урок.') : View::t('Пока нет: вместо урока — Pimsleur, повторение за звуком и запись себя на телефон.') ?></p>
    <form method="post" action="/plan/tutor">
        <?= View::csrf() ?>
        <input type="hidden" name="tutor" value="<?= $tutor ? '0' : '1' ?>">
        <button type="submit" class="button-secondary"><?= $tutor ? View::t('Репетитора больше нет') : View::t('Репетитор появился') ?></button>
    </form>

    <h2><?= View::t('Фаза') ?></h2>
    <p class="muted"><?= View::t('Переходи дальше, только когда контрольная точка пройдена по всем трём частям.') ?></p>
    <div class="plan-phase-buttons">
        <?php if ($phase < 4): ?>
            <form method="post" action="/plan/phase">
                <?= View::csrf() ?>
                <input type="hidden" name="to" value="next">
                <button type="submit"<?= $plan['checkpointDue'] ? '' : ' class="button-secondary"' ?>><?= View::t('Фаза пройдена — дальше') ?></button>
            </form>
        <?php endif; ?>
        <?php if ($phase > 0): ?>
            <form method="post" action="/plan/phase">
                <?= View::csrf() ?>
                <input type="hidden" name="to" value="prev">
                <button type="submit" class="button-secondary"><?= View::t('Назад к прошлой фазе') ?></button>
            </form>
        <?php endif; ?>
    </div>
</section>

<section>
    <h2><?= View::t('Файлы плана') ?></h2>
    <ul class="plan-docs">
        <?php foreach ($docs as $name => $docTitle): ?>
            <li><a href="/plan/<?= View::e($name) ?>" dir="auto"><?= View::e($docTitle) ?></a></li>
        <?php endforeach; ?>
    </ul>
</section>
