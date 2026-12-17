<?php

declare(strict_types=1);

namespace App\Domains\Documents\Enums;

enum DocumentCategory: string
{
    case Receipt = 'receipt';
    case BankStatement = 'bank_statement';
    case LoanAgreement = 'loan_agreement';
    case LeaseAgreement = 'lease_agreement';
    case GoldPawnTicket = 'gold_pawn_ticket';
    case InsurancePolicy = 'insurance_policy';
    case TaxDocument = 'tax_document';
    case VehicleServiceInvoice = 'vehicle_service_invoice';
    case Warranty = 'warranty';
    case IncomePayslip = 'income_payslip';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
