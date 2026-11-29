<?php
namespace FileWarden\Tests;

use FileWarden\FileValidator;
use PHPUnit\Framework\TestCase;

/** Exercise hostile content against the actual upload validator. */
final class FileValidatorTest extends TestCase {
    private array $files = array();
    private function file( string $bytes ): string {
        $path = tempnam( sys_get_temp_dir(), 'fw-format-' );
        $this->files[] = $path;
        file_put_contents( $path, $bytes );
        return $path;
    }
    private function zip( array $members ): string {
        $path = $this->file( '' );
        $zip = new \ZipArchive();
        $this->assertTrue( $zip->open( $path, \ZipArchive::OVERWRITE ) );
        foreach ( $members as $name => $bytes ) { $zip->addFromString( $name, $bytes ); }
        $zip->close();
        return $path;
    }
    protected function tearDown(): void { foreach ( $this->files as $file ) { if ( is_file( $file ) ) unlink( $file ); } }

    public function test_plain_text_and_csv_are_validated(): void {
        $this->assertSame( 'text/plain', FileValidator::validate( $this->file( "FileWarden document\n" ), 'txt' ) );
        $this->assertSame( 'text/csv', FileValidator::validate( $this->file( "name,value\nfixture,12\n" ), 'csv' ) );
    }
    public function test_active_text_is_refused(): void {
        $this->expectException( \InvalidArgumentException::class );
        FileValidator::validate( $this->file( '<?php echo 1;' ), 'txt' );
    }
    public function test_spreadsheet_formula_is_refused(): void {
        $this->expectException( \InvalidArgumentException::class );
        FileValidator::validate( $this->file( "name,value\nfixture,=HYPERLINK(\"bad\")\n" ), 'csv' );
    }
    public function test_bom_cannot_hide_an_active_csv_formula(): void {
        $this->expectException( \InvalidArgumentException::class );
        FileValidator::validate( $this->file( "\xEF\xBB\xBF=1+1\n" ), 'csv' );
    }
    public function test_zip_is_inspected_and_accepted_without_extraction(): void {
        $path = $this->zip( array( 'documents/fixture.txt' => "A safe attachment\n", 'table.csv' => "name,value\nsample,1\n" ) );
        $before = hash_file( 'sha256', $path );
        $this->assertSame( 'application/zip', FileValidator::validate( $path, 'zip' ) );
        $this->assertSame( $before, hash_file( 'sha256', $path ) );
    }
    public function test_traversal_is_refused(): void {
        $this->expectException( \InvalidArgumentException::class );
        FileValidator::validate( $this->zip( array( '../outside.txt' => 'outside' ) ), 'zip' );
    }
    public function test_self_extracting_executable_disguised_as_zip_is_refused(): void {
        $path = $this->zip(array('safe.txt'=>'A safe document'));
        file_put_contents($path, 'MZ' . str_repeat("\0",62) . file_get_contents($path));
        $this->expectException(\InvalidArgumentException::class);
        FileValidator::validate($path,'zip');
    }
    public function test_windows_paths_are_refused(): void {
        $this->expectException( \InvalidArgumentException::class );
        FileValidator::validate( $this->zip( array( 'C:\\outside.txt' => 'outside' ) ), 'zip' );
    }
    public function test_script_disguised_as_text_is_refused_inside_zip(): void {
        $this->expectException( \InvalidArgumentException::class );
        FileValidator::validate( $this->zip( array( 'fixture.txt' => '<script>alert(1)</script>' ) ), 'zip' );
    }
    public function test_executable_member_is_refused(): void {
        $this->expectException( \InvalidArgumentException::class );
        FileValidator::validate( $this->zip( array( 'payload.php' => '<?php echo 1;' ) ), 'zip' );
    }
    public function test_nested_zip_is_refused(): void {
        $inner = $this->zip( array( 'safe.txt' => 'A safe document' ) );
        $outer = $this->zip( array( 'inner.zip' => file_get_contents( $inner ) ) );
        $this->expectException( \InvalidArgumentException::class );
        FileValidator::validate( $outer, 'zip' );
    }
    public function test_expansion_ratio_is_bounded(): void {
        $this->expectException( \InvalidArgumentException::class );
        FileValidator::validate( $this->zip( array( 'bomb.txt' => str_repeat( 'A', 200000 ) ) ), 'zip' );
    }
    public function test_symbolic_link_is_refused(): void {
        $path = $this->zip( array( 'link.txt' => '/private/file' ) );
        $zip = new \ZipArchive(); $zip->open( $path );
        $zip->setExternalAttributesName( 'link.txt', \ZipArchive::OPSYS_UNIX, 0120777 << 16 ); $zip->close();
        $this->expectException( \InvalidArgumentException::class ); FileValidator::validate( $path, 'zip' );
    }
    public function test_office_packages_are_checked_for_the_correct_format(): void {
        foreach ( array( 'docx' => array('word/document.xml','document','wordprocessingml'), 'xlsx' => array('xl/workbook.xml','workbook','spreadsheetml'), 'pptx' => array('ppt/presentation.xml','presentation','presentationml') ) as $extension => [$part,$root,$namespace] ) {
            $path = $this->zip( array( '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>', $part => '<' . $root . ' xmlns="http://schemas.openxmlformats.org/' . $namespace . '/2006/main"/>' ) );
            $this->assertSame( FileValidator::MIMES[$extension], FileValidator::validate( $path, $extension ) );
        }
        foreach ( array( 'odt', 'ods', 'odp' ) as $extension ) {
            $path = $this->zip( array( 'mimetype' => FileValidator::MIMES[$extension], 'content.xml' => '<office:document-content xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"/>' ) );
            $this->assertSame( FileValidator::MIMES[$extension], FileValidator::validate( $path, $extension ) );
        }
    }
    public function test_office_macro_content_is_refused(): void {
        $path = $this->zip( array( '[Content_Types].xml' => '<Types/>', 'word/document.xml' => '<document/>', 'word/vbaProject.bin' => 'macro' ) );
        $this->expectException( \InvalidArgumentException::class ); FileValidator::validate( $path, 'docx' );
    }
    public function test_office_external_relations_are_refused(): void {
        $path = $this->zip( array( '[Content_Types].xml' => '<Types/>', 'word/document.xml' => '<document/>', 'word/_rels/document.xml.rels' => '<Relationship TargetMode="External"/>' ) );
        $this->expectException( \InvalidArgumentException::class ); FileValidator::validate( $path, 'docx' );
    }
    public function test_budget_is_shared_with_nested_office_containers(): void {
        $office = $this->zip( array( '[Content_Types].xml' => '<Types/>', 'word/document.xml' => '<document>' . bin2hex( random_bytes( 500 ) ) . '</document>' ) );
        $outer = $this->zip( array( 'document.docx' => file_get_contents( $office ) ) );
        $budget = array( 'bytes' => filesize( $office ) + 10, 'entries' => 100 );
        $this->expectException( \InvalidArgumentException::class ); FileValidator::validate( $outer, 'zip', false, $budget );
    }
    public function test_malformed_office_xml_is_refused(): void {
        $path = $this->zip(array('[Content_Types].xml'=>'<Types/>','word/document.xml'=>'<document>broken'));
        $this->expectException(\InvalidArgumentException::class); FileValidator::validate($path,'docx');
    }
    public function test_aliased_odf_scripts_are_refused(): void {
        $path = $this->zip(array('mimetype'=>FileValidator::MIMES['odt'],'content.xml'=>'<o:document-content xmlns:o="urn:oasis:names:tc:opendocument:xmlns:office:1.0"><o:scripts/></o:document-content>'));
        $this->expectException(\InvalidArgumentException::class); FileValidator::validate($path,'odt');
    }
    public function test_word_dde_fields_are_refused(): void {
        $path = $this->zip(array('[Content_Types].xml'=>'<Types/>','word/document.xml'=>'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:instrText>DDEAUTO command</w:instrText></w:document>'));
        $this->expectException(\InvalidArgumentException::class); FileValidator::validate($path,'docx');
    }
    public function test_utf16_xml_cannot_hide_external_relationships(): void {
        $xml = '<?xml version="1.0" encoding="UTF-16"?><Relationships><Relationship TargetMode="External"/></Relationships>';
        $encoded = "\xFF\xFE" . mb_convert_encoding($xml,'UTF-16LE','UTF-8');
        $path = $this->zip(array('[Content_Types].xml'=>'<Types/>','word/document.xml'=>'<document/>','_rels/.rels'=>$encoded));
        $this->expectException(\InvalidArgumentException::class); FileValidator::validate($path,'docx');
    }
    public function test_odf_external_formula_is_refused(): void {
        $path = $this->zip(array('mimetype'=>FileValidator::MIMES['ods'],'content.xml'=>'<o:document-content xmlns:o="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:t="urn:oasis:names:tc:opendocument:xmlns:table:1.0"><t:table-cell t:formula="of:=WEBSERVICE(&quot;https://example.test&quot;)"/></o:document-content>'));
        $this->expectException(\InvalidArgumentException::class); FileValidator::validate($path,'ods');
    }
    public function test_odf_external_embedded_content_is_refused(): void {
        $path = $this->zip(array('mimetype'=>FileValidator::MIMES['odt'],'content.xml'=>'<o:document-content xmlns:o="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:x="http://www.w3.org/1999/xlink"><o:section x:href="file:///private/secret"/></o:document-content>'));
        $this->expectException(\InvalidArgumentException::class); FileValidator::validate($path,'odt');
    }

