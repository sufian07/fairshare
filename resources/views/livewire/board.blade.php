<div wire:poll.3s>
    <div class="heading">
        <div>
            <h1>{{ $date->isToday() ? 'Today' : ($date->isTomorrow() ? 'Tomorrow' : $date->format('l j F')) }}</h1>
            <p class="summary">
                {{ $accepted }} accepted, {{ $open }} waiting for an answer, {{ $onBench }} on the bench
            </p>
            @if ($demo && ! $past)
            <p class="demo"><button class="second" wire:click="sendMany">Send 20 requests at once</button> Then answer for the technicians, or let the time run out.</p>
            @endif
            <p class="said" role="status">{{ $said }}</p>
        </div>
        <nav class="days" aria-label="Day">
            <a href="{{ route('board', $date->subDay()->toDateString()) }}">Day before</a>
            @unless ($date->isToday())
            <a href="/">Today</a>
            @endunless
            <a href="{{ route('board', $date->addDay()->toDateString()) }}">Day after</a>
        </nav>
    </div>

    <div class="wall">
        @forelse ($technicians as $technician)
        @php
            $offers = $live[$technician->id] ?? collect();
            $skills = $technician->coverages->pluck('skill')->unique()->values();
            $free = $technician->active && $skills->isNotEmpty() ? max(0, $technician->daily_limit - $offers->count()) : 0;
        @endphp
        <section class="panel" wire:key="technician-{{ $technician->id }}">
            <h2 class="tape">{{ $technician->name }}</h2>
            <p class="covers">
                @foreach ($technician->coverages->groupBy('area') as $area => $coverages)
                {{ ucfirst($area) }}: {{ $coverages->pluck('skill')->implode(', ') }}@if (! $loop->last)<br>@endif
                @endforeach
            </p>
            <ul class="hooks">
                @foreach ($offers as $offer)
                @php
                    $isOpen = $offer->status === App\Enums\OfferStatus::Open;
                    $seconds = max(0, (int) now()->diffInSeconds($offer->expires_at));
                    $left = $seconds >= 60 ? intdiv($seconds, 60).' min' : ($seconds > 0 ? "$seconds sec" : 'time is up');
                @endphp
                <li wire:key="offer-{{ $offer->id }}" @class(['hook', 'offered' => $isOpen, 'accepted' => ! $isOpen])>
                    <a href="{{ route('request', $offer->repairRequest) }}" title="{{ $offer->repairRequest->details }}">
                        <svg class="tool" viewBox="0 0 44 104" aria-hidden="true">
                            <use class="shape" href="#{{ $offer->repairRequest->skill }}-shape"/>
                            <use class="real" href="#{{ $offer->repairRequest->skill }}"/>
                        </svg>
                        <span class="hidden">{{ ucfirst($offer->repairRequest->skill) }}, {{ $isOpen ? 'offered' : 'accepted' }}, request</span>
                        <span class="number">{{ $offer->repairRequest->id }}</span>
                    </a>
                    @if ($isOpen)
                    <progress value="{{ $seconds }}" max="{{ (int) $offer->offered_at->diffInSeconds($offer->expires_at) }}" aria-label="Time left to answer"></progress>
                    <span class="left">{{ $left }}</span>
                    @if ($demo)
                    <a class="answer" href="{{ App\Notifications\OfferMade::link($offer) }}">Answer<span class="hidden"> request {{ $offer->repairRequest->id }} for {{ $technician->name }}</span></a>
                    @endif
                    @endif
                </li>
                @endforeach
                @for ($i = 0; $i < $free; $i++)
                @php($skill = $skills[$i % $skills->count()])
                <li wire:key="free-{{ $technician->id }}-{{ $i }}-{{ $skill }}" class="hook" aria-hidden="true">
                    <svg class="tool" viewBox="0 0 44 104"><use class="shape" href="#{{ $skill }}-shape"/></svg>
                </li>
                @endfor
            </ul>
            <p class="count">
                @if (! $technician->active) Not working now.
                @elseif ($skills->isEmpty()) Covers nothing yet.
                @elseif ($free === 0) Full.
                @else {{ $free }} {{ Str::plural('place', $free) }} free.
                @endif
                {{ $technician->offers_count }} {{ Str::plural('offer', $technician->offers_count) }} so far
            </p>
        </section>
        @empty
        <p>Nobody is on the board yet. @auth <a href="{{ route('technicians') }}">Add a technician</a> @endauth</p>
        @endforelse
    </div>

    <div class="bench">
        <section>
            <h2>On the bench</h2>
            @if ($onBench === 0)
            <p>Nothing is lying around. New requests land here, and go to whoever has waited longest since their last offer.</p>
            @else
            <ul class="jobs">
                @foreach ($bench as $request)
                <li wire:key="request-{{ $request->id }}">
                    <svg class="tool" viewBox="0 0 44 104" aria-hidden="true"><use class="real" href="#{{ $request->skill }}"/></svg>
                    <div>
                        <a href="{{ route('request', $request) }}">{{ $request->details }}</a>
                        <p>{{ ucfirst($request->skill) }}, {{ $request->area }}</p>
                        <p>{{ $request->status === App\Enums\RequestStatus::NeedsPerson ? "Needs a person. $request->note" : 'Finding someone' }}</p>
                    </div>
                </li>
                @endforeach
            </ul>
            @if ($onBench > $bench->count())
            <p>And {{ $onBench - $bench->count() }} more.</p>
            @endif
            @endif
        </section>

        @unless ($past)
        <section>
            <h2>New request</h2>
            <form wire:submit="add">
                <label for="details">What is wrong?</label>
                <input id="details" wire:model="details" maxlength="500" required>
                @error('details') <p class="error">{{ $message }}</p> @enderror
                <div class="pair">
                    <div>
                        <label for="area">Area</label>
                        <select id="area" wire:model="area" required>
                            <option value="">Choose</option>
                            @foreach (config('fairshare.areas') as $area) <option value="{{ $area }}">{{ ucfirst($area) }}</option> @endforeach
                        </select>
                        @error('area') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="skill">Skill</label>
                        <select id="skill" wire:model="skill" required>
                            <option value="">Choose</option>
                            @foreach (config('fairshare.skills') as $skill) <option value="{{ $skill }}">{{ ucfirst($skill) }}</option> @endforeach
                        </select>
                        @error('skill') <p class="error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <button>Add request</button>
            </form>
        </section>
        @endunless
    </div>

    <section class="legend">
        <h2>How to read the board</h2>
        <ul>
            <li><svg class="tool" viewBox="0 0 44 104" aria-hidden="true"><use class="shape" href="#plumbing-shape"/></svg> A painted shape is a free place in that person's day.</li>
            <li class="offered"><svg class="tool" viewBox="0 0 44 104" aria-hidden="true"><use class="shape" href="#plumbing-shape"/><use class="real" href="#plumbing"/></svg> A tool hanging loose is offered. The bar shows the time left to answer.</li>
            <li class="accepted"><svg class="tool" viewBox="0 0 44 104" aria-hidden="true"><use class="shape" href="#plumbing-shape"/><use class="real" href="#plumbing"/></svg> A tool in its place is accepted.</li>
        </ul>
    </section>
</div>
