<?php

use Illuminate\Support\Facades\Schedule;

// Lembretes (véspera e umas horas antes): corre de 10 em 10 minutos e cada marcação
// recebe cada lembrete uma só vez. Em produção basta um cron: * * * * * php artisan schedule:run
Schedule::command('bookings:send-reminders')->everyTenMinutes()->between('06:00', '21:00');
