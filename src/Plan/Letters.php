<?php

declare(strict_types=1);

namespace Arab\Plan;

/**
 * Буквы для фазы 0 плана: группы по похожему начертанию и звуку, в порядке
 * изучения. Буквы — кодами (правило проекта про арабский в коде).
 */
final class Letters
{
    /** Соединяется с обеих сторон. */
    public const DUAL = 'dual';
    /** Только с предыдущей буквой (ا د ذ ر ز و ة). */
    public const RIGHT = 'right';
    /** Ни с какой (хамза). */
    public const NONE = 'none';

    private const ZWJ = 0x200D;

    /** @var list<list<int>> */
    public const GROUPS = [
        [0x0627, 0x0628, 0x062A, 0x062B],
        [0x0646, 0x064A],
        [0x062C, 0x062D, 0x062E],
        [0x062F, 0x0630, 0x0631, 0x0632],
        [0x0633, 0x0634],
        [0x0635, 0x0636],
        [0x0637, 0x0638],
        [0x0639, 0x063A],
        [0x0641, 0x0642],
        [0x0643, 0x0644, 0x0645],
        [0x0647, 0x0648],
        [0x0629, 0x0649, 0x0621],
    ];

    /** Пары, которые русское ухо путает: по одной на день различения. */
    public const PAIRS = [
        [0x062D, 0x0647],
        [0x0639, 0x0621],
        [0x0633, 0x0635],
        [0x062A, 0x0637],
        [0x0643, 0x0642],
        [0x062F, 0x0636],
        [0x0630, 0x0638],
        [0x062E, 0x063A],
    ];

    private const RIGHT_JOINING = [0x0627, 0x062F, 0x0630, 0x0631, 0x0632, 0x0648, 0x0629, 0x0649];

    public static function joining(int $letter): string
    {
        return match (true) {
            $letter === 0x0621 => self::NONE,
            in_array($letter, self::RIGHT_JOINING, true) => self::RIGHT,
            default => self::DUAL,
        };
    }

    /**
     * Формы буквы: отдельно, в начале, в середине, в конце. Соседство
     * изображает ZWJ — шрифт рисует ту форму, которая была бы в слове.
     * Буква, не соединяющаяся со следующей, в начале и середине пишется
     * как отдельная и в конце — как конечная.
     *
     * @return array<string, string> isolated|initial|medial|final => текст
     */
    public static function forms(int $letter): array
    {
        $l = mb_chr($letter);
        $j = mb_chr(self::ZWJ);

        return match (self::joining($letter)) {
            self::DUAL => ['isolated' => $l, 'initial' => $l . $j, 'medial' => $j . $l . $j, 'final' => $j . $l],
            self::RIGHT => ['isolated' => $l, 'final' => $j . $l],
            default => ['isolated' => $l],
        };
    }
}
