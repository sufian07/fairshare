<?php

use App\Assignment\Office;
use App\Enums\OfferStatus;
use App\Enums\RequestStatus;
use App\Models\RepairRequest;
use App\Models\Technician;

it('closes overdue offers and picks up forgotten requests when every job was lost', function () {
    technician(['daily_limit' => 9]);
    $overdue = assign($first = repair());
    $forgotten = repair();
    DB::table('jobs')->delete();
    technician(['daily_limit' => 9]);
    $this->travel(31)->minutes();

    $this->artisan('fairshare:catch-up')->expectsOutput('1 overdue, 1 forgotten')->assertSuccessful();
    expect($overdue->refresh()->status)->toBe(OfferStatus::Expired)
        ->and($forgotten->refresh()->status)->toBe(RequestStatus::Offered);

    DB::table('jobs')->delete();
    $this->travel(2)->minutes();
    $this->artisan('fairshare:catch-up')->expectsOutput('0 overdue, 1 forgotten')->assertSuccessful();
    expect($first->refresh()->status)->toBe(RequestStatus::Offered);
    expectEverythingToAddUp();
});

it('leaves new requests to their job', function () {
    app(Office::class)->open(['area' => 'north', 'skill' => 'plumbing', 'details' => 'Tap', 'day' => '2026-12-31']);

    $this->artisan('fairshare:catch-up')->expectsOutput('0 overdue, 0 forgotten');
    expect(waitingJobs())->toBe(['AssignRequest']);
});

it('fills the demo once, however often it starts', function () {
    $this->seed();
    $this->seed();

    expect(Technician::query()->count())->toBe(8)->and(RepairRequest::query()->count())->toBe(5);
});
