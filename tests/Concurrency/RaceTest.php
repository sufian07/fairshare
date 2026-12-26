<?php

use App\Assignment\OfferDesk;
use App\Assignment\Office;
use App\Enums\OfferStatus;
use App\Enums\RequestStatus;
use App\Models\Offer;
use App\Models\RepairRequest;
use App\Models\User;
use Tests\Support\Race;

// Real processes and real commits, so nothing here runs inside a test transaction.
beforeEach(function () {
    static $migrated = false;
    $migrated || $this->artisan('migrate:fresh');
    $migrated = true;
    DB::statement('TRUNCATE technicians, coverages, repair_requests, offers, day_loads, jobs, failed_jobs, users, idempotency_keys RESTART IDENTITY CASCADE');
});

function openRequests(int $count): void
{
    foreach (range(1, $count) as $number) {
        app(Office::class)->open(['area' => 'north', 'skill' => 'plumbing', 'details' => "Tap $number", 'day' => '2026-12-31']);
    }
}

it('shares 50 requests between 6 workers fairly', function () {
    $people = collect(range(1, 5))->map(fn () => technician(['daily_limit' => 20])->id);
    openRequests(50);
    $failed = Race::run(array_fill(0, 6, ['work']));

    $offers = Offer::query()->orderBy('id')->pluck('technician_id');
    expect($failed)->each->toBe('0')
        ->and($offers->countBy()->sortKeys()->all())->toBe($people->mapWithKeys(fn (int $id) => [$id => 10])->all())
        ->and($offers->chunk(5)->every(fn ($round) => $round->unique()->count() === 5))->toBeTrue();
    expectEverythingToAddUp();
});

it('never overfills a day when there is not enough room', function () {
    foreach ([1, 2, 3, 4] as $limit) {
        technician(['daily_limit' => $limit]);
    }
    openRequests(50);
    expect(Race::run(array_fill(0, 6, ['work'])))->each->toBe('0');

    expect(RepairRequest::query()->where('status', RequestStatus::Offered)->count())->toBe(10)
        ->and(RepairRequest::query()->where('status', RequestStatus::NeedsPerson)->count())->toBe(40);
    expectEverythingToAddUp();
});

it('makes one offer when several workers pick up the same request', function () {
    technician();
    technician();
    $request = repair();
    $results = Race::run(array_fill(0, 6, ['assign', $request->id]));

    expect(array_filter($results, fn (string $result) => $result !== 'null'))->toHaveCount(1)
        ->and(Offer::query()->count())->toBe(1);
    expectEverythingToAddUp();
});

it('lets only one answer win', function () {
    foreach (range(1, 6) as $round) {
        technician(['daily_limit' => 9]);
        $offer = assign();
        [$yes, $no] = Race::run([['accept', $offer->id], ['decline', $offer->id]]);

        expect([$yes, $no])->toBeIn([['true', 'false'], ['false', 'true']])
            ->and($offer->refresh()->status)->toBe($yes === 'true' ? OfferStatus::Accepted : OfferStatus::Declined);
        expectEverythingToAddUp();
    }
});

it('tells the truth when a yes arrives as the time runs out', function () {
    $winners = [];
    // The offer ends while everyone is starting, or a little after.
    foreach ([0, 1, 2, 4, 8, 200] as $milliseconds) {
        technician(['daily_limit' => 9]);
        $offer = assign();
        $offer->update(['expires_at' => now()->addMilliseconds(1200 + $milliseconds)]);
        [$yes] = Race::run([['accept', $offer->id], ['expire', $offer->id], ['expire', $offer->id], ['accept', $offer->id]]);

        $offer->refresh();
        if ($offer->status === OfferStatus::Open) {
            continue;
        }
        expect($offer->status)->toBe($yes === 'true' ? OfferStatus::Accepted : OfferStatus::Expired);
        $winners[] = $yes;
        expectEverythingToAddUp();
    }
    expect($winners)->not->toBeEmpty();
});

it('does not block when offers close while others are being made', function () {
    foreach (range(1, 4) as $ignored) {
        technician(['daily_limit' => 20]);
    }
    $offers = collect(range(1, 8))->map(fn () => assign()->id);
    openRequests(30);
    $results = Race::run([
        ...array_fill(0, 3, ['work']),
        ...$offers->map(fn (int $id, int $at) => [['decline', 'accept'][$at % 2], $id])->all(),
    ]);
    Artisan::call('queue:work', ['--stop-when-empty' => true]); // whatever the last answers left behind

    expect(array_slice($results, 3))->each->toBe('true')
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and(RepairRequest::query()->where('status', RequestStatus::Waiting)->count())->toBe(0);
    expectEverythingToAddUp();
});

it('loses nothing when a worker is killed half way', function () {
    $technician = technician();
    openRequests(1);
    Race::run([['die-half-way']]);

    expect(Offer::query()->count())->toBe(0)->and(DB::table('jobs')->value('reserved_at'))->not->toBeNull();

    DB::table('jobs')->update(['reserved_at' => now()->subMinutes(5)->timestamp]); // instead of waiting
    work();
    expect(Offer::query()->value('technician_id'))->toBe($technician->id);
    expectEverythingToAddUp();
});

it('cancels cleanly while someone says yes', function () {
    foreach (range(1, 5) as $ignored) {
        technician(['daily_limit' => 9]);
        $offer = assign($request = repair());
        Race::run([['cancel', $request->id], ['accept', $offer->id]]);

        expect($request->refresh()->status)->toBe(RequestStatus::Cancelled)
            ->and($offer->refresh()->status)->toBe(OfferStatus::Withdrawn);
        expectEverythingToAddUp();
    }
    expect(app(OfferDesk::class)->accept(1))->toBeFalse();
});

it('saves one request when a program sends the same one several times at once', function () {
    $user = User::query()->create(['email' => 'office@example.test', 'password' => 'for tests only']);

    expect(array_unique(Race::run(array_fill(0, 6, ['open-once', $user->id]))))->toBe(['1'])
        ->and(RepairRequest::query()->count())->toBe(1)
        ->and(waitingJobs())->toBe(['AssignRequest']);
});
