<?php

namespace App\Assignment;

use App\Enums\OfferStatus;
use App\Enums\RequestStatus;
use App\Jobs\AssignRequest;
use App\Models\RepairRequest;
use App\Models\Technician;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What the people in the office do.
 *
 * @phpstan-type Details array{area: string, skill: string, details: string, day: string}
 */
final readonly class Office
{
    public function __construct(private OfferDesk $desk, private Places $places) {}

    /** @param Details $details */
    public function open(array $details): RepairRequest
    {
        return DB::transaction(function () use ($details) {
            $request = RepairRequest::query()->create([...$details, 'status' => RequestStatus::Waiting]);
            AssignRequest::dispatch($request->id);

            return $request;
        });
    }

    /**
     * For programs that may send the same thing twice, because they never saw our answer.
     *
     * @param  Details  $details
     *
     * @throws KeyUsedForSomethingElse
     */
    public function openOnce(User $user, string $key, array $details): RepairRequest
    {
        ksort($details);
        $fingerprint = hash('sha256', json_encode($details, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($user, $key, $details, $fingerprint) {
            $keys = DB::table('idempotency_keys')->where('user_id', $user->id)->where('key', $key);

            // If the same key is being saved right now, this waits until that one is done.
            $isNew = DB::table('idempotency_keys')->insertOrIgnore([
                'user_id' => $user->id, 'key' => $key, 'fingerprint' => $fingerprint, 'created_at' => now(),
            ]);
            if ($isNew) {
                $request = $this->open($details);
                $keys->update(['repair_request_id' => $request->id]);

                return $request;
            }
            if ($keys->value('fingerprint') !== $fingerprint) {
                throw new KeyUsedForSomethingElse;
            }

            return RepairRequest::query()->whereKey($keys->value('repair_request_id'))->firstOrFail();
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

    /**
     * Only for new offers. Someone keeps what they already have.
     *
     * @param  array<string, list<string>>  $skillsByArea
     */
    public function changeCoverage(int $technicianId, array $skillsByArea): void
    {
        DB::transaction(function () use ($technicianId, $skillsByArea) {
            $technician = Technician::query()->lockForUpdate()->findOrFail($technicianId);
            $technician->coverages()->delete();
            foreach ($skillsByArea as $area => $skills) {
                foreach ($skills as $skill) {
                    $technician->coverages()->create(['area' => $area, 'skill' => $skill]);
                }
            }
        });
    }
}
