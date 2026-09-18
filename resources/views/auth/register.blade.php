@extends('layouts.auth', ['title' => 'Create account'])

@section('content')
    <header class="auth-heading">
        <h1 id="auth-title">Create your student account</h1>
        <p>Faculty and administrator accounts are provisioned by an administrator.</p>
    </header>

    <form class="auth-form" method="POST" action="{{ route('register.store') }}">
        @csrf

        <label>
            <span>Full name</span>
            <input name="name" type="text" value="{{ old('name') }}" autocomplete="name" required autofocus>
            @error('name')<small class="field-error">{{ $message }}</small>@enderror
        </label>

        <label>
            <span>Email address</span>
            <input name="email" type="email" value="{{ old('email') }}" autocomplete="email" required>
            @error('email')<small class="field-error">{{ $message }}</small>@enderror
        </label>

        <label>
            <span>Password</span>
            <input name="password" type="password" autocomplete="new-password" required>
            @error('password')<small class="field-error">{{ $message }}</small>@enderror
        </label>

        <label>
            <span>Confirm password</span>
            <input name="password_confirmation" type="password" autocomplete="new-password" required>
        </label>

        <button class="button button-primary auth-submit" type="submit">Create account <span class="material-symbols-outlined">arrow_forward</span></button>
    </form>

    <p class="auth-switch">Already have an account? <a href="{{ route('login') }}">Sign in</a></p>
@endsection
