<?php

use App\Enums\OfferStatus;
use App\Enums\RequestStatus;
use App\Livewire\Board;
use App\Models\RepairRequest;
use App\Models\Technician;
use App\Models\User;
use App\Notifications\OfferMade;
use Livewire\Livewire;

beforeEach(function () {
    $this->manager = User::query()->create(['email' => 'office@example.test', 'password' => 'for tests only']);
    $this->today = today()->toDateString();
});

it('shows the board only to the office, unless it is a demo', function () {
    $request = repair();
    foreach (['/', "/days/$this->today", "/requests/$request->id"] as $page) {
        config(['fairshare.demo' => false]);
        $this->get($page)->assertRedirect('/login');
        config(['fairshare.demo' => true]);
        $this->get($page)->assertOk();
    }
});

it('protects the board\'s updates as well', function () {
    config(['fairshare.demo' => true]);
    $board = Livewire::test(Board::class);
    config(['fairshare.demo' => false]);

    $board->call('sendMany')->assertForbidden();
    expect(RepairRequest::query()->count())->toBe(0);
});

it('keeps visitors of the demo away from the office', function () {
    config(['fairshare.demo' => true]);
    $technician = technician();
    $request = repair();

    $this->get('/technicians')->assertRedirect('/login');
    $this->post('/technicians')->assertRedirect('/login');
    $this->put("/technicians/$technician->id")->assertRedirect('/login');
    $this->post("/technicians/$technician->id/working", ['active' => 0])->assertRedirect('/login');
    $this->post("/requests/$request->id/cancel")->assertRedirect('/login');
    $this->post("/requests/$request->id/again")->assertRedirect('/login');
    expect($technician->refresh()->active)->toBeTrue()->and($request->refresh()->status)->toBe(RequestStatus::Waiting);
});

it('shows links to answer in the demo only', function () {
    technician();
    $offer = assign(repair(['day' => $this->today]));
    $link = e(OfferMade::link($offer));

    $this->actingAs($this->manager)->get('/')->assertSee('0 accepted, 1 waiting for an answer')->assertDontSee($link, false);
    config(['fairshare.demo' => true]);
    $this->get('/')->assertSee($link, false);
});

it('adds a request from the board, and says what is missing', function () {
    $board = Livewire::actingAs($this->manager)->test(Board::class);
    $board->call('add')->assertHasErrors(['details', 'area', 'skill']);
    $board->set(['details' => 'Tap drips', 'area' => 'north', 'skill' => 'plumbing'])->call('add')->assertHasNoErrors()->assertSee('Added.');

    expect(RepairRequest::query()->sole()->day)->toBe($this->today)->and(waitingJobs())->toBe(['AssignRequest']);
});

it('sends 20 at once in the demo, but not without end', function () {
    config(['fairshare.demo' => true]);
    $board = Livewire::test(Board::class);
    foreach (range(1, 6) as $ignored) {
        $board->call('sendMany');
    }
    $board->assertSee('That is a lot at once');
    expect(RepairRequest::query()->count())->toBe(100);

    RepairRequest::factory()->count(390)->create();
    RateLimiter::clear('add-requests:127.0.0.1');
    $board->call('sendMany')->assertSee('The demo is full');
});

it('does not add to a day that has passed', function () {
    config(['fairshare.demo' => true]);
    Livewire::test(Board::class, ['day' => '2020-01-01'])->assertDontSee('Add request')->call('sendMany')->assertForbidden();
    $this->get('/days/2020-13-45')->assertNotFound();
});

it('asks the database the same number of questions for a full board', function () {
    $count = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->manager)->get('/')->assertOk();

        return count(DB::getQueryLog());
    };
    technician(['daily_limit' => 20]);
    assign(repair(['day' => $this->today]));
    $few = $count();
    foreach (range(1, 10) as $ignored) {
        technician(['daily_limit' => 20]);
    }
    foreach (range(1, 60) as $ignored) {
        assign(repair(['day' => $this->today]));
    }
    repair(['day' => $this->today]);

    expect($count())->toBe($few);
});

