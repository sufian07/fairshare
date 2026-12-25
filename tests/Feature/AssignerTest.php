<?php

use App\Enums\OfferStatus;
use App\Enums\RequestStatus;
use App\Models\Offer;
use App\Models\Technician;

it('offers the request, takes a place and saves the reason', function () {
    $this->freezeTime();
    $technician = technician(['daily_limit' => 2]);
    $offer = assign($request = repair());

    expect($offer->technician_id)->toBe($technician->id)
        ->and($offer->status)->toBe(OfferStatus::Open)
        ->and((float) $offer->offered_at->diffInMinutes($offer->expires_at))->toBe(30.0)
        ->and($offer->reason)->toBe('The only one who could take it.')
        ->and($request->refresh()->status)->toBe(RequestStatus::Offered)
        ->and(placesUsed($technician))->toBe(1)
        ->and(waitingJobs())->toBe(['OfferMade', 'ExpireOffer']);
});

it('goes round in turns', function () {
    $people = collect(range(1, 3))->map(fn () => technician(['daily_limit' => 9])->id);
    $turns = collect(range(1, 6))->map(fn () => assign()->technician_id);

    expect($turns->all())->toBe([...$people, ...$people]);
});

it('counts a turn even when offers were made in the same moment', function () {
    $this->freezeTime();
    [$a, $b] = [technician(), technician()];

    expect([assign()->technician_id, assign()->technician_id, assign()->technician_id])->toBe([$a->id, $b->id, $a->id]);
});

it('asks only people who cover the area and the skill together', function () {
    $mixed = technician(area: 'north', skill: 'painting');
    $mixed->coverages()->create(['area' => 'south', 'skill' => 'plumbing']);

    expect(assign($request = repair()))->toBeNull()
        ->and($request->refresh()->note)->toBe('Nobody covers this area and skill.');
});

it('counts places per day', function () {
    technician(['daily_limit' => 1]);

    expect(assign())->not->toBeNull()
        ->and(assign(repair(['day' => '2027-01-02'])))->not->toBeNull()
        ->and(assign($third = repair()))->toBeNull()
        ->and($third->refresh()->note)->toBe('Nobody is left to ask. Left out: 1 full that day.');
});

it('tells the office when nobody is left', function () {
    assign($request = repair());

    expect($request->refresh()->status)->toBe(RequestStatus::NeedsPerson)->and(waitingJobs())->toBe(['NobodyLeft']);
});

it('does nothing the second time', function () {
    technician();
    technician();
    assign($request = repair());

    expect(assign($request))->toBeNull()->and(Offer::query()->count())->toBe(1);
});

it('saves everything or nothing', function () {
    $technician = technician();
    $request = repair();
    // Fails at the last step, when the expiry job is queued.
    Queue::createPayloadUsing(function (string $connection, ?string $queue, array $payload) {
        if (str_contains($payload['displayName'], 'ExpireOffer')) {
            throw new RuntimeException('stopped half way');
        }

        return [];
    });

    try {
        expect(fn () => assign($request))->toThrow(RuntimeException::class);
    } finally {
        Queue::createPayloadUsing(null);
    }
    expect(Offer::query()->count())->toBe(0)
        ->and(waitingJobs())->toBe([])
        ->and(placesUsed($technician))->toBe(0)
        ->and(Technician::query()->find($technician->id)->last_offer_id)->toBeNull()
        ->and($request->refresh()->status)->toBe(RequestStatus::Waiting);
});
