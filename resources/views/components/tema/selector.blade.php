<button type="button" role="switch" data-tema-toggle data-no-loading aria-checked="false"
    {{ $attributes->merge(['class' => 'group inline-flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm font-semibold hover:bg-black/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600']) }}>
    <span data-tema-texto>Tema claro</span>
    <span class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full bg-slate-300 transition-colors group-aria-checked:bg-blue-700" aria-hidden="true">
        <span class="inline-block size-5 translate-x-0.5 rounded-full bg-[#ffffff] shadow transition-transform group-aria-checked:translate-x-5"></span>
    </span>
</button>
