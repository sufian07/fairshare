<?php

use App\Console\Commands\CatchUp;
use Illuminate\Support\Facades\Schedule;

Schedule::command(CatchUp::class)->everyMinute();
