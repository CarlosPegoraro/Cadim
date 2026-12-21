<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Casa em Dia</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <script>
        try { document.documentElement.dataset.theme = localStorage.getItem('theme') === 'dark' ? 'dark' : 'light'; }
        catch { document.documentElement.dataset.theme = 'light'; }
    </script>
    @vite(['resources/css/app.css','resources/js/app.js'])
    @livewireStyles
</head>
<body class="household-shell min-h-screen bg-[#f6f8f6] text-slate-800 antialiased">
<div class="finance-frame min-h-screen lg:flex">
    <aside data-mobile-sidebar id="main-navigation" class="finance-sidebar w-full border-b border-slate-200 px-5 py-4 lg:min-h-screen lg:w-64 lg:border-b-0 lg:border-r lg:px-6">
        <div class="flex flex-wrap items-center justify-between gap-3 lg:flex-col lg:items-start">
            <a href="{{ route('dashboard') }}" wire:navigate class="finance-brand" aria-label="Casa em Dia"><img src="{{ asset('brand-mark.svg') }}" width="36" height="36" alt=""><span>casa em dia</span></a>
            <button type="button" data-theme-toggle aria-label="Ativar modo escuro" aria-pressed="false" class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-600 hover:bg-slate-50">
                <span data-theme-icon aria-hidden="true">☾</span><span data-theme-label>Modo claro</span>
            </button>
        </div>
        <p class="finance-nav-caption">MENU PRINCIPAL</p>
        <nav aria-label="Menu principal" class="finance-nav mt-2 flex gap-2 overflow-x-auto lg:flex-col">
            @foreach([['dashboard','Início'],['transactions','Lançamentos'],['recurring','Recorrentes'],['installments','Parcelamentos'],['accounts','Contas']] as [$route,$label])
                <a href="{{ route($route) }}" wire:navigate aria-current="{{ request()->routeIs($route) ? 'page' : 'false' }}" @class(['finance-nav-link whitespace-nowrap px-3 py-2.5 text-sm font-medium transition', 'is-active' => request()->routeIs($route), 'text-slate-500 hover:bg-slate-50 hover:text-slate-800' => !request()->routeIs($route)])><span class="nav-symbol" aria-hidden="true">{{ ['dashboard'=>'◫','transactions'=>'↗','recurring'=>'↻','installments'=>'▤','accounts'=>'▣'][$route] }}</span>{{ $label }}</a>
            @endforeach
        </nav>
        <div class="finance-sidebar-note mt-8 hidden p-4 text-xs leading-5 lg:block">Um lugar simples para cuidar do dinheiro da casa.</div>
        <div class="mt-5 hidden items-center justify-between text-sm lg:flex"><span class="truncate text-slate-500">{{ auth()->user()->name }}</span><form method="POST" action="{{ route('logout') }}">@csrf<button class="text-slate-400 hover:text-slate-700">Sair</button></form></div>
    </aside>
    <button class="finance-backdrop" data-mobile-menu-close aria-label="Fechar menu" tabindex="-1"></button>
    <div class="finance-workspace min-w-0 flex-1">
        <header class="finance-topbar">
            <div class="flex items-center gap-3"><button type="button" class="finance-menu-button" data-mobile-menu-toggle aria-controls="main-navigation" aria-expanded="false" aria-label="Abrir menu">☰</button><div><strong>{{ ['dashboard'=>'Dashboard','transactions'=>'Lançamentos','recurring'=>'Recorrentes','installments'=>'Parcelamentos','accounts'=>'Contas'][request()->route()->getName()] ?? 'Casa em Dia' }}</strong><p>Seu dinheiro, organizado.</p></div></div>
            <div class="flex items-center gap-3"><span class="finance-avatar" aria-hidden="true">{{ mb_substr(auth()->user()->name, 0, 1) }}</span><span class="finance-user-name text-sm">{{ auth()->user()->name }}</span></div>
        </header>
        <main class="finance-content">{{ $slot }}</main>
    </div>
</div>
@livewireScripts
</body>
</html>
