<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title') | Al Mairaaj</title>
    @include('partials.favicon')

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-KK94CHFLLe+nY2dmCWGMq91rCGa5gtU4mk92HdvYe+M/SXH301p5ILy+dN9+nJOZ" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">

    {{-- Page scripts inside @section('content') use jQuery right away, so it loads up here. --}}
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    @stack('styles')
    <link href="{{ asset('css/admin.css') }}?v={{ @filemtime(public_path('css/admin.css')) }}" rel="stylesheet">

    <script>
        // Before first paint, so the sidebar doesn't jump on every page load.
        try {
            if (localStorage.getItem('adminSidebar') === 'collapsed') {
                document.documentElement.classList.add('side-collapsed');
            }
        } catch (e) {}
    </script>
</head>

@php
    $inMeetings = request()->routeIs('admin.meetings.*');
    $inTeachers = $inMeetings || request()->routeIs('admin.teacher.*', 'admin.teachers.*');
    $inApplications = request()->routeIs('admin.teacher.applications', 'admin.teacher.application.*');
    $inBatches = request()->routeIs('admin.live_class_batches.*', 'admin.live_classes.*');
    $inWallets = request()->routeIs('admin.wallet.*', 'admin.top-up.*', 'admin.vouchers.*', 'admin.referrals.*');
    $inEmails = request()->routeIs('admin.emails.*');
    // The board/grade of the batch page being viewed, whether bound as models or slugs.
    $openBoard = data_get(request()->route('board'), 'slug', request()->route('board'));
    $openGrade = data_get(request()->route('grade'), 'slug', request()->route('grade'));
@endphp

