# rodnik.today

Community map of public water sources: Laravel 13, Livewire 4, Filament 5,
Alpine.js, Tailwind CSS 4, OpenLayers and MySQL, on PHP 8.5 and Node 22.

This checkout, `/home/rodnik/rodnik.today` on `sel-rodnik` (`176.53.244.70`), is
the live production site. File edits take effect on the site, and `.env` points
to the production database `rodnik`. Laravel Forge manages the server.

GeoDNS sends visitors outside Russia to our proxy `139.59.157.236`, so
`rodnik.today` resolving to it is expected. The code and database are here.

## Tests

Never run Pest, PHPUnit or `artisan test` in the live checkout: it shares files,
caches and `.env` with the site. Run PHP tests in the separate copy
`~/rodnik-tests`, which has its own dev packages and no production `.env`:

```sh
rsync -a --delete --exclude=/.git --exclude=/.env --include=/.env.testing \
  --include='/public/build/***' --filter=':- .gitignore' ~/rodnik.today/ ~/rodnik-tests/
cd ~/rodnik-tests && composer install -q
set -a; . ~/.test-db.env; set +a
vendor/bin/pest tests/Feature/LocaleTest.php
```

Repeat `rsync` after every edit. Edit and commit only in `~/rodnik.today`.

- On this server, tests use the MySQL database `rodnik_test`. Its credentials are in
  `~/.test-db.env`, outside Git: never print or commit them. They override
  `.env.testing`, which holds the values for local development. Tests drop and
  recreate all tables in that database, so keep nothing there.
- `phpunit.xml` makes tests ignore the cached production config, and
  `tests/CreatesApplication.php` refuses any other database. Do not
  remove either: without them `RefreshDatabase` would wipe the production database.
- Never run `migrate:fresh`, `migrate:refresh`, `migrate:reset` or `db:wipe` in
  the live checkout.
- JavaScript unit tests need no database and run in the live checkout:
  `node --test tests/Unit/MapTitlesTest.mjs`.

## Build

```sh
npm run build                # after changing JS, CSS or Tailwind classes
php artisan view:clear       # after changing Blade templates
php artisan optimize         # after changing config, routes or events
php artisan queue:restart    # after changing jobs or code the workers use
sudo -n /usr/sbin/service php8.5-fpm reload
```

`public/build` is not committed. Deployment rebuilds it.

## Deployment

Pushing to `master` starts a Forge deployment. It pulls the code, installs
Composer packages without dev dependencies, reloads PHP-FPM, installs npm
packages, builds assets, runs `artisan optimize`, **runs migrations on the
production database** and restarts the queue workers.

- Check migrations carefully before pushing: the push applies them.
- The log is the newest `~/.forge/provision-*.output`. A successful one ends with
  `=> Deployment complete`.
- Then check https://rodnik.today/ and the changed page, and look for new errors
  in `storage/logs`.
- Change nginx, PHP, scheduler and worker settings through Forge, by the user.

Workers: `sudo -n /usr/bin/supervisorctl status`. They run the `default`,
`geocoding`, `overpass` and `translation` queues and `tiles:daemon`. Scheduled
commands are in `routes/console.php`.

## Code conventions

- Database writes from Livewire go through invokable classes in `app/Actions`
  that authorize, validate and execute: `docs/development/action-pattern.md`.
- Folder layout, Livewire and testing rules: `docs/development/rules.md`.
- Overview map tiles: `docs/development/source-raster.md`.
- OSM import: `docs/osm-import.md`. Geocoding: `docs/geocoding.md`, `docs/geos.md`.

## Git

Work only on `master`, keep other people's uncommitted changes, commit each
verified step and run `git push origin master`. Never force-push.
