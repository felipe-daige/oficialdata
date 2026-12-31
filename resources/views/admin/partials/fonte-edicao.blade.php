{{--
    Painel de edição de UMA fonte (comercial × disponibilidade + trilha).

    Vem inline no índice só para a fonte com problema (que já nasce aberta); as demais o buscam em
    `GET /app/admin/fontes/{chave}/edicao` ao abrir a linha. Com ~280 fontes, montar todos os
    forms e trilhas de uma vez fazia o índice pesar ~4 MB de HTML.
--}}
@php
    $s = $f['status'];
    $temLimiares = $s !== null && filled($s->limiares);

    // UM aviso, não dois: o banner de diagnóstico e o "Por quê" do breaker
    // dividem o mesmo bloco.
    $aviso = null;
    if ($f['pausada']) {
        $aviso = ['Pausada pelo ambiente.', 'A chave está em CONSULTAS_FONTES_PAUSADAS: a consulta não roda nem cobra. Para reabrir, tire a chave do .env e recrie os containers.'];
    } elseif ($f['vendendo_fora_do_ar']) {
        // Não é venda quebrada: `FonteRegistry::indisponivel` barra a execução e
        // o alvo recebe INDISPONÍVEL sem cobrança.
        $aviso = ['No catálogo, mas a origem está fora.', 'A consulta aparece bloqueada para o usuário: não roda nem cobra. Reabra a fonte ou tire do catálogo.'];
    } elseif ($f['sem_saude'] && $f['no_catalogo_comercial']) {
        $aviso = ['Sem medição de saúde.', 'Esta fonte não tem linha em integracao_statuses: o breaker não a enxerga, e se a origem cair ela continua à venda até alguém perceber.'];
    }
    // Some na pausa por env, onde só repetiria a primeira frase.
    $evidencia = ! $f['pausada'] ? $s?->motivo_auto : null;

    // Sem campo editável não há o que salvar: um botão que só recarrega a página
    // faz o operador duvidar se a ação funcionou.
    $temEdicao = $f['no_catalogo_comercial'] || $s !== null;
    $podeAutomatizar = $s !== null && ! $f['pausada'] && ($s->origem !== \App\Models\IntegracaoStatus::ORIGEM_AUTO || $s->fixado());
@endphp
<dl class="ac-note" style="margin:12px 0">
    <dt>Chave Comercial</dt><dd>{{ $f['chave'] }}</dd>
    <dt>Execução Configurada</dt><dd>{{ $f['provider'] ?? 'Sem Execução Registrada' }}</dd>
    <dt>Controle da Disponibilidade</dt><dd>{{ $s?->origem_label ?? 'Sem Decisão Registrada' }}</dd>
</dl>
<p class="ac-note">Caminhos diretos podem depender do alvo e da configuração. Confira a execução efetiva na trilha. Disponibilidade não comprova homologação integral.</p>

@if($aviso || $evidencia)
    <div class="af-alerta">
        @if($aviso)
            <strong>{{ $aviso[0] }}</strong> {{ $aviso[1] }}
        @endif
        @if($evidencia)
            <span class="{{ $aviso ? 'block mt-1' : '' }}">
                <strong>Por quê:</strong> {{ $evidencia }}
                @if($s->detectado_em)<span class="af-sub">, detectado {{ $s->detectado_em->format('d/m/Y H:i') }}</span>@endif
            </span>
        @endif
    </div>
@endif

{{-- UM form por fonte, DUAS decisões rotuladas: o que vendemos (comercial)
     × se a origem responde (disponibilidade). HTML não permite form
     aninhado, então "devolver ao automático" é um segundo submit
     (name=acao) em vez de um form próprio. --}}
