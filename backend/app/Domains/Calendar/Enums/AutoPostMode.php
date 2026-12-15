<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Enums;

enum AutoPostMode: string
{
    case ManualConfirm = 'manual_confirm';
    case AutoPostOnDue = 'auto_post_on_due';
}
