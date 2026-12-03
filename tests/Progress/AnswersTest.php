<?php

declare(strict_types=1);

namespace Arab\Tests\Progress;

use Arab\Dictionary\Categories;
use Arab\Dictionary\Entries;
use Arab\Dictionary\EntryFilter;
use Arab\Dictionary\EntryForm;
use Arab\Practice\Exercises;
use Arab\Progress\Answers;
use Arab\Progress\Day;
use Arab\Progress\Score;
use Arab\Progress\Settings;
use Arab\Tests\Support\Database;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;
use PHPUnit\Framework\TestCase;

/** Журнал ответов и прогресс на настоящем MySQL. Пользователи 1 (stiner) и 2 (douna) — из миграции 002. */
final class AnswersTest extends TestCase
{
    private const CHOICE = 1;
    private const TYPING = 2;

    private PDO $pdo;
    private Entries $entries;
    private Answers $answers;

    protected function setUp(): void
    {
        $this->pdo = Database::migrated();
        $this->entries = new Entries($this->pdo, new Categories($this->pdo));
        $this->answers = new Answers($this->pdo, Day::zone());
    }

    private static function berlin(string $time): int
    {
        return (new DateTimeImmutable($time, new DateTimeZone('Europe/Berlin')))->getTimestamp();
    }

    private function add(string $arabic, string $ru, string $kind = 'word'): int
    {
        return $this->entries->create('stiner', EntryForm::fromPost(['kind' => $kind, 'arabic' => $arabic, 'translation_ru' => $ru]), 1000);
    }

    private function rows(string $sql): int
    {
        return (int) $this->pdo->query($sql)->fetchColumn();
    }

    /** @return array<string, mixed> */
    private function progress(int $user, int $entry, int $exercise): array
    {
        $st = $this->pdo->prepare('SELECT * FROM word_progress WHERE user_id = ? AND entry_id = ? AND exercise_id = ?');
        $st->execute([$user, $entry, $exercise]);

        return $st->fetch() ?: [];
    }

    public function testRecordWritesOneAnswerAndUpdatesProgress(): void
    {
        $book = $this->add('كِتَاب', 'книга');
        $pen = $this->add('قَلَم', 'ручка');

        $this->answers->record(1, $book, self::CHOICE, 'wrong', $pen, 4200, self::berlin('2026-12-02 10:00'), 5);

        self::assertSame(1, $this->rows('SELECT COUNT(*) FROM answer'));
        $answer = $this->pdo->query('SELECT * FROM answer')->fetch();
        self::assertSame(['wrong', $pen, 4200], [$answer['result'], $answer['chosen_entry_id'], $answer['duration_ms']]);
        self::assertSame(0, $this->progress(1, $book, self::CHOICE)['counted']);
        self::assertSame(1, $this->progress(1, $book, self::CHOICE)['wrong']);

        $this->answers->record(1, $book, self::CHOICE, 'correct', null, 999_999_999, self::berlin('2026-12-03 10:00'), 5);
        $this->answers->record(1, $book, self::CHOICE, 'correct', null, null, self::berlin('2026-12-03 18:00'), 5);
        $this->answers->record(1, $book, self::CHOICE, 'hinted', null, null, self::berlin('2026-12-04 10:00'), 5);

        self::assertSame(4, $this->rows('SELECT COUNT(*) FROM answer'));
        self::assertSame(Answers::MAX_DURATION_MS, $this->rows('SELECT MAX(duration_ms) FROM answer'));
        $row = $this->progress(1, $book, self::CHOICE);
        self::assertSame([1, 2, 1], [$row['counted'], $row['correct'], $row['wrong']]);
        self::assertSame(self::berlin('2026-12-03 10:00'), $row['last_counted_at']);
        self::assertSame(self::berlin('2026-12-04 10:00'), $row['last_answered_at']);
        self::assertSame([], $this->progress(2, $book, self::CHOICE), 'у другого пользователя своё');
    }

    public function testFailedRecordLeavesNothing(): void
    {
        $book = $this->add('كِتَاب', 'книга');

        try {
            $this->answers->record(1, $book, 999, 'correct', null, null, 1000, 5);
            self::fail('несуществующее упражнение');
        } catch (\PDOException) {
        }

        self::assertSame(0, $this->rows('SELECT COUNT(*) FROM answer'));
        self::assertSame(0, $this->rows('SELECT COUNT(*) FROM word_progress'));
    }

