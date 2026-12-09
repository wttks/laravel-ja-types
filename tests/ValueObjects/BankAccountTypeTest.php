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

    public function test_内部エンコーディングがUTF8以外でも結果は同じ(): void
    {
        $saved = mb_internal_encoding();
        try {
            mb_internal_encoding('SJIS-win');
            $this->assertSame('1', BankAccountType::of('普通')->code());
            $this->assertSame('4', BankAccountType::of('4')->code());
        } finally {
            mb_internal_encoding($saved);
        }
    }

    public function test_名称やコードと一致しないものは弾く(): void
    {
        $inputs = [
            '普 通', '普　通', '普通口座', '普通預金', '普', 'ふつう', 'ﾌﾂｳ', '3', '0', '11', '01', '+1', '1.0', '①',
            "普通\u{00A0}", "\u{00A0}1", "\u{FEFF}普通", "\u{200B}普通", "普通\u{2003}",
            // 全角空白の内側の NUL（v1.4.0 の途中の版で、2回目の trim() により消えて通っていた）
            "　\0普通", "　\0　1", "　普通\0　", "　\0普通　",
            // 全角空白の内側のタブ・改行（v1.4.0 の途中の版で、並び順によって結果が変わっていた）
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
                        // 不正な UTF-8 は入力値の一部（置き換えたものも含む）もエラー文に入れない
                        $this->assertSame('口座種別は 普通/当座/貯蓄 のいずれかで入力してください', $e->getMessage());
                    }
                }
            }
        } finally {
            mb_substitute_character($saved);
        }
    }

    public function test_完全一致だけを受け入れ前後の空白や全角は弾く(): void
    {
        // 前後の空白の除去や全角→半角は呼び出し側の正規化に任せる（2026-12-09 決定）。v1.3 は以下の一部を通していた
        $inputs = [
            '１', '２', '４', ' 普通', '普通 ', "\t普通", "普通\n", "\0普通", '　普通　', ' 当座　', "\t　普通　\r", '1 ', ' 1',
        ];
        foreach ($inputs as $input) {
            try {
                BankAccountType::of($input);
                $this->fail('通ってしまった入力: '.json_encode($input, JSON_UNESCAPED_UNICODE));
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('口座種別は 普通/当座/貯蓄 のいずれかで入力してください', $e->getMessage());
            }
        }
        foreach (['1' => '1', '2' => '2', '4' => '4', '普通' => '1', '当座' => '2', '貯蓄' => '4'] as $input => $code) {
            $this->assertSame($code, BankAccountType::of((string) $input)->code());
        }
    }

    public function test_正しい値の前後どちらか一方に空白や制御文字が付いたものは弾く(): void
    {
        // 前・後のどちらか片方だけを除く実装（rtrim や ltrim）に戻ったときに捕まえるため、6値 × 前後 × 文字の総当たりにする
        $edges = [' ', "\t", "\n", "\r", "\v", "\f", "\0", '　', "\u{00A0}", "\u{FEFF}", "\u{200B}"];
        foreach (['1', '2', '4', '普通', '当座', '貯蓄'] as $valid) {
            foreach ($edges as $edge) {
                foreach ([$edge.$valid, $valid.$edge] as $input) {
                    try {
                        BankAccountType::of($input);
                        $this->fail('通ってしまった入力: '.json_encode($input, JSON_UNESCAPED_UNICODE));
                    } catch (InvalidArgumentException) {
                        $this->addToAssertionCount(1);
                    }
                }
            }
        }
    }

    public function test_正しいUTF8の入力はエラー文に入力値を入れる(): void
    {
        // エラー文のひな型は v1.3 から変えていない
        foreach (['3' => '3', ' 普通' => ' 普通', '１' => '１'] as $input => $shown) {
            try {
                BankAccountType::of((string) $input);
                $this->fail('通ってしまった入力: '.$input);
            } catch (InvalidArgumentException $e) {
                $this->assertSame("口座種別は 普通/当座/貯蓄 のいずれかで入力してください: {$shown}", $e->getMessage());
            }
        }
    }

    public function test_文字列化すると名称になり_同じ種別だけが等しい(): void
    {
        $this->assertSame('普通', (string) BankAccountType::of('1'));
        $this->assertSame('当座', (string) BankAccountType::of('当座'));
        $this->assertSame('貯蓄', (string) BankAccountType::of('4'));
        $this->assertTrue(BankAccountType::of('1')->equals(BankAccountType::of('普通')));
        $this->assertFalse(BankAccountType::of('1')->equals(BankAccountType::of('2')));
        $this->assertFalse(BankAccountType::of('当座')->equals(BankAccountType::of('貯蓄')));
    }
}
