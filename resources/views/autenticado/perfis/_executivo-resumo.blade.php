@php
    $basicosExecutivo = collect($perfilCnpj['cadastro']['basicos'] ?? [])->keyBy('label');
    $registroExecutivo = collect($perfilCnpj['cadastro']['registro'] ?? [])->keyBy('label');
    $contatoExecutivo = collect($perfilCnpj['cadastro']['contato'] ?? [])->keyBy('label');
    $enderecoExecutivo = collect(['Endereço', 'Bairro', 'Município / UF', 'CEP'])->map(fn ($label) => $contatoExecutivo->get($label)['valor'] ?? null)->filter()->implode(' · ');
@endphp
@include('autenticado.perfis._executivo-estado')
<div class="pe-grille">
    <section class="pe-carte" aria-labelledby="perfil-fontes-titulo">
        <div class="pe-carte-entete"><h2 id="perfil-fontes-titulo">Fontes</h2><a class="pe-lien" href="{{ $executivo['base'] }}?secao=consultas" data-link>Ver todas as consultas <x-perfil.icone nome="seta" /></a></div>
        @if($executivo['resumo_fontes']->isNotEmpty())
            <div class="pe-table-wrap"><table class="pe-table">
                <thead><tr><th scope="col">Fonte</th><th scope="col">Resultado</th><th scope="col">Consulta</th><th scope="col">Comprovante</th></tr></thead>
                <tbody>@foreach($executivo['resumo_fontes'] as $fonte)
                    <tr><td><span class="pe-fonte-nome"><x-icone-fonte :chave="$fonte['chave']" :nome="$fonte['nome']" :px="28" :marca-institucional="$fonte['marca']" />{{ $fonte['nome'] }}</span></td><td>@include('autenticado.perfis._executivo-resultado')</td>
                        <td class="pe-table-date">@if($fonte['data'])<time datetime="{{ $fonte['data']->toIso8601String() }}">{{ $fonte['data']->format('d/m/Y') }}<span>{{ $fonte['data']->format('H:i') }}</span></time>@else<span>Não informada</span>@endif</td>
                        <td>@if($fonte['comprovante'])<a class="pe-lien" href="{{ $fonte['comprovante'] }}" target="_blank" rel="noopener" aria-label="{{ $fonte['comprovante_rotulo'] }} — {{ $fonte['nome'] }}"><x-perfil.icone />Ver</a>@elseif($fonte['retorno'])<a class="pe-lien" href="{{ $fonte['retorno'] }}" data-link>Ver retorno</a>@else<span class="pe-table-date">—</span>@endif</td></tr>
                @endforeach</tbody>
            </table></div>
            <div class="pe-fonte-mobile"><ul>@foreach($executivo['resumo_fontes'] as $fonte)
                <li><x-icone-fonte :chave="$fonte['chave']" :nome="$fonte['nome']" :px="30" :marca-institucional="$fonte['marca']" /><div class="pe-fonte-mobile-texte">{{ $fonte['nome'] }}@include('autenticado.perfis._executivo-resultado')@if($fonte['data'])<time datetime="{{ $fonte['data']->toIso8601String() }}">{{ $fonte['data']->format('d/m/Y H:i') }}</time>@endif</div>
                    @if($fonte['comprovante'])<a href="{{ $fonte['comprovante'] }}" target="_blank" rel="noopener" aria-label="{{ $fonte['comprovante_rotulo'] }} — {{ $fonte['nome'] }}"><x-perfil.icone nome="externo" /></a>@elseif($fonte['retorno'])<a href="{{ $fonte['retorno'] }}" data-link aria-label="Ver retorno — {{ $fonte['nome'] }}"><x-perfil.icone nome="seta" /></a>@endif</li>
            @endforeach</ul></div>
        @else
            <div class="pe-vide"><p>Nenhuma fonte consultada para este cadastro.</p><a class="pe-lien" href="/app/consultas" data-link>Consultar agora <x-perfil.icone nome="seta" /></a></div>
        @endif
    </section>
    <section class="pe-carte" aria-labelledby="perfil-cadastro-titulo">
        <div class="pe-carte-entete"><h2 id="perfil-cadastro-titulo">Dados cadastrais</h2><a href="{{ $executivo['base'] }}/editar" data-link class="pe-lien"><x-perfil.icone nome="editar" />Editar cadastro</a></div>
        <dl class="pe-donnees">
            <div class="pe-donnee-large"><dt>{{ ($perfilCnpj['is_cpf'] ?? false) ? 'Nome' : 'Nome empresarial' }}</dt><dd>{{ $basicosExecutivo->first()['valor'] ?? $executivo['nome'] }}</dd></div>
            <div class="pe-donnee-large"><dt>{{ ($perfilCnpj['is_cpf'] ?? false) ? 'CPF' : 'CNPJ' }}</dt><dd class="pe-documento">{{ $executivo['documento'] }}</dd></div>
            <div class="pe-donnee-large"><dt>Endereço</dt><dd>{{ $enderecoExecutivo ?: 'Não informado' }}</dd></div>
            @unless($perfilCnpj['is_cpf'] ?? false)
                <div><dt>Regime tributário</dt><dd>{{ $registroExecutivo->get('Regime Tributário')['valor'] ?? 'Não informado' }}</dd></div>
                <div><dt>Data de abertura</dt><dd>{{ $registroExecutivo->get('Início de Atividade')['valor'] ?? 'Não informada' }}</dd></div>
                <div class="pe-donnee-large"><dt>Situação cadastral</dt><dd>{{ $basicosExecutivo->get('Situação Cadastral')['badge']['label'] ?? 'Não consultada' }}</dd></div>
            @endunless
        </dl>
        <div class="pe-donnees-footer"><a class="pe-lien" href="{{ $executivo['base'] }}?secao=cadastro" data-link>Ver cadastro completo <x-perfil.icone nome="seta" /></a></div>
    </section>
