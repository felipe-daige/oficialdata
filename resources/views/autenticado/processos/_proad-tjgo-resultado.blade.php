@if($resultado)
    @if($resultado['status'] !== 'confirmado')
        <p class="text-base mt-4 leading-relaxed">O TJGO não confirmou metadados públicos para este número. Isso não comprova ausência do processo; ele pode exigir outro meio de acesso.</p>
    @else
        <section class="mt-4 pt-4" style="border-top:1px solid var(--ui-border);overflow-wrap:anywhere">
            <h2 class="text-lg font-semibold">PROAD {{ $resultado['numero_proad'] }}</h2>
            <p class="text-base mt-2">{{ $resultado['assunto'] }}</p>
            @if($resultado['situacao_publicada'])
                <p class="text-sm mt-2">Situação publicada: {{ $resultado['situacao_publicada'] }}</p>
            @endif
            <p class="text-sm mt-2">Autuação informada: {{ $resultado['autuacao_origem'] }}</p>
            <p class="text-sm mt-2 leading-relaxed">Estes são os metadados disponíveis nesta consulta. A leitura não garante todo o histórico administrativo. Documentos mencionados abaixo não foram obtidos.</p>
            <a class="inline-block mt-3 text-sm font-semibold underline" style="color:var(--ui-action)"
               href="https://proad-v2.tjgo.jus.br/proad/publico/detalhesProcessoCodigoNumero?numeroProcesso={{ $resultado['numero_proad'] }}&amp;codigoAcesso=" target="_blank" rel="noopener noreferrer">Conferir no PROAD oficial</a>
            <details class="mt-4">
                <summary class="text-base font-semibold">{{ count($resultado['andamentos']) }} andamentos com data</summary>
                @foreach($resultado['andamentos'] as $andamento)
                    <article class="mt-3 pt-3" style="border-top:1px solid var(--ui-border)">
                        <h3 class="text-base font-semibold">{{ $andamento['unidade'] }}</h3>
                        <p class="text-sm mt-1">Data informada: {{ $andamento['data_origem'] }}</p>
                        @if($andamento['documentos'])
                            <ul class="mt-2 space-y-2">
                                @foreach($andamento['documentos'] as $documento)
                                    <li class="text-base">{{ $documento['tipo'] }} <span class="text-sm">· {{ $documento['data_origem'] }} · metadado</span></li>
                                @endforeach
                            </ul>
                        @endif
                    </article>
                @endforeach
            </details>
            @if($resultado['marco_arquivamento_origem'])
                <p class="mt-4 text-base">{{ $resultado['marco_arquivamento_origem'] }}</p>
                <p class="text-sm mt-1">A origem não informa data nesse marcador de arquivamento.</p>
            @endif
        </section>
    @endif
@endif
