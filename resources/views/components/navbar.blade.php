<nav {{ $attributes->merge(['class' => 'navbar navbar-expand-lg bg-body-tertiary border-bottom sticky-top']) }}>
    <div class="container">
        <a class="navbar-brand fw-semibold" href="{{ route('home') }}">
            <i class="bi bi-calendar-event me-1" aria-hidden="true"></i>Event Hub
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar"
            aria-controls="mainNavbar" aria-expanded="false" aria-label="Buka menu navigasi">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNavbar">
            <ul class="navbar-nav ms-auto align-items-lg-center gap-2">
                @guest
                    @if (Route::has('login'))
                        <li class="nav-item">
                            <a class="btn btn-outline-secondary btn-sm" href="{{ route('login') }}">Masuk</a>
                        </li>
                    @endif
                    @if (Route::has('register'))
                        <li class="nav-item">
                            <a class="btn btn-primary btn-sm" href="{{ route('register') }}">Daftar</a>
                        </li>
                    @endif
                @endguest
                @auth
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown"
                            aria-expanded="false">
                            <i class="bi bi-person-circle me-1" aria-hidden="true"></i>{{ auth()->user()->name }}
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
    </div>
</nav>
