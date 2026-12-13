<?php

declare(strict_types=1);

namespace App\Domains\Identity\Models;

use App\Domains\Reference\Models\Country;
use App\Shared\Traits\BelongsToUser;
use Database\Factories\UserProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $display_name
 * @property string|null $phone
 * @property string|null $country_code
 * @property string|null $avatar_path
 * @property string|null $bio
 */
class UserProfile extends Model
{
    use BelongsToUser;

    /** @use HasFactory<UserProfileFactory> */
    use HasFactory;

    protected $table = 'user_profiles';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'display_name',
        'phone',
        'country_code',
        'avatar_path',
        'bio',
    ];

    protected static function newFactory(): UserProfileFactory
    {
        return UserProfileFactory::new();
    }

    /**
     * @return BelongsTo<Country, $this>
     */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'country_code', 'code');
    }
}
