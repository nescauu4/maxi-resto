<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Minimal QR Code encoder (ISO/IEC 18004): byte mode, error correction level M, versions 1–40, mask chosen by the
 * standard penalty rules. Used to print the table QR codes (MVL-02) without an external service or dependency.
 */
final class QrCode
{
    /** Error correction codewords per block, level M, by version. */
    private const ECC_PER_BLOCK = [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28];

    /** Number of error correction blocks, level M, by version. */
    private const BLOCKS = [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49];

    /** @var list<list<bool>> */
    private array $modules = [];

    /** @var list<list<bool>> */
    private array $function = [];

    private int $size;

    private function __construct(private int $version)
    {
        $this->size = $version * 4 + 17;
        $row = array_fill(0, $this->size, false);
        $this->modules = array_fill(0, $this->size, $row);
        $this->function = array_fill(0, $this->size, $row);
    }

    /**
     * Module matrix for the text: true is a dark module. Row by row, without the quiet zone.
     *
     * @return list<list<bool>>
     */
    public static function matrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        for ($version = 1; $version <= 40; $version++) {
            $countBits = $version < 10 ? 8 : 16;
            if (4 + $countBits + count($bytes) * 8 <= self::dataCodewords($version) * 8 && count($bytes) < (1 << $countBits)) {
                break;
            }
        }
        if ($version > 40) {
            throw new InvalidArgumentException('Texto demasiado longo para um código QR.');
        }
        $qr = new self($version);
        $qr->drawFunctionPatterns();
        $qr->drawCodewords($qr->interleave($qr->encode($bytes, $countBits)));
        $qr->applyBestMask();

