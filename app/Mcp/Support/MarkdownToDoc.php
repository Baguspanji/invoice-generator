<?php

namespace App\Mcp\Support;

/**
 * Mengubah Markdown (heading, paragraf, list, task list, blockquote, tabel, garis pemisah, blok kode, inline marks) menjadi JSON Tiptap.
 */
class MarkdownToDoc
{
    /**
     * @return array<string, mixed>
     */
    public static function convert(string $markdown): array
    {
        $blocks = [];
        $lines = preg_split('/\R/', $markdown) ?: [];
        $paragraph = [];
        $list = null;
        $blockquote = [];
        $table = [];
        $code = null;

        $flushParagraph = function () use (&$blocks, &$paragraph): void {
            if ($paragraph !== []) {
                $blocks[] = [
                    'type' => 'paragraph',
                    'content' => self::parseInline(implode(' ', $paragraph)),
                ];
                $paragraph = [];
            }
        };

        $flushList = function () use (&$blocks, &$list): void {
            if ($list !== null) {
                $blocks[] = $list;
                $list = null;
            }
        };

        $flushBlockquote = function () use (&$blocks, &$blockquote): void {
            if ($blockquote !== []) {
                $blocks[] = [
                    'type' => 'blockquote',
                    'content' => [[
                        'type' => 'paragraph',
                        'content' => self::parseInline(implode(' ', $blockquote)),
                    ]],
                ];
                $blockquote = [];
            }
        };

        $flushTable = function () use (&$blocks, &$table): void {
            if ($table === []) {
                return;
            }

            $node = self::buildTable($table);
            $table = [];

            if ($node !== null) {
                $blocks[] = $node;
            }
        };

        $flushAll = function () use ($flushParagraph, $flushList, $flushBlockquote, $flushTable): void {
            $flushParagraph();
            $flushList();
            $flushBlockquote();
            $flushTable();
        };

        foreach ($lines as $line) {
            if ($code !== null) {
                if (str_starts_with(trim($line), '```')) {
                    $blocks[] = [
                        'type' => 'codeBlock',
                        'attrs' => ['language' => $code['language']],
                        'content' => $code['lines'] === [] ? [] : [['type' => 'text', 'text' => implode("\n", $code['lines'])]],
                    ];
                    $code = null;
                } else {
                    $code['lines'][] = $line;
                }

                continue;
            }

            $trimmed = trim($line);

            if (preg_match('/^```([\w-]*)/', $trimmed, $match)) {
                $flushAll();
                $code = ['language' => $match[1] !== '' ? strtolower($match[1]) : null, 'lines' => []];

                continue;
            }

            if ($trimmed === '') {
                $flushAll();

                continue;
            }

            if (preg_match('/^(?:---+|\*\*\*+|___+)$/', $trimmed)) {
                $flushAll();
                $blocks[] = ['type' => 'horizontalRule'];

                continue;
            }

            if (preg_match('/^(#{1,6})\s+(.+)$/', $trimmed, $match)) {
                $flushAll();
                $blocks[] = [
                    'type' => 'heading',
                    'attrs' => ['level' => strlen($match[1])],
                    'content' => self::parseInline(trim($match[2])),
                ];

                continue;
            }

            if (self::isTableRow($trimmed)) {
                $flushParagraph();
                $flushList();
                $flushBlockquote();
                foreach (self::extractTableRows($trimmed) as $rowCells) {
                    $table[] = $rowCells;
                }

                continue;
            }

            $flushTable();

            if (preg_match('/^>\s?(.*)$/', $trimmed, $match)) {
                $flushParagraph();
                $flushList();
                $blockquote[] = trim($match[1]);

                continue;
            }

            $flushBlockquote();

            if (preg_match('/^\s*[-*]\s+\[([ xX])\]\s+(.+)$/', $line, $match)) {
                $flushParagraph();

                if ($list !== null && $list['type'] !== 'taskList') {
                    $flushList();
                }

                $list ??= ['type' => 'taskList', 'content' => []];
                $list['content'][] = [
                    'type' => 'taskItem',
                    'attrs' => ['checked' => strtolower($match[1]) === 'x'],
                    'content' => [[
                        'type' => 'paragraph',
                        'content' => self::parseInline(trim($match[2])),
                    ]],
                ];

                continue;
            }

            if (preg_match('/^\s*(?:([-*])|(\d+)\.)\s+(.+)$/', $line, $match)) {
                $flushParagraph();
                $type = $match[1] !== '' ? 'bulletList' : 'orderedList';

                if ($list !== null && $list['type'] !== $type) {
                    $flushList();
                }

                $list ??= ['type' => $type, 'content' => []];
                $list['content'][] = [
                    'type' => 'listItem',
                    'content' => [[
                        'type' => 'paragraph',
                        'content' => self::parseInline(trim($match[3])),
                    ]],
                ];

                continue;
            }

            $flushList();
            $paragraph[] = $trimmed;
        }

        if ($code !== null) {
            $blocks[] = [
                'type' => 'codeBlock',
                'attrs' => ['language' => $code['language']],
                'content' => $code['lines'] === [] ? [] : [['type' => 'text', 'text' => implode("\n", $code['lines'])]],
            ];
        }

        $flushAll();

        return ['type' => 'doc', 'content' => $blocks];
    }

    private static function isTableRow(string $trimmed): bool
    {
        return str_starts_with($trimmed, '|') && str_ends_with($trimmed, '|') && substr_count($trimmed, '|') >= 2;
    }

