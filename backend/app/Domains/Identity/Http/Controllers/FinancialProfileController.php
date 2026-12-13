<?php

declare(strict_types=1);

namespace App\Domains\Identity\Http\Controllers;

use App\Domains\Identity\Http\Requests\UpdateFinancialProfileRequest;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Services\ProfileUpdateService;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinancialProfileController
{
    public function __construct(
        private readonly ProfileUpdateService $profileService,
    ) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $profile = $user->financialProfile()->firstOrFail();

        return ApiResponder::ok([
            'base_currency_code' => $profile->base_currency_code,
            'financial_year_start_month' => $profile->financial_year_start_month,
            'financial_year_start_day' => $profile->financial_year_start_day,
            'experience_mode' => $profile->experience_mode,
            'default_rounding_mode' => $profile->default_rounding_mode,
        ]);
    }

    public function update(UpdateFinancialProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $profile = $this->profileService->updateFinancialProfile($user, $request->validated());

        return ApiResponder::ok([
            'base_currency_code' => $profile->base_currency_code,
            'financial_year_start_month' => $profile->financial_year_start_month,
            'financial_year_start_day' => $profile->financial_year_start_day,
            'experience_mode' => $profile->experience_mode,
            'default_rounding_mode' => $profile->default_rounding_mode,
        ]);
    }
}
