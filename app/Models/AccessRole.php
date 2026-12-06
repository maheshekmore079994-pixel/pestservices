<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $organization_id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property list<string> $permissions
 * @property string $status
 */
class AccessRole extends Model
{
    use HasUlids;

    protected $fillable = [
        'organization_id', 'key', 'name', 'description', 'permissions', 'status',
    ];

    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
