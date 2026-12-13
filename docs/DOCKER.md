# Docker

Mirrors the eugemsms stack. This repo (`cashbook-api`) = Laravel API + Inertia admin. The customer site is a separate repo/stack: `../cashbook-front` (git@github.com:eugemsystems/cashbook-front.git), which joins this stack's `local-net` network and reaches the API as `http://cashbook-api:8080` (alias set in `docker-compose.traefik.yml`). Start this stack first.

```
cp .env.docker.example .env.docker      # fill blanks (APP_KEY, DB_PASSWORD, REDIS_PASSWORD, Garage secrets, AWS_* key pair)
docker compose --env-file .env.docker up -d --build
docker compose --env-file .env.docker exec app php artisan db:seed --force   # plans, roles, help content (first run only)
```

The project `.env` is the Herd/local-dev file and is NOT used by Docker; Docker uses `.env.docker`.
Plain `docker compose` loads `docker-compose.override.yml` (dev: bind mounts, Vite, tools). Production: `-f docker-compose.yml` only.

| Service | Purpose | Host port |
|---|---|---|
| web | nginx -> php-fpm (`app`); Laravel API + admin | 8090 |
| app | php-fpm; the only service that runs migrations (`RUN_MIGRATIONS`) | - |
| worker | supervisord: 2x `queue:work` (Redis) + `schedule:work` | - |
| vite | admin Vite dev server (image has PHP: Wayfinder runs artisan) | 5183 |
| db | PostgreSQL 16 | 5439 |
| redis | queue, cache, sessions | 6389 |
| garage / garage-setup / garage-ui | S3 storage; setup creates layout, bucket, key; UI | 3910 (S3), 3919 (UI) |
| mailpit | outgoing mail catcher | 8035 |
| adminer | DB browser (server `db`) | 8091 |
| redis-ui | Redis browser | 8093 |

Ports differ from eugemsms (8080-8092, 5432, 6379...) so both stacks can run together.

## Customer site <-> API
See `../cashbook-front/README.md`. The front proxies `/api/v1/*` to this API and keeps the bearer token in an httpOnly cookie; no CORS needed.

## Notes
- Production `assets` build stage needs PHP + vendor (Wayfinder), so it is built from the PHP base image with Node added.
- `league/flysystem-aws-s3-v3` was added to composer.json for Garage/S3.
- Stop/clean: `docker compose --env-file .env.docker down` (add `-v` to wipe data).

## Local domains (Traefik) — default for this machine
`.env.docker` sets `COMPOSE_FILE` to include `docker-compose.traefik.yml`, so plain `docker compose --env-file .env.docker up -d` routes through the shared `traefik-local` (local-infra). One-time: hosts entries `127.0.0.2 <host>` (no wildcards in hosts files), mkcert cert `cashbook.local` + `*.cashbook.local` in `local-infra/certs`, registered in `local-infra/dynamic.yml`.

| URL | Service |
|---|---|
| https://cashbook.local | customer site (Next.js, from `../cashbook-front`) |
| https://api.cashbook.local | Laravel API + admin (`/api/documentation`) |
| https://mail.cashbook.local | Mailpit |
| https://adminer.cashbook.local | Adminer (server `db`) |
| https://redis.cashbook.local | Redis UI |
| https://garage.cashbook.local | Garage UI |
| https://vite.cashbook.local | Vite dev server (assets/HMR; TLS ended at Traefik, `VITE_PUBLIC_ORIGIN`) |

The `localhost:<port>` URLs keep working. Laravel trusts the proxy via `TRUST_PROXIES=*`.
