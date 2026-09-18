<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title ?? 'CapstoneLens' }} - CapstoneLens</title>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Material+Symbols+Outlined:wght@300..600&display=swap" rel="stylesheet">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        @php
            $navItems = [
                ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'dashboard'],
                ['label' => 'Submit Idea', 'icon' => 'description', 'route' => 'submit-idea'],
                ['label' => 'AI Assessment', 'icon' => 'psychology', 'route' => 'assessment-result'],
                ['label' => 'Similarity Result', 'icon' => 'plagiarism', 'route' => 'similarity-result'],
                ['label' => 'Manuscript Repository', 'icon' => 'article', 'route' => 'repository.index'],
                ['label' => 'Profile', 'icon' => 'person', 'route' => 'profile'],
            ];

            if (auth()->user()?->hasPermission('proposal.view-assigned')) {
                $navItems[] = ['label' => 'Review Queue', 'icon' => 'fact_check', 'route' => 'faculty.reviews.index'];
            }

            if (auth()->user()?->hasPermission('reviewer.assign')) {
                $navItems[] = ['label' => 'Reviewer Assignments', 'icon' => 'group_add', 'route' => 'admin.reviewer-assignments.index'];
            }

            if (auth()->user()?->hasPermission('manuscript.finalize')) {
                $navItems[] = ['label' => 'Final Manuscripts', 'icon' => 'upload_file', 'route' => 'repository.intake.index'];
            }

            if (auth()->user()?->hasPermission('user.manage')) {
                $navItems[] = ['label' => 'User Management', 'icon' => 'manage_accounts', 'route' => 'admin.users.index'];
            }

            if (auth()->user()?->hasPermission('role.manage')) {
                $navItems[] = ['label' => 'Roles & Permissions', 'icon' => 'admin_panel_settings', 'route' => 'admin.roles.index'];
            }

            if (auth()->user()?->hasPermission('audit.view')) {
                $navItems[] = ['label' => 'Audit Log', 'icon' => 'history', 'route' => 'admin.audit-logs.index'];
            }
        @endphp

        <div class="app-shell">
            <aside class="sidebar">
                <div class="brand">
                    <div class="brand-mark">
                        <span class="material-symbols-outlined">school</span>
                    </div>
                    <div>
                        <strong>CapstoneLens</strong>
                        <span>{{ $console ?? 'Student Portal' }}</span>
                    </div>
                </div>

                <nav class="side-nav" aria-label="Primary navigation">
                    @foreach ($navItems as $item)
                        <a
                            @class(['nav-link', 'active' => request()->routeIs($item['route']) || ($item['route'] === 'repository.index' && request()->routeIs('repository.*') && ! request()->routeIs('repository.intake.*')) || ($item['route'] === 'repository.intake.index' && request()->routeIs('repository.intake.*')) || ($item['route'] === 'faculty.reviews.index' && request()->routeIs('faculty.reviews.*')) || ($item['route'] === 'admin.reviewer-assignments.index' && request()->routeIs('admin.reviewer-assignments.*')) || ($item['route'] === 'admin.audit-logs.index' && request()->routeIs('admin.audit-logs.*')) || ($item['route'] === 'admin.roles.index' && request()->routeIs('admin.roles.*'))])
                            href="{{ route($item['route']) }}"
                        >
                            <span class="material-symbols-outlined">{{ $item['icon'] }}</span>
                            {{ $item['label'] }}
                        </a>
                    @endforeach
                </nav>

                <div class="sidebar-account">
                    @auth
                        <p>{{ auth()->user()->name }}</p>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="nav-link nav-button" type="submit">
                                <span class="material-symbols-outlined">logout</span>
                                Sign out
                            </button>
                        </form>
                    @else
                        <a class="nav-link" href="{{ route('login') }}">
                            <span class="material-symbols-outlined">login</span>
                            Sign in
                        </a>
                    @endauth
                </div>
            </aside>

            <header class="mobile-header">
                <strong>CapstoneLens</strong>
                <span class="material-symbols-outlined">menu</span>
            </header>

            <main class="main-stage">
                @yield('content')
            </main>
        </div>
    </body>
</html>
