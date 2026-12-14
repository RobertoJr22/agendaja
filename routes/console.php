<?php

use App\Models\FunnelEvent;
use App\Models\WaitlistEntry;
use Illuminate\Support\Facades\Schedule;

// Lembretes (véspera e umas horas antes): corre de 10 em 10 minutos e cada marcação
// recebe cada lembrete uma só vez. Em produção basta um cron: * * * * * php artisan schedule:run
Schedule::command('bookings:send-reminders')->everyTenMinutes()->between('06:00', '21:00');

// Clientes que voltam (app/Console/Commands/SendFollowUps.php): pedir avaliação umas horas
// depois do atendimento, lembrar de voltar a marcar e o resumo da semana para o dono.
Schedule::command('bookings:send-follow-ups reviews')->hourly()->between('09:00', '20:00');
Schedule::command('bookings:send-follow-ups rebook')->dailyAt('10:00');
Schedule::command('bookings:send-follow-ups weekly')->weeklyOn(1, '08:00');

// Funil da marcação: apaga os passos com mais de 180 dias (App\Models\FunnelEvent).
// «Avisa-me se abrir vaga»: apaga os avisos de dias que já passaram (App\Models\WaitlistEntry).
Schedule::command('model:prune', ['--model' => [FunnelEvent::class, WaitlistEntry::class]])->dailyAt('03:30');

// Sinal: sem comprovativo dentro do prazo, a marcação é cancelada e a vaga fica livre.
Schedule::command('bookings:expire-deposits')->everyFiveMinutes();

// Parabéns e ofertas de aniversário, de manhã.
Schedule::command('promotions:birthdays')->dailyAt('09:00');

// Cópia de segurança: base de dados todos os dias; fotos ao domingo (config/backup.php).
Schedule::command('backup:run')->dailyAt('03:00')->withoutOverlapping();
