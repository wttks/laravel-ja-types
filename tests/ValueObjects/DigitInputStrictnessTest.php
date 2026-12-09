<?php

namespace Wttks\JaTypes\Tests\ValueObjects;

use Closure;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Wttks\JaTypes\Rules;
use Wttks\JaTypes\ValueObjects\BankAccountNumber;
use Wttks\JaTypes\ValueObjects\BankCode;
use Wttks\JaTypes\ValueObjects\BranchCode;
use Wttks\JaTypes\ValueObjects\CorporateNumber;
use Wttks\JaTypes\ValueObjects\InvoiceNumber;
use Wttks\JaTypes\ValueObjects\JanCode;
use Wttks\JaTypes\ValueObjects\PhoneNumber;
use Wttks\JaTypes\ValueObjects\PostalCode;
use Wttks\JaTypes\ValueObjects\YuchoBango;
use Wttks\JaTypes\ValueObjects\YuchoKigo;

/**
 * 数字系の型が「区切り以外の文字」を弾くこと（v1.4.0）。
 *
 * v1.3 までは数字以外を黙って捨てていたため、`a1b2c3d4e5f6g7` が郵便番号 1234567 として、
 * `abcd` や空文字が金融機関コード 0000 として通っていた。
 *
 * 確かめること
 *  1. 許す区切り（空白・ハイフン/ダッシュ類・全角数字）を挟んでも同じ値になる
 *  2. 許さない文字を先頭・途中・末尾のどこに入れても例外になる
 *  3. 型ごとに許す文字（郵便番号の先頭〒・インボイスの先頭T・電話の括弧）は、許す位置でだけ通る
 */
class DigitInputStrictnessTest extends TestCase
{
    /**
     * 型・正しい入力（数字だけ）・期待する value()。電話番号は value() がハイフンを残すので別に扱う。
     *
     * @return array<string, array{0: Closure(string): object, 1: string, 2: string}>
     */
    public static function digitTypes(): array
    {
        return [
            'PostalCode' => [static fn (string $v) => PostalCode::of($v), '1234567', '1234567'],
            'CorporateNumber' => [static fn (string $v) => CorporateNumber::of($v), '7000012050002', '7000012050002'],
            'InvoiceNumber' => [static fn (string $v) => InvoiceNumber::of($v), '7000012050002', 'T7000012050002'],
            'BankCode' => [static fn (string $v) => BankCode::of($v), '0001', '0001'],
            'BranchCode' => [static fn (string $v) => BranchCode::of($v), '001', '001'],
            'BankAccountNumber' => [static fn (string $v) => BankAccountNumber::of($v), '1234567', '1234567'],
            'YuchoKigo' => [static fn (string $v) => YuchoKigo::of($v), '10023', '10023'],
            'YuchoBango' => [static fn (string $v) => YuchoBango::of($v), '12345671', '12345671'],
            'JanCode13' => [static fn (string $v) => JanCode::of($v), '4901234567894', '4901234567894'],
            'JanCode8' => [static fn (string $v) => JanCode::of($v), '49012341', '49012341'],
        ];
    }

    /**
     * 許す区切り。全角ハイフン・各種ダッシュ・長音・半角長音・半角/全角空白・タブ・ノーブレークスペース。
     * NBSP は PHP の /u 付き \s が空白として扱う。Web からコピーした値に混じりやすいので許す側に置く
     */
    private const ALLOWED_SEPARATORS = ['-', '－', '‐', '‑', '–', '—', '―', '−', 'ー', 'ｰ', ' ', '　', "\t", "\u{00A0}"];

    /**
     * 許さない文字。英字（全角は半角に直してから判定される）・記号・〒やTの位置違い・
     * 改行以外の制御文字・ゼロ幅スペース・不正な UTF-8
     */
    private const FORBIDDEN_CHARS = ['a', 'Z', 'ａ', 'T', '〒', '.', '/', '#', '+', '_', ',', ':', '(', '*', "\0", "\u{200B}", "\xff"];

    #[DataProvider('digitTypes')]
    public function test_許す区切りを挟んでも同じ値になる(Closure $make, string $valid, string $expected): void
    {
        foreach (self::ALLOWED_SEPARATORS as $sep) {
            // 先頭・途中・末尾に入れる（前後の空白は trim されるが、ダッシュは区切りとして除かれる）
            $inputs = [
                $sep.$valid,
                substr($valid, 0, 1).$sep.substr($valid, 1),
                substr($valid, 0, 3).$sep.$sep.substr($valid, 3),
                $valid.$sep,
            ];
            foreach ($inputs as $input) {
                $this->assertSame($expected, $make($input)->value(), '入力: '.json_encode($input, JSON_UNESCAPED_UNICODE));
            }
        }
    }

    #[DataProvider('digitTypes')]
    public function test_全角数字も同じ値になる(Closure $make, string $valid, string $expected): void
    {
        $this->assertSame($expected, $make(mb_convert_kana($valid, 'N'))->value());
    }

