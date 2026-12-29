<x-guest-layout>
    <x-slot:title>Forgot password?</x-slot:title>
    <x-slot:description>Enter your email address and we'll send you a link to reset your password.</x-slot:description>

    <x-auth-session-status class="mb-4 rounded-xl border border-green-200 bg-green-50 px-4 py-3" role="status" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" x-data="{ submitting: false }"
          @submit="if (submitting) { $event.preventDefault() } else { submitting = true }"
          @pageshow.window="submitting = false">
        @csrf

        <div class="mb-8">
            <label for="email" class="block text-sm font-semibold text-gray-700 mb-2">Email Address</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus
                   class="w-full px-5 py-3 rounded-xl border border-gray-200 focus:border-blue-600 focus:ring-4 focus:ring-blue-600/10 transition-all text-sm outline-none shadow-sm placeholder-gray-400"
                   placeholder="testing@gmail.com">
            <x-input-error :messages="$errors->get('email')" class="mt-2" role="alert" />
        </div>

        <x-auth-submit pending="Sending...">Send Reset Link</x-auth-submit>
    </form>

    <p class="mt-8 text-center text-sm text-gray-600">
        <a href="{{ route('login') }}" class="font-bold text-blue-600 hover:text-blue-800 transition duration-200">
            Back to Sign In
        </a>
    </p>
</x-guest-layout>
