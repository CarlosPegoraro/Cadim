<main class="auth-wrap">
    <section class="auth-card">
        <div class="auth-form-pane">
            <a wire:navigate href="{{ route('landing') }}" class="auth-logo public-brand"><img src="{{ asset('brand-mark.svg') }}" alt=""><span>casa em dia</span></a>
            <div class="auth-intro"><p class="eyebrow">COMECE AGORA</p><h1>Uma vida financeira<br>mais leve começa aqui.</h1><p>Crie sua conta grátis e dê mais clareza às suas decisões.</p></div>
            <form wire:submit="register" class="auth-form">
                <label class="auth-field">Nome completo<input wire:model="name" type="text" autocomplete="name" placeholder="Como podemos te chamar?"></label>
                <label class="auth-field">E-mail<input wire:model="email" type="email" autocomplete="email" placeholder="voce@exemplo.com"></label>
                <label class="auth-field">Senha<input wire:model="password" type="password" autocomplete="new-password" placeholder="Crie uma senha"></label>
                <label class="auth-field">Confirmar senha<input wire:model="password_confirmation" type="password" autocomplete="new-password" placeholder="Repita sua senha"></label>
                <label class="auth-terms"><input wire:model="terms_accepted" type="checkbox"><span>Li e aceito os <a href="{{ route('terms') }}" target="_blank" rel="noopener">Termos de Uso</a> e estou ciente da <a href="{{ route('terms') }}#privacidade" target="_blank" rel="noopener">Política de Privacidade</a>.</span></label>
                @error('terms_accepted')<p class="form-error">Você precisa aceitar os termos para criar sua conta.</p>@enderror
                @if($errors->any())<p class="text-sm text-rose-600">Revise os campos informados.</p>@endif
                <button class="auth-submit">Criar minha conta <span>→</span></button>
            </form>
            <p class="auth-switch">Já possui uma conta? <a wire:navigate href="{{ route('login') }}">Entrar</a></p>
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
