<?php
use FileWarden\PublicAssets;
use PHPUnit\Framework\TestCase;

final class PublicAssetsTest extends TestCase {
    public function test_private_pages_cannot_load_the_admin_editor(): void {
        $this->expectException(InvalidArgumentException::class);
        PublicAssets::script('send');
    }

    public function test_script_path_is_not_interpolated_from_input(): void {
        $this->expectException(InvalidArgumentException::class);
        PublicAssets::script('../wp-config');
    }

    public function test_unapproved_stylesheet_fails_before_queueing(): void {
        $this->expectException(InvalidArgumentException::class);
        PublicAssets::styles('admin');
    }

    public function test_module_attribute_only_applies_to_the_viewer(): void {
        $other = ['type'=>'text/javascript','id'=>'other-js','src'=>'/other.js'];
        self::assertSame($other, PublicAssets::viewer_attributes($other));
        self::assertSame([], PublicAssets::viewer_attributes([]));
        $viewer = ['id'=>'filewarden-public-viewer-js','src'=>'/viewer.mjs','nonce'=>'test'];
        self::assertSame($viewer + ['type'=>'module'], PublicAssets::viewer_attributes($viewer));
    }
}
