{{--
    Admin — Fontes: catálogo comercial e saúde operacional da MESMA linha.

    Fusão de `/app/admin/fontes` (preço/publicação) com `/app/admin/integracoes` (status/breaker/
    limiares). A linha responde de uma vez a pergunta do operador: "esta consulta está vendável
    agora, por quanto, e quem decidiu isso?".
--}}
@php
    use App\Models\IntegracaoStatus;
    use App\Support\Dinheiro;

    $tile = function (string $rotulo, $valor, ?string $nota = null, ?string $cor = null) {
        return compact('rotulo', 'valor', 'nota', 'cor');
    };

    $tiles = [
        $tile('Fontes', $resumo['total'], 'catálogo + plataforma'),
        $tile('Publicadas', $resumo['no_catalogo'], 'à venda no seletor'),
        $tile('Com problema', $resumo['problemas'], 'origem instável ou fora', $resumo['problemas'] > 0 ? '#b91c1c' : null),
        $tile('Publicadas e fora', $resumo['vendendo_fora_do_ar'], 'no catálogo, mas bloqueadas', $resumo['vendendo_fora_do_ar'] > 0 ? '#b45309' : null),
        $tile('Sem medição', $resumo['sem_saude'], 'invisíveis ao breaker', $resumo['sem_saude'] > 0 ? '#b45309' : null),
        $tile('Sob automático', $resumo['automaticas'], $resumo['fixadas'].' fixada(s) pelo admin'),
    ];
@endphp

