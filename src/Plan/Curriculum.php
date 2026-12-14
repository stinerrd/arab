<?php

declare(strict_types=1);

namespace Arab\Plan;

use DateTimeImmutable;

/**
 * Задание на день по учебному плану (plan/phases.md, plan/week.md). Чистый
 * PHP: фаза, учебный день, дата и наличие репетитора — параметрами.
 *
 * Учебный день — номер дня в фазе, считая только дни с отметками
 * (Journal::studyDay): пропущенный день не съедает урок. Фаза 0 расписана
 * по дням (буквы, огласовки, пары звуков), фазы 1–4 — по дням недели
 * (week.md) с темой недели.
 *
 * Пункт задания: code — ключ отметки в plan_done, уникален в пределах дня;
 * kind — manual (отметить руками), practice (минуты упражнений приложения
 * считаются сами), shadowing (слова дня со звуком), letters (буквы с
 * формами).
 */
final class Curriculum
{
    public const PHASES = [
        0 => ['name' => 'Письмо и звуки', 'checkpoint' => 'КТ0', 'months' => '1–2'],
        1 => ['name' => 'Выживание (A1)', 'checkpoint' => 'КТ1', 'months' => '3–8'],
        2 => ['name' => 'Повседневность (A2)', 'checkpoint' => 'КТ2', 'months' => '9–20'],
        3 => ['name' => 'Рассказ (B1−)', 'checkpoint' => 'КТ3', 'months' => '21–32'],
        4 => ['name' => 'Свободный разговор (B1)', 'checkpoint' => 'КТ4', 'months' => '33–44'],
    ];

    /** Учебных дней фазы 0 до контрольной точки. */
    public const PHASE0_DAYS = 48;

    /**
     * Учебных дней фаз 1–4 до контрольной точки: ~22 учебных дня в месяц
     * (6 дней в неделю) × месяцы фазы (README.md). Промежуточная КТ2a — на
     * середине фазы 2.
     */
    public const PHASE_DAYS = [1 => 130, 2 => 260, 3 => 260, 4 => 260];

    public const MIDPOINT = [2 => ['day' => 130, 'name' => 'КТ2a']];

    /** День, с которого в фазе 0 есть упражнения приложения: буквы уже читаются. */
    public const PHASE0_PRACTICE_FROM = 13;

    /** День недели урока с репетитором (ISO: 3 — среда), week.md. */
    public const TUTOR_WEEKDAY = 3;

    private const HARAKAT = [
        ['Огласовки: фатха, кясра, дамма', 'Три кратких гласных a, i, u над и под буквой. Читай слоги ба-би-бу со всеми выученными буквами, вслух.'],
        ['Огласовки: сукун и шадда', 'Сукун — нет гласного, шадда — согласный удвоен. Найди в словаре 5 слов с шаддой и прочитай их вслух, потом проверь кнопкой 🔊.'],
        ['Танвин и та марбута', 'Окончания -an, -in, -un и женское -a. Прочитай 5 слов словаря на та марбута; в левантийском она звучит как -e или -a.'],
        ['Хамза и мадда', 'Хамза на подставках (алиф, вав, йа, отдельно) и алиф с маддой. Прочитай 5 слов с хамзой вслух.'],
    ];

    private const LEVANTINE = [
        ['Шами против MSA: каф', 'В городском левантийском каф чаще звучит как хамза: «алам» вместо «калам». Послушай слова с этой буквой в словаре и в Pimsleur.'],
        ['Шами против MSA: са и заль', 'Са становится т или с, заль — д или з. Выпиши 5 таких слов из словаря в обе формы.'],
        ['Приветствия', 'Мархаба, кифак / кифек, мних, шукран, ахлан. Добавь их в словарь с левантийской формой и скажи вслух 10 раз.'],
        ['Числа 1–10', 'Выучи числа на шами, считай вслух предметы вокруг. Добавь их в словарь категорией «числа».'],
        ['Я и ты', 'Ана, энте, энти, хуве, хийе; «я из Германии», «меня зовут…». Скажи 5 фраз о себе вслух и запиши на телефон.'],
        ['Вопросы', 'Шу, мин, вейн, киф, лейш. Составь и скажи по вопросу с каждым.'],
        ['Повторение фазы', 'Пройди все буквы и пары ещё раз: назови звук, напиши под диктовку из 🔊 своего словаря.'],
    ];

