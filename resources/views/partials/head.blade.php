<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name') }}</title>
<meta name="theme-color" content="#009e89" />
<meta name="csrf-token" content="{{ csrf_token() }}" />
<link rel="manifest" href="/manifest.webmanifest" />
<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png" />
<meta name="apple-mobile-web-app-capable" content="yes" />
<meta name="apple-mobile-web-app-title" content="AgendaJá" />


@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
