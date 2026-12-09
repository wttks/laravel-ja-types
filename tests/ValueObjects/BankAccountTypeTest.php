<?php

namespace Wttks\JaTypes\Tests\ValueObjects;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Wttks\JaTypes\ValueObjects\BankAccountType;

class BankAccountTypeTest extends TestCase
{
    public function test_コード1で普通口座を受け入れる(): void
    {
        $t = BankAccountType::of('1');
        $this->assertSame('1', $t->code());
        $this->assertSame('普通', $t->label());
    }

    public function test_コード2で当座口座を受け入れる(): void
    {
        $t = BankAccountType::of('2');
        $this->assertSame('当座', $t->label());
    }

    public function test_コード4で貯蓄口座を受け入れる(): void
    {
        $t = BankAccountType::of('4');
        $this->assertSame('貯蓄', $t->label());
    }

    public function test_名称で指定できる(): void
    {
        $t = BankAccountType::of('普通');
        $this->assertSame('1', $t->code());
    }

    public function test_無効なコードは拒否(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BankAccountType::of('3');
    }

    public function test_前後の全角空白を除いて受け入れる(): void
    {
        $this->assertSame('1', BankAccountType::of('　普通　')->code());
        $this->assertSame('2', BankAccountType::of(' 当座　')->code());
    }

    public function test_内部エンコーディングがUTF8以外でも受け入れる(): void
    {
        $saved = mb_internal_encoding();
        try {
            mb_internal_encoding('SJIS-win');
            $this->assertSame('1', BankAccountType::of('普通')->code());
            $this->assertSame('4', BankAccountType::of('４')->code());
        } finally {
            mb_internal_encoding($saved);
        }
    }

    public function test_名称や記号の前後以外に何か付いたものは弾く(): void
    {
        $inputs = [
            '普 通', '普　通', '普通口座', '普通預金', '普', 'ふつう', 'ﾌﾂｳ', '3', '0', '11', '01', '+1', '1.0', '①',
            "普通\u{00A0}", "\u{00A0}1", "\u{FEFF}普通", "\u{200B}普通", "普通\u{2003}",
            // 全角空白の内側の NUL（2回目の trim() で消えて通っていた）
            "　\0普通", "　\0　1", "　普通\0　", "　\0普通　",
            // 全角空白の内側のタブ・改行（2回目の trim() は半角空白だけを除く）
            "　\t普通", "　\n1", "普通\r　",
        ];
        foreach ($inputs as $input) {
            try {
                BankAccountType::of($input);
                $this->fail('通ってしまった入力: '.json_encode($input, JSON_UNESCAPED_UNICODE));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        // 元の入力の前後の NUL は従来どおり trim() で消える
        $this->assertSame('1', BankAccountType::of("\0普通\0")->code());
    }

    public function test_不正なUTF8は置換文字の設定にかかわらず弾く(): void
    {
        // 設定次第で不正バイトが消える・空白や数字に化けて、有効な種別として通っていた
        $saved = mb_substitute_character();
        try {
            foreach ([0x3F, 'none', 0x20, 0x31, 'long'] as $setting) {
                mb_substitute_character($setting);
                foreach (["普通\xFF", "普\xFF通", "\xFF1", "1\xE3\x81", "4\xC0\xAF", "\xFF", "1\xFF"] as $input) {
                    try {
                        BankAccountType::of($input);
                        $this->fail('通ってしまった（設定: '.var_export($setting, true).'）');
                    } catch (InvalidArgumentException $e) {
                        $this->assertTrue(mb_check_encoding($e->getMessage(), 'UTF-8'));
                    }
                }
            }
        } finally {
            mb_substitute_character($saved);
        }
    }

    public function test_元の入力の両端はtrimが除く文字を除いてから全角空白を除く(): void
    {
        // 仕様の固定（2026-12-09 のレビュー4巡目で確認）。v1.3 はエラー
        $this->assertSame('1', BankAccountType::of("\t　普通　\r")->code());
        $this->assertSame('1', BankAccountType::of("\0　普通　\0")->code());
    }
}
