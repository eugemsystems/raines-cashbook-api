# Deploying the cashbook on the Raines server

Result: `https://cashbook.raines.africa` (the site) and `https://apicashbook.raines.africa` (the API), joined to the
existing `nginx-proxy`, with the Raines shop sending its payments to the cashbook over the Docker network.

## How it fits

The cashbook is **two small compose projects of its own** that only join your existing `nginx-proxy` network. They are
deliberately not pasted into `/raines/docker-compose.yml`: the cashbook has its own `redis`, `db`, `app` and `web`
services and a merged file would collide with your `redis` and `postgresql`.

```
/raines/cashbook-api     docker-compose.yml + docker-compose.production.yml   (app, web, worker, db, redis, garage)
/raines/cashbook-react   docker-compose.production.yml                        (the site)
/proxy-nginx/nginx/conf.d/cashbook-80.conf, cashbook-443.conf
```

Only two containers join `nginx-proxy`: `cashbook-web` (API, port 8080) and `cashbook-front` (site, port 3000).
Nothing is published on the host except what `nginx-proxy` already publishes (80 and 443).

> Needs Docker Compose 2.24 or newer (`docker compose version`). With an older one the API would also be published on
> host port 8090 without HTTPS.

## 0. DNS

Add two `A` records pointing at `67.222.137.10`: `cashbook.raines.africa` and `apicashbook.raines.africa`.
If they go through Cloudflare, set them to "DNS only" until the certificate is issued.

## 1. Get the code on the server (git)

The code is in two GitHub repositories (branch `main`):

| Folder on the server | Repository |
|---|---|
| `/raines/cashbook-api` | `git@github.com:eugemsystems/raines-cashbook-api.git` |
| `/raines/cashbook-react` | `git@github.com:eugemsystems/raines-cashbook.git` |

```bash
cd /raines
git clone git@github.com:eugemsystems/raines-cashbook-api.git cashbook-api
git clone git@github.com:eugemsystems/raines-cashbook.git cashbook-react
```

If `git clone` says `Permission denied (publickey)`, the server has no key GitHub accepts yet. Add one as a read-only
**deploy key** on each repository (GitHub > repository > Settings > Deploy keys):

```bash
ssh-keygen -t ed25519 -f ~/.ssh/cashbook_deploy -N "" -C "raines-server-cashbook"
cat ~/.ssh/cashbook_deploy.pub        # paste this into the deploy key of BOTH repositories
```

GitHub does not allow the same deploy key on two repositories. If it refuses, make a second key
(`~/.ssh/cashbook_react_deploy`) and give each repository its own, then tell ssh which key to use for which name by
adding this to `~/.ssh/config`:

```
Host github-cashbook-api
  HostName github.com
  User git
  IdentityFile ~/.ssh/cashbook_deploy
  IdentitiesOnly yes

Host github-cashbook-react
  HostName github.com
  User git
  IdentityFile ~/.ssh/cashbook_react_deploy
  IdentitiesOnly yes
```

and clone with `git@github-cashbook-api:eugemsystems/raines-cashbook-api.git` and
`git@github-cashbook-react:eugemsystems/raines-cashbook.git`. (If this account's own key is already on the server and has
access to both repositories, none of this is needed.)

Local files such as `.env.docker` are not in git (they are in `.gitignore`), so a `git pull` never overwrites them.

## 2. Configure the API

```bash
cd /raines/cashbook-api
cp deploy/production/.env.docker.production.example .env.docker
chmod 600 .env.docker
nano .env.docker        # fill every <...>; the file shows the command that makes each secret
```

Keep the value of `RAINES_WEBHOOK_SECRET`: the shop needs the same one (step 7). Leave `RAINES_BUSINESS_ULID` empty for now.

## 3. Start the API and prepare the data

```bash
cd /raines/cashbook-api
docker compose --env-file .env.docker up -d --build
docker compose --env-file .env.docker ps          # wait until app, web, worker, db, redis, garage are healthy
```

> **Every `docker compose` command for the API needs `--env-file .env.docker`.** Plain `docker compose` reads only a file
> called `.env`, so without the flag it stops with "required variable DB_PASSWORD is missing a value".
> Use it only in `/raines/cashbook-api`: the site folder (`/raines/cashbook-react`) has no `.env.docker`. Do not `export`
> `COMPOSE_ENV_FILES`; it stays set in the terminal and breaks the site's compose commands.

`RUN_MIGRATIONS=true` makes the `app` container migrate the database on start. Then add the permissions and roles
**one seeder at a time**:

```bash
docker compose --env-file .env.docker exec app php artisan db:seed --class=PermissionSeeder --force
docker compose --env-file .env.docker exec app php artisan db:seed --class=RoleSeeder --force
docker compose --env-file .env.docker exec app php artisan db:seed --class=BusinessTaxonomySeeder --force
docker compose --env-file .env.docker exec -it app php artisan make:super-admin
```

> **Do NOT run plain `php artisan db:seed`.** `DatabaseSeeder` creates a super admin with a fixed email and a
> password that is written in the code. On a public server that is an open door. Use the commands above and
> `make:super-admin`, which asks you for your own email and password.

Check that the API answers inside the network: `docker exec cashbook-web wget -qO- http://127.0.0.1:8080/up`.

## 4. Start the site

