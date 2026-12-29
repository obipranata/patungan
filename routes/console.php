<?php

use App\Models\Bill;
use Illuminate\Support\Facades\Schedule;

Schedule::command('model:prune', ['--model' => [Bill::class]])->hourly()->withoutOverlapping();
