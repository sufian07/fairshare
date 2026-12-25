<?php

use App\Assignment\OfferDesk;
use App\Assignment\Office;
use App\Enums\OfferStatus;
use App\Enums\RequestStatus;
use App\Models\Offer;

beforeEach(function () {
    $this->freezeTime();
    $this->desk = app(OfferDesk::class);
    $this->technician = technician(['daily_limit' => 1]);
    $this->request = repair();
    $this->offer = assign($this->request);
    DB::table('jobs')->delete();
});

it('gives the job to who says yes, and yes twice is once', function () {
    expect($this->desk->accept($this->offer->id))->toBeTrue()
        ->and($this->desk->accept($this->offer->id))->toBeTrue()
        ->and($this->request->refresh()->status)->toBe(RequestStatus::Assigned)
        ->and(placesUsed($this->technician))->toBe(1)
        ->and(waitingJobs())->toBe([]);
});

it('asks someone else after a no, and no twice is once', function () {
    $next = technician();

    expect($this->desk->decline($this->offer->id))->toBeTrue()
        ->and($this->desk->decline($this->offer->id))->toBeTrue()
        ->and(placesUsed($this->technician))->toBe(0)
        ->and(waitingJobs())->toBe(['AssignRequest'])
        ->and(assign($this->request)->technician_id)->toBe($next->id);
});

it('keeps the first answer', function () {
    $this->desk->accept($this->offer->id);

    expect($this->desk->decline($this->offer->id))->toBeFalse()
        ->and($this->offer->refresh()->status)->toBe(OfferStatus::Accepted);
});

it('does not give a second turn to someone who said no', function () {
    $other = technician(['daily_limit' => 9]);
    $this->desk->decline($this->offer->id);

    expect(assign()->technician_id)->toBe($other->id)->and(assign()->technician_id)->toBe($this->technician->id);
});

it('accepts until the last moment and not a moment longer', function (int $microseconds, bool $accepted) {
    $this->travelTo($this->offer->expires_at->addMicroseconds($microseconds));

    expect($this->desk->accept($this->offer->id))->toBe($accepted)
        ->and($this->offer->refresh()->status)->toBe($accepted ? OfferStatus::Accepted : OfferStatus::Expired)
        ->and($this->request->refresh()->status)->toBe($accepted ? RequestStatus::Assigned : RequestStatus::Waiting);
})->with([[-1, true], [0, false], [1, false]]);

it('expires only when the time is up', function () {
    expect($this->desk->expire($this->offer->id))->toBeFalse();
    $this->travelTo($this->offer->expires_at);

    expect($this->desk->expire($this->offer->id))->toBeTrue()
        ->and($this->desk->expire($this->offer->id))->toBeFalse()
        ->and(placesUsed($this->technician))->toBe(0)
        ->and(waitingJobs())->toBe(['AssignRequest']);
});

it('queues the expiry job late enough to find the offer overdue', function () {
    $this->travelTo(now()->setMicrosecond(700_000));
    $offer = assign(repair(['day' => '2027-01-02']));
    $dueAt = DB::table('jobs')->where('payload', 'like', '%ExpireOffer%')->value('available_at');

    expect((int) $dueAt)->toBeGreaterThanOrEqual((float) $offer->expires_at->format('U.u'));
});

it('passes open offers on when someone stops working, and keeps accepted jobs', function () {
    $this->desk->accept($this->offer->id);
    $open = assign(repair(['day' => '2027-01-02']));
    app(Office::class)->stopAsking($this->technician);

    expect($this->offer->refresh()->status)->toBe(OfferStatus::Accepted)
        ->and($open->refresh()->status)->toBe(OfferStatus::Withdrawn)
        ->and(placesUsed($this->technician))->toBe(1);
});

it('cancels a request, frees the place and tells the technician', function () {
    $this->desk->accept($this->offer->id);

    expect($this->desk->cancelRequest($this->request->id))->toBeTrue()
        ->and($this->desk->cancelRequest($this->request->id))->toBeTrue()
        ->and($this->request->refresh()->status)->toBe(RequestStatus::Cancelled)
        ->and(placesUsed($this->technician))->toBe(0)
        ->and(waitingJobs())->toBe(['RepairCancelled'])
        ->and(assign($this->request))->toBeNull();
});

it('keeps existing jobs when a limit goes down, and adds no new ones', function () {
    $office = app(Office::class);
    $office->changeLimit($this->technician->id, 3);
    assign();
    assign();
    $office->changeLimit($this->technician->id, 1);

    expect(placesUsed($this->technician))->toBe(3)->and(assign())->toBeNull();
    $this->desk->decline($this->offer->id);
    expect(placesUsed($this->technician))->toBe(2)->and(assign())->toBeNull();
    expectEverythingToAddUp();
});

it('tries again after a person has made room', function () {
    $second = repair();
    expect(assign($second))->toBeNull();
    app(Office::class)->changeLimit($this->technician->id, 2);

    expect(app(Office::class)->tryAgain($second->id))->toBeTrue()
        ->and(app(Office::class)->tryAgain($second->id))->toBeFalse()
        ->and(assign($second))->toBeInstanceOf(Offer::class);
});

it('says no to an offer that does not exist', function () {
    expect($this->desk->accept(999_999))->toBeFalse()->and($this->desk->cancelRequest(999_999))->toBeFalse();
});
