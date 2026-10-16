<header class="portal-page-head"><div><span class="portal-eyebrow">Seu espaço de integração</span><h1>Visão geral</h1><p>Conecte seu sistema às fontes oficiais.</p></div><a class="portal-btn portal-btn--primary" href="{{ \App\Support\Api\PortalApi::url('/tokens') }}">Gerenciar tokens <span aria-hidden="true">→</span></a></header>
@if(! \App\Support\AcessoApi::liberado($portalContexto->account()))
    @include('api_portal.bloqueio')
@endif
<section class="portal-stats" aria-label="Resumo da conta e da API">
    <article class="portal-card"><span>Saldo disponível</span><strong>@brl($saldoApi)</strong><p>Compartilhado com a plataforma</p>@if($portalContexto->isOwner())<a href="{{ \App\Support\Api\PortalApi::url('/saldo') }}">Ver extrato →</a>@endif</article>
    <article class="portal-card"><span>Cota de consultas</span><strong>{{ $cotaApi['consultas']['limite'] === null ? 'Sem cota' : max(0, $cotaApi['consultas']['limite'] - $cotaApi['consultas']['usado']) }}@if($cotaApi['consultas']['limite'] !== null)<small> / {{ $cotaApi['consultas']['limite'] }}</small>@endif</strong><p>{{ $cotaApi['consultas']['limite'] === null ? 'Pedidos seguem a tabela da conta' : 'Restantes · API e plataforma' }}</p>@if($cotaApi['consultas']['limite'] !== null && $cotaApi['renova_em'])<span class="portal-note">Renova em {{ $cotaApi['renova_em']->format('d/m/Y') }}</span>@endif</article>
    <article class="portal-card"><span>Chamadas (pedidos)</span><strong>{{ $consumoApi['consultas'] }}</strong><p>Últimos 30 dias · somente API</p><a href="{{ \App\Support\Api\PortalApi::url('/chamadas') }}">Ver chamadas →</a></article>
    <article class="portal-card"><span>Gasto via API</span><strong>@brl($consumoApi['gasto_liquido'])</strong><p>Últimos 30 dias · após estornos</p><span class="portal-note">Estornado: @brl($consumoApi['estornado'])</span></article>
</section>
<p class="portal-note">Chamadas são consultas aceitas com protocolo. Orçamento, acompanhamento, download e repetição do mesmo pedido não contam como novas chamadas.</p>
<section class="portal-card portal-onboarding"><div class="portal-section-head"><div><span class="portal-eyebrow">Comece por aqui</span><h2>Sua integração em três passos</h2></div><a href="{{ \App\Support\Marca::urlApi('/guia') }}" target="_blank" rel="noopener">Guia de integração ↗</a></div>
    <ol class="portal-steps">
        <li><span>1</span><div><h3>Crie seu token</h3><p>Uma credencial para todas as APIs abertas. Guarde-a no backend do seu sistema.</p><a href="{{ \App\Support\Api\PortalApi::url('/tokens') }}">Gerenciar tokens →</a></div></li>
        <li><span>2</span><div><h3>Escolha a API</h3><p>Confira os parâmetros, a disponibilidade e os preços da sua conta.</p><a href="{{ \App\Support\Api\PortalApi::url('/catalogo') }}">APIs e preços →</a></div></li>
        <li><span>3</span><div><h3>Conecte seu sistema</h3><p>Valide o token e siga os exemplos automáticos da documentação.</p><a href="{{ \App\Support\Marca::urlApi('/docs') }}" target="_blank" rel="noopener">Abrir documentação ↗</a></div></li>
    </ol>
</section>
<section class="portal-card"><div class="portal-section-head"><div><h2>Teste a conexão</h2><p>Valida o token sem executar uma consulta paga.</p></div><button type="button" class="portal-btn" data-portal-copy="portal-curl">Copiar curl</button></div><pre class="portal-code" id="portal-curl">curl '{{ \App\Support\Api\PortalApi::url('/v1/token') }}' \
  -H 'Authorization: Bearer SEU_TOKEN' \
  -H 'Accept: application/json'</pre><p class="portal-note">Troque SEU_TOKEN pela sua credencial. Execute no servidor; o token não deve ficar no navegador.</p></section>
