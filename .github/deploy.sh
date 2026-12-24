#!/usr/bin/env bash
# Runs on the VPS. Usage: deploy.sh <app dir> <commit>
set -euo pipefail

# In a function so the whole script is read before any command can consume stdin.
main() {
cd "$1"
commit="$2"

[ "$(git branch --show-current)" = main ] || { echo "Server is not on main. Stopping."; exit 1; }

# Composer rewrites these two tracked files on every install.
git checkout -- bootstrap/cache

if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
  echo "Files were edited directly on the server. Stopping so they are not lost:"
  git status --short --untracked-files=no
  exit 1
fi

git fetch origin main
git merge-base --is-ancestor HEAD "$commit" || { echo "Server has commits that are not on GitHub. Stopping."; exit 1; }

rm -rf public/build.new
mkdir public/build.new
tar xzf storage/app/build.tgz -C public/build.new --strip-components=1

php artisan down --retry=15
trap 'php artisan up' EXIT

git merge --ff-only "$commit"
composer install --no-interaction --prefer-dist --optimize-autoloader

rm -rf public/build.old
if [ -d public/build ]; then mv public/build public/build.old; fi
mv public/build.new public/build
rm -rf public/build.old storage/app/build.tgz

php artisan optimize:clear
php artisan queue:restart
echo "Live site is now on $(git log -1 --format='%h %s')"
}

main "$@" < /dev/null
