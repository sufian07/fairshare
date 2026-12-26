<?php

// One runner in a race. See Race.php.

use App\Assignment\Assigner;
use App\Assignment\OfferDesk;
use App\Assignment\Office;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Tests\Support\Race;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $action, $id] = [...$argv, null];
$desk = $app->make(OfferDesk::class);
$assigner = $app->make(Assigner::class);

if ($action === 'die-half-way') {
    // The hardest stop there is: no cleanup, no goodbye to the database.
    DB::listen(function (QueryExecuted $query) {
        if (str_starts_with($query->sql, 'insert into "offers"')) {
            posix_kill(getmypid(), SIGKILL);
        }
    });
}

DB::select('SELECT pg_advisory_lock_shared(?)', [Race::GATE]);
DB::select('SELECT pg_advisory_unlock_shared(?)', [Race::GATE]);

echo json_encode(match ($action) {
    'accept' => $desk->accept((int) $id),
    'decline' => $desk->decline((int) $id),
    'expire' => $desk->expire((int) $id),
    'open-once' => $app->make(Office::class)->openOnce(User::query()->findOrFail($id), 'same', ['area' => 'north', 'skill' => 'plumbing', 'details' => 'Tap', 'day' => '2026-12-31'])->id,
    'cancel' => $desk->cancelRequest((int) $id),
    'assign' => $assigner->assign((int) $id)?->technician_id,
    'work', 'die-half-way' => (function () use ($app) {
        $app->make(Kernel::class)->call('queue:work', ['--stop-when-empty' => true, '--sleep' => 0]);

        return DB::table('failed_jobs')->count();
    })(),
});
