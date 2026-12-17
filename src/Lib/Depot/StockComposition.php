<?php

namespace App\Lib\Depot;

use App\Config\AssetType;
use App\Entity\Asset;

/**
 * What the single stocks of a depot are made of, by country, sector and currency. ETFs and
 * funds are diversified themselves and left out; so are positions without any value.
 * The currency is the one of the company's country, not the one its shares are traded in.
 */
final class StockComposition
{
    private const MAX_GROUPS = 5;

    /**
     * @param list<array{asset: Asset, value: int, weight: float}> $positions of the whole depot, largest first
     *
     * @return array{
     *     views: array<string, list<array{label: string, kind: string, value: int, weight: float, assets: list<Asset>}>>,
     *     stockShare: float, fundShare: float, largest: ?array{asset: Asset, weight: float}, stocks: int, funds: int
     * } kind: group | other | unknown; weights of the groups are shares of the stock value, the others of the depot
     */
    public static function build(array $positions): array
    {
        $positions = array_filter($positions, static fn (array $p): bool => $p['value'] > 0);
        $stocks = array_values(array_filter($positions, static fn (array $p): bool => AssetType::STOCK === $p['asset']->getType()));
        $funds = array_filter($positions, static fn (array $p): bool => in_array($p['asset']->getType(), [AssetType::ETF, AssetType::FUND], true));

        return [
            'views' => [
                'country' => self::group($stocks, static fn (Asset $a): ?string => $a->getCountry() ? Country::name($a->getCountry()) : null),
                'sector' => self::group($stocks, static fn (Asset $a): ?string => $a->getSector()),
                'currency' => self::group($stocks, static fn (Asset $a): ?string => $a->getCountry() ? Country::currency($a->getCountry()) : null),
            ],
            'stockShare' => array_sum(array_column($stocks, 'weight')),
            'fundShare' => array_sum(array_column($funds, 'weight')),
            'largest' => $stocks ? ['asset' => $stocks[0]['asset'], 'weight' => $stocks[0]['weight']] : null,
            'stocks' => count($stocks),
            'funds' => count($funds),
        ];
    }

    /**
     * Largest groups first, the small ones as "Other", stocks without the information last.
     *
     * @param callable(Asset): ?string $label
     */
    private static function group(array $stocks, callable $label): array
    {
        $groups = [];
        $unknown = ['value' => 0, 'assets' => []];
        foreach ($stocks as $stock) {
            $name = $label($stock['asset']);
            if (null === $name) {
                $unknown['value'] += $stock['value'];
                $unknown['assets'][] = $stock['asset'];
                continue;
            }
            $groups[$name] ??= ['label' => $name, 'kind' => 'group', 'value' => 0, 'assets' => []];
            $groups[$name]['value'] += $stock['value'];
            $groups[$name]['assets'][] = $stock['asset'];
        }
        usort($groups, static fn (array $a, array $b): int => $b['value'] <=> $a['value']);

        $rest = array_splice($groups, self::MAX_GROUPS);
        if (1 === count($rest)) {
            $groups[] = $rest[0]; // "Other" would take the same line
        } elseif ($rest) {
            $groups[] = ['label' => 'Other', 'kind' => 'other', 'value' => array_sum(array_column($rest, 'value')), 'assets' => array_merge(...array_column($rest, 'assets'))];
        }
        if ($unknown['assets']) {
            $groups[] = ['label' => 'Unknown', 'kind' => 'unknown'] + $unknown;
        }

        $total = array_sum(array_column($stocks, 'value'));

        return array_map(static fn (array $g): array => $g + ['weight' => $g['value'] / $total * 100], $groups);
    }
}
