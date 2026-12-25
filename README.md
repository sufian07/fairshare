# Fairshare

Offers repair requests to technicians in fair turns. If someone says no, or does not answer in time, the next person is asked. When nobody is left, the office is told.

Built with Laravel 13, PostgreSQL and PHP 8.5.

> A learning project with made-up people and repairs. The core works; the board and the API are still to come.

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

Nothing is really sent. The messages, with the links to answer, appear in the worker's output.

## Tests

```sh
docker compose run --rm app script/check.sh
```

The [races](tests/Concurrency/RaceTest.php) start real PHP processes that wait behind one lock and are let go together. I also removed each lock on purpose, one at a time, and each time a race failed.

## Limits

- Someone with a rare skill can still get more work than others.
- All servers that run it need the same time.
- Left out on purpose: distances, working hours, payments and real messages.
