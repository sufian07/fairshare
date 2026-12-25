<?php

use App\Assignment\Assigner;
use App\Enums\OfferStatus;
use App\Models\Offer;
use App\Models\RepairRequest;
use App\Models\Technician;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
pest()->extend(TestCase::class)->in('Concurrency');

/** @param array<string, mixed> $with */
function technician(array $with = [], string $area = 'north', string $skill = 'plumbing'): Technician
{
    return Technician::factory()->covering($area, $skill)->create($with);
}

/** @param array<string, mixed> $with */
function repair(array $with = []): RepairRequest
{
    return RepairRequest::factory()->create($with);
}

function assign(?RepairRequest $request = null): ?Offer
{
    return app(Assigner::class)->assign(($request ?? repair())->id);
}

function placesUsed(Technician $technician): int
{
    return (int) DB::table('day_loads')->where('technician_id', $technician->id)->sum('used');
}

/** @return list<string> the short names of the waiting jobs */
function waitingJobs(): array
{
    return DB::table('jobs')->orderBy('id')->pluck('payload')
        ->map(fn (string $payload) => class_basename(json_decode($payload)->displayName))->all();
}

/** Compares the counters with the offers they stand for, and checks what must always be true. */
function expectEverythingToAddUp(): void
{
    foreach (DB::table('day_loads')->get() as $load) {
        $held = Offer::query()->where('technician_id', $load->technician_id)
            ->whereIn('status', [OfferStatus::Open, OfferStatus::Accepted])
            ->whereHas('repairRequest', fn ($request) => $request->where('day', $load->day))->count();
        expect((int) $load->used)->toBe($held)->toBeLessThanOrEqual((int) $load->daily_limit);
    }
    foreach (RepairRequest::query()->with('liveOffer')->get() as $request) {
        expect($request->liveOffer?->status)->toBe(match ($request->status->value) {
            'offered' => OfferStatus::Open,
            'assigned' => OfferStatus::Accepted,
            default => null,
        });
    }
}

/** Runs the waiting jobs here, and fails if the worker does. */
function work(bool $onlyOne = false): void
{
    $before = DB::table('jobs')->where('available_at', '<=', now()->timestamp)->count();
    expect($before)->toBeGreaterThan(0)
        ->and(Artisan::call('queue:work', $onlyOne ? ['--once' => true] : ['--stop-when-empty' => true]))->toBe(0)
        ->and(DB::table('jobs')->where('available_at', '<=', now()->timestamp)->count())->toBeLessThan($before);
}
