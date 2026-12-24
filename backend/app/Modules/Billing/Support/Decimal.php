<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Importes en céntimos (enteros) a texto decimal exacto, sin pasar por `float`. */
final class Decimal
{
    public static function fromMinor(int $minor): string
    {
        return (string) BigDecimal::ofUnscaledValue($minor, 2);
    }

    /** Importe entre cantidad, con los decimales que admite el valor unitario. */
    public static function unit(int $minor, string $quantity, int $scale = 10): string
    {
        $q = BigDecimal::of($quantity);

        return $q->isZero() ? '0.00' : (string) BigDecimal::ofUnscaledValue($minor, 2)->dividedBy($q, $scale, RoundingMode::HALF_UP);
    }

    public static function scale(string $value, int $scale): string
    {
        return (string) BigDecimal::of($value)->toScale($scale, RoundingMode::HALF_UP);
    }
}
