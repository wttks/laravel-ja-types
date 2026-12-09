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
                        $this->assertTrue(mb_check_encoding($e->getMessage(), 'UTF-8'));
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
}
