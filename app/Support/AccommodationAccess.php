<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AccommodationAccess
{
    public const PERMISSIONS = [
        'manager' => 'Accommodation manager', 'reception' => 'Receptionist', 'finance' => 'Finance officer',
        'transport' => 'Transportation coordinator', 'meals' => 'Meal manager',
        'housekeeping' => 'Housekeeping staff', 'content' => 'Accommodation content editor',
    ];

    /** @return list<string> */
    public static function grants(?User $user): array
    {
        if (! $user) {
            return [];
        }
        if ($user->role === 'admin') {
            return array_keys(self::PERMISSIONS);
        }
        if (! Schema::hasTable('accommodation_staff')) {
            return [];
        }

        return DB::table('accommodation_staff')->where('user_id', $user->id)->pluck('permission')->all();
    }

    public static function can(?User $user, string ...$permissions): bool
    {
        $grants = self::grants($user);

        return $permissions === [] ? $grants !== [] : array_intersect($grants, $permissions) !== [];
    }
}
