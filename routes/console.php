<?php

use Illuminate\Support\Facades\Schedule;

// Lembrete da véspera: corre de hora a hora e cada marcação só recebe um lembrete.
// Em produção basta um cron: * * * * * php artisan schedule:run
Schedule::command('bookings:send-reminders')->hourly()->between('08:00', '20:00');
