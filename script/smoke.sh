#!/bin/sh
# Runs the production image on PostgreSQL and on SQLite, and shares out requests in both.
# Usage: script/smoke.sh   (needs Docker and an image tagged fairshare:local)
set -eu
run=smoke-$$
cleanup() {
    docker rm -f "$run-pg" "$run-on-pg" "$run-on-sqlite" > /dev/null 2>&1 || true
    docker network rm "$run" > /dev/null 2>&1 || true
}
trap cleanup EXIT

if docker run --rm fairshare:local > /dev/null 2>&1; then
    echo "FAIL the image started without its settings"; exit 1
fi

# As on Render: no extra privileges and 512 MB of memory.
limits="--cap-drop ALL --security-opt no-new-privileges --memory 512m"
settings="-e APP_SECRET=smoke -e FAIRSHARE_DEMO=true -e OFFER_MINUTES=1 -e TRUSTED_PROXIES=private_ranges"

docker network create "$run" > /dev/null
docker run -d --name "$run-pg" --network "$run" -e POSTGRES_PASSWORD=smoke postgres:18.6-bookworm > /dev/null
for _ in $(seq 40); do docker exec "$run-pg" pg_isready -h 127.0.0.1 -U postgres > /dev/null 2>&1 && break; sleep 1; done

docker run -d --name "$run-on-pg" $limits $settings --network "$run" -e DB_CONNECTION=pgsql -e "DB_HOST=$run-pg" \
    -e DB_DATABASE=postgres -e DB_USERNAME=postgres -e DB_PASSWORD=smoke fairshare:local > /dev/null
docker run -d --name "$run-on-sqlite" $limits $settings -e DB_CONNECTION=sqlite fairshare:local > /dev/null

failed=0
for name in on-pg on-sqlite; do
    (docker exec "$run-$name" php script/smoke.php http://127.0.0.1:8080 > "/tmp/$run-$name" 2>&1; echo "exit $?" >> "/tmp/$run-$name") &
done
wait
for name in on-pg on-sqlite; do
    echo "== $name, $(docker stats --no-stream --format '{{.MemUsage}}' "$run-$name")"
    cat "/tmp/$run-$name"
    if ! grep -q '^exit 0$' "/tmp/$run-$name"; then failed=1; docker logs "$run-$name" 2>&1 | grep -v '"level":"info"' | tail -n 40; fi
    rm -f "/tmp/$run-$name"
done
exit $failed
