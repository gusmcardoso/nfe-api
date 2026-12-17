<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('notas:recuperar')->everyMinute()->withoutOverlapping(5);
Schedule::command('webhooks:reenviar')->everyMinute()->withoutOverlapping(5);
