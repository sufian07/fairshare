#!/bin/sh
# Runs every check at once: the tests, the races, the tests on SQLite, static analysis and style.
# Usage: docker compose run --rm app script/check.sh
logs=$(mktemp -d)
php -r '
    $db = new PDO(sprintf("pgsql:host=%s;dbname=postgres", getenv("DB_HOST") ?: "127.0.0.1"), "fairshare", "fairshare");
    foreach (["fairshare_test", "fairshare_race"] as $name) {
        $db->query("SELECT 1 FROM pg_database WHERE datname = \x27$name\x27")->fetch() || $db->exec("CREATE DATABASE $name");
    }' || exit 1

vendor/bin/pest --colors=never --testsuite=Feature > "$logs/tests" 2>&1 & tests=$!
DB_DATABASE=fairshare_race vendor/bin/pest --colors=never --testsuite=Concurrency > "$logs/races" 2>&1 & races=$!
touch "$logs/demo.sqlite"
DB_CONNECTION=sqlite DB_DATABASE="$logs/demo.sqlite" vendor/bin/pest --colors=never --testsuite=Feature > "$logs/sqlite" 2>&1 & sqlite=$!
vendor/bin/phpstan analyse --no-progress --memory-limit=1G > "$logs/analysis" 2>&1 & analysis=$!
vendor/bin/pint --test > "$logs/style" 2>&1 & style=$!

failed=0
finish() { if wait "$2"; then echo "ok      $1"; else echo "FAILED  $1"; cat "$logs/$1"; failed=1; fi; }
finish tests $tests
finish races $races
finish sqlite $sqlite
finish analysis $analysis
finish style $style
grep -h '  Tests:' "$logs/tests" "$logs/races" "$logs/sqlite"
rm -rf "$logs"
exit $failed
