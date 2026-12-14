<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

final class Money
{
    public const MAX_CENTS = 99999999999999;

    public static function decimal(mixed $value, string $field, int $scale = 2, int $digits = 12): string
    {
        if ((! is_string($value) && ! is_int($value)) || ! preg_match('/^(0|[1-9][0-9]{0,'.($digits - 1).'})(\.[0-9]{1,'.$scale.'})?$/xD', (string) $value)) {
            throw ValidationException::withMessages([$field => "Use um número positivo, sem separador de milhares e com até {$scale} casas decimais."]);
        }

        return (string) BigDecimal::of($value)->toScale($scale);
    }

    public static function cents(mixed $value, string $field = 'amount'): int
    {
        return BigDecimal::of(self::decimal($value, $field))->multipliedBy(100)->toInt();
    }

    public static function line(string $quantity, string $price): int
    {
        $value = BigDecimal::of($quantity)->multipliedBy($price)->multipliedBy(100)->toScale(0, RoundingMode::HalfUp);
        if ($value->isGreaterThan(self::MAX_CENTS)) {
            throw ValidationException::withMessages(['quantity' => 'O valor da linha excede o limite de ensaio.']);
        }

        return $value->toInt();
    }

    public static function display(int $cents): string
    {
        return ($cents < 0 ? '-' : '').intdiv(abs($cents), 100).','.str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT).' MZN';
    }

    public static function input(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Quantity for form inputs without trailing zeros, e.g. "3.000000" → "3", "1.500000" → "1.5". */
    public static function quantityInput(string $quantity): string
    {
        return (string) BigDecimal::of($quantity)->strippedOfTrailingZeros();
    }

    /** Quantity for display with decimal comma, e.g. "1.500000" → "1,5". */
    public static function quantityDisplay(string $quantity): string
    {
        return str_replace('.', ',', self::quantityInput($quantity));
    }

    /** Unit cost or price with at least two decimals and decimal comma, e.g. "1.500000" → "1,50", "0.125000" → "0,125". */
    public static function unitDisplay(string $value): string
    {
        $plain = (string) BigDecimal::of($value)->strippedOfTrailingZeros();
        $scale = max(2, strlen(explode('.', $plain.'.')[1]));

        return str_replace('.', ',', (string) BigDecimal::of($value)->toScale($scale));
    }

    /**
     * Split cents into equal parcels; leftover cents go to the first parcels in stable order.
     * Example: 10000 / 3 → [3334, 3333, 3333].
     *
     * @return list<int>
     */
    public static function split(int $cents, int $parts): array
    {
        abort_if($cents < 0 || $parts < 1, 422, 'Divisão inválida.');
        $base = intdiv($cents, $parts);
        $rest = $cents % $parts;

        return array_map(fn (int $index) => $base + ($index < $rest ? 1 : 0), range(0, $parts - 1));
    }

    /** Allocate exact cents by largest remainder; line ID breaks ties. */
    public static function allocate(int $amount, array $weights): array
    {
        $total = array_sum($weights);
        abort_if($amount < 0 || $amount > $total, 422, 'O desconto excede o total.');
        $result = array_fill_keys(array_keys($weights), 0);
        if ($amount === 0 || $total === 0) {
            return $result;
        }
        $remainders = [];
        foreach ($weights as $id => $weight) {
            [$quotient, $remainder] = BigInteger::of($amount)->multipliedBy($weight)->quotientAndRemainder($total);
            $result[$id] = $quotient->toInt();
            $remainders[$id] = $remainder;
        }
        $ids = array_keys($weights);
        usort($ids, fn ($a, $b) => $remainders[$b]->compareTo($remainders[$a]) ?: $a <=> $b);
        $left = $amount - array_sum($result);
        for ($i = 0; $i < $left; $i++) {
            $result[$ids[$i]]++;
        }

        return $result;
    }
}
