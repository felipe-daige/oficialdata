<x-abas-pagina familia="processos" atual="monitorados" :cabecalho="false" class="px-4 pt-4 sm:px-6" />
@php
    /**
     * Painel do monitoramento processual.
     *
     * A busca central abre a tela. Abaixo dela, preservar os sinais que EXIGEM AÇÃO: prazo correndo,
     * movimentação não lida, processo que movimentou sem assinatura. Depois vem a carteira paga e,
     * só no fim, o comércio (faixa de preço e porta do acervo).
     *
     * **Reformulada em 2026-08-10.** Antes eram 4 tiles, a faixa de preço e um botão para o acervo:
     * ~350px de conteúdo numa tela de 1400px, sem UM processo à vista. Repetia o acervo em números
     * ("82 conhecidos, 3 em monitoramento" aparecia duas vezes) e calava sobre os três sinais
     * acima, que só existiam na outra tela — inclusive o mais caro deles, o prazo.
     *
     * Continua NÃO sendo o acervo: teto fixo por bloco, sem filtro e sem paginação. "Onde está o
     * processo do cliente X" é a pergunta de `/app/processos/acervo`, que tem busca e ordenação.
     */
    $totaisTopo = $totaisTopo ?? ['monitorados' => 0, 'nao_vistas' => 0, 'travados' => 0];
    $travados = (int) ($totaisTopo['travados'] ?? 0);
    $clientes = $clientes ?? collect();
    $precoVarredura = $precoVarredura ?? \App\Models\Processo::PRECO_VARREDURA;
    // "mês" no Gratuito (mensalidade por processo, 2026-10-08); "verificação" nos demais.
    $unidadeVarredura = $unidadeVarredura ?? app(\App\Services\Monitoramento\PrecoMonitoramento::class)->unidadeDe(auth()->user());
    $saldo = $saldo ?? 0;
    $fontesBusca = $fontesBusca ?? [];
    $totalAcervo = $totalAcervo ?? 0;
    $partesComNovidade = $partesComNovidade ?? 0;
    $monitorados = $monitorados ?? collect();
    $ultimas = $ultimas ?? collect();
    $prazos = $prazos ?? collect();
    $agenda = $agenda ?? ['itens' => collect(), 'total' => 0, 'descobertos' => 0];
    $naoVistas = $naoVistas ?? collect();
    $gruposTravados = $gruposTravados ?? [];
    $pausados = (int) ($pausados ?? 0);

    $hoje = now()->startOfDay();

    // O bloco de ação só existe se houver ação. Sem isto a tela abriria com uma moldura âmbar
    // vazia — alarme sem conteúdo é o que ensina o usuário a ignorar a cor.
    $temAcao = $pausados > 0
        || $agenda['itens']->isNotEmpty()
        || $naoVistas->isNotEmpty()
        || $travados > 0;

    // Saldo abaixo de um mês de carteira não é curiosidade contábil: quando ele zera o
    // monitoramento PAUSA, e pausa em produto de prazo é o risco jurídico do negócio.
    // A régua é o mensal, não a carteira × preço cheio: no preço por processo/mês a cota inclusa do
    // plano já sai de graça, e no caminho por verificação carteira grande e dormente gasta uma
    // fração do que a multiplicação sugeriria. Alarmar nos dois casos seria pedir recarga que o
    // cliente não precisa.
    $saldoCurto = ($mensalEstimado ?? 0) > 0 && $saldo < ($mensalEstimado ?? 0);
@endphp

