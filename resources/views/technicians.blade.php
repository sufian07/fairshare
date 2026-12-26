<x-page title="Technicians">
<h1>Technicians</h1>
@if (session('said')) <p class="said" role="status">{{ session('said') }}</p> @endif
@if ($errors->any()) <p class="error" role="alert">{{ $errors->first() }}</p> @endif
<div class="wall people">
    @foreach ($technicians as $technician)
    <section class="panel">
        <h2 class="tape">{{ $technician->name }}</h2>
        <form method="post" action="{{ route('technicians.update', $technician) }}">
            @csrf @method('put')
            <x-technician-fields :$technician :id="$technician->id"/>
            <button>Save<span class="hidden"> {{ $technician->name }}</span></button>
        </form>
        <form method="post" action="{{ route('technicians.working', $technician) }}">
            @csrf
            <input type="hidden" name="active" value="{{ $technician->active ? 0 : 1 }}">
            <button class="second">{{ $technician->active ? 'Stop asking' : 'Start asking again' }}</button>
        </form>
        <p class="count">{{ $technician->active ? 'Gets new offers.' : 'Gets no new offers. Accepted jobs stay.' }}</p>
    </section>
    @endforeach
    <section class="panel empty">
        <h2>Add someone</h2>
        <form method="post" action="{{ route('technicians.store') }}">
            @csrf
            <label for="name">Name</label> <input id="name" name="name" value="{{ old('name') }}" maxlength="100" required>
            <label for="email">Email</label> <input id="email" name="email" type="email" value="{{ old('email') }}" maxlength="200" required>
            <x-technician-fields id="new"/>
            <button>Add</button>
        </form>
    </section>
</div>
</x-page>
