<?php

namespace Database\Factories;

use App\Enums\RequestStatus;
use App\Models\RepairRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RepairRequest> */
class RepairRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'area' => 'north',
            'skill' => 'plumbing',
            'details' => 'The kitchen tap drips',
            'day' => '2026-12-31',
            'status' => RequestStatus::Waiting,
        ];
    }
}