        return $qr->modules;
    }

    /** Scalable SVG with a 4-module quiet zone; one path, crisp when printed. */
    public static function svg(string $text, string $label = 'Código QR'): string
    {
        $matrix = self::matrix($text);
        $size = count($matrix) + 8;
        $path = '';
        foreach ($matrix as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $path .= 'M'.($x + 4).','.($y + 4).'h1v1h-1z';
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$size.' '.$size.'" shape-rendering="crispEdges" role="img" aria-label="'.e($label).'">'
            .'<rect width="100%" height="100%" fill="#fff"/><path fill="#000" d="'.$path.'"/></svg>';
    }

    private static function rawModules(int $version): int
    {
        $result = (16 * $version + 128) * $version + 64;
        if ($version >= 2) {
            $align = intdiv($version, 7) + 2;
            $result -= (25 * $align - 10) * $align - 55;
            if ($version >= 7) {
                $result -= 36;
            }
        }

        return $result;
    }

    private static function dataCodewords(int $version): int
    {
        return intdiv(self::rawModules($version), 8) - self::ECC_PER_BLOCK[$version] * self::BLOCKS[$version];
    }

    /**
     * @param  list<int>  $bytes
     * @return list<int>
     */
    private function encode(array $bytes, int $countBits): array
    {
        $bits = [];
        $append = function (int $value, int $length) use (&$bits): void {
            for ($i = $length - 1; $i >= 0; $i--) {
                $bits[] = ($value >> $i) & 1;
            }
        };
        $append(0b0100, 4);
        $append(count($bytes), $countBits);
        foreach ($bytes as $byte) {
            $append($byte, 8);
        }
        $capacity = self::dataCodewords($this->version) * 8;
        $append(0, min(4, $capacity - count($bits)));
        $append(0, (8 - count($bits) % 8) % 8);
        for ($pad = 0xEC; count($bits) < $capacity; $pad ^= 0xEC ^ 0x11) {
            $append($pad, 8);
        }
        $codewords = [];
        foreach (array_chunk($bits, 8) as $chunk) {
            $codewords[] = array_reduce($chunk, fn (int $carry, int $bit) => ($carry << 1) | $bit, 0);
        }

        return $codewords;
    }

    /**
     * @param  list<int>  $data
     * @return list<int>
     */
    private function interleave(array $data): array
    {
        $blocks = self::BLOCKS[$this->version];
        $eccLength = self::ECC_PER_BLOCK[$this->version];
        $raw = intdiv(self::rawModules($this->version), 8);
        $short = $blocks - $raw % $blocks;
        $shortLength = intdiv($raw, $blocks);
        $divisor = self::divisor($eccLength);
        $all = [];
        for ($i = 0, $k = 0; $i < $blocks; $i++) {
            $block = array_slice($data, $k, $shortLength - $eccLength + ($i < $short ? 0 : 1));
            $k += count($block);
            $ecc = self::remainder($block, $divisor);
            if ($i < $short) {
                $block[] = 0;
            }
            $all[] = array_merge($block, $ecc);
        }
        $result = [];
        for ($i = 0; $i < count($all[0]); $i++) {
            foreach ($all as $j => $block) {
                if ($i !== $shortLength - $eccLength || $j >= $short) {
                    $result[] = $block[$i];
                }
            }
        }

        return $result;
    }

    /** @return list<int> */
    private static function divisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::multiply($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::multiply($root, 0x02);
        }

        return $result;
    }

    /**
     * @param  list<int>  $data
     * @param  list<int>  $divisor
     * @return list<int>
     */
    private static function remainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coefficient) {
                $result[$i] ^= self::multiply($coefficient, $factor);
            }
        }

        return $result;
    }

    private static function multiply(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }

        return $z;
    }

    private function set(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->function[$y][$x] = true;
    }

    private function drawFunctionPatterns(): void
    {
        for ($i = 0; $i < $this->size; $i++) {
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$this->size - 4, 3], [3, $this->size - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x >= 0 && $x < $this->size && $y >= 0 && $y < $this->size) {
                        $distance = max(abs($dx), abs($dy));
                        $this->set($x, $y, $distance !== 2 && $distance !== 4);
                    }
                }
            }
        }
        $positions = $this->alignmentPositions();
        $last = count($positions) - 1;
        foreach ($positions as $i => $px) {
            foreach ($positions as $j => $py) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($px + $dx, $py + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->drawFormat(0);
        if ($this->version >= 7) {
            $remainder = $this->version;
            for ($i = 0; $i < 12; $i++) {
                $remainder = ($remainder << 1) ^ (($remainder >> 11) * 0x1F25);
            }
            $bits = ($this->version << 12) | $remainder;
            for ($i = 0; $i < 18; $i++) {
                $dark = (($bits >> $i) & 1) === 1;
                $a = $this->size - 11 + $i % 3;
                $b = intdiv($i, 3);
                $this->set($a, $b, $dark);
                $this->set($b, $a, $dark);
            }
        }
    }

    /** @return list<int> */
    private function alignmentPositions(): array
    {
        if ($this->version === 1) {
            return [];
        }
        $count = intdiv($this->version, 7) + 2;
        $step = $this->version === 32 ? 26 : (int) ceil(($this->version * 4 + 4) / ($count * 2 - 2)) * 2;
        $result = [6];
        for ($i = 0, $position = $this->size - 7; $i < $count - 1; $i++, $position -= $step) {
            array_splice($result, 1, 0, [$position]);
        }

        return $result;
    }

    /** Format information: level M (bits 00) and the mask, BCH-protected, drawn twice. */
    private function drawFormat(int $mask): void
    {
        $data = (0b00 << 3) | $mask;
        $remainder = $data;
        for ($i = 0; $i < 10; $i++) {
            $remainder = ($remainder << 1) ^ (($remainder >> 9) * 0x537);
        }
        $bits = (($data << 10) | $remainder) ^ 0x5412;
        $bit = fn (int $i) => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) {
            $this->set(8, $i, $bit($i));
        }
        $this->set(8, 7, $bit(6));
        $this->set(8, 8, $bit(7));
        $this->set(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->set(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->set($this->size - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->set(8, $this->size - 15 + $i, $bit($i));
        }
        $this->set(8, $this->size - 8, true);
    }

    /** @param list<int> $data */
    private function drawCodewords(array $data): void
    {
        $i = 0;
        $total = count($data) * 8;
        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vertical = 0; $vertical < $this->size; $vertical++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $y = (($right + 1) & 2) === 0 ? $this->size - 1 - $vertical : $vertical;
                    if (! $this->function[$y][$x] && $i < $total) {
                        $this->modules[$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => $x * $y % 2 + $x * $y % 3 === 0,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
                    default => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                };
                if ($invert && ! $this->function[$y][$x]) {
                    $this->modules[$y][$x] = ! $this->modules[$y][$x];
                }
            }
        }
    }

    private function applyBestMask(): void
    {
        $best = 0;
        $lowest = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $this->applyMask($mask);
            $this->drawFormat($mask);
            $penalty = $this->penalty();
            if ($penalty < $lowest) {
                $best = $mask;
                $lowest = $penalty;
            }
            $this->applyMask($mask);
        }
        $this->applyMask($best);
        $this->drawFormat($best);
    }

    /** Penalty rules N1 (runs), N2 (2×2 blocks), N3 (finder-like patterns) and N4 (dark balance). */
    private function penalty(): int
    {
        $result = 0;
        $lines = [];
        for ($i = 0; $i < $this->size; $i++) {
            $lines[] = $this->modules[$i];
            $lines[] = array_column($this->modules, $i);
        }
        foreach ($lines as $line) {
            $run = 1;
            for ($i = 1; $i <= $this->size; $i++) {
                if ($i < $this->size && $line[$i] === $line[$i - 1]) {
                    $run++;

                    continue;
                }
                if ($run >= 5) {
                    $result += $run - 2;
                }
                $run = 1;
            }
            $text = implode('', array_map(fn (bool $dark) => $dark ? '1' : '0', $line));
            foreach (['10111010000', '00001011101'] as $pattern) {
                $result += 40 * substr_count($text, $pattern);
            }
        }
        $dark = 0;
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                $dark += $this->modules[$y][$x] ? 1 : 0;
                if ($x + 1 < $this->size && $y + 1 < $this->size) {
                    $color = $this->modules[$y][$x];
                    if ($color === $this->modules[$y][$x + 1] && $color === $this->modules[$y + 1][$x] && $color === $this->modules[$y + 1][$x + 1]) {
                        $result += 3;
                    }
                }
            }
        }
        $total = $this->size * $this->size;
        $result += intdiv(abs($dark * 20 - $total * 10) + $total - 1, $total) * 10 - 10;

        return max(0, $result);
    }
}