    private function presentation(array $members): string {
        return $this->zip(array_merge([
            '[Content_Types].xml'=>'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>',
            'ppt/presentation.xml'=>'<p:presentation xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"/>',
        ],$members));
    }

    private function wdp(): string {
        // Minimal bounded JPEG XR directory and opaque plane, not a decoder fixture.
        return "II\xBC\x01" . pack('Vv',8,2)
            . pack('vvVV',0xbcc0,4,1,38)
            . pack('vvVV',0xbcc1,4,1,8)
            . pack('V',0) . "WMPHOTO\0";
    }

    public function test_static_office_svg_and_wdp_preserve_package_bytes(): void {
        $svg='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><style>.Office_Fill { fill:#E7E6E6; }</style><defs/><path class="Office_Fill" d="M0 0L24 24" fill-opacity="0.5"/></svg>';
        $path=$this->presentation(['ppt/media/icon.svg'=>$svg,'ppt/media/image.wdp'=>$this->wdp()]);
        $before=hash_file('sha256',$path);
        $this->assertSame(FileValidator::MIMES['pptx'],FileValidator::validate($path,'pptx'));
        $this->assertSame($before,hash_file('sha256',$path));
    }

    /** @dataProvider unsafe_svg */
    public function test_office_svg_rejects_active_and_unsupported_content(string $svg): void {
        $path=$this->presentation(['ppt/media/icon.svg'=>$svg]);
        $this->expectException(\InvalidArgumentException::class);
        FileValidator::validate($path,'pptx');
    }

