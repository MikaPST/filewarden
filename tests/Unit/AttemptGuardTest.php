<?php
use FileWarden\AttemptGuard;
use PHPUnit\Framework\TestCase;

final class AttemptGuardTest extends TestCase {
    public function test_threshold_sliding_window_and_fixed_expiry(): void {
        if (!defined('MINUTE_IN_SECONDS')) define('MINUTE_IN_SECONDS', 60);
        $rule = ['limit'=>3, 'window'=>1, 'duration'=>2];
        $row = AttemptGuard::advance([], $rule, 1000);
        $row = AttemptGuard::advance($row, $rule, 1050);
        $row = AttemptGuard::advance($row, $rule, 1060);
        self::assertFalse($row['blocked']);
        self::assertSame([1050,1060], $row['times']);
        $row = AttemptGuard::advance($row, $rule, 1070);
        self::assertTrue($row['blocked']);
        self::assertSame(1190, $row['until']);
        self::assertSame($row, AttemptGuard::advance($row, $rule, 1189));
        self::assertSame([1190], AttemptGuard::advance($row, $rule, 1190)['times']);
        self::assertFalse(AttemptGuard::DEFAULTS['enabled']);
    }
}
