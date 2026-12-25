<?php

namespace App\Assignment;

use App\Enums\OfferStatus;
use App\Enums\RequestStatus;
use App\Jobs\ExpireOffer;
use App\Models\Offer;
use App\Models\RepairRequest;
use App\Models\Technician;
use App\Notifications\NobodyLeft;
use App\Notifications\OfferMade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Offers a waiting request to whoever's turn it is.
 *
 * Every transaction in this application locks in the same order, so that two can never wait for
 * each other: first the request, then technicians by ID.
 */
final readonly class Assigner
{
    private const int ATTEMPTS = 3;

    public function __construct(private Places $places) {}

    /** Safe to call again at any time: a request that is no longer waiting is left alone. */
    public function assign(int $requestId): ?Offer
    {
        return DB::transaction(function () use ($requestId) {
            $request = RepairRequest::query()->lockForUpdate()->find($requestId);
            if ($request?->status !== RequestStatus::Waiting) {
                return null;
            }

            // Waits for anyone else who is choosing from these people. Skipping locked rows would
            // be faster, but would pass over the person whose turn it is.
            Technician::query()->covering($request->area, $request->skill)
                ->orderBy('id')->lockForUpdate()->pluck('id');

            // A second query, because the first may have waited and then returned old values.
            $candidates = Candidates::sort($this->everyoneFor($request));
            $chosen = $candidates->next();
            if ($chosen === null) {
                $this->giveUp($request, $candidates->reason());

                return null;
            }

            return $this->offer($request, Technician::query()->findOrFail($chosen->id), $candidates);
        }, self::ATTEMPTS);
    }

    /** @return iterable<Candidate> */
    private function everyoneFor(RepairRequest $request): iterable
    {
        $asked = $request->offers()->pluck('technician_id')->flip();
        $used = DB::table('day_loads')->where('day', $request->day)
            ->whereIn('technician_id', Technician::query()->covering($request->area, $request->skill)->select('id'))
            ->pluck('used', 'technician_id');

        foreach (Technician::query()->covering($request->area, $request->skill)->orderBy('id')->get() as $technician) {
            yield new Candidate(
                id: $technician->id,
                active: $technician->active,
                dailyLimit: $technician->daily_limit,
                used: (int) ($used[$technician->id] ?? 0),
                lastOfferId: $technician->last_offer_id,
                alreadyAsked: isset($asked[$technician->id]),
            );
        }
    }

    private function offer(RepairRequest $request, Technician $technician, Candidates $candidates): Offer
    {
        $now = now()->toImmutable();
        $offer = Offer::query()->create([
            'repair_request_id' => $request->id,
            'technician_id' => $technician->id,
            'status' => OfferStatus::Open,
            'offered_at' => $now,
            'expires_at' => $now->addMinutes(config()->integer('fairshare.offer_minutes')),
            'reason' => $candidates->reason(),
            'facts' => $candidates->facts(),
        ]);
        $this->places->take($technician, $request->day);
        $technician->update(['last_offer_id' => $offer->id]);
        $request->update(['status' => RequestStatus::Offered, 'note' => null]);

        // The queue is in this database, so these are saved with the offer or not at all.
        $technician->notify(new OfferMade($offer));
        // The queue counts whole seconds. Without the extra one, the job could come just too early.
        ExpireOffer::dispatch($offer->id)->delay($offer->expires_at->addSecond());

        return $offer;
    }

    private function giveUp(RepairRequest $request, string $reason): void
    {
        $request->update(['status' => RequestStatus::NeedsPerson, 'note' => $reason]);
        Notification::route('mail', config()->string('fairshare.office_email'))->notify(new NobodyLeft($request));
    }
}
