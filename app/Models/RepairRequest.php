<?php

namespace App\Models;

use App\Enums\OfferStatus;
use App\Enums\RequestStatus;
use Database\Factories\RepairRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $area
 * @property string $skill
 * @property string $details
 * @property string $day such as 2026-12-31
 * @property RequestStatus $status
 * @property string|null $note
 * @property-read Offer|null $liveOffer
 */
class RepairRequest extends Model
{
    /** @use HasFactory<RepairRequestFactory> */
    use HasFactory;

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['status' => RequestStatus::class];
    }

    /** @return HasMany<Offer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class)->orderBy('id');
    }

    /**
     * The one that is open or accepted. This is the only record of who has the job.
     *
     * @return HasOne<Offer, $this>
     */
    public function liveOffer(): HasOne
    {
        return $this->hasOne(Offer::class)->whereIn('status', [OfferStatus::Open, OfferStatus::Accepted]);
    }
}
