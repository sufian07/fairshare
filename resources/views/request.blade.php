@php
    use App\Enums\OfferStatus;
    use App\Enums\RequestStatus;
    $names = fn (array $ids) => collect($ids)->map(fn (int $id) => $people[$id] ?? 'someone who left')->implode(', ');
@endphp
<x-page :title="'Request '.$request->id">
<p><a href="{{ route('board', $request->day) }}">Back to the board</a></p>
<div class="request">
    <svg class="tool" viewBox="0 0 44 104" aria-hidden="true"><use class="real" href="#{{ $request->skill }}"/></svg>
    <div>
        <h1>{{ $request->details }}</h1>
        <p>Request {{ $request->id }}: {{ $request->skill }} in {{ $request->area }}, {{ Carbon\CarbonImmutable::parse($request->day)->format('l j F Y') }}</p>
        <p class="tape">{{ match ($request->status) {
            RequestStatus::Waiting => 'Finding someone',
            RequestStatus::Offered => 'Waiting for an answer',
            RequestStatus::Assigned => 'Accepted by '.$request->offers->last()?->technician->name,
            RequestStatus::NeedsPerson => 'Needs a person',
            RequestStatus::Cancelled => 'Cancelled',
        } }}</p>
        @if ($request->note) <p>{{ $request->note }}</p> @endif
    </div>
</div>
@auth
@if ($request->status !== RequestStatus::Cancelled)
<div class="actions">
    @if ($request->status === RequestStatus::NeedsPerson)
    <form method="post" action="{{ route('request.again', $request) }}">@csrf<button>Try again</button></form>
    @endif
    <form method="post" action="{{ route('request.cancel', $request) }}">@csrf<button class="second">Cancel request</button></form>
</div>
@endif
@endauth

<h2>Who was asked, and why</h2>
@if ($request->offers->isEmpty())
<p>Nobody yet.</p>
@else
<ol class="history">
    @foreach ($request->offers as $offer)
    <li>
        <h3 class="tape">{{ $offer->technician->name }}</h3>
        <p>
            Asked at {{ $offer->offered_at->format('H:i:s') }} UTC.
            {{ match ($offer->status) {
                OfferStatus::Open => 'Has until '.$offer->expires_at->format('H:i:s').'.',
                OfferStatus::Accepted => 'Said yes at '.$offer->closed_at?->format('H:i:s').'.',
                OfferStatus::Declined => 'Said no at '.$offer->closed_at?->format('H:i:s').'.',
                OfferStatus::Expired => 'Did not answer in time.',
                OfferStatus::Withdrawn => 'The offer was taken back at '.$offer->closed_at?->format('H:i:s').'.',
            } }}
        </p>
        <p>{{ $offer->reason }}</p>
        <dl>
            @foreach (['free' => 'Could take it', 'full' => 'Full that day', 'asked' => 'Already asked', 'inactive' => 'Not working'] as $key => $label)
            @if ($offer->facts[$key]) <div><dt>{{ $label }}</dt><dd>{{ $names($offer->facts[$key]) }}</dd></div> @endif
            @endforeach
        </dl>
    </li>
    @endforeach
</ol>
@endif
</x-page>
