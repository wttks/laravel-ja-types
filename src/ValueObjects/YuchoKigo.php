<?php

namespace Wttks\JaTypes\ValueObjects;

use InvalidArgumentException;
use Wttks\JaTypes\Support\DigitInput;

/**
 * ゆうちょ銀行 記号 ValueObject
 *
 * 通帳・キャッシュカード・振替口座の通知などに書かれた5桁の数字（例: 10020）。
 * 0埋めはしない。先頭 0 の記号（振替口座）は文字列で渡すこと（整数 110 は5桁のエラーになる）。
 *
 * 形だけを検査する（v1.4.1）: 5桁・先頭は 0 か 1・末尾は 0。
 * 出典はゆうちょ銀行の「振込用の店名・預金種目・口座番号」変換ページの js/kouza_1.js（validate()）。
 *   https://www.jp-bank.japanpost.jp/kojin/sokin/furikomi/kouza/kj_sk_fm_kz_1.html
 *
 * チェックデジットはあえて見ない（2026-12-10 決定）。
 * - 公式のチェックデジットは記号の4桁目で、番号8桁も使って計算するため、記号だけでは検査できない
 * - 振替口座（先頭 0）は公開口座4件で公式の式と一致したが、総合口座（先頭 1）は実データで検算できなかった
 * - 一般の銀行の口座番号（BankAccountNumber）も検査していないので、それにそろえる
 * v1.4.0 までの「1〜4桁目の合計 mod 9 = 5桁目」は出典のない誤りで、本物の記号の大半を弾いていた。
 */
final class YuchoKigo
{
    private function __construct(private readonly string $value) {}

    public static function of(string $value): self
    {
        // 区切り（空白・ハイフン類）以外の文字が混じっていればエラーにする（v1.4.0。以前は黙って捨てていた）
        $digits = DigitInput::digits($value) ?? '';

        if (! preg_match('/^\d{5}$/', $digits)) {
            throw new InvalidArgumentException("ゆうちょ記号は5桁の数字で入力してください: {$value}");
        }

        // 先頭 0＝振替口座、先頭 1＝総合口座・通常貯金・通常貯蓄貯金。末尾は常に 0（公式の validate() と同じ）
        if (! preg_match('/^[01]\d{3}0$/', $digits)) {
            throw new InvalidArgumentException("ゆうちょ記号は先頭が0か1、末尾が0の数字です: {$value}");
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
