<main class="auth-wrap">
    <section class="auth-card">
        <div class="auth-form-pane">
            <a wire:navigate href="{{ route('landing') }}" class="auth-logo public-brand"><img src="{{ asset('brand-mark.svg') }}" alt=""><span>casa em dia</span></a>
            <div class="auth-intro"><p class="eyebrow">BEM-VINDO DE VOLTA</p><h1>Suas finanças,<br>claras e sob controle.</h1><p>Acesse sua conta para acompanhar cada passo do seu dinheiro.</p></div>
            <form wire:submit="login" class="auth-form">
                <label class="auth-field">E-mail<input wire:model.live="email" type="email" name="email" autocomplete="email" autofocus placeholder="voce@exemplo.com" @error('email') aria-invalid="true" @enderror></label>
                <label class="auth-field">Senha<input wire:model.live="password" type="password" name="password" autocomplete="current-password" placeholder="Digite sua senha" @error('password') aria-invalid="true" @enderror></label>
                @error('email')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                @error('password')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                <div class="auth-options"><label><input wire:model="remember" type="checkbox"> <span>Manter conectado</span></label><button type="button">Esqueci minha senha</button></div>
                <button class="auth-submit">Entrar na minha conta <span>→</span></button>
            </form>
            <p class="auth-switch">Ainda não tem conta? <a wire:navigate href="{{ route('register') }}">Criar minha conta</a></p>
        </div>
        <div class="auth-art-pane">
            <div class="auth-art-copy"><span>✦ FINANÇAS DA CASA</span><p>Mais clareza hoje.<br><b>Mais tranquilidade amanhã.</b></p></div>
            <div class="auth-preview" aria-label="Exemplo ilustrativo do painel financeiro">
                <div class="flex items-center justify-between"><span class="public-kicker">SEU MÊS, EM DIA</span><span class="preview-dot"></span></div>
                <p class="mt-6 text-sm">Saldo previsto</p><strong class="preview-balance">R$ 3.555,30</strong>
                <div class="preview-metrics"><div><small>Receitas</small><b>R$ 6.750,00</b></div><div><small>Despesas</small><b>R$ 3.194,70</b></div></div>
                <div class="preview-bars" aria-hidden="true"><i style="height:45%"></i><i style="height:70%"></i><i style="height:55%"></i><i style="height:85%"></i><i style="height:65%"></i><i style="height:100%"></i><i style="height:75%"></i></div>
                <p class="preview-caption">Uma visão simples de tudo que entra e sai. Valores ilustrativos.</p>
            </div>
            <p class="auth-art-footer">Contas, recorrências e parcelas. Tudo no mesmo lugar.</p>
        </div>
    </section>
</main>
