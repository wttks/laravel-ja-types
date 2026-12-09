<?php

namespace Wttks\JaTypes\ValueObjects;

use InvalidArgumentException;
use Wttks\JaTypes\Support\DigitInput;

/**
 * インボイス番号（適格請求書発行事業者登録番号）ValueObject
 *
 * 形式: T + 13桁数字
 * チェックデジット: 法人番号と同じアルゴリズム（国税庁）
 */
final class InvoiceNumber
{
    private function __construct(private readonly string $value) {}

    public static function of(string $value): self
    {
        // 先頭の T/t だけ許して除去。残りに区切り（空白・ハイフン類）以外の文字が混じっていればエラー（v1.4.0）
        $v = DigitInput::prepare($value);
        $digits = $v === null ? '' : (DigitInput::digitsOfPrepared(preg_replace('/^[Tt]/', '', $v) ?? '') ?? '');

        if (strlen($digits) !== 13) {
            throw new InvalidArgumentException("インボイス番号は T + 13桁の数字で入力してください: {$value}");
        }

        if (! self::isValidCheckDigit($digits)) {
            throw new InvalidArgumentException("インボイス番号のチェックデジットが正しくありません: {$value}");
        }

        return new self('T' . $digits);
    }

    /**
     * チェックデジット検証（法人番号と同じアルゴリズム）
     * 1桁目がチェックデジット、右から奇数番目=1、偶数番目=2 の重み
     */
    private static function isValidCheckDigit(string $digits): bool
    {
        $check = (int) $digits[0];
        $sum = 0;

        for ($i = 1; $i <= 12; $i++) {
            $d = (int) $digits[$i];
            $weight = ((13 - $i) % 2 === 0) ? 2 : 1;
            $sum += $d * $weight;
        }

        // 国税庁の定義どおり 9 - (合計 mod 9)。結果は 1〜9（v1.3 までは 9 を 0 に置き換えていて誤り）
        $expected = 9 - ($sum % 9);

        return $check === $expected;
    }

    /** T + 13桁で返す（例: T1234567890123） */
    public function value(): string
    {
        return $this->value;
    }

    /** 数字13桁のみで返す */
    public function digits(): string
    {
        return substr($this->value, 1);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
