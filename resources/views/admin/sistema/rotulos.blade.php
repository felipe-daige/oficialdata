{{--
    Gaveta rotulos: a fila de /app/admin/movimentacao-rotulos. A tela antiga classifica por fetch e
    recebe JSON; aqui o formulário posta inteiro com _gaveta=rotulos e o controller volta para esta
    gaveta. A decisão vale na hora e corrige as movimentações anteriores com a mesma frase.
--}}
@php
    $nivelRotulo = [
        \App\Models\ProcessoMovimentacao::TIER_CRITICO => ['Crítico', 'at'],
        \App\Models\ProcessoMovimentacao::TIER_RELEVANTE => ['Relevante', 'az'],
        \App\Models\ProcessoMovimentacao::TIER_RUIDO => ['Ruído', 'ci'],
    ];
    $pendentesRotulos = $rotulos['pendentes'];
@endphp
@component('admin.partials.gaveta', ['id' => 'rotulos', 'titulo' => 'Rótulos Processuais', 'icone' => 'tarefa', 'larga' => true])
    <details class="bloco adm-item">
        <summary>Como Funciona</summary>
        <p>Toda movimentação que chega de um tribunal recebe um de três níveis, e o nível decide se e como o cliente é avisado.</p>
        <p><strong>Crítico:</strong> gera prazo ou encerra fase, como publicação, decisão, sentença e trânsito em julgado. Vai por e-mail no mesmo dia.</p>
        <p><strong>Relevante:</strong> informa sem exigir ação imediata, como petição juntada ou conclusos. Entra no resumo.</p>
        <p><strong>Ruído:</strong> burocracia interna do cartório, como remessa e redistribuição. Nunca notifica e fica só na linha do tempo.</p>
        <p class="rt">Frase que o sistema não conhece notifica como Relevante até alguém decidir aqui: avisar demais se corrige, calar custa um prazo.</p>
    </details>
    @if ($pendentesRotulos > 0)
        <p class="adm-aviso at">{{ $pendentesRotulos }} {{ $pendentesRotulos === 1 ? 'frase aguarda classificação e notifica' : 'frases aguardam classificação e notificam' }} como Relevante enquanto isso.</p>
    @endif
    @forelse ($rotulos['rotulos'] as $itemRotulo)
        @php [$nomeNivel, $tomNivel] = $nivelRotulo[$itemRotulo->tier] ?? [$itemRotulo->tier, 'ci']; @endphp
        <section class="bloco adm-item">
            <div class="adm-acoes">
                <span class="chip adm-chip-texto {{ $itemRotulo->origem === 'desconhecido' ? 'at' : 'ok' }}">{{ $itemRotulo->origem === 'desconhecido' ? 'Aguardando' : 'Classificada' }}</span>
                <span class="chip adm-chip-texto {{ $tomNivel }}">{{ $nomeNivel }}</span>
            </div>
            <h3>{{ $itemRotulo->rotulo }}</h3>
            @if ($itemRotulo->exemplo_texto)
                <p class="rt">{{ \Illuminate\Support\Str::limit(\App\Models\MovimentacaoRotulo::mascararDocumentos($itemRotulo->exemplo_texto), 200) }}</p>
            @endif
            <p class="rt">{{ $itemRotulo->visto_count }} {{ (int) $itemRotulo->visto_count === 1 ? 'ocorrência' : 'ocorrências' }}{{ $itemRotulo->primeiro_visto_em ? ' desde '.$itemRotulo->primeiro_visto_em->format('d/m/Y') : '' }}</p>
            <form class="adm-form" method="post" action="{{ route('app.admin.movimentacao-rotulos.classificar') }}">
                @csrf
                <input type="hidden" name="_gaveta" value="rotulos">
                <input type="hidden" name="rotulo" value="{{ $itemRotulo->rotulo }}">
                <div class="adm-campos">
                    <label>Nível
                        <select name="tier">
                            @foreach ($rotulos['tiers'] as $valorTier => $rotuloTier)
                                <option value="{{ $valorTier }}" @selected($itemRotulo->tier === $valorTier)>{{ $rotuloTier }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="odBotao principal">Salvar Nível</button>
                </div>
            </form>
            @if ($itemRotulo->origem === 'triagem')
                <form method="post" action="{{ route('app.admin.movimentacao-rotulos.resetar') }}" data-confirmar="Descartar a decisão e devolver a frase à classificação automática?">
                    @csrf
                    <input type="hidden" name="_gaveta" value="rotulos">
                    <input type="hidden" name="rotulo" value="{{ $itemRotulo->rotulo }}">
                    <button type="submit" class="odBotao">Voltar ao Padrão</button>
                </form>
            @endif
        </section>
    @empty
        <p class="vazio">Nada na fila. Frases aparecem aqui quando uma movimentação não casa com nenhum padrão conhecido, normalmente ao ligar um tribunal novo.</p>
    @endforelse
    @if ($rotulos['rotulos']->isNotEmpty())
        <p class="adm-nota">Mostrando até 300 frases, as pendentes primeiro.</p>
    @endif
@endcomponent
