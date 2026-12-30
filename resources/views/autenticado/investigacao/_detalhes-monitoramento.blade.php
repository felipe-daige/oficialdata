@php
    use App\Services\Monitoramento\MudancasEstudio;
    $linhas = $a['renovacoes'] ?? [$a];
    $grupoDeCertidoes = count($linhas) > 1;
@endphp
<template data-monitoramento id="mon-{{ $a['id'] }}" data-selo="{{ $a['tipo'] }}"
    data-titulo="{{ $a['alvo_nome'] }}" data-apoio="{{ $a['documento'] }}">
    <dl class="modoDados monDados">
        <div>
            <dt>Situação</dt>
            <dd data-situacao style="--c:var(--{{ $cor }})"><span data-icon="{{ $icone }}"></span>{{ $estado }}</dd>
        </div>
        <div><dt>Frequência</dt><dd>{{ $a['cadencia'] }}</dd></div>
        <div><dt>Próxima Verificação</dt><dd>{{ $a['proxima'] }}</dd></div>
        <div><dt>Última Verificação</dt><dd>{{ $a['verificada'] ?? 'Nenhuma' }}</dd></div>
        <div><dt>Por Mês</dt><dd>{{ $a['mensal'] }}</dd></div>
    </dl>
    @if($a['aguardando_ciclo'])
        <p class="monNota">Aguardando o próximo ciclo de consumo.</p>
    @endif
    @if($a['falha'])
        <p class="monNota">A última verificação falhou.</p>
    @endif
    <section class="monItens">
        <h3>O Que Verificamos</h3>
        @forelse($a['itens'] as $item)
            <div class="monFonte">
                <span class="ico" data-relevo="{{ $item['icone'] }}"></span>
                <div class="monLeitura">
                    <b data-titulo-estudio title="{{ $item['nome'] }}">{{ $item['nome'] }}</b>
                    <x-estudio.selo :estado="$item['cor']" :texto="$item['selo']" />
                    <div class="monResultado">
                        @forelse($item['protestos'] as $protesto)
                            <div>
                                <strong>{{ $protesto['Valor'] }}</strong>
                                <span>{{ $protesto['Data do Protesto'] === MudancasEstudio::SEM_DATA ? MudancasEstudio::SEM_DATA : 'Protestado em '.$protesto['Data do Protesto'] }}</span>
                            </div>
                        @empty
                            <span>{{ $item['resultado'] }}</span>
                            @if($item['validade'])
                                <span>Validade em {{ $item['validade'] }}</span>
                            @endif
                        @endforelse
                    </div>
                </div>
            </div>
        @empty
            <p>Nenhum item disponível.</p>
        @endforelse
        @if($a['lote'])
            <a class="monLote" href="/app/investigacao/estudio#consulta/{{ $a['lote'] }}">
                <span data-icon="doc"></span>Ver Último Resultado<span data-icon="arrow"></span>
            </a>
        @endif
    </section>
    <section class="monHistorico">
        <h3>Histórico</h3>
        @if($a['historico']->isEmpty())
            <p>Nenhuma Mudança Registrada</p>
        @else
            <ol>
                @foreach($a['historico'] as $evento)
                    @php($quando = $evento['quando']?->copy()->timezone('America/Sao_Paulo'))
                    <li data-mudanca="{{ $evento['id'] }}" style="--c:var(--{{ $evento['cor'] }})">
                        <span class="ico" data-icon="{{ $evento['icone'] }}"></span>
                        <div>
                            <div class="monMomento">
                                @if($quando)
                                    <time datetime="{{ $quando->toIso8601String() }}">{{ $quando->format('d/m/Y') }}, às {{ $quando->format('H:i') }}</time>
                                @else
                                    <span>Horário Não Informado</span>
                                @endif
                                <span data-lido @unless($evento['visto']) hidden @endunless><span data-icon="check"></span>Visto</span>
                            </div>
                            <b title="{{ $evento['titulo'] }}">{{ $evento['titulo'] }}</b>
                            @if(isset($evento['campos']['Data do Protesto']))
                                @php($dataProtesto = $evento['campos']['Data do Protesto'])
                                <span>{{ $dataProtesto === MudancasEstudio::SEM_DATA ? $dataProtesto : 'Protestado em '.$dataProtesto }}</span>
                                <strong>{{ $evento['campos']['Valor'] }}</strong>
                            @else
                                @if(isset($evento['campos']['Situação']))
                                    <span>{{ $evento['campos']['Situação'] }}</span>
                                @endif
                                @if(isset($evento['campos']['Validade']))
                                    <span>{{ $evento['campos']['Validade'] === 'Não Informada' ? 'Validade Não Informada' : 'Validade em '.$evento['campos']['Validade'] }}</span>
                                @else
                                    <span>{{ $evento['campos']['Mudança'] }}</span>
                                @endif
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
        @if($a['recortado'])
            <p>Mostrando os Últimos {{ $janela }} Dias</p>
        @endif
    </section>
    @if($grupoDeCertidoes)
        <label>Certidão para Pausar, Retomar ou Parar
            <select data-renovacao>
                @foreach($linhas as $r)
                    <option value="{{ $r['id'] }}">{{ $r['renovacao']['fonte'] }}</option>
                @endforeach
            </select>
        </label>
    @endif
    @foreach($linhas as $r)
        <form class="monParar" data-encerrar="{{ $r['id'] }}" @unless($loop->first) hidden @endunless method="post"
            action="{{ route($r['renovacao'] ? 'app.consulta.renovacao.desligar' : 'app.monitoramento.assinatura.cancelar', $r['id']) }}"
            data-pergunta="{{ $r['renovacao'] ? 'Parar de renovar '.$r['renovacao']['fonte'].'? As certidões já emitidas continuam na ficha.'
                : 'Parar de acompanhar '.$a['alvo_nome'].'? O histórico continua salvo e nada mais é cobrado.' }}">
            @csrf
            @method('DELETE')
            <button type="submit" class="odBotao apagar">{{ $r['renovacao'] ? 'Parar de Renovar' : 'Parar de Acompanhar' }}</button>
        </form>
    @endforeach
    <div class="monPe">
        <p role="alert"></p>
        <div>
            @foreach($linhas as $r)
                @php($ativo = $r['status'] === 'ativo')
                <form data-update="{{ $r['id'] }}" @unless($loop->first) hidden @endunless method="post"
                    action="{{ route('app.monitoramento.assinatura.'.($ativo ? 'pausar' : 'reativar'), $r['id']) }}">
                    @csrf
                    <button type="submit" class="grande">
                        <span data-icon="{{ $ativo ? 'pause' : 'play' }}"></span>{{ $ativo ? 'Pausar' : 'Retomar' }}
                    </button>
                </form>
            @endforeach
            @if(!$a['renovacao'] && in_array($a['tipo'], ['pessoa', 'empresa']))
                <button type="button" class="grande bp" data-mudar-acompanhamento="{{ $a['documento'] }}"
                    aria-haspopup="dialog">Mudar o Que Acompanhar</button>
            @endif
        </div>
    </div>
</template>
