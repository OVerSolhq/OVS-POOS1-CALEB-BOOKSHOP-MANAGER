<?php

namespace App\Support;

use InvalidArgumentException;
use JsonSerializable;

class Money implements JsonSerializable
{
    public function __construct(
        public readonly int $amount,
        public readonly string $currency,
    ) {}

    /**
     * Build a money value from integer minor units (kobo for NGN).
     */
    public static function of(int $amount, ?string $currency = null): self
    {
        return new self($amount, $currency ?? self::defaultCurrency());
    }

    /**
     * Parse a human decimal amount such as "1500.50" into minor units.
     *
     * @throws InvalidArgumentException
     */
    public static function fromDecimal(string $amount, ?string $currency = null): self
    {
        $normalized = str_replace([',', ' '], '', trim($amount));

        if ($normalized === '') {
            throw new InvalidArgumentException('A money amount is required.');
        }

        if (! preg_match('/^-?\d+(\.\d{1,2})?$/', $normalized)) {
            throw new InvalidArgumentException("Invalid money amount [{$amount}].");
        }

        $negative = str_starts_with($normalized, '-');
        $normalized = ltrim($normalized, '-');

        [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');

        $minor = ((int) $whole) * 100 + (int) str_pad($fraction, 2, '0');

        return new self($negative ? -$minor : $minor, $currency ?? self::defaultCurrency());
    }

    /**
     * The total of a list of money values.
     *
     * @param  iterable<Money>  $values
     */
    public static function sum(iterable $values, ?string $currency = null): self
    {
        $total = 0;
        $resolved = $currency;

        foreach ($values as $value) {
            $total += $value->amount;
            $resolved ??= $value->currency;
        }

        return new self($total, $resolved ?? self::defaultCurrency());
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount + $other->amount, $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount - $other->amount, $this->currency);
    }

    public function multiply(int $quantity): self
    {
        return new self($this->amount * $quantity, $this->currency);
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->amount === $other->amount;
    }

    public function isZero(): bool
    {
        return $this->amount === 0;
    }

    public function isNegative(): bool
    {
        return $this->amount < 0;
    }

    /**
     * The amount as a plain decimal string, e.g. "1500.50".
     */
    public function decimal(): string
    {
        $absolute = abs($this->amount);

        return ($this->amount < 0 ? '-' : '')
            .intdiv($absolute, 100)
            .'.'
            .str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * The amount formatted for display, e.g. "₦1,500.50".
     */
    public function format(): string
    {
        $absolute = abs($this->amount);
        $fraction = str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);

        return ($this->amount < 0 ? '-' : '')
            .self::symbol($this->currency)
            .number_format(intdiv($absolute, 100))
            .'.'.$fraction;
    }

    /**
     * @return array{amount: int, currency: string, decimal: string}
     */
    public function toArray(): array
    {
        return [
            'amount' => $this->amount,
            'currency' => $this->currency,
            'decimal' => $this->decimal(),
        ];
    }

    /**
     * @return array{amount: int, currency: string, decimal: string}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function __toString(): string
    {
        return $this->decimal();
    }

    protected static function defaultCurrency(): string
    {
        return (string) config('app.currency', 'NGN');
    }

    protected static function symbol(string $currency): string
    {
        return match (strtoupper($currency)) {
            'NGN' => '₦',
            'USD' => '$',
            'EUR' => '€',
            'GBP' => '£',
            default => strtoupper($currency).' ',
        };
    }

    protected function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException(
                "Cannot combine [{$this->currency}] with [{$other->currency}]."
            );
        }
    }
}
