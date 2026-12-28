{{--
    Gaveta base-<chave> de cada base local: o estado da carga e as duas ações da tela antiga
    (/app/admin/bases-locais), postando em app.admin.bases-locais.atualizar. O controller de lá
    volta com back(), então o retorno sai no topo desta tela.
--}}
@foreach ($bases ?? [] as $base)
    @php
        $ultimaCarga = $base['ultima'];
        $cargaFalhou = $ultimaCarga && $ultimaCarga->erro;
        $cargaBloqueada = $base['em_andamento'] || ! empty($base['pedido']);
        $idBase = 'base-'.$base['chave'];
        $tamanhoBase = $base['tamanho'] === null ? null
            : ($base['tamanho'] >= 1073741824
                ? number_format($base['tamanho'] / 1073741824, 1, ',', '.').' GB'
                : number_format($base['tamanho'] / 1048576, 1, ',', '.').' MB');
    @endphp
    @component('admin.partials.gaveta', ['id' => $idBase, 'parametros' => ['verificar-base'], 'titulo' => $base['rotulo'], 'icone' => 'lista'])
        <p class="adm-nota">{{ $base['descricao'] }}</p>
        @if ($cargaFalhou)
            <div class="adm-aviso rs" role="alert">
                <p>A última carga falhou em {{ $ultimaCarga->iniciada_em?->format('d/m/Y H:i') }}. {{ $base['versao'] ? 'A base publicada continua em '.$base['versao_rotulo'].'.' : 'Nenhuma versão publicada.' }}</p>
                <p class="sistema-erro">{{ $ultimaCarga->erro }}</p>
            </div>
        @endif
        @if ($base['em_andamento'])
            <p class="adm-aviso at" role="status">Carga em andamento agora.</p>
        @elseif (! empty($base['pedido']))
            <p class="adm-aviso at" role="status">{{ ($base['pedido']['forcar'] ?? false) ? 'Recarga Forçada' : 'Atualização' }} pedida, aguardando o scheduler.</p>
        @endif
        <div class="bloco adm-item">
            <div class="adm-dados">
                <div>
                    <span class="rt">Carregada</span>
                    <strong>{{ $base['versao'] ? $base['versao_rotulo'] : 'Nunca carregada' }}</strong>
                    @if ($base['publicada']?->terminada_em)
                        <span class="rt">Em {{ $base['publicada']->terminada_em->format('d/m/Y H:i') }}</span>
                    @endif
                </div>
                <div>
                    <span class="rt">Mais Nova na Origem</span>
                    <strong>{{ $base['origem'] ? $base['origem_rotulo'] : (($base['origem_sem_leitura'] ?? false) ? 'Sem Leitura Recente' : 'Não Verificado') }}</strong>
                    @if ($base['origem_sem_leitura'] ?? false)
                        <a class="odBotao" href="{{ route('app.admin.sistema', ['verificar-base' => $base['chave']]) }}">Verificar Versão na Origem</a>
                    @endif
                    @if ($base['desatualizada'])
                        <span class="rt">Ainda Não Carregada</span>
                    @endif
                </div>
                <div><span class="rt">Linhas</span><strong>{{ $base['publicada'] ? number_format((int) $base['publicada']->linhas, 0, ',', '.') : '-' }}</strong></div>
                <div><span class="rt">Tamanho</span><strong>{{ $tamanhoBase ?? '-' }}</strong></div>
                <div><span class="rt">Próxima Execução</span><strong>{{ $base['proxima']->format('d/m/Y H:i') }}</strong></div>
            </div>
        </div>
        <p class="adm-nota">O pedido entra no scheduler em até 1 minuto. A carga da PGFN leva cerca de 17 minutos.</p>
        <form id="{{ $idBase }}-atualizar" method="post" action="{{ route('app.admin.bases-locais.atualizar', $base['chave']) }}">
            @csrf
        </form>
        <form id="{{ $idBase }}-forcar" method="post" action="{{ route('app.admin.bases-locais.atualizar', $base['chave']) }}" data-confirmar="Refazer a carga mesmo que a versão já esteja publicada?" data-confirmar-acao="Refazer Carga">
            @csrf
            <input type="hidden" name="forcar" value="1">
        </form>
        @if ($base['historico']->isNotEmpty())
            <details class="bloco adm-item">
                <summary>Últimas Cargas</summary>
                @foreach ($base['historico'] as $carga)
                    <p class="rt">{{ implode(', ', array_filter([
                        $carga->versao_rotulo ?? '-',
                        $carga->iniciada_em?->format('d/m/Y H:i'),
                        $carga->erro ? 'falhou' : ($carga->terminada_em ? number_format((int) $carga->linhas, 0, ',', '.').' linhas em '.$carga->minutos.' min' : 'sem término'),
                    ])) }}</p>
                @endforeach
            </details>
        @endif
        @if ($base['ultima_saida'])
            <details class="bloco adm-item">
                <summary>Saída do Último Pedido, {{ \Carbon\CarbonImmutable::parse($base['ultima_saida']['fim'])->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i') }}, {{ $base['ultima_saida']['codigo'] === 0 ? 'ok' : 'falhou' }}</summary>
                <pre class="sistema-pre">{{ $base['ultima_saida']['saida'] }}</pre>
            </details>
        @endif
        @slot('rodape')
            <button type="submit" class="odBotao" form="{{ $idBase }}-forcar" @disabled($cargaBloqueada)>Refazer, Forçando</button>
            <button type="submit" class="odBotao principal" form="{{ $idBase }}-atualizar" @disabled($cargaBloqueada)>Atualizar Agora</button>
        @endslot
    @endcomponent
@endforeach
