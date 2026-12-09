<?php

namespace Wttks\JaTypes\Support;

/**
 * 数字系の値オブジェクトに共通する入力の読み取り。状態は持たない。
 *
 * 許す文字: 数字（全角も可）・空白（全角・NBSP なども可）・ハイフン/ダッシュ類。
 * 目に見えない文字（ゼロ幅スペース・BOM・方向制御）は取り除く。
 * それ以外の文字が1つでもあれば null を返す（v1.4.0）。
 * v1.3 までは数字以外を黙って捨てていたため、`a1b2c3d4e5f6g7` が郵便番号 1234567 として通っていた。
 *
 * @internal
 */
final class DigitInput
{
    /**
     * ハイフン/ダッシュ類（正規表現の文字クラスの中身。/u 付きで使う）。
     * 全角ハイフン－（U+FF0D）は mb_convert_kana 'a' で半角 - になるが、念のため入れておく。
     * ‐(2010) ‑(2011) ‒(2012) –(2013) —(2014) ―(2015) ⁃(2043) −(2212) ー(30FC) ｰ(FF70)
     * U+2012・U+2043 は laravel-str-ja の正規化と揃えるため 2026-12-09 に追加。罫線 ─(2500) は意味が違うので入れない。
     */
    public const DASH_CLASS = '\-－‐‑‒–—―⁃−ーｰ';

    /**
     * 目に見えない文字（コピーしたときに混じる）。区切りと同じく取り除く。
     * ゼロ幅スペース類(200B-200D)・LRM/RLM(200E-200F)・方向制御(202A-202E, 2066-2069)・WORD JOINER(2060)・BOM(FEFF)
     */
    private const INVISIBLE_CLASS = '\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{2066}-\x{2069}\x{FEFF}';

    private function __construct() {}

    /**
     * 入力を判定できる形に整える。不正な UTF-8 なら null。
     *
     * - 不正な UTF-8 は mb_convert_kana に渡す前に弾く（mb_substitute_character の設定次第で
     *   不正バイトが '0' に置換されて別の番号として通ったり、黙って消えたりするため）
     * - 変換元は UTF-8 に固定する（mb_internal_encoding が SJIS-win 等でも結果を変えない）
     * - 元の入力の前後の trim() は従来どおり1回だけ行う（NUL もここでだけ消える）。
     *   先頭記号（〒・T）を外した後で改めて trim() すると、記号の直後の NUL まで通ってしまう
     */
    public static function prepare(string $value): ?string
    {
        // 次の /u 付き preg_replace も不正な UTF-8 では null を返すので結果は同じだが、意図を明示するため先に弾く
        if (! mb_check_encoding($value, 'UTF-8')) {
            return null;
        }

        $v = preg_replace('/['.self::INVISIBLE_CLASS.']/u', '', trim($value)) ?? '';
        $v = mb_convert_kana($v, 'as', 'UTF-8');

        // 前後の空白（NBSP などの Unicode 空白を含む）を除く。NUL は空白に含まれない
        return preg_replace('/^\s+|\s+$/u', '', $v);
    }

    /**
     * prepare() 済みの文字列から、区切り（空白・ハイフン/ダッシュ類）を除いた数字だけを返す。
     * 許さない文字が混じっていれば null。数字が無ければ空文字（桁数の判定は呼び出し側で行う）。
     */
    public static function digitsOfPrepared(string $prepared): ?string
    {
        $v = preg_replace('/[\s'.self::DASH_CLASS.']/u', '', $prepared);

        if ($v === null || preg_match('/[^0-9]/', $v)) {
            return null;
        }

        return $v;
    }

    /** prepare() と digitsOfPrepared() をまとめて行う */
    public static function digits(string $value): ?string
    {
        $prepared = self::prepare($value);

        return $prepared === null ? null : self::digitsOfPrepared($prepared);
    }
}
