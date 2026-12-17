<?php

declare(strict_types=1);

namespace App\Domains\Documents\Enums;

enum DocumentAccessAction: string
{
    case Uploaded = 'uploaded';
    case Previewed = 'previewed';
    case Downloaded = 'downloaded';
    case Attached = 'attached';
    case Detached = 'detached';
    case Deleted = 'deleted';
}
