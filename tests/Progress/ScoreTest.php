<?php

declare(strict_types=1);

namespace Arab\Tests\Progress;

use Arab\Progress\Score;
use PHPUnit\Framework\TestCase;

final class ScoreTest extends TestCase
{
    private static function exercise(int $id, string $code, string $appliesTo = 'any', int $weight = 1, array $extra = []): array
    {
        return $extra + [
            'id' => $id, 'code' => $code, 'name_ru' => $code, 'name_ar' => $code, 'applies_to' => $appliesTo,
            'needs_audio' => 0, 'weight' => $weight, 'counts_to_progress' => 1, 'active' => 1,
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function seed(): array
    {
        return [self::exercise(1, 'choice'), self::exercise(2, 'typing', 'word')];
    }

    public function testTwoExercisesAreHalvesOfAWord(): void
    {
        $applicable = Score::applicable(self::seed(), 'word', false);

        self::assertSame(['choice', 'typing'], array_column($applicable, 'code'));
        self::assertSame(0.5, Score::fraction($applicable, [1 => 5], 5));
        self::assertSame(0.3, Score::fraction($applicable, [1 => 3], 5));
        self::assertSame(1.0, Score::fraction($applicable, [1 => 5, 2 => 7], 5));
    }

    public function testPhraseIsLearnedByChoiceAlone(): void
    {
        $applicable = Score::applicable(self::seed(), 'phrase', false);

        self::assertSame(['choice'], array_column($applicable, 'code'));
        self::assertSame(1.0, Score::fraction($applicable, [1 => 5], 5));
        self::assertSame(Score::LEARNED, Score::status(Score::fraction($applicable, [1 => 5], 5), true));
    }

    public function testWeightSetsTheShare(): void
    {
        $exercises = [self::exercise(1, 'choice', 'any', 1), self::exercise(2, 'typing', 'word', 3)];
        $applicable = Score::applicable($exercises, 'word', false);

        self::assertSame(0.25, Score::fraction($applicable, [1 => 5], 5));
        self::assertSame(0.75, Score::fraction($applicable, [2 => 5], 5));
    }

    public function testNComesFromTheCaller(): void
    {
        $applicable = Score::applicable(self::seed(), 'word', false);

        self::assertSame(1.0, Score::fraction($applicable, [1 => 2, 2 => 2], 2));
        self::assertSame(0.2, Score::fraction($applicable, [1 => 2, 2 => 2], 10));
    }

    public function testInactiveNonCountingAndAudioOnlyExercisesAreSkipped(): void
    {
        $exercises = [
            ...self::seed(),
            self::exercise(3, 'listening', 'any', 1, ['needs_audio' => 1]),
            self::exercise(4, 'warmup', 'any', 1, ['counts_to_progress' => 0]),
            self::exercise(5, 'old', 'any', 1, ['active' => 0]),
        ];

        self::assertSame(['choice', 'typing'], array_column(Score::applicable($exercises, 'word', false), 'code'));
        self::assertSame(['choice', 'typing', 'listening'], array_column(Score::applicable($exercises, 'word', true), 'code'));
    }

    public function testNewExerciseLowersLearned(): void
    {
        $counted = [1 => 5, 2 => 5, 3 => 5];
        $three = [...self::seed(), self::exercise(3, 'assemble')];
        $four = [...$three, self::exercise(4, 'listening')];

        self::assertSame(1.0, Score::fraction(Score::applicable($three, 'word', false), $counted, 5));
        self::assertSame(0.75, Score::fraction(Score::applicable($four, 'word', false), $counted, 5));
    }

    public function testNoApplicableExerciseIsZero(): void
    {
        self::assertSame(0.0, Score::fraction([], [], 5));
    }

    public function testStatus(): void
    {
        self::assertSame(Score::NEW, Score::status(0.0, false));
        self::assertSame(Score::LEARNING, Score::status(0.0, true));
        self::assertSame(Score::LEARNING, Score::status(0.99, true));
        self::assertSame(Score::LEARNED, Score::status(1.0, true));
    }

    public function testSegmentsCapCountedAtN(): void
    {
        $segments = Score::segments(Score::applicable(self::seed(), 'word', false), [1 => 9, 2 => 1], 5);

        self::assertSame([5, 1], array_column($segments, 'counted'));
        self::assertSame([1.0, 0.2], array_column($segments, 'share'));
    }
}