it('tells on the request page who was asked and why', function () {
    technician(['name' => 'Ada']);
    technician(['name' => 'Bram']);
    $request = repair();
    assign($request);

    $this->actingAs($this->manager)->get("/requests/$request->id")->assertOk()
        ->assertSeeInOrder(['Ada', 'Longest wait of the 2 who could take it.', 'Could take it', 'Ada, Bram']);
});

it('cancels and tries again from the request page', function () {
    $request = repair();
    assign($request);
    $this->actingAs($this->manager)->get("/requests/$request->id")->assertSee('Try again');
    $this->post("/requests/$request->id/again")->assertRedirect("/requests/$request->id");
    expect($request->refresh()->status)->toBe(RequestStatus::Waiting);

    $this->post("/requests/$request->id/cancel");
    expect($request->refresh()->status)->toBe(RequestStatus::Cancelled);
    $this->get("/requests/$request->id")->assertDontSee('Cancel request');
});

it('manages technicians', function () {
    $this->actingAs($this->manager)->post('/technicians', [
        'name' => 'Ada', 'email' => 'ada@example.test', 'daily_limit' => 2, 'covers' => ['north' => ['plumbing', 'painting']],
    ])->assertRedirect('/technicians')->assertSessionHasNoErrors();
    $ada = Technician::query()->with('coverages')->sole();
    expect($ada->coverages)->toHaveCount(2);
    $offer = assign();

    $this->put("/technicians/$ada->id", ['daily_limit' => 5, 'covers' => ['south' => ['electrics']]])->assertSessionHasNoErrors();
    expect($ada->refresh()->daily_limit)->toBe(5)->and($ada->coverages()->sole()->area)->toBe('south');

    $this->post("/technicians/$ada->id/working", ['active' => 0]);
    expect($ada->refresh()->active)->toBeFalse()->and($offer->refresh()->status)->toBe(OfferStatus::Withdrawn);
    $this->post("/technicians/$ada->id/working", ['active' => 1]);
    expect($ada->refresh()->active)->toBeTrue();
    $this->get('/technicians')->assertOk()->assertSee('Ada');
});

it('refuses impossible technicians', function (array $change) {
    $this->actingAs($this->manager)->post('/technicians', [
        'name' => 'Ada', 'email' => 'ada@example.test', 'daily_limit' => 2, ...$change,
    ])->assertSessionHasErrors();
    expect(Technician::query()->count())->toBe(0);
})->with([
    [['daily_limit' => 0]], [['email' => 'ada']], [['covers' => ['moon' => ['plumbing']]]],
    [['covers' => ['north' => ['magic']]]], [['covers' => ['north' => ['plumbing', 'plumbing']]]],
]);

it('signs in and out, and slows down guessing', function () {
    $this->post('/login', ['email' => 'office@example.test', 'password' => 'for tests only'])->assertRedirect('/');
    $this->assertAuthenticatedAs($this->manager);
    $this->post('/logout');
    $this->assertGuest();

    foreach (range(1, 4) as $ignored) {
        $this->post('/login', ['email' => 'office@example.test', 'password' => 'wrong'])->assertSessionHasErrors('email');
    }
    $this->post('/login', ['email' => 'office@example.test', 'password' => 'for tests only'])->assertTooManyRequests();
    $this->assertGuest();
});

it('makes managers and tokens from the command line', function () {
    Artisan::call('fairshare:manager', ['email' => 'new@example.test']);
    $password = str(Artisan::output())->after('Password: ')->trim()->toString();
    expect(Auth::attempt(['email' => 'new@example.test', 'password' => $password]))->toBeTrue();

    Artisan::call('fairshare:manager', ['email' => 'new@example.test', '--token' => 'script']);
    $token = str(Artisan::output())->after('Token: ')->trim()->toString();
    Auth::logout();
    $this->withToken($token)->getJson('/api/requests')->assertOk();
    expect(Auth::guard('web')->attempt(['email' => 'new@example.test', 'password' => $password]))->toBeTrue();
});

it('forbids foreign scripts', function () {
    $policy = $this->get('/login')->assertOk()->headers->get('Content-Security-Policy');
    expect($policy)->toContain("script-src 'self' 'nonce-")->not->toContain('unsafe');
});
