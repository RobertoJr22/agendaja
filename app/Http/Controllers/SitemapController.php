<?php

namespace App\Http\Controllers;

use App\Models\Business;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/** Para o Google encontrar as páginas públicas: o sitemap e o robots.txt. */
class SitemapController
{
    public function sitemap(): Response
    {
        $xml = Cache::remember('sitemap.xml', now()->addHour(), function () {
            $urls = collect([
                ['loc' => url('/'), 'priority' => '1.0'],
                ['loc' => route('explore'), 'priority' => '0.9'],
                ['loc' => route('feed'), 'priority' => '0.8'],
                ['loc' => route('legal.terms'), 'priority' => '0.2'],
                ['loc' => route('legal.privacy'), 'priority' => '0.2'],
            ]);

            Business::query()->listed()->select(['slug', 'updated_at'])->orderBy('id')->each(function (Business $b) use ($urls) {
                $urls->push(['loc' => url($b->slug), 'lastmod' => $b->updated_at?->toDateString(), 'priority' => '0.7']);
            });

            $body = $urls->map(fn ($u) => '<url><loc>'.e($u['loc']).'</loc>'
                .(isset($u['lastmod']) ? '<lastmod>'.$u['lastmod'].'</lastmod>' : '')
                .'<priority>'.$u['priority'].'</priority></url>')->join('');

            return '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$body.'</urlset>';
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): Response
    {
        $private = ['/dashboard', '/conta', '/definicoes', '/admin', '/marcacao/', '/fila/', '/sinal/', '/notificacoes', '/livewire'];

        $lines = array_merge(['User-agent: *'], array_map(fn ($p) => 'Disallow: '.$p, $private), ['', 'Sitemap: '.url('sitemap.xml')]);

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
