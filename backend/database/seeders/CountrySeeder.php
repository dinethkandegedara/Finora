<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Reference\Models\Country;
use Illuminate\Database\Seeder;

class CountrySeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $countries = [
            ['code' => 'LK', 'name' => 'Sri Lanka', 'default_currency_code' => 'LKR', 'default_fy_start_month' => 4, 'default_fy_start_day' => 1, 'default_locale' => 'en-LK', 'default_timezone' => 'Asia/Colombo'],
            ['code' => 'US', 'name' => 'United States', 'default_currency_code' => 'USD', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'en-US', 'default_timezone' => 'America/New_York'],
            ['code' => 'GB', 'name' => 'United Kingdom', 'default_currency_code' => 'GBP', 'default_fy_start_month' => 4, 'default_fy_start_day' => 6, 'default_locale' => 'en-GB', 'default_timezone' => 'Europe/London'],
            ['code' => 'IN', 'name' => 'India', 'default_currency_code' => 'INR', 'default_fy_start_month' => 4, 'default_fy_start_day' => 1, 'default_locale' => 'en-IN', 'default_timezone' => 'Asia/Kolkata'],
            ['code' => 'AU', 'name' => 'Australia', 'default_currency_code' => 'AUD', 'default_fy_start_month' => 7, 'default_fy_start_day' => 1, 'default_locale' => 'en-AU', 'default_timezone' => 'Australia/Sydney'],
            ['code' => 'CA', 'name' => 'Canada', 'default_currency_code' => 'CAD', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'en-CA', 'default_timezone' => 'America/Toronto'],
            ['code' => 'SG', 'name' => 'Singapore', 'default_currency_code' => 'SGD', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'en-SG', 'default_timezone' => 'Asia/Singapore'],
            ['code' => 'AE', 'name' => 'United Arab Emirates', 'default_currency_code' => 'AED', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'en-AE', 'default_timezone' => 'Asia/Dubai'],
            ['code' => 'SA', 'name' => 'Saudi Arabia', 'default_currency_code' => 'SAR', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'ar-SA', 'default_timezone' => 'Asia/Riyadh'],
            ['code' => 'QA', 'name' => 'Qatar', 'default_currency_code' => 'QAR', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'ar-QA', 'default_timezone' => 'Asia/Qatar'],
            ['code' => 'KW', 'name' => 'Kuwait', 'default_currency_code' => 'KWD', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'ar-KW', 'default_timezone' => 'Asia/Kuwait'],
            ['code' => 'BH', 'name' => 'Bahrain', 'default_currency_code' => 'BHD', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'ar-BH', 'default_timezone' => 'Asia/Bahrain'],
            ['code' => 'OM', 'name' => 'Oman', 'default_currency_code' => 'OMR', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'ar-OM', 'default_timezone' => 'Asia/Muscat'],
            ['code' => 'JO', 'name' => 'Jordan', 'default_currency_code' => 'JOD', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'ar-JO', 'default_timezone' => 'Asia/Amman'],
            ['code' => 'TN', 'name' => 'Tunisia', 'default_currency_code' => 'TND', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'fr-TN', 'default_timezone' => 'Africa/Tunis'],
            ['code' => 'DE', 'name' => 'Germany', 'default_currency_code' => 'EUR', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'de-DE', 'default_timezone' => 'Europe/Berlin'],
            ['code' => 'FR', 'name' => 'France', 'default_currency_code' => 'EUR', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'fr-FR', 'default_timezone' => 'Europe/Paris'],
            ['code' => 'IT', 'name' => 'Italy', 'default_currency_code' => 'EUR', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'it-IT', 'default_timezone' => 'Europe/Rome'],
            ['code' => 'ES', 'name' => 'Spain', 'default_currency_code' => 'EUR', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'es-ES', 'default_timezone' => 'Europe/Madrid'],
            ['code' => 'NL', 'name' => 'Netherlands', 'default_currency_code' => 'EUR', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'nl-NL', 'default_timezone' => 'Europe/Amsterdam'],
            ['code' => 'IE', 'name' => 'Ireland', 'default_currency_code' => 'EUR', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'en-IE', 'default_timezone' => 'Europe/Dublin'],
            ['code' => 'CH', 'name' => 'Switzerland', 'default_currency_code' => 'CHF', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'de-CH', 'default_timezone' => 'Europe/Zurich'],
            ['code' => 'JP', 'name' => 'Japan', 'default_currency_code' => 'JPY', 'default_fy_start_month' => 4, 'default_fy_start_day' => 1, 'default_locale' => 'ja-JP', 'default_timezone' => 'Asia/Tokyo'],
            ['code' => 'KR', 'name' => 'South Korea', 'default_currency_code' => 'KRW', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'ko-KR', 'default_timezone' => 'Asia/Seoul'],
            ['code' => 'CN', 'name' => 'China', 'default_currency_code' => 'CNY', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'zh-CN', 'default_timezone' => 'Asia/Shanghai'],
            ['code' => 'HK', 'name' => 'Hong Kong', 'default_currency_code' => 'HKD', 'default_fy_start_month' => 4, 'default_fy_start_day' => 1, 'default_locale' => 'en-HK', 'default_timezone' => 'Asia/Hong_Kong'],
            ['code' => 'TW', 'name' => 'Taiwan', 'default_currency_code' => 'TWD', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'zh-TW', 'default_timezone' => 'Asia/Taipei'],
            ['code' => 'NZ', 'name' => 'New Zealand', 'default_currency_code' => 'NZD', 'default_fy_start_month' => 4, 'default_fy_start_day' => 1, 'default_locale' => 'en-NZ', 'default_timezone' => 'Pacific/Auckland'],
            ['code' => 'MY', 'name' => 'Malaysia', 'default_currency_code' => 'MYR', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'ms-MY', 'default_timezone' => 'Asia/Kuala_Lumpur'],
            ['code' => 'TH', 'name' => 'Thailand', 'default_currency_code' => 'THB', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'th-TH', 'default_timezone' => 'Asia/Bangkok'],
            ['code' => 'ID', 'name' => 'Indonesia', 'default_currency_code' => 'IDR', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'id-ID', 'default_timezone' => 'Asia/Jakarta'],
            ['code' => 'PH', 'name' => 'Philippines', 'default_currency_code' => 'PHP', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'en-PH', 'default_timezone' => 'Asia/Manila'],
            ['code' => 'VN', 'name' => 'Vietnam', 'default_currency_code' => 'VND', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'vi-VN', 'default_timezone' => 'Asia/Ho_Chi_Minh'],
            ['code' => 'PK', 'name' => 'Pakistan', 'default_currency_code' => 'PKR', 'default_fy_start_month' => 7, 'default_fy_start_day' => 1, 'default_locale' => 'en-PK', 'default_timezone' => 'Asia/Karachi'],
            ['code' => 'BD', 'name' => 'Bangladesh', 'default_currency_code' => 'BDT', 'default_fy_start_month' => 7, 'default_fy_start_day' => 1, 'default_locale' => 'bn-BD', 'default_timezone' => 'Asia/Dhaka'],
            ['code' => 'NP', 'name' => 'Nepal', 'default_currency_code' => 'NPR', 'default_fy_start_month' => 7, 'default_fy_start_day' => 16, 'default_locale' => 'ne-NP', 'default_timezone' => 'Asia/Kathmandu'],
            ['code' => 'ZA', 'name' => 'South Africa', 'default_currency_code' => 'ZAR', 'default_fy_start_month' => 3, 'default_fy_start_day' => 1, 'default_locale' => 'en-ZA', 'default_timezone' => 'Africa/Johannesburg'],
            ['code' => 'BR', 'name' => 'Brazil', 'default_currency_code' => 'BRL', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'pt-BR', 'default_timezone' => 'America/Sao_Paulo'],
            ['code' => 'MX', 'name' => 'Mexico', 'default_currency_code' => 'MXN', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'es-MX', 'default_timezone' => 'America/Mexico_City'],
            ['code' => 'CL', 'name' => 'Chile', 'default_currency_code' => 'CLP', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'es-CL', 'default_timezone' => 'America/Santiago'],
            ['code' => 'SE', 'name' => 'Sweden', 'default_currency_code' => 'SEK', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'sv-SE', 'default_timezone' => 'Europe/Stockholm'],
            ['code' => 'NO', 'name' => 'Norway', 'default_currency_code' => 'NOK', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'nb-NO', 'default_timezone' => 'Europe/Oslo'],
            ['code' => 'DK', 'name' => 'Denmark', 'default_currency_code' => 'DKK', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'da-DK', 'default_timezone' => 'Europe/Copenhagen'],
            ['code' => 'IS', 'name' => 'Iceland', 'default_currency_code' => 'ISK', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'is-IS', 'default_timezone' => 'Atlantic/Reykjavik'],
            ['code' => 'PL', 'name' => 'Poland', 'default_currency_code' => 'PLN', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'pl-PL', 'default_timezone' => 'Europe/Warsaw'],
            ['code' => 'CZ', 'name' => 'Czechia', 'default_currency_code' => 'CZK', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'cs-CZ', 'default_timezone' => 'Europe/Prague'],
            ['code' => 'HU', 'name' => 'Hungary', 'default_currency_code' => 'HUF', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'hu-HU', 'default_timezone' => 'Europe/Budapest'],
            ['code' => 'RO', 'name' => 'Romania', 'default_currency_code' => 'RON', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'ro-RO', 'default_timezone' => 'Europe/Bucharest'],
            ['code' => 'TR', 'name' => 'Turkey', 'default_currency_code' => 'TRY', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'tr-TR', 'default_timezone' => 'Europe/Istanbul'],
            ['code' => 'IL', 'name' => 'Israel', 'default_currency_code' => 'ILS', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'he-IL', 'default_timezone' => 'Asia/Jerusalem'],
            ['code' => 'EG', 'name' => 'Egypt', 'default_currency_code' => 'EGP', 'default_fy_start_month' => 7, 'default_fy_start_day' => 1, 'default_locale' => 'ar-EG', 'default_timezone' => 'Africa/Cairo'],
            ['code' => 'NG', 'name' => 'Nigeria', 'default_currency_code' => 'NGN', 'default_fy_start_month' => 1, 'default_fy_start_day' => 1, 'default_locale' => 'en-NG', 'default_timezone' => 'Africa/Lagos'],
            ['code' => 'KE', 'name' => 'Kenya', 'default_currency_code' => 'KES', 'default_fy_start_month' => 7, 'default_fy_start_day' => 1, 'default_locale' => 'en-KE', 'default_timezone' => 'Africa/Nairobi'],
        ];

        $rows = array_map(
            static fn (array $row): array => [
                'code' => $row['code'],
                'name' => $row['name'],
                'default_currency_code' => $row['default_currency_code'],
                'default_fy_start_month' => $row['default_fy_start_month'],
                'default_fy_start_day' => $row['default_fy_start_day'],
                'default_locale' => $row['default_locale'],
                'default_timezone' => $row['default_timezone'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $countries,
        );

        Country::query()->upsert(
            $rows,
            ['code'],
            [
                'name',
                'default_currency_code',
                'default_fy_start_month',
                'default_fy_start_day',
                'default_locale',
                'default_timezone',
                'is_active',
                'updated_at',
            ],
        );
    }
}
