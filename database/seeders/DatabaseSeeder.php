<?php

namespace Database\Seeders;

use App\Assignment\Office;
use App\Models\Technician;
use Illuminate\Database\Seeder;

/** Made-up people and repairs. */
class DatabaseSeeder extends Seeder
{
    public function run(Office $office): void
    {
        foreach ([
            ['Ada', 3, ['north' => ['plumbing', 'electrics']]],
            ['Bram', 2, ['north' => ['plumbing'], 'south' => ['plumbing']]],
            ['Carla', 4, ['south' => ['plumbing', 'painting']]],
            ['Dewi', 2, ['north' => ['electrics'], 'south' => ['electrics']]],
        ] as [$name, $limit, $areas]) {
            $technician = Technician::query()->create([
                'name' => $name, 'email' => strtolower($name).'@example.test', 'daily_limit' => $limit,
            ]);
            foreach ($areas as $area => $skills) {
                foreach ($skills as $skill) {
                    $technician->coverages()->create(['area' => $area, 'skill' => $skill]);
                }
            }
        }

        $day = today()->addDay()->toDateString();
        foreach ([
            ['north', 'plumbing', 'The kitchen tap drips'],
            ['north', 'plumbing', 'No hot water in the shower'],
            ['south', 'electrics', 'The socket next to the sink is dead'],
            ['south', 'painting', 'Damp stain on the bedroom ceiling'],
            ['north', 'painting', 'The front door needs a new coat'],
        ] as [$area, $skill, $details]) {
            $office->open(compact('area', 'skill', 'details', 'day'));
        }
    }
}
