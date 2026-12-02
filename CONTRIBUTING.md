# Contributing

Thanks for looking. SelfUPI is small on purpose — it has to stay installable by
uploading a folder.

## Ground rules

1. **No Composer dependencies in the runtime.** If a feature needs a library,
   it probably does not belong in core. Drivers and examples may differ.
2. **Every behaviour change comes with a test.** `php bin/selfupi test` must pass.
3. **Money is integers.** Paise, always. Floats never touch the database.
4. **Nothing marks an order paid except `OrderService::markPaid()`.**
5. **All SQL goes through `Db` with bound parameters.** No string interpolation.
6. **All output goes through `View::e()`.**
7. **No emoji and no icon fonts in the interface.** Add an inline SVG to
   `Support\Icon` instead; a test enforces this.
8. **No raw timestamps in the interface.** Everything stored is UTC; print it
   through `Support\Fmt` so it reads in the viewer's timezone.

## Getting set up

```bash
git clone …
cd selfupi
cp .env.example .env
php bin/selfupi install     # or: php bin/selfupi migrate
php bin/selfupi serve
php bin/selfupi test
```

The test suite uses a throwaway SQLite file in your temp directory and never
touches your install.

## Writing a verification driver

Implement `SelfUpi\Verifiers\VerifierInterface`, register it in
`VerifierRegistry::bootDefaults()`, and add unit tests that cover: paid, pending,
failed, wrong amount, and an unreadable provider response. The last two matter
most — a driver must never mark an order paid when it is not certain.

See [docs/VERIFIERS.md](docs/VERIFIERS.md).

## Style

PHP 8.1 syntax, `declare(strict_types=1)`, typed properties and returns.
Comments explain *why*, not *what*. Keep lines readable.

## Pull requests

Small and focused beats large and sweeping. Describe what changes for a merchant,
and say explicitly what you tested — especially if you ran a real payment.
