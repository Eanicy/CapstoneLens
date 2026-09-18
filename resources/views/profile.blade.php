@extends('layouts.app', ['title' => 'Profile', 'console' => 'Account Settings'])

@section('content')
    <section class="page profile-grid">
        <header class="page-header"><div><h1 class="page-title">Account settings</h1><p class="page-subtitle">Manage your profile details, password, and active roles.</p></div></header>
        @if (session('success'))<p class="notice notice-success">{{ session('success') }}</p>@endif
        <div class="profile-settings-grid">
            <article class="card card-pad"><h2 class="section-title">Profile details</h2><form class="review-form" method="POST" action="{{ route('profile.update') }}">@csrf @method('PUT')
                <label><span>Full name</span><input name="name" value="{{ old('name', $user->name) }}" required>@error('name')<small class="field-error">{{ $message }}</small>@enderror</label>
                <label><span>Email address</span><input name="email" type="email" value="{{ old('email', $user->email) }}" required>@error('email')<small class="field-error">{{ $message }}</small>@enderror</label>
                <button class="button button-primary" type="submit">Save profile</button>
            </form></article>
            <article class="card card-pad"><h2 class="section-title">Password</h2><form class="review-form" method="POST" action="{{ route('profile.password.update') }}">@csrf @method('PUT')
                <label><span>Current password</span><input type="password" name="current_password" autocomplete="current-password" required>@error('current_password')<small class="field-error">{{ $message }}</small>@enderror</label>
                <label><span>New password</span><input type="password" name="password" autocomplete="new-password" required>@error('password')<small class="field-error">{{ $message }}</small>@enderror</label>
                <label><span>Confirm new password</span><input type="password" name="password_confirmation" autocomplete="new-password" required></label>
                <button class="button button-primary" type="submit">Update password</button>
            </form></article>
        </div>
        <article class="card card-pad dashboard-section"><h2 class="section-title">Account access</h2><p class="role-summary">{{ $user->roles->pluck('label')->implode(' · ') ?: 'No role assigned' }}</p><p class="meta-label">Status: {{ $user->is_active ? 'Active' : 'Inactive' }}</p></article>
    </section>
@endsection
