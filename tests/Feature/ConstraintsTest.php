<?php

use Illuminate\Database\QueryException;

/** These go round the PHP on purpose. The database must refuse them by itself. */
beforeEach(function () {
    $this->a = technician();
    $this->b = technician();
    $this->offer = assign($this->request = repair());
    $this->row = fn (array $with = []) => [
        'repair_request_id' => $this->request->id, 'technician_id' => $this->b->id, 'status' => 'open',
        'offered_at' => '2026-12-26 10:00:00', 'expires_at' => '2026-12-26 10:30:00', 'closed_at' => null,
        'reason' => '', 'facts' => '{}', ...$with,
    ];
});

function expectRefusal(Closure $write): void
{
    expect(fn () => DB::transaction($write))->toThrow(QueryException::class);
}

it('refuses a second live offer for one request', function (string $first, string $second) {
    if ($first === 'accepted') {
        DB::table('offers')->update(['status' => 'accepted', 'closed_at' => now()]);
    }
    expectRefusal(fn () => DB::table('offers')->insert(($this->row)([
        'status' => $second, 'closed_at' => $second === 'accepted' ? '2026-12-26 10:10:00' : null,
    ])));
})->with(['open', 'accepted'])->with(['open', 'accepted']);

it('allows the same row once the first offer is closed', function () {
    DB::table('offers')->update(['status' => 'declined', 'closed_at' => now()]);

    expect(DB::table('offers')->insert(($this->row)()))->toBeTrue();
});

it('refuses to ask the same person twice', function () {
    DB::table('offers')->update(['status' => 'declined', 'closed_at' => now()]);
    expectRefusal(fn () => DB::table('offers')->insert(($this->row)(['technician_id' => $this->a->id])));
});

it('refuses a late yes, an impossible time and an unknown status', function (array $change) {
    expectRefusal(fn () => DB::table('offers')->where('id', $this->offer->id)->update($change));
})->with([
    'late yes' => [['status' => 'accepted', 'closed_at' => '2099-01-01 00:00:00']],
    'closed but open' => [['closed_at' => '2026-12-26 10:00:00']],
    'ends before it starts' => [['expires_at' => '2000-01-01 00:00:00']],
    'unknown status' => [['status' => 'maybe', 'closed_at' => '2026-12-26 10:00:00']],
]);

it('refuses a day over its limit or below zero', function (int $used) {
    expectRefusal(fn () => DB::table('day_loads')->update(['used' => $used]));
})->with([4, -1]);

it('refuses a limit of zero and the same coverage twice', function () {
    expectRefusal(fn () => DB::table('technicians')->update(['daily_limit' => 0]));
    expectRefusal(fn () => $this->a->coverages()->create(['area' => 'north', 'skill' => 'plumbing']));
});
