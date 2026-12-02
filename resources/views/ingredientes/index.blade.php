@extends('layouts.app')

@section('titulo', 'Gestión de ingredientes')

@section('contenido')
<div class="space-y-6">
    <header class="border-b border-slate-200 pb-5">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Gestión de ingredientes</h1>
    </header>

    <section class="space-y-3 rounded-xl border border-slate-200 bg-white p-4 shadow-xs sm:p-5" aria-labelledby="nuevo-ingrediente">
        <h2 id="nuevo-ingrediente" class="text-base font-semibold text-slate-900">Nuevo ingrediente</h2>

        @include('ingredientes.formulario', ['ingrediente' => null, 'formulario' => 'crear_ingrediente'])
    </section>

    <section class="space-y-4" aria-labelledby="catalogo-ingredientes">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <h2 id="catalogo-ingredientes" class="text-base font-semibold text-slate-900">Catálogo</h2>

            <form id="filtros-ingredientes" method="GET" action="{{ route('ingredientes.index') }}"
                  data-login-url="{{ route('login') }}" class="flex flex-wrap items-center gap-2">
                <label for="buscar-ingredientes" class="sr-only">Buscar por nombre</label>
                <input id="buscar-ingredientes" type="search" name="buscar" maxlength="150" value="{{ $buscar }}"
                       class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus-visible:outline-2 focus-visible:outline-amber-600"
                       placeholder="Buscar por nombre">
                <button type="submit" class="cursor-pointer rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100">Buscar</button>

                <a id="limpiar-busqueda-ingredientes" href="{{ route('ingredientes.index') }}" @if ($buscar === '') hidden @endif
                   class="rounded px-1 py-2 text-sm font-semibold text-slate-600 hover:text-slate-900">Limpiar</a>
            </form>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <p id="estado-busqueda-ingredientes" class="text-sm text-slate-600" role="status"></p>
            <button id="reintentar-busqueda-ingredientes" type="button" hidden
                    class="cursor-pointer rounded-md px-2 py-1 text-sm font-semibold text-amber-800 hover:bg-amber-50 disabled:cursor-not-allowed disabled:opacity-50">
                Reintentar
            </button>
        </div>

        <div id="listado-ingredientes" class="space-y-4" aria-busy="false">
            @include('ingredientes.listado')
        </div>
    </section>
</div>
@endsection