    /** Темы недели по фазам (phases.md). */
    private const TOPICS = [
        1 => ['о себе и семье', 'работа', 'числа и цены', 'время и дни недели', 'еда и кафе', 'магазин', 'где что находится', 'погода', '«не понял, повтори медленнее»'],
        2 => ['распорядок дня', 'город и транспорт', 'путешествие и отель', 'врач и самочувствие', 'телефонный разговор', 'праздники', 'дом', 'покупки посложнее', 'планы на выходные', 'прошлый отпуск'],
        3 => ['случай из жизни', 'мнение и аргумент', 'профессия подробно', 'культура и еда', 'отношения', 'новости простыми словами', 'жалоба и решение проблемы'],
        4 => ['свободный разговор', 'пересказ фильма', 'пересказ новости', 'спор о простом', 'свои интересы: парашют', 'свои интересы: техника', 'свои интересы: путешествия'],
    ];

    /**
     * @return array{focus: string, topic: ?string, checkpointDue: bool, items: list<array{code: string, title: string, details: string, minutes: int, kind: string, letters: list<int>}>}
     */
    public static function day(int $phase, int $studyDay, DateTimeImmutable $date, bool $tutor): array
    {
        $phase = max(0, min(4, $phase));
        $studyDay = max(1, $studyDay);
        $weekday = (int) $date->format('N');
        $lessonDay = $tutor && $weekday === self::TUTOR_WEEKDAY;

        $plan = $phase === 0
            ? self::phase0($studyDay, $lessonDay)
            : self::later($phase, $studyDay, $weekday, $lessonDay, $tutor);

        if (self::isLastSundayOfMonth($date)) {
            $plan['items'][] = self::item('month', 'Конец месяца: монолог и журнал', 'Запиши 2 минуты на тему фазы (на телефон, тема та же, что месяц назад). Сверь число изученных слов с графиком (assessment.md) и заполни строку месяца в journal.md.', 20);
        }

        return $plan;
    }

    /** @return array{focus: string, topic: ?string, checkpointDue: bool, items: list<array<string, mixed>>} */
    private static function phase0(int $day, bool $lessonDay): array
    {
        $items = [];
        $checkpointDue = false;

        if ($day <= 24) {
            $group = intdiv($day - 1, 2);
            $new = $day % 2 === 1;
            $focus = 'Буквы, группа ' . ($group + 1) . ' из ' . count(Letters::GROUPS);
            $items[] = self::item(
                'letters',
                $new ? 'Новые буквы' : 'Повторение букв',
                $new
                    ? 'Посмотри формы каждой буквы в начале, середине и конце слова. Нажми 🔊 и повтори звук вслух 5 раз. Чем отличается от похожих — Alif Baa.'
                    : 'Закрой формы рукой и назови звук каждой буквы; затем вспомни все прошлые группы.',
                10,
                'letters',
                Letters::GROUPS[$group],
            );
            $items[] = self::item('handwriting', 'Пропись', 'По 2 строки на букву во всех формах, проговаривая звук.', 10);
        } elseif ($day <= 32) {
            [$title, $details] = self::HARAKAT[intdiv($day - 25, 2)];
            $focus = $title;
            $items[] = self::item('harakat', $title, $details, 10);
            $items[] = self::item('handwriting', 'Пропись', 'Перепиши с огласовками 5 слов из словаря и прочитай их вслух.', 10);
        } elseif ($day <= 40) {
            $pair = Letters::PAIRS[$day - 33];
            $focus = 'Различение звуков';
            $items[] = self::item('pair', 'Пара звуков дня', 'Нажми 🔊 у обеих букв по очереди, потом найди в словаре по слову с каждой. Запиши себя на телефон и сравни со звуком приложения.', 10, 'letters', $pair);
        } elseif ($day < self::PHASE0_DAYS) {
            [$title, $details] = self::LEVANTINE[$day - 41];
            $focus = $title;
            $items[] = self::item('levantine', $title, $details, 10);
        } else {
            $focus = 'Контрольная точка КТ0';
            $checkpointDue = true;
            $items[] = self::checkpoint('КТ0');
        }

        if ($day >= self::PHASE0_PRACTICE_FROM) {
            $items[] = self::item('practice', 'Упражнения в приложении', 'Практика: «выбери перевод» и «напиши».', 10, 'practice');
        }

        if ($day >= 33) {
            $items[] = self::item('shadowing', 'Повтори за звуком', 'Слушай слово, повтори вслух 3 раза, копируя мелодию и длину гласных.', 5, 'shadowing');
            $items[] = self::item('words', 'Новые слова', 'Добавь 3 слова в словарь: из Pimsleur, Alif Baa или жизни.', 5);
        }

        $items[] = $lessonDay ? self::tutor() : self::pimsleur($day);

        return ['focus' => $focus, 'topic' => null, 'checkpointDue' => $checkpointDue, 'items' => $items];
    }

