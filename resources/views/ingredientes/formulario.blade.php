@php
    $errorNombre = old('_formulario') === $formulario ? $errors->first('nombre') : '';
    $nombre = $errorNombre !== '' ? old('nombre') : $ingrediente?->nombre;
@endphp

<form method="POST" action="{{ $ingrediente ? route('ingredientes.update', $ingrediente) : route('ingredientes.store') }}"
      class="flex max-w-xl flex-col gap-2 sm:flex-row sm:items-start">
    @csrf
    <input type="hidden" name="_formulario" value="{{ $formulario }}">
    @if ($ingrediente)
        @method('PUT')
    @endif

    <div class="min-w-0 flex-1">
        <label for="{{ $formulario }}" class="sr-only">Nombre del ingrediente</label>
        <input id="{{ $formulario }}" type="text" name="nombre" maxlength="150" required
               value="{{ is_string($nombre) ? $nombre : '' }}"
               placeholder="Nombre del ingrediente"
               @if ($errorNombre !== '') aria-invalid="true" aria-describedby="{{ $formulario }}_error" @endif
               @class([
                   'w-full rounded-lg border px-3 py-2 text-sm text-slate-800 focus-visible:outline-2 focus-visible:outline-amber-600',
                   'border-slate-300 bg-slate-50/50' => $errorNombre === '',
                   'border-rose-400 bg-rose-50/40' => $errorNombre !== '',
               ])>

        @if ($errorNombre !== '')
            <p id="{{ $formulario }}_error" class="mt-1 text-xs font-medium text-rose-700" role="alert">{{ $errorNombre }}</p>
        @endif
    </div>

    <button type="submit" class="shrink-0 cursor-pointer rounded-lg bg-amber-700 px-3.5 py-2 text-sm font-semibold text-white shadow-xs hover:bg-amber-800">
        {{ $ingrediente ? 'Guardar cambios' : 'Crear ingrediente' }}
    </button>
</form>
