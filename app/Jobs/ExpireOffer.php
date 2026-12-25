<?php

namespace App\Jobs;

use App\Assignment\OfferDesk;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExpireOffer implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [1, 5, 15, 60];

    public function __construct(public readonly int $offerId) {}

    public function handle(OfferDesk $desk): void
    {
        $desk->expire($this->offerId);
    }
}
