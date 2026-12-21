{{--
    Interruptor de tema (lo gestiona resources/js/app.js). aria-checked="true" significa tema oscuro activo,
    así que el nombre accesible es fijo ("Tema oscuro") y el estado lo da aria-checked. El texto visible
    indica el tema actual. El contorno de foco usa el color del texto para contrastar en cualquier cabecera.
--}}
<button type="button" role="switch" data-tema-toggle data-no-loading aria-checked="false"
    {{ $attributes->merge(['aria-label' => 'Tema oscuro', 'class' => 'group inline-flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm font-semibold hover:bg-black/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current']) }}>
    <span data-tema-texto>Tema claro</span>
    <span class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full bg-slate-300 transition-colors group-aria-checked:bg-blue-700" aria-hidden="true">
        <span class="inline-block size-5 translate-x-0.5 rounded-full bg-[#ffffff] shadow transition-transform group-aria-checked:translate-x-5"></span>
    </span>
</button>
