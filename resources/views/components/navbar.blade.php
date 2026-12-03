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
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a @class(['nav-link', 'active' => request()->routeIs('home')])
                        @if (request()->routeIs('home')) aria-current="page" @endif
                        href="{{ route('home') }}">Beranda</a>
                </li>
            </ul>
            <ul class="navbar-nav align-items-lg-center gap-lg-2">
                @guest
                    @if (Route::has('login'))
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('login') }}">Masuk</a>
                        </li>
                    @endif
                    @if (Route::has('register'))
                        <li class="nav-item">
                            <a class="btn btn-primary btn-sm" href="{{ route('register') }}">Daftar</a>
                        </li>
                    @endif
                @endguest
                @auth
                    <li class="nav-item">
                        <a @class(['nav-link', 'active' => request()->routeIs('profile.edit')])
                            @if (request()->routeIs('profile.edit')) aria-current="page" @endif
                            href="{{ route('profile.edit') }}">
                            <i class="bi bi-person-circle me-1" aria-hidden="true"></i>{{ auth()->user()->name }}
                        </a>
                    </li>
                    @if (Route::has('logout'))
                        <li class="nav-item">
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="btn btn-outline-secondary btn-sm">Keluar</button>
                            </form>
                        </li>
                    @endif
                @endauth
            </ul>
        </div>
    </div>
</nav>
