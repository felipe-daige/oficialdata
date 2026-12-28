{{--
    Gaveta conversa (?conversa=<id>): a transcrição como a pessoa viu, texto sem máscara. O controller
    passa pelo AssistenteConversasController::abrir, que grava a leitura na trilha igual à tela antiga.
--}}
@php
    $registroConversa = $conversa['conversa'];
    $atorConversa = $conversa['ator'];
    $donoConversa = $conversa['dono'];
    $resumoConversa = $conversa['resumo'];
    $reaisConversa = fn ($valor) => $valor === null ? 'não medido' : 'R$ '.number_format((float) $valor, 4, ',', '.');
    $numConversa = fn ($valor) => number_format((int) $valor, 0, ',', '.');
    $horaConversa = fn ($data) => \App\Support\HoraBr::de($data, 'd/m/Y H:i:s');
    $jsonConversa = function ($valor) use ($conversa) {
        $texto = json_encode($valor, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return mb_strlen($texto) > $conversa['payloadMax'] ? mb_substr($texto, 0, $conversa['payloadMax'])."\n(cortado)" : $texto;
    };
@endphp
@component('admin.partials.gaveta', ['id' => 'conversa', 'parametros' => ['conversa'], 'titulo' => $registroConversa->titulo ?: 'Conversa sem título', 'icone' => 'balao', 'larga' => true])
    <p class="adm-nota">A conversa como a pessoa viu. Documentos aparecem sem máscara, e esta leitura foi registrada na Auditoria.</p>
    <section class="bloco adm-item">
        <div class="adm-dados">
            <div>
                <span class="rt">Pessoa</span>
                <strong>{{ $atorConversa?->name ?? 'Usuário removido' }}</strong>
                <span class="rt">{{ implode(', ', array_filter([$atorConversa?->email, 'id '.$registroConversa->ator_id])) }}</span>
            </div>
            @if ((int) $registroConversa->ator_id !== (int) $registroConversa->user_id)
                <div><span class="rt">Conta</span><strong>{{ $donoConversa?->name ?? 'Conta removida' }}</strong><span class="rt">id {{ $registroConversa->user_id }}</span></div>
            @endif
            <div><span class="rt">Aberta em</span><strong>{{ $horaConversa($registroConversa->created_at) }}</strong></div>
            <div><span class="rt">Turnos</span><strong>{{ $resumoConversa['turnos'] }}</strong><span class="rt">{{ $resumoConversa['incompletas'] }} incompletos</span></div>
            <div>
                <span class="rt">Custo</span>
                <strong>{{ $reaisConversa($resumoConversa['custo']) }}</strong>
                @if ($resumoConversa['custo'] !== null)
                    <span class="rt">{{ $numConversa($resumoConversa['tokens']) }} tokens{{ $resumoConversa['sem_medicao'] > 0 ? ', '.$resumoConversa['sem_medicao'].' sem medição' : '' }}</span>
                @endif
            </div>
        </div>
        @if ($registroConversa->arquivada_em)
            <p class="rt">Arquivada pela pessoa em {{ $horaConversa($registroConversa->arquivada_em) }}.</p>
        @endif
    </section>
    <ol class="sistema-mensagens">
        @forelse ($conversa['mensagens'] as $mensagem)
            @if ($mensagem->papel === 'usuario')
                <li class="bloco adm-item">
                    <h3>Pessoa <span class="rt">{{ $horaConversa($mensagem->created_at) }}</span></h3>
                    <p class="sistema-texto">{{ $mensagem->texto }}</p>
                </li>
            @elseif ($mensagem->papel === 'assistente')
                @php $cartoes = is_array($mensagem->payload) ? $mensagem->payload : []; @endphp
                <li class="bloco adm-item sistema-clara">
                    <h3>Clara <span class="rt">{{ $horaConversa($mensagem->created_at) }}</span></h3>
                    @if ($mensagem->incompleta)
                        <span class="chip adm-chip-texto at">Incompleta</span>
                    @endif
                    <p class="sistema-texto">{{ $mensagem->texto }}</p>
                    @if ($cartoes !== [])
                        <p class="rt">Cartões: {{ collect($cartoes)->map(fn ($cartao) => ($cartao['ferramenta'] ?? 'cartão').(($cartao['status'] ?? 'ok') !== 'ok' ? ' ('.$cartao['status'].')' : ''))->implode(', ') }}</p>
                    @endif
                    <p class="rt">{{ $mensagem->tokens_entrada !== null ? implode(', ', array_filter([
                        $numConversa($mensagem->tokens_entrada).' de entrada',
                        $numConversa($mensagem->tokens_saida).' de saída',
                        $reaisConversa($mensagem->custo_reais),
                        $mensagem->rodadas ? $mensagem->rodadas.' '.((int) $mensagem->rodadas === 1 ? 'rodada' : 'rodadas') : null,
                        $mensagem->duracao_ms !== null ? number_format($mensagem->duracao_ms / 1000, 1, ',', '.').' s' : null,
                        $mensagem->modelo,
                    ])) : 'Custo não medido' }}</p>
                    @if ($cartoes !== [])
                        <details>
                            <summary>Dados dos cartões</summary>
                            <pre class="sistema-pre">{{ $jsonConversa($cartoes) }}</pre>
                        </details>
                    @endif
                </li>
            @else
                <li class="bloco adm-item">
                    <details>
                        <summary>{{ $mensagem->texto ?: $mensagem->papel }}, {{ $horaConversa($mensagem->created_at) }}</summary>
                        <pre class="sistema-pre">{{ $jsonConversa($mensagem->payload) }}</pre>
                    </details>
                </li>
            @endif
        @empty
            <li class="vazio">Conversa sem mensagens.</li>
        @endforelse
    </ol>
    @slot('rodape')
        @if ($atorConversa)
            <a class="odBotao" href="{{ route('app.admin.cliente', $atorConversa->id) }}">Ficha da pessoa</a>
        @endif
        <a class="odBotao" href="{{ route('app.admin.sistema', ['gaveta' => 'clara']) }}">Todas as conversas</a>
    @endslot
@endcomponent
