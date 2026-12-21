@php($estado = \App\Support\ConsentimientoCookies::estado(request()))

@if ($estado === null)
    {{-- data-banner-cookies: app.css reserva su altura mientras se muestra para que no tape el elemento con el foco. --}}
    <section data-banner-cookies class="fixed bottom-4 right-4 z-50 w-[calc(100%-2rem)] max-w-sm rounded-xl border border-slate-200 bg-white p-4 shadow-lg" aria-labelledby="titulo-cookies">
        <h2 id="titulo-cookies" class="font-semibold text-blue-950">Usamos cookies</h2>
        <p class="mt-1 text-sm text-slate-700">
            Usamos cookies técnicas para el inicio de sesión y la seguridad. Si lo aceptas, también podemos usar cookies no esenciales para mejorar el servicio.
        </p>

        <div class="mt-4 flex gap-2">
            <form method="POST" action="{{ route('cookies.consentimiento') }}" class="flex-1">
                @csrf
                <input type="hidden" name="eleccion" value="rechazadas">
                <x-ui.button type="submit" variant="outline" size="sm" class="w-full">Rechazar todas</x-ui.button>
            </form>

            <form method="POST" action="{{ route('cookies.consentimiento') }}" class="flex-1">
                @csrf
                <input type="hidden" name="eleccion" value="aceptadas">
                <x-ui.button type="submit" size="sm" class="w-full">Aceptar todas</x-ui.button>
            </form>
        </div>
    </section>
@endif
