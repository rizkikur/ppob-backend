<?php

namespace App\Domain\Partner\Services;

use App\Domain\Auth\Models\User;
use App\Domain\Auth\Models\UserTier;
use App\Domain\Partner\Models\Partner;
use App\Domain\Wallet\Models\Wallet;
use Illuminate\Support\Facades\DB;

class PartnerAccountService
{
    public function getOrCreateUser(Partner $partner): User
    {
        if ($partner->user_id && $partner->user) {
            return $partner->user;
        }

        return DB::transaction(function () use ($partner): User {
            $tier = UserTier::firstOrCreate(
                ['name' => 'partner'],
                ['label' => 'Mitra / Partner', 'description' => 'Tier mitra B2B'],
            );

            $user = User::firstOrCreate(
                ['email' => "partner_{$partner->id}@partner.internal"],
                [
                    'user_tier_id' => $tier->id,
                    'name' => "Partner: {$partner->name}",
                    'phone' => '0899'.str_pad((string) $partner->id, 8, '0', STR_PAD_LEFT),
                    'role' => 'user',
                    'is_active' => true,
                    'is_verified' => true,
                ],
            );

            Wallet::firstOrCreate(['user_id' => $user->id], ['balance_cents' => 0]);

            if (! $partner->user_id) {
                $partner->updateQuietly(['user_id' => $user->id]);
            }

            return $user;
        });
    }
}