    public function testStatusFilterMatchesScore(): void
    {
        $learned = $this->add('كِتَاب', 'книга');
        $half = $this->add('قَلَم', 'ручка');
        $phrase = $this->add('مَرْحَبًا بِكَ', 'добро пожаловать', 'phrase');
        $fresh = $this->add('بَيْت', 'дом');
        $wrongOnly = $this->add('بَاب', 'дверь');

        foreach ([1, 2] as $day) {
            $at = self::berlin("2026-12-0{$day} 10:00");
            $this->answers->record(1, $learned, self::CHOICE, 'correct', null, null, $at, 2);
            $this->answers->record(1, $learned, self::TYPING, 'correct', null, null, $at, 2);
            $this->answers->record(1, $half, self::CHOICE, 'correct', null, null, $at, 2);
            $this->answers->record(1, $phrase, self::CHOICE, 'correct', null, null, $at, 2);
        }
        $this->answers->record(1, $wrongOnly, self::TYPING, 'wrong', null, null, self::berlin('2026-12-02 11:00'), 2);

        $catalog = Exercises::catalog($this->pdo);
        $ids = static fn(array $r): array => array_map('intval', array_column($r['items'], 'id'));
        $filter = static fn(string $s): EntryFilter => EntryFilter::fromQuery(['progress' => $s]);

        $expected = [Score::LEARNED => [$learned, $phrase], Score::LEARNING => [$half, $wrongOnly], Score::NEW => [$fresh]];
        foreach ($expected as $status => $entries) {
            $sql = Answers::statusSql($status, 1, $catalog, 2, null, 'ar');
            self::assertEqualsCanonicalizing($entries, $ids($this->entries->search($filter($status), $sql)), $status);
        }

        // То же по чистой формуле.
        $counted = $this->answers->counted(1, [$learned, $half, $phrase, $fresh, $wrongOnly]);
        $answered = $this->answers->firstAnswered(1);
        foreach ($expected as $status => $entries) {
            foreach ($entries as $id) {
                $kind = $id === $phrase ? 'phrase' : 'word';
                $fraction = Score::fraction(Score::applicable($catalog, $kind, false), $counted[$id] ?? [], 2);
                self::assertSame($status, Score::status($fraction, isset($answered[$id])), "entry {$id}");
            }
        }

        self::assertSame(['learned' => 2, 'learning' => 2, 'new' => 1, 'total' => 5], $this->answers->summary(1, $catalog, 2, null, 'ar'));
        self::assertSame(['learned' => 0, 'learning' => 0, 'new' => 5, 'total' => 5], $this->answers->summary(2, $catalog, 2, null, 'ar'));
        self::assertSame(['learned' => 0, 'learning' => 4, 'new' => 1, 'total' => 5], $this->answers->summary(1, $catalog, 3, null, 'ar'), 'N больше — уже не изучены');
    }

    public function testLearnedNeedsEveryApplicableExercise(): void
    {
        $word = $this->add('كِتَاب', 'книга');
        $this->answers->record(1, $word, self::CHOICE, 'correct', null, null, 1000, 1);
        $catalog = Exercises::catalog($this->pdo);

        self::assertSame(0, $this->answers->summary(1, $catalog, 1, null, 'ar')['learned'], 'письмо ещё не сделано');

        $this->pdo->exec('UPDATE exercise SET counts_to_progress = 0 WHERE id = ' . self::TYPING);
        self::assertSame(1, $this->answers->summary(1, Exercises::catalog($this->pdo), 1, null, 'ar')['learned']);
    }

    public function testFirstAnsweredAndConfusions(): void
    {
        $book = $this->add('كِتَاب', 'книга');
        $pen = $this->add('قَلَم', 'ручка');
        $door = $this->add('بَاب', 'дверь');

        $this->answers->record(1, $book, self::CHOICE, 'wrong', $door, null, 2000, 5);
        $this->answers->record(1, $book, self::CHOICE, 'wrong', $pen, null, 3000, 5);
        $this->answers->record(1, $book, self::CHOICE, 'wrong', $pen, null, 4000, 5);
        $this->answers->record(1, $pen, self::TYPING, 'correct', null, null, 5000, 5);
        $this->answers->record(2, $door, self::CHOICE, 'wrong', $book, null, 6000, 5);

        $this->answers->record(1, $pen, self::CHOICE, 'hinted', $door, null, 7000, 5);

        self::assertSame([$book => 2000, $pen => 5000], $this->answers->firstAnswered(1));
        self::assertSame([$book => [$pen, $door]], $this->answers->confusions(1, self::CHOICE), 'hinted — не путаница');
        self::assertSame([], $this->answers->confusions(1, self::TYPING));
    }

