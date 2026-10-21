@foreach($tempos as $tempo)
    <div data-tempos-pedido="{{ $tempo->id }}" class="mt-1">
        @if($tempos->count() > 1 || ($identificarFonte ?? false))
            <div class="font-semibold text-gray-700">{{ $tempo->fonte }} · {{ \App\Support\Documento::formatar($tempo->documento) }}</div>
        @endif
        <div>Início: {{ \App\Support\HoraBr::de($tempo->inicio, 'd/m/Y H:i:s') ?? 'não registrado' }}</div>
        @foreach($tempo->etapas as $etapa)
            <div data-tempo-etapa="{{ $etapa->rotulo }}"
                 @if($etapa->rotulo === 'Resultado') title="Do protocolo até recebermos o resultado válido; inclui a espera na origem e as conferências."
                 @elseif($etapa->rotulo === 'Repasse') title="Do documento recebido até o resultado disponível ao cliente no sistema ou API. Não confirma a retirada ou o download pelo cliente."
                 @else title="Do início da consulta até o pedido protocolado na origem." @endif>
                <span class="font-semibold">{{ $etapa->rotulo }}:</span>
                @if($etapa->ms !== null)
                    <span style="white-space:nowrap" @if($etapa->em_andamento) data-trilha-decorrido-ms="{{ $etapa->ms }}" @endif>{{ $etapa->ms === 0 ? '< 1 s' : \App\Support\Duracao::humana($etapa->ms) }}</span>
                    @if($etapa->em_andamento)
                        · em andamento
                    @endif
                @else
                    {{ $etapa->espera }}
                @endif
                @if($etapa->fim)
                    <div>{{ \App\Support\HoraBr::de($etapa->fim, 'd/m/Y H:i:s') }}</div>
                @endif
            </div>
        @endforeach
    </div>
@endforeach
