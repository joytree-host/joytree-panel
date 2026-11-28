<?php

namespace Pterodactyl\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Joytree: one change of a user's coin balance. Only CoinService creates these.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $actor_id
 * @property int $amount
 * @property int $balance_after
 * @property string $type
 * @property string|null $description
 * @property string|null $reference
 * @property \Carbon\CarbonImmutable $created_at
 * @property User $user
 * @property User|null $actor
 */
class CoinTransaction extends Model
{
    public const RESOURCE_NAME = 'coin_transaction';

    public const TYPE_SIGNUP_BONUS = 'signup_bonus';
    public const TYPE_ADMIN = 'admin_adjustment';
    public const TYPE_PURCHASE = 'purchase';
    public const TYPE_SERVER = 'server';
    public const TYPE_REFUND = 'refund';

    /** Human names for the admin page. */
    public const TYPES = [
        self::TYPE_SIGNUP_BONUS => 'Signup bonus',
        self::TYPE_ADMIN => 'Admin adjustment',
        self::TYPE_PURCHASE => 'Purchase',
        self::TYPE_SERVER => 'Server',
        self::TYPE_REFUND => 'Refund',
    ];

    public $timestamps = false;

    protected bool $immutableDates = true;

    protected $table = 'coin_transactions';

    protected $guarded = ['id', 'created_at'];

    protected $casts = [
        'user_id' => 'integer',
        'actor_id' => 'integer',
        'amount' => 'integer',
        'balance_after' => 'integer',
        'created_at' => 'datetime',
    ];

    public static array $validationRules = [
        'user_id' => 'required|int',
        'actor_id' => 'nullable|int',
        'amount' => 'required|int',
        'balance_after' => 'required|int|min:0',
        'type' => 'required|string|max:32',
        'description' => 'nullable|string|max:191',
        'reference' => 'nullable|string|max:120',
    ];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\Pterodactyl\Models\User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\Pterodactyl\Models\User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst(str_replace('_', ' ', $this->type));
    }
}
