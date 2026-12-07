<?php

namespace App\Support;

use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** QR code em SVG (nítido em qualquer tamanho, ideal para imprimir). */
class Qr
{
    public static function svg(string $text, int $size = 320): string
    {
        $style = new RendererStyle($size, 1, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(9, 9, 11)));
        $svg = (new Writer(new ImageRenderer($style, new SvgImageBackEnd)))->writeString($text);

        // Sem a declaração XML, para poder ir diretamente dentro do HTML.
        return trim(preg_replace('/^<\?xml[^>]*\?>/', '', $svg));
    }
}
