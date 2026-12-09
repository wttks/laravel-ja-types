<?php

namespace Wttks\JaTypes\Tests\ValueObjects;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Wttks\JaTypes\ValueObjects\CorporateNumber;

class CorporateNumberTest extends TestCase
{
    // 正常値は buildValid() で作る。一次情報の例（国税庁 checkdigit.pdf）は test_国税庁の計算例 で確かめる

    public function test_有効な法人番号を受け入れる(): void
    {
        // チェックデジット: 9 - (sum mod 9) で計算済みの値
        // 2345678901234 → sum計算して先頭に正しいチェックデジットを付与
        $valid = self::buildValid('234567890123');
        $cn = CorporateNumber::of($valid);
        $this->assertSame($valid, $cn->value());
    }

    public function test_formatted_でハイフン区切りを返す(): void
    {
        $valid = self::buildValid('234567890123');
        $cn = CorporateNumber::of($valid);
        $this->assertMatchesRegularExpression('/^\d{1}-\d{4}-\d{4}-\d{4}$/', $cn->formatted());
    }

    public function test_12桁は無効(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CorporateNumber::of('123456789012');
    }

    public function test_チェックデジット不一致は無効(): void
    {
        $this->expectException(InvalidArgumentException::class);
        // 先頭を意図的に間違える
        $valid = self::buildValid('234567890123');
        $wrong = ((int) $valid[0] === 9 ? '0' : '9').substr($valid, 1);
        CorporateNumber::of($wrong);
    }

    public function test_ハイフン区切りを受け入れる(): void
    {
        $valid = self::buildValid('234567890123');
        $hyphenated = substr($valid, 0, 1).'-'.substr($valid, 1, 4).'-'.substr($valid, 5, 4).'-'.substr($valid, 9, 4);
        $cn = CorporateNumber::of($hyphenated);
        $this->assertSame($valid, $cn->value());
    }

    public function test_チェックデジットが9になる番号を受け入れ0にした番号は弾く(): void
    {
        // 基礎番号 000000000009: 合計 9 → 9 - (9 mod 9) = 9。v1.3 までは 9 を 0 に置き換えていて逆の結果だった
        $this->assertSame('9000000000009', CorporateNumber::of('9000000000009')->value());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('チェックデジット');
        CorporateNumber::of('0000000000009');
    }

    public function test_国税庁の計算例どおりに判定する(): void
    {
        // https://www.houjin-bangou.nta.go.jp/documents/checkdigit.pdf の例: 基礎番号 700110005901 → 8
        $this->assertSame('8700110005901', CorporateNumber::of('8700110005901')->value());
        // 先頭を 9 にしたものは弾く（「9 なら通す」のような変更を捕まえる）
        foreach (['9700110005901', '0700110005901', '1700110005901'] as $wrong) {
            try {
                CorporateNumber::of($wrong);
                $this->fail('通ってしまった: '.$wrong);
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('チェックデジット', $e->getMessage());
            }
        }
    }

    public function test_実在の法人番号を受け入れる(): void
    {
        // 国税庁の法人番号（公表情報）
        $this->assertSame('7000012050002', CorporateNumber::of('7000012050002')->value());
    }

    /** テスト用: 12桁の基礎番号から正しいチェックデジット付き13桁を生成 */
    private static function buildValid(string $base12): string
    {
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $d = (int) $base12[$i];
            // 配列インデックス i に対する右からの位置: 12 - i
            $weight = ((12 - $i) % 2 === 0) ? 2 : 1;
            $sum += $d * $weight;
        }
        // 国税庁の定義どおり 1〜9（9 を 0 にしない）
        $check = 9 - ($sum % 9);

        return (string) $check.$base12;
    }
}
