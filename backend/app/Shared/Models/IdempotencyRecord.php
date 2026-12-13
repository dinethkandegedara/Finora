<?php

declare(strict_types=1);

namespace App\Shared\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $idempotency_key
 * @property string $endpoint_hash
 * @property string $request_payload_hash
 * @property int $response_status
 * @property string $response_body
 * @property Carbon $expires_at
 * @property Carbon $created_at
 */
class IdempotencyRecord extends Model
{
    protected $table = 'idempotency_records';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'idempotency_key',
        'endpoint_hash',
        'request_payload_hash',
        'response_status',
        'response_body',
        'expires_at',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'response_status' => 'integer',
            'expires_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