<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">

        <div class="mb-4 sm:mb-6">
            <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Admin — Fontes</h1>
            <p class="text-xs text-gray-500 mt-0.5">
                Preço, publicação e saúde de cada consulta no mesmo lugar. O breaker fecha a fonte sozinho quando a
                origem cai; aqui você vê a evidência, força o estado, calibra os limiares e ajusta o preço.
            </p>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'fontes'])

        @if(session('status') || session('ok'))
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-green-text)">{{ session('status') ?? session('ok') }}</div>
        @endif

        @if($errors->any())
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-red-text)">{{ $errors->first() }}</div>
        @endif

        <div class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Panorama</span>
                @if(! $saudeAtiva)
                    <span class="text-[10px] font-semibold text-white px-2 py-0.5 rounded" style="background-color:#b45309">
                        Detecção automática DESLIGADA (CONSULTAS_SAUDE_ATIVO)
                    </span>
                @endif
            </div>
            <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6">
                @foreach($tiles as $t)
                    <div class="px-4 py-3 border-t border-l border-gray-200 first:border-l-0 md:border-t-0">
                        <div class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">{{ $t['rotulo'] }}</div>
                        <div class="text-lg font-bold" style="color:{{ $t['cor'] ?? 'var(--ui-text)' }}">{{ $t['valor'] }}</div>
                        <div class="text-[11px] text-gray-500 leading-snug">{{ $t['nota'] }}</div>
                    </div>
                @endforeach
            </div>
        </div>

        @foreach($grupos as $grupo)
            {{-- Família sem problema nasce FECHADA: com ~90 fontes, tudo aberto é uma parede. --}}
            <details class="mb-2" @if($grupo['problemas'] > 0) open @endif>
                <summary class="cursor-pointer select-none flex items-center justify-between gap-3 bg-white border border-gray-300 rounded px-4 py-2.5">
                    <span class="flex items-center gap-2 min-w-0">
                        <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color:{{ $grupo['problemas'] > 0 ? '#b45309' : '#047857' }}"></span>
                        <span class="text-[11px] font-semibold uppercase tracking-widest text-gray-600 truncate">{{ $grupo['titulo'] }}</span>
                    </span>
                    <span class="text-[11px] whitespace-nowrap {{ $grupo['problemas'] > 0 ? 'font-semibold text-gray-700' : 'text-gray-400' }}">
                        {{ $grupo['problemas'] > 0 ? $grupo['problemas'].' com problema de '.$grupo['total'] : $grupo['total'].' em ordem' }}
                    </span>
                </summary>

                <div class="space-y-2 mb-4 mt-2">
                    @foreach($grupo['fontes'] as $f)
                        @php
                            $s = $f['status'];
                            $temLimiares = $s !== null && filled($s->limiares);
                        @endphp
                        <details class="bg-white rounded border border-gray-300 overflow-hidden"
                                 @if($f['tem_problema']) open @endif>
                            {{-- Resumo: os dois eixos numa linha. Fechado tem de dizer se vende, por
                                 quanto, e se a origem responde — abrir só para EDITAR. --}}
                            <summary class="cursor-pointer select-none bg-gray-50 px-4 py-2 border-b border-gray-200 flex flex-wrap items-center gap-2">
                                <span class="text-sm font-semibold text-gray-900">{{ $f['nome'] }}</span>
                                <span class="text-[10px] font-mono text-gray-400">{{ $f['chave'] }}</span>

                                @if($f['no_catalogo_comercial'])
                                    <span class="text-[10px] font-semibold px-2 py-0.5 rounded {{ $f['publicada'] ? 'text-white' : 'text-gray-700' }}"
                                          style="background-color:{{ $f['publicada'] ? '#1f2937' : 'var(--ui-surface-strong)' }}">
                                        {{ $f['publicada'] ? 'No catálogo' : 'Fora do catálogo' }}
                                    </span>
                                    <span class="text-[11px] font-semibold text-gray-700">{{ Dinheiro::brl($f['preco']) }}</span>
                                    @if($f['tem_override'])
                                        <span class="text-[10px] font-semibold text-white px-2 py-0.5 rounded" style="background-color:#b45309">Preço customizado</span>
                                    @endif
                                @else
                                    <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-gray-200 text-gray-600">Só monitorada</span>
                                @endif

                                @if($s !== null)
                                    <span class="text-[10px] font-semibold text-white px-2 py-0.5 rounded" style="background-color:{{ $s->cor_hex }}">{{ $s->label }}</span>
                                    <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-gray-200 text-gray-700">{{ $s->origem_label }}</span>
                                    @if($s->fixado())
                                        <span class="text-[10px] font-semibold text-white px-2 py-0.5 rounded" style="background-color:#2563eb">Fixado até {{ $s->fixado_ate->format('d/m H:i') }}</span>
                                    @endif
                                    @if($temLimiares)
                                        <span class="text-[10px] font-semibold text-white px-2 py-0.5 rounded" style="background-color:#b45309">Limiares próprios</span>
                                    @endif
                                @else
                                    <span class="text-[10px] font-semibold text-white px-2 py-0.5 rounded" style="background-color:#b45309">Sem medição</span>
                                @endif

                                {{-- A pausa por env já aparece como procedência do status
                                     ("Pausada por configuração"); repetir aqui dava dois badges
                                     dizendo a mesma coisa. Sobra o caso que NENHUM outro badge
                                     conta: a origem responde, mas a fonte não está pronta para
                                     vender. --}}
                                @if(! $f['pronta'] && ! $f['pausada'])
                                    <span class="text-[10px] font-semibold text-white px-2 py-0.5 rounded" style="background-color:#6b7280">Não vendável (em manutenção)</span>
                                @endif
                            </summary>

                            {{-- UM aviso, não dois. Antes o banner de diagnóstico e o "Evidência:"
                                 do breaker empilhavam dizendo quase a mesma coisa, e o operador lia
                                 dois parágrafos para descobrir um fato só. --}}
                            @php
                                $aviso = null;
                                if ($f['pausada']) {
                                    $aviso = ['Pausada pelo ambiente.', 'A chave está em CONSULTAS_FONTES_PAUSADAS: a consulta não roda nem cobra. Para reabrir, tire a chave do .env e recrie os containers.'];
                                } elseif ($f['vendendo_fora_do_ar']) {
                                    // Não é venda quebrada: `FonteRegistry::indisponivel` barra a
                                    // execução e o alvo recebe INDISPONÍVEL sem cobrança.
                                    $aviso = ['No catálogo, mas a origem está fora.', 'A consulta aparece bloqueada para o usuário: não roda nem cobra. Reabra a fonte ou tire do catálogo.'];
                                } elseif ($f['sem_saude'] && $f['no_catalogo_comercial']) {
                                    $aviso = ['Sem medição de saúde.', 'Esta fonte não tem linha em integracao_statuses: o breaker não a enxerga, e se a origem cair ela continua à venda até alguém perceber.'];
                                }
                            @endphp

                            @php
                                // A evidência do breaker entra DENTRO do mesmo bloco, não empilhada
                                // embaixo: é a resposta do "por quê" que o aviso levanta. Some na
                                // pausa por env, onde ela só repetiria a primeira frase.
                                $evidencia = ! $f['pausada'] ? $s?->motivo_auto : null;
                            @endphp

                            @if($aviso || $evidencia)
                                <div class="px-4 py-2 border-b border-gray-200 text-[12px] text-gray-800" style="background-color:var(--ui-tint-amber-bg)">
                                    @if($aviso)
                                        <span class="font-semibold">{{ $aviso[0] }}</span> {{ $aviso[1] }}
                                    @endif
                                    @if($evidencia)
                                        <span class="{{ $aviso ? 'block mt-1 text-gray-700' : '' }}">
                                            <span class="font-semibold">Por quê:</span> {{ $evidencia }}
                                            @if($s->detectado_em)<span class="text-gray-500">— detectado {{ $s->detectado_em->format('d/m/Y H:i') }}</span>@endif
                                        </span>
                                    @endif
                                </div>
                            @endif

                            {{-- UM form por fonte, mas DUAS decisões separadas e rotuladas: o que
                                 vendemos e por quanto (comercial) × se a origem responde
                                 (disponibilidade). Sete campos soltos numa faixa só não deixavam
                                 claro que preço e breaker são assuntos diferentes.
                                 HTML não permite form aninhado, então "devolver ao automático" é um
                                 segundo submit (name=acao) em vez de um form próprio. --}}
                            <form method="POST" action="{{ route('app.admin.fontes.salvar', $f['chave']) }}" class="p-3 space-y-3">
                                @csrf

                                @if($f['no_catalogo_comercial'])
                                    <fieldset class="border border-gray-200 rounded px-3 pb-3 pt-1">
                                        <legend class="px-1 text-[10px] font-semibold text-gray-500 uppercase tracking-widest">O que vendemos</legend>
                                        {{-- Larguras INLINE de propósito: `grid-cols-[...]` arbitrário do
                                             Tailwind v4 não sai no CSS servido sem `npm run build` e
                                             falha em SILÊNCIO (os campos empilham em coluna única). --}}
                                        <div class="flex flex-wrap items-end gap-3">
                                            <label class="block" style="flex:0 0 9rem">
                                                <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Preço (R$)</span>
                                                <input type="number" step="0.01" min="0" max="9999.99" name="preco"
                                                       value="{{ $f['tem_override'] ? number_format($f['preco'], 2, '.', '') : '' }}"
                                                       placeholder="{{ number_format($f['preco'], 2, '.', '') }}"
                                                       style="height:2.25rem;border:1px solid var(--ui-border)"
                                                       class="mt-1 w-full rounded px-2 text-right text-sm">
                                            </label>
                                            <label class="inline-flex items-center gap-2" style="flex:0 0 auto;height:2.25rem">
                                                <input type="checkbox" name="ativo" value="1" @checked($f['publicada']) class="h-4 w-4 rounded border-gray-300">
                                                <span class="text-[12px] text-gray-700">Aparece no catálogo do usuário</span>
                                            </label>
                                        </div>
                                        <p class="text-[11px] text-gray-500 mt-2">
                                            Aceita {{ $f['tipos_planejados_label'] }}.
                                            @if($f['requer_autenticacao'])Exige GOV.BR, certificado A1 ou conta externa. @endif
                                            @if(! $f['registrada'])Classe Laravel ainda não registrada — não é executável. @endif
                                            Campo de preço vazio usa o padrão do sistema.
                                        </p>
                                    </fieldset>
                                @endif

                                @if($s !== null || $f['no_catalogo_comercial'])
                                    <fieldset class="border border-gray-200 rounded px-3 pb-3 pt-1">
                                        <legend class="px-1 text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Previsão para o usuário</legend>
                                        <div class="flex flex-wrap items-end gap-3">
                                            <label class="block" style="flex:0 0 13rem">
                                                <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Disponível a partir de</span>
                                                <input name="previsao_disponibilidade_em" type="date"
                                                       value="{{ $s?->previsao_disponibilidade_em?->format('Y-m-d') }}"
                                                       style="height:2.25rem;border:1px solid var(--ui-border)"
                                                       class="mt-1 w-full rounded px-2 text-sm">
                                            </label>
                                            <p class="text-[11px] text-gray-500" style="flex:1 1 16rem">
                                                Aparece em `/app/status` somente enquanto a data for hoje ou futura.
                                                Campo vazio ou estimativa vencida não exibe prazo ao usuário.
                                            </p>
                                        </div>
                                    </fieldset>
                                @endif

                                @if($s !== null && $f['pausada'])
                                    {{-- Pausa por env é overlay em MEMÓRIA. Deixar os campos
                                         editáveis fazia o "Salvar" gravar `fora` como decisão
                                         MANUAL — e linha fechada à mão nunca é reaberta pelo
                                         automático, então a fonte morreria mesmo depois de sair do
                                         `.env`. Read-only é a única leitura honesta deste estado. --}}
                                    <fieldset class="border border-gray-200 rounded px-3 pb-3 pt-1" style="background-color:var(--ui-surface-muted)">
                                        <legend class="px-1 text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Disponibilidade — definida pelo ambiente</legend>
                                        <p class="text-[12px] text-gray-600">
                                            Enquanto <span class="font-mono">{{ $f['chave'] }}</span> estiver na lista, o status vem da
                                            configuração: nem você nem o breaker mudam isso por aqui. Preço e publicação acima seguem editáveis.
                                        </p>
                                    </fieldset>
                                @elseif($s !== null)
                                    <fieldset class="border border-gray-200 rounded px-3 pb-3 pt-1">
                                        <legend class="px-1 text-[10px] font-semibold text-gray-500 uppercase tracking-widest">A origem responde?</legend>
                                        <div class="flex flex-wrap items-end gap-3">
                                            <label class="block" style="flex:0 0 13rem">
                                                <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Status</span>
                                                <select name="status" aria-label="Status de {{ $f['nome'] }}"
                                                        style="height:2.25rem;border:1px solid var(--ui-border)" class="mt-1 w-full rounded text-sm">
                                                    @foreach($statusesValidos as $sv)
                                                        <option value="{{ $sv }}" @selected($s->status === $sv)>{{ $statusLabels[$sv] ?? $sv }}</option>
                                                    @endforeach
                                                </select>
                                            </label>
                                            <label class="block min-w-0" style="flex:1 1 14rem">
                                                <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Mensagem ao usuário</span>
                                                <input name="mensagem" maxlength="500" value="{{ $s->mensagem }}" placeholder="Opcional"
                                                       style="height:2.25rem;border:1px solid var(--ui-border)" class="mt-1 w-full min-w-0 rounded px-2 text-sm">
                                            </label>
                                            <label class="block" style="flex:0 0 11rem">
                                                <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Congelar por (min)</span>
                                                <input name="fixar_minutos" type="number" min="0" max="10080"
                                                       value="{{ $s->fixado() ? (int) now()->diffInMinutes($s->fixado_ate) : '' }}"
                                                       placeholder="vazio = não congela" style="height:2.25rem;border:1px solid var(--ui-border)"
                                                       class="mt-1 w-full rounded px-2 text-sm">
                                            </label>
                                        </div>
                                        <p class="text-[11px] text-gray-500 mt-2">
                                            Salvar aqui marca a decisão como sua: o automático deixa de reabrir esta fonte sozinho.
                                            Congelar impede o automático de mexer nela em qualquer direção pelo tempo informado.
                                        </p>
                                    </fieldset>

                                    <details class="border border-gray-200 rounded">
                                        <summary class="cursor-pointer select-none px-3 py-2 text-[12px] text-gray-700 hover:bg-gray-50 flex items-center justify-between">
                                            <span><span class="font-semibold">Limiares desta fonte</span>
                                                <span class="text-gray-500">— {{ $temLimiares ? 'calibrada à parte' : 'usando os globais' }}</span></span>
                                            <span class="text-gray-400">▾</span>
                                        </summary>
                                        <div class="px-3 pb-3 pt-1 border-t border-gray-200">
                                            <p class="text-[11px] text-gray-500 mb-2">
                                                Campo vazio usa o valor global. Serve para origem sabidamente instável, sem afrouxar o catálogo inteiro.
                                            </p>
                                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                                @foreach($limiaresEditaveis as $chaveLimiar)
                                                    <label class="block">
                                                        <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">{{ $rotuloLimiar[$chaveLimiar] ?? $chaveLimiar }}</span>
                                                        <input name="limiares[{{ $chaveLimiar }}]" type="number" min="0" max="86400"
                                                               value="{{ data_get($s->limiares, $chaveLimiar) }}"
                                                               placeholder="global: {{ $limiaresGlobais[$chaveLimiar] }}"
                                                               style="border:1px solid var(--ui-border)" class="mt-1 w-full rounded px-2 py-1 text-sm">
                                                    </label>
                                                @endforeach
                                            </div>
                                        </div>
                                    </details>
                                @endif

                                @php
                                    // Sem campo editável não há o que salvar: um botão que só recarrega
                                    // a página faz o operador duvidar se a ação funcionou.
                                    $temEdicao = $f['no_catalogo_comercial'] || $s !== null;
                                @endphp
                                <div class="flex flex-wrap items-center gap-2 pt-1">
                                    @if($temEdicao)
                                        <button type="submit" name="acao" value="salvar"
                                                class="text-white text-sm px-5 rounded hover:opacity-90 cursor-pointer"
                                                style="background-color:#111827;height:2.25rem">Salvar</button>
                                    @endif

                                    {{-- Escondido na pausa por env: o botão não desfaz a pausa (ela
                                         vem do `.env`), e oferecê-lo prometia uma ação que o
                                         servidor recusa. --}}
                                    @if($s !== null && ! $f['pausada'] && ($s->origem !== IntegracaoStatus::ORIGEM_AUTO || $s->fixado()))
                                        <button type="submit" name="acao" value="automatizar"
                                                class="text-[12px] font-semibold px-3 rounded border border-gray-300 text-gray-700 hover:bg-gray-50 cursor-pointer"
                                                style="height:2.25rem">Devolver ao controle automático</button>
                                        <span class="text-[11px] text-gray-500">reabre, solta o congelamento e zera os votos acumulados</span>
                                    @endif
                                </div>

                                @if($f['falhas']->isNotEmpty() || $f['transicoes']->isNotEmpty())
                                    <details class="border border-gray-200 rounded">
                                        <summary class="cursor-pointer select-none px-3 py-2 text-[12px] text-gray-700 hover:bg-gray-50 flex items-center justify-between">
                                            <span><span class="font-semibold">Trilha (7 dias)</span>
                                                <span class="text-gray-500">— {{ $f['falhas']->count() }} falha(s), {{ $f['transicoes']->count() }} mudança(s) de status</span></span>
                                            <span class="text-gray-400">▾</span>
                                        </summary>
                                        <div class="px-3 pb-3 pt-2 border-t border-gray-200 overflow-x-auto">
                                            @if($f['transicoes']->isNotEmpty())
                                                <div class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Mudanças de status</div>
                                                <table class="w-full text-[12px] mb-3">
                                                    <tbody>
                                                    @foreach($f['transicoes'] as $t)
                                                        <tr class="border-b border-gray-100">
                                                            <td class="py-1 pr-3 text-gray-500 whitespace-nowrap">{{ $t->created_at?->format('d/m H:i') }}</td>
                                                            <td class="py-1 pr-3 whitespace-nowrap">{{ $statusLabels[$t->status_de] ?? $t->status_de }} → <span class="font-semibold">{{ $statusLabels[$t->status_para] ?? $t->status_para }}</span></td>
                                                            <td class="py-1 text-gray-600">{{ $t->motivo }}</td>
                                                        </tr>
                                                    @endforeach
                                                    </tbody>
                                                </table>
                                            @endif

                                            @if($f['falhas']->isNotEmpty())
                                                <div class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Últimas falhas</div>
                                                <table class="w-full text-[12px]">
                                                    <thead>
                                                    <tr class="text-gray-400 text-[10px] uppercase tracking-wide">
                                                        <th class="text-left font-semibold py-1 pr-3">Quando</th>
                                                        <th class="text-left font-semibold py-1 pr-3">Código</th>
                                                        <th class="text-left font-semibold py-1 pr-3">Faturada</th>
                                                        <th class="text-left font-semibold py-1">Alvo</th>
                                                    </tr>
                                                    </thead>
                                                    <tbody>
                                                    @foreach($f['falhas'] as $ev)
                                                        <tr class="border-b border-gray-100">
                                                            <td class="py-1 pr-3 text-gray-500 whitespace-nowrap">{{ $ev->created_at?->format('d/m H:i:s') }}</td>
                                                            <td class="py-1 pr-3 font-mono">{{ $ev->codigo }}</td>
                                                            <td class="py-1 pr-3">
                                                                {{-- Faturada = a origem respondeu: não vota no breaker. --}}
                                                                <span class="text-[10px] font-semibold text-white px-2 py-0.5 rounded" style="background-color:{{ $ev->billable ? '#b45309' : '#6b7280' }}">
                                                                    {{ $ev->billable ? 'Sim — não vota' : 'Não — vota' }}
                                                                </span>
                                                            </td>
                                                            <td class="py-1 font-mono text-gray-600">{{ $ev->alvo_mascarado }}</td>
                                                        </tr>
                                                    @endforeach
                                                    </tbody>
                                                </table>
                                            @endif
                                        </div>
                                    </details>
                                @endif
                            </form>
                        </details>
                    @endforeach
                </div>
            </details>
        @endforeach
    </div>
</div>
