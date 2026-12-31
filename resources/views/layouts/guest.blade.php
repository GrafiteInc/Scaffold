@extends('layouts.main')

@section('app-content')
    <x-guest-navbar></x-guest-navbar>

    <div class="mt-4">
        @yield('content')
    </div>
@stop

@if (config('services.turnstile.enabled'))
    @push('javascript')
        {{-- defer, not async: it must run after app.js, because mounting Vue replaces everything in #app. --}}
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" defer></script>
    @endpush
@endif
