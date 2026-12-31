<?php

namespace common\enums;

use DateTimeImmutable;

/**
 * How long one payment line covers. Stored as the string value in
 * member_payment_item.frequency and fund_type.default_frequency.
 *
 * Monthly to half-yearly periods start in any month and may cross into the
 * next year (e.g. quarterly from Dec 2026 = 01 Dec 2026 to 28 Feb 2027).
 * Calendar year is always January–December; financial year is always April–March.
 */
enum PaymentFrequency: string
{
    case MONTHLY = 'monthly';
    case BIMONTHLY = 'bimonthly';
    case QUARTERLY = 'quarterly';
    case HALF_YEARLY = 'half_yearly';
    case CALENDAR_YEAR = 'calendar_year';
    case FINANCIAL_YEAR = 'financial_year';

    /** First month of the financial year (April). */
    public const FY_START_MONTH = 4;

    public function label(): string
    {
        return match ($this) {
            self::MONTHLY => 'Monthly',
            self::BIMONTHLY => 'Bimonthly',
            self::QUARTERLY => 'Quarterly',
            self::HALF_YEARLY => 'Half-yearly',
            self::CALENDAR_YEAR => 'Calendar year (Jan–Dec)',
            self::FINANCIAL_YEAR => 'Financial year (Apr–Mar)',
        };
    }

    /** Number of months one line of this frequency covers. */
    public function months(): int
    {
        return match ($this) {
            self::MONTHLY => 1,
            self::BIMONTHLY => 2,
            self::QUARTERLY => 3,
            self::HALF_YEARLY => 6,
            self::CALENDAR_YEAR, self::FINANCIAL_YEAR => 12,
        };
    }

    /** Month the period must start in, or null when any start month is allowed. */
    public function fixedStartMonth(): ?int
    {
        return match ($this) {
            self::CALENDAR_YEAR => 1,
            self::FINANCIAL_YEAR => self::FY_START_MONTH,
            default => null,
        };
    }

    /**
     * Exact period covered, from the first day of the start month to the last
     * day of the final month. $month is ignored for calendar and financial year.
     *
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable} [from, to]
     */
    public function period(int $year, int $month): array
    {
        $startMonth = $this->fixedStartMonth() ?? $month;
        $from = (new DateTimeImmutable())->setDate($year, $startMonth, 1)->setTime(0, 0);
        $to = $from->modify('+' . $this->months() . ' months')->modify('-1 day');
        return [$from, $to];
    }

    /** @return array<string, string> value => label, for dropdowns */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }
        return $options;
    }
}