<div class="min-h-screen bg-gray-100">
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8 processos-painel" id="processos-page">


    <link rel="stylesheet" href="{{ asset('css/acervo-tabela.css') }}?v={{ filemtime(public_path('css/acervo-tabela.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/processos-painel.css') }}?v={{ filemtime(public_path('css/processos-painel.css')) }}">
    @php
        // Redesenho de 2026-10-25 (mockup "Painel ideal"): o que pede ação no alto, a carteira na
        // tabela do acervo. Spec: docs/produtos/monitoramento-processos/README.md#painel-em-tabela--25102026
        $processosDaAgenda = $processosDaAgenda ?? collect();
        $prazosAbertos = (int) ($agenda['total'] ?? 0);
        $naoVistasTotal = (int) ($totaisTopo['nao_vistas'] ?? 0);
        $temPrecisa = $agenda['itens']->isNotEmpty() || $naoVistas->isNotEmpty() || $travados > 0;
        $seta = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>';
    @endphp

    {{-- Topo: título e, abaixo, a mesma caixa única do acervo (27/10/2026). Os links "Colar vários
         números" e "Tribunais e cobertura" saíram: lista colada na caixa abre o lote, e a cobertura
         é o link da própria caixa. --}}
    <header class="processos-entrada painel-topo">
        <div class="painel-topo__titulo">
            <h1 id="processos-titulo">Processos</h1>
            <p>{{ $totaisTopo['monitorados'] }} {{ $totaisTopo['monitorados'] === 1 ? 'monitorado' : 'monitorados' }}@if($verificadoRef ?? null) · última varredura {{ $verificadoRef->format('d/m, H:i') }}@endif</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if(\App\Services\Monitoramento\Estudio\CarteiraEstudio::permitido())
                <a href="{{ route('app.processos.studio.index') }}" class="painel-topo__avisos">Abrir Estúdio</a>
            @endif
            <a href="{{ route('app.processos.avisos') }}" data-link data-no-active class="painel-topo__avisos">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
                Configurar avisos
            </a>
        </div>
    </header>
    <x-processos.caixa-adicionar :fontes-busca="$fontesBusca" />

    {{-- Pausa: silêncio indistinguível de "nada aconteceu" é o defeito mais caro do produto. --}}
    @if($pausados > 0)
        <div class="painel-aviso painel-aviso--pausa">
            <p><strong>{{ $pausados }} {{ $pausados === 1 ? 'processo monitorado está PAUSADO' : 'processos monitorados estão PAUSADOS' }}</strong>
                <span>Novas movimentações não serão recebidas durante a pausa.</span></p>
            <a href="{{ route('app.processos.acervo', ['filtro' => 'monitorados', 'modo' => 'lista']) }}" data-link data-no-active>Ver quais</a>
        </div>
    @endif
    @if($saldoCurto)
        <div class="painel-aviso painel-aviso--saldo">
            <p>O saldo de <strong>{{ \App\Support\Dinheiro::brl($saldo) }}</strong> não cobre o próximo mês estimado de monitoramento.</p>
            <a href="{{ url('/app/saldo') }}" data-link data-no-active>Adicionar saldo</a>
        </div>
    @endif

    <div class="painel-numeros">
        <a href="{{ route('app.prazos') }}" data-link data-no-active class="painel-numero painel-numero--prazo {{ $prazosAbertos === 0 ? 'painel-numero--zero' : '' }}">
            <span>Prazos em aberto</span><strong>{{ $prazosAbertos }}</strong>
        </a>
        <a href="{{ route('app.processos.acervo', ['filtro' => 'movimentados', 'modo' => 'lista']) }}" data-link data-no-active class="painel-numero painel-numero--novas {{ $naoVistasTotal === 0 ? 'painel-numero--zero' : '' }}">
            <span>Novidades que você não viu</span><strong>{{ $naoVistasTotal }}</strong>
        </a>
        <a href="{{ route('app.processos.acervo', ['filtro' => 'travados', 'modo' => 'lista']) }}" data-link data-no-active data-marcar-travados class="painel-numero painel-numero--travados {{ $travados === 0 ? 'painel-numero--zero' : '' }}">
            <span>Movimentaram sem acompanhamento</span><strong>{{ $travados }}</strong>
        </a>
    </div>

    {{-- ═══ Precisa de você ═══ Prazos (só de processo coberto), novidades não lidas e o que
         movimentou sem assinatura. Cada parte só aparece com conteúdo. --}}
    <section class="painel-cartao" aria-labelledby="painel-precisa">
        <div class="painel-cartao__topo">
            <h2 id="painel-precisa">Precisa de você</h2>
            <a href="{{ route('app.prazos') }}" data-link data-no-active>Agenda completa{{ $agenda['total'] > $agenda['itens']->count() ? ' ('.$agenda['total'].')' : '' }}</a>
        </div>

        @if(! $temPrecisa)
            <p class="painel-vazio"><strong>Nada exige sua atenção agora</strong>Nenhum prazo em aberto nem novidade por ler na carteira monitorada.</p>
        @endif

        @if($agenda['itens']->isNotEmpty())
            <div class="painel-subtitulo"><span>Prazos em aberto</span></div>
            <ul class="painel-lista">
                @foreach($agenda['itens'] as $item)
                    @php
                        $audiencia = ($item['tipo'] ?? '') === 'audiencia';
                        $emCurso = (bool) ($item['em_curso'] ?? false);
                        $proc = $processosDaAgenda[$item['processo_id']] ?? null;
                        $tipoPrazo = \App\Support\Monitoramento\TipoMovimentacao::de((string) ($item['detalhe'] ?? ''));
                        // Cor do estado por token (claro/escuro): em curso vermelho, a começar âmbar,
                        // audiência roxa — a mesma leitura do `PrazoRelativo`, sem hex que some no escuro.
                        $corQuando = $audiencia ? 'var(--ui-tint-purple-text)' : ($emCurso ? 'var(--ui-tint-red-text)' : 'var(--ui-tint-amber-text)');
                        $classeProc = $proc ? \App\Support\Monitoramento\TextoProcessual::classe($proc->classe) : '';
                        $assuntoProc = $proc ? \App\Support\Monitoramento\TextoProcessual::assunto($proc->assunto) : '';
                    @endphp
                    <li class="painel-linha" data-prazo-painel="{{ $item['processo_id'] }}">
                        <div class="painel-linha__quando">
                            <span class="acervo-tag acervo-tag--{{ $audiencia ? 'roxo' : 'laranja' }}">{{ $audiencia ? 'Audiência' : ($tipoPrazo['cor'] === 'laranja' ? $tipoPrazo['rotulo'] : 'Prazo') }}</span>
                            <strong style="color: {{ $corQuando }}">{{ $audiencia ? ($item['acao'] ?? 'Audiência') : ($item['rotulo'] ?? '') }} <small>· {{ $item['data']->format('d/m/Y') }}</small></strong>
                        </div>
                        <div class="painel-linha__proc">
                            <a href="{{ route('app.processos.show', $item['processo_id']) }}" data-link data-no-active>{{ $classeProc ?: $item['parte'] }}@if($classeProc !== '' && $assuntoProc !== '')<span> · {{ $assuntoProc }}</span>@endif</a>
                            <small><span class="acervo-mono">{{ $item['processo'] }}</span>@if($classeProc !== '' && $item['parte']) · {{ $item['parte'] }}@endif</small>
                        </div>
                        <div class="painel-linha__trib">
                            <strong>{{ $proc?->tribunal ? \App\Support\Monitoramento\TribunalCnj::sigla($proc->tribunal) : '-' }}@if($proc?->grau) · {{ (int) $proc->grau }}º @endif</strong>
                            <span>{{ $proc ? \App\Support\Monitoramento\TextoProcessual::comarca($proc->foro) : '' }}</span>
                        </div>
                        <a href="{{ route('app.processos.show', $item['processo_id']) }}" data-link data-no-active class="acervo-seta" aria-label="Abrir processo {{ $item['processo'] }}">{!! $seta !!}</a>
                    </li>
                @endforeach
            </ul>
        @endif

        @if($naoVistas->isNotEmpty())
            <div class="painel-subtitulo">
                <span>Movimentações que você ainda não viu ({{ $naoVistasTotal }})</span>
                <a href="{{ route('app.processos.acervo', ['filtro' => 'movimentados', 'modo' => 'lista']) }}" data-link data-no-active>Ver no acervo</a>
            </div>
            <ul class="painel-lista">
                @foreach($naoVistas as $mov)
                    @php
                        $proc = $mov->processo;
                        $tipoMov = \App\Support\Monitoramento\TipoMovimentacao::de($mov->texto);
                        $numeroMov = $proc?->numero_formatado ?: $proc?->numero_cnj;
                    @endphp
                    <li class="painel-linha">
                        <div class="painel-linha__quando">
                            <span class="acervo-tag acervo-tag--{{ $tipoMov['cor'] }}">{{ $tipoMov['rotulo'] }}</span>
                            @if($mov->data)<strong>{{ \App\Support\Monitoramento\RecenciaMovimentacao::relativo($mov->data) }} <small>· {{ $mov->data->format('d/m/Y') }}</small></strong>@endif
                        </div>
                        <div class="painel-linha__proc">
                            {{-- O TEOR, não o `rotulo` (chave de classificação, sem acento). --}}
                            <a href="{{ route('app.processos.show', $mov->processo_id) }}" data-link data-no-active title="{{ $mov->texto }}">{{ $mov->texto }}</a>
                            <small>{{ $proc ? \App\Support\Monitoramento\TextoProcessual::classe($proc->classe) : '' }} · <span class="acervo-mono">{{ $numeroMov }}</span></small>
                        </div>
                        <div class="painel-linha__trib">
                            <strong>{{ $proc?->tribunal ? \App\Support\Monitoramento\TribunalCnj::sigla($proc->tribunal) : '-' }}@if($proc?->grau) · {{ (int) $proc->grau }}º @endif</strong>
                            <span>{{ $proc ? \App\Support\Monitoramento\TextoProcessual::comarca($proc->foro) : '' }}</span>
                        </div>
                        <a href="{{ route('app.processos.show', $mov->processo_id) }}" data-link data-no-active class="acervo-seta" aria-label="Abrir processo {{ $numeroMov }}">{!! $seta !!}</a>
                    </li>
                @endforeach
            </ul>
        @endif

        @if($travados > 0)
            <a href="{{ route('app.processos.acervo', ['filtro' => 'travados', 'modo' => 'lista']) }}" data-link data-no-active data-marcar-travados class="painel-travados">
                <span>{{ $travados }} {{ $travados === 1 ? 'processo com novidades fora do monitoramento' : 'processos com novidades fora do monitoramento' }}</span>
                <strong>Ver no acervo</strong>
            </a>
        @endif
    </section>

    {{-- ═══ Carteira monitorada ═══ A mesma tabela do acervo, quem mexeu por último primeiro.
         Teto fixo (`MONITORADOS_NO_PAINEL`): carteira maior vai para o acervo, que filtra e pagina. --}}
    <section id="processos-monitoramentos" tabindex="-1" class="painel-cartao" aria-labelledby="painel-monitorados">
        <div class="painel-cartao__topo">
            <h2 id="painel-monitorados">Em monitoramento <span>{{ $totaisTopo['monitorados'] }}</span></h2>
            @if($monitorados->isNotEmpty())
                <span class="text-sm" style="color: var(--ui-text-muted)">quem mexeu por último primeiro</span>
            @endif
        </div>

        @if($monitorados->isEmpty())
            <div class="painel-vazio" style="text-align:center; padding:32px 20px">
                <strong>{{ $totalAcervo === 0 ? 'Nenhum processo ainda' : 'Nenhum processo em monitoramento' }}</strong>
                @if($totalAcervo === 0)
                    Busque pelo número CNJ ou CPF/CNPJ para começar.
                @else
                    Você tem {{ $totalAcervo }} {{ $totalAcervo === 1 ? 'processo conhecido' : 'processos conhecidos' }},
                    mas nenhum está sendo relido no tribunal, movimentação nova não chega.
                    Escolha no acervo quais acompanhar.
                    <br><a href="{{ route('app.processos.acervo') }}" data-link
                       class="auth-control mt-3 inline-flex items-center rounded text-white font-medium hover:opacity-90"
                       style="background-color: var(--ui-action-solido)">Abrir o acervo</a>
                @endif
            </div>
        @else
            @include('autenticado.processos._tabela-processos', [
                'processos' => $monitorados,
                'ultimas' => $ultimas,
                'prazos' => $prazos,
                'verificadoRef' => $verificadoRef ?? null,
            ])
            @if($totaisTopo['monitorados'] > $monitorados->count())
                <div class="painel-rodape">
                    <a href="{{ route('app.processos.acervo', ['filtro' => 'monitorados', 'modo' => 'lista']) }}" data-link data-no-active>Ver os {{ $totaisTopo['monitorados'] }} monitorados no acervo</a>
                </div>
            @endif
        @endif
    </section>

    <div class="painel-fim">
        <section id="processos-recentes" class="processos-recentes" tabindex="-1" aria-labelledby="processos-recentes-titulo">
            <h2 id="processos-recentes-titulo">Buscas recentes</h2>
            @forelse(($buscasRecentes ?? collect()) as $recente)
                <a href="{{ route('app.processos.busca', $recente->id) }}" data-link>
                    <span><strong>{{ $recente->titulo_busca }}</strong><span>{{ count($recente->fontes_selecionadas ?? []) }} {{ count($recente->fontes_selecionadas ?? []) === 1 ? 'fonte' : 'fontes' }} · {{ $recente->created_at->format('d/m/Y H:i') }}</span></span>
                    <span>{{ in_array($recente->status, ['pendente', 'processando'], true) ? 'Em andamento' : ($recente->status === 'erro' ? 'Consultar desfecho' : 'Ver resultados') }} →</span>
                </a>
            @empty
                <p>Suas consultas processuais aparecerão aqui para você retomar.</p>
            @endforelse
        </section>

        <section class="painel-cartao painel-custos" aria-labelledby="painel-custos">
            <div class="painel-cartao__topo"><h2 id="painel-custos">Custos e saldo</h2></div>
            <dl>
                <div><dt>Saldo</dt><dd>{{ \App\Support\Dinheiro::brl($saldo) }}</dd></div>
                <div><dt>Monitoramento em 30 dias</dt><dd>{{ \App\Support\Dinheiro::brl($gastoMonitoramento30 ?? 0) }}</dd></div>
                @if($totaisTopo['monitorados'] > 0)
                    {{-- Por processo/mês (2026-10-31) a conta é FECHADA: processos acima da cota ×
                         mensalidade. "Estimativa no ritmo atual" era verdade quando a cadência
                         decidia a fatura, e virou rótulo errado — o ritmo não muda mais o valor. --}}
                    @if(($unidadeVarredura ?? 'verificação') === 'mês')
                        <div><dt>Acompanhamento dos processos</dt><dd>{{ \App\Support\Dinheiro::brl($mensalEstimado ?? 0) }}/mês</dd></div>
                    @else
                        <div><dt>Estimativa no ritmo atual</dt><dd>{{ \App\Support\Dinheiro::brl($mensalEstimado ?? 0) }}/mês</dd></div>
                    @endif
                @endif
            </dl>
            <div class="painel-custos__acoes">
                <a href="{{ url('/app/saldo') }}" data-link data-no-active>Adicionar saldo</a>
                <button type="button" onclick="coberturaModal('modal-cobertura-processos', true)">Ver preço por tribunal</button>
            </div>
        </section>
    </div>
