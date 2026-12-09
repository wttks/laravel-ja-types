<?php

namespace Wttks\JaTypes\ValueObjects;

use InvalidArgumentException;
use Wttks\JaTypes\Support\DigitInput;

/**
 * 電話番号 ValueObject（国内番号）
 *
 * 受け入れ: 0X-XXXX-XXXX / 0XX-XXX-XXXX など（全角・括弧も可）
 * 保持形式: 正規化済みハイフン区切り（例: 03-1234-5678）
 * 制約: 0始まり・数字10〜11桁
 */
final class PhoneNumber
{
    private function __construct(private readonly string $value) {}

    public static function of(string $value): self
    {
        // 不正な UTF-8 を弾き、目に見えない文字を除いて全角→半角
        $v = DigitInput::prepare($value) ?? '';
        // 括弧・空白を除去（/u が無いと多バイト文字をバイト単位で扱ってしまう）
        $v = preg_replace('/[()（）\s]/u', '', $v) ?? '';
        // ハイフン/ダッシュ類 → 半角ハイフン
        $v = preg_replace('/['.DigitInput::DASH_CLASS.']/u', '-', $v) ?? '';
        // 数字とハイフン以外が混じっていればエラー（v1.4.0。以前は黙って捨てていた）
        if ($v === '' || preg_match('/[^\d\-]/', $v)) {
            throw new InvalidArgumentException("電話番号の形式が正しくありません: {$value}");
        }
        $v = trim($v, '-');
        $v = preg_replace('/-{2,}/', '-', $v);

        $digits = str_replace('-', '', $v);

        if (! preg_match('/^0\d{9,10}$/', $digits)) {
            throw new InvalidArgumentException("電話番号の形式が正しくありません: {$value}");
        }

        return new self($v);
    }

    /**
     * 保存済み（既に検証・正規化済み）の正準値から検証なしで復元する。
     *
     * DB 等の信頼できるソースからの再構成（reconstitution）専用。
     * 表示のたびに of() の検証・正規化を走らせないための軽量パス。
     */
    public static function fromStorage(string $value): self
    {
        return new self($value);
    }

    /** ハイフン区切り形式で返す（例: 03-1234-5678） */
    public function value(): string
    {
        return $this->value;
    }

    /** 数字のみで返す（例: 0312345678） */
    public function digits(): string
    {
        return str_replace('-', '', $this->value);
    }

    public function equals(self $other): bool
    {
        return $this->digits() === $other->digits();
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
