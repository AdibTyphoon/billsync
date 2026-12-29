<x-guest-layout>
    <x-slot:title>Verify Your Email</x-slot:title>
    <x-slot:description>Follow the link in your email to verify your BillSync account. If you can't find it, check your spam folder or request a new link.</x-slot:description>

    @if (session('status') == 'verification-link-sent')
        <x-auth-session-status class="mb-4 rounded-xl border border-green-200 bg-green-50 px-4 py-3" role="status"
                               status="We sent a new verification link to your email address." />
    @endif

    <form method="POST" action="{{ route('verification.send') }}" x-data="{ submitting: false }"
          @submit="if (submitting) { $event.preventDefault() } else { submitting = true }"
          @pageshow.window="submitting = false">
        @csrf

        <x-auth-submit pending="Sending...">Resend Verification Email</x-auth-submit>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-8 text-center">
        @csrf
        <button type="submit" class="min-h-11 px-4 text-sm font-bold text-blue-600 hover:text-blue-800 transition duration-200">
            Log Out
        </button>
    </form>
</x-guest-layout>
