<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, shrink-to-fit=no">
        <title>Maintenance of Rodnik.today</title>
        <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
        <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
        <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
        <link rel="manifest" href="/site.webmanifest">
        <link rel="mask-icon" href="/safari-pinned-tab.svg" color="#5bbad5">
        <meta name="msapplication-TileColor" content="#ffffff">
        <meta name="theme-color" content="#ffffff">

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <x-randa />
    </head>
    <body>
        <div class="grid min-h-screen w-full place-items-center bg-[#f3f4f6] bg-cover bg-center">
          <div class="isolate col-start-1 row-start-1 flex max-w-7xl items-center justify-center gap-4 p-4 text-center">
            <div class="max-w-lg">
              <h1 class="text-5xl font-extrabold">Rodnik.today<br>is getting an update</h1>
              <p class="py-6">
                We are updating Rodnik.today right now.<br>
                It is expected to take a few minutes.<br>
                Please come back soon!
              </p>
              <a href="/" class="ui-button ui-button-primary">Refresh</a>
            </div>
          </div>
        </div>
    </body>
</html>