<body>
    <aside id="sidebar" aria-label="Admin menu">
        <a class="side-brand" href="{{ route('admin.dashboard') }}">
            <img class="full" src="{{ asset('images/AlMairaaj_logo.png') }}" alt="Al Mairaaj">
            <img class="mark" src="{{ asset('images/book_logo.png') }}" alt="Al Mairaaj">
        </a>

        <nav class="side-nav">
            <ul>
                <li>
                    <a href="{{ route('admin.dashboard') }}" title="Dashboard" class="side-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                        <i class="bi bi-grid-1x2"></i><span>Dashboard</span>
                    </a>
                </li>

                <li class="side-label">People</li>
                <li>
                    <a href="{{ route('admin.student') }}" title="Students" class="side-link {{ request()->routeIs('admin.student') ? 'active' : '' }}">
                        <i class="bi bi-people"></i><span>Students</span>
                    </a>
                </li>
                <li>
                    <button type="button" title="Teachers" class="side-link {{ $inTeachers ? '' : 'collapsed' }}" data-bs-toggle="collapse"
                        data-bs-target="#navTeachers" aria-expanded="{{ $inTeachers ? 'true' : 'false' }}" aria-controls="navTeachers">
                        <i class="bi bi-person-video3"></i><span>Teachers</span>
                        @if ($pendingApplications)
                            <span class="count">{{ $pendingApplications }}</span>
                        @endif
                        <i class="bi bi-chevron-down chevron"></i>
                    </button>
                    <ul id="navTeachers" class="side-sub collapse {{ $inTeachers ? 'show' : '' }}">
                        <li><a href="{{ route('admin.teacher.index') }}" class="side-link {{ $inTeachers && ! $inApplications && ! $inMeetings ? 'active' : '' }}">All teachers</a></li>
                        <li><a href="{{ route('admin.teacher.applications') }}" class="side-link {{ $inApplications ? 'active' : '' }}">Applications</a></li>
                        <li><a href="{{ route('admin.meetings.index') }}" class="side-link {{ $inMeetings ? 'active' : '' }}">Meetings</a></li>
                    </ul>
                </li>

                <li>
                    <button type="button" title="Emails" class="side-link {{ $inEmails ? '' : 'collapsed' }}" data-bs-toggle="collapse"
                        data-bs-target="#navEmails" aria-expanded="{{ $inEmails ? 'true' : 'false' }}" aria-controls="navEmails">
                        <i class="bi bi-envelope"></i><span>Emails</span>
                        <i class="bi bi-chevron-down chevron"></i>
                    </button>
                    <ul id="navEmails" class="side-sub collapse {{ $inEmails ? 'show' : '' }}">
                        @foreach (['students', 'teachers'] as $navAudience)
                            <li><a href="{{ route('admin.emails.create', $navAudience) }}" class="side-link {{ $inEmails && request()->route('audience') === $navAudience ? 'active' : '' }}">Email {{ $navAudience }}</a></li>
                        @endforeach
                    </ul>
                </li>

                <li class="side-label">Teaching</li>
                <li>
                    <button type="button" title="Live class batches" class="side-link {{ $inBatches ? '' : 'collapsed' }}" data-bs-toggle="collapse"
                        data-bs-target="#navBatches" aria-expanded="{{ $inBatches ? 'true' : 'false' }}" aria-controls="navBatches">
                        <i class="bi bi-broadcast"></i><span>Live class batches</span>
                        <i class="bi bi-chevron-down chevron"></i>
                    </button>
                    <ul id="navBatches" class="side-sub collapse {{ $inBatches ? 'show' : '' }}">
                        @foreach ($boards as $navBoard)
                            @php $boardOpen = $inBatches && $openBoard === $navBoard->slug; @endphp
                            <li>
                                <button type="button" class="side-link {{ $boardOpen ? '' : 'collapsed' }}" data-bs-toggle="collapse"
                                    data-bs-target="#navBoard{{ $navBoard->id }}" aria-expanded="{{ $boardOpen ? 'true' : 'false' }}"
                                    aria-controls="navBoard{{ $navBoard->id }}" title="{{ $navBoard->full_name }}">
                                    {{ $navBoard->name }} <i class="bi bi-chevron-down chevron"></i>
                                </button>
                                <ul id="navBoard{{ $navBoard->id }}" class="side-sub collapse {{ $boardOpen ? 'show' : '' }}">
                                    @foreach ($navBoard->grades as $navGrade)
                                        <li>
                                            <a href="{{ route('admin.live_class_batches.index', ['board' => $navBoard->slug, 'grade' => $navGrade->slug]) }}"
                                                class="side-link {{ $boardOpen && $openGrade === $navGrade->slug ? 'active' : '' }}">{{ $navGrade->name }}</a>
                                        </li>
                                    @endforeach
                                </ul>
                            </li>
                        @endforeach
                    </ul>
                </li>
                <li>
                    <a href="{{ route('admin.courses.index') }}" title="Recorded courses" class="side-link {{ request()->routeIs('admin.courses.*') ? 'active' : '' }}">
                        <i class="bi bi-camera-video"></i><span>Recorded courses</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('admin.books.index') }}" title="Books" class="side-link {{ request()->routeIs('admin.books.*') ? 'active' : '' }}">
                        <i class="bi bi-book"></i><span>Books</span>
                    </a>
                </li>

                <li class="side-label">Money</li>
                <li>
                    <button type="button" title="Wallets" class="side-link {{ $inWallets ? '' : 'collapsed' }}" data-bs-toggle="collapse"
                        data-bs-target="#navWallets" aria-expanded="{{ $inWallets ? 'true' : 'false' }}" aria-controls="navWallets">
                        <i class="bi bi-wallet2"></i><span>Wallets</span>
                        @if ($pendingTopups + $pendingReferrals)
                            <span class="count">{{ $pendingTopups + $pendingReferrals }}</span>
                        @endif
                        <i class="bi bi-chevron-down chevron"></i>
                    </button>
                    <ul id="navWallets" class="side-sub collapse {{ $inWallets ? 'show' : '' }}">
                        <li><a href="{{ route('admin.wallet.index') }}" class="side-link {{ request()->routeIs('admin.wallet.*') ? 'active' : '' }}">Student wallets</a></li>
                        <li><a href="{{ route('admin.top-up.requests') }}" class="side-link {{ request()->routeIs('admin.top-up.*') ? 'active' : '' }}">Top-up requests{{ $pendingTopups ? " ({$pendingTopups})" : '' }}</a></li>
                        <li><a href="{{ route('admin.vouchers.index') }}" class="side-link {{ request()->routeIs('admin.vouchers.*') ? 'active' : '' }}">Vouchers</a></li>
                        <li><a href="{{ route('admin.referrals.index') }}" class="side-link {{ request()->routeIs('admin.referrals.*') ? 'active' : '' }}">Referrals{{ $pendingReferrals ? " ({$pendingReferrals})" : '' }}</a></li>
                    </ul>
                </li>
            </ul>
        </nav>

        <div class="side-foot">
            <form method="POST" action="{{ route('admin.logout') }}">
                @csrf
                <button type="submit" title="Log out" class="side-link"><i class="bi bi-box-arrow-left"></i><span>Log out</span></button>
            </form>
        </div>
    </aside>
    <div class="backdrop-side"></div>

    <div class="page">
        <header class="topbar">
            <button class="icon-btn" id="sidebarToggle" type="button" aria-label="Toggle menu" aria-controls="sidebar">
                <i class="bi bi-list"></i>
            </button>
            <p class="topbar-title">@yield('title')</p>
            <div class="admin-name">
                <span class="d-none d-sm-inline">{{ auth()->user()->name }}</span>
                <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
            </div>
        </header>

        <main class="main">
            @yield('content')
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-ENjdO4Dr2bkBIFxQpeoTz1HIcje39Wm4jDKdf19U8gI4ddQ3GYNS7NTKfAdVQSZe"
        crossorigin="anonymous"></script>
    <script src="{{ asset('js/admin.js') }}?v={{ @filemtime(public_path('js/admin.js')) }}"></script>
    @stack('scripts')
</body>

</html>
