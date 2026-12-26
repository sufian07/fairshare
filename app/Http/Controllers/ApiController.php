<?php

namespace App\Http\Controllers;

use App\Assignment\OfferDesk;
use App\Assignment\Office;
use App\Enums\RequestStatus;
use App\Http\Requests\RepairDetails;
use App\Http\Resources\RepairRequestResource;
use App\Models\RepairRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

class ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => [Rule::enum(RequestStatus::class)],
            'day' => ['date_format:Y-m-d'],
        ]);

        return RepairRequestResource::collection(
            RepairRequest::query()->where($filters)->orderByDesc('id')->cursorPaginate(50)->withQueryString(),
        );
    }

    public function show(RepairRequest $repairRequest): RepairRequestResource
    {
        return new RepairRequestResource($repairRequest->load('offers.technician'));
    }

    public function store(RepairDetails $details, Office $office): JsonResponse
    {
        $user = $details->user();
        $user instanceof User || throw new UnauthorizedHttpException('Bearer');
        $details->merge(['idempotency_key' => $details->header('Idempotency-Key')]);
        $key = $details->validate(['idempotency_key' => ['nullable', 'string', 'max:100']])['idempotency_key'];

        /** @var array{area: string, skill: string, details: string, day: string} $repair */
        $repair = $details->validated();
        $request = $key === null ? $office->open($repair) : $office->openOnce($user, $key, $repair);

        return (new RepairRequestResource($request))->response()
            ->setStatusCode($request->wasRecentlyCreated ? 201 : 200)
            ->header('Location', route('api.requests.show', $request));
    }

    public function cancel(RepairRequest $repairRequest, OfferDesk $desk): RepairRequestResource
    {
        $desk->cancelRequest($repairRequest->id);

        return $this->show($repairRequest->refresh());
    }
}
