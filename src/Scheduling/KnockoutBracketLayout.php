<?php
declare(strict_types=1);

namespace App\Scheduling;

use DomainException;

final class KnockoutBracketLayout
{
    public const CARD_WIDTH = 250;
    public const CARD_HEIGHT = 178;
    private const COLUMN_STEP = 306;
    private const ROW_STEP = 198;
    private const TOP = 50;
    private const LEFT = 16;

    /**
     * Arrange a validated draw by its actual feeder links, not match numbers.
     *
     * @param array<int,array<string,mixed>> $matches
     * @return array<string,mixed>
     */
    public static function build(array $matches): array
    {
        if (!$matches) {
            return [];
        }
        $finalId = null;
        $thirdId = null;
        foreach ($matches as $id => $match) {
            if ($match['third_place']) {
                $thirdId = $id;
            } elseif ($finalId === null || $match['round'] > $matches[$finalId]['round']) {
                $finalId = $id;
            }
        }
        if ($finalId === null) {
            throw new DomainException('The draw has no final.');
        }
        $rounds = (int)$matches[$finalId]['round'];
        $finalColumn = $rounds - 1;
        $nodes = [];
        $sideCounts = ['left' => 0, 'right' => 0];
        $walk = function (int $id, string $side) use (&$walk, &$nodes, &$sideCounts, $matches, $finalColumn): float {
            if (!isset($matches[$id]) || isset($nodes[$id]) || $matches[$id]['third_place']) {
                throw new DomainException('The draw contains ambiguous feeder links.');
            }
            $childYs = [];
            foreach ($matches[$id]['feeders'] as $feederId) {
                $childYs[] = $walk((int)$feederId, $side);
            }
            $y = $childYs ? array_sum($childYs) / count($childYs) : $sideCounts[$side]++ * self::ROW_STEP;
            $roundColumn = (int)$matches[$id]['round'] - 1;
            $column = $side === 'left' ? $roundColumn : 2 * $finalColumn - $roundColumn;
            $nodes[$id] = ['x' => self::LEFT + $column * self::COLUMN_STEP, 'y' => $y, 'side' => $side];

            return $y;
        };

        $roots = [];
        foreach ($matches[$finalId]['feeders'] as $index => $id) {
            $side = $index === 0 ? 'left' : 'right';
            $roots[$side] = $walk((int)$id, $side);
        }
        $finalY = $roots ? max($roots) : 0;
        foreach ($nodes as &$node) {
            $node['y'] += self::TOP + $finalY - $roots[$node['side']];
        }
        unset($node);
        $nodes[$finalId] = ['x' => self::LEFT + $finalColumn * self::COLUMN_STEP, 'y' => self::TOP + $finalY, 'side' => 'final'];
        if (count($nodes) !== count($matches) - ($thirdId === null ? 0 : 1)) {
            throw new DomainException('The draw contains matches outside the final bracket.');
        }

        $edges = [];
        foreach ($nodes as $id => $node) {
            foreach ($matches[$id]['feeders'] as $feederId) {
                $source = $nodes[$feederId];
                $leftToRight = $source['x'] < $node['x'];
                $x1 = $source['x'] + ($leftToRight ? self::CARD_WIDTH : 0);
                $x2 = $node['x'] + ($leftToRight ? 0 : self::CARD_WIDTH);
                $y1 = $source['y'] + self::CARD_HEIGHT / 2;
                $y2 = $node['y'] + self::CARD_HEIGHT / 2;
                $mid = ($x1 + $x2) / 2;
                $edges[] = ['from' => $feederId, 'to' => $id, 'path' => "M $x1 $y1 H $mid V $y2 H $x2"];
            }
        }
        $thirdPosition = $thirdId === null ? null : [
            'x' => $nodes[$finalId]['x'],
            'y' => $nodes[$finalId]['y'] + self::ROW_STEP,
        ];
        $bottom = max(max(array_column($nodes, 'y')), $thirdPosition['y'] ?? 0) + self::CARD_HEIGHT + 16;

        return [
            'nodes' => $nodes,
            'edges' => $edges,
            'final_id' => $finalId,
            'third_id' => $thirdId,
            'third_position' => $thirdPosition,
            'rounds' => $rounds,
            'width' => self::LEFT * 2 + 2 * $finalColumn * self::COLUMN_STEP + self::CARD_WIDTH,
            'height' => (int)ceil($bottom),
            'column_step' => self::COLUMN_STEP,
            'left' => self::LEFT,
        ];
    }
}