</div>

@include('autenticado.processos._modais')
{{-- ⚠️ Este modal ficou SEM GATILHO nesta tela: "Parar de monitorar" saiu das linhas e
     passou a viver só na tela do processo, onde a decisão é tomada com o número na frente e o
     modal explica o que se perde. O include fica porque `processos.js` ainda liga o handler por
     delegação — e um `data-desmonitorar` que volte a existir aqui continuaria funcionando em vez
     de cair no `confirm()` nativo. Remover o include seria trocar um diálogo explicativo por um
     "OK/Cancelar" na primeira vez que alguém reintroduzisse o botão. --}}
@include('autenticado.processos._modal-parar-monitoramento')
@include('autenticado.processos._modal-confirmar-monitoramento')
@include('autenticado.processos._modal-vincular-parte')
</div>

{{-- A reinicialização em navegação SPA vem do mapa `_spaScriptInitializers` em
     resources/js/spa.js (`/js/processos.js` → `initProcessosPage`), não de script inline: aquele
     mapa é uma const de módulo, e empurrar para um `window._spaScriptInitializers` criava um array
     paralelo que o SPA nunca lê. --}}
{{-- `?v=` com o mtime: /js/ não passa pelo Vite e o navegador servia a versão antiga do
     cache depois do deploy. O spa.js normaliza o src pelo PATHNAME, então a query não
     mexe na chave de `_spaScriptInitializers`. --}}
<script src="{{ asset('js/processos.js') }}?v={{ filemtime(public_path('js/processos.js')) }}"></script>
{{-- Botão Pasta das linhas da tabela: seletor canônico (27/10/2026). --}}
<x-processos.seletor-pasta />
