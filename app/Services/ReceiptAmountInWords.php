<?php

namespace App\Services;

/** Spells receipt amounts using Indian place values. */
class ReceiptAmountInWords
{
    private const UNITS = [
        'zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten',
        'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen',
    ];

    private const TENS = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

    /** Format the payment model's decimal amount without rounding through a float. */
    public function format(string $amount): string
    {
        [$rupees, $paise] = explode('.', ltrim($amount, '-'), 2) + [1 => '00'];
        $whole = (int) $rupees;
        $fraction = (int) str_pad($paise, 2, '0');
        $words = $this->spell($whole).($whole === 1 ? ' rupee' : ' rupees');
        if ($fraction > 0) {
            $words .= ' and '.$this->spell($fraction).($fraction === 1 ? ' paisa' : ' paise');
        }

        return ucfirst((str_starts_with($amount, '-') ? 'minus ' : '').$words.' only');
    }

    private function spell(int $number): string
    {
        foreach ([10000000 => 'crore', 100000 => 'lakh', 1000 => 'thousand', 100 => 'hundred'] as $divisor => $label) {
            if ($number >= $divisor) {
                $rest = $number % $divisor;

                return $this->spell(intdiv($number, $divisor)).' '.$label.($rest ? ' '.$this->spell($rest) : '');
            }
        }

        if ($number < 20) {
            return self::UNITS[$number];
        }

        return self::TENS[intdiv($number, 10)].($number % 10 ? '-'.self::UNITS[$number % 10] : '');
    }
}
