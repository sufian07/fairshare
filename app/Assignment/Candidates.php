<?php

namespace App\Assignment;

/**
 * Everyone who covers a request, sorted into who can be asked and who cannot, and the rule for
 * choosing between them. No database, no clock: the same people always give the same answer.
 */
final readonly class Candidates
{
    /**
     * @param  list<Candidate>  $free
     * @param  list<Candidate>  $full
     * @param  list<Candidate>  $asked
     * @param  list<Candidate>  $inactive
     */
    private function __construct(
        public array $free,
        public array $full,
        public array $asked,
        public array $inactive,
    ) {}

    /** @param iterable<Candidate> $everyone */
    public static function sort(iterable $everyone): self
    {
        $free = $full = $asked = $inactive = [];
        foreach ($everyone as $candidate) {
            match (true) {
                ! $candidate->active => $inactive[] = $candidate,
                $candidate->alreadyAsked => $asked[] = $candidate,
                $candidate->used >= $candidate->dailyLimit => $full[] = $candidate,
                default => $free[] = $candidate,
            };
        }

        return new self($free, $full, $asked, $inactive);
    }

    /**
     * Whose turn it is: whoever had their last offer longest ago, starting with those who never
     * had one. Offers are compared by number, not by time, because many are made within the same
     * moment, and ties would always favour the same people.
     */
    public function next(): ?Candidate
    {
        $free = $this->free;
        usort($free, fn (Candidate $a, Candidate $b) => [$a->lastOfferId ?? 0, $a->id] <=> [$b->lastOfferId ?? 0, $b->id]);

        return $free[0] ?? null;
    }

    /** One sentence for the person who asks "why them and not me?" */
    public function reason(): string
    {
        $able = count($this->free);
        $sentence = match (true) {
            $able > 1 => "Longest wait of the $able who could take it.",
            $able === 1 => 'The only one who could take it.',
            $this->full || $this->asked || $this->inactive => 'Nobody is left to ask.',
            default => 'Nobody covers this area and skill.',
        };
        $left = array_filter([
            $this->full ? count($this->full).' full that day' : '',
            $this->asked ? count($this->asked).' already asked' : '',
            $this->inactive ? count($this->inactive).' not working' : '',
        ]);

        return $sentence.($left ? ' Left out: '.implode(', ', $left).'.' : '');
    }

    /** @return array{free: list<int>, full: list<int>, asked: list<int>, inactive: list<int>} */
    public function facts(): array
    {
        $ids = fn (array $candidates): array => array_column($candidates, 'id');

        return [
            'free' => $ids($this->free),
            'full' => $ids($this->full),
            'asked' => $ids($this->asked),
            'inactive' => $ids($this->inactive),
        ];
    }
}
