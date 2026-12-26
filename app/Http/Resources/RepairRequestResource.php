<?php

namespace App\Http\Resources;

use App\Models\RepairRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RepairRequest */
class RepairRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'area' => $this->area,
            'skill' => $this->skill,
            'details' => $this->details,
            'day' => $this->day,
            'status' => $this->status,
            'note' => $this->note,
            'offers' => OfferResource::collection($this->whenLoaded('offers')),
        ];
    }
}
