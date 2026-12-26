@php
    use App\Enums\OfferStatus;
    $request = $offer->repairRequest;
    $open = $offer->status === OfferStatus::Open && now()->lessThan($offer->expires_at);
@endphp
<x-page :title="ucfirst($request->skill).' repair'">
<div class="request">
    <svg class="tool" viewBox="0 0 44 104" aria-hidden="true"><use class="real" href="#{{ $request->skill }}"/></svg>
    <div>
        <h1>
            @if ($open) Can you take this repair, {{ $offer->technician->name }}?
            @elseif ($offer->status === OfferStatus::Accepted) It is yours
            @elseif ($offer->status === OfferStatus::Declined) You said no, and that is fine
            @else This offer has passed on
            @endif
        </h1>
        <p class="what">{{ $request->details }}</p>
        <p>{{ ucfirst($request->skill) }} in {{ $request->area }}, {{ Carbon\CarbonImmutable::parse($request->day)->format('l j F') }}</p>
        @if ($open)
        <p>Please answer before {{ $offer->expires_at->format('H:i') }} UTC. After that, someone else is asked.</p>
        <form class="actions" method="post" action="{{ $link }}">
            @csrf
            <button name="answer" value="accept">Yes, I will do it</button>
            <button class="second" name="answer" value="decline">No, ask someone else</button>
        </form>
        @endif
        <p class="why">Why you were asked: {{ $offer->reason }}</p>
    </div>
</div>
@if (config('fairshare.demo')) <p><a href="{{ route('board', $request->day) }}">Back to the board</a></p> @endif
</x-page>
