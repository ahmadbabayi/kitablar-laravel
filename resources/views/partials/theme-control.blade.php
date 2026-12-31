{{-- Dark / Light / System control, shared by the public layout and the admin
     layout. The buttons are native and keyboard accessible; the active option
     is marked with aria-pressed and highlighted by CSS before the bundle runs. --}}
<div
    class="inline-flex items-center gap-0.5 rounded-md border border-stone-300 p-0.5 dark:border-stone-700"
    role="group"
    aria-label="Theme"
    data-theme-control
>
    @foreach (['dark' => 'Dark', 'light' => 'Light', 'system' => 'System'] as $value => $label)
        <button
            type="button"
            data-theme-option="{{ $value }}"
            aria-pressed="{{ $value === 'dark' ? 'true' : 'false' }}"
            class="rounded px-2 py-1 text-xs font-medium text-stone-600 hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:text-stone-300 dark:hover:bg-stone-800"
        >
            {{ $label }}
        </button>
    @endforeach
</div>
