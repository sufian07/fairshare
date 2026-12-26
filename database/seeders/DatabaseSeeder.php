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
        if (Technician::query()->exists()) {
            return; // already done, so a restart does not do it twice
        }
        foreach ([
            ['Ada', 4, ['north' => ['plumbing', 'electrics']]],
            ['Bram', 3, ['north' => ['plumbing'], 'south' => ['plumbing']]],
            ['Carla', 5, ['south' => ['plumbing', 'painting']]],
            ['Dewi', 3, ['north' => ['electrics'], 'south' => ['electrics']]],
            ['Emeka', 4, ['north' => ['painting', 'plumbing']]],
            ['Freya', 3, ['south' => ['electrics']]],
            ['Goran', 4, ['north' => ['painting'], 'south' => ['painting']]],
            ['Hana', 2, ['north' => ['plumbing', 'electrics', 'painting']]],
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

        $day = today()->toDateString();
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
