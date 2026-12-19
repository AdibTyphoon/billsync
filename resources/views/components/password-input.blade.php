@props(['id', 'compact' => false])

<div x-data="{ revealed: false }" @pageshow.window="revealed = false" @class(['relative', 'mt-1' => $compact])>
    @if ($compact)
        <x-text-input id="{{ $id }}" type="password" x-bind:type="revealed ? 'text' : 'password'"
                      class="block w-full pr-12" {{ $attributes }} />
    @else
        <input id="{{ $id }}" type="password" x-bind:type="revealed ? 'text' : 'password'"
               {{ $attributes->class('w-full pl-5 pr-12 py-3 rounded-xl border border-gray-200 focus:border-blue-600 focus:ring-4 focus:ring-blue-600/10 transition-all text-sm outline-none shadow-sm placeholder-gray-400') }}>
    @endif

    <button type="button" x-cloak @click="revealed = !revealed" @mousedown.prevent
            aria-controls="{{ $id }}" :aria-label="revealed ? 'Hide password' : 'Show password'"
            :aria-pressed="revealed.toString()"
            class="absolute inset-y-0 right-0 my-auto flex min-h-11 w-12 items-center justify-center rounded-lg text-gray-500 transition-colors hover:text-blue-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-600">
        <svg x-show="!revealed" aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/>
            <circle cx="12" cy="12" r="3"/>
        </svg>
        <svg x-show="revealed" aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M3 3l18 18M9.6 5.3A10 10 0 0 1 12 5c6.5 0 10 7 10 7a19 19 0 0 1-3 4M6 6.8A19 19 0 0 0 2 12s3.5 7 10 7a10 10 0 0 0 5.2-1.5M9.9 9.9a3 3 0 0 0 4.2 4.2"/>
        </svg>
    </button>
</div>
