@extends('autenticado.investigacao._painel-estudio', ['titulo' => 'Monitoramento', 'comPainelLateral' => true])

@section('acao')
    <a class="primary" id="add" href="{{ route('app.monitoramento.nova') }}" aria-label="Novo monitoramento"><span data-icon="plus"></span>Novo<span class="studioWide">monitoramento</span></a>
@endsection
@section('resumo')
    <span data-icon="wallet"></span> Estimativa mensal <b>{{ App\Support\Dinheiro::brl($assinaturas->where('status','ativo')->sum('custo_mes')) }}</b>
@endsection
@section('painel')
    @php
        $grupo = fn($a) => $a['status']==='pausado' ? 'pausa' : ($a['urgencia']<2 || $a['aguardando_ciclo'] ? 'alerta' : 'dia');
        $totais = $fichas->countBy($grupo);
        $destinos = [];
        foreach ($fichas as $a) {
            foreach ($a['renovacoes'] ?? [$a] as $linha) {
                $destinos[$linha['id']] = $a['id'];
            }
        }
        $alertas = array_merge($precisaDeVoce['pioras'], $precisaDeVoce['vencendo']);
    @endphp
    @if($alertas)
        <div id="alerts">
            @foreach($alertas as $alerta)
                <button data-open="mon-{{ $destinos[$alerta['assinatura_id']] }}">
                    <span class="ico" style="--c:var(--{{ isset($alerta['fontes'])?'red':'amber' }})" data-icon="{{ isset($alerta['fontes'])?'bell':'calendar' }}"></span>
                    <span>
                        <b>{{ isset($alerta['fontes'])?'Piora em '.implode(', ',$alerta['fontes']):'Certidão '.$alerta['rotulo'] }}</b>
                        <small><span data-titulo-estudio>{{ $alerta['alvo_nome'] }}</span> {{ $alerta['data'] ?? $alerta['quando'] ?? '' }}</small>
                    </span>
                    <span class="end" data-icon="arrow"></span>
                </button>
            @endforeach
        </div>
    @endif
    <div class="flex" id="bar">
        <div class="search"><span data-icon="busca"></span><input type="search" id="q" aria-label="Nome, CPF ou CNPJ" placeholder="Nome, CPF ou CNPJ"></div>
        <div class="flex" id="chips" role="group" aria-label="Filtrar por situação">
            @foreach(['todos'=>['Todos','list'],'alerta'=>['Atenção','bell'],'dia'=>['Sem alerta','check'],'pausa'=>['Pausados','pause']] as $key=>[$label,$symbol])
                <button data-filter="{{ $key }}" aria-pressed="{{ $loop->first?'true':'false' }}"><span data-icon="{{ $symbol }}"></span>{{ $label }} <span>{{ $loop->first?$fichas->count():$totais->get($key,0) }}</span></button>
            @endforeach
        </div>
    </div>
    <div class="line results">
        <span role="status" id="matches">{{ $fichas->count() }} {{ $fichas->count() === 1 ? 'monitoramento' : 'monitoramentos' }}</span>
        <button id="clearFilters" hidden><span data-icon="cross"></span>Limpar filtros</button>
    </div>
    <div id="list" class="panel mon">
        @if($fichas->isNotEmpty())
            <div class="columns" aria-hidden="true"><span>Monitorado</span><span>Fontes e frequência</span><span>Verificações</span><span>Situação</span></div>
        @endif
        @foreach($fichas as $a)
            @php
                [$color,$estado] = match($grupo($a)) {
                    'pausa'=>['sub','Pausado'],
                    'dia'=>['green','Ativo'],
                    default=>$a['urgencia']===0?['red','Mudança']:['amber',$a['urgencia']===1?'Validade':'Aguarda ciclo'],
                };
                $fontes = $a['fontes'];
                $alvo = $a['alvo_doc'] ?? ($a['membros'] === 1 ? '1 participante' : $a['membros'].' participantes');
                $tipo = match (true) {
                    $a['membros'] !== null => 'users',
                    \App\Support\Documento::ehCnpj($a['alvo_doc']) => 'empresa',
                    \App\Support\Documento::ehCpf($a['alvo_doc']) => 'pessoa',
                    default => 'identidade',
                };
                $marcas = collect($a['renovacoes'] ?? [$a])
                    ->flatMap(fn($linha) => $marcasPorId[$linha['id']])
                    ->whereNotNull('logo')->unique('logo')->take(3);
                $iconeEstado = match ($grupo($a)) {
                    'pausa' => 'pause',
                    'dia' => 'check',
                    default => $a['aguardando_ciclo'] && $a['urgencia'] >= 2 ? 'clock' : 'bell',
                };
            @endphp
            <div class="entry" data-state="{{ $grupo($a) }}">
                <button class="open" aria-haspopup="dialog" data-open="mon-{{ $a['id'] }}">
                    <span class="ico" data-icon="{{ $tipo }}"></span>
                    <span><b data-titulo-estudio>{{ $a['alvo_nome'] }}</b><small>{{ $alvo }}</small></span>
                </button>
                <div class="context">
                    <div class="brands">
                        @forelse($marcas as $marca)
                            <img src="{{ $marca['logo'] }}" title="{{ $marca['nome'] }}" alt="{{ $marca['nome'] }}" style="background-color:{{ $marca['fundo'] ?: '#fff' }}">
                        @empty
                            <span data-icon="list"></span>
                        @endforelse
                    </div>
                    {{ count($fontes) > 1 ? count($fontes).' verificações' : ($fontes[0] ?? $a['plano_nome'] ?? 'Monitoramento') }}
                    <small>{{ $a['frequencia_label'] }}</small>
                </div>
                <div class="date">{{ isset($a['renovacoes'])?'Por certidão':(isset($a['ultima']['data'])?'Última em '.$a['ultima']['data']:'Sem leitura') }}
                    <small>{{ $a['status']==='ativo' && $a['proxima_em']?'Próxima em '.$a['proxima_em']:'Sem previsão' }}</small>
                </div>
                <div class="tag" style="--c:var(--{{ $color }})"><span data-icon="{{ $iconeEstado }}"></span>{{ $estado }}</div>
                <span class="end" data-icon="arrow"></span>
            </div>
            <dialog id="mon-{{ $a['id'] }}" aria-labelledby="mon-titulo-{{ $a['id'] }}">
                <template data-monitoramento>
                <div class="line drawer-head">
                    <span class="ico" data-icon="{{ $tipo }}"></span>
                    <div><h2 id="mon-titulo-{{ $a['id'] }}" data-titulo-estudio>{{ $a['alvo_nome'] }}</h2><small>{{ $alvo }}</small></div>
                    <button data-close aria-label="Fechar"></button>
                </div>
                @foreach($a['renovacoes'] ?? [$a] as $r)
                    @php
                        $ativo = $r['status']==='ativo';
                        $opcoes = array_filter(App\Support\FrequenciaMonitoramento::DIAS,fn($dias)=>$dias >= $r['frequencia_min_dias']);
                    @endphp
                    <section>
                        @if(!$r['renovacao'] && count($r['fontes']) > 1)
                            <details>
                                <summary><span data-icon="list"></span>{{ count($r['fontes']) }} verificações<span data-icon="arrow"></span></summary>
                                <ul>
                                    @foreach($r['fontes'] as $fonte)
                                        <li class="source">
                                            @include('autenticado.investigacao._marca-monitoramento', ['marca' => $marcasPorId[$r['id']][$loop->index] ?? null])
                                            {{ $fonte }}
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        @else
                            <h3 class="line">
                                @include('autenticado.investigacao._marca-monitoramento', ['marca' => $marcasPorId[$r['id']][0] ?? null])
                                {{ $r['renovacao']['fonte'] ?? (implode(', ',$r['fontes']) ?: $r['plano_nome']) }}
                            </h3>
                        @endif
                        @if($r['renovacao'])
                            <p>{{ $r['renovacao']['acao_label'] }} · {{ $r['renovacao']['situacao'] }}</p>
                        @endif
                        @if($r['fontes_pausadas'])<p>Fontes pausadas: {{ implode(', ',$r['fontes_pausadas']) }}</p>@endif
                        @if($r['aguardando_ciclo'])<p>Aguardando o próximo ciclo de consumo.</p>@endif
                        <div class="pair line"><span class="line"><span data-icon="{{ $ativo?'check':'pause' }}"></span>Situação</span><b style="color:var(--{{ $ativo?'green':'sub' }})">{{ $ativo?'Ativo':'Pausado' }}</b></div>
                        <div class="pair line"><span class="line"><span data-icon="wallet"></span>Por verificação</span><b>{{ App\Support\Dinheiro::brl($r['custo_ciclo']) }}</b></div>
                        <div class="pair line"><span class="line"><span data-icon="clock"></span>Última verificação</span><b>{{ $r['ultima']['executado_em'] ?? 'Sem leitura' }}</b></div>
                        <div class="pair line"><span class="line"><span data-icon="calendar"></span>Próxima</span><b>{{ $ativo?($r['proxima_em'] ?? 'Sem previsão'):'Pausado' }}</b></div>
                        @if(!empty($r['ultima']['lote_id']))
                            <a class="link" href="{{ route('app.consulta.lote.show',$r['ultima']['lote_id']) }}"><span data-icon="doc"></span>Ver último resultado</a>
                        @endif
                        @if(!$r['renovacao'] && count($opcoes)>1)
                            <form data-update action="{{ route('app.monitoramento.assinatura.frequencia',$r['id']) }}" method="post">
                                @csrf
                                @method('PATCH')
                                <label><span class="line"><span data-icon="renovar"></span>Frequência</span>
                                    <select name="frequencia">
                                        @foreach($opcoes as $key=>$dias)
                                            <option value="{{ $key }}" data-cost="{{ App\Support\Dinheiro::brl($r['custo_ciclo']*30/$dias) }}" @selected($key===$r['frequencia'])>{{ App\Support\FrequenciaMonitoramento::ROTULO_CADENCIA[$key] }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <div class="line estimate">Estimativa mensal <output></output></div>
                                <button class="primary" disabled><span data-icon="check"></span>Salvar frequência</button>
                            </form>
                        @endif
                        <form data-update action="{{ route('app.monitoramento.assinatura.'.($ativo?'pausar':'reativar'),$r['id']) }}" method="post">
                            @csrf
                            <button class="secondary"><span data-icon="{{ $ativo?'pause':'play' }}"></span>{{ $ativo?'Pausar':'Retomar' }} monitoramento</button>
                        </form>
                    </section>
                @endforeach
                <p role="alert"></p>
                </template>
            </dialog>
        @endforeach
        <div class="empty" @if($fichas->isNotEmpty()) hidden @endif>Nenhum monitoramento encontrado.</div>
    </div>
    <div class="bottom">
        <a href="{{ route('app.monitoramento.historico') }}"><span data-icon="clock"></span>Histórico</a>
        <a href="{{ route('app.monitoramento.painel') }}"><span data-icon="users"></span>Gerenciar grupos e limites</a>
    </div>
@endsection
