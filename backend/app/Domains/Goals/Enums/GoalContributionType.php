<?php

declare(strict_types=1);

namespace App\Domains\Goals\Enums;

enum GoalContributionType: string
{
    case Earmark = 'earmark';
    case Release = 'release';
    case TransferContribution = 'transfer_contribution';
    case InterestCredit = 'interest_credit';
    case Adjustment = 'adjustment';
}
