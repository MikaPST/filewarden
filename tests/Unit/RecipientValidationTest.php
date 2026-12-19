<?php
use FileWarden\ByteRange;
use FileWarden\RecipientKeys;
use FileWarden\Send;
use PHPUnit\Framework\TestCase;

final class RecipientValidationTest extends TestCase {
    public function test_text_is_literal_and_bounded_in_bytes(): void {
        foreach (["  %20 + <b>élève</b>\r\n\t ", str_repeat('é',16000)] as $text) {
            self::assertSame($text, Send::plain_text($text));
        }
        foreach ([null, false, 1, [], '', "\0", "a\x1Fb", "\x7F", "\u{0085}", "\xC3", str_repeat('é',16001)] as $invalid) {
            try {
                Send::plain_text($invalid);
                self::fail('Invalid input accepted');
            } catch (DomainException $error) {
                self::assertSame('', $error->getMessage());
            }
        }
    }

    public function test_malformed_seeds_never_get_a_legacy_content_key(): void {
        foreach ([null, false, 1, [], '', str_repeat('a', 63), str_repeat('g', 64), str_repeat('a', 64)."\n"] as $seed) {
            try {
                RecipientKeys::text_key(['link_seed' => $seed]);
                self::fail('Malformed seed accepted');
            } catch (DomainException $error) {
                self::assertSame('', $error->getMessage());
            }
        }
    }

    public function test_independent_credentials(): void {
        $first = RecipientKeys::generate();
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $first);
        self::assertNotSame($first, RecipientKeys::generate());
    }

    public function test_overlong_byte_range_is_rejected_before_parsing(): void {
        self::assertSame([0,5], ByteRange::parse('bytes=0-5', 9));
        $this->expectException(InvalidArgumentException::class);
        ByteRange::parse('bytes='.str_repeat('0',127).'-5', 9);
    }
}