</div>
<div class="pe-grille pe-grille-bas">
    <section class="pe-carte" aria-labelledby="perfil-recentes-titulo">
        <div class="pe-carte-entete"><h2 id="perfil-recentes-titulo">Últimas consultas</h2><a class="pe-lien" href="{{ $executivo['base'] }}?secao=historico" data-link>Ver histórico completo <x-perfil.icone nome="seta" /></a></div>
        @if($executivo['ultimas_consultas']->isNotEmpty())<ol class="pe-timeline">@foreach($executivo['ultimas_consultas'] as $fonte)
            <li><div class="pe-timeline-ligne"><div>@if($fonte['data'])<time datetime="{{ $fonte['data']->toIso8601String() }}">{{ $fonte['data']->format('d/m/Y H:i') }}</time>@endif<strong>{{ $fonte['nome'] }}</strong></div>@if($fonte['retorno'])<a href="{{ $fonte['retorno'] }}" class="pe-lien" data-link>Ver retorno</a>@endif</div>@include('autenticado.perfis._executivo-resultado')</li>
        @endforeach</ol>@else<div class="pe-vide">Nenhuma consulta registrada.</div>@endif
    </section>
    <section class="pe-carte" aria-labelledby="perfil-movimento-titulo">
        <div class="pe-carte-entete"><h2 id="perfil-movimento-titulo">Movimentação fiscal</h2><div class="pe-legende"><span><i></i>Entradas</span><span><i class="pe-sortie"></i>Saídas</span></div></div>
        @if(!empty($executivo['movimentacao']))
            <div class="pe-graphique"><div class="pe-barres" role="img" aria-label="Movimentação mensal de entradas e saídas no período {{ $executivo['movimentacao']['periodo'] }}">
                @foreach($executivo['movimentacao']['meses'] as $mes)<div class="pe-mois" title="{{ $mes['data'] }}: entradas {{ \App\Support\Dinheiro::brl($mes['entrada']) }}, saídas {{ \App\Support\Dinheiro::brl($mes['saida']) }}"><span style="height:{{ round($mes['entrada'] / $executivo['movimentacao']['maximo'] * 100, 2) }}%"></span><span style="height:{{ round($mes['saida'] / $executivo['movimentacao']['maximo'] * 100, 2) }}%"></span></div>@endforeach
            </div><div class="pe-mois-labels" aria-hidden="true">@foreach($executivo['movimentacao']['meses'] as $mes)<span>{{ $mes['label'] }}</span>@endforeach</div><p class="pe-periode">{{ $executivo['movimentacao']['periodo'] }} · <a href="{{ $executivo['base'] }}?secao=fiscal" data-link>Ver movimentação</a></p>
            <details class="pe-periode"><summary>Ver valores por mês</summary><div class="pe-valeurs-table"><table class="pe-table" style="display:table"><thead><tr><th scope="col">Mês</th><th scope="col">Entradas</th><th scope="col">Saídas</th></tr></thead><tbody>@foreach($executivo['movimentacao']['meses'] as $mes)<tr><td>{{ $mes['data'] }}</td><td>{{ \App\Support\Dinheiro::brl($mes['entrada']) }}</td><td>{{ \App\Support\Dinheiro::brl($mes['saida']) }}</td></tr>@endforeach</tbody></table></div></details></div>
        @else<div class="pe-vide">Nenhuma movimentação fiscal disponível no acervo deste cadastro.</div>@endif
    </section>
</div>
