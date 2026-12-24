# Deployment

## A new server or domain

A new cPanel account gets its own database, stores and Super Admin.

1. cPanel: make a database and a user with ALL PRIVILEGES, an API token, and a mail address.
2. Terminal: `cd ~ && git clone https://github.com/vggmail/in-shop-app.git pos-app-vg`. Not inside `public_html`: `.env` could be opened from outside.
3. cPanel → Domains: `posapp`, `retailapp` and `*`, all with the document root `pos-app-vg/public`.
4. `cp .env.example .env`, fill it in, then `composer install --no-dev --optimize-autoloader`, `php artisan key:generate --force`, `php artisan storage:link`, `php artisan tenants:migrate`, `php artisan tenants:check-provisioner`.
5. Make the Super Admin, then `php artisan login:links` shows the login address.

Update by hand, as long as the automatic deployment below is not set up for that server. Back up the databases first when there are new migrations:

```bash
cd ~/pos-app-vg && git pull origin master && composer install --no-dev --optimize-autoloader
php artisan tenants:migrate && php artisan optimize:clear
```

`public/build` (CSS and JS) is in git because the server has no Node. After a change of CSS, JS or Tailwind classes run `npm run build` and commit it too.

## Automatic deployment

`master` is staging. Every push to `master`:

1. GitHub runs all tests on a clean machine with MariaDB.
2. Only if all pass, it sends that commit to the server.
3. The server shows the maintenance page, switches the code, backs up all databases, migrates every cafe and opens again.
4. If a step fails, or a page in `CHECK_URLS` does not open, the server goes back to the version before.

Pull requests to `master` are tested, not deployed. Production gets its own branch and server folder later.

Never touched on the server: `.env`, `storage` (uploads and logs) and files that git does not know.

## Setup, once

The app must already run on the server ("A new server or domain" above): the deploy needs its `.env`, `APP_KEY` and tables.

### 1. Look at the server

In cPanel → Terminal (or over SSH), from the folder of the app. This only reads:

```bash
pwd
git status --short --untracked-files=no | head; git log --oneline -1
php -v | head -1; ls -d /opt/cpanel/ea-php8*/root/usr/bin/php
command -v git mysqldump
```

- The first line is `DEPLOY_PATH`.
- The site must use PHP 8.1 or newer (cPanel → MultiPHP Manager). If plain `php` shows another version, put the full path, for example `/opt/cpanel/ea-php83/root/usr/bin/php`, in `SERVER_PHP`.
- The subdomains must point to the `public` folder inside the app.

### 2. A key only for deployment

On your own computer, in Git Bash. Do not use a key you already have:

```bash
ssh-keygen -t ed25519 -f ~/.ssh/inshop_deploy -N "" -C "github deploy"
```

In cPanel → SSH Access → Manage SSH Keys → Import Key, paste the content of `inshop_deploy.pub` (the public one), then Manage → Authorize. If cPanel has no SSH Access page, add the line of `inshop_deploy.pub` to `~/.ssh/authorized_keys` in the cPanel Terminal (`chmod 700 ~/.ssh`, `chmod 600 ~/.ssh/authorized_keys`).

Test it and save the identity of the server:

```bash
ssh -i ~/.ssh/inshop_deploy -p PORT USER@HOST "echo it works"
ssh-keyscan -p PORT HOST
```

### 3. Secrets on GitHub

Repository → Settings → Secrets and variables → Actions. Not under Environments: on the free plan those stop working when the repository becomes private.

Tab Secrets → New repository secret:

| Secret | Value |
|---|---|
| `SSH_HOST` | Server name or IP, the same as in `ssh-keyscan` |
| `SSH_PORT` | SSH port (22 if left out) |
| `SSH_USER` | cPanel user |
| `SSH_PRIVATE_KEY` | Whole content of `~/.ssh/inshop_deploy` (the private one) |
| `SSH_KNOWN_HOSTS` | Output of `ssh-keyscan`. Compare it first: `ssh-keygen -lf` must show the same fingerprint on your computer and in the cPanel Terminal |
| `DEPLOY_PATH` | Full path of the app folder |

Tab Variables → New repository variable:

| Variable | Value |
|---|---|
| `SERVER_PHP` | Only if plain `php` is the wrong version |
| `CHECK_URLS` | Pages to open after a deploy, with a space between, for example the demo store. Only pages that open without a login and without a secret link: the repository is public, so its logs are too. Leave it out until the demo store exists |
| `PHP_VERSION` | The version of the server, such as `8.3`. The tests then use the same version. Without it they use 8.1 |

Put keys only on GitHub and in the `.env` of the server. Never in a chat, a commit or a file of the project.

### 4. `.env` on the server

Check before the first deploy:

```
APP_DEBUG=false
TENANCY_BASE_DOMAIN=ovinfinity.co.in
TENANCY_ADMIN_HOST=posapp.ovinfinity.co.in
TENANCY_CENTRAL_HOST=retailapp.ovinfinity.co.in
```

`APP_KEY` must stay as it is. The other settings are explained in `.env.example`.

## First deploy

Changes made directly on the server are a reason to stop: the deploy then changes nothing and lists the files. The same if the folder is no git folder.

If the code on the server may be replaced by the code on GitHub, allow it once, on the server:

```bash
mkdir -p ~/in-shop-deploy && touch ~/in-shop-deploy/allow-overwrite
```

Then start the deploy: GitHub → Actions → Test and deploy → Run workflow. A copy of the old code is saved first as `~/in-shop-deploy/code-before-….tar.gz`. After a successful deploy the permission is used up.

## Files changed on the server

See what was changed with `git diff` in the app folder. Put changes you need into the project on GitHub, then allow overwriting once as above. Do not edit files on the server, and do not run `git pull` there.

## If a deploy fails

- The reason is in GitHub → Actions, in the red step.
- If the old code could not be put back by itself: the maintenance page is closed with `php artisan up` in the app folder.
- "Connection timed out" in the deploy step: the firewall of the host blocks GitHub. Ask the host to allow SSH for your account.
- To go back to an older version, use `git revert` on GitHub or locally and push to `master`.

Databases are not turned back, because orders may have come in since. The last 5 backups are in `~/in-shop-deploy/backups`. They contain customer data: keep them on the server or in a safe place.
