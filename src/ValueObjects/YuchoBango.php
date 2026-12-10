<?php

namespace Wttks\JaTypes\ValueObjects;

use InvalidArgumentException;
use Wttks\JaTypes\Support\DigitInput;

/**
 * ゆうちょ銀行 番号 ValueObject
 *
 * ゆうちょの記号に続く番号（最大8桁）。
 * 公式（YuchoKigo の docblock の出典）では、記号の先頭が 1 の口座（総合口座・通常貯金・通常貯蓄貯金）は 1〜8桁で末尾が 1、
 * 振替口座（記号の先頭 0）は 1〜6桁。記号がないと種別が分からないので、ここでは 1〜8桁だけを見る。
 * 入力: 1〜8桁数字を受け入れ、左0埋めで8桁に正規化。
 */
final class YuchoBango
{
    private const DIGITS = 8;

    private function __construct(private readonly string $value) {}

    public static function of(string $value): self
    {
        // 区切り（空白・ハイフン類）以外の文字が混じっていればエラーにする（v1.4.0。以前は黙って捨てていた）
        $digits = DigitInput::digits($value) ?? '';

        if ($digits === '' || strlen($digits) > self::DIGITS) {
            throw new InvalidArgumentException("ゆうちょ番号は1〜8桁の数字で入力してください: {$value}");
        }

        $normalized = str_pad($digits, self::DIGITS, '0', STR_PAD_LEFT);

        return new self($normalized);
    }

    /** 0埋め8桁で返す */
    public function value(): string
    {
        return $this->value;
    }

    /** 先頭0を除いた表示用 */
    public function trimmed(): string
    {
        return ltrim($this->value, '0') ?: '0';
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
