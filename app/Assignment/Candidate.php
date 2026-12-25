<?php

namespace App\Assignment;

/** What the rule needs to know about one technician, for one request on one day. */
final readonly class Candidate
{
    public function __construct(
        public int $id,
        public bool $active,
        public int $dailyLimit,
        public int $used,
        public ?int $lastOfferId,
        public bool $alreadyAsked,
    ) {}
}
