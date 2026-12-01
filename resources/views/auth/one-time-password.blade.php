@extends('layouts.app')

@section('page-title', 'Confirm It\'s You')

@section('content')
    <div class="container">
        <div class="row d-flex justify-content-center">
            <div class="col-md-8 bmx-mt-8">
                <div class="card shadow border-0">
                    <div class="card-header text-center">{{ __('Confirm It\'s You') }}</div>

                    <div class="card-body">
                        <p class="mb-4 text-center">
                            @if ($sent)
                                {{ __('We emailed a code to :email. Enter it to :action.', ['email' => auth()->user()->email, 'action' => $purpose->label()]) }}
                            @else
                                {{ __('A code was requested recently. You can request a new one in :seconds seconds.', ['seconds' => $wait]) }}
                            @endif
                        </p>

                        <form method="POST" action="{{ route('otp.verify', $purpose) }}">
                            @csrf

                            <div class="form-group row">
                                <label for="one_time_password" class="col-md-4 col-form-label text-md-end">{{ __('Code') }}</label>

                                <div class="col-md-6">
                                    <input id="one_time_password" type="text" inputmode="numeric" autocomplete="one-time-code"
                                        maxlength="{{ config('otp.length', 6) }}"
                                        class="form-control @error('one_time_password') is-invalid @enderror"
                                        name="one_time_password" required autofocus>

                                    @error('one_time_password')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <div class="form-group row mb-0">
                                <div class="col-md-8 offset-md-4 mt-3">
                                    <button type="submit" class="btn btn-primary">{{ __('Confirm') }}</button>
                                </div>
                            </div>
                        </form>

                        <form method="POST" action="{{ route('otp.resend', $purpose) }}" class="text-center mt-4">
                            @csrf
                            <button type="submit" class="btn btn-link">{{ __('Send me a new code') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
