<?php

namespace App\Http\Controllers;

use App\Assignment\Office;
use App\Models\Technician;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TechnicianController
{
    public function index(): View
    {
        return view('technicians', ['technicians' => Technician::query()->with('coverages')->orderBy('id')->get()]);
    }

    public function store(Request $request, Office $office): RedirectResponse
    {
        $given = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:200', 'unique:technicians'],
            ...$this->rules(),
        ]);
        DB::transaction(function () use ($given, $office) {
            $technician = Technician::query()->create(collect($given)->only('name', 'email', 'daily_limit')->all());
            $office->changeCoverage($technician->id, $given['covers'] ?? []);
        });

        return $this->back("$given[name] is on the board.");
    }

    public function update(Request $request, Technician $technician, Office $office): RedirectResponse
    {
        $given = $request->validate($this->rules());
        DB::transaction(function () use ($given, $technician, $office) {
            $office->changeLimit($technician->id, (int) $given['daily_limit']);
            $office->changeCoverage($technician->id, $given['covers'] ?? []);
        });

        return $this->back("Saved $technician->name.");
    }

    public function working(Request $request, Technician $technician, Office $office): RedirectResponse
    {
        $request->validate(['active' => ['required', 'boolean']]);
        if ($request->boolean('active')) {
            $technician->update(['active' => true]);

            return $this->back("$technician->name gets new offers again.");
        }
        $office->stopAsking($technician);

        return $this->back("$technician->name gets no new offers. Open offers went to someone else.");
    }

    /** @return array<string, list<mixed>> */
    private function rules(): array
    {
        return [
            'daily_limit' => ['required', 'integer', 'between:1,20'],
            'covers' => ['array:'.implode(',', config()->array('fairshare.areas'))],
            'covers.*' => ['array'],
            'covers.*.*' => ['distinct', Rule::in(config()->array('fairshare.skills'))],
        ];
    }

    private function back(string $said): RedirectResponse
    {
        return redirect()->route('technicians')->with('said', $said);
    }
}