    #[DataProvider('digitTypes')]
    public function test_許さない文字はどの位置でもエラー(Closure $make, string $valid, string $expected): void
    {
        // 型ごとに「先頭にだけ」許す文字（郵便番号の〒・インボイス番号の T）
        $allowedHead = match ($this->dataName()) {
            'PostalCode' => '〒',
            'InvoiceNumber' => 'T',
            default => '',
        };

        foreach (self::FORBIDDEN_CHARS as $ch) {
            $inputs = [substr($valid, 0, 1).$ch.substr($valid, 1)];
            // NUL は前後にあると trim() で除かれる（v1.3 からの挙動・害は無い）ので途中だけ確かめる
            if ($ch !== "\0") {
                $inputs[] = $valid.$ch;
                if ($ch !== $allowedHead) {
                    $inputs[] = $ch.$valid;
                }
            }
            foreach ($inputs as $input) {
                try {
                    $make($input);
                    $this->fail('通ってしまった入力: '.json_encode($input, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
                } catch (InvalidArgumentException) {
                    $this->addToAssertionCount(1);
                }
            }
        }
    }

    #[DataProvider('digitTypes')]
    public function test_区切りだけで数字が無いものはエラー(Closure $make, string $valid, string $expected): void
    {
        foreach (['', ' ', '-', '－', 'ー', '　', ' - '] as $input) {
            try {
                $make($input);
                $this->fail('通ってしまった入力: '.json_encode($input, JSON_UNESCAPED_UNICODE));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_英字を散りばめた郵便番号はエラー(): void
    {
        // v1.3 までは 1234567 として通っていた
        $this->expectException(InvalidArgumentException::class);
        PostalCode::of('a1b2c3d4e5f6g7');
    }

    public function test_郵便番号の〒は先頭の1つだけ許す(): void
    {
        $this->assertSame('1234567', PostalCode::of('〒1234567')->value());
        $this->assertSame('1234567', PostalCode::of('〒 123-4567')->value());
        $this->assertSame('1234567', PostalCode::of(' 〒123-4567 ')->value());

        foreach (['1〒234567', '1234567〒', '〒〒1234567', '〠1234567'] as $input) {
            try {
                PostalCode::of($input);
                $this->fail('通ってしまった入力: '.$input);
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_インボイス番号のTは先頭の1つだけ許す(): void
    {
        $this->assertSame('T7000012050002', InvoiceNumber::of('T7000012050002')->value());
        $this->assertSame('T7000012050002', InvoiceNumber::of('t7000012050002')->value());
        $this->assertSame('T7000012050002', InvoiceNumber::of('Ｔ７０００－０１２０－５０００２')->value());
        $this->assertSame('T7000012050002', InvoiceNumber::of('T 7-0000-1205-0002')->value());
        // T なしも従来どおり受け付ける
        $this->assertSame('T7000012050002', InvoiceNumber::of('7000012050002')->value());

        foreach (['TT7000012050002', '7000012050002T', 'T7000T012050002', 'X7000012050002', 'T7000a012050002'] as $input) {
            try {
                InvoiceNumber::of($input);
                $this->fail('通ってしまった入力: '.$input);
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_金融機関コードと支店コードは数字が無いと0埋めで通らない(): void
    {
        // v1.3 までは '' と 'abcd' が 0000（支店は 000）で通っていた
        foreach (['', 'abcd', '-', '　'] as $input) {
            foreach ([static fn () => BankCode::of($input), static fn () => BranchCode::of($input)] as $make) {
                try {
                    $make();
                    $this->fail('通ってしまった入力: '.json_encode($input, JSON_UNESCAPED_UNICODE));
                } catch (InvalidArgumentException) {
                    $this->addToAssertionCount(1);
                }
            }
        }

        // 数字があれば従来どおり0埋めする
        $this->assertSame('0001', BankCode::of('1')->value());
        $this->assertSame('0000', BankCode::of('0')->value());
        $this->assertSame('001', BranchCode::of('１')->value());
    }

    public function test_口座番号とゆうちょ番号は英字混じりを0埋めで通さない(): void
    {
        // v1.3 までは 'a1' が 0000001 で通っていた
        foreach ([static fn () => BankAccountNumber::of('a1'), static fn () => YuchoBango::of('a1')] as $make) {
            try {
                $make();
                $this->fail('英字混じりが通ってしまった');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_電話番号は括弧と区切りを許してハイフン区切りに揃える(): void
    {
        $cases = [
            '(03)1234-5678' => '031234-5678',
            '（０３）１２３４－５６７８' => '031234-5678',
            '03 1234 5678' => '0312345678',
            '03ー1234ー5678' => '03-1234-5678',
            '03−1234−5678' => '03-1234-5678',
            '03‐1234‐5678' => '03-1234-5678',
            '03ｰ1234ｰ5678' => '03-1234-5678',
            '090--1234--5678' => '090-1234-5678',
            '-03-1234-5678-' => '03-1234-5678',
        ];
        foreach ($cases as $input => $expected) {
            $this->assertSame($expected, PhoneNumber::of($input)->value(), '入力: '.$input);
        }
    }

    public function test_電話番号に区切り以外の文字が混じるとエラー(): void
    {
        $inputs = [
            'TEL:03-1234-5678',
            '03-1234-5678 内線12',
            '+81-3-1234-5678',
            '03.1234.5678',
            '03/1234/5678',
            'a0312345678',
            '0312345678a',
            "\xff0312345678",
            '()',
            '',
        ];
        foreach ($inputs as $input) {
            try {
                PhoneNumber::of($input);
                $this->fail('通ってしまった入力: '.json_encode($input, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_ルール経由でも英字混じりは入力エラーになる(): void
    {
        $cases = [
            [new Rules\PostalCode, 'a1234567'],
            [new Rules\PhoneNumber, 'TEL03-1234-5678'],
            [new Rules\BankCode, 'abcd'],
            [new Rules\BankAccountNumber, 'a1'],
        ];
        foreach ($cases as [$rule, $input]) {
            $failed = false;
            $rule->validate('field', $input, function () use (&$failed) {
                $failed = true;
            });
            $this->assertTrue($failed, get_class($rule).' が通してしまった: '.$input);
        }
    }
}
