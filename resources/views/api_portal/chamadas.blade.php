<header class="portal-page-head"><div><span class="portal-eyebrow">Sua integração</span><h1>Chamadas</h1><p>Pedidos aceitos pela API, com valor líquido após estornos.</p></div><span class="portal-note">{{ $chamadas->total() }} pedidos</span></header>
<form class="portal-card portal-filters" method="GET" action="{{ \App\Support\Api\PortalApi::url('/chamadas') }}">
    <label>API<select name="api"><option value="">Todas as APIs</option>@foreach($specs as $slug => $spec)<option value="{{ $slug }}" @selected(($filtros['api'] ?? '') === $slug)>{{ $spec->nome() }}</option>@endforeach</select></label>
    <label>Estado<select name="estado"><option value="">Todos os estados</option>@foreach(['pendente'=>'Pendente','processando'=>'Processando','concluido'=>'Finalizado','erro'=>'Erro','em_emissao'=>'Em emissão'] as $valor => $rotulo)<option value="{{ $valor }}" @selected(($filtros['estado'] ?? '') === $valor)>{{ $rotulo }}</option>@endforeach</select></label>
    <label>De<input type="date" name="de" value="{{ $filtros['de'] ?? '' }}"></label><label>Até<input type="date" name="ate" value="{{ $filtros['ate'] ?? '' }}"></label>
    <label>Protocolo<input name="protocolo" inputmode="numeric" value="{{ $filtros['protocolo'] ?? '' }}" placeholder="Número do protocolo"></label>
    <button class="portal-btn portal-btn--primary" type="submit">Filtrar</button><a class="portal-btn" href="{{ \App\Support\Api\PortalApi::url('/chamadas') }}">Limpar</a>
</form>
<section class="portal-card portal-table-card"><div class="portal-table-scroll" tabindex="0" role="region" aria-label="Histórico de chamadas"><table class="portal-table"><thead><tr><th>Protocolo</th><th>API</th><th>Data</th><th>Estado</th><th>Valor líquido</th></tr></thead><tbody>
@forelse($chamadas as $chamada)<tr><td>#{{ $chamada['protocolo'] }}</td><td>{{ $chamada['nome'] }}</td><td>{{ \App\Support\HoraBr::de($chamada['em']) }}</td><td>{{ $chamada['estado'] }}</td><td>@brl($chamada['preco'])@if($chamada['estornado'] > 0)<small>Estorno: @brl($chamada['estornado'])</small>@endif</td></tr>
@empty<tr><td colspan="5"><div class="portal-empty"><h2>Nenhuma chamada encontrada</h2><p>Seus pedidos aparecerão aqui quando sua integração começar a consultar.</p><a href="{{ \App\Support\Api\PortalApi::url('/documentacao') }}">Conhecer as APIs →</a></div></td></tr>@endforelse
</tbody></table></div><div class="portal-pagination">{{ $chamadas->links() }}</div></section>
<p class="portal-note">Orçamento, acompanhamento, download e repetição idempotente não criam novos pedidos. O saldo e a cota também atendem ao uso da plataforma.</p>
