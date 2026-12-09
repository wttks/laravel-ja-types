<?php

namespace Wttks\JaTypes\Support;

/**
 * 数字系の値オブジェクトに共通する入力の読み取り。状態は持たない。
 *
 * 許す文字: 数字（全角も可）・空白（全角も可）・ハイフン/ダッシュ類。
 * それ以外の文字が1つでもあれば null を返す（v1.4.0）。
 * v1.3 までは数字以外を黙って捨てていたため、`a1b2c3d4e5f6g7` が郵便番号 1234567 として通っていた。
 *
 * @internal
 */
final class DigitInput
{
    /**
     * ハイフン/ダッシュ類（正規表現の文字クラスの中身）。
     * 全角ハイフン－（U+FF0D）は mb_convert_kana 'a' で半角 - になるので含めなくてよいが、念のため入れておく。
     * ‐(2010) ‑(2011) –(2013) —(2014) ―(2015) −(2212) ー(30FC) ｰ(FF70)
     */
    public const DASH_CLASS = '\-－‐‑–—―−ーｰ';

    private function __construct() {}

    /** 全角英数字・全角空白を半角にし、前後の空白を除く */
    public static function toHalfWidth(string $value): string
    {
        return trim(mb_convert_kana(trim($value), 'as'));
    }

    /**
     * 区切り（空白・ハイフン/ダッシュ類）を除いた数字だけの文字列を返す。
     * 許さない文字が混じっていれば null。数字が無ければ空文字（桁数の判定は呼び出し側で行う）。
     */
    public static function digits(string $value): ?string
    {
        $v = preg_replace('/[\s'.self::DASH_CLASS.']/u', '', self::toHalfWidth($value));

        if ($v === null || preg_match('/[^0-9]/', $v)) {
            return null;
        }

        return $v;
    }
}
