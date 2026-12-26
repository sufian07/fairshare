@props(['technician' => null, 'id'])
@php($covered = $technician?->coverages->map(fn ($coverage) => "$coverage->area $coverage->skill")->all() ?? [])
<label for="limit-{{ $id }}">Jobs per day</label>
<input id="limit-{{ $id }}" name="daily_limit" type="number" min="1" max="20" value="{{ $technician?->daily_limit ?? 3 }}" required>
@foreach (config('fairshare.areas') as $area)
<fieldset>
    <legend>{{ ucfirst($area) }}</legend>
    @foreach (config('fairshare.skills') as $skill)
    <label><input type="checkbox" name="covers[{{ $area }}][]" value="{{ $skill }}" @checked(in_array("$area $skill", $covered, true))> {{ ucfirst($skill) }}</label>
    @endforeach
</fieldset>
@endforeach
