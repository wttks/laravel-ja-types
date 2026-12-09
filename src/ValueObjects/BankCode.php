<?php

namespace Wttks\JaTypes\ValueObjects;

use InvalidArgumentException;
use Wttks\JaTypes\Support\DigitInput;

/**
 * 金融機関コード（銀行コード）ValueObject
 *
 * 全国銀行協会が定める4桁数字。
 */
final class BankCode
{
    private function __construct(private readonly string $value) {}

    public static function of(string $value): self
    {
        // 区切り（空白・ハイフン類）以外の文字が混じっていればエラーにする（v1.4.0。以前は黙って捨てていた）
        $digits = DigitInput::digits($value) ?? '';

        // 4桁未満は0埋め（例: "1" → "0001"）
        // 数字が1桁も無いものは0埋めで通さない（以前は '' や 'abcd' が 0000 で通っていた）
        if ($digits === '') {
            throw new InvalidArgumentException("金融機関コードは4桁の数字で入力してください: {$value}");
        }

        $digits = str_pad($digits, 4, '0', STR_PAD_LEFT);

        if (! preg_match('/^\d{4}$/', $digits)) {
            throw new InvalidArgumentException("金融機関コードは4桁の数字で入力してください: {$value}");
        }

        return new self($digits);
    }

    public function value(): string
    {
        return $this->value;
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
