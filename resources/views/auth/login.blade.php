@extends('layouts.auth', ['title' => 'Sign in'])

@section('content')
    <header class="auth-heading">
        <h1 id="auth-title">Welcome back</h1>
        <p>Sign in to continue to your CapstoneLens workspace.</p>
    </header>

    <form class="auth-form" method="POST" action="{{ route('login.store') }}">
        @csrf

        <label>
            <span>Email address</span>
            <input name="email" type="email" value="{{ old('email') }}" autocomplete="email" required autofocus>
            @error('email')<small class="field-error">{{ $message }}</small>@enderror
        </label>

        <label>
            <span>Password</span>
            <input name="password" type="password" autocomplete="current-password" required>
            @error('password')<small class="field-error">{{ $message }}</small>@enderror
        </label>

        <label class="checkbox-field">
            <input name="remember" type="checkbox" value="1">
            <span>Keep me signed in</span>
        </label>

        <button class="button button-primary auth-submit" type="submit">Sign in <span class="material-symbols-outlined">arrow_forward</span></button>
    </form>

    <p class="auth-switch">New student? <a href="{{ route('register') }}">Create an account</a></p>
@endsection
