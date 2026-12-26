<?php

use App\Models\RepairRequest;
use App\Models\User;

beforeEach(function () {
    $this->user = User::query()->create(['email' => 'office@example.test', 'password' => 'for tests only']);
    $this->withToken($this->user->createToken('test')->plainTextToken);
    $this->repair = ['area' => 'north', 'skill' => 'plumbing', 'details' => 'Tap drips', 'day' => today()->toDateString()];
});

it('needs a token', function () {
    $this->withToken('wrong')->getJson('/api/requests')->assertUnauthorized();
    $this->withToken('wrong')->postJson('/api/requests', $this->repair)->assertUnauthorized();
});

it('takes a request and shows who was asked and why', function () {
    technician(['name' => 'Ada']);
    $link = $this->postJson('/api/requests', $this->repair)->assertCreated()->assertJsonPath('data.status', 'waiting')->headers->get('Location');
    work(onlyOne: true);

    $this->getJson($link)->assertOk()->assertJsonPath('data.status', 'offered')
        ->assertJsonPath('data.offers.0.technician.name', 'Ada')
        ->assertJsonPath('data.offers.0.reason', 'The only one who could take it.');
});

it('explains what is wrong with a request', function (array $change, string $field) {
    $this->postJson('/api/requests', [...$this->repair, ...$change])->assertUnprocessable()->assertJsonValidationErrors($field);
    expect(RepairRequest::query()->count())->toBe(0);
})->with([
    [['area' => 'moon'], 'area'], [['skill' => ''], 'skill'], [['details' => str_repeat('a', 501)], 'details'],
    [['day' => '2020-01-01'], 'day'], [['day' => 'soon'], 'day'],
]);

it('saves a repeated request once', function () {
    $send = fn (array $repair) => $this->withHeader('Idempotency-Key', 'abc')->postJson('/api/requests', $repair);

    $id = $send($this->repair)->assertCreated()->json('data.id');
    expect($send($this->repair)->assertOk()->json('data.id'))->toBe($id);
    $send([...$this->repair, 'details' => 'Something else'])->assertUnprocessable();
    expect(RepairRequest::query()->count())->toBe(1);
});

it('lists, filters and turns pages', function () {
    RepairRequest::factory()->count(51)->create();
    $this->postJson('/api/requests', $this->repair);

    $first = $this->getJson('/api/requests?status=waiting')->assertOk()->assertJsonCount(50, 'data');
    $this->getJson($first->json('links.next'))->assertJsonCount(2, 'data');
    $this->getJson('/api/requests?day='.today()->toDateString())->assertJsonCount(1, 'data');
    $this->getJson('/api/requests?status=lost')->assertUnprocessable();
});

it('cancels, also twice', function () {
    $id = $this->postJson('/api/requests', $this->repair)->json('data.id');

    $this->postJson("/api/requests/$id/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->postJson("/api/requests/$id/cancel")->assertOk();
    $this->postJson('/api/requests/999/cancel')->assertNotFound();
});

it('slows down a program that asks too much', function () {
    foreach (range(1, 120) as $ignored) {
        $this->getJson('/api/requests');
    }
    $this->getJson('/api/requests')->assertTooManyRequests();
});
