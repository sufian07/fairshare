<?php

namespace App\Assignment;

use App\Models\Technician;
use Illuminate\Support\Facades\DB;

/**
 * The places in each technician's day. Call these only while holding a lock on the technician.
 * If the counting were ever wrong, the database would refuse a day that is over its limit.
 */
final class Places
{
    public function take(Technician $technician, string $day): void
    {
        DB::table('day_loads')->insertOrIgnore([
            'technician_id' => $technician->id,
            'day' => $day,
            'used' => 0,
            'daily_limit' => $technician->daily_limit,
        ]);
        DB::table('day_loads')->where('technician_id', $technician->id)->where('day', $day)->increment('used');
    }

    public function giveBack(Technician $technician, string $day): void
    {
        $load = DB::table('day_loads')->where('technician_id', $technician->id)->where('day', $day);
        $used = $load->value('used') - 1;
        $load->update(['used' => $used, 'daily_limit' => max($used, $technician->daily_limit)]);
    }

    /** A lower limit does not undo what someone already has. It only stops more from being added. */
    public function changeLimit(Technician $technician, int $limit): void
    {
        $technician->update(['daily_limit' => $limit]);
        $greatest = DB::getDriverName() === 'sqlite' ? 'max' : 'greatest';
        DB::update("UPDATE day_loads SET daily_limit = $greatest(used, ?) WHERE technician_id = ?", [$limit, $technician->id]);
    }
}
