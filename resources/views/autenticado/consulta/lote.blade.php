@php
    $jsVersion = @filemtime(public_path('js/consulta-lote-detalhe.js')) ?: time();
    $statusLote = $statusLote ?? \App\Models\ConsultaLote::normalizeStatus($lote->status ?? 'pendente');
    $statusMeta = $statusMeta ?? ['label' => 'Pendente', 'hex' => '#9ca3af'];
    // 🔴 SEM `e()` aqui: `data-etapas="{{ $etapasJson }}"` já escapa (Blade escapa todo `{{ }}`).
    // Escapar os DOIS deixava `"` como `&amp;quot;` no HTML servido — `.dataset.etapas` decodifica
    // só UM nível, `JSON.parse` recebia `&quot;` literal e falhava, e `parseEtapas` engolia o erro
    // e devolvia `[]` em silêncio. Não dava vermelho porque o antigo `#consulta-lote-steps` tinha
    // fallback lendo os chips do DOM (`getEtapasFromDom`); a Task 6 removeu esse fallback (os
    // chips do design system não têm mais uma cópia em DOM pra reconstruir a partir dela), e a
    // dupla-escapada virou dependência dura — achado ao RENDERIZAR e olhar o PNG, não pelo texto.
    $etapasJson = json_encode($etapas ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $resultados = $resultados ?? new \Illuminate\Pagination\LengthAwarePaginator(collect(), 0, 20, 1);
    $esperaDocumentos = $esperaDocumentos ?? ['itens' => [], 'total' => 0, 'assinatura' => ''];
    $temEsperaDocumental = $esperaDocumentos['total'] > 0;
    // Foco = o documento em espera é tudo o que há na tela. Com mais resultado, a espera vira faixa
    // compacta e a mesa fica aberta (EsperaDocumentoPresenter::snapshot decide `compacta`).
    $esperaFoco = $temEsperaDocumental && ! ($esperaDocumentos['compacta'] ?? false);
    $redeMultiufPendente = ($redeOficial['multiuf'] ?? false) && in_array($redeOficial['status'] ?? '', ['pendente', 'processando'], true);
    $temResultadosNoLote = $temResultadosNoLote ?? false;
    $tipoAlvosConsultados = $temResultadosNoLote ? $lote->tipoAlvosConsultados() : 'participante';
    $rotulosAlvo = match ($tipoAlvosConsultados) {
        'cliente' => ['singular' => 'Cliente', 'plural' => 'Clientes'],
        // "CNPJ" mentia em lote misto desde que a consulta passou a aceitar CPF.
        'misto' => ['singular' => 'Documento', 'plural' => 'Documentos'],
        default => ['singular' => 'Participante', 'plural' => 'Participantes'],
    };
    $erroCriticoLote = $lote->publicErrorUi([
        'url' => request()->getPathInfo(),
    ]);
@endphp

@include('autenticado.consulta.partials._resultado-estilos')
<link rel="stylesheet" href="/css/espera-documentos.css?v={{ filemtime(public_path('css/espera-documentos.css')) }}">

<div
    class="consulta-resultado min-h-screen bg-gray-100"
    id="consulta-lote-detalhe-root"
    data-rede="{{ json_encode($redeOficial ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"
    data-rede-resposta-base="{{ route('app.consulta.lote.status', ['id' => $lote->id]) }}"
    data-status="{{ $statusLote }}"
    data-tab-id="{{ $lote->tab_id ?? '' }}"
    data-stream-url="{{ url('/app/consulta/progresso/stream') }}"
    data-status-url="{{ route('app.consulta.lote.status', ['id' => $lote->id]) }}"
    data-resultados-url="{{ route('app.consulta.lote.resultados', ['id' => $lote->id]) }}"
    data-detail-url="{{ request()->fullUrlWithoutQuery(['page_resultados', 'per_page_resultados']) }}"
    data-await-result="{{ $aguardaPersistencia ? '1' : '0' }}"
    data-etapas="{{ $etapasJson }}"
    {{-- Cronômetro conta do início do processamento ATUAL: na reconsulta o lote foi virado p/
         processando (updated_at), não da consulta original (created_at) — senão marcaria horas. --}}
    data-iniciado-em="{{ optional($statusLote === 'processando' ? $lote->updated_at : $lote->created_at)->timestamp }}"
>
    <div class="consulta-resultado__pagina w-full px-4 sm:px-6 lg:px-8 py-4">
        <div class="consulta-resultado__cabecalho">
            <div class="consulta-resultado__acoes-topo">
                @unless($esperaFoco)
                    <a href="/app/consultas" data-link class="auth-control consulta-resultado__nova"><span aria-hidden="true">＋</span> Nova consulta</a>
                @endunless
                @if($statusLote === 'finalizado' && ! $aguardaPersistencia && ! $temEsperaDocumental)
                    @include('autenticado.consulta.partials._resultado-exportar')
                @endif
            </div>
        </div>

        @if($statusLote === 'finalizado')
            {{-- Overlay de download (spinner) — compartilhado pelas opções do export --}}
            <x-download-overlay id="download-overlay-lote" texto="Gerando relatório…" />
        @endif

        @if($temEsperaDocumental)
            <div id="espera-documentos" class="espera-documentos"
                 data-url="{{ route('app.consulta.lote.status', ['id' => $lote->id]) }}"
                 data-detail-url="{{ request()->fullUrl() }}"
                 data-assinatura="{{ $esperaDocumentos['assinatura'] }}"
                 data-compacta="{{ $esperaFoco ? '0' : '1' }}">
                <p class="espera-documentos__conexao" data-espera-conexao role="status" aria-live="polite"></p>
                <div data-espera-conteudo>
                    @include('autenticado.consulta.partials._espera-documentos')
                </div>
            </div>
        @endif

        {{-- Consultas que NÃO se aplicaram a parte dos alvos (matriz de aplicabilidade).
             Cinza, não âmbar: não houve falha nem dinheiro retido — a célula simplesmente não
             existia, e não foi cobrada. O âmbar abaixo é para o que ficou pendurado, que é outra
             coisa. Sem este bloco o lote parcial parecia cheio e a fonte ausente parecia furo:
             o usuário reconsultava e pagava de novo pelo que nunca seria entregue.
             docs/plataforma/camada-consultas/aplicabilidade-por-alvo.md --}}
        @if(!empty($fontesNaoAplicadas))
            <details class="consulta-resultado__nao-aplicadas rounded border border-gray-200 mb-4 px-4 py-3" style="background-color:var(--ui-surface-muted)">
                <summary class="text-sm font-semibold text-gray-700">Fontes não aplicadas · sem cobrança</summary>
                <p class="text-sm text-gray-700">Não se aplicaram a todos os alvos — e não foram cobradas</p>
                <ul class="mt-1.5 space-y-1">
                    @foreach($fontesNaoAplicadas as $naoAplicada)
                        <li class="text-sm leading-snug text-gray-600">
                            <strong class="text-gray-800">{{ $naoAplicada['nome'] }}</strong>
                            <span class="text-gray-500">·</span>
                            {{ $naoAplicada['alvos'] }} {{ $naoAplicada['alvos'] === 1 ? 'alvo' : 'alvos' }}
                            @if($naoAplicada['detalhe'])
                                <span class="text-gray-500">·</span> {{ $naoAplicada['detalhe'] }}
                            @endif
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif

        {{-- Consultas penduradas (docs/plataforma/camada-consultas/saude-fontes.md): a origem oficial não respondeu, o
             valor está retido e o sistema retesta sozinho. Sem este aviso o usuário vê a fonte
             faltando, conclui que deu errado e reconsulta — pagando por algo que já vai chegar. --}}
        @if(isset($penduradas) && $penduradas->isNotEmpty())
            <div class="rounded border mb-4 overflow-hidden" style="border-color:var(--ui-tint-amber-border)">
                <div class="px-4 py-3" style="background-color:var(--ui-tint-amber-bg)">
                    <div class="flex items-start gap-2.5">
                        <span class="w-2.5 h-2.5 rounded-full mt-1.5 shrink-0" style="background-color:#b45309"></span>
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-gray-900">
                                {{ $penduradas->count() === 1
                                    ? 'Uma consulta ainda está sendo obtida'
                                    : $penduradas->count().' consultas ainda estão sendo obtidas' }}
                            </p>
                            <p class="text-sm text-gray-700 mt-1">
                                O órgão oficial não respondeu na hora da consulta. <strong>Você não precisa
                                fazer nada:</strong> vamos tentar de novo automaticamente e avisar por e-mail
                                assim que o resultado estiver aqui. O valor ficou reservado e será
                                <strong>devolvido ao seu saldo</strong> se não conseguirmos obter o resultado.
                            </p>

                            <div class="mt-3 space-y-1.5">
                                @foreach($penduradas as $p)
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                                        <span class="font-medium text-gray-900">
                                            {{ config("consultas.fonte_nome.{$p->fonte}", $p->fonte) }}
                                        </span>
                                        @if($p->alvo_documento)
                                            <span class="font-mono text-gray-500">{{ $p->alvo_documento }}</span>
                                        @endif
                                        <span class="text-sm font-semibold text-white px-2 py-0.5 rounded"
                                              style="background-color:#b45309">Nova tentativa</span>
                                        @if($p->proximo_reteste_em)
                                            <span class="text-gray-500">
                                                {{ $p->proximo_reteste_em->isPast()
                                                    ? 'a qualquer momento'
                                                    : $p->proximo_reteste_em->locale('pt_BR')->diffForHumans() }}
                                            </span>
                                        @endif
                                        <span class="text-gray-500">·</span>
                                        <span class="text-gray-500">
                                            tentativa {{ $p->tentativas + 1 }} de {{ count((array) config('consultas.saude.backoff_minutos', [])) }}
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        @php
            // A reconsulta reusa o MESMO cartão de progresso do processamento inicial. Fica oculto
            // até o JS revelar no submit do retry, assim o usuário vê a barra "de verdade" sem
            // perder os resultados já visíveis.
            $temRetryPossivel = $statusLote === 'finalizado' && ! $aguardaPersistencia && ! empty($retryPendentes['alvos'] ?? []);
        @endphp
        @if(in_array($statusLote, ['pendente', 'processando'], true) || $aguardaPersistencia || $redeMultiufPendente)
            @include('autenticado.consulta.partials._rede-oficial')
        @else
            {{-- Acompanhamento concluído fica abaixo da mesa; preserva todos os hooks de retry. --}}
        @endif

        @if($statusLote === 'erro')
            @include('autenticado.partials.system-critical-error', ['errorUi' => $erroCriticoLote])
        @endif

        @if($statusLote === 'finalizado' && $aguardaPersistencia)
            <div class="bg-white rounded border border-gray-300 p-4 border-l-4 border-l-blue-500">
                <p class="text-sm font-semibold text-gray-600">Aguardando resultado final</p>
                <p class="mt-2 text-sm text-gray-700">A consulta já foi concluída pelo provedor, mas o resultado consolidado ainda não ficou disponível. Esta página continuará verificando automaticamente.</p>
            </div>
        @endif

        @if($statusLote === 'finalizado' && ! $aguardaPersistencia)
            {{-- Envolve o resultado anterior e suas ações num
                 único wrapper: durante a reconsulta o JS esconde isto por completo e mostra só o
                 card de progresso acima — a tela de carregamento fica só o carregamento mesmo. --}}
            <div id="consulta-lote-resultado-anterior">
            @if($esperaFoco)
                <details class="espera-foco__resultados">
                    <summary>Ver resultados e detalhes da consulta</summary>
                    <div>
            @endif

            @php
                $retryElegiveis = $retryPendentes['elegiveis'] ?? [];
                $retryAlvos = $retryPendentes['alvos'] ?? [];
                $retryPorFonte = (bool) ($retryPendentes['por_fonte'] ?? false);
                $retryDescontoPct = $retryPendentes['desconto_pct_efetivo'] ?? 50;
                $monLevaAlvos = false;
                $monQuery = [];

                if (($reconsultaTudo['modo'] ?? null) === 'tela') {
                    $monAlvos = collect($reconsultaTudo['participante_ids'])->map(fn ($id) => 'participante:'.$id)
                        ->concat(collect($reconsultaTudo['cliente_ids'])->map(fn ($id) => 'cliente:'.$id));
                    $monLevaAlvos = $monAlvos->count() > 0 && $monAlvos->count() <= 50;
                    $monQuery = ['fonte' => implode(',', $reconsultaTudo['fontes']), 'frequencia' => 'mensal']
                        + ($monLevaAlvos ? ['alvo' => $monAlvos->implode(',')] : []);
                }
            @endphp



            @if(!empty($analise))
                {{-- Lote à la carte cobra POR FONTE com erro; lote de plano cobra o plano por
                     CNPJ. O rótulo tem que dizer o que será cobrado — "2 CNPJ(s)" num lote de
                     fontes escondia que o preço é a soma das fontes, não do carrinho. --}}
                {{-- O resumo agregado saiu para a página abrir diretamente nos resultados. As
                     ações de RECUPERAÇÃO continuam numa faixa própria: não se misturam aos próximos
                     passos normais do resultado. --}}
                @if(!empty($retryAlvos) || !empty($retryPendentes['suporte']) || !empty($tentarNovamente))
                <div class="mb-3 flex flex-wrap items-center justify-end gap-2">
                            {{-- Falha NOSSA já estornada (`fatal`), que a reconsulta com desconto não
                                 cobre: modal com o preço e lote novo, sem a tela de seleção
                                 (`TentarNovamenteLote`). O "Consultar novamente" segue para EDITAR. --}}
                            @if(!empty($tentarNovamente))
                                @php $qtdTentar = count($tentarNovamente['fontes']); @endphp
                                <button type="button"
                                    id="btn-tentar-novamente-{{ $lote->id }}"
                                    onclick="abrirTentarNovamente{{ $lote->id }}()"
                                    class="cursor-pointer text-sm font-semibold px-3 py-1.5 rounded text-white"
                                    style="background-color: #b45309">
                                    ↻ Tentar novamente {{ $qtdTentar === 1 ? $tentarNovamente['fontes_nomes'][0] : $qtdTentar.' fontes' }}
                                </button>
                            @endif
                            {{-- Reconsultar (retry ilimitado) e Comunicar com o suporte COEXISTEM: o
                                 suporte aparece quando uma fonte já foi reconsultada ≥1× e ainda falha. --}}
                            @if(!empty($retryAlvos))
                                <button type="button"
                                    id="btn-abrir-retry-{{ $lote->id }}"
                                    onclick="carregarRetry{{ $lote->id }}()"
                                    class="cursor-pointer text-sm font-semibold px-3 py-1.5 rounded text-white"
                                    style="background-color: #b45309">
                                    @if($retryPorFonte)
                                        ↻ Reconsultar {{ count($retryElegiveis) }} {{ count($retryElegiveis) === 1 ? 'fonte' : 'fontes' }} com falha — {{ $retryDescontoPct }}% off
                                    @else
                                        ↻ Reconsultar {{ count($retryAlvos) }} CNPJ(s) com falha — plano {{ $retryDescontoPct }}% off
                                    @endif
                                </button>
                            @endif
                            {{-- 🔴 NÃO existe botão "ver por que falhou". Motivo de falha não se
                                 esconde atrás de um clique: ele já é renderizado no card da fonte, em
                                 caixa âmbar com a explicação e a saída (`falha_destacada`, ramo do
                                 `detalhe-blocos`). Um botão aqui abriria um modal para repetir o que
                                 está logo abaixo, na tela — e foi assim que a informação acabou dentro
                                 de um modal que nenhum botão abria (lote #354). --}}
                            @if(!empty($retryPendentes['suporte']))
                                <a href="{{ route('app.suporte.index', ['contexto' => $retryPendentes['suporte']['contexto'], 'mensagem' => $retryPendentes['suporte']['mensagem'], 'url' => route('app.consulta.lote.show', ['id' => $lote->id])]) }}"
                                    data-link
                                    class="text-sm font-semibold px-3 py-1.5 rounded text-white"
                                    style="background-color: #1f2937">
                                    Comunicar com o suporte
                                </a>
                            @endif
                </div>
                @endif

                {{-- 🔴 O modal existe para COMPRAR a reconsulta — monta só quando há o que comprar.
                     Montá-lo por causa de inelegível deixava markup sem porta na tela (nenhum botão
                     o abria) e, quando a porta foi criada, um "Confirmar reconsulta" que o backend
                     recusa com 422. Motivo de falha inelegível vive no CARD da fonte, não aqui. --}}
                @if(!empty($retryPendentes['elegiveis']))
                    @php
                        $retryQtd = $retryPorFonte ? count($retryElegiveis) : count($retryAlvos);
                        $retryTitulo = $retryQtd.' '.($retryPorFonte ? ($retryQtd === 1 ? 'fonte com falha' : 'fontes com falha') : ($retryQtd === 1 ? 'alvo com falha' : 'alvos com falha'));
                    @endphp
                    <x-modal-painel id="modal-retry-{{ $lote->id }}" rotulo="Reconsultar com {{ $retryDescontoPct }}% off" :titulo="$retryTitulo" largura="34rem">
                        <x-slot:corpo>
                            {{-- Lazy: o corpo chega por fetch quando o modal abre (ver `carregarRetry`).
                                 Até lá, spinner — o preço mostrado é sempre o da hora do clique. --}}
                            <div id="retry-corpo-{{ $lote->id }}" aria-live="polite">
                                @include('autenticado.consulta.partials._retry-carregando')
                            </div>
                        </x-slot:corpo>
                        <x-slot:rodape>
                            <div id="retry-rodape-{{ $lote->id }}">
                                <x-acoes-modal fechar="modalPainel('modal-retry-{{ $lote->id }}', false)">
                                    <x-botao-modal disabled style="background-color: #047857">Confirmar reconsulta</x-botao-modal>
                                </x-acoes-modal>
                            </div>
                        </x-slot:rodape>
                    </x-modal-painel>
                    <script>
                    (function () {
                        var modal = document.getElementById('modal-retry-{{ $lote->id }}');
                        if (!modal || modal.dataset.bound) return;
                        modal.dataset.bound = '1';

                        var abrirBtn = document.getElementById('btn-abrir-retry-{{ $lote->id }}');
                        var corpo = document.getElementById('retry-corpo-{{ $lote->id }}');
                        var rodape = document.getElementById('retry-rodape-{{ $lote->id }}');
                        var carregandoHtml = corpo.innerHTML;
                        var rodapeInicial = rodape.innerHTML;
                        var pedido = 0;

                        window['carregarRetry{{ $lote->id }}'] = function () {
                            var meu = ++pedido;
                            corpo.innerHTML = carregandoHtml;
                            rodape.innerHTML = rodapeInicial;
                            modalPainel('modal-retry-{{ $lote->id }}', true);
                            fetch('{{ route('app.consulta.lote.retry.pendentes', ['id' => $lote->id]) }}?html=1', {
                                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                            }).then(function (r) {
                                if (!r.ok) throw new Error(r.status);
                                return r.json();
                            }).then(function (j) {
                                if (meu !== pedido) return;
                                corpo.innerHTML = j.corpo;
                                rodape.innerHTML = j.rodape;
                            }).catch(function () {
                                if (meu !== pedido) return;
                                corpo.innerHTML = '<div class="p-6 text-center text-sm text-gray-600 space-y-3">'
                                    + '<p>Não foi possível carregar as fontes agora.</p>'
                                    + '<button type="button" class="cursor-pointer underline font-semibold" style="color: var(--ui-action)" onclick="carregarRetry{{ $lote->id }}()">Tentar de novo</button></div>';
                            });
                        };

                        // Reaproveita o MESMO cartão do design system (x-progresso-card) e o mesmo JS
                        // (consulta-lote-detalhe.js) do processamento inicial, em vez de inventar uma
                        // barra própria — assim a reconsulta mostra a barra/tarja/chips padrão do
                        // design system. O resultado anterior fica oculto enquanto reconsulta: a tela
                        // de carregamento deve mostrar só o carregamento (a página recarrega ao concluir).
                        function iniciarAcompanhamentoRetry(tabId) {
                            var root = document.getElementById('consulta-lote-detalhe-root');
                            var card = document.getElementById('consulta-lote-card');
                            var resultadoAnterior = document.getElementById('consulta-lote-resultado-anterior');
                            if (!root || !card || typeof window.initConsultaLoteDetalhe !== 'function') {
                                window.location.reload();
                                return;
                            }
                            if (resultadoAnterior) resultadoAnterior.classList.add('hidden');
                            card.classList.remove('hidden');
                            var acompanhamento = document.getElementById('rede-acompanhamento-concluido');
                            if (acompanhamento) acompanhamento.open = true;
                            root.dataset.status = 'processando';
                            root.dataset.iniciadoEm = String(Math.floor(Date.now() / 1000));
                            // A reconsulta troca o tab_id do lote (novo batch) — sem atualizar aqui, o
                            // SSE fica ouvindo o canal antigo e nunca recebe o progresso real, caindo
                            // pro polling de 5 em 5s (parece "travado"/demorado pra iniciar).
                            if (tabId) root.dataset.tabId = tabId;
                            delete root.dataset.initialized;
                            window.initConsultaLoteDetalhe();
                        }

                        // O <form> chega pelo fetch e é trocado a cada abertura: o submit é ouvido no
                        // MODAL (o evento sobe), senão o listener ficaria preso ao form da 1ª carga.
                        modal.addEventListener('submit', function (ev) {
                            var form = ev.target;
                            if (!form || form.id !== 'form-retry-{{ $lote->id }}') return;
                            ev.preventDefault();
                            // O botão mora no RODAPÉ (liga pelo `form=`), não dentro do <form>.
                            var btn = modal.querySelector('button[form="form-retry-{{ $lote->id }}"]');
                            var rotulo = btn ? btn.innerHTML : '';
                            function destravar() { if (btn) { btn.disabled = false; btn.innerHTML = rotulo; } }
                            if (btn) {
                                btn.disabled = true;
                                btn.innerHTML = '<span class="inline-block w-4 h-4 mr-2 rounded-full animate-spin" style="border: 2px solid rgba(255,255,255,.4); border-top-color: #fff"></span>Reconsultando…';
                            }
                            fetch('{{ route('app.consulta.lote.retry', ['id' => $lote->id]) }}', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                                    'X-Requested-With': 'XMLHttpRequest'
                                },
                                body: JSON.stringify({})
                            }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
                              .then(function (res) {
                                  if (res.ok) {
                                      modalPainel('modal-retry-{{ $lote->id }}', false);
                                      if (abrirBtn) abrirBtn.classList.add('hidden');
                                      iniciarAcompanhamentoRetry(res.j && res.j.tab_id);
                                  } else {
                                      alert((res.j && (res.j.message || res.j.error)) || 'Não foi possível reconsultar.');
                                      destravar();
                                  }
                              }).catch(function () {
                                  alert('Falha de rede. Tente novamente.');
                                  destravar();
                              });
                        });
                    })();
                    </script>
                @endif

                @if(!empty($tentarNovamente))
                    <x-modal-painel id="modal-tentar-{{ $lote->id }}" rotulo="Nova tentativa" titulo="Tentar novamente" largura="32rem">
                        <x-slot:corpo>
                            <div class="p-4 space-y-3 text-sm" style="color: var(--ui-text, #111827)">
                                <p>A falha foi do nosso lado e o valor desta consulta já voltou ao seu saldo. Confirme para consultar de novo, com os mesmos dados. Esta consulta fica no histórico; a nova abre em seguida.</p>
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide" style="color: var(--ui-text-muted, #6b7280)">{{ count($tentarNovamente['fontes']) === 1 ? 'Fonte' : 'Fontes' }}</p>
                                    <ul class="mt-1 space-y-0.5">
                                        @foreach($tentarNovamente['fontes_nomes'] as $nomeFonte)
                                            <li class="font-semibold">{{ $nomeFonte }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide" style="color: var(--ui-text-muted, #6b7280)">{{ count($tentarNovamente['alvos']) === 1 ? 'Alvo' : 'Alvos' }}</p>
                                    <ul class="mt-1 space-y-0.5">
                                        @foreach($tentarNovamente['alvos'] as $alvoTentar)
                                            <li>{{ $alvoTentar['nome'] ?: 'Sem nome no cadastro' }} · <x-documento-pdf :valor="$alvoTentar['documento']" /></li>
                                        @endforeach
                                    </ul>
                                </div>
                                <p id="tentar-preco-{{ $lote->id }}" class="rounded border px-3 py-2" style="border-color: var(--ui-border-soft, #e5e7eb)" aria-live="polite">Calculando o preço…</p>
                            </div>
                        </x-slot:corpo>
                        <x-slot:rodape>
                            <x-acoes-modal fechar="modalPainel('modal-tentar-{{ $lote->id }}', false)">
                                <x-botao-modal id="tentar-confirmar-{{ $lote->id }}" disabled style="background-color: #047857">Confirmar</x-botao-modal>
                            </x-acoes-modal>
                        </x-slot:rodape>
                    </x-modal-painel>
                    <script>
                    (function () {
                        var modal = document.getElementById('modal-tentar-{{ $lote->id }}');
                        if (!modal || modal.dataset.bound) return;
                        modal.dataset.bound = '1';
                        var preco = document.getElementById('tentar-preco-{{ $lote->id }}');
                        var botao = document.getElementById('tentar-confirmar-{{ $lote->id }}');
                        var rotulo = botao.innerHTML;
                        // UUID do modal ABERTO: clique duplo cai no mesmo lote; abrir de novo é outro pedido.
                        var pedido = null, vez = 0;
                        function uuid() {
                            if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
                            return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
                                var r = Math.random() * 16 | 0; return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
                            });
                        }
                        function brl(v) { return 'R$ ' + Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

                        window['abrirTentarNovamente{{ $lote->id }}'] = function () {
                            var minha = ++vez;
                            pedido = uuid();
                            botao.disabled = true; botao.innerHTML = rotulo;
                            preco.textContent = 'Calculando o preço…';
                            modalPainel('modal-tentar-{{ $lote->id }}', true);
                            fetch('{{ route('app.consulta.lote.tentar-novamente.cotar', ['id' => $lote->id]) }}', {
                                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                            }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
                              .then(function (res) {
                                  if (minha !== vez) return;
                                  if (!res.ok) { preco.textContent = (res.j && res.j.message) || 'Não foi possível calcular o preço agora.'; return; }
                                  var c = res.j, total = Number(c.custo_total_reais || 0);
                                  var texto = total > 0
                                      ? 'Custo: ' + brl(total) + (c.preco_estimado ? ' (estimado)' : '') + ' · Saldo: ' + brl(c.saldo_disponivel_reais)
                                      : (c.na_cota > 0 ? 'Usa a cota do seu plano. Nada é debitado do saldo.' : 'Sem custo.');
                                  preco.textContent = texto;
                                  if (total > 0 && !c.saldo_suficiente) {
                                      preco.textContent = texto + '. Saldo insuficiente para esta consulta.';
                                      return;
                                  }
                                  botao.disabled = false;
                              }).catch(function () {
                                  if (minha !== vez) return;
                                  preco.textContent = 'Falha de rede ao calcular o preço. Feche e abra de novo.';
                              });
                        };

                        botao.addEventListener('click', function () {
                            if (botao.disabled || !pedido) return;
                            botao.disabled = true;
                            botao.innerHTML = '<span class="inline-block w-4 h-4 mr-2 rounded-full animate-spin" style="border: 2px solid rgba(255,255,255,.4); border-top-color: #fff"></span>Iniciando…';
                            fetch('{{ route('app.consulta.lote.tentar-novamente', ['id' => $lote->id]) }}', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json', 'Accept': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                                    'X-Requested-With': 'XMLHttpRequest'
                                },
                                body: JSON.stringify({ pedido: pedido })
                            }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
                              .then(function (res) {
                                  if (res.ok && res.j && res.j.url) {
                                      modalPainel('modal-tentar-{{ $lote->id }}', false);
                                      if (typeof window.navigateTo === 'function') window.navigateTo(res.j.url); else window.location = res.j.url;
                                      return;
                                  }
                                  preco.textContent = (res.j && (res.j.message || res.j.error)) || 'Não foi possível iniciar a consulta.';
                                  botao.innerHTML = rotulo; botao.disabled = false;
                              }).catch(function () {
                                  preco.textContent = 'Falha de rede. Confira o histórico antes de tentar de novo.';
                                  botao.innerHTML = rotulo; botao.disabled = false;
                              });
                        });
                    })();
                    </script>
                @endif

                {{-- Reconsulta TOTAL do lote de PLANO (legado): plano escolhível, preço integral,
                     cria LOTE NOVO via executar (histórico preservado). Só em status terminal.
                     O lote à la carte (modo `tela`) não tem modal desde 2026-10-14: o botão é um
                     link para a tela de consulta já preenchida (`ReconsultaPelaTela`). --}}
                @if(!empty($reconsultaTudo) && ($reconsultaTudo['modo'] ?? null) !== 'tela')
                    <x-modal-painel id="modal-reconsulta-{{ $lote->id }}" titulo="Consultar novamente" largura="32rem">
                        <x-slot:corpo>
                            <form id="form-reconsulta-{{ $lote->id }}" class="p-4 space-y-3">
                                    <p class="text-sm text-gray-500">Refaz a consulta dos <strong>{{ $reconsultaTudo['total_alvos'] }} CNPJ(s)</strong> deste lote no plano escolhido, a preço integral. Cria uma <strong>nova consulta</strong> — esta permanece no histórico.</p>
                                    <div>
                                        <label class="text-sm text-gray-500 block mb-1">Plano</label>
                                        <select id="select-reconsulta-plano-{{ $lote->id }}" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                                            @foreach($reconsultaTudo['planos'] as $pl)
                                                <option value="{{ $pl['id'] }}"{{ $pl['id'] === (int) $lote->plano_id ? ' selected' : '' }} data-valor="{{ $pl['valor_unitario_reais'] }}" data-rotulo="{{ $pl['rotulo_preco'] }}">
                                                    {{ $pl['nome'] }} — {{ $pl['rotulo_preco'] }}/CNPJ
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="border-t border-gray-200 pt-3 text-sm text-gray-600">
                                        Custo: <strong id="custo-reconsulta-{{ $lote->id }}"></strong> · Saldo: {{ \App\Support\Dinheiro::brl($saldoReais) }}
                                    </div>
                            </form>
                        </x-slot:corpo>

                        <x-slot:rodape>
                            <x-acoes-modal fechar="modalPainel('modal-reconsulta-{{ $lote->id }}', false)">
                                <x-botao-modal tipo="submit" form="form-reconsulta-{{ $lote->id }}"
                                               style="background-color: #047857">Confirmar consulta</x-botao-modal>
                            </x-acoes-modal>
                        </x-slot:rodape>
                    </x-modal-painel>
                    <script>
                    (function () {
                        var form = document.getElementById('form-reconsulta-{{ $lote->id }}');
                        if (!form || form.dataset.bound) return;
                        form.dataset.bound = '1';
                        var alvos = {!! json_encode(['participante_ids' => $reconsultaTudo['participante_ids'], 'cliente_ids' => $reconsultaTudo['cliente_ids']]) !!};
                        var totalAlvos = {{ (int) $reconsultaTudo['total_alvos'] }};
                        // Só o lote de PLANO chega aqui: o à la carte refaz pela tela de consulta.
                        var endpoint = '{{ route('app.consulta.nova.executar') }}';
                        var sel = document.getElementById('select-reconsulta-plano-{{ $lote->id }}');
                        var custoEl = document.getElementById('custo-reconsulta-{{ $lote->id }}');
                        function brl(valor) {
                            return 'R$ ' + Number(valor || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                        }
                        if (sel && custoEl) {
                            var atualizaCusto = function () {
                                var opt = sel.options[sel.selectedIndex];
                                var unit = Number(opt.dataset.valor || '0');
                                custoEl.textContent = totalAlvos + ' × ' + opt.dataset.rotulo + ' = ' + brl(totalAlvos * unit);
                            };
                            sel.addEventListener('change', atualizaCusto);
                            atualizaCusto();
                        }
                        form.addEventListener('submit', function (ev) {
                            ev.preventDefault();
                            var btn = form.querySelector('button[type=submit]');
                            var tabId = (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : 'rc-' + Date.now();
                            var payload = {
                                participante_ids: alvos.participante_ids,
                                cliente_ids: alvos.cliente_ids,
                                tab_id: tabId
                            };
                            payload.plano_id = parseInt(sel.value, 10);
                            if (btn) { btn.disabled = true; btn.textContent = 'Consultando…'; }
                            fetch(endpoint, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                                    'X-Requested-With': 'XMLHttpRequest'
                                },
                                body: JSON.stringify(payload)
                            }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
                              .then(function (res) {
                                  if (res.ok && res.j.redirect_url) { window.location = res.j.redirect_url; }
                                  else {
                                      alert((res.j && (res.j.message || res.j.error)) || 'Não foi possível iniciar a consulta.');
                                      if (btn) { btn.disabled = false; btn.textContent = 'Confirmar consulta'; }
                                  }
                              }).catch(function () {
                                  alert('Falha de rede. Tente novamente.');
                                  if (btn) { btn.disabled = false; btn.textContent = 'Confirmar consulta'; }
                              });
                        });
                    })();
                    </script>
                @endif
            @endif

            @if($temResultadosNoLote)
                @php
                    // Todo alvo abre com o resultado completo à mostra — e, dentro dele, a 1ª fonte
                    // consultada já nasce expandida (`detalhe-blocos`). Antes só abria em lote de
                    // UM alvo: no lote 785 (2 alvos) as duas fichas nasciam fechadas e a certidão
                    // positiva do STJ ficava atrás de dois cliques (pedido do Felipe, 2026-09-28).
                    $autoAbrirDetalhe = true;
                    $alvoUnico = $resultados->total() === 1;
                    $resultadoUnico = $alvoUnico ? $resultados->getCollection()->first() : null;
                @endphp
                <div id="consulta-lote-resultados" class="consulta-resultado__resultados">
                    @if(!empty($resultadoResumoTela))
                        @php
                            $resumoEhFalha = ($resultadoResumoTela['tipo'] ?? null) === 'falha';
                            $resumoCor = $resumoEhFalha ? '#b45309' : '#475569';
                            $resumoFundo = $resumoEhFalha ? 'var(--ui-tint-amber-bg)' : 'var(--ui-surface-muted)';
                            $resumoBorda = $resumoEhFalha ? 'var(--ui-tint-amber-border)' : 'var(--ui-border)';
                            $valorEstornadoResumo = (float) ($resultadoResumoTela['valor_estornado'] ?? 0);
                        @endphp
                        {{-- Estado terminal em linguagem de produto. "Nenhum resultado" é uma
                             resposta válida; "não concluída" é falha da fonte e precisa mostrar
                             o estorno. Misturar os dois sob "Erro" foi o defeito do lote #425. --}}
                        <div class="px-4 py-4 border-b" style="background-color: {{ $resumoFundo }}; border-color: {{ $resumoBorda }}">
                            <div class="flex items-start gap-3">
                                <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-white" style="background-color: {{ $resumoCor }}">
                                    @if($resumoEhFalha)
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.7 2.6 17a2 2 0 0 0 1.73 3h15.34a2 2 0 0 0 1.73-3L13.7 3.7a2 2 0 0 0-3.4 0Z" />
                                        </svg>
                                    @else
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <circle cx="11" cy="11" r="7" />
                                            <path stroke-linecap="round" d="m20 20-3.5-3.5M8.5 11h5" />
                                        </svg>
                                    @endif
                                </span>
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-gray-900">{{ $resultadoResumoTela['titulo'] }}</p>
                                    <p class="mt-1 text-sm leading-relaxed text-gray-700">{{ $resultadoResumoTela['texto'] }}</p>
                                    @if($valorEstornadoResumo > 0)
                                        <p class="mt-2 text-sm font-semibold" style="color: var(--ui-tint-green-text)">
                                            {{ \App\Support\Dinheiro::brl($valorEstornadoResumo) }} foi devolvido ao seu saldo.
                                        </p>
                                    @elseif($resumoEhFalha)
                                        <p class="mt-2 text-sm text-gray-600">Confira o detalhe abaixo ou comunique o suporte se o valor não aparecer no saldo.</p>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endif
                    <div class="consulta-resultado__titulo-lista {{ $alvoUnico ? 'consulta-resultado__titulo-lista--unico' : '' }} flex items-center justify-between gap-3 flex-wrap">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-sm font-semibold text-gray-900">{{ number_format((int) $resultados->total(), 0, ',', '.') }} {{ mb_strtolower($resultados->total() === 1 ? $rotulosAlvo['singular'] : $rotulosAlvo['plural']) }} {{ $resultados->total() === 1 ? 'consultado' : 'consultados' }}</span>
                            @if($resultadoUnico)
                                <span class="whitespace-nowrap rounded px-2.5 py-1 text-sm font-semibold text-white"
                                      style="background-color: {{ $resultadoUnico['status_hex'] }}"
                                      data-status-resultado-secao>
                                    {{ $resultadoUnico['status_label'] }}
                                </span>
                            @endif
                            {{-- Herdado do "Com Sinalização" que era tile no topo: o número descreve
                                 LINHAS desta tabela, então mora no cabeçalho dela. --}}
                            @if((int) ($resumo['com_parecer'] ?? 0) > 0)
                                <span class="text-sm font-semibold text-white px-2 py-1 rounded" style="background-color:#b45309" title="Documentos com sinalização">
                                    {{ number_format((int) $resumo['com_parecer'], 0, ',', '.') }} com sinalização
                                </span>
                            @endif
                        </div>

                    </div>

                    @php
                        // Renovação automática: estado de cada certidão dos alvos DESTA página, em 2 queries.
                        $renovacoes = \App\Support\Monitoramento\RenovacaoCertidao::liberada()
                            ? app(\App\Support\Monitoramento\RenovacaoCertidao::class)->estadosDoLote((int) auth()->id(), collect($resultados->items()))
                            : [];
                    @endphp
                    <div class="space-y-5" data-resultados-lista>
                        @foreach($resultados as $resultado)
                            @include('autenticado.consulta.partials._resultado-card', [
                                'resultado' => $resultado,
                                'indice' => $loop->index,
                                'detalheAberto' => $autoAbrirDetalhe,
                                'renovacao' => $renovacoes[! empty($resultado['participante_id']) ? 'participante:'.$resultado['participante_id'] : 'cliente:'.($resultado['cliente_id'] ?? 0)] ?? [],
                                // Com vários alvos o status de cada um segue no cabeçalho da ficha,
                                // que é o que permite comparar sem rolar as respostas inteiras.
                                'exibirStatusResultado' => ! $alvoUnico,
                            ])
                        @endforeach
                    </div>
                    @if($resultados->total() > 1)
                    <div class="consulta-resultado__paginacao flex items-center justify-between gap-3 flex-wrap">
                        <span class="text-sm text-gray-600">
                            Mostrando {{ $resultados->firstItem() }}–{{ $resultados->lastItem() }} de {{ $resultados->total() }} {{ mb_strtolower($resultados->total() === 1 ? $rotulosAlvo['singular'] : $rotulosAlvo['plural']) }}
                        </span>
                        <div class="flex items-center gap-2">
                            @if($resultados->onFirstPage())
                                <span class="inline-flex min-h-10 items-center px-3 text-sm text-gray-500 bg-gray-100 border border-gray-200 rounded">Anterior</span>
                            @else
                                <a href="{{ $resultados->previousPageUrl() }}" data-link data-consulta-lote-pagination class="inline-flex min-h-10 items-center px-3 text-sm text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50">Anterior</a>
                            @endif

                            <span class="text-sm text-gray-600">Página {{ $resultados->currentPage() }} de {{ $resultados->lastPage() }}</span>

                            @if($resultados->hasMorePages())
                                <a href="{{ $resultados->nextPageUrl() }}" data-link data-consulta-lote-pagination class="inline-flex min-h-10 items-center px-3 text-sm text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50">Próxima</a>
                            @else
                                <span class="inline-flex min-h-10 items-center px-3 text-sm text-gray-500 bg-gray-100 border border-gray-200 rounded">Próxima</span>
                            @endif
                        </div>
                    </div>
                    @endif
                </div>
            @else
                <div class="bg-white rounded border border-gray-300 p-4 border-l-4 border-l-blue-500">
                    <p class="text-sm font-semibold text-gray-500">Sem resultados individuais</p>
                    <p class="mt-2 text-sm text-gray-700">O lote foi finalizado, mas ainda não há linhas individuais disponíveis para exibição.</p>
                </div>
            @endif
            @unless($temEsperaDocumental)
                @include('autenticado.consulta.partials._resultado-acoes')
            @endunless
            @unless($redeMultiufPendente)
            <details class="rede-final" id="rede-acompanhamento-concluido">
                <summary>Ver acompanhamento da consulta</summary>
                @include('autenticado.consulta.partials._rede-oficial')
            </details>
            @endunless
            @if($esperaFoco)
                    </div>
                </details>
            @endif
            </div>
        @endif
        <p class="consulta-resultado__contexto">Consulta nº {{ $lote->id }}@if($lote->created_at) · Solicitada em {{ $lote->created_at->format('d/m/Y · H:i') }}@endif</p>
    </div>
</div>

<script src="/js/consulta-lote-detalhe.js?v={{ $jsVersion }}"></script>
<script src="/js/espera-documentos.js?v={{ filemtime(public_path('js/espera-documentos.js')) }}" data-spa-init="initEsperaDocumentos"></script>
<script src="/js/consulta-mesa.js?v={{ filemtime(public_path('js/consulta-mesa.js')) }}"></script>
<script>
(function() {
    const scrollKey = 'consulta-lote-detalhe-scroll-y';

    function storePaginationScroll() {
        try {
            window.sessionStorage.setItem(scrollKey, String(window.scrollY || 0));
        } catch (_) {}
    }

    /** @return {boolean} restaurou uma posição salva — o `scrollAteResultados` usa isso pra não brigar. */
    function restorePaginationScroll() {
        try {
            const raw = window.sessionStorage.getItem(scrollKey);
            if (raw === null) {
                return false;
            }

            window.sessionStorage.removeItem(scrollKey);

            const scrollY = parseInt(raw, 10);
            if (Number.isNaN(scrollY) || scrollY < 0) {
                return false;
            }

            window.requestAnimationFrame(function() {
                window.scrollTo(0, scrollY);
            });

            return true;
        } catch (_) {}

        return false;
    }

    window.storeConsultaLoteScroll = storePaginationScroll;

    /**
     * Ao abrir a página, leva o usuário até os resultados quando eles nascem abaixo da dobra.
     * Quem clicou para VER a consulta deve chegar diretamente à tabela de resultados.
     *
     * Guardas:
     * - **só rola se precisar**: com a tabela já visível, mexer no scroll é tirar o controle de
     *   quem chegou;
     * - não rola quando há posição de paginação a restaurar (senão brigaria com ela);
     * - não rola se a página abriu com âncora (#hash) ou com scroll herdado do SPA;
     * - respeita `prefers-reduced-motion`, caindo em salto instantâneo.
     *
     * @param {boolean} tinhaScrollSalvo posição de paginação restaurada nesta carga. Vem por
     *   parâmetro porque `restorePaginationScroll()` roda ANTES e REMOVE a chave do
     *   sessionStorage — ler o storage aqui dava sempre `null` e a guarda nunca disparava, então
     *   voltar de uma página da lista rolava para o topo da tabela em vez de para a linha em que
     *   o usuário estava.
     */
    function scrollAteResultados(tinhaScrollSalvo) {
        var alvo = document.getElementById('consulta-lote-resultados');
        if (document.getElementById('espera-documentos') || ! alvo || tinhaScrollSalvo || window.location.hash || (window.scrollY || 0) > 4) {
            return;
        }

        var suave = ! window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        window.requestAnimationFrame(function () {
            var caixa = alvo.getBoundingClientRect();
            var alturaJanela = window.innerHeight || document.documentElement.clientHeight;

            // Já dá para ver o começo da tabela: fica quieto.
            if (caixa.top <alturaJanela - 120) { return; }

            alvo.scrollIntoView({ behavior: suave ? 'smooth' : 'auto', block: 'start' });
        });
    }

    document.querySelectorAll('[data-consulta-lote-pagination]').forEach(function(link) {
        link.addEventListener('click', storePaginationScroll);
    });

    var raizResultado = document.getElementById('consulta-lote-detalhe-root');
    if (raizResultado && !raizResultado.dataset.fontesNavBound) {
        raizResultado.dataset.fontesNavBound = '1';
        raizResultado.addEventListener('change', function(event) {
            var seletor = event.target.closest('[data-resultado-fonte-nav]');
            if (!seletor || !seletor.value) return;
            var ficha = seletor.closest('[data-resultado-card]');
            var fonte = Array.from(ficha.querySelectorAll('[data-fonte-chave]')).find(function(item) {
                return item.dataset.fonteChave === seletor.value;
            });
            if (!fonte) return;
            var botao = fonte.querySelector('button[aria-controls]');
            if (botao && botao.getAttribute('aria-expanded') === 'false') botao.click();
            if (botao) botao.focus({ preventScroll: true });
            fonte.scrollIntoView({
                behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
                block: 'start'
            });
            seletor.value = '';
            ajustarFontesClampadas();
        });
    }

    // Toggle da ficha completa. Uma única estrutura responsiva substitui a antiga duplicação
    // desktop/mobile e mantém o texto da ação explícito, sem depender de chevron.
    if (!window.__consultaDetalheToggleBound) {
        window.__consultaDetalheToggleBound = true;
        var detalheToggleHandler = function(e) {
            var btn = e.target.closest('[data-detalhe-toggle]');
            if (!btn) return;
            var target = document.getElementById(btn.getAttribute('data-detalhe-toggle'));
            if (!target) return;
            var hidden = target.classList.toggle('hidden');
            btn.setAttribute('aria-expanded', hidden ? 'false' : 'true');
            var label = btn.querySelector('[data-detalhe-label]');
            if (label) label.textContent = hidden ? 'Ver resultado completo' : 'Ocultar resultado completo';
            // Cards de fonte só têm altura mensurável quando a linha do CNPJ está aberta.
            if (!hidden) ajustarFontesClampadas();
        };
        document.addEventListener('click', detalheToggleHandler);
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.consultaDetalheToggle = function() {
            document.removeEventListener('click', detalheToggleHandler);
            window.__consultaDetalheToggleBound = false;
        };
    }

    // "Ver tudo / Ver menos" dos cards de fonte pesados: alterna o clamp de altura (preview ~11rem
    // → altura total) sem esconder o conteúdo. Delegado no document, 1x, com cleanup (SPA-safe).
    var FONTE_CLAMP = '11rem';
    if (!window.__consultaFonteExpandBound) {
        window.__consultaFonteExpandBound = true;
        var fonteExpandHandler = function(e) {
            var btn = e.target.closest('[data-fonte-expand]');
            if (!btn) return;
            var wrap = btn.closest('[data-fonte-bloco]');
            if (!wrap) return;
            var corpo = wrap.querySelector('[data-fonte-corpo]');
            if (!corpo) return;
            var fade = wrap.querySelector('[data-fonte-fade]');
            var label = btn.querySelector('[data-fonte-expand-label]');
            var chev = btn.querySelector('.detalhe-chevron');
            var clamped = corpo.style.maxHeight !== '' && corpo.style.maxHeight !== 'none';
            if (clamped) {
                corpo.style.maxHeight = '';
                if (fade) fade.classList.add('hidden');
                if (label) label.textContent = 'Ver menos';
                if (chev) chev.style.transform = 'rotate(180deg)';
            } else {
                corpo.style.maxHeight = FONTE_CLAMP;
                if (fade) fade.classList.remove('hidden');
                if (label) label.textContent = 'Ver tudo';
                if (chev) chev.style.transform = '';
            }
        };
        document.addEventListener('click', fonteExpandHandler);
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.consultaFonteExpand = function() {
            document.removeEventListener('click', fonteExpandHandler);
            window.__consultaFonteExpandBound = false;
        };
    }

    // Guard: se o card clampado na verdade cabe no preview, remove fade + botão (nada a expandir).
    function ajustarFontesClampadas() {
        document.querySelectorAll('[data-fonte-corpo]').forEach(function(corpo) {
            if (corpo.style.maxHeight === '' || corpo.style.maxHeight === 'none') return;
            if (corpo.offsetParent === null) return; // linha do CNPJ fechada → mede 0, não mexer
            if (corpo.scrollHeight <= corpo.clientHeight + 2) {
                corpo.style.maxHeight = '';
                var wrap = corpo.closest('[data-fonte-bloco]') || corpo.parentElement;
                var fade = wrap.querySelector('[data-fonte-fade]');
                var btn = wrap.querySelector('[data-fonte-expand]');
                var footer = wrap.querySelector('[data-fonte-footer]');
                if (fade) fade.remove();
                if (btn) btn.remove();
                // Card cabe e não tem comprovante → rodapé fica vazio: remove pra não sobrar borda.
                if (footer && !footer.querySelector('a')) footer.remove();
            }
        });
    }

    /**
     * Deep-link de Meus Arquivos (`?fonte=cnd_federal`): abre o detalhe do alvo, rola até o card
     * daquela fonte e o pisca. O card já nasce expandido pelo blade; o que falta é chegar nele —
     * um lote com 12 fontes e 3 alvos entrega o arquivo no meio de um mosaico.
     *
     * A ficha agora é única e responsiva, então existe só um `data-fonte-chave` por fonte/alvo.
     */
    var fonteDestaque = @json($fonteDestaque ?? null);

    function irAteFonteDestacada() {
        if (! fonteDestaque) { return false; }

        var candidatos = Array.prototype.slice.call(
            document.querySelectorAll('[data-fonte-chave="' + fonteDestaque.replace(/[^a-z0-9_]/gi, '') + '"]')
        );
        if (! candidatos.length) { return false; }

        var card = candidatos[0];

        card.dispatchEvent(new CustomEvent('consulta:selecionar-fonte'));
        var caixa = card.closest('[id^="consulta-detalhe-"]');
        if (caixa && caixa.classList.contains('hidden')) {
            // Pelo botão, não pela classe: é ele que mantém chevron e aria-expanded coerentes.
            var toggle = document.querySelector('[data-detalhe-toggle="' + caixa.id + '"]');
            if (toggle) { toggle.click(); } else { caixa.classList.remove('hidden'); }
        }

        var suave = ! window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        window.requestAnimationFrame(function () {
            card.scrollIntoView({ behavior: suave ? 'smooth' : 'auto', block: 'center' });
            card.style.transition = 'box-shadow .2s ease';
            card.style.boxShadow = '0 0 0 3px rgba(30, 70, 121, .35)';
            setTimeout(function () { card.style.boxShadow = ''; }, 2400);
        });

        return true;
    }

    var tinhaScrollSalvo = restorePaginationScroll();
    if (! irAteFonteDestacada()) {
        scrollAteResultados(tinhaScrollSalvo);
    }

    function tryInit(attempts) {
        if (typeof window.initConsultaLoteDetalhe === 'function') {
            window.initConsultaLoteDetalhe();
        } else if (attempts < 50) {
            setTimeout(function() { tryInit(attempts + 1); }, 100);
        }
    }

    tryInit(0);
    ajustarFontesClampadas();
})();
</script>
