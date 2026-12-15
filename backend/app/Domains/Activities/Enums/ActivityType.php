<?php

declare(strict_types=1);

namespace App\Domains\Activities\Enums;

enum ActivityType: string
{
    case GigWork = 'gig_work';
    case RideHailing = 'ride_hailing';
    case FoodDelivery = 'food_delivery';
    case Freelancing = 'freelancing';
    case Rental = 'rental';
    case PersonalProject = 'personal_project';
    case Other = 'other';
}
