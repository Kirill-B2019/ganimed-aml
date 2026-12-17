<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CheckProviderResult extends Model
{
    public const PROVIDER_PUBLICAML = 'publicaml';

    public const PROVIDER_GOPLUS = 'goplus';

    public const PROVIDER_TRONGRID = 'trongrid';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_NOT_FOUND = 'not_found';

    public const STATUS_FAILED = 'failed';

    public const STATUS_UNSUPPORTED = 'unsupported';

    protected $fillable = [
        'check_id',
        'provider',
        'status',
        'verdict',
        'risk_score',
        'risk_level',
        'payload',
        'aggregation',
        'error',
        'checked_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'aggregation' => 'array',
            'risk_score' => 'integer',
            'checked_at' => 'datetime',
        ];
    }

    public function check(): BelongsTo
    {
        return $this->belongsTo(Check::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [
            self::STATUS_COMPLETED,
            self::STATUS_NOT_FOUND,
            self::STATUS_FAILED,
            self::STATUS_UNSUPPORTED,
        ], true);
    }
}
