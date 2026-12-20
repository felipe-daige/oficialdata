@extends('autenticado.investigacao._painel-estudio', ['titulo'=>'Monitoramento','descricao'=>'Acompanhe mudanças nas consultas de pessoas e empresas.'])

@section('acao')
    <a class="primary" id="add" href="{{ route('app.monitoramento.nova') }}"><span data-icon="plus"></span>Novo<span class="pc">monitoramento</span></a>
@endsection
@section('resumo')
    Estimativa mensal &nbsp; <b>{{ App\Support\Dinheiro::brl($assinaturas->where('status','ativo')->sum('custo_mes')) }}</b>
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
                        <small>{{ $alerta['alvo_nome'] }} {{ $alerta['data'] ?? $alerta['quando'] ?? '' }}</small>
                    </span>
                    <span class="end" data-icon="arrow"></span>
                </button>
            @endforeach
        </div>
    @endif
    <div class="flex" id="bar">
        <div class="search"><span data-icon="busca"></span><input type="search" id="q" aria-label="Nome, CPF ou CNPJ" placeholder="Nome, CPF ou CNPJ"></div>
        <div class="flex" id="chips">
            @foreach(['todos'=>'Todos','alerta'=>'Atenção','dia'=>'Sem alerta','pausa'=>'Pausados'] as $key=>$label)
                <button data-filter="{{ $key }}" aria-pressed="{{ $loop->first?'true':'false' }}">{{ $label }} <span>{{ $loop->first?$fichas->count():$totais->get($key,0) }}</span></button>
            @endforeach
        </div>
    </div>
    <div id="list" class="panel mon">
        @foreach($fichas as $a)
            @php
                [$color,$estado] = match($grupo($a)) {
                    'pausa'=>['sub','Pausado'],
                    'dia'=>['green','Ativo'],
                    default=>$a['urgencia']===0?['red','Mudança']:['amber',$a['urgencia']===1?'Validade':'Aguarda ciclo'],
                };
                $fontes = $a['fontes'];
                $alvo = $a['alvo_doc'] ?? $a['membros'].' participantes';
                $empresa = str_contains($alvo,'/');
            @endphp
            <div class="entry" data-state="{{ $grupo($a) }}">
                <button class="open" data-open="mon-{{ $a['id'] }}">
                    <span class="ico" style="--c:var(--{{ $empresa?'green':'blue' }})" data-icon="{{ $empresa?'empresa':($a['membros']!==null?'users':'pessoa') }}"></span>
                    <span><b>{{ $a['alvo_nome'] }}</b><small>{{ $alvo }}</small></span>
                </button>
                <div class="context">{{ $fontes[0] ?? $a['plano_nome'] ?? 'Monitoramento' }}{{ count($fontes)>1?' +'.(count($fontes)-1):'' }}<small>{{ $a['frequencia_label'] }}</small></div>
                <div class="date">{{ isset($a['renovacoes'])?'Por certidão':(isset($a['ultima']['data'])?'Última em '.$a['ultima']['data']:'Sem leitura') }}
                    <small>{{ $a['status']==='ativo' && $a['proxima_em']?'Próxima em '.$a['proxima_em']:'Sem previsão' }}</small>
                </div>
                <div class="tag" style="--c:var(--{{ $color }})">{{ $estado }}</div>
                <span class="end" data-icon="arrow"></span>
            </div>
            <dialog id="mon-{{ $a['id'] }}" aria-label="{{ $a['alvo_nome'] }}">
                <div class="line"><h2>{{ $a['alvo_nome'] }}</h2><button data-close aria-label="Fechar"></button></div>
                <p>{{ $alvo }}</p>
                @foreach($a['renovacoes'] ?? [$a] as $r)
                    @php
                        $ativo = $r['status']==='ativo';
                        $opcoes = array_filter(App\Support\FrequenciaMonitoramento::DIAS,fn($dias)=>$dias >= $r['frequencia_min_dias']);
                    @endphp
                    <section>
                        <h3>{{ $r['renovacao']['fonte'] ?? (implode(', ',$r['fontes']) ?: $r['plano_nome']) }}</h3>
                        @if($r['renovacao'])
                            <p>{{ $r['renovacao']['acao_label'] }} · {{ $r['renovacao']['situacao'] }}</p>
                        @endif
                        @if($r['fontes_pausadas'])<p>Fontes pausadas: {{ implode(', ',$r['fontes_pausadas']) }}</p>@endif
                        @if($r['aguardando_ciclo'])<p>Aguardando o próximo ciclo de consumo.</p>@endif
                        <div class="pair line"><span>Situação</span><b>{{ $ativo?'Ativo':'Pausado' }}</b></div>
                        <div class="pair line"><span>Por verificação</span><b>{{ App\Support\Dinheiro::brl($r['custo_ciclo']) }}</b></div>
                        <div class="pair line"><span>Última verificação</span><b>{{ $r['ultima']['executado_em'] ?? 'Sem leitura' }}</b></div>
                        <div class="pair line"><span>Próxima</span><b>{{ $ativo?($r['proxima_em'] ?? 'Sem previsão'):'Pausado' }}</b></div>
                        @if(!empty($r['ultima']['lote_id']))
                            <a class="link" href="{{ route('app.consulta.lote.show',$r['ultima']['lote_id']) }}">Ver último resultado</a>
                        @endif
                        @if(!$r['renovacao'] && count($opcoes)>1)
                            <form data-update action="{{ route('app.monitoramento.assinatura.frequencia',$r['id']) }}" method="post">
                                @csrf
                                @method('PATCH')
                                <label>Frequência
                                    <select name="frequencia">
                                        @foreach($opcoes as $key=>$dias)
                                            <option value="{{ $key }}" @selected($key===$r['frequencia'])>{{ App\Support\FrequenciaMonitoramento::ROTULO_CADENCIA[$key] }} · {{ App\Support\Dinheiro::brl($r['custo_ciclo']*30/$dias) }}/mês (estimativa)</option>
                                        @endforeach
                                    </select>
                                </label>
                                <button class="primary">Salvar frequência</button>
                            </form>
                        @endif
                        <form data-update action="{{ route('app.monitoramento.assinatura.'.($ativo?'pausar':'reativar'),$r['id']) }}" method="post">
                            @csrf
                            <button class="secondary">{{ $ativo?'Pausar':'Retomar' }} monitoramento</button>
                        </form>
                    </section>
                @endforeach
                <p role="alert"></p>
            </dialog>
        @endforeach
        <div class="empty" @if($fichas->isNotEmpty()) hidden @endif>Nenhum monitoramento encontrado.</div>
    </div>
    <div class="bottom">
        <a href="{{ route('app.monitoramento.historico') }}">Histórico</a>
        <a href="{{ route('app.monitoramento.painel') }}">Gerenciar grupos e limites</a>
    </div>
@endsection
