@extends('layouts.user')

@section('page-title', 'Passkeys')

@section('user_content')
    <div class="row mt-2">
        <div class="col-md-12">
            <p class="text-body-secondary">
                Log in with your fingerprint, face or device PIN instead of your password.
                If you use two factor authentication, you will still be asked for a code.
            </p>
            <div class="card shadow-sm">
                <div class="card-body" data-passkey-register>
                    <x-f-base :form="\App\View\Forms\PasskeyForm::class" />
                </div>
            </div>
        </div>
    </div>
    <div class="row mt-4">
        <div class="col-md-12">
            @if ($passkeys->isEmpty())
                <div class="card shadow-sm text-center my-3">
                    <div class="card-body">
                        <span>You have no passkeys yet.</span>
                    </div>
                </div>
            @else
                <table class="table table-carded m-0 p-0">
                    <tbody>
                        @foreach ($passkeys as $passkey)
                            <tr>
                                <td v-pre>{{ $passkey->name }}</td>
                                <td class="d-none d-md-table-cell">
                                    {{ $passkey->last_used_at ? 'Last used '.$passkey->last_used_at->diffForHumans() : 'Not used yet' }}
                                </td>
                                <td class="text-end">
                                    <div class="btn-toolbar justify-content-end">
                                        <x-f-modal
                                            message='<p class="mb-4">Are you sure you want to delete this passkey? You will not be able to log in with it anymore.</p>'
                                            content="Confirm"
                                            method="delete"
                                            :route="['user.security.passkeys.destroy', $passkey->id]"
                                            triggerContent="<span class='fas fa-fw fa-trash'></span>"
                                            triggerClass="btn btn-sm btn-outline-danger"
                                            :options="['class' => 'btn btn-outline-primary float-end']"
                                            :disableOnSubmit=true
                                        ></x-f-modal>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
@stop
