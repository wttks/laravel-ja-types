<?php

namespace Wttks\JaTypes\ValueObjects;

use InvalidArgumentException;
use Wttks\JaTypes\Support\DigitInput;

/**
 * 支店コード（店番）ValueObject
 *
 * 3桁数字。入力が3桁未満の場合は0埋め。
 */
final class BranchCode
{
    private function __construct(private readonly string $value) {}

    public static function of(string $value): self
    {
        // 区切り（空白・ハイフン類）以外の文字が混じっていればエラーにする（v1.4.0。以前は黙って捨てていた）
        $digits = DigitInput::digits($value) ?? '';

        // 数字が1桁も無いものは0埋めで通さない（以前は '' や 'abcd' が 000 で通っていた）
        if ($digits === '') {
            throw new InvalidArgumentException("支店コードは3桁の数字で入力してください: {$value}");
        }

        $digits = str_pad($digits, 3, '0', STR_PAD_LEFT);

        if (! preg_match('/^\d{3}$/', $digits)) {
            throw new InvalidArgumentException("支店コードは3桁の数字で入力してください: {$value}");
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