    /**
     * Memecah baris tabel Markdown (termasuk tabel yang tergabung dalam 1 baris dengan `| |`) menjadi daftar baris sel.
     *
     * @return list<list<string>>
     */
    private static function extractTableRows(string $trimmed): array
    {
        $cells = self::splitTableCells($trimmed);

        $separatorIndex = null;
        $colCount = 0;

        foreach ($cells as $idx => $cell) {
            if ($idx > 0 && self::isSeparatorCell($cell)) {
                $run = 0;
                for ($j = $idx; $j < count($cells) && self::isSeparatorCell($cells[$j]); $j++) {
                    $run++;
                }

                $hasEmptyGap = $cells[$idx - 1] === '';
                $headerCols = $hasEmptyGap ? $idx - 1 : $idx;

                if ($run >= 1 && $run === $headerCols) {
                    $separatorIndex = $idx;
                    $colCount = $run;
                    break;
                }
            }
        }

        // ponytail: single-line collapsed markdown table detection assumes header cell count matches separator cell count.
        if ($separatorIndex !== null && $colCount > 0 && count($cells) > $colCount) {
            $hasEmptyGap = $separatorIndex === $colCount + 1 && $cells[$colCount] === '';
            $stride = $hasEmptyGap ? $colCount + 1 : $colCount;
            $rows = [];

            for ($offset = 0; $offset < count($cells); $offset += $stride) {
                $row = array_slice($cells, $offset, $colCount);
                if (count($row) < $colCount) {
                    $row = array_pad($row, $colCount, '');
                }
                $rows[] = $row;
            }

            return $rows;
        }

        return [$cells];
    }

    /**
     * @return list<string>
     */
    private static function splitTableCells(string $line): array
    {
        $inner = substr($line, 1, -1);
        $parts = preg_split('/(?<!\\\\)\|/', $inner) ?: [];

        return array_values(array_map(
            static fn (string $cell): string => str_replace('\|', '|', trim($cell)),
            $parts,
        ));
    }

    private static function isSeparatorCell(string $cell): bool
    {
        return (bool) preg_match('/^:?-{2,}:?$/', trim($cell));
    }

    /**
     * @param  list<string>  $cells
     */
    private static function isSeparatorRow(array $cells): bool
    {
        if ($cells === []) {
            return false;
        }

        foreach ($cells as $cell) {
            if (! self::isSeparatorCell($cell)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<list<string>>  $rows
     * @return array<string, mixed>|null
     */
    private static function buildTable(array $rows): ?array
    {
        $filtered = [];
        $hasSeparator = false;

        foreach ($rows as $idx => $cells) {
            if ($idx === 1 && self::isSeparatorRow($cells)) {
                $hasSeparator = true;

                continue;
            }

            if (self::isSeparatorRow($cells)) {
                continue;
            }

            $filtered[] = $cells;
        }

        if ($filtered === []) {
            return null;
        }

        $colCount = count($filtered[0]);

        if ($colCount === 0) {
            return null;
        }

        $tableRows = [];

        foreach ($filtered as $rowIndex => $cells) {
            $cellType = ($rowIndex === 0 && ($hasSeparator || count($filtered) > 1)) ? 'tableHeader' : 'tableCell';
            $normalized = array_slice(array_pad($cells, $colCount, ''), 0, $colCount);

            $tableCells = [];
            foreach ($normalized as $cellText) {
                $inline = self::parseInline($cellText);
                $tableCells[] = [
                    'type' => $cellType,
                    'content' => [[
                        'type' => 'paragraph',
                        'content' => $inline,
                    ]],
                ];
            }

            $tableRows[] = [
                'type' => 'tableRow',
                'content' => $tableCells,
            ];
        }

        return [
            'type' => 'table',
            'content' => $tableRows,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function parseInline(string $text): array
    {
        if ($text === '') {
            return [];
        }

        $pattern = '/(`[^`]+`|\*\*[^*]+\*\*|~~[^~]+~~|\*[^*]+\*|\[[^\]]+\]\([^)]+\))/';
        $tokens = preg_split($pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $nodes = [];

        foreach ($tokens as $token) {
            if (str_starts_with($token, '`') && str_ends_with($token, '`') && strlen($token) >= 2) {
                $inner = substr($token, 1, -1);
                if ($inner !== '') {
                    $nodes[] = ['type' => 'text', 'text' => $inner, 'marks' => [['type' => 'code']]];
                }
            } elseif (str_starts_with($token, '**') && str_ends_with($token, '**') && strlen($token) >= 4) {
                $inner = substr($token, 2, -2);
                if ($inner !== '') {
                    $nodes[] = ['type' => 'text', 'text' => $inner, 'marks' => [['type' => 'bold']]];
                }
            } elseif (str_starts_with($token, '~~') && str_ends_with($token, '~~') && strlen($token) >= 4) {
                $inner = substr($token, 2, -2);
                if ($inner !== '') {
                    $nodes[] = ['type' => 'text', 'text' => $inner, 'marks' => [['type' => 'strike']]];
                }
            } elseif (str_starts_with($token, '*') && str_ends_with($token, '*') && strlen($token) >= 2) {
                $inner = substr($token, 1, -1);
                if ($inner !== '') {
                    $nodes[] = ['type' => 'text', 'text' => $inner, 'marks' => [['type' => 'italic']]];
                }
            } elseif (preg_match('/^\[([^\]]+)\]\(([^)]+)\)$/', $token, $match)) {
                $nodes[] = [
                    'type' => 'text',
                    'text' => $match[1],
                    'marks' => [['type' => 'link', 'attrs' => ['href' => trim($match[2])]]],
                ];
            } elseif ($token !== '') {
                $nodes[] = ['type' => 'text', 'text' => $token];
            }
        }

        return $nodes;
    }
}
