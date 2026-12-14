<?php

/*
| Cópias de segurança (php artisan backup:run, todos os dias às 03:00).
| - disk: onde ficam. «local» guarda no próprio servidor (storage/app/private/backups); para
|   sobreviver a um servidor que morre, aponte para um disco de fora (ex.: s3 em filesystems.php).
| - mysqldump: caminho do programa, se não estiver no PATH.
*/
return [
    'disk' => env('BACKUP_DISK', 'local'),
    'path' => 'backups',
    'mysqldump' => env('BACKUP_MYSQLDUMP', 'mysqldump'),
    'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
    'keep_files' => (int) env('BACKUP_KEEP_FILES', 4),

    // Para onde vão os alertas de erros graves (além do sininho dos administradores).
    'alert_email' => env('ALERT_EMAIL'),
];
