@props(['pending'])

<button type="submit" :disabled="submitting" :aria-busy="submitting"
        class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-3.5 px-4 rounded-xl shadow-[0_8px_20px_-6px_rgba(37,99,235,0.5)] transition-all duration-300 transform hover:-translate-y-1 disabled:cursor-wait disabled:opacity-75 disabled:translate-y-0">
    <span x-show="!submitting">{{ $slot }}</span>
    <span x-cloak x-show="submitting" class="inline-flex items-center gap-2 align-middle" role="status">
        <span aria-hidden="true" class="h-4 w-4 rounded-full border-2 border-current border-r-transparent motion-safe:animate-spin"></span>
        {{ $pending }}
    </span>
</button>
