# Security policy

## Reporting a vulnerability

Please **do not** open a public issue for a security problem.

Use GitHub's private vulnerability reporting ("Report a vulnerability" on the
Security tab), or email the maintainer listed in the repository profile.

Include: what you found, how to reproduce it, and what an attacker gains. A proof
of concept against your own install is ideal. Expect a first reply within a week.

## What is in scope

- Authentication, session and CSRF handling
- API key verification and tenant isolation (one merchant reading another's data)
- Webhook signature forgery or replay
- Injection of any kind, path traversal, SSRF through webhook URLs
- Anything that lets an order be marked `paid` without a real payment

## What is not

- Attacks that need an already-compromised server or database
- Missing rate limits on endpoints that are not security relevant
- Reports against an install with `APP_DEBUG=true` or `ALLOW_PRIVATE_WEBHOOKS=true`,
  which are development-only flags
- Social engineering of a merchant into approving a fake UTR. That is the explicit
  trade-off of the `manual` driver and is documented as such.

## Operator responsibilities

SelfUPI is self-hosted software. These are yours to get right:

- Serve over HTTPS and set `FORCE_HTTPS=true`.
- Keep `.env` out of the web root and `chmod 600`.
- Back up `APP_KEY`. Without it, stored webhook secrets and Paytm keys are unrecoverable.
- Keep `storage/` unreadable from the web (the bundled `.htaccess` does this for Apache;
  on nginx, serve only `public/`).
- Leave "auto-approve references" **off** unless you reconcile against your bank statement.
- Keep PHP patched.
