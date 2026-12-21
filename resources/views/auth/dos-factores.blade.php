@extends('layouts.guest')

@section('title', 'Verificación en dos pasos')

@section('content')
    <div class="flex flex-1 items-center justify-center px-4 py-12">
        <div class="w-full max-w-md">
            <x-ui.card>
                @if ($configurando)
                    <h1 class="text-2xl font-bold text-blue-950">Configura Google Authenticator</h1>
                    <p class="mt-1 text-sm text-slate-500">Es la primera vez que entras con verificación en dos pasos.</p>

                    <ol class="mt-4 list-decimal space-y-2 pl-5 text-sm text-slate-700">
                        <li>Abre Google Authenticator y pulsa el botón <strong>+</strong>.</li>
                        <li>Elige <strong>Introducir una clave de configuración</strong>.</li>
                        <li>Pon como nombre <strong>Desguaces Scrapex</strong> y como clave la siguiente, con el tipo <strong>Basado en tiempo</strong>:</li>
                    </ol>

                    {{-- Texto para lectores de pantalla fuera del párrafo de la clave: así al copiarla solo se copia la clave. --}}
                    <p class="sr-only">Clave de configuración</p>
                    <p class="mt-3 break-all rounded-lg bg-slate-100 px-4 py-3 text-center font-mono text-lg tracking-widest text-blue-950">
                        {{ $claveAgrupada }}
                    </p>

                    <p class="mt-4 text-sm text-slate-500">Después escribe el código de 6 dígitos que aparece en la app para confirmar.</p>
                @else
                    <h1 class="text-2xl font-bold text-blue-950">Introduce tu código</h1>
                    <p class="mt-1 text-sm text-slate-500">Escribe el código de 6 dígitos que aparece ahora en Google Authenticator.</p>
                @endif

                <x-ui.flash />

                <form method="POST" action="{{ route('dos-factores.store') }}" class="mt-6 space-y-4" novalidate>
                    @csrf

                    <x-form.input name="codigo" type="text" label="Código de 6 dígitos" required autofocus autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" />

                    <x-ui.button type="submit" class="w-full" icon="lock">{{ $configurando ? 'Confirmar y entrar' : 'Verificar' }}</x-ui.button>
                </form>
            </x-ui.card>

            <p class="mt-4 text-center text-sm text-slate-600">
                <a href="{{ route('login') }}" class="font-semibold text-blue-700 hover:underline">Volver al inicio de sesión</a>
            </p>
        </div>
    </div>
@endsection
