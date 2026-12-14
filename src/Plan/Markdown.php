<?php

declare(strict_types=1);

namespace Arab\Plan;

/**
 * Markdown файлов plan/ в HTML — ровно то подмножество, что там есть:
 * заголовки, абзацы, списки (с продолжением строк), таблицы, блоки кода,
 * `код` и **жирный**. Сырой HTML не пропускается: всё экранируется.
 * Библиотеки нет намеренно — на проде нет vendor/.
 */
final class Markdown
{
    public static function render(string $markdown): string
    {
        $lines = explode("\n", str_replace("\r\n", "\n", $markdown));
        $html = [];
        $count = count($lines);
        $i = 0;

        while ($i < $count) {
            $line = $lines[$i];

            if (trim($line) === '') {
                $i++;
                continue;
            }

            if (str_starts_with($line, '```')) {
                $code = [];
                for ($i++; $i < $count && !str_starts_with($lines[$i], '```'); $i++) {
                    $code[] = $lines[$i];
                }
                $i++;
                $html[] = '<pre><code>' . self::e(implode("\n", $code)) . '</code></pre>';
                continue;
            }

            if (preg_match('/^(#{1,4})\s+(.*)$/', $line, $m) === 1) {
                $level = strlen($m[1]);
                $html[] = "<h{$level}>" . self::inline($m[2]) . "</h{$level}>";
                $i++;
                continue;
            }

            if (str_starts_with(ltrim($line), '|')) {
                $rows = [];
                for (; $i < $count && str_starts_with(ltrim($lines[$i]), '|'); $i++) {
                    $rows[] = $lines[$i];
                }
                $html[] = self::table($rows);
                continue;
            }

            if (preg_match('/^(-|\d+\.)\s/', $line, $m) === 1) {
                $tag = $m[1] === '-' ? 'ul' : 'ol';
                $items = [];
                while ($i < $count && preg_match('/^(-|\d+\.)\s+(.*)$/', $lines[$i], $im) === 1) {
                    $text = $im[2];
                    for ($i++; $i < $count && preg_match('/^\s{2,}\S/', $lines[$i]) === 1; $i++) {
                        $text .= ' ' . trim($lines[$i]);
                    }
                    $items[] = '<li>' . self::inline($text) . '</li>';
                }
                $html[] = "<{$tag}>" . implode('', $items) . "</{$tag}>";
                continue;
            }

            $paragraph = [];
            for (; $i < $count && trim($lines[$i]) !== '' && !self::startsBlock($lines[$i]); $i++) {
                $paragraph[] = trim($lines[$i]);
            }
            $html[] = '<p>' . self::inline(implode(' ', $paragraph)) . '</p>';
        }

        return implode("\n", $html);
    }

    private static function startsBlock(string $line): bool
    {
        return preg_match('/^(#{1,4}\s|```|\s*\||-\s|\d+\.\s)/', $line) === 1;
    }

    /** @param list<string> $rows */
    private static function table(array $rows): string
    {
        $cells = static fn(string $row): array => array_map('trim', explode('|', trim(trim($row), '|')));
        $head = $cells($rows[0]);
        $body = array_slice($rows, isset($rows[1]) && preg_match('/^[\s|:\-]+$/', $rows[1]) === 1 ? 2 : 1);

        $html = '<div class="table-wrap"><table><thead><tr>';
        foreach ($head as $cell) {
            $html .= '<th>' . self::inline($cell) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($body as $row) {
            $html .= '<tr>';
            foreach ($cells($row) as $cell) {
                $html .= '<td>' . self::inline($cell) . '</td>';
            }
            $html .= '</tr>';
        }

        return $html . '</tbody></table></div>';
    }

    /** `код` — как есть; вне кода — **жирный**. */
    private static function inline(string $text): string
    {
        $parts = preg_split('/(`[^`]*`)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        $out = '';

        foreach ($parts as $part) {
            if (strlen($part) >= 2 && $part[0] === '`' && $part[strlen($part) - 1] === '`') {
                $out .= '<code>' . self::e(substr($part, 1, -1)) . '</code>';
                continue;
            }

            $out .= preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', self::e($part)) ?? self::e($part);
        }

        return $out;
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
