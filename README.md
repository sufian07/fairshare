# Fairshare

Offers repair requests to technicians in fair turns. If someone says no, or does not answer in time, the next person is asked. When nobody is left, the office is told.

Built with Laravel 13, Livewire 4, PostgreSQL and PHP 8.5.

**Live demo:** [fairshare-ut9l.onrender.com](https://fairshare-ut9l.onrender.com/). Press **Send 20 requests at once**, then answer for the technicians. No sign-in needed. It runs on Render's free plan, so the first visit after a quiet spell takes about a minute, and the data resets whenever it restarts.

![A tool board for each technician. Black shapes are free places, loose tools are offers, tools in place are accepted jobs](docs/board.jpg)

*Each technician has one painted shape per place in their day. A loose tool is an offer that waits for an answer. A tool in its place is an accepted job.*

> A learning project with made-up people and repairs.

## The interesting part

Fifty requests arrive together and six workers pick them up. Every worker looks up whose turn it is, and they all see the same name. Done carelessly, one person gets everything.

- **Whose turn:** whoever had their last offer longest ago. Offers count, not accepted jobs, so saying no uses up a turn.
- **Workers wait for each other** when they choose from the same people. PostgreSQL can skip locked rows, which is faster, but it would pass over exactly the person whose turn it is.
- **They look again after waiting.** The query that waits for a lock may return what was true before the wait.
- **Locks are always taken in the same order,** first the request, then technicians by ID, so two workers cannot block each other forever.

When a yes arrives just as the offer runs out, both wait for the same lock. The saved time decides, not whether the job that closes offers has run yet, and the technician is told what really happened.

Every offer keeps its reason: *"Longest wait of the 2 who could take it. Left out: 1 full that day, 1 already asked."*

## What the database refuses

Even if the PHP has a bug, PostgreSQL does not accept:

- two people for one request, whether they are still thinking or have said yes
- a day with more jobs than the technician's limit (an open offer takes a place too)
- asking the same person twice for the same request
- a yes after the time ran out

An offer, its message and its expiry job are saved together or not at all, because the queue is in the same database.

## When things go wrong

| What happens | Result |
|---|---|
| Yes is clicked twice | One job, the same page twice |
| A worker is killed half way | Nothing was saved, and the job runs again |
| The server was off when an offer ran out | A check every minute closes it and asks the next person |
| Someone falls ill | Open offers go to someone else, accepted jobs stay for the office to decide |
| A mail scanner opens the link | Nothing: only the buttons answer |

## Try it

```sh
cp .env.example .env
docker compose run --rm app composer install
docker compose run --rm app php artisan key:generate
docker compose run --rm app php artisan migrate --seed
docker compose --profile worker up
```

Open <http://127.0.0.1:8098>. To sign in, make yourself a password:

```sh
docker compose exec app php artisan fairshare:manager you@example.test
```

Or put `FAIRSHARE_DEMO=true` in `.env` before starting. Then everyone can look around without signing in, send 20 requests at once and answer for the technicians. Never do that with real data.

Nothing is really sent. The messages, with the links to answer, appear in the worker's output.

## API

```sh
docker compose exec app php artisan fairshare:manager you@example.test --token=my-script

curl http://127.0.0.1:8098/api/requests -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \
  -H "Idempotency-Key: 7f3a" -d area=north -d skill=plumbing -d details="The tap drips" -d day=2027-01-15
```

| | |
|---|---|
| `POST /api/requests` | Add a request. With an `Idempotency-Key`, sending it again gives the same request back |
| `GET /api/requests` | List them, newest first. Filter with `status` and `day` |
| `GET /api/requests/{id}` | One request, with who was asked and why |
| `POST /api/requests/{id}/cancel` | Cancel it and free the technician's place |

## Tests

```sh
docker compose run --rm app script/check.sh
```

The [races](tests/Concurrency/RaceTest.php) start real PHP processes that wait behind one lock and are let go together. I also removed each lock on purpose, one at a time, and each time a race failed.

GitHub also builds the production image and [uses it](script/smoke.php) as a visitor and as a program, on PostgreSQL and on SQLite, without extra privileges and with 512 MB of memory.

## Run it for real

```sh
docker build --target prod -t fairshare .
```

One container runs the web server, the worker and the clock. It needs `APP_SECRET` (a long random value), `APP_URL`, `DB_CONNECTION=pgsql` with `DB_HOST`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD`, and mail settings if messages should really go out. Behind a proxy, set `TRUSTED_PROXIES`.

[render.yaml](render.yaml) starts a public demo on SQLite, which forgets everything when it restarts. SQLite lets one writer in at a time, so the demo shows how the board behaves. The proof that many workers stay fair is in the races, on PostgreSQL.

## Limits

- Someone with a rare skill can still get more work than others.
- All servers that run it need the same time.
- All times are UTC.
- Left out on purpose: distances, working hours, payments and real messages.

The lettering is [Allerta](public/fonts/LICENSE.txt), under the SIL Open Font License.
