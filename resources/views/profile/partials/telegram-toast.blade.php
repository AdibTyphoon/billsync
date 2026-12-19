@php
    $failed = session()->has('error');
    $message = session($failed ? 'error' : 'success');
@endphp

@if ($message)
    <div x-data="{
            open: false,
            timer: null,
            hovered: false,
            focused: false,
            restart() {
                clearTimeout(this.timer);
                if (this.open && !this.hovered && !this.focused && !document.hidden) {
                    this.timer = setTimeout(() => this.open = false, 6000);
                }
            },
            dismiss() {
                clearTimeout(this.timer);
                this.open = false;
            }
         }"
         x-init="$nextTick(() => { open = true; restart() })"
         @visibilitychange.document="restart()"
         @keydown.escape.window="dismiss()"
         @pageshow.window="if ($event.persisted) dismiss()"
         class="pointer-events-none fixed inset-x-0 top-[calc(env(safe-area-inset-top,0px)+1rem)] z-[10000] flex justify-center px-4">
        <div x-cloak x-show="open"
             @pointerenter="if ($event.pointerType === 'mouse') { hovered = true; restart() }"
             @pointerleave="hovered = false; restart()"
             @focusin="focused = true; restart()"
             @focusout="focused = false; restart()"
             x-transition:enter="motion-safe:transition motion-safe:duration-300 motion-safe:ease-out"
             x-transition:enter-start="opacity-0 motion-safe:-translate-y-3"
             x-transition:enter-end="opacity-100 motion-safe:translate-y-0"
             x-transition:leave="motion-safe:transition motion-safe:duration-200 motion-safe:ease-in"
             x-transition:leave-end="opacity-0 motion-safe:-translate-y-3"
             role="{{ $failed ? 'alert' : 'status' }}" aria-atomic="true"
             class="pointer-events-auto flex w-full max-w-md items-start gap-3 rounded-2xl border bg-white p-3 shadow-xl shadow-slate-900/15 {{ $failed ? 'border-rose-300' : 'border-emerald-300' }}">
            <span class="mt-1 grid h-9 w-9 shrink-0 place-items-center rounded-full {{ $failed ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">
                <svg aria-hidden="true" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="{{ $failed ? 'M12 5v9m0 5h.01' : 'M5 13l4 4L19 7' }}"/>
                </svg>
            </span>
            <div class="min-w-0 flex-1 py-1 text-sm leading-5">
                <p class="font-bold {{ $failed ? 'text-rose-800' : 'text-emerald-800' }}">{{ $failed ? 'Telegram error' : 'Telegram' }}</p>
                <p class="mt-0.5 break-words text-slate-700">{{ $message }}</p>
            </div>
            <button type="button" @click="dismiss()" aria-label="Dismiss Telegram notification"
                    class="grid h-11 w-11 shrink-0 place-items-center rounded-xl text-2xl leading-none text-slate-500 hover:bg-slate-100 hover:text-slate-900 focus-visible:ring-2 focus-visible:ring-indigo-500">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    </div>
@endif