    /** @return array{focus: string, topic: ?string, checkpointDue: bool, items: list<array<string, mixed>>} */
    private static function later(int $phase, int $day, int $weekday, bool $lessonDay, bool $tutor): array
    {
        $topics = self::TOPICS[$phase];
        $topic = $topics[intdiv($day - 1, 6) % count($topics)];
        $items = [];

        if ($lessonDay) {
            $items[] = self::tutor();
            $items[] = self::item('words', 'Слова урока', 'Фразы из чата урока — в словарь сегодня же, категория «урок» и тема.', 10);
        } else {
            switch ($weekday) {
                case 1:
                    $items[] = self::item('practice', 'Упражнения в приложении', '', 25, 'practice');
                    $items[] = self::item('words', 'Новые слова по теме недели', 'Добавь 5 слов или фраз по теме «' . $topic . '».', 10);
                    break;
                case 2:
                    $items[] = self::item('practice', 'Упражнения в приложении', '', 20, 'practice');
                    $items[] = self::item('shadowing', 'Повтори за звуком', 'Слушай, повтори вслух 3 раза, копируя мелодию.', 10, 'shadowing');
                    break;
                case 3:
                    $items[] = self::item('pimsleur', 'Pimsleur Eastern Arabic', 'Следующий урок: отвечай вслух в паузах, не про себя.', 30);
                    $items[] = self::item('monologue', 'Монолог на телефон', 'Две минуты вслух на тему «' . $topic . '», запиши. Послушай прошлую запись и найди, что сказал лучше.', 5);
                    if (!$tutor) {
                        $items[] = self::item('exchange', 'Носитель вместо репетитора (по желанию)', 'Голосовое сообщение носителю в HelloTalk или Tandem на тему недели; попроси поправить.', 10);
                    }
                    break;
                case 4:
                    $items[] = self::item('practice', 'Упражнения в приложении', '', 25, 'practice');
                    break;
                case 5:
                    $items[] = self::item('practice', 'Упражнения в приложении', '', 20, 'practice');
                    $items[] = self::item('msa', 'Чтение MSA', 'Короткий огласованный текст (Al-Kitaab) вслух.', 10);
                    break;
                case 6:
                    $items[] = self::item('listening', 'Аудирование', 'Эпизод курса или видео носителя на тему «' . $topic . '»; незнакомые слова — в словарь.', 30);
                    break;
                default:
                    $items[] = self::item('practice', 'Упражнения в приложении (по желанию)', 'Воскресенье — отдых или лёгкое повторение.', 15, 'practice');
            }
        }

        $mid = self::MIDPOINT[$phase] ?? null;
        $checkpointDue = $day >= self::PHASE_DAYS[$phase];

        if ($checkpointDue) {
            $items[] = self::checkpoint(self::PHASES[$phase]['checkpoint']);
        } elseif ($mid !== null && $day >= $mid['day'] && $day < $mid['day'] + 6) {
            $items[] = self::checkpoint($mid['name'], false);
        }

        return [
            'focus' => 'Тема недели: ' . $topic,
            'topic' => $topic,
            'checkpointDue' => $checkpointDue,
            'items' => $items,
        ];
    }

    /** @return array<string, mixed> */
    private static function pimsleur(int $day): array
    {
        $lesson = intdiv($day - 1, 2) + 1;
        $half = $day % 2 === 1 ? 'первая' : 'вторая';

        return self::item('pimsleur', 'Pimsleur Eastern Arabic', 'Урок ' . $lesson . ', ' . $half . ' половина: отвечай вслух в паузах, не про себя. Это пока замена репетитору.', 15);
    }

    /** @return array<string, mixed> */
    private static function tutor(): array
    {
        return self::item('tutor', 'Урок с репетитором', 'Разминка, тема фазы, разбор ошибок, повтор (week.md).', 60);
    }

    /** @return array<string, mixed> */
    private static function checkpoint(string $name, bool $final = true): array
    {
        return self::item('checkpoint', 'Контрольная точка ' . $name, $final
            ? 'Пройди по checkpoints.md, результат — в journal.md. Прошёл — «Фаза пройдена» внизу страницы; нет — повторяй слабое место, точку заново через 1–2 недели.'
            : 'Промежуточная: приложение и монолог по checkpoints.md, результат — в journal.md. Фаза идёт дальше в любом случае.', 30);
    }

    /**
     * @param list<int> $letters
     * @return array{code: string, title: string, details: string, minutes: int, kind: string, letters: list<int>}
     */
    private static function item(string $code, string $title, string $details, int $minutes, string $kind = 'manual', array $letters = []): array
    {
        return ['code' => $code, 'title' => $title, 'details' => $details, 'minutes' => $minutes, 'kind' => $kind, 'letters' => $letters];
    }

    private static function isLastSundayOfMonth(DateTimeImmutable $date): bool
    {
        return $date->format('N') === '7' && (int) $date->format('j') + 7 > (int) $date->format('t');
    }
}
