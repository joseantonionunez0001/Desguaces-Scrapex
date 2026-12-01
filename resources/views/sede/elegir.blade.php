@extends('layouts.guest')

@section('title', 'Elige desguace')

@section('content')
    <div class="flex flex-1 items-center justify-center px-4 py-12">
        <div class="w-full max-w-md">
            <x-ui.card>
                <h1 class="text-2xl font-bold text-blue-950">Elige desguace</h1>
                <p class="mt-1 text-sm text-slate-500">Selecciona el desguace con el que quieres trabajar. Podrás cambiarlo desde el menú.</p>

                <x-ui.flash />

                <ul class="mt-6 space-y-2">
                    @foreach ($sedes as $sede)
                        <li>
                            <form method="POST" action="{{ route('sede.seleccionar') }}">
                                @csrf
                                <input type="hidden" name="id_desguace" value="{{ $sede->id_desguace }}">
                                <button type="submit" class="w-full rounded-lg border border-slate-200 px-4 py-3 text-left hover:bg-slate-50">
                                    <span class="block text-sm font-semibold text-slate-800">{{ $sede->nombre }}</span>
                                    <span class="block text-xs text-slate-500">{{ $sede->direccion }}</span>
                                </button>
                            </form>
                        </li>
                    @endforeach
                </ul>

                <form method="POST" action="{{ route('logout') }}" class="mt-4">
                    @csrf
                    <x-ui.button type="submit" variant="outline" size="sm" icon="logout" data-no-loading>Cerrar sesión</x-ui.button>
                </form>
            </x-ui.card>
        </div>
    </div>
@endsection