    public function testAnswersBeforeResetAreAboutTheOldWord(): void
    {
        $book = $this->add('كتاب', 'книга');
        $pen = $this->add('قَلَم', 'ручка');
        $door = $this->add('بَاب', 'дверь');
        $this->answers->record(1, $book, self::CHOICE, 'wrong', $pen, null, 1000, 5);
        $this->answers->record(1, $door, self::CHOICE, 'wrong', $pen, null, 1000, 5);
        $this->answers->record(1, $book, self::CHOICE, 'wrong', $door, null, 1000, 5);
        $catalog = Exercises::catalog($this->pdo);

        $this->entries->update('stiner', $book, EntryForm::fromPost(['kind' => 'word', 'arabic' => 'كتاب', 'translation_ru' => 'тетрадь']), 2000);
        $this->entries->update('stiner', $pen, EntryForm::fromPost(['kind' => 'word', 'arabic' => 'قَلَم', 'translation_ru' => 'карандаш']), 2000);

        self::assertSame([$door => 1000], $this->answers->firstAnswered(1), 'исправленное слово снова новое');
        self::assertSame([], $this->answers->confusions(1, self::CHOICE), 'путаница со старым значением — ни у загаданного, ни у выбранного');
        self::assertSame(['learned' => 0, 'learning' => 1, 'new' => 2, 'total' => 3], $this->answers->summary(1, $catalog, 5, null, 'ar'));
        self::assertSame(2000, $this->rows("SELECT progress_reset_at FROM entry WHERE id = {$book}"));

        $this->answers->record(1, $book, self::CHOICE, 'wrong', $door, null, 2000, 5);
        self::assertSame([$book => [$door]], $this->answers->confusions(1, self::CHOICE), 'ответ в секунду правки — уже о новом слове');
        self::assertArrayHasKey($book, $this->answers->firstAnswered(1));
    }

    public function testRecordWorksOverAnExistingProgressRow(): void
    {
        $book = $this->add('كِتَاب', 'книга');
        $this->answers->record(1, $book, self::CHOICE, 'correct', null, null, self::berlin('2026-12-01 10:00'), 5);
        $this->answers->record(1, $book, self::CHOICE, 'correct', null, null, self::berlin('2026-12-02 10:00'), 5);

        self::assertSame(1, $this->rows('SELECT COUNT(*) FROM word_progress'));
        self::assertSame(2, $this->progress(1, $book, self::CHOICE)['counted']);
    }

    public function testEditResetsProgressOnlyWhenTheWordChanges(): void
    {
        $book = $this->add('كتاب', 'книга');
        $this->answers->record(1, $book, self::CHOICE, 'correct', null, null, 1000, 5);
        $this->answers->record(2, $book, self::CHOICE, 'correct', null, null, 1000, 5);
        $save = fn(string $arabic, string $ru) => $this->entries->update('stiner', $book, EntryForm::fromPost(['kind' => 'word', 'arabic' => $arabic, 'translation_ru' => $ru]), 2000);

        $save('كِتَاب', 'Книга');
        self::assertSame(2, $this->rows('SELECT COUNT(*) FROM word_progress'), 'огласовки и регистр — прогресс остаётся');

        $save('كِتَاب', 'тетрадь');
        self::assertSame(0, $this->rows('SELECT COUNT(*) FROM word_progress'), 'другой перевод — с нуля у всех');
        self::assertSame(2, $this->rows('SELECT COUNT(*) FROM answer'), 'журнал остаётся');

        $this->answers->record(1, $book, self::CHOICE, 'correct', null, null, 3000, 5);
        $save('كُتُب', 'тетрадь');
        self::assertSame(0, $this->rows('SELECT COUNT(*) FROM word_progress'), 'другая форма без огласовок');
    }

    public function testSettingsDefaultsAndBounds(): void
    {
        self::assertSame(5, Settings::required($this->pdo, 1));
        self::assertSame(10, Settings::newPerDay($this->pdo, 1));

        Settings::save($this->pdo, 1, 3, 20);
        self::assertSame(3, Settings::required($this->pdo, 1));
        self::assertSame(20, Settings::newPerDay($this->pdo, 1));
        self::assertSame(5, Settings::required($this->pdo, 2), 'у каждого свои');

        foreach ([[0, 10], [21, 10], [5, 0], [5, 101]] as [$required, $new]) {
            try {
                Settings::save($this->pdo, 1, $required, $new);
                self::fail("{$required}, {$new} — вне пределов");
            } catch (DomainException) {
            }
        }
        self::assertSame(3, Settings::required($this->pdo, 1));
    }

    public function testCatalogSkipsExercisesWithoutClass(): void
    {
        $this->pdo->exec("INSERT INTO exercise (code, name_ru, name_ar, sort_order) VALUES ('listening', 'на слух', 'اِسْتِمَاع', 30)");

        self::assertSame(['choice', 'typing'], array_column(Exercises::catalog($this->pdo), 'code'));
    }
}
