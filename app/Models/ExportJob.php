<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $organization_id
 * @property int $requested_by
 * @property string $kind
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property string $disk
 * @property string $storage_path
 * @property string $file_name
 * @property int $size_bytes
 * @property string $sha256
 * @property array<string, mixed> $manifest
 * @property string|null $request_id
 * @property Carbon $expires_at
 * @property Carbon $created_at
 * @property User $requester
 */
class ExportJob extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'size_bytes' => 'integer',
            'manifest' => 'array',
            'expires_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    protected static function booted(): void
    {
        static::creating(function (ExportJob $job): void {
            $job->created_at ??= Carbon::now();
        });
        static::updating(fn () => throw new LogicException('Export jobs are append-only.'));
        static::deleting(fn () => throw new LogicException('Export jobs are append-only.'));
    }
}
