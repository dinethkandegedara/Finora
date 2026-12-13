<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Reference\Models\Currency;
use Illuminate\Database\Seeder;

class CurrencySeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $currencies = [
            // 0-decimal ISO-4217 currencies
            ['code' => 'JPY', 'name' => 'Japanese Yen', 'symbol' => '¥', 'decimal_digits' => 0, 'symbol_position' => 'prefix'],
            ['code' => 'KRW', 'name' => 'South Korean Won', 'symbol' => '₩', 'decimal_digits' => 0, 'symbol_position' => 'prefix'],
            ['code' => 'VND', 'name' => 'Vietnamese Dong', 'symbol' => '₫', 'decimal_digits' => 0, 'symbol_position' => 'suffix'],
            ['code' => 'CLP', 'name' => 'Chilean Peso', 'symbol' => '$', 'decimal_digits' => 0, 'symbol_position' => 'prefix'],
            ['code' => 'ISK', 'name' => 'Icelandic Króna', 'symbol' => 'kr', 'decimal_digits' => 0, 'symbol_position' => 'suffix'],

            // 2-decimal ISO-4217 currencies
            ['code' => 'LKR', 'name' => 'Sri Lankan Rupee', 'symbol' => 'Rs', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'GBP', 'name' => 'British Pound Sterling', 'symbol' => '£', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'INR', 'name' => 'Indian Rupee', 'symbol' => '₹', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'AUD', 'name' => 'Australian Dollar', 'symbol' => 'A$', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'CAD', 'name' => 'Canadian Dollar', 'symbol' => 'C$', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'SGD', 'name' => 'Singapore Dollar', 'symbol' => 'S$', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'AED', 'name' => 'UAE Dirham', 'symbol' => 'AED', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'SAR', 'name' => 'Saudi Riyal', 'symbol' => 'SAR', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'QAR', 'name' => 'Qatari Riyal', 'symbol' => 'QAR', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'CHF', 'name' => 'Swiss Franc', 'symbol' => 'CHF', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'CNY', 'name' => 'Chinese Yuan', 'symbol' => '¥', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'HKD', 'name' => 'Hong Kong Dollar', 'symbol' => 'HK$', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'NZD', 'name' => 'New Zealand Dollar', 'symbol' => 'NZ$', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'MYR', 'name' => 'Malaysian Ringgit', 'symbol' => 'RM', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'THB', 'name' => 'Thai Baht', 'symbol' => '฿', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'IDR', 'name' => 'Indonesian Rupiah', 'symbol' => 'Rp', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'PHP', 'name' => 'Philippine Peso', 'symbol' => '₱', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'PKR', 'name' => 'Pakistani Rupee', 'symbol' => 'Rs', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'BDT', 'name' => 'Bangladeshi Taka', 'symbol' => '৳', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'NPR', 'name' => 'Nepalese Rupee', 'symbol' => 'Rs', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'ZAR', 'name' => 'South African Rand', 'symbol' => 'R', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'BRL', 'name' => 'Brazilian Real', 'symbol' => 'R$', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'MXN', 'name' => 'Mexican Peso', 'symbol' => 'MX$', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'SEK', 'name' => 'Swedish Krona', 'symbol' => 'kr', 'decimal_digits' => 2, 'symbol_position' => 'suffix'],
            ['code' => 'NOK', 'name' => 'Norwegian Krone', 'symbol' => 'kr', 'decimal_digits' => 2, 'symbol_position' => 'suffix'],
            ['code' => 'DKK', 'name' => 'Danish Krone', 'symbol' => 'kr', 'decimal_digits' => 2, 'symbol_position' => 'suffix'],
            ['code' => 'PLN', 'name' => 'Polish Złoty', 'symbol' => 'zł', 'decimal_digits' => 2, 'symbol_position' => 'suffix'],
            ['code' => 'TRY', 'name' => 'Turkish Lira', 'symbol' => '₺', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'ILS', 'name' => 'Israeli New Shekel', 'symbol' => '₪', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'EGP', 'name' => 'Egyptian Pound', 'symbol' => 'E£', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'NGN', 'name' => 'Nigerian Naira', 'symbol' => '₦', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'KES', 'name' => 'Kenyan Shilling', 'symbol' => 'KSh', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'TWD', 'name' => 'New Taiwan Dollar', 'symbol' => 'NT$', 'decimal_digits' => 2, 'symbol_position' => 'prefix'],
            ['code' => 'CZK', 'name' => 'Czech Koruna', 'symbol' => 'Kč', 'decimal_digits' => 2, 'symbol_position' => 'suffix'],
            ['code' => 'HUF', 'name' => 'Hungarian Forint', 'symbol' => 'Ft', 'decimal_digits' => 2, 'symbol_position' => 'suffix'],
            ['code' => 'RON', 'name' => 'Romanian Leu', 'symbol' => 'lei', 'decimal_digits' => 2, 'symbol_position' => 'suffix'],

            // 3-decimal ISO-4217 currencies
            ['code' => 'KWD', 'name' => 'Kuwaiti Dinar', 'symbol' => 'KD', 'decimal_digits' => 3, 'symbol_position' => 'prefix'],
            ['code' => 'BHD', 'name' => 'Bahraini Dinar', 'symbol' => 'BD', 'decimal_digits' => 3, 'symbol_position' => 'prefix'],
            ['code' => 'OMR', 'name' => 'Omani Rial', 'symbol' => 'OMR', 'decimal_digits' => 3, 'symbol_position' => 'prefix'],
            ['code' => 'JOD', 'name' => 'Jordanian Dinar', 'symbol' => 'JD', 'decimal_digits' => 3, 'symbol_position' => 'prefix'],
            ['code' => 'TND', 'name' => 'Tunisian Dinar', 'symbol' => 'DT', 'decimal_digits' => 3, 'symbol_position' => 'suffix'],
        ];

        $rows = array_map(
            static fn (array $row): array => [
                'code' => $row['code'],
                'name' => $row['name'],
                'symbol' => $row['symbol'],
                'decimal_digits' => $row['decimal_digits'],
                'symbol_position' => $row['symbol_position'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $currencies,
        );

        Currency::query()->upsert(
            $rows,
            ['code'],
            ['name', 'symbol', 'decimal_digits', 'symbol_position', 'is_active', 'updated_at'],
        );
    }
}
