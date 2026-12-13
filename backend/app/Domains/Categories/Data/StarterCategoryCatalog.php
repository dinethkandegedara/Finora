<?php

declare(strict_types=1);

namespace App\Domains\Categories\Data;

use App\Domains\Categories\Enums\CategoryDomainType;

final class StarterCategoryCatalog
{
    /**
     * Internationally neutral starter categories across all 4 domains.
     * Zero country-specific tax agency or regional brand names.
     *
     * @return list<array{
     *     domain: CategoryDomainType,
     *     name: string,
     *     slug: string,
     *     icon_key: string,
     *     color_token: string,
     *     children?: list<array{name: string, slug: string, icon_key: string, color_token: string}>
     * }>
     */
    public static function definitions(): array
    {
        return [
            // INCOME
            ['domain' => CategoryDomainType::INCOME, 'name' => 'Salary & Wages', 'slug' => 'salary-wages', 'icon_key' => 'zmdi-money-box', 'color_token' => '#22c55e'],
            ['domain' => CategoryDomainType::INCOME, 'name' => 'Freelance & Consulting', 'slug' => 'freelance-consulting', 'icon_key' => 'zmdi-laptop', 'color_token' => '#10b981'],
            ['domain' => CategoryDomainType::INCOME, 'name' => 'Gig Work & Delivery', 'slug' => 'gig-work-delivery', 'icon_key' => 'zmdi-bike', 'color_token' => '#14b8a6'],
            ['domain' => CategoryDomainType::INCOME, 'name' => 'Business Income', 'slug' => 'business-income', 'icon_key' => 'zmdi-store', 'color_token' => '#06b6d4'],
            ['domain' => CategoryDomainType::INCOME, 'name' => 'Rental Income', 'slug' => 'rental-income', 'icon_key' => 'zmdi-home', 'color_token' => '#0ea5e9'],
            ['domain' => CategoryDomainType::INCOME, 'name' => 'Investment Income', 'slug' => 'investment-income', 'icon_key' => 'zmdi-trending-up', 'color_token' => '#3b82f6'],
            ['domain' => CategoryDomainType::INCOME, 'name' => 'Commission & Bonus', 'slug' => 'commission-bonus', 'icon_key' => 'zmdi-star', 'color_token' => '#84cc16'],
            ['domain' => CategoryDomainType::INCOME, 'name' => 'Gifts & Other Income', 'slug' => 'gifts-other-income', 'icon_key' => 'zmdi-card-giftcard', 'color_token' => '#a855f7'],

            // EXPENSE
            [
                'domain' => CategoryDomainType::EXPENSE,
                'name' => 'Housing & Utilities',
                'slug' => 'housing-utilities',
                'icon_key' => 'zmdi-home',
                'color_token' => '#3b82f6',
                'children' => [
                    ['name' => 'Rent & Mortgage', 'slug' => 'rent-mortgage', 'icon_key' => 'zmdi-key', 'color_token' => '#3b82f6'],
                    ['name' => 'Electricity & Water', 'slug' => 'electricity-water', 'icon_key' => 'zmdi-flash', 'color_token' => '#0ea5e9'],
                    ['name' => 'Internet & Phone', 'slug' => 'internet-phone', 'icon_key' => 'zmdi-wifi-alt', 'color_token' => '#06b6d4'],
                ],
            ],
            [
                'domain' => CategoryDomainType::EXPENSE,
                'name' => 'Food & Dining',
                'slug' => 'food-dining',
                'icon_key' => 'zmdi-cutlery',
                'color_token' => '#f97316',
                'children' => [
                    ['name' => 'Groceries', 'slug' => 'groceries', 'icon_key' => 'zmdi-shopping-basket', 'color_token' => '#f97316'],
                    ['name' => 'Dining Out', 'slug' => 'dining-out', 'icon_key' => 'zmdi-coffee', 'color_token' => '#fb923c'],
                ],
            ],
            [
                'domain' => CategoryDomainType::EXPENSE,
                'name' => 'Transportation & Vehicle',
                'slug' => 'transportation-vehicle',
                'icon_key' => 'zmdi-car',
                'color_token' => '#eab308',
                'children' => [
                    ['name' => 'Fuel', 'slug' => 'fuel', 'icon_key' => 'zmdi-gas-station', 'color_token' => '#eab308'],
                    ['name' => 'Public Transit & Rides', 'slug' => 'public-transit-rides', 'icon_key' => 'zmdi-bus', 'color_token' => '#facc15'],
                    ['name' => 'Vehicle Maintenance & Parts', 'slug' => 'vehicle-maintenance-parts', 'icon_key' => 'zmdi-wrench', 'color_token' => '#ca8a04'],
                    ['name' => 'Insurance & Licensing', 'slug' => 'insurance-licensing', 'icon_key' => 'zmdi-shield-security', 'color_token' => '#a16207'],
                ],
            ],
            ['domain' => CategoryDomainType::EXPENSE, 'name' => 'Healthcare & Medical', 'slug' => 'healthcare-medical', 'icon_key' => 'zmdi-hospital', 'color_token' => '#ef4444'],
            ['domain' => CategoryDomainType::EXPENSE, 'name' => 'Education', 'slug' => 'education', 'icon_key' => 'zmdi-graduation-cap', 'color_token' => '#6366f1'],
            ['domain' => CategoryDomainType::EXPENSE, 'name' => 'Personal & Shopping', 'slug' => 'personal-shopping', 'icon_key' => 'zmdi-shopping-cart', 'color_token' => '#ec4899'],
            ['domain' => CategoryDomainType::EXPENSE, 'name' => 'Entertainment & Subscriptions', 'slug' => 'entertainment-subscriptions', 'icon_key' => 'zmdi-tv-play', 'color_token' => '#8b5cf6'],
            ['domain' => CategoryDomainType::EXPENSE, 'name' => 'Taxes & Payroll Deductions', 'slug' => 'taxes-payroll-deductions', 'icon_key' => 'zmdi-receipt', 'color_token' => '#64748b'],
            ['domain' => CategoryDomainType::EXPENSE, 'name' => 'Debt Interest & Bank Fees', 'slug' => 'debt-interest-bank-fees', 'icon_key' => 'zmdi-balance', 'color_token' => '#dc2626'],
            ['domain' => CategoryDomainType::EXPENSE, 'name' => 'Income Activity Operating Costs', 'slug' => 'income-activity-operating-costs', 'icon_key' => 'zmdi-case', 'color_token' => '#0d9488'],
            ['domain' => CategoryDomainType::EXPENSE, 'name' => 'Giving & Other Expenses', 'slug' => 'giving-other-expenses', 'icon_key' => 'zmdi-favorite', 'color_token' => '#f43f5e'],

            // ASSET
            ['domain' => CategoryDomainType::ASSET, 'name' => 'Real Property', 'slug' => 'real-property', 'icon_key' => 'zmdi-city', 'color_token' => '#0ea5e9'],
            ['domain' => CategoryDomainType::ASSET, 'name' => 'Vehicles', 'slug' => 'vehicles', 'icon_key' => 'zmdi-car', 'color_token' => '#3b82f6'],
            ['domain' => CategoryDomainType::ASSET, 'name' => 'Gold & Jewellery', 'slug' => 'gold-jewellery', 'icon_key' => 'zmdi-diamond', 'color_token' => '#f59e0b'],
            ['domain' => CategoryDomainType::ASSET, 'name' => 'Securities & Investments', 'slug' => 'securities-investments', 'icon_key' => 'zmdi-trending-up', 'color_token' => '#10b981'],
            ['domain' => CategoryDomainType::ASSET, 'name' => 'Business & Equipment', 'slug' => 'business-equipment', 'icon_key' => 'zmdi-devices', 'color_token' => '#6366f1'],
            ['domain' => CategoryDomainType::ASSET, 'name' => 'Other Valuables', 'slug' => 'other-valuables', 'icon_key' => 'zmdi-archive', 'color_token' => '#8b5cf6'],

            // LIABILITY
            ['domain' => CategoryDomainType::LIABILITY, 'name' => 'Personal Loans', 'slug' => 'personal-loans', 'icon_key' => 'zmdi-assignment', 'color_token' => '#ef4444'],
            ['domain' => CategoryDomainType::LIABILITY, 'name' => 'Vehicle Leases', 'slug' => 'vehicle-leases', 'icon_key' => 'zmdi-car', 'color_token' => '#f97316'],
            ['domain' => CategoryDomainType::LIABILITY, 'name' => 'Gold Pawn Loans', 'slug' => 'gold-pawn-loans', 'icon_key' => 'zmdi-diamond', 'color_token' => '#eab308'],
            ['domain' => CategoryDomainType::LIABILITY, 'name' => 'Mortgages', 'slug' => 'mortgages', 'icon_key' => 'zmdi-home', 'color_token' => '#dc2626'],
            ['domain' => CategoryDomainType::LIABILITY, 'name' => 'Credit Cards', 'slug' => 'credit-cards', 'icon_key' => 'zmdi-card', 'color_token' => '#ec4899'],
            ['domain' => CategoryDomainType::LIABILITY, 'name' => 'Informal Borrowing', 'slug' => 'informal-borrowing', 'icon_key' => 'zmdi-accounts', 'color_token' => '#f43f5e'],
            ['domain' => CategoryDomainType::LIABILITY, 'name' => 'Business-Related Personal Debt', 'slug' => 'business-related-personal-debt', 'icon_key' => 'zmdi-case', 'color_token' => '#be123c'],
        ];
    }
}
