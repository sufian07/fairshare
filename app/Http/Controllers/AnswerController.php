<?php

namespace App\Http\Controllers;

use App\Assignment\OfferDesk;
use App\Models\Offer;
use App\Notifications\OfferMade;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Reached only through the signed link in a technician's message. */
class AnswerController
{
    /** Changes nothing, because mail scanners open links too. */
    public function show(Offer $offer): View
    {
        return view('answer', ['offer' => $offer->load('repairRequest', 'technician'), 'link' => OfferMade::link($offer)]);
    }

    public function store(Request $request, Offer $offer, OfferDesk $desk): RedirectResponse
    {
        $request->validate(['answer' => ['required', 'in:accept,decline']]);
        $request->input('answer') === 'accept' ? $desk->accept($offer->id) : $desk->decline($offer->id);

        return redirect()->to(OfferMade::link($offer)); // the page says what became of it
    }
}
