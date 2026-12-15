# Laravel Guardian Invitations

> Invitations for [Laravel Guardian](https://github.com/datalogix/laravel-guardian): accounts made by the application, like an admin does, whose users choose the password from a link sent by e-mail.

```bash
composer require datalogix/laravel-guardian-invitations
```

Installation, options and pages: **[docs](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins/invitations.md)**

## Testing

```bash
composer test     # Pest
XDEBUG_MODE=coverage vendor/bin/pest --coverage --min=100   # the coverage CI requires
composer lint     # Pint (--test --blade, which needs npm install first), PHPStan and Rector (--dry-run)
composer format   # applies Rector and Pint
npm run lint      # ESLint and Prettier (checking) on the Inertia pages; npm run format fixes
npm run typecheck # vue-tsc and tsc on the Inertia pages, against the components of the core in vendor/
```

During development, the core is installed from `../laravel-guardian` through a path repository; without that directory, as in CI, it comes from Packagist.

The npm scripts need Node ^22.22.2, ^24.15.0 or 26+ (`engines.node`).
