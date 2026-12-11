<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="description" content="Casa em Dia: organize receitas, despesas, contas e parcelas em uma visão simples das finanças da casa.">
    <title>Casa em Dia — Seu mês, sem complicação</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <script>
        try { document.documentElement.dataset.theme = localStorage.getItem('theme') === 'dark' ? 'dark' : 'light'; }
        catch { document.documentElement.dataset.theme = 'light'; }
    </script>
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="public-home public-theme">
    <header class="public-header"><div class="public-container public-nav"><a href="{{ route('landing') }}" class="public-brand"><img src="{{ asset('brand-mark.svg') }}" alt=""><span>casa em dia</span></a><nav aria-label="Acesso à conta"><button type="button" data-theme-toggle aria-label="Ativar modo escuro" aria-pressed="false"><span data-theme-icon aria-hidden="true">☾</span><span data-theme-label class="sr-only">Modo claro</span></button>@auth<a href="{{ route('dashboard') }}" class="public-button">Meu dashboard ↗</a>@else<a href="{{ route('login') }}">Entrar</a><a href="{{ route('register') }}" class="public-button">Criar conta ↗</a>@endauth</nav></div></header>
    <main>
        <section class="public-container public-hero"><div><p class="public-kicker">FINANÇAS DA CASA, SEM COMPLICAÇÃO</p><h1>Seu dinheiro no lugar.<br><em>Sua cabeça também.</em></h1><p class="public-description">Receitas, despesas e contas organizadas em uma visão clara. Mais controle sobre o seu mês, mais espaço para viver.</p><div class="public-hero-actions"><a href="{{ route('register') }}" class="public-button">Organizar meu dinheiro ↗</a><a href="#como-funciona">Conhecer o Casa em Dia ↓</a></div><p class="public-footnote">Sua rotina financeira merece ser mais simples.</p></div><div class="public-demo"><div class="public-demo-heading"><img src="{{ asset('brand-mark.svg') }}" alt="" width="32" height="32"><span>Seu mês, sem complicação</span><small>EXEMPLO</small></div><div class="public-demo-balance"><p>Saldo previsto do mês</p><strong>R$ 3.555,30</strong><small>Uma visão clara para planejar seus próximos passos.</small></div><div class="public-demo-totals"><div><span>↙ Receitas</span><strong>R$ 6.750,00</strong></div><div><span>↗ Despesas</span><strong>R$ 3.194,70</strong></div></div><div class="public-demo-chart"><p>Distribuição de gastos</p><div class="preview-bars" aria-hidden="true"><i style="height:90%"></i><i style="height:60%"></i><i style="height:38%"></i><i style="height:72%"></i><i style="height:48%"></i><i style="height:30%"></i></div></div><p class="public-footnote">Dados ilustrativos do dashboard.</p></div></section>
        <section id="como-funciona" class="public-container public-features"><p class="public-kicker">TUDO CONECTADO</p><h2>Menos contas na cabeça.<br>Mais clareza na tela.</h2><div class="public-feature-grid">@foreach([['◫','Seu mês em uma visão','Acompanhe receitas, despesas e saldo previsto, com gráficos para entender seus gastos.'],['↻','Uma rotina organizada','Cadastre contas recorrentes e compras parceladas para acompanhar os próximos pagamentos.'],['✓','Suas contas, em dia','Defina fechamento e vencimento das contas e acompanhe cada compra na sua fatura.']] as [$icon,$title,$description])<article><span class="public-feature-icon" aria-hidden="true">{{ $icon }}</span><h3>{{ $title }}</h3><p>{{ $description }}</p></article>@endforeach</div></section>
        <section class="public-container"><div class="public-cta"><div><p class="public-kicker">COMECE PELO SEU PRÓXIMO MÊS</p><h2>Um lugar para cuidar<br>do dinheiro da casa.</h2></div><a href="{{ route('register') }}" class="public-button">Criar minha conta ↗</a></div></section>
    </main>
    <footer class="public-container public-footer"><a href="{{ route('landing') }}" class="public-brand"><img src="{{ asset('brand-mark.svg') }}" alt="" width="32" height="32"><span>casa em dia</span></a><p>Seu dinheiro, organizado.</p><a href="{{ route('terms') }}">Termos e privacidade</a></footer>
</body>
</html>
