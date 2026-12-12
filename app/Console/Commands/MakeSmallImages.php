<?php

namespace App\Console\Commands;

use App\Models\Business;
use App\Support\ImageUpload;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Cria as cópias pequenas das fotos guardadas antes desta versão
 * (as novas já as têm). Pode correr-se mais do que uma vez.
 */
class MakeSmallImages extends Command
{
    protected $signature = 'images:small';

    protected $description = 'Cria as cópias pequenas (-sm) das fotos antigas, para as páginas abrirem mais depressa';

    public function handle(): int
    {
        $made = 0;
        $logos = Business::query()->whereNotNull('logo_path')->pluck('logo_path')->flip();

        foreach (Storage::disk('public')->allFiles() as $path) {
            if (! preg_match('/\.(jpe?g|png|webp)$/i', $path) || ImageUpload::isSmall($path)
                || Storage::disk('public')->exists(ImageUpload::smallPath($path))) {
                continue;
            }

            // Logótipos, novidades e catálogo aparecem pequenos; o resto em cartões.
            $small = match (true) {
                isset($logos[$path]) => 192,
                str_contains($path, '/catalogo/'), str_starts_with($path, 'deals/') => 320,
                default => ImageUpload::SMALL,
            };

            if (ImageUpload::makeSmall($path, $small)) {
                $made++;
            }
        }

        $this->info("Cópias pequenas criadas: {$made}.");

        return self::SUCCESS;
    }
}