```bash
cd /raines/cashbook-react
docker compose -f docker-compose.production.yml up -d --build
docker logs --tail 5 cashbook-front        # "Ready"
```

## 5. nginx and the certificate

Copy `cashbook-80.conf` to `/proxy-nginx/nginx/conf.d/` **first and on its own**, otherwise nginx will not start (the
certificate does not exist yet). Then ask for the certificate:

```bash
cd /proxy-nginx
docker exec nginx-proxy nginx -t && docker exec nginx-proxy nginx -s reload

docker compose run --rm certbot certonly --webroot -w /var/www/certbot \
  -d cashbook.raines.africa -d apicashbook.raines.africa \
  --email john.kufa@gmail.com --agree-tos --no-eff-email
```

When the certificate is issued, copy `cashbook-443.conf` into the same folder and reload:

```bash
docker exec nginx-proxy nginx -t && docker exec nginx-proxy nginx -s reload
```

Renewal later: `cd /proxy-nginx && docker compose run --rm certbot renew && docker exec nginx-proxy nginx -s reload`
(add it to cron if your other certificates are not renewed automatically).

## 6. Create the business and tell the API about it

1. Open `https://cashbook.raines.africa`, sign in with the super admin from step 3.
2. Create the business that will receive the shop's money (its currency and money accounts).
3. The business id is in the address: `/b/<id>/...`. Put it in `.env.docker` as `RAINES_BUSINESS_ULID=<id>`.
4. Apply it: `cd /raines/cashbook-api && docker compose --env-file .env.docker up -d --force-recreate app worker`
5. Invite your accountant(s) by email (registration is invitation only).

## 7. Connect the shop (Raines)

First pull the new shop code on the server (it is on `main` of `git@github.com:eugemsystems/raines-laravel-api.git`, commit `8fc4da1`)
and rebuild or restart the shop the way you normally do, then:

```bash
# BACK UP FIRST. The migrations are additive, but one of them also inserts an order status ("Partially") and
# moves the sequence numbers of the statuses after it by one.
docker exec postgresql pg_dump -U postgres raines_api | gzip > /raines/backup-before-cashbook-$(date +%F).sql.gz

docker exec laravel-api php artisan migrate --force
docker exec laravel-api php artisan permissions:sync-admin      # no --fresh
```

Add to `/raines/laravel-api/.env` (the code folder is mounted, so this is the file the container reads):

```
CASHBOOK_URL=http://cashbook-web:8080
CASHBOOK_WEBHOOK_SECRET=<the same value as RAINES_WEBHOOK_SECRET>
CASHBOOK_SYNC_ENABLED=true
# optional: an email that is told when a payment report cannot be sent
CASHBOOK_ALERT_EMAIL=
```

Then `docker exec laravel-api php artisan config:clear` (and `queue:restart` if you run a queue worker).

Check two things about the shop's server:
- **Queue:** payment reports are queued jobs. If `QUEUE_CONNECTION` is not `sync`, a queue worker must be running.
- **Scheduler:** `cashbook:retry-failed` (every 15 minutes) and `cashbook:reconcile` (02:30) run from Laravel's scheduler;
  the same one that already sends the part-payment reminders.

The two mobile-app notes in `MOBILE_APP_PARTIAL_PAYMENTS.md` apply as soon as the shop code is live (new `partially` status).

## 8. Check the link both ways

From the server:

```bash
# shop -> cashbook (read-only, signed; prints ["zz-never-sent"] when the secret and network are right)
docker exec laravel-api php artisan tinker --execute='echo json_encode(app(App\Services\CashbookPaymentReporter::class)->unknownAtCashbook(["zz-never-sent"]));'

# cashbook -> shop (expected answer: 401, because the request is not signed)
cd /raines/cashbook-api && docker compose --env-file .env.docker exec worker php -r '$c=curl_init("https://api.raines.africa/api/cashbook/decision");curl_setopt_array($c,[CURLOPT_POST=>1,CURLOPT_POSTFIELDS=>"{}",CURLOPT_RETURNTRANSFER=>1]);curl_exec($c);echo curl_getinfo($c,CURLINFO_HTTP_CODE),"\n";'
```

If the second one prints 403, the `$blocked_country` rule is blocking the server's own address; allow it in `geoip.conf`.
Then take one real order: record a payment in the shop, and it should appear in **Shop payments** in the cashbook.

## Things to know

- **Memory:** the cashbook adds about seven containers (php app, php worker, web, postgres, redis, garage, the site). The
  server already reports swap use at 51%, so watch `docker stats` for the first days.
- **Backups:** the cashbook data is in the Docker volumes `cashbook_pgdata` and `cashbook_storage`/`cashbook_garagedata`.
  Back them up (for example `docker exec cashbook-db-1 pg_dump -U cashbook cashbook | gzip > ...`).
- **Updating later:** pull the new code, then rebuild. In `/raines/cashbook-api`:
  `git pull && docker compose --env-file .env.docker up -d --build`. In `/raines/cashbook-react`:
  `git pull && docker compose -f docker-compose.production.yml up -d --build`. Keep `RUN_MIGRATIONS=true` in
  `.env.docker` so new migrations run on start.
  and `docker compose -f docker-compose.production.yml up -d --build` in `cashbook-react`.
- **The old Raines cashbook** is hidden from the admin menu but still in the shop; it can be removed later.
