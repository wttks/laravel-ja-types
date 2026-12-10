<?php

namespace Wttks\JaTypes\Tests\ValueObjects;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Wttks\JaTypes\Rules\YuchoKigo as YuchoKigoRule;
use Wttks\JaTypes\ValueObjects\YuchoBango;
use Wttks\JaTypes\ValueObjects\YuchoKigo;

class YuchoTest extends TestCase
{
    // --- YuchoKigo ---
    // 形だけを検査する（v1.4.1）: 5桁・先頭 0 か 1・末尾 0。チェックデジットは見ない

    /**
     * @return array<string, array{0: string}>
     */
    public static function validKigo(): array
    {
        return [
            '先頭0の下限 00000' => ['00000'],
            '先頭0の上限 09990' => ['09990'],
            '先頭1の下限 10000' => ['10000'],
            '先頭1の上限 19990' => ['19990'],
            // 公開されている振替口座（公式のチェックデジットとも一致を確認済み）
            '振替 00110' => ['00110'],
            '振替 00160' => ['00160'],
            '振替 00120' => ['00120'],
            '振替 00150' => ['00150'],
            // v1.4.0 の誤った mod 9 で弾いていた記号
            'docblock の例 10020' => ['10020'],
            '旧式で弾いていた 10100' => ['10100'],
            '旧式で弾いていた 11940' => ['11940'],
        ];
    }

    #[DataProvider('validKigo')]
    public function test_先頭0か1で末尾0の5桁は通る(string $input): void
    {
        $this->assertSame($input, YuchoKigo::of($input)->value());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidKigoShape(): array
    {
        return [
            '先頭2（1の1つ外）' => ['20000'],
            '先頭9' => ['90000'],
            '末尾1（0の1つ外）' => ['10021'],
            '末尾9' => ['10029'],
            '先頭0で末尾1' => ['00111'],
            'v1.4.0 で通っていた 10023' => ['10023'],
        ];
    }

    #[DataProvider('invalidKigoShape')]
    public function test_先頭が0か1でない_または末尾が0でない記号はエラー(string $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('先頭が0か1、末尾が0');
        YuchoKigo::of($input);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidKigoLength(): array
    {
        return [
            '4桁（下限の1つ外）' => ['1002'],
            '6桁（上限の1つ外）' => ['100200'],
            '空' => [''],
        ];
    }

    #[DataProvider('invalidKigoLength')]
    public function test_5桁でない記号は桁数の文言でエラー(string $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('5桁の数字で入力してください');
        YuchoKigo::of($input);
    }

    public function test_00000から99999の全数で通るのは先頭0か1で末尾0の2000件だけ(): void
    {
        // 飛び地（先頭 3〜8・末尾 2〜8）を緩める変更も捕まえるため、全数で固定する
        $accepted = [];
        for ($n = 0; $n <= 99999; $n++) {
            $input = sprintf('%05d', $n);
            try {
                YuchoKigo::of($input);
                $accepted[] = $input;
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('先頭が0か1、末尾が0', $e->getMessage(), $input);
            }
        }

        $this->assertCount(2000, $accepted);
        foreach ($accepted as $input) {
            $this->assertMatchesRegularExpression('/^[01]\d{3}0$/', $input);
        }
    }

    public function test_形のエラー文は元の入力値を含む(): void
    {
        try {
            YuchoKigo::of('２００－２０');
            $this->fail('例外が出なかった');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('ゆうちょ記号は先頭が0か1、末尾が0の数字です: ２００－２０', $e->getMessage());
        }
    }

    public function test_ルール経由でも形のエラー文がそのまま返る(): void
    {
        $failures = [];
        (new YuchoKigoRule)->validate('kigo', '２００－２０', function (string $message) use (&$failures): void {
            $failures[] = $message;
        });

        $this->assertSame(['ゆうちょ記号は先頭が0か1、末尾が0の数字です: ２００－２０'], $failures);
    }

    public function test_区切りと全角を含む記号も形の検査を通る(): void
    {
        $this->assertSame('00110', YuchoKigo::of('００１１０')->value());
        $this->assertSame('10020', YuchoKigo::of(' 100-20 ')->value());
    }

    public function test_区切りを除いた後の形で判定する(): void
    {
        // 末尾の 0 が区切りの後ろにあっても、取り除いた後の5桁で判定する
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('先頭が0か1、末尾が0');
        YuchoKigo::of('2002-0');
    }

    // --- YuchoBango ---

    public function test_8桁番号を受け入れる(): void
    {
        $bango = YuchoBango::of('12345678');
        $this->assertSame('12345678', $bango->value());
    }

    public function test_短い番号は0埋めする(): void
    {
        $bango = YuchoBango::of('12345');
        $this->assertSame('00012345', $bango->value());
    }

    public function test_9桁は無効(): void
    {
        $this->expectException(InvalidArgumentException::class);
        YuchoBango::of('123456789');
    }
}
