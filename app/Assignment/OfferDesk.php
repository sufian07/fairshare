<?php

namespace App\Assignment;

use App\Enums\OfferStatus;
use App\Enums\RequestStatus;
use App\Jobs\AssignRequest;
use App\Models\Offer;
use App\Models\RepairRequest;
use App\Models\Technician;
use App\Notifications\RepairCancelled;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Closes offers: by an answer, by running out of time, or by the office.
 *
 * Whatever happens at the same moment, everyone waits for the lock on the request and only then
 * looks at the offer and the clock. The first one through decides.
 */
final readonly class OfferDesk
{
    private const int ATTEMPTS = 3;

    public function __construct(private Places $places) {}

    /** Whether the technician has the job. Saying yes twice is the same as once. */
    public function accept(int $offerId): bool
    {
        return $this->withOffer($offerId, function (Offer $offer, RepairRequest $request, CarbonImmutable $now): bool {
            if ($offer->status === OfferStatus::Open && ! $this->closeIfOverdue($offer, $request, $now)) {
                $offer->update(['status' => OfferStatus::Accepted, 'closed_at' => $now]);
                $request->update(['status' => RequestStatus::Assigned]);
            }

            return $offer->status === OfferStatus::Accepted;
        }) ?? false;
    }

    /** Whether the answer was in time. Saying no twice is the same as once. */
    public function decline(int $offerId): bool
    {
        return $this->withOffer($offerId, function (Offer $offer, RepairRequest $request, CarbonImmutable $now): bool {
            if ($offer->status === OfferStatus::Open && ! $this->closeIfOverdue($offer, $request, $now)) {
                $this->close($offer, $request, OfferStatus::Declined);
                $this->askSomeoneElse($request);
            }

            return $offer->status === OfferStatus::Declined;
        }) ?? false;
    }

    /** Does nothing if the offer still has time, so it is safe to call too early or twice. */
    public function expire(int $offerId): bool
    {
        return $this->withOffer($offerId, fn (Offer $offer, RepairRequest $request, CarbonImmutable $now): bool => $offer->status === OfferStatus::Open
            && $this->closeIfOverdue($offer, $request, $now)) ?? false;
    }

    /** The technician can no longer do it, for example because they are ill. */
    public function withdraw(int $offerId): bool
    {
        return $this->withOffer($offerId, function (Offer $offer, RepairRequest $request): bool {
            if ($offer->status !== OfferStatus::Open) {
                return false;
            }
            $this->close($offer, $request, OfferStatus::Withdrawn);
            $this->askSomeoneElse($request);

            return true;
        }) ?? false;
    }

    /** The repair is no longer needed, whether or not someone already has it. */
    public function cancelRequest(int $requestId): bool
    {
        return DB::transaction(function () use ($requestId): bool {
            $request = RepairRequest::query()->lockForUpdate()->find($requestId);
            if ($request === null) {
                return false;
            }
            $offer = $request->liveOffer;
            if ($offer !== null) {
                $this->close($offer, $request, OfferStatus::Withdrawn);
                $offer->technician->notify(new RepairCancelled($request));
            }

            return $request->update(['status' => RequestStatus::Cancelled]);
        }, self::ATTEMPTS);
    }

    /**
     * @param  Closure(Offer, RepairRequest, CarbonImmutable): bool  $then
     */
    private function withOffer(int $offerId, Closure $then): ?bool
    {
        return DB::transaction(function () use ($offerId, $then): ?bool {
            $requestId = Offer::query()->whereKey($offerId)->value('repair_request_id');
            $request = RepairRequest::query()->lockForUpdate()->whereKey($requestId)->first();

            // Both the offer and the clock are read after the lock, and the clock only once.
            return $request ? $then(Offer::query()->findOrFail($offerId), $request, now()->toImmutable()) : null;
        }, self::ATTEMPTS);
    }

    /** The saved time decides, not whether the job that closes offers has run yet. */
    private function closeIfOverdue(Offer $offer, RepairRequest $request, CarbonImmutable $now): bool
    {
        if ($now->lessThan($offer->expires_at)) {
            return false;
        }
        $this->close($offer, $request, OfferStatus::Expired);
        $this->askSomeoneElse($request);

        return true;
    }

    private function close(Offer $offer, RepairRequest $request, OfferStatus $status): void
    {
        $offer->update(['status' => $status, 'closed_at' => now()]);
        $this->places->giveBack(Technician::query()->lockForUpdate()->findOrFail($offer->technician_id), $request->day);
    }

    private function askSomeoneElse(RepairRequest $request): void
    {
        $request->update(['status' => RequestStatus::Waiting]);
        AssignRequest::dispatch($request->id);
    }
}
