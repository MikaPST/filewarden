<?php
namespace FileWarden\Tests;

use FileWarden\BackupArchive;
use FileWarden\EncryptedStream;
use PHPUnit\Framework\TestCase;

/** Deterministic tampering corpus against native authenticated streaming. */
final class AdversarialCryptoTest extends TestCase {
    private function stream(string $bytes='') {
        $stream=fopen('php://temp','w+b');fwrite($stream,$bytes);rewind($stream);return $stream;
    }
    public function test_storage_refuses_bit_flips_truncation_append_and_wrong_file_key(): void {
        $key=random_bytes(32);$plain='private synthetic bytes '.str_repeat('chunk ',14000);
        $input=$this->stream($plain);$output=$this->stream();
        EncryptedStream::transfer($input,$output,strlen($plain),$key,true);rewind($output);$encrypted=stream_get_contents($output);fclose($input);fclose($output);
        $corpus=[substr($encrypted,0,-1),substr($encrypted,0,24),$encrypted.'trailing'];
        for($i=0;$i<64;$i++){ $mutant=$encrypted;$offset=24+($i*997)%(strlen($mutant)-24);$mutant[$offset]=chr(ord($mutant[$offset])^1);$corpus[]=$mutant; }
        foreach($corpus as $bytes){
            $in=$this->stream($bytes);$out=$this->stream();$denied=false;
            try{EncryptedStream::transfer($in,$out,strlen($plain),$key,false);}catch(\RuntimeException $expected){$denied=true;}
            finally{fclose($in);fclose($out);}
            self::assertTrue($denied,'Altered encrypted storage was accepted');
        }
        $in=$this->stream($encrypted);$out=$this->stream();
        try{$this->expectException(\RuntimeException::class);EncryptedStream::transfer($in,$out,strlen($plain),random_bytes(32),false);}
        finally{fclose($in);fclose($out);}
    }
    public function test_backup_frames_refuse_every_sampled_bit_flip_and_incomplete_termination(): void {
        $salt=random_bytes(16);$password='synthetic test password only';$key=BackupArchive::key($password,$salt);
        $stream=$this->stream();$push=BackupArchive::create($stream,$key,$salt);
        BackupArchive::push($stream,$push,'M','synthetic manifest');BackupArchive::push($stream,$push,'N');BackupArchive::push($stream,$push,'Z');
        rewind($stream);$original=stream_get_contents($stream);rewind($stream);$cursor=BackupArchive::open($stream,$password);fclose($stream);
        $corpus=[substr($original,0,-1),$original.'trailing',substr($original,0,56+4+35)];
        for($i=0;$i<64;$i++){ $bytes=$original;$offset=56+($i*17)%(strlen($bytes)-56);$bytes[$offset]=chr(ord($bytes[$offset])^1);$corpus[]=$bytes; }
        foreach($corpus as $bytes){
            $in=$this->stream($bytes);fseek($in,56);$state=$cursor;$denied=false;
            try{for($frame=0;$frame<4;$frame++){[$kind]=BackupArchive::pull($in,$state);if($kind==='Z')break;}}
            catch(\RuntimeException $expected){$denied=true;}
            finally{fclose($in);}
            self::assertTrue($denied,'Altered or truncated backup was accepted');
        }
    }
}
