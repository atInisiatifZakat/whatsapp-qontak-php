<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Tests\RateLimit;

use PHPUnit\Framework\TestCase;
use Inisiatif\WhatsappQontakPhp\RateLimit\Throttle;

final class ThrottleTest extends TestCase
{
    private int $now = 1_000_000_000;

    public function test_sends_are_allowed_up_to_the_limit_per_window(): void
    {
        $throttle = $this->throttle(limit: 3);

        $this->assertNull($throttle->acquire());
        $this->assertNull($throttle->acquire());
        $this->assertNull($throttle->acquire());
        $this->assertSame(1, $throttle->acquire());

        $this->now++;

        $this->assertNull($throttle->acquire(), 'a new window starts with a fresh budget');
    }

    public function test_wait_is_the_time_left_in_the_window(): void
    {
        $throttle = $this->throttle(limit: 1, window: 10);
        $this->now = 1_000_000_003;

        $this->assertNull($throttle->acquire());
        $this->assertSame(7, $throttle->acquire());
    }

    public function test_bulk_only_uses_its_share_and_leaves_room_for_transactional(): void
    {
        $throttle = $this->throttle(limit: 4, bulkShare: 0.5);

        $this->assertSame(2, $throttle->bulkLimit());
        $this->assertNull($throttle->acquire(bulk: true));
        $this->assertNull($throttle->acquire(bulk: true));
        $this->assertSame(1, $throttle->acquire(bulk: true), 'bulk share used up');

        $this->assertNull($throttle->acquire());
        $this->assertNull($throttle->acquire());
        $this->assertSame(1, $throttle->acquire(), 'whole budget used up');
    }

    public function test_bulk_share_is_at_least_one(): void
    {
        $this->assertSame(1, $this->throttle(limit: 1, bulkShare: 0.1)->bulkLimit());
    }

    public function test_pause_blocks_every_send_until_it_ends(): void
    {
        $throttle = $this->throttle(limit: 100);

        $throttle->pause(5);

        $this->assertSame(5, $throttle->pausedFor());
        $this->assertSame(5, $throttle->acquire());
        $this->assertSame(5, $throttle->acquire(bulk: true));

        $this->now += 5;

        $this->assertNull($throttle->pausedFor());
        $this->assertNull($throttle->acquire());
    }

    public function test_a_shorter_pause_does_not_cut_a_longer_one(): void
    {
        $throttle = $this->throttle(limit: 100);

        $throttle->pause(30);
        $throttle->pause(2);

        $this->assertSame(30, $throttle->pausedFor());
    }

    public function test_from_array(): void
    {
        $throttle = Throttle::fromArray(new ArrayCounterStore(), [
            'rate_limit' => 40,
            'bulk_share' => 0.25,
        ]);

        $this->assertSame(10, $throttle->bulkLimit());
    }

    private function throttle(int $limit, int $window = 1, float $bulkShare = 0.5): Throttle
    {
        return new Throttle(new ArrayCounterStore(), $limit, $window, $bulkShare, 'test', fn (): int => $this->now);
    }
}
