<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Guarda uma imagem enviada já reduzida e comprimida (as fotos dos telemóveis
 * têm vários MB; os clientes abrem a página com dados móveis e rede fraca).
 *
 * - Grava em WebP (cerca de 30% mais leve do que JPEG com a mesma qualidade).
 * - Grava também uma cópia pequena («-sm») para cartões, miniaturas e logótipos:
 *   a foto grande só se descarrega quando a pessoa a abre.
 */
class ImageUpload
{
    /** Lado maior da cópia pequena, por defeito (cartões do feed e do Explorar, com ecrã de alta definição). */
    public const SMALL = 800;

    /** @var array<string, bool> */
    private static array $exists = [];

    public static function store(UploadedFile $file, string $dir, int $maxSide = 1600, bool $square = false, string $disk = 'public', ?int $small = null): string
    {
        $src = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if (! $src) {
            throw new RuntimeException('Imagem inválida.');
        }

        $src = self::orient($src, $file);

        // Logótipo: recorte quadrado ao centro.
        if ($square) {
            [$w, $h] = [imagesx($src), imagesy($src)];
            $side = min($w, $h);
            $crop = imagecrop($src, ['x' => intdiv($w - $side, 2), 'y' => intdiv($h - $side, 2), 'width' => $side, 'height' => $side]);
            imagedestroy($src);
            $src = $crop;
        }

        $path = trim($dir, '/').'/'.Str::random(32).'.'.(self::canWebp() ? 'webp' : 'jpg');

        Storage::disk($disk)->put($path, self::encode($src, $maxSide));

        // Cópia pequena (não para imagens privadas, que só a equipa vê).
        $small ??= $square ? 192 : self::SMALL;
        if ($disk === 'public' && max(imagesx($src), imagesy($src)) > $small && $small < $maxSide) {
            Storage::disk($disk)->put(self::smallPath($path), self::encode($src, $small));
        }

        imagedestroy($src);

        return $path;
    }

    /** O endereço da cópia pequena; se não houver (fotos antigas ou já pequenas), o da foto grande. */
    public static function smallUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        $small = self::smallPath($path);
        $has = self::$exists[$small] ??= Storage::disk('public')->exists($small);

        return Storage::disk('public')->url($has ? $small : $path);
    }

    /** Apaga a foto e a cópia pequena. */
    public static function delete(?string $path, string $disk = 'public'): void
    {
        if (! $path) {
            return;
        }

        Storage::disk($disk)->delete([$path, self::smallPath($path)]);
        unset(self::$exists[self::smallPath($path)]);
    }

    /** fotos/abc.webp → fotos/abc-sm.webp (também para fotos antigas em .jpg). */
    public static function smallPath(string $path): string
    {
        return preg_replace('/\.[a-z0-9]+$/i', '', $path).'-sm.'.(self::canWebp() ? 'webp' : 'jpg');
    }

    /** É uma cópia pequena? (o comando images:small não as volta a reduzir) */
    public static function isSmall(string $path): bool
    {
        return (bool) preg_match('/-sm\.[a-z0-9]+$/i', $path);
    }

    /** Cria a cópia pequena de uma foto já guardada (fotos de antes desta versão). */
    public static function makeSmall(string $path, int $small = self::SMALL): bool
    {
        $disk = Storage::disk('public');
        $src = @imagecreatefromstring((string) $disk->get($path));

        if (! $src) {
            return false;
        }

        if (max(imagesx($src), imagesy($src)) <= $small) {
            imagedestroy($src);

            return false;
        }

        $disk->put(self::smallPath($path), self::encode($src, $small));
        imagedestroy($src);
        unset(self::$exists[self::smallPath($path)]);

        return true;
    }

    private static function encode(\GdImage $src, int $maxSide): string
    {
        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = min(1, $maxSide / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $out = imagecreatetruecolor($nw, $nh);
        // Fundo branco para imagens com transparência (PNG).
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        self::canWebp() ? imagewebp($out, null, 78) : imagejpeg($out, null, 80);
        $bytes = (string) ob_get_clean();
        imagedestroy($out);

        return $bytes;
    }

    private static function canWebp(): bool
    {
        return function_exists('imagewebp');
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
