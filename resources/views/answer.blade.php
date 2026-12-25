<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $offer->repairRequest->skill }} repair · Fairshare</title>
</head>
<body>
@php
    $open = $offer->status === App\Enums\OfferStatus::Open && now()->lessThan($offer->expires_at);
@endphp
<h1>
@if ($open)
    Can you take this repair, {{ $offer->technician->name }}?
@elseif ($offer->status === App\Enums\OfferStatus::Accepted)
    It is yours
@elseif ($offer->status === App\Enums\OfferStatus::Declined)
    You said no, and that is fine
@else
    This offer has passed on
@endif
</h1>
<p>{{ $offer->repairRequest->details }}</p>
<p>{{ $offer->repairRequest->skill }} in {{ $offer->repairRequest->area }}, on {{ $offer->repairRequest->day }}</p>
@if ($open)
<p>Please answer before {{ $offer->expires_at->format('H:i') }} UTC.</p>
<form method="post" action="{{ $link }}">
    @csrf
    <button name="answer" value="accept">Yes, I will do it</button>
    <button name="answer" value="decline">No, ask someone else</button>
</form>
@endif
<p>Why you were asked: {{ $offer->reason }}</p>
</body>
</html>
