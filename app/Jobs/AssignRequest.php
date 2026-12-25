<?php

namespace App\Jobs;

use App\Assignment\Assigner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AssignRequest implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [1, 5, 15, 60];

    public function __construct(public readonly int $requestId) {}

    public function handle(Assigner $assigner): void
    {
        $assigner->assign($this->requestId);
    }
}
