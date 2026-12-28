<?php

namespace Tests\Unit;

use App\Enums\Currency;
use App\Support\Money;
use App\Support\Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SupportTest extends TestCase
{
    public static function phones(): array
    {
        return [
            ['012 000 001', '+85512000001'],
            ['012-000-001', '+85512000001'],
            ['+855 12 000 001', '+85512000001'],
            ['+855 012 000 001', '+85512000001'],
            ['00855 12000001', '+85512000001'],
            ['85512000001', '+85512000001'],
            ['០១២ ០០០ ០០១', '+85512000001'],
            ['097 123 4567', '+855971234567'],
            ['+66 81 234 5678', '+66812345678'],
            ['12345', null],
            ['hello', null],
            ['', null],
            [null, null],
        ];
    }

    #[DataProvider('phones')]
    public function test_phone_numbers_are_stored_one_way(?string $typed, ?string $stored): void
    {
        $this->assertSame($stored, Phone::normalize($typed));
    }

    public function test_money_never_uses_floats(): void
    {
        $this->assertSame(5050, Money::toMinor('50.5', Currency::USD));
        $this->assertSame(1999, Money::toMinor('19.99', Currency::USD));
        $this->assertSame(200000, Money::toMinor(Money::clean('200,000'), Currency::KHR));
        $this->assertSame('50.05', Money::toInput(5005, Currency::USD));
        $this->assertSame('200000', Money::toInput(200000, Currency::KHR));
    }

    public function test_khmer_and_english_have_the_same_words(): void
    {
        $root = dirname(__DIR__, 2);
        $json = fn ($lang) => array_keys(json_decode(file_get_contents("$root/resources/js/lang/$lang.json"), true));
        $php = fn ($lang) => array_keys(require "$root/lang/$lang/messages.php");

        $this->assertSame($json('en'), $json('km'));
        $this->assertSame($php('en'), $php('km'));
    }
}
