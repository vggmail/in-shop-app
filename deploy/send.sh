#!/usr/bin/env bash
# Runs on GitHub: sends one commit to the server and starts deploy/server.sh there.
#   send.sh <commit> <package.tar.gz>
# Afterwards it opens the pages in CHECK_URLS. If one does not work, the server goes back to the version before.
set -Eeuo pipefail

commit=$1 package=$2
for name in SSH_HOST SSH_USER SSH_PRIVATE_KEY SSH_KNOWN_HOSTS DEPLOY_PATH; do
    [ -n "${!name:-}" ] || { echo "::error::The secret $name is missing. See docs/DEPLOY.md"; exit 1; }
done
port=${SSH_PORT:-22}

keys=$(mktemp -d)
trap 'rm -rf "$keys"' EXIT
(umask 077; printf '%s\n' "$SSH_PRIVATE_KEY" | tr -d '\r' > "$keys/id"; printf '%s\n' "$SSH_KNOWN_HOSTS" | tr -d '\r' > "$keys/known_hosts")
# An unknown server is refused: StrictHostKeyChecking stays on
ssh_command="ssh -i $keys/id -p $port -o IdentitiesOnly=yes -o BatchMode=yes -o ConnectTimeout=20 -o ServerAliveInterval=20 -o StrictHostKeyChecking=yes -o UserKnownHostsFile=$keys/known_hosts"
server() { $ssh_command "$SSH_USER@$SSH_HOST" "$@"; }
run() { server "$(printf 'bash "$HOME/in-shop-deploy/server.sh" %q %q %q %q' "$1" "$DEPLOY_PATH" "$commit" "${SERVER_PHP:-php}")"; }

echo "== Checking the server"
server 'mkdir -p "$HOME/in-shop-deploy" && chmod 700 "$HOME/in-shop-deploy" && cat > "$HOME/in-shop-deploy/server.sh"' < "$(dirname "$0")/server.sh"
run check

echo "== Sending the code and the packages"
GIT_SSH_COMMAND="$ssh_command" git push --force "$SSH_USER@$SSH_HOST:$DEPLOY_PATH" "$commit:refs/deploy/incoming"
server 'rm -rf "$HOME/in-shop-deploy/new" && mkdir "$HOME/in-shop-deploy/new" && tar -xzf - -C "$HOME/in-shop-deploy/new"' < "$package"

echo "== Switching over"
run deploy

for url in ${CHECK_URLS:-}; do
    # An own name: the app answers 403 to "curl" (app/Http/Middleware/BlockBots.php)
    code=$(curl -sS -A 'in-shop-deploy-check' -o /dev/null -L --max-time 30 --retry 3 --retry-delay 5 -w '%{http_code}' "$url" || true)
    echo "$url: $code"
    if [ "$code" != 200 ]; then
        echo "::error::$url answered $code. Going back to the version before."
        run rollback
        exit 1
    fi
done
echo "Deployed $commit"
