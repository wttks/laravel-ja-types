<?php

namespace Wttks\JaTypes\ValueObjects;

use InvalidArgumentException;

/**
 * 銀行口座種別 ValueObject
 *
 * 普通(1) / 当座(2) / 貯蓄(4)
 */
final class BankAccountType
{
    /** 口座種別コードと名称のマップ */
    private const TYPES = [
        '1' => '普通',
        '2' => '当座',
        '4' => '貯蓄',
    ];

    private function __construct(
        private readonly string $code,
        private readonly string $label,
    ) {}

    public static function of(string $value): self
    {
        // 完全一致で判定する（v1.4.0）。前後の空白の除去や全角→半角の変換は行わない。
        // 必要なら呼び出し側で正規化（laravel-str-ja の Str::sanitizeJa() 等。normalizeJa() は前後の空白を除かない）してから渡す（2026-12-09 決定）。
        // ※ 引数は string 型。strict_types を宣言していない呼び出し元では PHP が true や 1.0 を '1' に変えてから渡すので、
        //   その場合は「普通」になる（v1.3 から同じ）。Rules\BankAccountType は文字列と整数以外を入力エラーにする
        // v1.3 までは trim() と mb_convert_kana を通していたため、mb_internal_encoding や置換文字の設定次第で
        // 結果が変わり、不正な UTF-8 が「普通」として通ることもあった
        $v = $value;

        // コード指定（1/2/4）
        if (isset(self::TYPES[$v])) {
            return new self($v, self::TYPES[$v]);
        }

        // 名称指定（普通/当座/貯蓄）
        $byLabel = array_search($v, self::TYPES, true);
        if ($byLabel !== false) {
            return new self($byLabel, self::TYPES[$byLabel]);
        }

        $valid = implode('/', array_values(self::TYPES));
        // 不正な UTF-8 はエラー文に入れない（ログや JSON を壊さないため）
        $shown = mb_check_encoding($value, 'UTF-8') ? ": {$value}" : '';
        throw new InvalidArgumentException("口座種別は {$valid} のいずれかで入力してください{$shown}");
    }

    /** コード（1/2/4）で返す */
    public function code(): string
    {
        return $this->code;
    }

    /** 名称（普通/当座/貯蓄）で返す */
    public function label(): string
    {
        return $this->label;
    }

    public function equals(self $other): bool
    {
        return $this->code === $other->code;
    }

    public function __toString(): string
    {
        return $this->label;
    }
}
