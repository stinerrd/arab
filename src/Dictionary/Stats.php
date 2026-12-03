<?php

declare(strict_types=1);

namespace Arab\Dictionary;

use Arab\ArabicText;
use PDO;

/**
 * Сводка по словарю для главной: сколько записей, по типам и частям речи,
 * со звуком и без, без огласовок, за последнюю неделю.
 */
final class Stats
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly ?string $ttsModel = null,
    ) {
    }

    /**
     * @return array{
     *     total: int, words: int, phrases: int,
     *     partsOfSpeech: array<string, int>,
     *     withoutHarakat: int, lastWeek: int, categories: int, uncategorized: int,
     *     audio: array{native: int, synthesized: int, missing: int, failed: int}
     * }
     *     partsOfSpeech — ключи Grammar::PARTS_OF_SPEECH и EntryFilter::POS_NONE,
     *     по убыванию; только непустые.
     */
    public function summary(string $owner, int $now): array
    {
        $st = $this->pdo->prepare('SELECT kind, part_of_speech, arabic, created_at FROM entry WHERE owner = ?');
        $st->execute([$owner]);

        $result = [
            'total' => 0, 'words' => 0, 'phrases' => 0, 'partsOfSpeech' => [],
            'withoutHarakat' => 0, 'lastWeek' => 0, 'categories' => 0, 'uncategorized' => 0,
            'audio' => ['native' => 0, 'synthesized' => 0, 'missing' => 0, 'failed' => 0],
        ];

        foreach ($st->fetchAll() as $row) {
            $result['total']++;
            $result[$row['kind'] === 'phrase' ? 'phrases' : 'words']++;
            $pos = $row['part_of_speech'] ?? EntryFilter::POS_NONE;
            $result['partsOfSpeech'][$pos] = ($result['partsOfSpeech'][$pos] ?? 0) + 1;
            $result['withoutHarakat'] += ArabicText::hasHarakat($row['arabic']) ? 0 : 1;
            $result['lastWeek'] += (int) $row['created_at'] >= $now - 7 * 86400 ? 1 : 0;
        }
        // По убыванию; при равенстве — в порядке Grammar, «не указана» — последней.
        $order = array_flip([...array_keys(Grammar::PARTS_OF_SPEECH), EntryFilter::POS_NONE]);
        $counts = $result['partsOfSpeech'];
        uksort($result['partsOfSpeech'], static fn(string $a, string $b): int => [$counts[$b], $order[$a] ?? 99] <=> [$counts[$a], $order[$b] ?? 99]);

        $result['categories'] = $this->count('SELECT COUNT(*) FROM category WHERE owner = ?', [$owner]);
        $result['uncategorized'] = $this->count(
            'SELECT COUNT(*) FROM entry e WHERE e.owner = ? AND NOT EXISTS (SELECT 1 FROM entry_category ec WHERE ec.entry_id = e.id)',
            [$owner],
        );

        $result['audio']['native'] = $this->count(
            "SELECT COUNT(*) FROM entry e WHERE e.owner = ? AND EXISTS (SELECT 1 FROM recording r WHERE r.entry_id = e.id AND r.target = 'arabic')",
            [$owner],
        );
        [$missingSql, $missingParams] = Entries::withoutAudioSql($this->ttsModel);
        $result['audio']['missing'] = $this->count("SELECT COUNT(*) FROM entry e WHERE e.owner = ? AND {$missingSql}", [$owner, ...$missingParams]);
        $result['audio']['synthesized'] = $result['total'] - $result['audio']['native'] - $result['audio']['missing'];
        $result['audio']['failed'] = $this->count(
            "SELECT COUNT(*) FROM entry e WHERE e.owner = ? AND {$missingSql}
               AND EXISTS (SELECT 1 FROM tts_failure f WHERE f.text = e.arabic)",
            [$owner, ...$missingParams],
        );

        return $result;
    }

    /** @param list<mixed> $params */
    private function count(string $sql, array $params): int
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);

        return (int) $st->fetchColumn();
    }
}
