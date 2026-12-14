<?php

declare(strict_types=1);

namespace Arab\Tests\Plan;

use Arab\Dictionary\Categories;
use Arab\Dictionary\Entries;
use Arab\Dictionary\EntryForm;
use Arab\Plan\Journal;
use Arab\Tests\Support\Database;
use PDO;
use PHPUnit\Framework\TestCase;

/** Отметки и состояние плана на настоящем MySQL. Пользователи 1 (stiner) и 2 (douna) — из миграции 002. */
final class JournalTest extends TestCase
{
    private PDO $pdo;
    private Journal $journal;

    protected function setUp(): void
    {
        $this->pdo = Database::migrated();
        $this->journal = new Journal($this->pdo);
    }

    public function testMarkAndUnmarkAreIdempotent(): void
    {
        $this->journal->mark(1, '2027-01-04', 'letters', true, 100);
        $this->journal->mark(1, '2027-01-04', 'letters', true, 200);
        $this->journal->mark(1, '2027-01-04', 'pimsleur', true, 100);
        $this->journal->mark(2, '2027-01-04', 'words', true, 100);

        self::assertSame(['letters', 'pimsleur'], $this->journal->done(1, '2027-01-04'));

        $this->journal->mark(1, '2027-01-04', 'letters', false, 300);
        $this->journal->mark(1, '2027-01-04', 'letters', false, 300);

        self::assertSame(['pimsleur'], $this->journal->done(1, '2027-01-04'));
        self::assertSame([], $this->journal->done(1, '2027-01-05'));
    }

    public function testStudyDayCountsPastDaysWithMarksSincePhaseStart(): void
    {
        self::assertSame(1, $this->journal->studyDay(1, null, '2027-01-04'));

        foreach (['2027-01-01', '2027-01-04', '2027-01-06', '2027-01-08'] as $day) {
            $this->journal->mark(1, $day, 'letters', true, 0);
        }
        $this->journal->mark(1, '2027-01-06', 'pimsleur', true, 0);
        $this->journal->mark(2, '2027-01-05', 'letters', true, 0);

        self::assertSame(3, $this->journal->studyDay(1, '2027-01-02', '2027-01-08'));
        self::assertSame(4, $this->journal->studyDay(1, '2027-01-02', '2027-01-09'));
        self::assertSame(4, $this->journal->studyDay(1, null, '2027-01-08'));
        self::assertSame(2, $this->journal->activeDays(1, '2027-01-04', '2027-01-07'));
    }

    public function testPracticeMinutesSumsOwnAnswersInRange(): void
    {
        $entry = (new Entries($this->pdo, new Categories($this->pdo)))->create('stiner', EntryForm::fromPost(['kind' => 'word', 'arabic' => 'كتاب', 'translation_ru' => 'книга']), 0);
        $insert = $this->pdo->prepare("INSERT INTO answer (user_id, entry_id, exercise_id, result, duration_ms, answered_at) VALUES (?, {$entry}, 1, 'correct', ?, ?)");
        $insert->execute([1, 90_000, 1000]);
        $insert->execute([1, 50_000, 1500]);
        $insert->execute([1, null, 1600]);
        $insert->execute([1, 600_000, 2000]);
        $insert->execute([2, 600_000, 1200]);

        self::assertSame(2, $this->journal->practiceMinutes(1, 1000, 2000));
        self::assertSame(0, $this->journal->practiceMinutes(1, 0, 1000));
    }

    public function testStateDefaultsAndUpdates(): void
    {
        self::assertSame(['phase' => 0, 'since' => null, 'tutor' => false], $this->journal->state(1));

        $this->journal->setPhase(1, 1, '2027-03-01');
        $this->journal->setTutor(1, true);
        $this->journal->setPhase(1, 9, '2027-04-01');

        self::assertSame(['phase' => 4, 'since' => '2027-04-01', 'tutor' => true], $this->journal->state(1));
        self::assertSame(['phase' => 0, 'since' => null, 'tutor' => false], $this->journal->state(2));
    }
}
