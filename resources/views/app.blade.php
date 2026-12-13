<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
  <head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="google-maps-api-key" content="{{ config('services.google.maps_api_key', '') }}" />
    <title>RideShare — Carpool &amp; Ride Sharing</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
  </head>
  <body class="bg-slate-50 text-slate-900 antialiased">
    <div id="app"></div>
  </body>
</html>
