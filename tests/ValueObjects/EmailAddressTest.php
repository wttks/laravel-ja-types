<?php

namespace Wttks\JaTypes\Tests\ValueObjects;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Wttks\JaTypes\Rules;
use Wttks\JaTypes\ValueObjects\EmailAddress;

class EmailAddressTest extends TestCase
{
    public function test_小文字にして受け入れる(): void
    {
        $this->assertSame('taro@example.co.jp', EmailAddress::of(' Taro@Example.co.jp ')->value());
    }

    public function test_形式が違うものは無効(): void
    {
        $this->expectException(InvalidArgumentException::class);
        EmailAddress::of('taro@');
    }

    /**
     * v1.3 までは不正な UTF-8 を mb_strtolower が置換文字に変え、
     * "taro\xFF@example.co.jp" が taro?@example.co.jp として通っていた（設定次第で不正バイトが消える・0 になる）。
     */
    public function test_不正なUTF8は置換文字の設定にかかわらず無効(): void
    {
        $saved = mb_substitute_character();
        try {
            foreach ([0x3F, 'none', 0x30, 'long'] as $setting) {
                mb_substitute_character($setting);
                foreach (["taro\xFF@example.co.jp", "taro@exa\xFFmple.co.jp"] as $input) {
                    try {
                        EmailAddress::of($input);
                        $this->fail('不正な UTF-8 が通ってしまった（設定: '.var_export($setting, true).'）');
                    } catch (InvalidArgumentException $e) {
                        // 不正な UTF-8 は入力値の一部（置き換えたものも含む）もエラー文に入れない
                        $this->assertSame('メールアドレスの形式が正しくありません', $e->getMessage());
                    }
                }
            }
        } finally {
            mb_substitute_character($saved);
        }
    }

    public function test_ルール経由でも不正なUTF8は入力エラー(): void
    {
        $failed = false;
        (new Rules\EmailAddress)->validate('email', "taro\xFF@example.co.jp", function () use (&$failed) {
            $failed = true;
        });
        $this->assertTrue($failed);
    }

    public function test_空は空の文言でエラー(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('メールアドレスは空にできません');
        EmailAddress::of('  ');
    }

    public function test_小文字にするとASCIIになる文字も弾く(): void
    {
        // ケルビン記号 U+212A は小文字にすると k になる。小文字化の後で判定すると kei@example.com として通っていた
        foreach (["\u{212A}ei@Example.com", "taro@\u{212A}.co.jp", "İ@example.com", "taro@ｅxample.com"] as $input) {
            try {
                EmailAddress::of($input);
                $this->fail('通ってしまった入力: '.$input);
            } catch (InvalidArgumentException $e) {
                // 文言は v1.3 と同じ形（入力値を小文字にして末尾に付ける）
                $this->assertSame('メールアドレスの形式が正しくありません: '.mb_strtolower(trim($input), 'UTF-8'), $e->getMessage());
            }
        }
    }

    public function test_内部エンコーディングがUTF8以外でも同じ結果(): void
    {
        $savedEnc = mb_internal_encoding();
        $savedSub = mb_substitute_character();
        try {
            // UTF-16LE では mb_strtolower（エンコーディング指定なし）が ASCII も小文字にしない
            mb_internal_encoding('UTF-16LE');
            $this->assertSame('a@b.co', EmailAddress::of('A@B.co')->value());
            mb_internal_encoding('SJIS-win');
            mb_substitute_character('none');
            $this->assertSame('kei@example.com', EmailAddress::of('Kei@Example.com')->value());
            // SJIS-win として読むと「あ」になるバイト列。UTF-8 としては不正なので弾く
            $this->expectException(InvalidArgumentException::class);
            EmailAddress::of("a\x82\xA0@example.com");
        } finally {
            mb_internal_encoding($savedEnc);
            mb_substitute_character($savedSub);
        }
    }
}
