@extends('autenticado.investigacao._painel-estudio', ['titulo' => 'Monitoramento', 'comPainelLateral' => true])

@section('acao')
    <a class="primary acompanhar" id="add" href="{{ route('app.monitoramento.nova') }}"><span data-icon="plus"></span>Acompanhar Pessoa ou Empresa</a>
@endsection

@section('painel')
    @php
        use App\Support\Dinheiro;
        use App\Services\Monitoramento\MudancasEstudio;
        $hoje = today('America/Sao_Paulo');
    @endphp
    <section class="monResumo" aria-label="Resumo do Monitoramento">
        <div>
            <span class="ico" aria-hidden="true" data-icon="users"></span>
            <span>Acompanhando</span>
            <strong>{{ $ativas }} {{ $ativas === 1 ? 'Ativo' : 'Ativos' }}</strong>
            <span>{{ $pausadas }} {{ $pausadas === 1 ? 'Pausado' : 'Pausados' }}</span>
        </div>
        <div>
            <span class="ico" aria-hidden="true" data-icon="wallet"></span>
            <span>Por Mês</span>
            <strong>{{ Dinheiro::brl($mensal) }}</strong>
            @if($limite <= 0)
                <span>Sem Limite</span>
            @elseif($restante < 0)
                <span class="excesso">Excede {{ Dinheiro::brl(-$restante) }}</span>
            @else
                <span>Sobram {{ Dinheiro::brl($restante) }}</span>
            @endif
        </div>
        <button type="button" aria-haspopup="dialog" data-open="mon-limite" title="Alterar Limite" aria-label="Alterar Limite" aria-describedby="monValorLimite">
            <span class="ico" aria-hidden="true" data-icon="calendar"></span>
            <span>Limite do Mês</span>
            <strong id="monValorLimite">{{ $limite > 0 ? Dinheiro::brl($limite) : 'Sem Limite' }}</strong>
            <span class="monBarra @if($limite > 0 && $restante < 0) excesso @endif" aria-hidden="true">
                <span style="width: {{ $limite > 0 ? min(100, round(100 * $mensal / $limite, 2)) : 0 }}%"></span>
            </span>
            <span class="editar" data-icon="note"></span>
        </button>
    </section>

    <template id="mon-limite" data-limite data-titulo="Alterar Limite" data-selo="wallet">
        <form method="post" action="{{ route('app.monitoramento.limite-consumo') }}">
            @csrf
            <label>Limite do Mês em Reais
                <input type="text" name="limite" inputmode="decimal" autocomplete="off" aria-describedby="limiteAjuda"
                    value="{{ $limite > 0 ? number_format($limite, 2, ',', '.') : '' }}" placeholder="Padrão do Plano">
            </label>
            <p id="limiteAjuda">Em branco, vale o padrão do plano.<br>Use zero para remover o limite.</p>
            <dl class="modoDados">
                <div><dt>Por Mês</dt><dd>{{ Dinheiro::brl($mensal) }}</dd></div>
                <div><dt>Gasto Neste Ciclo</dt><dd>{{ Dinheiro::brl($consumoCiclo) }}</dd></div>
            </dl>
            <p role="alert"></p>
            <button type="submit" class="primary">Salvar Limite</button>
        </form>
    </template>

    <section class="monMudancas" aria-labelledby="tituloMudancas">
        <h2 id="tituloMudancas">O Que Mudou</h2>
        <div id="avisos">
            @foreach($avisos as $aviso)
                @php
                    $quando = $aviso['quando']?->copy()->timezone('America/Sao_Paulo');
                    $dia = $quando?->isSameDay($hoje) ? 'hoje' : 'em '.$quando?->format('d/m/Y');
                @endphp
                <article class="panel monAviso" data-ficha="{{ $aviso['ficha'] }}" style="--c:var(--{{ $aviso['cor'] }})">
                    <div class="monChamada">
                        <span class="ico" data-icon="{{ $aviso['icone'] }}"></span>
                        <div>
                            <h3 title="{{ $aviso['titulo'] }}">{{ $aviso['titulo'] }}</h3>
                            <b data-titulo-estudio title="{{ $aviso['nome'] }}">{{ $aviso['nome'] }}</b>
                            <small>{{ $quando ? 'Encontrado '.$dia.', às '.$quando->format('H:i') : 'Horário Não Informado' }}</small>
                        </div>
                    </div>
                    <dl @class(['semData' => in_array(MudancasEstudio::SEM_DATA, $aviso['campos'], true)])>
                        @foreach($aviso['campos'] as $rotulo => $valor)
                            <div><dt>{{ $rotulo }}</dt><dd title="{{ $valor }}">{{ $valor }}</dd></div>
                        @endforeach
                    </dl>
                    <div class="monAcoes">
                        <button type="button" data-open="mon-{{ $aviso['ficha'] }}" aria-haspopup="dialog" data-ocorrencia="{{ $aviso['id'] }}">
                            {{ $aviso['acao'] }}<span data-icon="arrow"></span>
                        </button>
                        <button type="button" data-visto="{{ URL::signedRoute('app.monitoramento.assinatura.visto', [$aviso['assinatura'], $aviso['id']], absolute: false) }}">
                            <span data-icon="check"></span>Marcar como Visto
                        </button>
                    </div>
                    <p role="alert"></p>
                </article>
            @endforeach
        </div>
        <div class="panel monVazio" @if($avisos->isNotEmpty()) hidden @endif>
            <span class="ico" data-icon="check"></span>
            <div><b>Nada Novo por Enquanto</b>
                <small>{{ $proxima ? 'Próxima Verificação em '.$proxima : 'Nenhuma Verificação Agendada' }}</small>
            </div>
        </div>
        <span id="monConfirmacao" class="monLeitor" role="status"></span>
    </section>

    <div class="flex" id="bar">
        <div class="flex" id="chips" role="group" aria-label="Filtrar por Situação">
            @foreach(['todos' => ['Todos', $fichas->count()], 'alerta' => ['Com Aviso', $comAviso], 'pausa' => ['Pausados', $pausadas]] as $chave => [$nome, $total])
                <button type="button" data-filter="{{ $chave }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $nome }} <span>{{ $total }}</span></button>
            @endforeach
        </div>
        <div class="search"><span data-icon="busca"></span><input type="search" id="q" aria-label="Nome, CPF ou CNPJ" placeholder="Nome, CPF ou CNPJ"></div>
    </div>
    <div class="line results">
        <span role="status" id="matches">{{ $fichas->count() }} {{ $fichas->count() === 1 ? 'monitoramento' : 'monitoramentos' }}</span>
        <button type="button" id="clearFilters" hidden><span data-icon="cross"></span>Limpar Filtros</button>
    </div>

    <div id="list" class="panel mon">
        @if($fichas->isNotEmpty())
            <div class="columns" aria-hidden="true">
                <span>Monitorado</span><span>Itens</span><span>Frequência</span><span>Próxima</span><span>Por Mês</span><span>Situação</span>
            </div>
        @endif
        @foreach($fichas as $a)
            @php
                $tipo = $a['tipo'];
                $alvo = $a['documento'];
                [$cor, $icone, $estado] = match ($a['estado']) {
                    'pausa' => ['sub', 'pause', 'Pausado'],
                    'verificando' => ['sub', 'renovar', 'Verificando'],
                    'alerta' => ['amber', 'bell', 'Com Aviso'],
                    default => ['green', 'check', 'Ativo'],
                };
            @endphp
            <div class="entry" data-state="{{ $a['estado'] }}" data-id="{{ $a['id'] }}"
                 @if($a['com_aviso']) data-aviso @endif @if($a['aguardando_ciclo']) data-aguardando @endif>
                <button type="button" class="open" title="{{ $a['alvo_nome'] }}" aria-haspopup="dialog" data-open="mon-{{ $a['id'] }}">
                    <span class="ico" data-icon="{{ $tipo }}"></span>
                    <span><b data-titulo-estudio>{{ $a['alvo_nome'] }}</b><small>{{ $alvo }}</small></span>
                </button>
                <div class="monIcones">
                    @foreach($a['itens'] as $item)
                        <span data-icon="{{ $item['icone'] }}" role="img" title="{{ $item['nome'] }}" aria-label="{{ $item['nome'] }}"></span>
                    @endforeach
                </div>
                <div class="monDado"><small>Frequência</small>{{ $a['cadencia'] }}</div>
                <div class="monDado"><small>Próxima</small>{{ $a['proxima'] }}</div>
                <div class="monDado"><small>Por Mês</small>{{ $a['mensal'] }}</div>
                <div class="tag" style="--c:var(--{{ $cor }})"><span data-icon="{{ $icone }}"></span>{{ $estado }}</div>
                <span class="end" data-icon="arrow"></span>
            </div>
            <template data-monitoramento id="mon-{{ $a['id'] }}" data-selo="{{ $tipo }}"
                data-titulo="{{ $a['alvo_nome'] }}" data-apoio="{{ $alvo }}">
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
                            <p>{{ $r['renovacao']['acao_label'] }}, {{ $r['renovacao']['situacao'] }}</p>
                        @endif
                        @if($r['fontes_pausadas'])<p>Fontes pausadas: {{ implode(', ',$r['fontes_pausadas']) }}</p>@endif
                        @if($r['aguardando_ciclo'])<p>Aguardando o próximo ciclo de consumo.</p>@endif
                        <dl class="modoDados">
                            <div><dt class="line"><span data-icon="{{ $ativo?'check':'pause' }}"></span>Situação</dt><dd style="color:var(--{{ $ativo?'green':'sub' }})">{{ $ativo?'Ativo':'Pausado' }}</dd></div>
                            <div><dt class="line"><span data-icon="wallet"></span>Por Verificação</dt><dd>{{ App\Support\Dinheiro::brl($r['custo_ciclo']) }}</dd></div>
                            <div><dt class="line"><span data-icon="clock"></span>Última Verificação</dt><dd>{{ $r['ultima']['executado_em'] ?? 'Sem leitura' }}</dd></div>
                            <div><dt class="line"><span data-icon="calendar"></span>Próxima</dt><dd>{{ $ativo?($r['proxima_em'] ?? 'Sem previsão'):'Pausado' }}</dd></div>
                        </dl>
                        @if(!empty($r['ultima']['lote_id']))
                            <a class="link" href="{{ route('app.consulta.lote.show',$r['ultima']['lote_id']) }}"><span data-icon="doc"></span>Ver Último Resultado</a>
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
                                <div class="line estimate">Estimativa Mensal <output></output></div>
                                <button class="primary" name="salvar" disabled><span data-icon="check"></span>Salvar Frequência</button>
                            </form>
                        @endif
                        <form data-update action="{{ route('app.monitoramento.assinatura.'.($ativo?'pausar':'reativar'),$r['id']) }}" method="post">
                            @csrf
                            <button class="secondary"><span data-icon="{{ $ativo?'pause':'play' }}"></span>{{ $ativo?'Pausar':'Retomar' }} Monitoramento</button>
                        </form>
                    </section>
                @endforeach
                <p role="alert"></p>
            </template>
        @endforeach
        <div class="empty" @if($fichas->isNotEmpty()) hidden @endif>Nenhum monitoramento encontrado.</div>
    </div>
    <div class="bottom">
        <a href="{{ route('app.monitoramento.historico') }}"><span data-icon="clock"></span>Histórico</a>
        <a href="{{ route('app.monitoramento.painel') }}"><span data-icon="users"></span>Gerenciar Grupos e Limites</a>
    </div>
@endsection
