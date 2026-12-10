<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Guarda uma imagem enviada já reduzida e comprimida (as fotos dos telemóveis
 * têm vários MB; os clientes abrem a página com dados móveis).
 */
class ImageUpload
{
    public static function store(UploadedFile $file, string $dir, int $maxSide = 1600, bool $square = false, string $disk = 'public'): string
    {
        $src = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if (! $src) {
            throw new RuntimeException('Imagem inválida.');
        }

        $src = self::orient($src, $file);
        [$w, $h] = [imagesx($src), imagesy($src)];

        // Logótipo: recorte quadrado ao centro.
        if ($square) {
            $side = min($w, $h);
            $crop = imagecrop($src, ['x' => intdiv($w - $side, 2), 'y' => intdiv($h - $side, 2), 'width' => $side, 'height' => $side]);
            imagedestroy($src);
            $src = $crop;
            $w = $h = $side;
        }

        $scale = min(1, $maxSide / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $out = imagecreatetruecolor($nw, $nh);
        // Fundo branco para imagens com transparência (PNG).
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);

        ob_start();
        imagejpeg($out, null, 82);
        $bytes = ob_get_clean();
        imagedestroy($out);

        $path = trim($dir, '/').'/'.Str::random(32).'.jpg';
        Storage::disk($disk)->put($path, $bytes);

        return $path;
    }

    /** Endireita fotos tiradas com o telemóvel de lado (EXIF). */
    private static function orient(\GdImage $img, UploadedFile $file): \GdImage
    {
        if (! function_exists('exif_read_data') || ! in_array($file->getMimeType(), ['image/jpeg', 'image/jpg'], true)) {
            return $img;
        }

        $exif = @exif_read_data($file->getRealPath());
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180, 6 => -90, 8 => 90, default => 0,
        };

        return $angle ? imagerotate($img, $angle, 0) : $img;
    }
}
