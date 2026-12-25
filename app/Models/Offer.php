<?php

namespace App\Models;

use App\Enums\OfferStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $repair_request_id
 * @property int $technician_id
 * @property OfferStatus $status
 * @property CarbonImmutable $offered_at
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $closed_at
 * @property string $reason
 * @property array{free: list<int>, full: list<int>, asked: list<int>, inactive: list<int>} $facts
 * @property-read Technician $technician
 * @property-read RepairRequest $repairRequest
 */
class Offer extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'status' => OfferStatus::class,
            'offered_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'facts' => 'array',
        ];
    }

    /** @return BelongsTo<Technician, $this> */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    /** @return BelongsTo<RepairRequest, $this> */
    public function repairRequest(): BelongsTo
    {
        return $this->belongsTo(RepairRequest::class);
    }
}
