<?php

namespace App\Console\Commands;

use App\Assignment\Assigner;
use App\Assignment\OfferDesk;
use App\Enums\OfferStatus;
use App\Enums\RequestStatus;
use App\Models\Offer;
use App\Models\RepairRequest;
use Illuminate\Console\Command;

/**
 * The safety net. Normally the jobs do this work; this finds what they missed, for example while
 * the server was switched off. Both steps are safe to repeat,
 * and one that fails is reported without stopping the rest.
 */
class CatchUp extends Command
{
    protected $signature = 'fairshare:catch-up';

    protected $description = 'Close overdue offers and pick up forgotten requests';

    public function handle(OfferDesk $desk, Assigner $assigner): int
    {
        $overdue = Offer::query()->where('status', OfferStatus::Open)
            ->where('expires_at', '<=', now()->format('Y-m-d H:i:s.u'))->orderBy('id')->pluck('id')
            ->filter(fn (int $id) => rescue(fn () => $desk->expire($id), false))->count();

        $forgotten = RepairRequest::query()->where('status', RequestStatus::Waiting)
            ->where('updated_at', '<=', now()->subMinute()->format('Y-m-d H:i:s.u'))->orderBy('id')->pluck('id')
            ->each(fn (int $id) => rescue(fn () => $assigner->assign($id)))->count();

        $this->info("$overdue overdue, $forgotten forgotten");

        return self::SUCCESS;
    }
}
