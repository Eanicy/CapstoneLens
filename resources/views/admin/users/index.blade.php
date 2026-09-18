@extends('layouts.app', ['title' => 'User Management', 'console' => 'Administrator Console'])

@section('content')
    <section class="page-wide">
        <header class="page-header"><div><h1 class="page-title">User management</h1><p class="page-subtitle">Assign roles and activate or deactivate account access.</p></div></header>
        @if (session('success'))<p class="notice notice-success">{{ session('success') }}</p>@endif
        <div class="list-stack">
            @foreach ($users as $managedUser)
                <article class="card card-pad user-management-card">
                    <form method="POST" action="{{ route('admin.users.update', $managedUser) }}">
                        @csrf @method('PUT')
                        <div class="review-card-head"><div><h2>{{ $managedUser->name }}</h2><p>{{ $managedUser->email }}</p></div><label class="checkbox-field"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($managedUser->is_active)> Active</label></div>
                        <fieldset class="role-checkboxes"><legend>Roles</legend>
                            @foreach ($roles as $role)
                                <label class="checkbox-field"><input type="checkbox" name="roles[]" value="{{ $role->id }}" @checked($managedUser->roles->contains('id', $role->id))> {{ $role->label }}</label>
                            @endforeach
                        </fieldset>
                        <button class="button button-primary" type="submit">Save access</button>
                    </form>
                </article>
            @endforeach
        </div>
        <div class="pagination-links">{{ $users->links() }}</div>
    </section>
@endsection
