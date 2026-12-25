<?php

use App\Enums\OfferStatus;
use App\Notifications\OfferMade;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    technician(['name' => 'Ada']);
    $this->offer = assign();
    $this->link = OfferMade::link($this->offer);
});

it('shows the offer without changing it', function () {
    $this->get($this->link)->assertOk()->assertSee('Can you take this repair, Ada?')->assertSee('The kitchen tap drips');
    expect($this->offer->refresh()->status)->toBe(OfferStatus::Open);
});

it('takes the answer and says what happened', function (string $answer, string $says, OfferStatus $status) {
    $this->followingRedirects()->post($this->link, ['answer' => $answer])->assertOk()->assertSee($says)->assertDontSee('<button', false);
    expect($this->offer->refresh()->status)->toBe($status);
})->with([['accept', 'It is yours', OfferStatus::Accepted], ['decline', 'You said no', OfferStatus::Declined]]);

it('tells the truth when the time is up, even before the offer is closed', function () {
    $this->travelTo($this->offer->expires_at);

    $this->get($this->link)->assertOk()->assertSee('This offer has passed on')->assertDontSee('<button', false);
    $this->followingRedirects()->post($this->link, ['answer' => 'accept'])->assertSee('This offer has passed on');
});

it('refuses a changed link and a strange answer', function () {
    $other = str_replace("/offers/{$this->offer->id}/", '/offers/'.($this->offer->id + 1).'/', $this->link);

    $this->get($other)->assertNotFound();
    $this->get("/offers/{$this->offer->id}/answer")->assertForbidden();
    $this->post("/offers/{$this->offer->id}/answer", ['answer' => 'accept'])->assertForbidden();
    $this->post($this->link, ['answer' => 'maybe'])->assertSessionHasErrors('answer');
    expect($this->offer->refresh()->status)->toBe(OfferStatus::Open);
});

it('escapes what the resident wrote', function () {
    $this->offer->repairRequest->update(['details' => '<script>alert(1)</script>']);

    $this->get($this->link)->assertDontSee('<script>', false);
});

it('sends the link, unless the offer has closed in the meantime', function (bool $closed, int $messages) {
    if ($closed) {
        $this->post($this->link, ['answer' => 'decline']);
    }
    work(onlyOne: true);

    $sent = Mail::mailer('array')->getSymfonyTransport()->messages();
    expect($sent)->toHaveCount($messages);
    if ($messages) {
        expect($sent[0]->getOriginalMessage()->getTextBody())->toContain($this->link);
    }
})->with([[false, 1], [true, 0]]);