    public static function unsafe_svg(): array {
        $wrap=static fn($inside)=>'<svg xmlns="http://www.w3.org/2000/svg">'.$inside.'</svg>';
        return [
            [$wrap('<script>alert(1)</script>')],
            ['<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'],
            [$wrap('<foreignObject><html xmlns="http://www.w3.org/1999/xhtml"/></foreignObject>')],
            [$wrap('<image href="https://example.test/pixel.png"/>')],
            [$wrap('<use xmlns:x="http://www.w3.org/1999/xlink" x:href="file:///private"/>')],
            [$wrap('<animate attributeName="href" values="javascript:alert(1)"/>')],
            [$wrap('<style>@import "https://example.test/style.css";</style>')],
            [$wrap('<style>.x { fill:url(https://example.test/x); }</style>')],
            [$wrap('<style>.x { f\\69ll:red; }</style>')],
            [$wrap('<path fill="url(#x)"/>')],
            [$wrap('<path style="fill:red"/>')],
            [$wrap('<path xmlns:e="urn:evil" e:onload="alert(1)"/>')],
            [$wrap('<e:path xmlns:e="urn:evil"/>')],
            ['<!DOCTYPE svg [<!ENTITY ext SYSTEM "file:///private">]>'.$wrap('<title>&ext;</title>')],
            ['<?xml-stylesheet href="https://example.test/style.css"?>'.$wrap('')],
            ['<svg xmlns="http://www.w3.org/2000/svg"><path>'],
            ["\xFF\xFE".mb_convert_encoding($wrap('<script/>'),'UTF-16LE','UTF-8')],
            [$wrap('<path fill="u&#114;l(https://example.test/x)"/>')],
        ];
    }

    /** @dataProvider invalid_wdp */
    public function test_office_wdp_rejects_malformed_containers(string $bytes): void {
        $path=$this->presentation(['ppt/media/image.wdp'=>$bytes]);
        $this->expectException(\InvalidArgumentException::class);
        FileValidator::validate($path,'pptx');
    }

    public static function invalid_wdp(): array {
        $valid="II\xBC\x01".pack('Vv',8,2).pack('vvVV',0xbcc0,4,1,38).pack('vvVV',0xbcc1,4,1,8).pack('V',0)."WMPHOTO\0";
        return [
            ['<script/>'],["II\xBC\x01".pack('V',0xffffffff)],
            [substr($valid,0,20)],
            [substr_replace($valid,pack('V',0xffffffff),18,4)],
            [substr_replace($valid,pack('V',0xffffffff),30,4)],
            [substr_replace($valid,'MZBAD!!!',38,8)],
            [substr_replace($valid,pack('V',8),34,4)],
        ];
    }

    public function test_svg_exception_does_not_enable_standalone_or_generic_zip_imports(): void {
        $svg='<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0"/></svg>';
        foreach (['svg'=>$this->file($svg),'zip'=>$this->zip(['ppt/media/image.svg'=>$svg])] as $extension=>$path) {
            try { FileValidator::validate($path,$extension); self::fail('Standalone/generic archive SVG was accepted.'); }
            catch (\InvalidArgumentException $expected) { $this->assertNotEmpty($expected->getMessage()); }
        }
    }

    public function test_svg_exception_is_limited_to_office_media_paths(): void {
        $path=$this->presentation(['ppt/other.svg'=>'<svg xmlns="http://www.w3.org/2000/svg"/>']);
        $this->expectException(\InvalidArgumentException::class);
        FileValidator::validate($path,'pptx');
    }

    public function test_office_svg_has_a_separate_xml_size_limit(): void {
        $path=$this->presentation(['ppt/media/image.svg'=>'<svg xmlns="http://www.w3.org/2000/svg"><desc>'.str_repeat('A',2097152).'</desc></svg>']);
        $zip=new \ZipArchive();$zip->open($path);$zip->setCompressionName('ppt/media/image.svg',\ZipArchive::CM_STORE);$zip->close();
        $this->expectException(\InvalidArgumentException::class);
        FileValidator::validate($path,'pptx');
    }
}
