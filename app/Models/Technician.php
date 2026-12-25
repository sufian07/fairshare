<?php

namespace App\Models;

use Database\Factories\TechnicianFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Notifiable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property int $daily_limit
 * @property bool $active
 * @property int|null $last_offer_id
 */
class Technician extends Model
{
    /** @use HasFactory<TechnicianFactory> */
    use HasFactory, Notifiable;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'daily_limit' => 'integer', 'last_offer_id' => 'integer'];
    }

    /** @return HasMany<Coverage, $this> */
    public function coverages(): HasMany
    {
        return $this->hasMany(Coverage::class);
    }

    /** @return HasMany<Offer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    /** @param Builder<$this> $query */
    public function scopeCovering(Builder $query, string $area, string $skill): void
    {
        $query->whereHas('coverages', fn (Builder $coverage) => $coverage->where('area', $area)->where('skill', $skill));
    }
}
