<?php

use FileWarden\Receive;
use PHPUnit\Framework\TestCase;

final class ReceiveTest extends TestCase {
	public function test_only_open_unexpired_deposits_accept_files(): void {
		self::assertFalse( Receive::active( null ) );
		self::assertFalse( Receive::active( array( 'until' => time() ) ) );
		self::assertFalse( Receive::active( array( 'until' => time() + 60, 'closed' => true ) ) );
		self::assertTrue( Receive::active( array( 'until' => time() + 60, 'closed' => false ) ) );
	}

	public function test_extra_formats_extend_the_receive_allowlist_only(): void {
		$default = Receive::formats( array() );
		self::assertContains( 'zip', $default );
		self::assertNotContains( 'csv', $default );
		$extra = Receive::formats( array( 'extra' => true ) );
		self::assertContains( 'csv', $extra );
		self::assertNotContains( 'svg', $extra );
		self::assertNotContains( 'docm', $extra );
	}
}
