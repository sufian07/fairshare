<?php

namespace App\Livewire;

use App\Assignment\Office;
use App\Enums\OfferStatus;
use App\Enums\RequestStatus;
use App\Http\Requests\RepairDetails;
use App\Models\Offer;
use App\Models\RepairRequest;
use App\Models\Technician;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The tool board: one hook for each place in someone's day. */
class Board extends Component
{
    /** So that a demo that is left open cannot fill the disk. */
    private const int DEMO_LIMIT = 500;

    private const array MADE_UP = [
        'plumbing' => ['The kitchen tap drips', 'No hot water in the shower', 'The toilet keeps running', 'Water under the sink'],
        'electrics' => ['A dead socket next to the sink', 'The hall light flickers', 'The doorbell is silent', 'The fuse trips every night'],
        'painting' => ['A damp stain on the ceiling', 'The front door needs a new coat', 'Paint peels in the bathroom'],
    ];

    #[Locked]
    public string $day;

    public string $area = '';

    public string $skill = '';

    public string $details = '';

    public string $said = '';

    public function mount(?string $day = null): void
    {
        abort_if($day !== null && ! CarbonImmutable::hasFormat($day, 'Y-m-d'), 404);
        $this->day = $day ?? today()->toDateString();
    }

    public function add(Office $office): void
    {
        /** @var array{area: string, skill: string, details: string, day: string} $repair */
        $repair = $this->validate(RepairDetails::check());
        if ($this->mayAdd(1)) {
            $office->open($repair);
            $this->reset('details');
            $this->said = 'Added. It goes to someone in a moment.';
        }
    }

    /** Shows what happens when many requests arrive together. */
    public function sendMany(Office $office): void
    {
        abort_unless(config()->boolean('fairshare.demo') && ! $this->isPast(), 403);
        if (! $this->mayAdd(20)) {
            return;
        }
        for ($i = 0; $i < 20; $i++) {
            $skill = array_rand(self::MADE_UP);
            $office->open([
                'area' => Arr::random(config()->array('fairshare.areas')),
                'skill' => $skill,
                'details' => Arr::random(self::MADE_UP[$skill]),
                'day' => $this->day,
            ]);
        }
        $this->said = 'Sent 20 made-up requests at once.';
    }

    public function render(): View
    {
        $live = Offer::query()->whereIn('status', [OfferStatus::Open, OfferStatus::Accepted])
            ->whereHas('repairRequest', fn (Builder $request) => $request->where('day', $this->day))
            ->with('repairRequest')->orderBy('id')->get()->groupBy('technician_id');
        $bench = RepairRequest::query()->where('day', $this->day)
            ->whereIn('status', [RequestStatus::Waiting, RequestStatus::NeedsPerson]);
        $count = fn (OfferStatus $status) => $live->flatten()->where('status', $status)->count();

        return view('livewire.board', [
            'date' => CarbonImmutable::parse($this->day),
            'past' => $this->isPast(),
            'demo' => config()->boolean('fairshare.demo'),
            'technicians' => Technician::query()->with('coverages')->withCount('offers')->orderBy('id')->get()
                ->filter(fn (Technician $technician) => $technician->active || isset($live[$technician->id])),
            'live' => $live,
            'bench' => (clone $bench)->orderByRaw("CASE status WHEN 'needs_person' THEN 0 ELSE 1 END")->orderBy('id')->limit(30)->get(),
            'onBench' => $bench->count(),
            'accepted' => $count(OfferStatus::Accepted),
            'open' => $count(OfferStatus::Open),
        ])->title($this->isToday() ? 'Today' : CarbonImmutable::parse($this->day)->format('j F'));
    }

    private function mayAdd(int $requests): bool
    {
        if (config()->boolean('fairshare.demo') && RepairRequest::query()->count() + $requests > self::DEMO_LIMIT) {
            $this->said = 'The demo is full. It starts empty again after a restart.';

            return false;
        }
        $key = 'add-requests:'.(auth()->id() ?? request()->ip());
        if (RateLimiter::attempts($key) + $requests > 100) {
            $this->said = 'That is a lot at once. Please wait '.RateLimiter::availableIn($key).' seconds.';

            return false;
        }
        RateLimiter::increment($key, amount: $requests);

        return true;
    }

    private function isToday(): bool
    {
        return $this->day === today()->toDateString();
    }

    private function isPast(): bool
    {
        return $this->day < today()->toDateString();
    }
}
