<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    public function test_it_parses_decimal_amounts_into_minor_units(): void
    {
        $this->assertSame(150050, Money::fromDecimal('1500.50')->amount);
        $this->assertSame(150000, Money::fromDecimal('1500')->amount);
        $this->assertSame(150005, Money::fromDecimal('1500.05')->amount);
        $this->assertSame(1500, Money::fromDecimal('15')->amount);
        $this->assertSame(5, Money::fromDecimal('0.05')->amount);
        $this->assertSame(150050, Money::fromDecimal('1,500.50')->amount);
    }

    public function test_it_parses_negative_amounts(): void
    {
        $this->assertSame(-150050, Money::fromDecimal('-1500.50')->amount);
    }

    public function test_it_rejects_amounts_that_are_not_money(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromDecimal('12.345');
    }

    public function test_it_requires_an_amount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromDecimal('   ');
    }

    public function test_it_formats_and_prints_amounts(): void
    {
        $money = Money::of(150050, 'USD');

        $this->assertSame('1500.50', $money->decimal());
        $this->assertSame('$1,500.50', $money->format());
        $this->assertSame('1500.50', (string) $money);
    }

    public function test_it_adds_subtracts_and_multiplies(): void
    {
        $price = Money::of(150050, 'NGN');

        $this->assertSame(300100, $price->add($price)->amount);
        $this->assertSame(0, $price->subtract($price)->amount);
        $this->assertSame(450150, $price->multiply(3)->amount);
    }

    public function test_it_refuses_to_mix_currencies(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::of(100, 'NGN')->add(Money::of(100, 'USD'));
    }

    public function test_it_sums_a_list_of_amounts(): void
    {
        $total = Money::sum([
            Money::of(100, 'NGN'),
            Money::of(250, 'NGN'),
        ]);

        $this->assertSame(350, $total->amount);
        $this->assertSame('NGN', $total->currency);
    }
}
