@extends('layouts.app', ['title' => 'Role Management', 'console' => 'Administrator Console'])

@section('content')
    <section class="page-wide">
        <header class="page-header">
            <div>
                <h1 class="page-title">Role and permission management</h1>
                <p class="page-subtitle">Control what each role can do. Changes take effect immediately for users with the role.</p>
            </div>
        </header>

        @if (session('success'))<p class="notice notice-success">{{ session('success') }}</p>@endif
        @if ($errors->any())<p class="notice notice-error">{{ $errors->first() }}</p>@endif

        <div class="list-stack">
            @foreach ($roles as $role)
                <article class="card card-pad user-management-card">
                    <form method="POST" action="{{ route('admin.roles.update', $role) }}">
                        @csrf @method('PUT')
                        <div class="review-card-head">
                            <div>
                                <h2>{{ $role->label }}</h2>
                                <p>{{ $role->description }}</p>
                            </div>
                            <span class="status-badge">{{ $role->name }}</span>
                        </div>

                        @if ($role->name === 'administrator')
                            <p class="notice notice-info">Administrator always receives every permission and cannot be reduced here.</p>
                        @endif

                        <fieldset class="role-checkboxes" @disabled($role->name === 'administrator')>
                            <legend>Permissions</legend>
                            @foreach ($permissions as $permission)
                                <label class="checkbox-field">
                                    <input type="checkbox" name="permissions[]" value="{{ $permission->id }}" @checked($role->permissions->contains('id', $permission->id))>
                                    <span>{{ $permission->label }}<small>{{ $permission->description }}</small></span>
                                </label>
                            @endforeach
                        </fieldset>
                        <button class="button button-primary" type="submit">Save permissions</button>
                    </form>
                </article>
            @endforeach
        </div>
    </section>
@endsection
