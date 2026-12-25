<?php

use App\Assignment\Candidate;
use App\Assignment\Candidates;

function candidate(int $id, ?int $lastOfferId = null, bool $active = true, int $used = 0, bool $asked = false): Candidate
{
    return new Candidate($id, $active, 2, $used, $lastOfferId, $asked);
}

it('chooses whoever had their last offer longest ago', function () {
    expect(Candidates::sort([candidate(1, 30), candidate(2, 10), candidate(3, 20)])->next()?->id)->toBe(2);
});

it('starts with someone who never had an offer', function () {
    expect(Candidates::sort([candidate(1, 1), candidate(2)])->next()?->id)->toBe(2);
});

it('gives a tie to the lowest ID, in whatever order they come', function () {
    expect(Candidates::sort([candidate(9), candidate(4), candidate(7)])->next()?->id)->toBe(4);
});

it('leaves out who is not working, already asked or full, and says so', function () {
    $candidates = Candidates::sort([
        candidate(1, active: false), candidate(2, asked: true), candidate(3, used: 2), candidate(4, 99), candidate(5, 98),
    ]);

    expect($candidates->next()?->id)->toBe(5)
        ->and($candidates->reason())->toBe('Longest wait of the 2 who could take it. Left out: 1 full that day, 1 already asked, 1 not working.')
        ->and($candidates->facts())->toBe(['free' => [4, 5], 'full' => [3], 'asked' => [2], 'inactive' => [1]]);
});

it('explains when there is no choice', function (array $people, string $reason) {
    expect(Candidates::sort($people)->reason())->toBe($reason);
})->with([
    'one' => [fn () => [candidate(1)], 'The only one who could take it.'],
    'none left' => [fn () => [candidate(1, asked: true)], 'Nobody is left to ask. Left out: 1 already asked.'],
    'none at all' => [fn () => [], 'Nobody covers this area and skill.'],
]);
