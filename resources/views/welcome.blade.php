@extends('layouts.guest')

@section('title', 'Inicio')

@section('content')
    {{-- Cabecera: propuesta de valor y flujo de una pieza. --}}
    <section class="relative overflow-hidden bg-gradient-to-br from-blue-950 via-blue-900 to-blue-700 text-white">
        <div class="mx-auto grid max-w-6xl items-center gap-12 px-4 py-16 sm:px-6 sm:py-24 lg:grid-cols-2">
            <div>
                <p class="inline-flex items-center rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs font-semibold uppercase tracking-wider text-blue-100">
                    Gestión de desguaces
                </p>
                <h1 class="mt-5 text-4xl font-bold tracking-tight sm:text-5xl">{{ config('navegacion.marca') }}</h1>
                <p class="mt-5 max-w-xl text-lg text-blue-100">
                    Controla los vehículos que llegan, el catálogo de piezas, los movimientos de inventario y la ubicación física de cada elemento, en el almacén y en el patio.
                </p>

                <div class="mt-8 flex flex-wrap gap-3">
                    @auth
                        <x-ui.button :href="route('dashboard')" variant="secondary" size="lg" icon="home">Ir al dashboard</x-ui.button>
                    @else
                        <x-ui.button :href="route('login')" variant="secondary" size="lg" icon="lock">Entrar</x-ui.button>
                        <x-ui.button :href="route('register')" variant="outline" size="lg" icon="user">Crear cuenta</x-ui.button>
                    @endauth
                </div>
            </div>

            <div class="rounded-2xl border border-white/20 bg-white/10 p-6 shadow-2xl backdrop-blur sm:p-8">
                <h2 class="text-sm font-semibold uppercase tracking-wider text-blue-100">Así recorre una pieza el desguace</h2>
                <ol class="mt-6 space-y-5">
                    <li class="flex gap-4">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-white text-sm font-bold text-blue-950">1</span>
                        <div>
                            <p class="font-semibold">Entrada del vehículo</p>
                            <p class="text-sm text-blue-100">Se registra el coche, su estado y su procedencia.</p>
                        </div>
                    </li>
                    <li class="flex gap-4">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-white text-sm font-bold text-blue-950">2</span>
                        <div>
                            <p class="font-semibold">Desmontaje y catálogo</p>
                            <p class="text-sm text-blue-100">Cada pieza se da de alta con su tipo, categoría y stock.</p>
                        </div>
                    </li>
                    <li class="flex gap-4">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-white text-sm font-bold text-blue-950">3</span>
                        <div>
                            <p class="font-semibold">Ubicación física</p>
                            <p class="text-sm text-blue-100">Se asigna su hueco en el almacén o en el patio.</p>
                        </div>
                    </li>
                    <li class="flex gap-4">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-white text-sm font-bold text-blue-950">4</span>
                        <div>
                            <p class="font-semibold">Movimientos y salida</p>
                            <p class="text-sm text-blue-100">Cada venta o traslado deja registro del inventario.</p>
                        </div>
                    </li>
                </ol>
            </div>
        </div>
    </section>

    {{-- Garantías de seguridad, sin detalles internos de roles. --}}
    <section class="border-b border-slate-200 bg-white">
        <div class="mx-auto grid max-w-6xl gap-6 px-4 py-8 text-sm sm:grid-cols-2 sm:px-6">
            <div class="flex items-center gap-3">
                <x-ui.icon name="lock" class="size-6 shrink-0 text-blue-700" />
                <p><span class="font-semibold text-blue-950">Acceso protegido.</span> Verificación en dos pasos con Google Authenticator.</p>
            </div>
            <div class="flex items-center gap-3">
                <x-ui.icon name="archive" class="size-6 shrink-0 text-blue-700" />
                <p><span class="font-semibold text-blue-950">Datos por desguace.</span> Cada sede gestiona su propio inventario.</p>
            </div>
        </div>
    </section>

    {{-- Funciones principales. --}}
    <section class="mx-auto w-full max-w-6xl px-4 py-16 sm:px-6">
        <div class="max-w-2xl">
            <h2 class="text-2xl font-bold text-blue-950">Todo el desguace en un solo sitio</h2>
            <p class="mt-2 text-slate-600">Los módulos trabajan juntos: lo que entra en un vehículo acaba en el catálogo y en el almacén.</p>
        </div>

        <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <x-ui.card>
                <span class="flex size-12 items-center justify-center rounded-xl bg-blue-50 text-blue-700">
                    <x-ui.icon name="truck" class="size-6" />
                </span>
                <h3 class="mt-4 font-semibold text-blue-950">Vehículos</h3>
                <p class="mt-2 text-sm text-slate-600">Registro de entrada, estado de tratamiento e historial de ubicaciones.</p>
            </x-ui.card>
            <x-ui.card>
                <span class="flex size-12 items-center justify-center rounded-xl bg-blue-50 text-blue-700">
                    <x-ui.icon name="cog" class="size-6" />
                </span>
                <h3 class="mt-4 font-semibold text-blue-950">Piezas</h3>
                <p class="mt-2 text-sm text-slate-600">Catálogo por tipo y categoría, con precio, stock y stock mínimo.</p>
            </x-ui.card>
            <x-ui.card>
                <span class="flex size-12 items-center justify-center rounded-xl bg-blue-50 text-blue-700">
                    <x-ui.icon name="archive" class="size-6" />
                </span>
                <h3 class="mt-4 font-semibold text-blue-950">Almacén</h3>
                <p class="mt-2 text-sm text-slate-600">Estructura interior y exterior de cada desguace, nivel a nivel.</p>
            </x-ui.card>
        </div>
    </section>

    {{-- Llamada final. --}}
    <section class="bg-blue-950 text-white">
        <div class="mx-auto flex max-w-6xl flex-col items-start justify-between gap-6 px-4 py-12 sm:flex-row sm:items-center sm:px-6">
            <div>
                <h2 class="text-2xl font-bold">¿Listo para organizar tu desguace?</h2>
                <p class="mt-2 text-blue-100">Entra con tu cuenta o pide acceso a tu administrador.</p>
            </div>
            <div class="flex flex-wrap gap-3">
                @auth
                    <x-ui.button :href="route('dashboard')" variant="secondary" size="lg" icon="home">Ir al dashboard</x-ui.button>
                @else
                    <x-ui.button :href="route('login')" variant="secondary" size="lg" icon="lock">Entrar</x-ui.button>
                @endauth
            </div>
        </div>
    </section>
@endsection
