<?php

namespace common\enums;

/**
 * How a payment was made. Stored as the string value in member_payment.payment_mode.
 */
enum PaymentMode: string
{
    case CASH = 'cash';
    case CHEQUE = 'cheque';
    case BANK_TRANSFER = 'bank_transfer';
    case UPI = 'upi';

    public function label(): string
    {
        return match ($this) {
            self::CASH => 'Cash',
            self::CHEQUE => 'Cheque',
            self::BANK_TRANSFER => 'Bank transfer',
            self::UPI => 'UPI',
        };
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
