@php
    $quantidadeAtencao = count($perfilCnpj['alertas'] ?? []);
    $urlConsulta = fn ($situacao) => $executivo['base'].'?'.http_build_query(['secao' => 'consultas'] + array_filter(array_replace($executivo['filtros'], ['situacao' => $situacao])));
@endphp
<div class="pe-carte-entete"><h2>Todas as consultas</h2></div>
@if($quantidadeAtencao)
    <div class="pe-bandeau"><span><x-perfil.icone nome="alerta" />{{ $quantidadeAtencao }} {{ $quantidadeAtencao === 1 ? 'ponto' : 'pontos' }} de atenção nas fontes consultadas.</span><a href="{{ $executivo['base'] }}?secao=cadastro#perfil-alertas" data-link>Ver detalhes</a></div>
@endif
<form class="pe-filtres" action="{{ $executivo['base'] }}" method="get" role="search" aria-label="Filtrar consultas do perfil" onsubmit="if (window.navigateTo) { event.preventDefault(); window.navigateTo(this.action + '?' + new URLSearchParams(new FormData(this)).toString()); }">
    <input type="hidden" name="secao" value="consultas">
    <label>Buscar fonte ou consulta<input type="search" name="busca" value="{{ $executivo['filtros']['busca'] }}" placeholder="Buscar fonte ou consulta…" maxlength="150"></label>
    <label>Situação<select name="situacao"><option value="">Todas as situações</option>@foreach(['atencao' => 'Com atenção', 'regular' => 'Regular', 'neutro' => 'Sem classificação', 'comprovante' => 'Com comprovante'] as $valor => $label)<option value="{{ $valor }}" @selected($executivo['filtros']['situacao'] === $valor)>{{ $label }}</option>@endforeach</select></label>
    <label>Período<select name="periodo"><option value="">Todo o período</option>@foreach(['7' => 'Últimos 7 dias', '30' => 'Últimos 30 dias', '90' => 'Últimos 90 dias'] as $valor => $label)<option value="{{ $valor }}" @selected($executivo['filtros']['periodo'] === (string) $valor)>{{ $label }}</option>@endforeach</select></label>
    <button class="pe-botao" type="submit"><x-perfil.icone nome="buscar" />Filtrar</button>
</form>
<nav class="pe-onglets" aria-label="Situação das consultas">
    @foreach(['' => ['Todas', 'todas'], 'atencao' => ['Com atenção', 'atencao'], 'comprovante' => ['Com comprovante', 'comprovante']] as $valor => [$label, $contagem])<a href="{{ $urlConsulta($valor) }}" data-link @if($executivo['filtros']['situacao'] === $valor) aria-current="page" @endif>{{ $label }}<span class="pe-compte">{{ $executivo['contagens'][$contagem] }}</span></a>@endforeach
</nav>
@if($executivo['consultas']->isEmpty())
    <section class="pe-carte pe-vide"><h2>{{ $executivo['contagens']['todas'] ? 'Nenhuma consulta corresponde aos filtros' : 'Nenhuma consulta registrada' }}</h2><p>{{ $executivo['contagens']['todas'] ? 'Altere a busca, a situação ou o período para ver outros resultados.' : 'Os resultados deste cadastro aparecerão aqui após uma consulta.' }}</p><a href="{{ $executivo['contagens']['todas'] ? $executivo['base'].'?secao=consultas' : '/app/consultas' }}" data-link class="pe-lien">{{ $executivo['contagens']['todas'] ? 'Limpar filtros' : 'Consultar agora' }} <x-perfil.icone nome="seta" /></a></section>
@else
    <div class="pe-consultas-grille">@foreach($executivo['consultas'] as $fonte)
        <article class="pe-consulta"><div class="pe-consulta-identite"><x-icone-fonte :chave="$fonte['chave']" :nome="$fonte['nome']" :px="34" :marca-institucional="$fonte['marca']" /><div><h2>{{ $fonte['nome'] }}</h2>@if($fonte['nome'] !== $fonte['titulo'])<p class="pe-consulta-description">{{ $fonte['titulo'] }}</p>@endif @include('autenticado.perfis._executivo-resultado')</div></div>
            @if($fonte['parametros'])<p class="pe-consulta-description">{{ $fonte['parametros'] }}</p>@endif
            <div class="pe-consulta-footer">@if($fonte['data'])<time datetime="{{ $fonte['data']->toIso8601String() }}">{{ $fonte['data']->format('d/m/Y, H:i') }}</time>@else<span class="pe-table-date">Data não informada</span>@endif
                @if($fonte['comprovante'])<a href="{{ $fonte['comprovante'] }}" target="_blank" rel="noopener"><x-perfil.icone />{{ $fonte['comprovante_rotulo'] }}</a>@elseif($fonte['retorno'])<a href="{{ $fonte['retorno'] }}" data-link><x-perfil.icone />Ver retorno</a>@endif
            </div>
            @if($fonte['comprovante'] && $fonte['retorno'])<a class="pe-lien" href="{{ $fonte['retorno'] }}" data-link>Ver resultado completo <x-perfil.icone nome="seta" /></a>@endif
        </article>
    @endforeach</div>
@endif
<div class="pe-pagination"><p>{{ number_format($executivo['consultas']->total(), 0, ',', '.') }} {{ $executivo['consultas']->total() === 1 ? 'consulta registrada' : 'consultas registradas' }}@if($executivo['consultas']->total() > 0) · {{ $executivo['consultas']->firstItem() }}–{{ $executivo['consultas']->lastItem() }}@endif</p>
    @if($executivo['consultas']->hasPages())<nav aria-label="Paginação das consultas">
        @if($executivo['consultas']->onFirstPage())<span class="pe-botao" aria-disabled="true">Anterior</span>@else<a class="pe-botao" href="{{ $executivo['consultas']->previousPageUrl() }}" data-link>Anterior</a>@endif
        <span>Página {{ $executivo['consultas']->currentPage() }} de {{ $executivo['consultas']->lastPage() }}</span>
        @if($executivo['consultas']->hasMorePages())<a class="pe-botao" href="{{ $executivo['consultas']->nextPageUrl() }}" data-link>Próxima</a>@else<span class="pe-botao" aria-disabled="true">Próxima</span>@endif
    </nav>@endif
</div>
