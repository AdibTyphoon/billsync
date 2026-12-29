<x-guest-layout>
    <x-slot:title>Reset Password</x-slot:title>
    <x-slot:description>Choose a new password for your BillSync account.</x-slot:description>

    <form method="POST" action="{{ route('password.store') }}" x-data="{ submitting: false }"
          @submit="if (submitting) { $event.preventDefault() } else { submitting = true }"
          @pageshow.window="submitting = false">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <div class="mb-4">
            <label for="email" class="block text-sm font-semibold text-gray-700 mb-2">Email Address</label>
            <input id="email" type="email" name="email" value="{{ old('email', $request->email) }}" required autofocus autocomplete="username"
                   class="w-full px-5 py-3 rounded-xl border border-gray-200 focus:border-blue-600 focus:ring-4 focus:ring-blue-600/10 transition-all text-sm outline-none shadow-sm placeholder-gray-400"
                   placeholder="testing@gmail.com">
            <x-input-error :messages="$errors->get('email')" class="mt-2" role="alert" />
        </div>

        <div class="mb-4">
            <label for="password" class="block text-sm font-semibold text-gray-700 mb-2">Password</label>
            <x-password-input id="password" name="password" required autocomplete="new-password" placeholder="••••••••" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" role="alert" />
        </div>

        <div class="mb-8">
            <label for="password_confirmation" class="block text-sm font-semibold text-gray-700 mb-2">Confirm Password</label>
            <x-password-input id="password_confirmation" name="password_confirmation" required autocomplete="new-password" placeholder="••••••••" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" role="alert" />
        </div>

        <x-auth-submit pending="Resetting...">Reset Password</x-auth-submit>
    </form>

    <p class="mt-8 text-center text-sm text-gray-600">
        <a href="{{ route('login') }}" class="font-bold text-blue-600 hover:text-blue-800 transition duration-200">
            Back to Sign In
        </a>
    </p>
</x-guest-layout>
