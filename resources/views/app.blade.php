<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Guess the Salford street from a Street View image. A new street every day.">
    <title>Salfordle</title>
    <script type="application/json" id="map-config">@json(App\Support\BrowserMap::config())</script>
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/main.tsx'])
</head>
<body class="bg-stone-100 text-stone-900 antialiased">
    <div id="app"></div>
</body>
</html>
