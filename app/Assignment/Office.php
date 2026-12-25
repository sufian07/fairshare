<?php

namespace App\Assignment;

use App\Enums\OfferStatus;
use App\Enums\RequestStatus;
use App\Jobs\AssignRequest;
use App\Models\RepairRequest;
use App\Models\Technician;
use Illuminate\Support\Facades\DB;

/** What the people in the office do. */
final readonly class Office
{
    public function __construct(private OfferDesk $desk, private Places $places) {}

    /** @param array{area: string, skill: string, details: string, day: string} $details */
    public function open(array $details): RepairRequest
    {
        return DB::transaction(function () use ($details) {
            $request = RepairRequest::query()->create([...$details, 'status' => RequestStatus::Waiting]);
            AssignRequest::dispatch($request->id);

            return $request;
        });
    }

    /** After a person has made room, or found someone who can help. */
    public function tryAgain(int $requestId): bool
    {
        return DB::transaction(function () use ($requestId): bool {
            $request = RepairRequest::query()->lockForUpdate()->find($requestId);
            if ($request?->status !== RequestStatus::NeedsPerson) {
                return false;
            }
            $request->update(['status' => RequestStatus::Waiting]);
            AssignRequest::dispatch($request->id);

            return true;
        });
    }

    /**
     * Keeps jobs that were accepted, and passes open offers to someone else. If this stops half
     * way, an offer that is still open runs out by itself.
     */
    public function stopAsking(Technician $technician): void
    {
        $technician->update(['active' => false]); // no new offers from here on
        foreach ($technician->offers()->where('status', OfferStatus::Open)->pluck('id') as $offerId) {
            $this->desk->withdraw((int) $offerId);
        }
    }

    public function changeLimit(int $technicianId, int $limit): void
    {
        DB::transaction(fn () => $this->places->changeLimit(
            Technician::query()->lockForUpdate()->findOrFail($technicianId), $limit,
        ));
    }
}
