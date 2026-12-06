@php
    $label = $label ?? 'No cover available';
@endphp

<div class="flex h-full w-full items-center justify-center bg-stone-200 text-stone-500 dark:bg-stone-800 dark:text-stone-400">
    <svg class="h-12 w-12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.75c-1.6-1.05-3.6-1.5-6-1.5v13.5c2.4 0 4.4.45 6 1.5m0-13.5c1.6-1.05 3.6-1.5 6-1.5v13.5c-2.4 0-4.4.45-6 1.5m0-13.5v13.5" />
    </svg>
    <span class="sr-only">{{ $label }}</span>
</div>
