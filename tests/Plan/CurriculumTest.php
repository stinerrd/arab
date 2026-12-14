<?php

declare(strict_types=1);

namespace Arab\Tests\Plan;

use Arab\Plan\Curriculum;
use Arab\Plan\Letters;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class CurriculumTest extends TestCase
{
    private static function date(string $ymd): DateTimeImmutable
    {
        return new DateTimeImmutable($ymd, new DateTimeZone('Europe/Berlin'));
    }

    /** @return list<string> */
    private static function codes(array $plan): array
    {
        return array_column($plan['items'], 'code');
    }

    public function testFirstDayTeachesFirstLetterGroupWithoutPractice(): void
    {
        $plan = Curriculum::day(0, 1, self::date('2027-01-04'), false);

        self::assertSame(Letters::GROUPS[0], $plan['items'][0]['letters']);
        self::assertSame('letters', $plan['items'][0]['kind']);
        self::assertNotContains('practice', self::codes($plan));
        self::assertContains('pimsleur', self::codes($plan));
    }

    public function testEachGroupGetsNewDayThenReviewDay(): void
    {
        foreach (Letters::GROUPS as $g => $letters) {
            $new = Curriculum::day(0, 2 * $g + 1, self::date('2027-01-04'), false)['items'][0];
            $review = Curriculum::day(0, 2 * $g + 2, self::date('2027-01-04'), false)['items'][0];

            self::assertSame($letters, $new['letters']);
            self::assertSame($letters, $review['letters']);
            self::assertNotSame($new['title'], $review['title']);
        }
    }

    public function testPracticeStartsOnceLettersAreReadable(): void
    {
        self::assertNotContains('practice', self::codes(Curriculum::day(0, Curriculum::PHASE0_PRACTICE_FROM - 1, self::date('2027-01-04'), false)));
        self::assertContains('practice', self::codes(Curriculum::day(0, Curriculum::PHASE0_PRACTICE_FROM, self::date('2027-01-04'), false)));
    }

    public function testPairDaysShowBothLetters(): void
    {
        $plan = Curriculum::day(0, 33, self::date('2027-01-04'), false);

        self::assertSame(Letters::PAIRS[0], $plan['items'][0]['letters']);
        self::assertContains('shadowing', self::codes($plan));
    }

    public function testCheckpointFromLastPhaseZeroDayOn(): void
    {
        self::assertFalse(Curriculum::day(0, Curriculum::PHASE0_DAYS - 1, self::date('2027-01-04'), false)['checkpointDue']);

        foreach ([Curriculum::PHASE0_DAYS, Curriculum::PHASE0_DAYS + 10] as $day) {
            $plan = Curriculum::day(0, $day, self::date('2027-01-04'), false);
            self::assertTrue($plan['checkpointDue']);
            self::assertContains('checkpoint', self::codes($plan));
        }
    }

    public function testTutorReplacesAudioCourseOnlyOnLessonWeekday(): void
    {
        $wednesday = self::date('2027-01-06');
        $thursday = self::date('2027-01-07');

        self::assertContains('tutor', self::codes(Curriculum::day(0, 5, $wednesday, true)));
        self::assertNotContains('pimsleur', self::codes(Curriculum::day(0, 5, $wednesday, true)));
        self::assertContains('pimsleur', self::codes(Curriculum::day(0, 5, $wednesday, false)));
        self::assertContains('pimsleur', self::codes(Curriculum::day(0, 5, $thursday, true)));
    }

    public function testWithoutTutorWednesdayHasSpeakingAlternatives(): void
    {
        $codes = self::codes(Curriculum::day(1, 3, self::date('2027-01-06'), false));

        self::assertSame(['pimsleur', 'monologue', 'exchange'], $codes);
        self::assertSame(['tutor', 'words'], self::codes(Curriculum::day(1, 3, self::date('2027-01-06'), true)));
    }

    public function testTopicChangesEverySixStudyDays(): void
    {
        $monday = self::date('2027-01-04');

        self::assertSame(Curriculum::day(1, 1, $monday, false)['topic'], Curriculum::day(1, 6, $monday, false)['topic']);
        self::assertNotSame(Curriculum::day(1, 6, $monday, false)['topic'], Curriculum::day(1, 7, $monday, false)['topic']);
    }

    public function testLaterPhaseCheckpointAndMidpoint(): void
    {
        $monday = self::date('2027-01-04');

        self::assertTrue(Curriculum::day(1, Curriculum::PHASE_DAYS[1], $monday, false)['checkpointDue']);
        self::assertFalse(Curriculum::day(1, Curriculum::PHASE_DAYS[1] - 1, $monday, false)['checkpointDue']);

        $mid = Curriculum::day(2, Curriculum::MIDPOINT[2]['day'], $monday, false);
        self::assertFalse($mid['checkpointDue']);
        self::assertContains('checkpoint', self::codes($mid));
        self::assertNotContains('checkpoint', self::codes(Curriculum::day(2, Curriculum::MIDPOINT[2]['day'] + 6, $monday, false)));
    }

    public function testMonthEndOnlyOnLastSunday(): void
    {
        self::assertContains('month', self::codes(Curriculum::day(1, 5, self::date('2027-01-31'), false)));
        self::assertNotContains('month', self::codes(Curriculum::day(1, 5, self::date('2027-01-24'), false)));
        self::assertContains('month', self::codes(Curriculum::day(0, 5, self::date('2027-02-28'), false)));
    }

    public function testCodesAreUniqueAndShortEveryDay(): void
    {
        $date = self::date('2027-01-04');
        for ($i = 0; $i < 14; $i++, $date = $date->modify('+1 day')) {
            foreach ([0, 1, 2, 3, 4] as $phase) {
                foreach ([1, 13, 30, 33, 45, 48, 130, 300] as $day) {
                    foreach ([false, true] as $tutor) {
                        $codes = self::codes(Curriculum::day($phase, $day, $date, $tutor));
                        self::assertSame($codes, array_unique($codes));
                        self::assertNotSame([], $codes);
                        foreach ($codes as $code) {
                            self::assertMatchesRegularExpression('/^[a-z]{1,40}$/', $code);
                        }
                    }
                }
            }
        }
    }

    public function testTextsHaveNoArabicCharacters(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Plan/Curriculum.php');

        self::assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $source);
    }
}
