<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceSite extends Model
{
    use HasUlids;

    protected $fillable = [
        'organization_id', 'client_id', 'branch_id', 'code', 'name', 'contact_name', 'phone',
        'address_line_1', 'address_line_2', 'city', 'state', 'postal_code', 'country_code',
        'latitude', 'longitude', 'timezone', 'access_instructions', 'status',
    ];

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }
}
