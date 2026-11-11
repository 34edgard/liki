
<?php

namespace Liki\KitPHP;

use InvalidArgumentException;
use Stringable;

class Stats implements Stringable
{
    /** @var array<int|float> */
    private array $data = [];

    public function __construct(array $data = [])
    {
        foreach ($data as $v) {
            $this->push($v);
        }
    }

    /* ---------- Constructores estáticos ---------- */

    public static function of(array $data): self
    {
        return new self($data);
    }

    /* ---------- Gestión de datos ---------- */

    public function push(int|float|string $value): self
    {
        $this->data[] = Num::of($value)->toNum();
        return $this;
    }

    public function add(int|float|string $value): self
    {
        return $this->push($value);
    }

    /** @return array<int|float> */
    public function all(): array
    {
        return $this->data;
    }

    public function count(): int
    {
        return count($this->data);
    }

    public function isEmpty(): bool
    {
        return empty($this->data);
    }

    public function clear(): self
    {
        $this->data = [];
        return $this;
    }

    public function sort(bool $descending = false): self
    {
        $descending ? rsort($this->data) : sort($this->data);
        return $this;
    }

    private function assertNotEmpty(): void
    {
        if ($this->isEmpty()) {
            throw new InvalidArgumentException('No hay datos para calcular.');
        }
    }

    /* ---------- Agregaciones básicas ---------- */

    public function sum(): Num
    {
        $acc = Num::of(0);
        foreach ($this->data as $v) {
            $acc->add($v);
        }
        return $acc;
    }

    public function product(): Num
    {
        $this->assertNotEmpty();
        $acc = Num::of(1);
        foreach ($this->data as $v) {
            $acc->multiply($v);
        }
        return $acc;
    }

    public function min(): Num
    {
        $this->assertNotEmpty();
        return Num::of(min($this->data));
    }

    public function max(): Num
    {
        $this->assertNotEmpty();
        return Num::of(max($this->data));
    }

    public function range(): Num
    {
        $this->assertNotEmpty();
        return Num::of($this->max()->toNum() - $this->min()->toNum());
    }

    /* ---------- Promedios ---------- */

    public function mean(): Num
    {
        $this->assertNotEmpty();
        return Num::of($this->sum()->toNum())->divide($this->count());
    }

    /** Media armónica: útil para promedios de tasas/ratios. */
    public function harmonicMean(): Num
    {
        $this->assertNotEmpty();
        $acc = Num::of(0);
        foreach ($this->data as $v) {
            if ((float) $v === 0.0) {
                throw new InvalidArgumentException('La media armónica no admite ceros.');
            }
            $acc->add(Num::of(1)->divide($v)->toNum());
        }
        return Num::of($this->count())->divide($acc->toNum());
    }

    /** Media geométrica: útil para tasas compuestas. */
    public function geometricMean(): Num
    {
        $this->assertNotEmpty();
        $logSum = 0.0;
        foreach ($this->data as $v) {
            if ($v <= 0) {
                throw new InvalidArgumentException('La media geométrica requiere valores positivos.');
            }
            $logSum += log($v);
        }
        return Num::of(exp($logSum / $this->count()));
    }

    /* ---------- Mediana, moda, percentiles ---------- */

    public function median(): Num
    {
        $this->assertNotEmpty();
        $sorted = $this->data;
        sort($sorted);
        $n = count($sorted);
        $mid = intdiv($n, 2);

        if ($n % 2 === 1) {
            return Num::of($sorted[$mid]);
        }
        return Num::of($sorted[$mid - 1] + $sorted[$mid])->divide(2);
    }

    /** @return array<int|float> */
    public function mode(): array
    {
        $this->assertNotEmpty();
        $freq = array_count_values(array_map('strval', $this->data));
        $max = max($freq);
        $modes = array_keys($freq, $max, true);
        return array_map(fn($v) => str_contains($v, '.') ? (float) $v : (int) $v, $modes);
    }

