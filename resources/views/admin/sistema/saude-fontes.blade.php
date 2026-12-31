{{--
    Gaveta saude-fontes: as fontes em que a máquina não manda sozinha (status definido à mão ou
    limiares próprios), com os formulários de /app/admin/integracoes: status, limiares e devolver ao
    controle automático. _fonte diz em qual formulário o texto digitado volta depois de um erro.
--}}
@use('App\Models\IntegracaoStatus')
@php
    $tomStatus = [
        IntegracaoStatus::STATUS_OPERACIONAL => 'ok',
        IntegracaoStatus::STATUS_DEGRADADO => 'at',
        IntegracaoStatus::STATUS_FORA => 'rs',
        IntegracaoStatus::STATUS_MANUTENCAO => 'at',
    ];
    $velhoFonte = fn (int $id, string $campo, $padrao = null) => old('_gaveta') === 'saude-fontes' && (string) old('_fonte') === (string) $id ? old($campo, $padrao) : $padrao;
@endphp
@component('admin.partials.gaveta', ['id' => 'saude-fontes', 'titulo' => 'Saúde das Fontes', 'icone' => 'alerta', 'larga' => true])
    <p class="adm-nota">Aqui ficam as fontes com status definido à mão ou com limiares próprios. As outras seguem o controle automático e se ajustam pela ficha da fonte, na aba Fontes.</p>
    @forelse ($saude['fontes'] as $fonte)
        @php
            $voltouAqui = old('_gaveta') === 'saude-fontes' && (string) old('_fonte') === (string) $fonte->id;
            // Pausa por env (overlay): status e automático ficam travados, como no editor da fonte.
            $pausada = $fonte->origem === IntegracaoStatus::ORIGEM_ENV;
            $podeAutomatizar = ! $pausada && ($fonte->origem !== IntegracaoStatus::ORIGEM_AUTO || $fonte->fixado());
        @endphp
        <section class="bloco adm-item">
            <div class="adm-acoes">
                <span class="chip adm-chip-texto {{ $tomStatus[$fonte->status] ?? 'ci' }}">{{ $saude['statusLabels'][$fonte->status] ?? $fonte->status }}</span>
                @if ($pausada)
                    <span class="chip adm-chip-texto ci">Pausada pelo Servidor</span>
                @endif
                @if (filled($fonte->limiares))
                    <span class="chip adm-chip-texto az">Limiares Próprios</span>
                @endif
            </div>
            <h3>{{ $fonte->nome }}</h3>
            <p class="rt">{{ implode('. ', array_filter([
                $fonte->origem_label,
                $fonte->fixado() ? 'Congelada até '.\App\Support\HoraBr::de($fonte->fixado_ate) : null,
                filled($fonte->mensagem) ? 'Mensagem ao Usuário: '.$fonte->mensagem : null,
            ])) }}.</p>

            @if ($pausada)
                <p class="adm-aviso at">A pausa vem da configuração do servidor (CONSULTAS_FONTES_PAUSADAS). Status e controle automático ficam travados até a fonte reabrir lá; mudar aqui viraria decisão manual que o automático não reabre.</p>
            @else
            <details class="adm-item" @if ($voltouAqui && old('status') !== null) open @endif>
                <summary>Status</summary>
                <form class="adm-form" method="post" action="{{ route('app.admin.integracoes.update', $fonte) }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_gaveta" value="saude-fontes">
                    <input type="hidden" name="_fonte" value="{{ $fonte->id }}">
                    <div class="adm-dois">
                        <label>Status
                            <select name="status">
                                @foreach (IntegracaoStatus::statusesValidos() as $valorStatus)
                                    <option value="{{ $valorStatus }}" @selected($velhoFonte($fonte->id, 'status', $fonte->status) === $valorStatus)>{{ $saude['statusLabels'][$valorStatus] ?? $valorStatus }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Congelar por, em Minutos
                            <input type="number" name="fixar_minutos" min="0" max="10080" inputmode="numeric" placeholder="Vazio não congela"
                                value="{{ $velhoFonte($fonte->id, 'fixar_minutos', $fonte->fixado() ? (int) now()->diffInMinutes($fonte->fixado_ate) : null) }}">
                        </label>
                    </div>
                    <label>Mensagem ao Usuário, Opcional
                        <input type="text" name="mensagem" maxlength="500" value="{{ $velhoFonte($fonte->id, 'mensagem', $fonte->mensagem) }}">
                    </label>
                    <span class="adm-ajuda">Salvar marca a decisão como sua: o automático deixa de reabrir a fonte sozinho. Congelar impede o automático de mexer nela, nas duas direções, pelo tempo informado.</span>
                    <div class="adm-acoes"><button type="submit" class="odBotao principal">Salvar Status</button></div>
                </form>
            </details>
            @endif

            <details class="adm-item" @if ($voltouAqui && old('status') === null) open @endif>
                <summary>Limiares Desta Fonte</summary>
                <form class="adm-form" method="post" action="{{ route('app.admin.integracoes.limiares', $fonte) }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_gaveta" value="saude-fontes">
                    <input type="hidden" name="_fonte" value="{{ $fonte->id }}">
                    <p class="adm-ajuda">Vazio usa o valor global. Serve para origem sabidamente instável, sem afrouxar o catálogo inteiro.</p>
                    <div class="adm-dois">
                        @foreach (IntegracaoStatus::LIMIARES_EDITAVEIS as $chaveLimiar)
                            <label>{{ $saude['rotulos'][$chaveLimiar] ?? $chaveLimiar }}
                                <input type="number" name="{{ $chaveLimiar }}" min="0" max="86400" inputmode="numeric" placeholder="Global: {{ $saude['globais'][$chaveLimiar] }}"
                                    value="{{ $velhoFonte($fonte->id, $chaveLimiar, data_get($fonte->limiares, $chaveLimiar)) }}">
                            </label>
                        @endforeach
                    </div>
                    <div class="adm-acoes"><button type="submit" class="odBotao principal">Salvar Limiares</button></div>
                </form>
            </details>

            @if ($podeAutomatizar)
                <form method="post" action="{{ route('app.admin.integracoes.automatizar', $fonte) }}" data-confirmar="Devolver {{ $fonte->nome }} ao controle automático? Reabre, solta o congelamento e zera os votos acumulados.">
                    @csrf
                    <input type="hidden" name="_gaveta" value="saude-fontes">
                    <button type="submit" class="odBotao">Devolver ao Controle Automático</button>
                </form>
            @endif
        </section>
    @empty
        <p class="vazio">Todas as fontes seguem o controle automático, com os limiares globais.</p>
    @endforelse
    @slot('rodape')
        <a class="odBotao" href="{{ route('app.admin.fontes') }}">Abrir Fontes</a>
    @endslot
@endcomponent
