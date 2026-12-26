<?php

namespace App\Http\Controllers;

use App\Assignment\OfferDesk;
use App\Assignment\Office;
use App\Models\RepairRequest;
use App\Models\Technician;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class RequestController
{
    public function show(RepairRequest $repairRequest): View
    {
        return view('request', [
            'request' => $repairRequest->load('offers.technician'),
            'people' => Technician::query()->pluck('name', 'id'),
        ]);
    }

    public function cancel(RepairRequest $repairRequest, OfferDesk $desk): RedirectResponse
    {
        $desk->cancelRequest($repairRequest->id);

        return redirect()->route('request', $repairRequest);
    }

    public function again(RepairRequest $repairRequest, Office $office): RedirectResponse
    {
        $office->tryAgain($repairRequest->id);

        return redirect()->route('request', $repairRequest);
    }
}
