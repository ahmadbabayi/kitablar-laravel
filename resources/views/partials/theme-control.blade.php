{{-- Dark / Light / System control, shared by the public layout and the admin
     layout. The buttons are native and keyboard accessible; the active option
     is marked with aria-pressed and highlighted by CSS before the bundle runs.
     On small screens the text labels are hidden and compact icons are shown so
     the header stays narrow; the desktop labels and behavior are unchanged. --}}
@php
    $themeIcons = [
        'dark' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 9.79 9.79Z"/></svg>',
        'light' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>',
        'system' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4" aria-hidden="true"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/></svg>',
    ];
@endphp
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
            <span class="sr-only sm:not-sr-only">{{ $label }}</span>
            <span class="sm:hidden">{!! $themeIcons[$value] !!}</span>
        </button>
    @endforeach
</div>
