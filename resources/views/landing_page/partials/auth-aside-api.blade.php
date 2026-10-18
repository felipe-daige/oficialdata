<aside class="api-login__aside hidden lg:flex" aria-labelledby="api-login-titulo">
    <div class="api-login__aside-inner">
        <x-brand-lockup :href="\App\Support\Marca::urlApi('/docs')" size="lg" tagline="API · Desenvolvedores" />

        <div class="api-login__visual" aria-hidden="true">
            <div class="api-login__terminal">
                <div class="api-login__terminal-bar"><span><i></i><i></i><i></i></span><x-icone-api /></div>
                <div class="api-login__terminal-body">
                    <span class="api-login__terminal-prompt">&gt;_</span>
                    <span class="api-login__code-line"></span>
                    <span class="api-login__code-line api-login__code-line--short"></span>
                    <div class="api-login__code-result"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6" /></svg><span>Conectado à sua operação</span></div>
                </div>
            </div>
            <div class="api-login__connection"><span></span><x-icone-api /><span></span></div>
            <div class="api-login__endpoints">
                <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="8" r="4"/><path d="m11 11 9 9m-4-4 3-3m-6 0 3-3"/></svg>Tokens</span>
                <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16m-4-4 4 4-4 4M20 17H4m4-4-4 4 4 4"/></svg>Chamadas</span>
                <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19h16M6 15V9m6 6V5m6 10v-4"/></svg>Consumo</span>
            </div>
        </div>

        <h2 id="api-login-titulo">Suas integrações.<br><span>Um só ponto de conexão.</span></h2>
        <p>Gerencie seus tokens, acompanhe as chamadas e confira saldo e consumo. Seu sistema conectado às fontes da OficialData, com tudo organizado em um só painel.</p>
        <div class="api-login__seal"><x-icone-api /><span>A mesma conta. Um espaço para suas integrações.</span></div>
    </div>
</aside>
