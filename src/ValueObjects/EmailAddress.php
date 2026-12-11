<?php

namespace Wttks\JaTypes\ValueObjects;

use InvalidArgumentException;

/**
 * メールアドレス ValueObject
 *
 * filter_var(FILTER_VALIDATE_EMAIL) で検証。IP アドレスを直接書いた形（a@[127.0.0.1]）は弾く（v1.4.2）。
 * 保持形式: 小文字正規化済み
 */
final class EmailAddress
{
    private function __construct(private readonly string $value) {}

    public static function of(string $value): self
    {
        // 不正な UTF-8 は mb_strtolower が置換文字（? など）に変えて別のアドレスとして通してしまうので先に弾く（v1.4.0）
        if (! mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException('メールアドレスの形式が正しくありません');
        }

        // ASCII 以外の文字は filter_var が弾くが、小文字にすると ASCII になる文字（ケルビン記号 U+212A → k）があり、
        // 小文字化の後で判定すると \u{212A}ei@…（先頭がケルビン記号）が kei@… として通ってしまう（位置は問わない）。小文字化の前に弾く（v1.4.0）。
        // ASCII だけなので小文字化は strtolower で足り、mb_internal_encoding にも左右されない。
        // ※ 上の UTF-8 検査・この ASCII 検査・strtolower は守りが重なっている（どれか1つ外しても結果は変わらない）。
        //   入力値をエラー文に入れるかどうかの違いと、将来 mb_strtolower に戻されたときの備えとして両方残す
        if (preg_match('/[^\x00-\x7F]/', $value)) {
            throw new InvalidArgumentException('メールアドレスの形式が正しくありません: '.mb_strtolower(trim($value), 'UTF-8'));
        }

        $value = strtolower(trim($value));

        if ($value === '') {
            throw new InvalidArgumentException('メールアドレスは空にできません');
        }

        if (! filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException("メールアドレスの形式が正しくありません: {$value}");
        }

        // filter_var は a@[127.0.0.1] や a@[IPv6:::1] のように IP アドレスを直接書いた形も通すが、
        // 業務で使うアドレスとしては無いので弾く（v1.4.2。Go 版 go-ja-types と同じ）。
        // ドメインは最後の @ より後ろ。"a@[1.2.3.4]"@example.com のように引用部の中にある [ は対象にしない
        $domain = substr($value, strrpos($value, '@') + 1);
        if (str_starts_with($domain, '[')) {
            throw new InvalidArgumentException("メールアドレスの形式が正しくありません: {$value}");
        }

        return new self($value);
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
