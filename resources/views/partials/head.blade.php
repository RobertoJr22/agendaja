<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name') }}</title>
@php($seoTitle = \App\Support\Seo::title() ?? (isset($title) ? $title.' · '.config('app.name') : config('app.name').' · Marcações e reservas online em Angola'))
<meta name="description" content="{{ \App\Support\Seo::description() }}" />
@unless (\App\Support\Seo::indexable())
<meta name="robots" content="noindex" />
@endunless
<link rel="canonical" href="{{ url()->current() }}" />
<meta property="og:site_name" content="{{ config('app.name') }}" />
<meta property="og:locale" content="pt_AO" />
<meta property="og:type" content="{{ \App\Support\Seo::type() }}" />
<meta property="og:title" content="{{ $seoTitle }}" />
<meta property="og:description" content="{{ \App\Support\Seo::description() }}" />
<meta property="og:url" content="{{ request()->fullUrl() }}" />
<meta property="og:image" content="{{ \App\Support\Seo::image() }}" />
<meta name="twitter:card" content="summary_large_image" />
@if ($seoSchema = \App\Support\Seo::schema())
<script type="application/ld+json">{!! json_encode($seoSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endif
<meta name="theme-color" content="#009e89" />
<meta name="csrf-token" content="{{ csrf_token() }}" />
<link rel="manifest" href="/manifest.webmanifest" />
<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png" />
<meta name="apple-mobile-web-app-capable" content="yes" />
<meta name="apple-mobile-web-app-title" content="AgendaJá" />


@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