    public function percentile(float $p): Num
    {
        $this->assertNotEmpty();
        if ($p < 0 || $p > 100) {
            throw new InvalidArgumentException('El percentil debe estar entre 0 y 100.');
        }
        $sorted = $this->data;
        sort($sorted);
        $rank = ($p / 100) * (count($sorted) - 1);
        $low = (int) floor($rank);
        $high = (int) ceil($rank);

        if ($low === $high) {
            return Num::of($sorted[$low]);
        }
        $weight = $rank - $low;
        return Num::of($sorted[$low] + ($sorted[$high] - $sorted[$low]) * $weight);
    }

    public function quartile(int $q): Num
    {
        if ($q < 1 || $q > 3) {
            throw new InvalidArgumentException('El cuartil debe ser 1, 2 o 3.');
        }
        return $this->percentile($q * 25);
    }

    public function iqr(): Num
    {
        return Num::of($this->quartile(3)->toNum() - $this->quartile(1)->toNum());
    }

    /* ---------- Dispersión ---------- */

    public function variance(bool $sample = true): Num
    {
        $this->assertNotEmpty();
        if ($sample && $this->count() < 2) {
            throw new InvalidArgumentException('La varianza muestral requiere al menos 2 datos.');
        }
        $mean = $this->mean()->toFloat();
        $acc = 0.0;
        foreach ($this->data as $v) {
            $acc += ($v - $mean) ** 2;
        }
        $divisor = $sample ? $this->count() - 1 : $this->count();
        return Num::of($acc)->divide($divisor);
    }

    public function stdDev(bool $sample = true): Num
    {
        return $this->variance($sample)->sqrt();
    }

    /* ---------- Porcentajes y variaciones ---------- */

    /**
     * Porcentaje que representa un valor parcial sobre un total.
     * Ej: Stats::percentage(25, 200) => 12.5
     */
    public static function percentage(int|float $partial, int|float $total): Num
    {
        if ((float) $total === 0.0) {
            throw new InvalidArgumentException('El total no puede ser cero.');
        }
        return Num::of($partial)->divide($total)->multiply(100);
    }

    /**
     * Variación porcentual entre dos valores (de $from a $to).
     * Ej: Stats::variation(100, 150) => 50 (%)
     */
    public static function variation(int|float $from, int|float $to): Num
    {
        if ((float) $from === 0.0) {
            throw new InvalidArgumentException('El valor base no puede ser cero.');
        }
        return Num::of($to - $from)->divide(abs($from))->multiply(100);
    }

    /**
     * Tasa de crecimiento compuesta (CAGR) entre valor inicial y final
     * durante $periods periodos.
     */
    public static function cagr(int|float $initial, int|float $final, int $periods): Num
    {
        if ($periods <= 0) {
            throw new InvalidArgumentException('Los periodos deben ser mayores que cero.');
        }
        if ($initial <= 0 || $final <= 0) {
            throw new InvalidArgumentException('Los valores deben ser positivos.');
        }
        return Num::of($final / $initial)->pow(1 / $periods)->subtract(1)->multiply(100);
    }

    /* ---------- Regla de tres / proporciones ---------- */

    /**
     * Regla de tres simple: si $a corresponde a $b, ¿cuánto corresponde a $c?
     * Ej: Stats::ruleOfThree(2, 100, 5) => 250
     */
    public static function ruleOfThree(int|float $a, int|float $b, int|float $c): Num
    {
        if ((float) $a === 0.0) {
            throw new InvalidArgumentException('El valor de referencia no puede ser cero.');
        }
        return Num::of($b)->multiply($c)->divide($a);
    }

    /* ---------- Márgenes de negocio ---------- */

    /** Margen bruto en valor: ingresos - costos. */
    public static function grossMargin(int|float $revenue, int|float $cost): Num
    {
        return Num::of($revenue)->subtract($cost);
    }

