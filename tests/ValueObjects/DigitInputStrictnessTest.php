<?php

namespace Wttks\JaTypes\Tests\ValueObjects;

use Closure;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Wttks\JaTypes\Rules;
use Wttks\JaTypes\Support\DigitInput;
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
            'YuchoKigo' => [static fn (string $v) => YuchoKigo::of($v), '10020', '10020'],
            'YuchoBango' => [static fn (string $v) => YuchoBango::of($v), '12345671', '12345671'],
            'JanCode13' => [static fn (string $v) => JanCode::of($v), '4901234567894', '4901234567894'],
            'JanCode8' => [static fn (string $v) => JanCode::of($v), '49012347', '49012347'],
        ];
    }

    /**
     * 許す区切り。全角ハイフン・各種ダッシュ・長音・半角長音・半角/全角空白・タブ・ノーブレークスペース・全角幅の空白(U+2003)と、
     * 取り除く不可視文字（ゼロ幅スペース・BOM・方向制御・WORD JOINER）。
     * NBSP は PHP の /u 付き \s が空白として扱う。Web や連絡先アプリからコピーした値に混じりやすいので許す側に置く
     */
    public const ALLOWED_SEPARATORS = [
        '-', '－', '‐', '‑', '‒', '–', '—', '―', '⁃', '−', 'ー', 'ｰ',
        ' ', '　', "\t", "\u{00A0}", "\u{2003}",
        "\u{200B}", "\u{200D}", "\u{200E}", "\u{FEFF}", "\u{202D}", "\u{202C}", "\u{2066}", "\u{2060}",
    ];

    /**
     * 許さない文字。英字（全角は半角に直してから判定される）・記号・〒やTの位置違い・
     * 空白以外の制御文字・数字以外の「数字」（アラビア・上付き・丸数字・漢数字・数学用太字）・罫線・不正な UTF-8
     */
    public const FORBIDDEN_CHARS = [
        'a', 'Z', 'ａ', 'T', '〒', '.', '/', '#', '+', '_', ',', ':', '(', '*', '・', '─',
        "\0", "\x1B", "\x7F", '٣', '²', '①', '一', '𝟏', '৩', "\xff", "\xc0\xb1",
    ];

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
        // 変換元を UTF-8 に固定する（テストを走らせる環境の mb_internal_encoding に左右されないように）
        $this->assertSame($expected, $make(mb_convert_kana($valid, 'N', 'UTF-8'))->value());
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

    /**
     * 桁数の境界。チェックデジットの検査より前に桁数で落ちることを文言で確かめる
     * （expectException だけだと、桁数の判定を緩めてもチェックデジット不一致で落ちて見逃す）。
     *
     * @return array<string, array{0: Closure(string): object, 1: string, 2: string}>
     */
    public static function lengthErrors(): array
    {
        return [
            '郵便番号6桁' => [static fn (string $v) => PostalCode::of($v), '123456', '7桁'],
            '郵便番号8桁' => [static fn (string $v) => PostalCode::of($v), '12345678', '7桁'],
            '電話9桁' => [static fn (string $v) => PhoneNumber::of($v), '012345678', '形式'],
            '電話12桁' => [static fn (string $v) => PhoneNumber::of($v), '012345678901', '形式'],
            '法人番号12桁' => [static fn (string $v) => CorporateNumber::of($v), '700001205000', '13桁'],
            '法人番号14桁' => [static fn (string $v) => CorporateNumber::of($v), '70000120500021', '13桁'],
            'インボイス12桁' => [static fn (string $v) => InvoiceNumber::of($v), 'T700001205000', '13桁'],
            'インボイス14桁' => [static fn (string $v) => InvoiceNumber::of($v), 'T70000120500021', '13桁'],
            '銀行コード5桁' => [static fn (string $v) => BankCode::of($v), '12345', '4桁'],
            '支店コード4桁' => [static fn (string $v) => BranchCode::of($v), '1234', '3桁'],
            '口座番号8桁' => [static fn (string $v) => BankAccountNumber::of($v), '12345678', '1〜7桁'],
            'ゆうちょ記号4桁' => [static fn (string $v) => YuchoKigo::of($v), '1002', '5桁'],
            'ゆうちょ記号6桁' => [static fn (string $v) => YuchoKigo::of($v), '100200', '5桁'],
            'ゆうちょ番号9桁' => [static fn (string $v) => YuchoBango::of($v), '123456789', '1〜8桁'],
            'JAN7桁' => [static fn (string $v) => JanCode::of($v), '4901234', '8桁または13桁'],
            'JAN9桁' => [static fn (string $v) => JanCode::of($v), '490123477', '8桁または13桁'],
            'JAN12桁' => [static fn (string $v) => JanCode::of($v), '012345678905', '8桁または13桁'],
            'JAN14桁' => [static fn (string $v) => JanCode::of($v), '04901234567894', '8桁または13桁'],
        ];
    }

    #[DataProvider('lengthErrors')]
    public function test_桁数の境界の外は桁数の文言でエラー(Closure $make, string $input, string $phrase): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($phrase);
        $make($input);
    }

    public function test_桁数の下限ちょうどは通る(): void
    {
        $this->assertSame('0000001', BankAccountNumber::of('1')->value());
        $this->assertSame('00000001', YuchoBango::of('1')->value());
        $this->assertSame('000', BranchCode::of('0')->value());
        $this->assertSame('0000', BankCode::of('0')->value());
        $this->assertSame('0312345678', PhoneNumber::of('0312345678')->value());
        $this->assertSame('09012345678', PhoneNumber::of('09012345678')->value());
    }

    public function test_先頭の〒やTの前の空白はNBSPなどでも通る(): void
    {
        foreach ([' ', '　', "\u{00A0}", "\u{2003}", "\t", "\u{FEFF}"] as $sp) {
            $this->assertSame('1234567', PostalCode::of($sp.'〒123-4567')->value(), '空白: '.json_encode($sp));
            $this->assertSame('T7000012050002', InvoiceNumber::of($sp.'T7000012050002')->value(), '空白: '.json_encode($sp));
        }
    }

    public function test_〒やTの直後のNULは通らない(): void
    {
        // 先頭記号を外した後に trim() し直すと NUL が消えて通っていた
        foreach ([static fn () => PostalCode::of("〒\0".'1234567'), static fn () => InvoiceNumber::of("T\0".'7000012050002')] as $make) {
            try {
                $make();
                $this->fail('NUL が通ってしまった');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        // 元の入力の前後の NUL は従来どおり trim() で消える
        $this->assertSame('1234567', PostalCode::of("\0".'〒1234567'."\0")->value());
    }

    /**
     * 不正な UTF-8 は mbstring の設定にかかわらずエラー。
     * mb_substitute_character が '0'(0x30) だと不正バイトが 0 に化けて別の番号（1\xFF → 0010）として、
     * 'none' だと不正バイトが消えて通っていた。
     */
    public function test_不正なUTF8は置換文字の設定にかかわらずエラー(): void
    {
        $saved = mb_substitute_character();
        try {
            foreach ([0x30, 'none', 'long', 0x3F] as $setting) {
                mb_substitute_character($setting);
                foreach ([
                    static fn () => BankCode::of("1\xFF"),
                    static fn () => PostalCode::of("12\xFF34567"),
                    static fn () => PhoneNumber::of("03\xFF12345678"),
                    static fn () => InvoiceNumber::of("T\xFF7000012050002"),
                ] as $make) {
                    try {
                        $make();
                        $this->fail('不正な UTF-8 が通ってしまった（設定: '.var_export($setting, true).'）');
                    } catch (InvalidArgumentException) {
                        $this->addToAssertionCount(1);
                    }
                }
            }
        } finally {
            mb_substitute_character($saved);
        }
    }

    public function test_内部エンコーディングがUTF8以外でも全角入力を同じに扱う(): void
    {
        $saved = mb_internal_encoding();
        try {
            mb_internal_encoding('SJIS-win');
            $this->assertSame('1234567', PostalCode::of('〒１２３－４５６７')->value());
            $this->assertSame('03-1234-5678', PhoneNumber::of('０３－１２３４－５６７８')->value());
            $this->assertSame('T7000012050002', InvoiceNumber::of('Ｔ７０００－０１２０－５０００２')->value());
        } finally {
            mb_internal_encoding($saved);
        }
    }

    public function test_ルールのエラー文は不正なUTF8を含まずJSONにできる(): void
    {
        // エラー文に入力値が入るため、不正なバイトが残ると Laravel が 422 の JSON を作れなかった
        $messages = [];
        (new Rules\BankCode)->validate('bank_code', "1\xFF", function (string $message) use (&$messages) {
            $messages[] = $message;
        });
        $this->assertCount(1, $messages);
        $this->assertTrue(mb_check_encoding($messages[0], 'UTF-8'));
        $this->assertNotFalse(json_encode($messages));
        $this->assertStringContainsString('金融機関コードは4桁の数字で入力してください', $messages[0]);
    }

    public function test_電話番号は許す区切りをどこに挟んでも数字は同じ(): void
    {
        foreach (self::ALLOWED_SEPARATORS as $sep) {
            foreach (['03'.$sep.'1234'.$sep.'5678', $sep.'0312345678', '0312345678'.$sep, '(03)'.$sep.'12345678'] as $input) {
                $this->assertSame('0312345678', PhoneNumber::of($input)->digits(), '入力: '.json_encode($input, JSON_UNESCAPED_UNICODE));
            }
        }
    }

    public function test_電話番号の途中に許さない文字があるとエラー(): void
    {
        // 括弧は電話番号では区切りとして許す（位置は問わない・従来どおり）
        foreach (array_diff(self::FORBIDDEN_CHARS, ['(']) as $ch) {
            foreach (['03'.$ch.'1234-5678', '03-1234'.$ch.'5678'] as $input) {
                try {
                    PhoneNumber::of($input);
                    $this->fail('通ってしまった入力: '.json_encode($input, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
                } catch (InvalidArgumentException) {
                    $this->addToAssertionCount(1);
                }
            }
        }
    }

    public function test_桁数に余裕のある型でも許さない文字は1文字でエラー(): void
    {
        // 口座番号・ゆうちょ番号は後段が strlen だけなので、判定を /[^\d]/u に緩めると '1٣2' が 001٣2 で通ってしまう（前後の NUL は trim で消えるので数字で挟む）
        foreach (self::FORBIDDEN_CHARS as $ch) {
            foreach ([
                static fn () => BankAccountNumber::of('1'.$ch.'2'),
                static fn () => YuchoBango::of('1'.$ch.'2'),
                static fn () => BankCode::of('1'.$ch.'2'),
                static fn () => BranchCode::of('1'.$ch.'2'),
            ] as $make) {
                try {
                    $make();
                    $this->fail('通ってしまった文字: '.json_encode($ch, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
                } catch (InvalidArgumentException) {
                    $this->addToAssertionCount(1);
                }
            }
        }
    }

    public function test_金融機関コードの空はコードの文言でエラー(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('金融機関コードは4桁の数字で入力してください');
        BankCode::of('abcd');
    }

    public function test_支店コードの空は支店コードの文言でエラー(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('支店コードは3桁の数字で入力してください');
        BranchCode::of('');
    }

    public function test_不可視文字の範囲はすべて取り除き範囲の外は弾く(): void
    {
        // DigitInput::INVISIBLE_CLASS の範囲（端も含めてすべて）
        $invisible = [...range(0x200B, 0x200F), ...range(0x202A, 0x202E), 0x2060, ...range(0x2066, 0x2069), 0xFEFF];
        foreach ($invisible as $cp) {
            $this->assertSame('0012', BankCode::of('1'.mb_chr($cp, 'UTF-8').'2')->value(), sprintf('U+%04X', $cp));
        }
        // 範囲のすぐ外・不可視に見えるが許さない文字（ソフトハイフン U+00AD、関数適用 U+2061、U+2065、U+206A、U+FEFE）
        foreach ([0x00AD, 0x2061, 0x2065, 0x206A, 0xFEFE] as $cp) {
            try {
                BankCode::of('1'.mb_chr($cp, 'UTF-8').'2');
                $this->fail(sprintf('通ってしまった: U+%04X', $cp));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_不可視文字で隠したNULも通らない(): void
    {
        // trim() を不可視文字の除去より後に回すと BOM の後ろの NUL が消えて通ってしまう
        foreach (["\u{FEFF}\0〒1234567", "\u{200B}\0".'1234567', '1234567'."\0\u{200B}"] as $input) {
            try {
                PostalCode::of($input);
                $this->fail('通ってしまった入力: '.json_encode($input));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_途中の改行は空白として通る(): void
    {
        // 仕様: /u 付き \s を区切りとして扱う（害が小さいので許容。2026-12-09 決定）
        $this->assertSame('1234567', PostalCode::of("123\n4567")->value());
        $this->assertSame('1234567', PostalCode::of("123\r\n4567")->value());
    }

    public function test_電話番号はダッシュ類をすべてハイフンに揃える(): void
    {
        foreach (['-', '－', '‐', '‑', '‒', '–', '—', '―', '⁃', '−', 'ー', 'ｰ'] as $dash) {
            $this->assertSame('03-1234-5678', PhoneNumber::of('03'.$dash.'1234'.$dash.'5678')->value(), '文字: '.$dash);
        }
    }

    public function test_ルールのエラー文は内部エンコーディングがUTF8以外でもJSONにできる(): void
    {
        $saved = mb_internal_encoding();
        try {
            mb_internal_encoding('SJIS-win');
            $messages = [];
            (new Rules\BankCode)->validate('bank_code', "1\xFF", function (string $message) use (&$messages) {
                $messages[] = $message;
            });
            $this->assertCount(1, $messages);
            $this->assertTrue(mb_check_encoding($messages[0], 'UTF-8'));
            $this->assertNotFalse(json_encode($messages));
        } finally {
            mb_internal_encoding($saved);
        }
    }

    public function test_BMP全体で通る文字の集合が仕様どおり(): void
    {
        // 数字で挟んで通る文字 = 区切り（ダッシュ類・Unicode 空白）・不可視文字・数字（全角含む）だけ
        $expected = [];
        foreach (['-', '－', '‐', '‑', '‒', '–', '—', '―', '⁃', '−', 'ー', 'ｰ'] as $d) {
            $expected[mb_ord($d, 'UTF-8')] = true;
        }
        foreach ([...range(0x200B, 0x200F), ...range(0x202A, 0x202E), 0x2060, ...range(0x2066, 0x2069), 0xFEFF] as $cp) {
            $expected[$cp] = true;
        }
        foreach ([...range(0x30, 0x39), ...range(0xFF10, 0xFF19)] as $cp) {
            $expected[$cp] = true;
        }
        // 空白は実装と同じ式（/\s/u）を使わず固定の一覧にする（PCRE の版で集合が変わったら気づけるように）
        $spaces = [];
        foreach ([...range(0x09, 0x0D), 0x20, 0x85, 0xA0, 0x1680, 0x180E, ...range(0x2000, 0x200A), 0x2028, 0x2029, 0x202F, 0x205F, 0x3000] as $cp) {
            $spaces[$cp] = true;
        }
        $unexpected = [];
        for ($cp = 0x01; $cp <= 0xFFFF; $cp++) {
            if ($cp >= 0xD800 && $cp <= 0xDFFF) {
                continue;
            }
            $ch = mb_chr($cp, 'UTF-8');
            $isSpace = isset($spaces[$cp]);
            $passes = DigitInput::digits('1'.$ch.'2') !== null;
            if ($passes !== (isset($expected[$cp]) || $isSpace)) {
                $unexpected[] = sprintf('U+%04X(%s)', $cp, $passes ? '通る' : '弾く');
            }
        }
        $this->assertSame([], $unexpected);
    }

    public function test_BMPの外の文字は弾く(): void
    {
        // 数学用太字の数字・タグ文字・異体字セレクタ補助・私用面・絵文字
        foreach ([0x1D7CE, 0x1D7D8, 0xE0001, 0xE0020, 0xE007F, 0xE0100, 0xF0000, 0x1F600, 0x10FFFF] as $cp) {
            $this->assertNull(DigitInput::digits('1'.mb_chr($cp, 'UTF-8').'2'), sprintf('U+%04X', $cp));
        }
    }

    public function test_電話番号は書式制御文字を区切りにしない(): void
    {
        foreach ([0x2061, 0x2062, 0x2063, 0x2064, 0x00AD, 0x061C] as $cp) {
            try {
                PhoneNumber::of('03'.mb_chr($cp, 'UTF-8').'12345678');
                $this->fail(sprintf('通ってしまった: U+%04X', $cp));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_BOMの上下の文字は弾く(): void
    {
        foreach ([0xFEFE, 0xFF00] as $cp) {
            $this->assertNull(DigitInput::digits('1'.mb_chr($cp, 'UTF-8').'2'), sprintf('U+%04X', $cp));
        }
    }

    public function test_電話番号は不可視文字や改行ではハイフンにしない(): void
    {
        // v1.3 は /u 無しの正規表現がバイト単位でゼロ幅スペース等をハイフンにしていた（CHANGELOG 参照）
        foreach (["\u{200B}", "\u{2060}", "\u{2066}", "\u{FEFF}", "\u{2003}", "\u{2028}", "\n", "\r\n"] as $ch) {
            $this->assertSame('0312345678', PhoneNumber::of('03'.$ch.'1234'.$ch.'5678')->value(), json_encode($ch));
        }
    }

    public function test_SJIS環境でもルールのエラー文は日本語のまま(): void
    {
        $saved = mb_internal_encoding();
        try {
            mb_internal_encoding('SJIS-win');
            $messages = [];
            (new Rules\BankCode)->validate('bank_code', "1\xFF", function (string $message) use (&$messages) {
                $messages[] = $message;
            });
            $this->assertStringContainsString('金融機関コードは4桁の数字で入力してください', $messages[0] ?? '');
        } finally {
            mb_internal_encoding($saved);
        }
    }
}