<form method="POST" action="{{ route('app.admin.fontes.salvar', $f['chave']) }}" class="af-form" data-form-fonte>
    @csrf
    @if ($noAdminNovo ?? false)
        <input type="hidden" name="_gaveta" value="editar-fonte">
    @endif
    @if(request()->boolean('_console') || ($noAdminNovo ?? false))
        <input type="hidden" name="_console" value="1">
        <input type="hidden" name="_retorno_q" value="{{ request('q') }}">
        <input type="hidden" name="_retorno_estado" value="{{ request('estado') }}">
        <input type="hidden" name="_retorno_page" value="{{ request('page',1) }}">
    @endif

    <div class="af-colunas {{ $s !== null ? 'af-colunas--duas' : '' }}">
        @if($f['no_catalogo_comercial'] || $s !== null)
            <div class="flex flex-col gap-3 min-w-0">
                @if($f['no_catalogo_comercial'])
                    <section class="af-bloco">
                        <h3>O que Vendemos
                            <small>Aceita {{ $f['tipos_planejados_label'] }}.
                                @if($f['requer_autenticacao'])Exige GOV.BR, certificado A1 ou conta externa. @endif
                                @if(! $f['registrada'])Classe Laravel ainda não registrada, não é executável. @endif
                            </small>
                        </h3>
                        <div class="af-campos af-campos--2">
                            <label class="af-campo">
                                <span>Preço (R$)</span>
                                <input type="number" step="0.01" min="0" max="9999.99" name="preco" inputmode="decimal"
                                       value="{{ $f['tem_override'] ? number_format($f['preco'], 2, '.', '') : '' }}"
                                       placeholder="{{ number_format($f['preco'], 2, '.', '') }} (padrão)"
                                       class="af-input af-input--num">
                            </label>
                            <label class="af-switch">
                                <input type="checkbox" name="ativo" value="1" @checked($f['publicada'])>
                                <span class="af-switch__trilho" aria-hidden="true"></span>
                                <span>Aparece no Catálogo do Usuário</span>
                            </label>
                        </div>
                        <p class="af-ajuda">Preço vazio usa o padrão do sistema.</p>
                        <div class="af-campo">
                            @unless($f['somente_admin'])
                                <input type="hidden" name="restrita" value="{{ (int) $f['restrita'] }}">
                            @endunless
                            <div style="display:flex;align-items:center;gap:12px">
                                <button type="button" class="odChave" role="switch" aria-label="Restrita"
                                        aria-checked="{{ $f['restrita'] ? 'true' : 'false' }}"
                                        data-chave-restrita @disabled($f['somente_admin'])></button>
                                <span>Restrita</span>
                            </div>
                            <p class="af-ajuda">Só contas liberadas consultam. As outras veem a consulta com o botão Pedir Acesso. Vale também na API.</p>
                            @if($f['somente_admin'])
                                <p class="af-ajuda">Consulta reservada a administradores.</p>
                            @elseif($f['restrita'])
                                <p class="af-alerta" data-aviso-restrita role="status" hidden>Todas as contas vão poder consultar.</p>
                            @endif
                        </div>
                        @if(!empty($f['custo_sigef']))
                            @php($custoSigef = $f['custo_sigef'])
                            <div class="af-alerta">
                                <strong>Fonte própria OficialData: INCRA/SIGEF</strong>
                                <p>Origem gratuita, sem chamada InfoSimples. Provider: {{ $custoSigef['provedor'] }}.</p>
                                <p><strong>Custo do captcha (2Captcha):</strong>
                                    USD {{ number_format($custoSigef['captcha']['por_tarefa_usd'], 3, '.', '') }} por tarefa concluída;
                                    até {{ $custoSigef['captcha']['max_tarefas'] }} tarefas por tentativa
                                    (referência de até USD {{ number_format($custoSigef['captcha']['por_tarefa_usd'] * $custoSigef['captcha']['max_tarefas'], 3, '.', '') }}).
                                    Sem classificação paga, USD 0. Falhas também podem consumir tarefas.
                                </p>
                                <p><strong>Base comercial para cobrança ao custo:</strong>
                                    R$ {{ number_format($custoSigef['base_cobranca'], 2, ',', '.') }}.
                                    O custo operacional completo em reais ainda não foi homologado; essa base não significa operação sem custo.
                                    O preço de venda é o campo acima, sujeito ao plano e ao acordo da conta.
                                </p>
                                <p class="af-ajuda" style="font-size: 14px">Medição: {{ $custoSigef['captcha']['medido_em'] }}. Custos por execução: docs/provedores/incra/sigef-smokes.md.</p>
                            </div>
                        @endif
                    </section>
                @endif

                <section class="af-bloco">
                    <h3>Previsão para o Usuário
                        <small>Aparece em /app/status só enquanto a data for hoje ou futura.</small>
                    </h3>
                    <label class="af-campo">
                        <span>Disponível a Partir de</span>
                        <input name="previsao_disponibilidade_em" type="date"
                               value="{{ $s?->previsao_disponibilidade_em?->format('Y-m-d') }}"
                               class="af-input" style="max-width:14rem">
                    </label>
                    <p class="af-ajuda">Vazio ou vencido: nenhum prazo é exibido ao usuário.</p>
                </section>
            </div>
        @endif

        @if($s !== null && $f['pausada'])
            {{-- Pausa por env é overlay em MEMÓRIA. Campos editáveis faziam o
                 "Salvar" gravar `fora` como decisão MANUAL — e linha fechada à
                 mão nunca é reaberta pelo automático. Read-only é a única
                 leitura honesta deste estado. --}}
            <section class="af-bloco af-bloco--mudo">
                <h3>Disponibilidade: Definida pelo Ambiente</h3>
                <p class="af-ajuda">
                    Enquanto <span class="font-mono">{{ $f['chave'] }}</span> estiver na lista, o status vem da
                    configuração: nem você nem o breaker mudam isso por aqui. Preço e publicação seguem editáveis.
                </p>
            </section>
        @elseif($s !== null)
            <section class="af-bloco">
                <h3>A Origem Responde?
                    <small>Salvar marca a decisão como sua: o automático deixa de reabrir esta fonte sozinho.</small>
                </h3>
                <div class="af-campos af-campos--2">
                    <label class="af-campo">
                        <span>Status</span>
                        <select name="status" aria-label="Status de {{ $f['nome'] }}" class="af-select">
                            @foreach($statusesValidos as $sv)
                                <option value="{{ $sv }}" @selected($s->status === $sv)>{{ $statusLabels[$sv] ?? $sv }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="af-campo">
                        <span>Congelar por (Min)</span>
                        <input name="fixar_minutos" type="number" min="0" max="10080" inputmode="numeric"
                               value="{{ $s->fixado() ? (int) now()->diffInMinutes($s->fixado_ate) : '' }}"
                               placeholder="vazio = não congela" class="af-input af-input--num">
                    </label>
                    <label class="af-campo af-campo--largo">
                        <span>Mensagem ao Usuário</span>
                        <input name="mensagem" maxlength="500" value="{{ $s->mensagem }}" placeholder="Opcional" class="af-input">
                    </label>
                </div>
                <p class="af-ajuda">Congelar impede o automático de mexer nela, em qualquer direção, pelo tempo informado.</p>

                <details class="af-sub-det">
                    <summary>
                        <span><span class="font-semibold">Limiares Desta Fonte</span>
                            <span class="af-sub">, {{ $temLimiares ? 'calibrada à parte' : 'usando os globais' }}</span></span>
                        <svg width="16" height="16" class="af-chevron" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                    </summary>
                    <div class="af-sub-det__corpo">
                        <p class="af-ajuda">Vazio usa o valor global. Serve para origem sabidamente instável, sem afrouxar o catálogo inteiro.</p>
                        <div class="af-campos af-campos--3">
                            @foreach($limiaresEditaveis as $chaveLimiar)
                                <label class="af-campo">
                                    <span>{{ $rotuloLimiar[$chaveLimiar] ?? $chaveLimiar }}</span>
                                    <input name="limiares[{{ $chaveLimiar }}]" type="number" min="0" max="86400" inputmode="numeric"
                                           value="{{ data_get($s->limiares, $chaveLimiar) }}"
                                           placeholder="global: {{ $limiaresGlobais[$chaveLimiar] }}"
                                           class="af-input af-input--num">
                                </label>
                            @endforeach
                        </div>
                    </div>
                </details>
            </section>
        @endif
    </div>

    @if($temEdicao || $podeAutomatizar)
        <div class="af-acoes">
            @if($temEdicao)
                <button data-admin-button="primary" type="submit" name="acao" value="salvar" class="af-btn af-btn--primario">Salvar Alterações</button>
            @endif
            {{-- Escondido na pausa por env: o botão não desfaz a pausa, e
                 oferecê-lo prometia uma ação que o servidor recusa. --}}
            @if($podeAutomatizar)
                <button data-admin-button="secondary" type="submit" name="acao" value="automatizar" class="af-btn af-btn--sec">Devolver ao Controle Automático</button>
                <span class="af-ajuda">reabre, solta o congelamento e zera os votos acumulados</span>
            @endif
        </div>
    @endif

    @if($f['falhas']->isNotEmpty() || $f['transicoes']->isNotEmpty())
        <details class="af-sub-det">
            <summary>
                <span><span class="font-semibold">Trilha (7 Dias)</span>
                    <span class="af-sub">, {{ $f['falhas']->count() }} falha(s), {{ $f['transicoes']->count() }} mudança(s) de status</span></span>
                <svg width="16" height="16" class="af-chevron" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
            </summary>
            <div class="af-sub-det__corpo af-rolagem">
                @if($f['transicoes']->isNotEmpty())
                    <div class="text-sm font-semibold">Mudanças de status</div>
                    <table class="af-trilha">
                        <tbody>
                        @foreach($f['transicoes'] as $t)
                            <tr>
                                <td class="af-sub whitespace-nowrap">{{ $t->created_at?->format('d/m H:i') }}</td>
                                <td class="whitespace-nowrap">{{ $statusLabels[$t->status_de] ?? $t->status_de }} → <span class="font-semibold">{{ $statusLabels[$t->status_para] ?? $t->status_para }}</span></td>
                                <td class="af-sub" style="min-width:12rem">{{ $t->motivo }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif

                @if($f['falhas']->isNotEmpty())
                    <div class="text-sm font-semibold">Últimas falhas</div>
                    <table class="af-trilha">
                        <thead>
                        <tr><th>Quando</th><th>Código</th><th>Faturada</th><th>Alvo</th></tr>
                        </thead>
                        <tbody>
                        @foreach($f['falhas'] as $ev)
                            <tr>
                                <td class="af-sub whitespace-nowrap">{{ $ev->created_at?->format('d/m H:i:s') }}</td>
                                <td class="mono">{{ $ev->codigo }}</td>
                                <td>
                                    {{-- Faturada = a origem respondeu: não vota no breaker. --}}
                                    <span class="af-flag {{ $ev->billable ? 'af-flag--amber' : 'af-flag--cinza' }}">
                                        {{ $ev->billable ? 'Sim, Não Vota' : 'Não, Vota' }}
                                    </span>
                                </td>
                                <td class="mono af-sub whitespace-nowrap">{{ $ev->alvo_mascarado }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </details>
    @endif
</form>
