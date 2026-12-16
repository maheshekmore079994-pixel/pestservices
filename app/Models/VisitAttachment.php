<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $organization_id
 * @property string $branch_id
 * @property string $service_visit_id
 * @property string $work_order_id
 * @property int $uploaded_by
 * @property string $kind
 * @property string $original_name
 * @property string $mime_type
 * @property string $extension
 * @property int $size_bytes
 * @property string $sha256
 * @property string $disk
 * @property string $storage_path
 * @property int|null $width
 * @property int|null $height
 * @property string|null $caption
 * @property string|null $supersedes_id
 * @property string $scan_status
 * @property string $scan_engine
 * @property array<string, mixed>|null $scan_findings
 * @property Carbon|null $device_captured_at
 * @property Carbon $uploaded_at
 * @property string $idempotency_key
 * @property string|null $request_fingerprint
 * @property User $uploader
 * @property VisitAttachment|null $supersededBy
 */
class VisitAttachment extends Model
{
    use HasUlids;

    public const KINDS = ['photo_before', 'photo_after', 'photo_issue', 'signature', 'document'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'scan_findings' => 'array',
            'device_captured_at' => 'datetime',
            'uploaded_at' => 'datetime',
        ];
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime_type, 'image/');
    }

    /** @return BelongsTo<ServiceVisit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(ServiceVisit::class, 'service_visit_id');
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return BelongsTo<VisitAttachment, $this> */
    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    /** @return HasOne<VisitAttachment, $this> */
    public function supersededBy(): HasOne
    {
        return $this->hasOne(self::class, 'supersedes_id');
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Visit attachments are append-only.'));
        static::deleting(fn () => throw new LogicException('Visit attachments are append-only.'));
    }
}
