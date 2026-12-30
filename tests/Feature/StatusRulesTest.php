<?php

namespace Tests\Feature;

use App\Domain\Collaboration\CardStyle;
use App\Domain\Collaboration\Reputation;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Creators' statuses (Member, Insider, Club, City Elite), the card styles they unlock and card numbers. */
class StatusRulesTest extends TestCase
{
    /** @return list<array{positive: bool, partner: int, at: Carbon}> */
    private function ratings(int $positive, int $negative, int $brands, ?Carbon $at = null): array
    {
        $out = [];
        for ($i = 0; $i < $positive + $negative; $i++) {
            $out[] = ['positive' => $i < $positive, 'partner' => $i % $brands + 1, 'at' => $at ?? now()->subWeek()];
        }

        return $out;
    }

    public function test_each_status_needs_every_rule(): void
    {
        $this->assertSame('member', Reputation::standing([], 0)['status']);
        $this->assertSame('member', Reputation::standing($this->ratings(4, 0, 4), 4)['status']);  // too few
        $this->assertSame('insider', Reputation::standing($this->ratings(4, 1, 1), 5)['status']); // 80%
        $this->assertSame('member', Reputation::standing($this->ratings(7, 2, 3), 9)['status']);  // 77%

        $this->assertSame('club', Reputation::standing($this->ratings(15, 0, 5), 15)['status']);
        $this->assertSame('insider', Reputation::standing($this->ratings(15, 0, 4), 15)['status']); // four brands
        $this->assertSame('insider', Reputation::standing($this->ratings(14, 2, 8), 16)['status']); // 87%

        $this->assertSame('city_elite', Reputation::standing($this->ratings(29, 1, 10), 30)['status']);
        $this->assertSame('club', Reputation::standing($this->ratings(29, 1, 9), 30)['status']);    // nine brands
        $this->assertSame('club', Reputation::standing($this->ratings(28, 2, 10), 30)['status']);   // 93%
        $this->assertSame('club', Reputation::standing($this->ratings(30, 0, 10), 30, 1)['status']); // a no-show
        $this->assertSame('club', Reputation::standing($this->ratings(30, 0, 10, now()->subMonths(7)), 30)['status']); // not active

        $elite = Reputation::standing($this->ratings(30, 0, 10), 30);
        $this->assertSame(['tier' => 'city_elite', 'label' => 'City Elite'], $elite['badge']);
        $this->assertSame('City Elite', Reputation::words($elite));
        $this->assertNull(Reputation::standing([], 0)['badge']);
        $this->assertSame('Member', Reputation::words(Reputation::standing([], 0)));
    }

    public function test_styles_unlock_by_status_and_fall_back_when_it_drops(): void
    {
        $this->assertSame(['standard'], CardStyle::finishesFor('member'));
        $this->assertSame(['matte'], CardStyle::shimmersFor('member'));
        $this->assertSame(['matte', 'sheen', 'holo'], CardStyle::shimmersFor('club'));
        $this->assertSame(User::CARD_FINISHES, CardStyle::finishesFor('city_elite'));
        $this->assertSame(User::CARD_SHIMMERS, CardStyle::shimmersFor('city_elite'));

        $user = new User(['card_finish' => 'gold', 'card_shimmer' => 'sheen']);
        $this->assertSame(['finish' => 'standard', 'shimmer' => 'sheen'], CardStyle::shown($user, 'insider'));
        $this->assertSame(['finish' => 'gold', 'shimmer' => 'sheen'], CardStyle::shown($user, 'city_elite'));
    }

    public function test_card_numbers_follow_a_pattern_and_carry_a_check_digit(): void
    {
        $shapes = [];
        for ($i = 0; $i < 400; $i++) {
            $n = User::newCardNumber();
            $this->assertTrue(User::isCardNumber($n), $n);
            $this->assertNotContains($n[0], ['0', '2']);
            [$a, $b, $c] = str_split(substr($n, 0, 3));
            $shapes[$a === $b ? ($b === $c ? 'aaaa' : 'aabb') : 'abab'] = true;
        }
        $this->assertCount(3, $shapes);
        $this->assertSame('3', User::luhnDigit('7992739871'));

        $n = User::newCardNumber();
        $typo = substr($n, 0, 5).(((int) $n[5] + 1) % 10).substr($n, 6);
        $this->assertFalse(User::isCardNumber($typo));
        $this->assertFalse(User::isCardNumber('12345678'));
    }
}
