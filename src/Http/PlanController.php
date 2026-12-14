<?php

declare(strict_types=1);

namespace Arab\Http;

use Arab\Audio\TtsCache;
use Arab\Auth;
use Arab\Plan\Curriculum;
use Arab\Plan\Journal;
use Arab\Plan\Markdown;
use Arab\Progress\Day;
use Arab\Session;
use Arab\View;
use DateTimeImmutable;
use PDO;

/**
 * Учебный план владельца (plan/): задание на день, отметки, файлы плана.
 * Только для группы Authelia GROUP — остальным страницы нет (404, не 403:
 * о ней незачем знать).
 */
final class PlanController extends Controller
{
    public const GROUP = 'admins';

    private const DIR = __DIR__ . '/../../plan';

    public static function visible(): bool
    {
        return Auth::inGroup(self::GROUP);
    }

    public function index(): void
    {
        $this->guard();

        $journal = new Journal($this->pdo);
        $now = time();
        $today = (new DateTimeImmutable('@' . $now))->setTimezone(Day::zone());
        $todayStr = $today->format('Y-m-d');
        $dayStart = $today->setTime(0, 0);
        $state = $journal->state($this->userId);
        $studyDay = $journal->studyDay($this->userId, $state['since'], $todayStr);
        $plan = Curriculum::day($state['phase'], $studyDay, $today, $state['tutor']);

        $kinds = array_column($plan['items'], 'kind');

        View::page('plan/index', 'План', [
            'phase' => $state['phase'],
            'tutor' => $state['tutor'],
            'studyDay' => $studyDay,
            'plan' => $plan,
            'done' => array_flip($journal->done($this->userId, $todayStr)),
            'minutesToday' => $journal->practiceMinutes($this->userId, $dayStart->getTimestamp(), $dayStart->modify('+1 day')->getTimestamp()),
            'minutesWeek' => $journal->practiceMinutes($this->userId, $dayStart->modify('-6 days')->getTimestamp(), $dayStart->modify('+1 day')->getTimestamp()),
            'daysWeek' => $journal->activeDays($this->userId, $dayStart->modify('-6 days')->format('Y-m-d'), $dayStart->modify('+1 day')->format('Y-m-d')),
            'shadowing' => in_array('shadowing', $kinds, true) ? $this->shadowingWords($todayStr) : [],
            'docs' => self::docs(),
        ]);
    }

    /** Отметить пункт задания сегодняшнего дня сделанным или снять отметку. */
    public function mark(): void
    {
        $this->guard();

        $code = (string) $this->postString('code');
        if (preg_match('/^[a-z]{1,40}$/', $code) === 1) {
            $today = (new DateTimeImmutable('now', Day::zone()))->format('Y-m-d');
            (new Journal($this->pdo))->mark($this->userId, $today, $code, $this->postString('done') === '1', time());
        }

        View::redirect('/plan#task-' . $code);
    }

    /** Фаза пройдена (дальше) или назад — с учебного дня 1. */
    public function phase(): void
    {
        $this->guard();

        $journal = new Journal($this->pdo);
        $phase = $journal->state($this->userId)['phase'] + ($this->postString('to') === 'prev' ? -1 : 1);
        if ($phase >= 0 && $phase <= 4) {
            $journal->setPhase($this->userId, $phase, (new DateTimeImmutable('now', Day::zone()))->format('Y-m-d'));
            Session::flash('Фаза плана переключена.');
        }

        View::redirect('/plan');
    }

    public function tutor(): void
    {
        $this->guard();

        (new Journal($this->pdo))->setTutor($this->userId, $this->postString('tutor') === '1');
        View::redirect('/plan');
    }

    /** Файл плана, plan/<name>.md — только из списка docs(). */
    public function doc(string $name): void
    {
        $this->guard();

        $docs = self::docs();
        if (!isset($docs[$name])) {
            View::error(404, 'Такой страницы нет.');
        }

        View::page('plan/doc', 'План', [
            'name' => $name,
            'docs' => $docs,
            'docTitle' => $docs[$name],
            'html' => Markdown::render((string) file_get_contents(self::DIR . '/' . $name . '.md')),
        ]);
    }

    private function guard(): void
    {
        if (!self::visible()) {
            View::error(404, 'Такой страницы нет.');
        }
    }

    /**
     * Файлы plan/*.md: имя => заголовок первой строки «# …». README — первым.
     *
     * @return array<string, string>
     */
    private static function docs(): array
    {
        $docs = [];
        foreach (glob(self::DIR . '/*.md') ?: [] as $file) {
            $name = basename($file, '.md');
            if (preg_match('/^[A-Za-z]+$/', $name) !== 1) {
                continue;
            }
            $first = strtok((string) file_get_contents($file), "\n");
            $docs[$name] = is_string($first) && str_starts_with($first, '# ') ? substr($first, 2) : $name;
        }
        uksort($docs, static fn(string $a, string $b): int => [$a !== 'README', $a] <=> [$b !== 'README', $b]);

        return $docs;
    }

    /**
     * Пять слов дня для повторения за звуком: одни и те же весь день,
     * завтра другие. Звук — как у 🔊 словаря: запись носителя, иначе синтез.
     *
     * @return list<array{arabic: string, translation_ru: string, transliteration: ?string, recording: ?int, tts: ?string}>
     */
    private function shadowingWords(string $today): array
    {
        $st = $this->pdo->prepare(
            "SELECT id, arabic, translation_ru, transliteration FROM entry
              WHERE kind = 'word' ORDER BY CRC32(CONCAT(id, '|', ?)) LIMIT 5"
        );
        $st->execute([$today]);
        $entries = $st->fetchAll(PDO::FETCH_ASSOC);

        $recordings = $this->recordings()->firstForEntries(array_map(static fn(array $e): int => (int) $e['id'], $entries));
        $tts = $this->tts()->cached(array_map(static fn(array $e): array => [(string) $e['arabic'], null, TtsCache::AR], $entries));

        return array_map(static fn(array $e): array => [
            'arabic' => (string) $e['arabic'],
            'translation_ru' => (string) $e['translation_ru'],
            'transliteration' => $e['transliteration'] === null ? null : (string) $e['transliteration'],
            'recording' => $recordings[(int) $e['id']] ?? null,
            'tts' => $tts[TtsCache::ref((string) $e['arabic'], null, TtsCache::AR)] ?? null,
        ], $entries);
    }
}
