<?php

namespace App\Console\Commands;

use App\Support\Alerts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Throwable;
use ZipArchive;

/**
 * Cópia de segurança: a base de dados todos os dias e as fotos (storage/app/public) ao domingo
 * ou com --files. Guarda as últimas N e avisa a equipa se falhar.
 */
class RunBackup extends Command
{
    protected $signature = 'backup:run {--files : Copiar também as fotos}';

    protected $description = 'Faz a cópia de segurança da base de dados (e das fotos)';

    public function handle(): int
    {
        $disk = Storage::disk(config('backup.disk'));
        $dir = config('backup.path');
        $stamp = now()->format('Y-m-d-His');

        try {
            $dump = $this->dumpDatabase();
            $disk->put("$dir/db-$stamp.sql.gz", gzencode($dump, 6));
            $this->info('Base de dados copiada ('.number_format(strlen($dump) / 1024, 0, ',', '.').' KB).');

            if ($this->option('files') || now()->isSunday()) {
                $zip = $this->zipUploads();
                $disk->put("$dir/fotos-$stamp.zip", fopen($zip, 'r'));
                @unlink($zip);
                $this->info('Fotos copiadas.');
            }

            $this->prune($disk, $dir, 'db-', config('backup.keep_days'));
            $this->prune($disk, $dir, 'fotos-', config('backup.keep_files'));
            Cache::forever('backup:last', now()->toIso8601String());

            return self::SUCCESS;
        } catch (Throwable $e) {
            report($e);
            Alerts::admins('exclamation-triangle', 'A cópia de segurança falhou', $e->getMessage(), url('/admin'));
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function dumpDatabase(): string
    {
        $name = config('database.default');
        $db = config("database.connections.$name");

        if ($db['driver'] === 'sqlite') {
            if (is_file($db['database'])) {
                return (string) file_get_contents($db['database']);
            }

            // Base em memória (testes): só a estrutura.
            return collect(DB::select('select sql from sqlite_master where sql is not null'))
                ->map(fn ($r) => $r->sql.';')->join("\n");
        }

        if (! in_array($db['driver'], ['mysql', 'mariadb'], true)) {
            throw new \RuntimeException('Cópia de segurança só para MySQL/MariaDB ou SQLite.');
        }

        $process = new Process([
            config('backup.mysqldump'), '--single-transaction', '--quick', '--routines', '--no-tablespaces',
            '-h', $db['host'], '-P', (string) $db['port'], '-u', $db['username'], $db['database'],
        ], null, ['MYSQL_PWD' => (string) $db['password']], null, 600);
        $process->mustRun();

        return $process->getOutput();
    }

    private function zipUploads(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'fotos');
        $zip = new ZipArchive;
        $zip->open($file, ZipArchive::OVERWRITE);
        $root = Storage::disk('public')->path('');

        foreach (Storage::disk('public')->allFiles() as $path) {
            $zip->addFile($root.$path, $path);
            $zip->setCompressionName($path, ZipArchive::CM_STORE); // fotos já vêm comprimidas
        }
        $zip->close();

        return $file;
    }

    private function prune($disk, string $dir, string $prefix, int $keep): void
    {
        collect($disk->files($dir))
            ->filter(fn ($f) => str_starts_with(basename($f), $prefix))
            ->sortDesc()->values()->slice($keep)
            ->each(fn ($f) => $disk->delete($f));
    }
}
