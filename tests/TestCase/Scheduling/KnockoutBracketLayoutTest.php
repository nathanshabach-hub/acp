<?php
declare(strict_types=1);

namespace App\Test\TestCase\Scheduling;

use App\Scheduling\KnockoutBracketLayout;
use PHPUnit\Framework\TestCase;

class KnockoutBracketLayoutTest extends TestCase
{
    public function testMirroredLayoutFollowsFeedersRatherThanMatchNumber(): void
    {
        $matches = [
            1 => ['round' => 1, 'feeders' => [], 'third_place' => false],
            2 => ['round' => 1, 'feeders' => [], 'third_place' => false],
            3 => ['round' => 1, 'feeders' => [], 'third_place' => false],
            4 => ['round' => 1, 'feeders' => [], 'third_place' => false],
            5 => ['round' => 2, 'feeders' => [3, 1], 'third_place' => false],
            6 => ['round' => 2, 'feeders' => [4, 2], 'third_place' => false],
            7 => ['round' => 3, 'feeders' => [5, 6], 'third_place' => false],
            8 => ['round' => 3, 'feeders' => [5, 6], 'third_place' => true],
        ];

        $layout = KnockoutBracketLayout::build($matches);

        self::assertSame(7, $layout['final_id']);
        self::assertSame(8, $layout['third_id']);
        self::assertArrayNotHasKey(8, $layout['nodes']);
        self::assertSame($layout['nodes'][7]['x'], $layout['third_position']['x']);
        self::assertGreaterThan($layout['nodes'][7]['y'] + KnockoutBracketLayout::CARD_HEIGHT, $layout['third_position']['y']);
        self::assertGreaterThanOrEqual($layout['third_position']['y'] + KnockoutBracketLayout::CARD_HEIGHT, $layout['height']);
        self::assertCount(6, $layout['edges']);
        self::assertLessThan($layout['nodes'][5]['x'], $layout['nodes'][3]['x']);
        self::assertLessThan($layout['nodes'][7]['x'], $layout['nodes'][5]['x']);
        self::assertGreaterThan($layout['nodes'][7]['x'], $layout['nodes'][6]['x']);
        self::assertGreaterThan($layout['nodes'][6]['x'], $layout['nodes'][4]['x']);
        self::assertLessThan($layout['nodes'][1]['y'], $layout['nodes'][3]['y']);
        self::assertSame(['3:5', '1:5', '4:6', '2:6', '5:7', '6:7'], array_map(
            static fn ($edge) => $edge['from'].':'.$edge['to'],
            $layout['edges']
        ));
    }

    public function testSingleMatchAndPassThroughByeArePositioned(): void
    {
        $single = KnockoutBracketLayout::build([1 => ['round' => 1, 'feeders' => [], 'third_place' => false]]);
        self::assertCount(1, $single['nodes']);
        self::assertSame([], $single['edges']);

        $bye = KnockoutBracketLayout::build([
            1 => ['round' => 1, 'feeders' => [], 'third_place' => false],
            2 => ['round' => 2, 'feeders' => [1], 'third_place' => false],
        ]);
        self::assertCount(2, $bye['nodes']);
        self::assertCount(1, $bye['edges']);
        self::assertSame($bye['nodes'][1]['y'], $bye['nodes'][2]['y']);
    }
}
