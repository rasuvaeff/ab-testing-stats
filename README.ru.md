# rasuvaeff/ab-testing-stats

[![Latest Stable Version](https://poser.pugx.org/rasuvaeff/ab-testing-stats/v)](https://packagist.org/packages/rasuvaeff/ab-testing-stats)
[![Total Downloads](https://poser.pugx.org/rasuvaeff/ab-testing-stats/downloads)](https://packagist.org/packages/rasuvaeff/ab-testing-stats)
[![Build](https://github.com/rasuvaeff/ab-testing-stats/actions/workflows/build.yml/badge.svg)](https://github.com/rasuvaeff/ab-testing-stats/actions/workflows/build.yml)
[![Static analysis](https://github.com/rasuvaeff/ab-testing-stats/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/rasuvaeff/ab-testing-stats/actions/workflows/static-analysis.yml)
[![Psalm level](https://img.shields.io/badge/psalm-level_1-blue.svg)](https://github.com/rasuvaeff/ab-testing-stats/actions/workflows/static-analysis.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/rasuvaeff/ab-testing-stats/php)](https://packagist.org/packages/rasuvaeff/ab-testing-stats)
[![License](https://img.shields.io/badge/license-BSD--3--Clause-blue.svg)](LICENSE.md)

[English version](README.md)

Вердикт A/B-теста по готовым суммам. Результат можно смотреть каждый день и остановиться, как только появилось
решение: заявленный уровень ошибки покрывает все просмотры вместе. Пакет работает с конверсией и с чистой выручкой
на участника, проверяет, что участники разделены по плану, и говорит «решения нет», когда данных для него
недостаточно.

Зависимостей нет. Пакет не назначает варианты, не хранит события и не ходит в базу.

> Используете AI-ассистента? В [llms.txt](llms.txt) — компактный API-справочник, который можно передать модели.
> Проекты с Composer-плагином [llm/skills](https://github.com/roxblnfk/skills) дополнительно получают agent-скилл этого пакета в `.agents/skills/` автоматически при установке.

## Требования

- PHP 8.3+

## Установка

```bash
composer require rasuvaeff/ab-testing-stats
```

## Использование

### 1. Составьте план до начала теста

```php
use Rasuvaeff\AbTesting\Stats\TestPlan;

$plan = TestPlan::forConversion(
    control: 'control',
    weights: ['control' => 1, 'green' => 1],
    decidingMetrics: ['purchase'],
    baselineRate: 0.03,   // сейчас контроль конвертирует 3%
    minimalLift: 0.10,    // 3,0% -> 3,3% — самое малое изменение, которое стоит искать
);

$plan->plannedParticipants;      // на весь тест
$plan->participantsPerVariant(); // ['control' => ..., 'green' => ...]
```

`TestPlan::forRevenue()` делает то же для чистой выручки на участника. Ему нужны среднее и стандартное отклонение
по **всем** участникам, включая тех, кто ничего не купил. Каждый из них считает размер для своей метрики: если
решающих метрик несколько, посчитайте все размеры и сохраните наибольший.

Сохраните аргументы конструктора вместе с тестом и собирайте тот же план при каждом просмотре:

```php
$plan = new TestPlan(
    control: 'control',
    weights: ['control' => 1, 'green' => 1],
    plannedParticipants: 203_766,
    decidingMetrics: ['purchase'],
    errorLevel: 0.05,
);
```

#### Когда меньше — лучше

Ошибки, отписки, возвраты: назовите такие метрики в `lowerIsBetter`, а искомое изменение задайте со знаком минус:

```php
$plan = TestPlan::forConversion(
    control: 'control',
    weights: ['control' => 1, 'green' => 1],
    decidingMetrics: ['purchase', 'checkout_error'],
    baselineRate: 0.03,             // сейчас ошибку встречают 3% участников
    minimalLift: -0.10,             // 3,0% -> 2,7%
    lowerIsBetter: ['checkout_error'],
);
```

Переворачивается только слово исхода: меньше ошибок — это `BetterThanControl`. `difference` и `lift` остаются
разностью «вариант минус контроль», поэтому у лучшего варианта они отрицательные.

План, изменённый после просмотра результатов, отменяет уровень ошибки.

### 2. Посмотрите на конверсию

```php
use Rasuvaeff\AbTesting\Stats\ConversionData;
use Rasuvaeff\AbTesting\Stats\TestAnalysis;

$analysis = new TestAnalysis(
    plan: $plan,
    assigned: ['control' => 70_210, 'green' => 69_950], // все назначенные к этому моменту
);

$report = $analysis->conversion(metric: 'purchase', variants: [
    new ConversionData(variant: 'control', participants: 68_000, converted: 2_040),
    new ConversionData(variant: 'green', participants: 67_800, converted: 2_420),
]);

$green = $report->comparisons['green'];
$green->outcome;            // Outcome::BetterThanControl
$green->difference->lower;  // интервал абсолютной разницы, green минус control
$green->difference->upper;
$green->lift;               // относительная разница, для показа; null, когда у контроля ноль
```

`participants` — только те, чьё окно атрибуции **закрылось**. При окне в 14 дней вошедший вчера входит в `assigned`,
но ещё не входит в `participants`.

### 3. Прочитайте исход

| `Outcome` | Значение |
|---|---|
| `BetterThanControl` | интервал целиком выше нуля, а для метрики из `lowerIsBetter` — ниже |
| `WorseThanControl` | интервал с другой стороны |
| `NoDecisionYet` | см. `reason` |
| `SampleRatioMismatch` | участники разделены не по весам; ищите ошибку, до этого числа ничего не значат |

| `NoDecisionReason` | Значение |
|---|---|
| `NotEnoughData` | слишком мало событий, интервал не выдаётся |
| `IntervalCoversZero` | собирайте дальше. В плановом конце: эффект не найден, и это **не** доказательство равенства |
| `DataProblem` | суммам нельзя верить, или они не окончательные; почему, говорит `$report->problems` |
| `MetricDoesNotDecide` | метрики нет в `decidingMetrics`; интервал показан для сведения |

Первый просмотр с решением заканчивает тест: сохраните этот отчёт и остановитесь. Пакет ничего не помнит между
просмотрами, и более поздний просмотр того же теста может снова дать `NoDecisionYet`.

`$report->plannedSizeReached` говорит, что тест закончен без решения. `$report->betterThanControl()` перечисляет варианты лучше
контроля. Если их несколько, пакет **не** говорит, какой из них лучший: варианты сравниваются только с контролем.

### 4. Посмотрите на чистую выручку

```php
use Rasuvaeff\AbTesting\Stats\RevenueData;

$report = $analysis->revenue(metric: 'net_revenue', variants: [
    new RevenueData(
        variant: 'control',
        participants: 68_000,
        gross: 10_938_000,              // минимальные единицы, копейки
        refunds: 541_000,
        net: 10_397_000,                // gross - refunds, каждый участник обрезан по потолку
        netSquares: 1.02e11,            // SUM(net * net) по участникам
        orders: 2_150,                  // заказы, не возвращённые полностью
        orderSquares: 2_260.0,          // SUM(orders * orders) по участникам
        netOrderProducts: 10_730_000.0, // SUM(net * orders) по участникам
    ),
    // ... остальные варианты плана
], problems: []);
```

Квадраты и произведения берутся **по участнику**, а потом складываются. Сначала группировка по участнику:

```sql
SELECT variant,
       COUNT(*)                               AS participants,
       SUM(gross)                             AS gross,
       SUM(refunds)                           AS refunds,
       SUM(net)                               AS net,
       SUM(CAST(net AS DOUBLE PRECISION) * net)       AS net_squares,
       SUM(orders)                            AS orders,
       SUM(CAST(orders AS DOUBLE PRECISION) * orders) AS order_squares,
       SUM(CAST(net AS DOUBLE PRECISION) * orders)    AS net_order_products
FROM per_participant -- строка на участника, нули у тех, кто ничего не купил
GROUP BY variant
```

`problems` обязателен намеренно. Передайте то, что нашёл ваш запрос, любая проблема оставляет выручку без вердикта:
`DataProblem::MixedCurrencies`, `MissingAmounts`, `RefundsAboveOrders`, а для суммы, которая не ждёт возвратов, —
`PreliminaryAmounts`. Сам пакет видит только возвраты больше валовой выручки целого варианта.
`$report->problems` возвращает их для показа.

Решать может только чистая выручка на участника. `$report->revenue['green']` её объясняет и исхода не имеет:
`gross`, `refunds`, `refundRate`, `net`, `orders`, `averageOrderValue` и `averageOrderValueDifference` с
интервалом.

## Как это работает и что обещает

| Часть | Метод |
|---|---|
| Интервал, верный при каждом просмотре | асимптотическая доверительная последовательность: Waudby-Smith, Arbour, Sinha, Kennedy, Ramdas, [arXiv:2103.06476v9](https://arxiv.org/abs/2103.06476v9), формула (8), настройка на плановый размер по формуле (49) |
| Средний чек | та же статья, Proposition 3.5 (дельта-метод) |
| Проверка разделения | Lindon, Malek, [arXiv:2011.03567v2](https://arxiv.org/abs/2011.03567v2), формула (3), по четырём априорным распределениям от узкого к широкому; каждая из двух проверок, по назначенным и по измеренным участникам, даёт ложную тревогу хотя бы при одном просмотре не более чем в 1% тестов |
| Несколько вариантов и метрик | уровень ошибки делится на (варианты − 1) × решающие метрики |
| Не меньше 30 эффективных событий в меньшей группе | своё правило, выбрано симуляцией |
| Большая из двух оценок дисперсии | своё дополнение, может только расширить интервал |

- **Уровень ошибки измерен, а не доказан.** Теория говорит о больших выборках. В симуляциях одинаковых вариантов
  с 28–300 просмотрами, в том числе на трёх планах, заявленные 5% дали не больше 2,3% ложных решений.
- **У подглядывания есть цена.** Плановый тест в 1,9 раза больше того, который смотрят один раз в конце. При
  плановом эффекте половина тестов заканчивается примерно на 60% плана.
- **Задайте потолок выручки на участника.** Обрезайте чистую сумму участника на значении, выбранном до старта,
  например на 99-м процентиле прошлых покупателей. Без потолка уровень не гарантирован, если у вариантов одинаковая
  средняя выручка, но у одного заказы реже и намного крупнее: при 50/50 его называли худшим примерно до 4% тестов с
  одним просмотром в день до планового конца и до 7% при 300 просмотрах или за пределами плана. При 90/10 было до 12%.
  С потолком во всех измеренных случаях оставалось ниже 3%, и вердикт тогда говорит об обрезанной выручке.
- **Останавливайтесь на плановом размере.** Конверсия держала уровень даже на трёх планах, выручка без потолка — нет.
- **Участники должны быть независимы.** Один человек, посчитанный как несколько участников, делает интервалы
  слишком узкими.
- **Пройденная проверка разделения — не доказательство.** При 50/50 вариант, потерявший половину участников, виден
  примерно со 150 участников теста, потерявший десятую часть — примерно с 5000, потерявший 1% — примерно с 600 000.

Все измерения: [docs/method.md](docs/method.md). Почему не взята готовая библиотека:
[docs/prior-art.md](docs/prior-art.md).

## Публичный API

| Класс | Описание |
|---|---|
| `TestPlan` | Веса, плановый размер, решающие метрики и уровень ошибки; `forConversion()` и `forRevenue()` считают размер |
| `TestAnalysis` | Один просмотр: `conversion()` и `revenue()` возвращают `Report` |
| `ConversionData` | Участники и конвертировавшие участники одного варианта |
| `RevenueData` | Суммы по участникам одного варианта |
| `DataProblem` | Что источник нашёл не так с суммами |
| `Report` | Результат одной метрики: `sampleRatio`, `comparisons`, `plannedSizeReached`, `problems`, `revenue`, `betterThanControl()` |
| `Comparison` | Один вариант против контроля: `outcome`, `reason`, значения, `difference`, `lift`, `effectiveEvents` |
| `Outcome` | Четыре исхода |
| `NoDecisionReason` | Почему решения нет |
| `Interval` | `estimate`, `lower`, `upper` |
| `SampleRatioCheck` | `passed` и `pValue` разделения |
| `RevenueSummary` | Валовая выручка, возвраты, чистая выручка и средний чек одного варианта |

`Report` можно передать в `json_encode()` как есть.

## Безопасность

Пакет ничего не читает и не пишет. Неверные числа дают `InvalidArgumentException`: конверсий больше, чем
участников, суммы квадратов, невозможные для своих сумм, пропущенный, неизвестный или повторный вариант.
В сообщениях исключений есть имена вариантов, экранируйте их при выводе в HTML.

## Примеры

Исполняемые скрипты — в [examples/](examples/).

| Скрипт | Что показывает | Нужен сервер? |
|---|---|---|
| `verdict.php` | Планирование, три просмотра идущего теста, сломанное разделение, чистая выручка с объяснением | нет |

## Разработка

PHP и Composer на хосте не нужны, всё запускается в Docker на образе `composer:2`:

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 composer install
docker run --rm -v "$PWD":/app -w /app composer:2 composer build
docker run --rm -v "$PWD":/app -w /app composer:2 composer cs:fix
docker run --rm -v "$PWD":/app -w /app composer:2 composer test
docker run --rm -v "$PWD":/app -w /app composer:2 composer release-check
```

Или через Make:

```bash
make install
make build
make cs-fix
make test
make test-coverage
make mutation
make release-check
```

`make test-coverage` и `make mutation` ставят `pcov` внутри контейнера
`composer:2`, потому что в базовом образе нет драйвера покрытия.

## Лицензия

[BSD-3-Clause](LICENSE.md)
