<?php
declare(strict_types=1);

namespace App\Test\TestCase\Scheduling;

use App\Scheduling\LiveKnockoutBracket;
use DomainException;
use PHPUnit\Framework\TestCase;

class LiveKnockoutBracketTest extends TestCase
{
    private function draw(): array
    {
        $base = ['schedule_category' => 2, 'is_bye' => 0, 'schtimeautoid1' => 0, 'schtimeautoid2' => 0];

        return [
            $base + ['id' => 1, 'round_number' => 1, 'match_number' => 1, 'user_id' => 11, 'user_id_opponent' => 12],
            $base + ['id' => 2, 'round_number' => 1, 'match_number' => 2, 'user_id' => 13, 'user_id_opponent' => 14],
            array_replace($base, ['id' => 3, 'round_number' => 2, 'match_number' => 1, 'schtimeautoid1' => 1, 'schtimeautoid2' => 2]),
            array_replace($base, ['id' => 4, 'round_number' => 2, 'match_number' => 2, 'schtimeautoid1' => 1, 'schtimeautoid2' => 2]),
        ];
    }

    public function testWinnersAndLosersReachTheirCorrectMatches(): void
    {
        $matches = LiveKnockoutBracket::resolve($this->draw(), [1 => '1:2', 2 => '2:1']);

        self::assertSame(['1:2', '2:1'], array_column($matches[3]['sides'], 'key'));
        self::assertSame(['1:1', '2:2'], array_column($matches[4]['sides'], 'key'));
        self::assertTrue($matches[4]['third_place']);
    }

    public function testByeAdvancesWithoutAResult(): void
    {
        $draw = $this->draw();
        $draw[0]['is_bye'] = 1;
        $draw[0]['user_id_opponent'] = null;
        array_pop($draw);

        $matches = LiveKnockoutBracket::resolve($draw, []);

        self::assertSame('1:1', $matches[3]['sides'][0]['key']);
        self::assertNull($matches[3]['sides'][1]);
    }

    public function testDownstreamResultMustBeClearedBeforeCorrection(): void
    {
        $results = [1 => '1:2', 2 => '2:1', 4 => '1:1'];
        $matches = LiveKnockoutBracket::resolve($this->draw(), $results);

        $this->expectException(DomainException::class);
        LiveKnockoutBracket::assertCanChange(1, $matches, $results);
    }

    public function testUnlinkedMatchBlocksDraw(): void
    {
        $draw = $this->draw();
        $draw[] = ['id' => 5, 'round_number' => 1, 'match_number' => 3, 'schedule_category' => 2,
            'is_bye' => 0, 'schtimeautoid1' => 0, 'schtimeautoid2' => 0, 'user_id' => 15, 'user_id_opponent' => 16];

        $this->expectException(DomainException::class);
        LiveKnockoutBracket::resolve($draw, []);
    }

    public function testTeamsFromOneSchoolRemainDistinctByGroup(): void
    {
        $draw = $this->draw();
        $draw[0]['schedule_category'] = 3;
        $draw[0]['user_id'] = 11;
        $draw[0]['user_id_opponent'] = 11;
        $draw[0]['group_name'] = 'A';
        $draw[0]['group_name_opponent'] = 'B';
        $draw[1]['schedule_category'] = 3;
        $draw[1]['group_name'] = 'A';
        $draw[1]['group_name_opponent'] = 'B';
        $draw[2]['schedule_category'] = 3;
        $draw[3]['schedule_category'] = 3;

        $matches = LiveKnockoutBracket::resolve($draw, [1 => '1:2']);

        self::assertSame('B', $matches[3]['sides'][0]['group_name']);
    }

    public function testStudentScheduleOnlyShowsConfirmedMatchesIncludingThirdPlace(): void
    {
        $members = ['1:1' => [11], '1:2' => [12], '2:1' => [13], '2:2' => [14]];
        $initial = LiveKnockoutBracket::resolve($this->draw(), []);
        self::assertSame([1], LiveKnockoutBracket::confirmedMatchesForStudent($initial, $members, 11));
        $afterSemis = LiveKnockoutBracket::resolve($this->draw(), [1 => '1:2', 2 => '2:1']);
        self::assertSame([1, 4], LiveKnockoutBracket::confirmedMatchesForStudent($afterSemis, $members, 11));
        self::assertSame([1, 3], LiveKnockoutBracket::confirmedMatchesForStudent($afterSemis, $members, 12));
    }

    public function testByeIsNotAPlayedMatchButAdvancesStudentToNextMatch(): void
    {
        $draw = $this->draw();
        $draw[0]['is_bye'] = 1;
        $draw[0]['user_id_opponent'] = null;
        array_pop($draw);
        $matches = LiveKnockoutBracket::resolve($draw, []);

        self::assertSame([3], LiveKnockoutBracket::confirmedMatchesForStudent($matches, ['1:1' => [11]], 11));
    }
}
