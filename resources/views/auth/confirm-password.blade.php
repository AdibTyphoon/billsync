<x-guest-layout>
    <x-slot:title>Confirm Password</x-slot:title>
    <x-slot:description>For your security, enter your current password to continue.</x-slot:description>

    <form method="POST" action="{{ route('password.confirm') }}" x-data="{ submitting: false }"
          @submit="if (submitting) { $event.preventDefault() } else { submitting = true }"
          @pageshow.window="submitting = false">
        @csrf

        <div class="mb-8">
            <label for="password" class="block text-sm font-semibold text-gray-700 mb-2">Password</label>
            <x-password-input id="password" name="password" required autocomplete="current-password" placeholder="••••••••" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" role="alert" />
        </div>

        <x-auth-submit pending="Confirming...">Confirm Password</x-auth-submit>
    </form>
</x-guest-layout>
