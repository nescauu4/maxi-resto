<?php

namespace App\Support;

/**
 * DEV-A: plain ESC/POS text for thermal printers. Only text, bold, double size, feed, cut and drawer pulse are used; the code page
 * numbers are Epson's and must be confirmed with each printer model (doc 19). Control characters coming from names or
 * notes are removed, so the text can never carry printer commands.
 */
final class EscPos
{
    /** ESC t n for each encoding (Epson numbering). */
    public const CODE_PAGES = ['cp860' => 3, 'cp858' => 19];

    private const MAPS = [
        'cp860' => ['Á' => "\x86", 'À' => "\x91", 'Â' => "\x8F", 'Ã' => "\x8E", 'É' => "\x90", 'Ê' => "\x89", 'Í' => "\x8B", 'Ó' => "\x9F", 'Ô' => "\x8C",
            'Õ' => "\x99", 'Ú' => "\x96", 'Ü' => "\x9A", 'Ç' => "\x80", 'á' => "\xA0", 'à' => "\x85", 'â' => "\x83", 'ã' => "\x84", 'é' => "\x82", 'ê' => "\x88",
            'í' => "\xA1", 'ó' => "\xA2", 'ô' => "\x93", 'õ' => "\x94", 'ú' => "\xA3", 'ü' => "\x81", 'ç' => "\x87", 'º' => "\xA7", 'ª' => "\xA6", '«' => "\xAE",
            '»' => "\xAF", '£' => "\x9C", '°' => "\xF8", '·' => "\xFA", 'ñ' => "\xA4", 'Ñ' => "\xA5"],
        'cp858' => ['Á' => "\xB5", 'À' => "\xB7", 'Â' => "\xB6", 'Ã' => "\xC7", 'É' => "\x90", 'Ê' => "\xD2", 'Í' => "\xD6", 'Ó' => "\xE0", 'Ô' => "\xE2",
            'Õ' => "\xE5", 'Ú' => "\xE9", 'Ü' => "\x9A", 'Ç' => "\x80", 'á' => "\xA0", 'à' => "\x85", 'â' => "\x83", 'ã' => "\xC6", 'é' => "\x82", 'ê' => "\x88",
            'í' => "\xA1", 'ó' => "\xA2", 'ô' => "\x93", 'õ' => "\xE4", 'ú' => "\xA3", 'ü' => "\x81", 'ç' => "\x87", 'º' => "\xA7", 'ª' => "\xA6", '«' => "\xAE",
            '»' => "\xAF", '€' => "\xD5", '£' => "\x9C", '°' => "\xF8", '·' => "\xFA", 'ñ' => "\xA4", 'Ñ' => "\xA5"],
    ];

    private const PLAIN = ['Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'É' => 'E', 'Ê' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ú' => 'U',
        'Ü' => 'U', 'Ç' => 'C', 'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ü' => 'u', 'ç' => 'c', 'º' => 'o', 'ª' => 'a', '«' => '"', '»' => '"', '€' => 'EUR', '°' => 'o', 'ñ' => 'n', 'Ñ' => 'N', '×' => 'x',
        '–' => '-', '—' => '-', '…' => '...', '‘' => "'", '’' => "'", '“' => '"', '”' => '"', '·' => '-'];

    private string $bytes;

    private bool $wide = false;

    public function __construct(private readonly int $columns, private readonly string $encoding)
    {
        $this->bytes = "\x1B@".(isset(self::CODE_PAGES[$encoding]) ? "\x1Bt".chr(self::CODE_PAGES[$encoding]) : '');
    }

    /** UTF-8 text in the printer's code page; characters it lacks become «?» and control characters are removed. */
    public static function encode(string $text, string $encoding): string
    {
        if (class_exists(\Normalizer::class)) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text;
        }
        $map = self::MAPS[$encoding] ?? [];
        $out = '';
        foreach (mb_str_split(self::clean($text)) as $char) {
            if (strlen($char) === 1) {
                $out .= $char;
            } elseif (isset($map[$char])) {
                $out .= $map[$char];
            } else {
                $plain = self::PLAIN[$char] ?? '?';
                $out .= isset($map[$plain]) ? $map[$plain] : $plain;
            }
        }

