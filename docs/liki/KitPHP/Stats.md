```

## Ejemplos de uso

```php
use Liki\KitPHP\Stats;
use Liki\KitPHP\Num;

// Serie de ventas mensuales
$ventas = Stats::of([1200, 1500, 1800, 1600, 2100, 2400]);

echo $ventas->sum();            // 10600
echo $ventas->mean();           // 1766.666...
echo $ventas->median();         // 1700
echo $ventas->stdDev();         // ~ 418.33
echo $ventas->percentile(90);   // ~ 2250

// Porcentajes y variaciones
echo Stats::percentage(25, 200);         // 12.5
echo Stats::variation(1000, 1250);       // 25
echo Stats::cagr(1000, 1610.51, 5);      // ~ 10

// Márgenes
echo Stats::grossMargin(5000, 3200);     // 1800
echo Stats::grossMarginPct(5000, 3200);  // 36
echo Stats::markup(3200, 5000);          // 56.25
echo Stats::priceFromMargin(3200, 36);   // ~ 5000

// Impuestos y descuentos
echo Stats::applyDiscount(1000, 15);     // 850
echo Stats::addTax(1000, 21);            // 1210
echo Stats::removeTax(1210, 21);         // 1000

// Reparto proporcional de un bono entre 3 vendedores
$bonos = Stats::distribute(10000, [3, 5, 2]);
// [$3000, $5000, $2000]

// Interés compuesto
echo Stats::compoundInterest(10000, 8, 5); // ~ 4693.28
```

## Decisiones de diseño

1. **Reutiliza `Num`** para todas las operaciones aritméticas, heredando su validación y su API fluida.
2. **Métodos estáticos** para fórmulas puras (regla de tres, CAGR, márgenes, impuestos): no necesitan estado.
3. **Métodos de instancia** para agregaciones sobre un conjunto de datos (`sum`, `mean`, `median`, `stdDev`, etc.).
4. **Encadenable** en los métodos que mutan o construyen (`push`, `sort`, `clear`).
5. **Validaciones explícitas** (división por cero, datos vacíos, periodos inválidos) con mensajes claros en español.
6. **Cobertura típica de negocio**: estadística descriptiva, porcentajes, variaciones, márgenes, impuestos, descuentos, interés simple/compuesto, reparto proporcional y formato monetario