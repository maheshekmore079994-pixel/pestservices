<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string|null $portal_token
 * @property Carbon|null $portal_token_issued_at
 * @property-read Organization $organization
 */
class Client extends Model
{
    use HasUlids;

    protected $fillable = [
        'organization_id', 'code', 'type', 'name', 'contact_name', 'email', 'phone',
        'tax_id', 'billing_address', 'credit_terms_days', 'status', 'notes',
        'portal_token', 'portal_token_issued_at',
    ];

    protected function casts(): array
    {
        return ['billing_address' => 'array', 'portal_token_issued_at' => 'datetime'];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return HasMany<ServiceSite, $this> */
    public function sites(): HasMany
    {
        return $this->hasMany(ServiceSite::class);
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }
}
