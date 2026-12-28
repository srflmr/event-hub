<nav {{ $attributes->merge(['class' => 'navbar navbar-expand eh-navbar sticky-top']) }}>
    <div class="container">
        <a class="navbar-brand" href="{{ route('home') }}">
            <i class="bi bi-calendar-event me-1" aria-hidden="true"></i>Event Hub
        </a>
        <form method="GET" action="{{ route('home') }}" class="eh-navbar-search d-none d-lg-flex" role="search">
            <div class="eh-search-field">
                <i class="bi bi-search" aria-hidden="true"></i>
                <label for="navbar-search" class="visually-hidden">Cari kegiatan</label>
                <input id="navbar-search" class="form-control" type="search" name="search" maxlength="100"
                    placeholder="Cari kegiatan" value="{{ request()->routeIs('home') ? request('search') : '' }}">
            </div>
        </form>
        <ul class="navbar-nav ms-auto align-items-center gap-2">
            @guest
                @if (Route::has('login'))
                    <li class="nav-item">
                        <a class="btn btn-outline-primary eh-navbar-btn" href="{{ route('login') }}">Masuk</a>
                    </li>
                @endif
                @if (Route::has('register'))
                    <li class="nav-item">
                        <a class="btn btn-primary eh-navbar-btn" href="{{ route('register') }}">Buat akun</a>
                    </li>
                @endif
            @endguest
            @auth
                <x-notification-bell />
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle d-flex align-items-center gap-2" href="#" role="button"
                        data-bs-toggle="dropdown" aria-expanded="false" aria-label="Menu akun {{ auth()->user()->name }}">
                        <span class="eh-avatar" aria-hidden="true">{{ auth()->user()->initials }}</span>
                        <span class="d-none d-md-inline">{{ auth()->user()->name }}</span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <div class="dropdown-header">
                                <div class="fw-semibold text-body">{{ auth()->user()->name }}</div>
                                <div class="small text-body-secondary">
                                    {{ auth()->user()->participant_type_label ?? auth()->user()->role_label }}
                                </div>
                            </div>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a @class(['dropdown-item', 'active' => request()->routeIs('profile.edit')])
                                @if (request()->routeIs('profile.edit')) aria-current="page" @endif
                                href="{{ route('profile.edit') }}">Profil</a>
                        </li>
                        @can('viewAny', \App\Models\Registration::class)
                            <li>
                                <a @class(['dropdown-item', 'active' => request()->routeIs('my-events.*')])
                                    @if (request()->routeIs('my-events.*')) aria-current="page" @endif
                                    href="{{ route('my-events.index') }}">Kegiatan saya</a>
                            </li>
                        @endcan
                        @can('viewAny', \App\Models\Event::class)
                            <li>
                                <a @class(['dropdown-item', 'active' => request()->routeIs('manage.events.*')])
                                    @if (request()->routeIs('manage.events.*')) aria-current="page" @endif
                                    href="{{ route('manage.events.index') }}">{{ auth()->user()->eventListTitle() }}</a>
                            </li>
                        @endcan
                        @can('viewAny', \App\Models\TeamMember::class)
                            <li>
                                <a @class(['dropdown-item', 'active' => request()->routeIs('team.*')])
                                    @if (request()->routeIs('team.*')) aria-current="page" @endif
                                    href="{{ route('team.index') }}">Anggota tim</a>
                            </li>
                        @endcan
                        @can('viewAny', \App\Models\EventSubmission::class)
                            @php($waitingEvents = \App\Models\Event::awaitingDecision()->count())
                            <li>
                                <a @class(['dropdown-item d-flex align-items-center gap-2', 'active' => request()->routeIs('admin.event-submissions.*')])
                                    @if (request()->routeIs('admin.event-submissions.*')) aria-current="page" @endif
                                    href="{{ route('admin.event-submissions.index') }}">Pengajuan kegiatan
                                    @if ($waitingEvents > 0)
                                        <span class="badge rounded-pill text-bg-primary ms-auto">{{ $waitingEvents }}<span class="visually-hidden"> kegiatan menunggu persetujuan</span></span>
                                    @endif
                                </a>
                            </li>
                        @endcan
                        @can('viewAny', \App\Models\User::class)
                            <li>
                                <a @class(['dropdown-item', 'active' => request()->routeIs('admin.accounts.*')])
                                    @if (request()->routeIs('admin.accounts.*')) aria-current="page" @endif
                                    href="{{ route('admin.accounts.index') }}">Kelola akun</a>
                            </li>
                        @endcan
                        <li>
                            <a @class(['dropdown-item', 'active' => request()->routeIs('api-tokens.*')])
                                @if (request()->routeIs('api-tokens.*')) aria-current="page" @endif
                                href="{{ route('api-tokens.index') }}">Token API</a>
                        </li>
                        @if (Route::has('logout'))
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="dropdown-item">Keluar</button>
                                </form>
                            </li>
                        @endif
                    </ul>
                </li>
            @endauth
        </ul>
    </div>
</nav>
