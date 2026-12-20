#!/bin/sh
# Put the current module and relay (committed or not) into a copy of the
# penetration test package:  sh tools/test/make-package.sh <package folder>
set -e
cd "$(dirname "$0")/../.."
D="$1"
[ -f "$D/docker-compose.yml" ] || { echo "not a package folder: $D"; exit 2; }
export GIT_INDEX_FILE="$(git rev-parse --git-dir)/index.package"
git read-tree HEAD
git add -A -- . ':!.raw'
TREE=$(git write-tree)
mkdir -p "$D/module" "$D/relay"
git archive --prefix=amazonmarketplacepro/ "$TREE" | tar -x -C "$D/module"
for f in $(git ls-files relay-server); do
    case "$f" in */README.md|*/config.sample.php) continue;; esac
    git show "$TREE:$f" > "$D/relay/$(basename "$f")"
done
sed -i 's#/home/inteylip/ipresta-#/var/ipresta/#' "$D/relay/.htaccess"
