#!/usr/bin/env bash
# Runs on the server, started by deploy/send.sh:  server.sh check|deploy|rollback <folder> <commit> <php>
# Never touched: .env, storage (uploads, logs), and files git does not know.
# If a step fails, the code goes back to the version before. Databases are backed up first and not turned back.
set -Eeuo pipefail

action=$1 app=$2 commit=$3 php=$4
work="$HOME/in-shop-deploy"   # packages on their way, the version before, backups
keep=5                        # this many database backups stay

switching=''                  # set while the site is between two versions

fail() { echo "ERROR: $*" >&2; exit 1; }
artisan() { "$php" artisan "$@" </dev/null; }
# However the script ends: no password stays behind, and the site never stays half switched
finish() {
    local code=$?
    trap - EXIT
    rm -f "$work/mysql.cnf"
    if [ "$code" != 0 ] && [ -n "$switching" ]; then
        rollback || echo "ERROR: Could not go back by itself. See 'If a deploy fails' in docs/DEPLOY.md." >&2
    fi
    exit "$code"
}
trap finish EXIT

# public/build is replaced by the build of GitHub, so it may differ from the commit
changed() { git status --porcelain --untracked-files=no -- . ':(exclude)public/build' | head -20; }

check() {
    [ -f "$app/artisan" ] || fail "$app is not the folder of the app (no artisan file). Check DEPLOY_PATH."
    cd "$app"
    for tool in git tar gzip; do command -v "$tool" >/dev/null || fail "$tool is missing on the server."; done
    dump_tool >/dev/null
    "$php" -r 'exit(PHP_VERSION_ID >= 80100 ? 0 : 1);' || fail "PHP 8.1 or newer is needed, '$php' is $("$php" -r 'echo PHP_VERSION;' || true). Set the variable SERVER_PHP."
    for ext in pdo_mysql mbstring gd openssl; do "$php" -r "exit(extension_loaded('$ext') ? 0 : 1);" || fail "The PHP extension $ext is missing."; done
    [ -f .env ] || fail "There is no .env in $app."
    grep -qE '^APP_KEY=.{20,}' .env || fail "APP_KEY is empty in .env."
    ! grep -qiE '^APP_DEBUG="?(true|1)' .env || echo "WARNING: APP_DEBUG is on in .env. Visitors can see keys and passwords on error pages: set APP_DEBUG=false."

    if [ ! -f "$work/allow-overwrite" ]; then
        [ -d .git ] || fail "$app is not a git folder. First deploy: see 'First deploy' in docs/DEPLOY.md."
        [ -z "$(changed)" ] || { changed; fail "These files were changed on the server. Nothing was deployed. See 'Files changed on the server' in docs/DEPLOY.md."; }
    fi
    [ -d .git ] || git init -q
    echo "OK: PHP $("$php" -r 'echo PHP_VERSION;'), now at $(git rev-parse --short HEAD 2>/dev/null || echo 'no git version yet')"
}

dump_tool() { command -v mysqldump || command -v mariadb-dump || fail "mysqldump is missing on the server."; }

# One file per database, checked to be complete
backup() {
    local dir name tool
    tool=$(dump_tool)
    dir="$work/backups/$(date +%Y%m%d-%H%M%S)"
    (umask 077; mkdir -p "$dir")
    (umask 077; "$php" deploy/databases.php "$work/mysql.cnf" > "$dir/databases.txt" </dev/null)
    [ -s "$dir/databases.txt" ] || fail "No databases found to back up."
    ! grep -qvE '^[A-Za-z0-9_-]+$' "$dir/databases.txt" || fail "The list of databases is not right: $(head -c 300 "$dir/databases.txt")"
    while read -r name; do
        (umask 077; "$tool" --defaults-extra-file="$work/mysql.cnf" --single-transaction --quick --skip-lock-tables "$name" </dev/null > "$dir/$name.sql")
        tail -n 3 "$dir/$name.sql" | grep -q 'Dump completed' || fail "The backup of $name is not complete."
        gzip "$dir/$name.sql"
    done < "$dir/databases.txt"
    echo "Backed up $(wc -l < "$dir/databases.txt") databases to $dir"
    rm -f "$work/mysql.cnf"
    ls -1d "$work"/backups/*/ | sort | head -n "-$keep" | while read -r name; do rm -rf "$name"; done
}

# Puts back the code, packages and assets of the version before
rollback() {
    cd "$app"
    [ -f "$work/old/commit" ] || [ -f "$work/old/copy" ] || fail "There is no version before to go back to."
    echo "Going back to the version before"
    if [ -f "$work/old/commit" ]; then git checkout -q -f --detach "$(cat "$work/old/commit")"; fi
    if [ -f "$work/old/copy" ]; then tar -xzf "$(cat "$work/old/copy")" -C "$app"; fi
    local name
    for name in vendor public/build; do
        if [ -d "$work/old/$name" ]; then rm -rf "${app:?}/$name"; mv "$work/old/$name" "$app/$name"; fi
    done
    fresh_caches
    artisan up
    rm -rf "$work/old"
    echo "The site runs on the version before"
}

fresh_caches() {
    rm -f bootstrap/cache/*.php   # the list of packages belongs to the vendor folder
    artisan package:discover >/dev/null
    artisan optimize:clear >/dev/null
}

deploy() {
    check
    [ -f "$work/new/vendor/autoload.php" ] && [ -f "$work/new/public/build/manifest.json" ] || fail "The package did not arrive completely."
    git cat-file -e "refs/deploy/incoming^{commit}" && [ "$(git rev-parse refs/deploy/incoming)" = "$commit" ] || fail "The commit $commit did not arrive."

    rm -rf "$work/old"
    mkdir -p "$work/old/public"
    local force=''
    if [ -f "$work/allow-overwrite" ]; then
        # Once only: the folder was no clean copy of a commit. Keep a copy of it, also to go back to.
        local copy="$work/code-before-$(date +%Y%m%d-%H%M%S).tar.gz"
        (umask 077; tar -czf "$copy" --exclude=./vendor --exclude=./node_modules --exclude=./storage --exclude=./.git .)
        echo "$copy" > "$work/old/copy"
        echo "Copy of the code as it was: $copy"
        force=-f
    fi
    if git rev-parse -q --verify HEAD >/dev/null; then git rev-parse HEAD > "$work/old/commit"; fi

    switching=yes
    artisan down --retry=30 || true   # an old or broken version cannot always say so
    local name
    # Aside before git touches them, so going back gets exactly these files
    for name in vendor public/build; do
        if [ -d "$app/$name" ]; then mv "$app/$name" "$work/old/$name"; fi
    done
    [ -n "$force" ] || git checkout -q HEAD -- public/build 2>/dev/null || true   # else the missing files stand in the way of the new commit
    # shellcheck disable=SC2086
    git checkout -q $force --detach "$commit"
    for name in vendor public/build; do
        rm -rf "${app:?}/$name"   # what git wrote there: the build of GitHub replaces it
        mv "$work/new/$name" "$app/$name"
    done
    fresh_caches
    artisan down --retry=30
    backup
    # Config and routes are not cached: the settings in .env then work at once, and setting up a new cafe reads .env
    artisan tenants:migrate
    [ -e public/storage ] || artisan storage:link
    artisan view:cache >/dev/null
    artisan up
    switching=''
    rm -f "$work/allow-overwrite"
    rm -rf "$work/new"
    echo "OK: the site runs on $(git rev-parse --short HEAD)"
}

case $action in
    check | deploy | rollback) "$action" ;;
    *) fail "Unknown action $action" ;;
esac
