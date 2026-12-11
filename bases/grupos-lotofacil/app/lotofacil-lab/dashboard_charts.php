<?php
declare(strict_types=1);

function lotDashLineChart(array $series, string $label, float $min, float $max, ?float $benchmark): void
{
    $contests = array_merge(...array_map('array_keys', array_values($series)));
    if ($contests === []) {
        return;
    }
    $first = min($contests);
    $last = max($contests);
    $x = static fn (int $contest): float => $first === $last ? 390 : 48 + 672 * ($contest - $first) / ($last - $first);
    $y = static fn (float $value): float => 198 - 174 * ($value - $min) / ($max - $min);
    $colors = ['#76b4ff', '#84dfbd', '#f4bb76', '#d6acef', '#f199aa'];
    ?>
    <svg class="lab-line-chart" viewBox="0 0 750 230" role="img" aria-label="<?= lotDashEscape($label) ?>">
        <?php foreach ([$max, ($max + $min) / 2, $min] as $tick): ?>
            <line class="lab-chart-grid" x1="48" x2="720" y1="<?= $y($tick) ?>" y2="<?= $y($tick) ?>"/>
            <text x="42" y="<?= $y($tick) + 4 ?>" text-anchor="end"><?= lotDashFormat($tick, $max - $min <= 15 ? 1 : 0) ?></text>
        <?php endforeach; ?>
        <?php if ($benchmark !== null): ?>
            <line class="lab-chart-benchmark" x1="48" x2="720" y1="<?= $y($benchmark) ?>" y2="<?= $y($benchmark) ?>"/>
        <?php endif; ?>
        <?php $colorIndex = 0; foreach ($series as $points): $color = $colors[$colorIndex++ % count($colors)]; ?>
            <?php $coordinates = [];
            foreach ($points as $contest => $value) {
                $coordinates[] = number_format($x($contest), 2, '.', '') . ',' . number_format($y($value), 2, '.', '');
            } ?>
            <polyline fill="none" stroke="<?= $color ?>" stroke-width="2.5" points="<?= implode(' ', $coordinates) ?>"/>
            <circle fill="<?= $color ?>" r="3" cx="<?= $x((int) array_key_last($points)) ?>" cy="<?= $y(end($points)) ?>"/>
        <?php endforeach; ?>
        <text x="48" y="222">Concurso <?= $first ?></text>
        <?php if ($last !== $first): ?><text x="720" y="222" text-anchor="end">Concurso <?= $last ?></text><?php endif; ?>
    </svg>
    <ul class="lab-chart-legend">
        <?php $colorIndex = 0; foreach ($series as $name => $points): ?>
            <li><span style="background:<?= $colors[$colorIndex++ % count($colors)] ?>"></span><?= lotDashEscape($name) ?></li>
        <?php endforeach; ?>
        <?php if ($benchmark !== null): ?><li><span class="lab-legend-benchmark"></span>Referência <?= lotDashFormat($benchmark) ?></li><?php endif; ?>
    </ul>
    <?php
}