        return $out;
    }

    /** Text without control characters; non-breaking and other spaces become plain spaces. */
    public static function clean(string $text): string
    {
        $text = preg_replace('/[\x{00A0}\x{2000}-\x{200B}\x{202F}\x{205F}\x{3000}\t]/u', ' ', $text) ?? '';

        return preg_replace('/[\x00-\x1F\x7F]|\p{Cc}|\p{Cf}/u', '', $text) ?? '';
    }

    /** Text wrapped to the paper width. */
    public function line(string $text = ''): self
    {
        foreach ($this->wrap($text, $this->width()) as $row) {
            $this->raw(self::encode($row, $this->encoding)."\n");
        }

        return $this;
    }

    public function center(string $text): self
    {
        $width = $this->width();
        foreach ($this->wrap($text, $width) as $row) {
            $this->raw(self::encode(str_repeat(' ', intdiv($width - mb_strlen($row), 2)).$row, $this->encoding)."\n");
        }

        return $this;
    }

    /** Description on the left, amount on the right of the last row. */
    public function pair(string $left, string $right): self
    {
        $width = $this->width();
        $right = self::clean($right);
        $rows = $this->wrap($left, $width);
        $last = array_pop($rows) ?? '';
        if (mb_strlen($last) + 1 + mb_strlen($right) > $width) {
            $rows[] = $last;
            $last = '';
        }
        foreach ($rows as $row) {
            $this->raw(self::encode($row, $this->encoding)."\n");
        }
        $this->raw(self::encode($last.str_repeat(' ', max(1, $width - mb_strlen($last) - mb_strlen($right))).$right, $this->encoding)."\n");

        return $this;
    }

    public function rule(): self
    {
        return $this->raw(str_repeat('-', $this->width())."\n");
    }

    public function bold(bool $on = true): self
    {
        return $this->raw("\x1BE".($on ? "\x01" : "\x00"));
    }

    /** Double width and height (half the columns). */
    public function big(bool $on = true): self
    {
        $this->wide = $on;

        return $this->raw("\x1D!".($on ? "\x11" : "\x00"));
    }

    public function feed(int $lines = 1): self
    {
        return $this->raw("\x1Bd".chr(max(0, min(255, $lines))));
    }

    /** Feed and partial cut. */
    public function cut(): self
    {
        return $this->raw("\x1DVB\x00");
    }

    /** Pulse on the printer's drawer socket, on pin 2 or 5: 50 ms on, 500 ms off. */
    public function drawer(int $pin): self
    {
        return $this->raw("\x1Bp".($pin === 5 ? "\x01" : "\x00")."\x19\xFA");
    }

    public function bytes(): string
    {
        return $this->bytes;
    }

    private function raw(string $bytes): self
    {
        $this->bytes .= $bytes;

        return $this;
    }

    private function width(): int
    {
        return $this->wide ? intdiv($this->columns, 2) : $this->columns;
    }

    /** @return list<string> */
    private function wrap(string $text, int $width): array
    {
        $rows = [];
        foreach (explode("\n", str_replace("\r", '', $text)) as $paragraph) {
            $paragraph = trim(preg_replace('/ +/', ' ', self::clean($paragraph)) ?? '');
            if ($paragraph === '') {
                $rows[] = '';

                continue;
            }
            $current = '';
            foreach (explode(' ', $paragraph) as $word) {
                while (mb_strlen($word) > $width) {
                    if ($current !== '') {
                        $rows[] = $current;
                        $current = '';
                    }
                    $rows[] = mb_substr($word, 0, $width);
                    $word = mb_substr($word, $width);
                }
                if ($current === '') {
                    $current = $word;
                } elseif (mb_strlen($current) + 1 + mb_strlen($word) <= $width) {
                    $current .= ' '.$word;
                } else {
                    $rows[] = $current;
                    $current = $word;
                }
            }
            if ($current !== '') {
                $rows[] = $current;
            }
        }

        return $rows;
    }
}
