@if ($ingredientes->isEmpty())
    <p class="rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-600">
        {{ $buscar === '' ? 'No hay ingredientes en esta página.' : 'No se encontraron ingredientes en esta página para esa búsqueda.' }}
    </p>
@else
    <ul class="divide-y divide-slate-200 rounded-xl border border-slate-200 bg-white shadow-xs">
        @foreach ($ingredientes as $ingrediente)
            @php($formulario = 'editar_ingrediente_' . $ingrediente->id)

            <li class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-start sm:gap-3">
                <details class="min-w-0 flex-1" @if (old('_formulario') === $formulario && $errors->has('nombre')) open @endif>
                    <summary class="flex min-w-0 cursor-pointer list-none items-center justify-between gap-3 rounded-md py-1.5 outline-hidden hover:text-amber-800 focus-visible:ring-2 focus-visible:ring-amber-500">
                        <span class="min-w-0 wrap-anywhere text-sm font-semibold text-slate-900">{{ $ingrediente->nombre }}</span>
                        <span class="shrink-0 rounded-md bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">Editar</span>
                    </summary>

                    <div class="py-3">
                        <p class="mb-3 text-xs text-slate-600">El nuevo nombre se mostrará en las recetas que usan este ingrediente.</p>
                        @include('ingredientes.formulario', ['ingrediente' => $ingrediente, 'formulario' => $formulario])
                    </div>
                </details>

                @if ($ingrediente->en_uso)
                    <span class="self-start rounded-md px-2.5 py-2.5 text-xs font-medium text-slate-600">Asociado a recetas</span>
                @else
                    <details class="shrink-0">
                        <summary class="w-fit cursor-pointer list-none rounded-md px-2.5 py-2.5 text-xs font-semibold text-rose-700 outline-hidden hover:bg-rose-50 focus-visible:ring-2 focus-visible:ring-rose-500">
                            Eliminar<span class="sr-only"> {{ $ingrediente->nombre }}</span>
                        </summary>

                        <form method="POST" action="{{ route('ingredientes.destroy', $ingrediente) }}"
                              class="mt-2 space-y-2 rounded-lg border border-rose-200 bg-rose-50 p-3 sm:max-w-56">
                            @csrf
                            @method('DELETE')

                            <p class="wrap-anywhere text-xs text-rose-900">¿Eliminar «{{ $ingrediente->nombre }}» del catálogo?</p>
                            <button type="submit" class="cursor-pointer rounded-md bg-rose-700 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-rose-800">
                                Confirmar eliminación
                            </button>
                        </form>
                    </details>
                @endif
            </li>
        @endforeach
    </ul>
@endif

<div data-paginacion-ingredientes>
    {{ $ingredientes->links() }}
</div>