    /** Margen bruto en porcentaje sobre ingresos. */
    public static function grossMarginPct(int|float $revenue, int|float $cost): Num
    {
        if ((float) $revenue === 0.0) {
            throw new InvalidArgumentException('Los ingresos no pueden ser cero.');
        }
        return Num::of($revenue)->subtract($cost)->divide($revenue)->multiply(100);
    }

    /** Markup: porcentaje que se agrega al costo para obtener el precio. */
    public static function markup(int|float $cost, int|float $price): Num
    {
        if ((float) $cost === 0.0) {
            throw new InvalidArgumentException('El costo no puede ser cero.');
        }
        return Num::of($price)->subtract($cost)->divide($cost)->multiply(100);
    }

    /** Precio de venta sugerido dado costo y margen deseado (%). */
    public static function priceFromMargin(int|float $cost, int|float $marginPct): Num
    {
        if ($marginPct >= 100) {
            throw new InvalidArgumentException('El margen debe ser menor a 100%.');
        }
        return Num::of($cost)->divide(1 - $marginPct / 100);
    }

    /* ---------- Interés / préstamos ---------- */

    /** Interés simple: capital * tasa% * tiempo. */
    public static function simpleInterest(int|float $principal, int|float $ratePct, int|float $time): Num
    {
        return Num::of($principal)->multiply($ratePct)->divide(100)->multiply($time);
    }

    /** Interés compuesto: capital * (1 + tasa/100)^tiempo - capital. */
    public static function compoundInterest(int|float $principal, int|float $ratePct, int|float $time): Num
    {
        return Num::of(1 + $ratePct / 100)->pow($time)->multiply($principal)->subtract($principal);
    }

    /* ---------- Descuentos / impuestos ---------- */

    /** Aplica un descuento (%) a un precio. */
    public static function applyDiscount(int|float $price, int|float $discountPct): Num
    {
        return Num::of($price)->multiply(1 - $discountPct / 100);
    }

    /** Agrega un impuesto (%) a un precio. */
    public static function addTax(int|float $price, int|float $taxPct): Num
    {
        return Num::of($price)->multiply(1 + $taxPct / 100);
    }

    /** Quita un impuesto (%) ya incluido en un precio. */
    public static function removeTax(int|float $priceWithTax, int|float $taxPct): Num
    {
        if ($taxPct <= -100) {
            throw new InvalidArgumentException('Tasa de impuesto inválida.');
        }
        return Num::of($priceWithTax)->divide(1 + $taxPct / 100);
    }

    /* ---------- Distribución / reparto ---------- */

    /**
     * Reparte un total proporcionalmente a los pesos dados.
     * Ej: Stats::distribute(1000, [1,2,2]) => [200, 400, 400]
     *
     * @param  array<int|float> $weights
     * @return array<int, Num>
     */
    public static function distribute(int|float $total, array $weights): array
    {
        if (empty($weights)) {
            throw new InvalidArgumentException('Los pesos no pueden estar vacíos.');
        }
        $sumWeights = Num::of(0);
        foreach ($weights as $w) {
            $sumWeights->add($w);
        }
        if ($sumWeights->isZero()) {
            throw new InvalidArgumentException('La suma de pesos no puede ser cero.');
        }
        $result = [];
        foreach ($weights as $w) {
            $result[] = Num::of($total)->multiply($w)->divide($sumWeights->toNum());
        }
        return $result;
    }

    /* ---------- Redondeo monetario ---------- */

    /** Redondeo bancario a 2 decimales (formato moneda). */
    public static function money(int|float $value, string $currency = '$'): string
    {
        return $currency . number_format((float) $value, 2, '.', ',');
    }

    /* ---------- Salidas ---------- */

    public function toArray(): array
    {
        return $this->data;
    }

    public function __toString(): string
    {
        return '[' . implode(', ', array_map('strval', $this->data)) . ']';
    }
}
