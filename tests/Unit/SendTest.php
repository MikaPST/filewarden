<?php

use FileWarden\Send;
use PHPUnit\Framework\TestCase;

final class SendTest extends TestCase {
	public function test_expiry_and_remaining_access_are_both_required(): void {
		$share = array( 'until' => time() + 60, 'used' => 0, 'limit' => 1 );
		self::assertTrue( Send::active( $share ) );
		$share['used'] = 1;
		self::assertFalse( Send::active( $share ) );
		$share['used'] = 0;
		$share['until'] = time();
		self::assertFalse( Send::active( $share ) );
		self::assertFalse( Send::active( null ) );
	}
}
