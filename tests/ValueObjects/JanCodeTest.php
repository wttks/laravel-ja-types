<?php

namespace Wttks\JaTypes\Tests\ValueObjects;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Wttks\JaTypes\ValueObjects\JanCode;

class JanCodeTest extends TestCase
{
    public function test_有効な13桁JANコードを受け入れる(): void
    {
        // 4901234567894 (実在サンプル形式)
        $jan = JanCode::of('4901234567894');
        $this->assertSame('4901234567894', $jan->value());
        $this->assertSame(13, $jan->length());
    }

    public function test_有効な8桁JANコードを受け入れる(): void
    {
        // 4901234|7: 右端から 4*3+3*1+2*3+1*1+0*3+9*1+4*3 = 12+3+6+1+0+9+12 = 43 → 10-3 = 7
        $jan = JanCode::of('49012347');
        $this->assertSame('49012347', $jan->value());
        $this->assertSame(8, $jan->length());
    }

    public function test_チェックデジット不一致は無効(): void
    {
        $this->expectException(InvalidArgumentException::class);
        JanCode::of('4901234567890'); // 末尾0は不正
    }

    public function test_GS1の計算どおりのチェックデジットだけを受け入れる(): void
    {
        // v1.3 までは重みが逆で、正しい JAN の約8割を弾き、49012341 のような誤った番号を通していた
        // 4569951116179・49968712 は GS1 Japan の計算例。4901234567900・49012330 はチェックデジットが 0 になる例（余り0の分岐）
        foreach (['4901234567894', '4006381333931', '4569951116179', '4901234567900', '49012347', '73513537', '96385074', '49968712', '49012330'] as $valid) {
            $this->assertSame($valid, JanCode::of($valid)->value());
        }
        foreach (['4006381333932', '4569951116170', '4901234567901', '4901234567910', '49012341', '73513538', '96385070', '49012331'] as $invalid) {
            try {
                JanCode::of($invalid);
                $this->fail('通ってしまった: '.$invalid);
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('チェックデジット', $e->getMessage());
            }
        }
    }

    public function test_12桁は無効(): void
    {
        $this->expectException(InvalidArgumentException::class);
        JanCode::of('490123456789');
    }

    public function test_全角数字を受け入れる(): void
    {
        $jan = JanCode::of('４９０１２３４５６７８９４');
        $this->assertSame('4901234567894', $jan->value());
    }
}
