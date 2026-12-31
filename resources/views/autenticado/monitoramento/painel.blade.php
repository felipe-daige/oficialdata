<x-abas-pagina familia="historico" atual="monitoramento" :cabecalho="false" class="px-4 pt-4 sm:px-6" />
{{-- Painel de Monitoramento (`/app/monitoramento` desde 2026-08-17) — a tela do produto.

     Abre por "Precisa de você": piora no último ciclo, certidão a vencer, monitorado pausado.
     Depois a carteira monitorada (ordenada pela MESMA urgência), o freio de consumo e os grupos.
     Antes desta virada o endereço era uma vitrine de catálogo — o mesmo `CatalogoFontesAvulsas` da
     consulta, reskinado — e o painel morava em `/painel`, alcançado por um botão. Ver
     `docs/produtos/consulta-cnpj/monitoramento-continuo/README.md`, "Refatoração 2026-08-17".

     Ponto único do produto: a antiga view de "clientes" foi absorvida aqui (2026-07-04).
     O monitoramento NÃO tem motor próprio — cada ciclo reusa a pipeline da consulta de CNPJ
     (ConsultaLote + ProcessarConsultaJob); o link "ver lote" abre o resultado padrão. --}}
@inject('entitlements', 'App\Services\Entitlements\EntitlementService')
@php
    // Freio de consumo do auto-monitor. O teto vale para toda conta (sem assinatura ativa vale o
    // piso), então o bloco aparece sempre que há teto. Só a EDIÇÃO exige a assinatura ativa da
    // conta (a do dono), a mesma linha que o freio lê e que o POST grava.
    $u = auth()->user();
    $assinaturaConta = $u ? $entitlements->assinaturaDoFreio($u) : null;
    $capEfetivo = $u ? $entitlements->consumptionCap($u) : 0;
    $freioVisivel = $assinaturaConta !== null || $capEfetivo > 0;
    $consumoCiclo = $u ? $entitlements->consumoMonitoramentoNoCiclo($u) : 0;
    $capPadrao = $u ? $entitlements->tetoPadraoDoFreio($u) : 0;
    $limiteAtual = $assinaturaConta?->limite_consumo_automatico;
    $precos = app(\App\Services\PricingCatalogService::class);
    $projecaoCiclo = $consumoCiclo + collect($assinaturas)->where('vence_no_ciclo', true)->sum('custo_ciclo');
    $pctConsumo = $capEfetivo > 0 ? min(100, (int) round($consumoCiclo * 100 / $capEfetivo)) : 0;
    $corBarra = $pctConsumo >= 100 ? '#dc2626' : ($pctConsumo >= 80 ? '#b45309' : '#1f2937');

    // ── Resumo da carteira ────────────────────────────────────────────────────────────────────
    // O subtítulo da tela era institucional ("Reconsultamos seus alvos na frequência que você
    // definir") e repetia em toda visita o que o usuário já contratou. Quem já monitora quer
    // saber o ESTADO: quantos alvos, quantos parados, quando cai a próxima varredura, quanto
    // custa. A frase institucional continua — só para quem ainda não monitora ninguém.
    // Contagens por FICHA (o que a tela mostra): as renovações de um alvo são N assinaturas numa
    // ficha só, e "Acompanhados 3" com uma empresa na lista não bate. Custo e próxima data seguem
    // por assinatura, que é onde o valor e a agenda moram.
    $fichas = $fichas ?? $assinaturas;
    $nAtivos = $fichas->where('status', 'ativo')->count();
    $nPausados = $fichas->where('status', 'pausado')->count();
    $nPiorou = $fichas->where('urgencia', 0)->count();
    $nAtencao = collect($precisaDeVoce['urgencia'] ?? [])->filter(fn ($rank) => $rank < 3)->count();
    $custoMes = $assinaturas->where('status', 'ativo')->sum('custo_mes');
    // A próxima varredura da CARTEIRA é a mais próxima entre as ativas; ignora as vencidas
    // (proxima_dias < 0), que não são uma promessa de data e sim uma fila esperando o ciclo.
    $proximaCarteira = $assinaturas
        ->where('status', 'ativo')
        ->pluck('proxima_dias')
        ->filter(fn ($d) => $d !== null && $d >= 0)
        ->min();

    // "em 12 dias" e não "13/09/2026": a data absoluta obriga o usuário a fazer a subtração de
    // cabeça toda vez. A data fica ao lado, menor — quem precisa dela ainda a tem.
    // Fonte única do rótulo: o mesmo texto é escrito pelo JSON de `alterarFrequencia`, que
    // repinta a linha sem recarregar a página.
    $emDias = fn (?int $d) => \App\Support\Monitoramento\ProximaVerificacao::rotulo($d);
    $faz = function (?int $d) {
        if ($d === null) {
            return null;
        }

        return match (true) {
            $d <= 0 => 'Hoje',
            $d === 1 => 'Ontem',
            $d < 30 => "Há {$d} dias",
            default => 'Há '.max(1, (int) round($d / 30)).' meses',
        };
    };
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8 space-y-4 sm:space-y-6">
    <header class="overflow-hidden rounded text-white" style="background-color: var(--ui-action)">
        <div class="px-4 py-3 sm:px-5 sm:py-4">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="max-w-2xl">
                    <h1 class="text-lg font-bold tracking-tight text-white sm:text-xl">Seus monitoramentos</h1>
                    <p class="mt-0.5 text-sm leading-relaxed" style="color: #bfd4ec">
                        Nós repetimos as consultas na frequência escolhida, comparamos cada resultado e avisamos quando algo muda ou precisa da sua atenção.
                    </p>
                </div>
                <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap lg:justify-end">
                    <x-botao-faixa href="/app/monitoramento/historico">
                        <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        Histórico
                    </x-botao-faixa>
                    <x-botao-faixa onclick="modalPainel('modal-monitorar', true)">Grupos</x-botao-faixa>
                    <x-botao-faixa variante="principal" href="/app/monitoramento/contratar" class="col-span-2">
                        <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                        Adicionar monitoramento
                    </x-botao-faixa>
                </div>
            </div>
        </div>
        @if($assinaturas->isNotEmpty())
            <div class="grid grid-cols-2 border-t lg:grid-cols-4" style="border-color: rgba(255,255,255,.18); background-color: rgba(0,0,0,.08)">
                <div class="px-4 py-2 sm:px-5">
                    <span class="block text-sm" style="color: #bfd4ec">Acompanhados</span>
                    <span class="block text-sm font-bold text-white">{{ $fichas->count() }}</span>
                </div>
                <div class="border-l px-4 py-2 sm:px-5" style="border-color: rgba(255,255,255,.18)">
                    <span class="block text-sm" style="color: #bfd4ec">Em funcionamento</span>
                    <span class="block text-sm font-bold text-white">{{ $nAtivos }}</span>
                </div>
                <div class="border-t px-4 py-2 sm:border-l sm:px-5 lg:border-t-0" style="border-color: rgba(255,255,255,.18)">
                    <span class="block text-sm" style="color: #bfd4ec">Precisam de atenção</span>
                    <span class="block text-sm font-bold text-white">{{ $nAtencao }}</span>
                </div>
                <div class="border-l border-t px-4 py-2 sm:px-5 lg:border-t-0" style="border-color: rgba(255,255,255,.18)">
                    <span class="block text-sm" style="color: #bfd4ec">Próxima verificação</span>
                    <span class="block text-sm font-bold text-white">{{ $proximaCarteira !== null ? $emDias($proximaCarteira) : 'A programar' }}</span>
                </div>
            </div>
        @endif
    </header>

    @if(!empty($reconciliacaoDowngrade))
        @php $_rec = $reconciliacaoDowngrade; @endphp
        <div class="bg-white rounded border border-gray-300 border-l-4 p-4" style="border-left-color: var(--ui-tint-amber-text)">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="text-sm font-bold text-gray-900">Ajuste de plano necessário</h2>
                    <p class="text-sm text-gray-600 mt-0.5">
                        Seu plano atual permite monitorar até <span class="font-semibold">{{ $_rec['cap'] }}</span> CNPJ(s), mas você tem <span class="font-semibold">{{ $_rec['ocupados'] }}</span> ativos.
                        Escolha quais manter, os demais ficam pausados (dados preservados) e podem ser reativados depois.
                    </p>
                </div>
                <button type="button" onclick="modalPainel('modal-reconciliar', true)"
                    class="inline-flex items-center justify-center gap-2 rounded px-4 py-2 text-sm font-semibold text-white transition hover:opacity-90 whitespace-nowrap" style="background-color: #b45309">
                    Escolher CNPJs
                </button>
            </div>
        </div>

        <x-modal-painel id="modal-reconciliar" titulo="Manter monitorados ativos" tamanho="pequena">
            <x-slot:subtitulo>Selecione até <span class="font-semibold">{{ $_rec['cap'] }}</span>. <span id="reconciliar-contador" class="font-semibold"></span></x-slot:subtitulo>
            <x-slot:corpo>
                <div class="p-2 divide-y divide-gray-100">
                    @foreach($assinaturas as $a)
                        @php $_downgrade = ($a['pausada_motivo'] ?? null) === \App\Models\MonitoramentoAssinatura::MOTIVO_DOWNGRADE; @endphp
                        <label class="flex items-center gap-3 px-2 py-2.5 cursor-pointer hover:bg-gray-50">
                            <input type="checkbox" name="reconciliar-item" value="{{ $a['id'] }}" data-reconciliar {{ $_downgrade ? '' : 'checked' }}
                                class="h-4 w-4 rounded border-gray-300">
                            <span class="flex-1 min-w-0">
                                <span class="block text-sm font-medium text-gray-900 truncate">{{ $a['alvo_nome'] }}</span>
                                <span class="block text-sm text-gray-500">{{ $a['alvo_doc'] ?? ($a['membros'] !== null ? $a['membros'].' membros' : '-') }}{{ $_downgrade ? ' · pausado por downgrade' : '' }}</span>
                            </span>
                            <span class="text-sm font-semibold" style="color: {{ $a['status'] === 'ativo' ? 'var(--ui-tint-green-text)' : 'var(--ui-text-faint)' }}">{{ $a['status'] }}</span>
                        </label>
                    @endforeach
                </div>
            </x-slot:corpo>
            <x-slot:rodape>
                <x-acoes-modal fechar="modalPainel('modal-reconciliar', false)">
                    <x-botao-modal id="reconciliar-salvar" data-cap="{{ $_rec['cap'] }}">Salvar seleção</x-botao-modal>
                </x-acoes-modal>
            </x-slot:rodape>
        </x-modal-painel>

        <script>
        (function () {
            var cap = {{ (int) $_rec['cap'] }};
            var boxes = function () { return Array.prototype.slice.call(document.querySelectorAll('[data-reconciliar]')); };
            var contador = document.getElementById('reconciliar-contador');
            var salvar = document.getElementById('reconciliar-salvar');
            function marcados() { return boxes().filter(function (b) { return b.checked; }); }
            function atualizar() {
                var n = marcados().length;
                if (contador) { contador.textContent = n + ' de ' + cap + ' selecionado(s)'; contador.style.color = n > cap ? 'var(--ui-tint-red-text)' : 'var(--ui-text-soft)'; }
                if (salvar) { salvar.disabled = n > cap; salvar.style.opacity = n > cap ? '0.5' : '1'; }
            }
            boxes().forEach(function (b) { b.addEventListener('change', atualizar); });
            atualizar();
            if (salvar) {
                salvar.addEventListener('click', function () {
                    var ids = marcados().map(function (b) { return parseInt(b.value, 10); });
                    salvar.disabled = true;
                    var token = document.querySelector('meta[name="csrf-token"]');
                    fetch('/app/monitoramento/reconciliar-limite', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token ? token.getAttribute('content') : '', 'Accept': 'application/json' },
                        body: JSON.stringify({ manter: ids }),
                    }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; }); })
                    .then(function (res) {
                        if (res.ok && res.j.success) { window.location.reload(); }
                        else { alert((res.j && res.j.error) || 'Não foi possível salvar. Tente novamente.'); salvar.disabled = false; }
                    }).catch(function () { alert('Erro de rede.'); salvar.disabled = false; });
                });
            }
        })();
        </script>
    @endif

    {{-- ═══ Precisa de você ═══════════════════════════════════════════════════════════════════
         A tela do produto abria com uma tabela de assinaturas e a data da próxima execução —
         calada sobre o que os ciclos já tinham detectado. O motor sabia: `DiffPorFonte` compara
         ciclo a ciclo fonte a fonte, `AvaliarMudancaSituacao` avisa a certidão a vencer, o command
         pausa por saldo e por falhas. Os três desaguavam só em notificação; aqui a tela passa a
         mostrar o mesmo (`Services\Monitoramento\PrecisaDeVoce` — nada é recalculado, para a tela
         nunca discordar do aviso que o usuário recebeu).

         Ordem = a que a informação apodrece: piora (fato novo sobre o alvo, e o que custa
         dinheiro) → certidão vencendo (tem data marcada) → pausa (o produto parou de olhar). O que
         está quieto não é bloco: é a lista logo abaixo, que abre na mesma ordem.

         Sinal é FILETE na borda esquerda, não moldura âmbar em volta de tudo — a moldura pintaria
         de alarme também o rodapé e a lista (mesma correção do painel de processos, 2026-08-10). --}}
    @php $_pv = $precisaDeVoce ?? ['pioras' => [], 'vencendo' => [], 'pausadas' => [], 'totais' => ['pioras' => 0, 'vencendo' => 0, 'pausadas' => 0], 'tem_acao' => false]; @endphp
    {{-- 🔴 O estado VAZIO não é um card com moldura, header e 8 linhas de altura anunciando que
         não há nada — era isso que ocupava o topo da tela na maioria das visitas (a fila fica
         vazia quase sempre, por construção: ela só enche quando algo dá errado). Uma caixa
         grande e branca dizendo "nada aqui" é a definição de tela morta.

         Vazio vira UMA faixa fina de confirmação, verde, sem header próprio. Cheia, volta a ser
         o card com moldura e os três blocos. A altura da tela passa a acompanhar o que há para
         fazer, em vez de reservar espaço para o silêncio. --}}
    @if(! $_pv['tem_acao'] && $assinaturas->isEmpty())
        {{-- Carteira zerada: aqui o espaço é merecido — é a única chance de explicar o produto
             para quem chegou, e o botão precisa estar no caminho do olho, não só no cabeçalho. --}}
        <div id="painel-precisa-de-voce" class="bg-white rounded border border-gray-300 px-6 py-10 text-center">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full" style="background-color: var(--ui-tint-green-bg)">
                <svg class="h-6 w-6" fill="none" stroke="#047857" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                </svg>
            </div>
            <p class="mt-3 text-base font-bold text-gray-900">Você ainda não monitora ninguém</p>
            <p class="mx-auto mt-1.5 max-w-md text-sm leading-relaxed text-gray-500">
                Monitorar é repetir sozinho uma consulta que você já faz. O sistema reconsulta na
                frequência que você definir e avisa quando o resultado muda, você só volta aqui
                quando algo mudou.
            </p>
            <a href="/app/monitoramento/contratar" data-link
               class="mt-5 inline-flex items-center gap-2 rounded px-4 py-2 text-sm font-medium text-white transition hover:opacity-90" style="background-color: #047857">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"></path></svg>
                Monitorar meu primeiro alvo
            </a>
        </div>
    @elseif(! $_pv['tem_acao'])
        <div id="painel-precisa-de-voce" class="flex items-center gap-3 rounded border border-l-4 px-4 py-3"
             style="background-color: var(--ui-tint-green-bg); border-color: var(--ui-tint-green-border); border-left-color: var(--ui-tint-green-text)">
            <svg class="h-5 w-5 shrink-0" fill="none" stroke="#047857" stroke-width="2.25" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
            </svg>
            <div class="min-w-0">
                <p class="text-sm font-semibold" style="color: var(--ui-tint-green-text)">Nada exige sua atenção agora</p>
                <p class="text-sm leading-snug" style="color: var(--ui-tint-green-text)">
                    Nenhuma piora no último ciclo, nenhuma certidão a vencer em 30 dias, nenhum monitorado parado.
                </p>
            </div>
            @if($proximaCarteira !== null)
                <span class="ml-auto hidden shrink-0 text-sm sm:block" style="color: var(--ui-tint-green-text)">
                    Próxima varredura {{ lcfirst($emDias($proximaCarteira)) }}
                </span>
            @endif
        </div>
    @else
    <div id="painel-precisa-de-voce" class="bg-white rounded border border-gray-300 border-l-4 overflow-hidden" style="border-left-color: var(--ui-tint-amber-text)">
        <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center gap-2">
            <span class="text-base font-semibold" style="color: var(--ui-tint-amber-text)">
                Precisa de você
            </span>
            @php $_totalAcoes = ($_pv['totais']['pioras'] ?? 0) + ($_pv['totais']['vencendo'] ?? 0) + ($_pv['totais']['pausadas'] ?? 0); @endphp
            <span class="inline-flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-sm font-bold text-white" style="background-color: #b45309">{{ $_totalAcoes }}</span>
        </div>

        {{-- ── Piorou ────────────────────────────────────────────────────────────────────────
             Nomeia a FONTE, não o resumo: "Protestos" é acionável, "situação piorou" não é — e o
             resumo do ciclo (`situacao_geral`) sequer enxerga protesto, CADIN, sanção ou dívida
             ativa, que é o buraco que o `DiffPorFonte` fechou. --}}
        @if(! empty($_pv['pioras']))
            <div class="border-b border-gray-200">
                <div class="px-4 py-2 border-b border-gray-100">
                    <span class="text-sm font-bold text-gray-600">Piorou desde o ciclo anterior</span>
                </div>
                <ul class="divide-y divide-gray-100">
                    @foreach($_pv['pioras'] as $_p)
                        <li class="px-4 py-2.5 flex items-start justify-between gap-3 flex-wrap" data-piora="{{ $_p['assinatura_id'] }}">
                            <div class="min-w-0">
                                <span class="block text-sm font-medium text-gray-900">{{ $_p['alvo_nome'] }}</span>
                                <span class="block text-sm" style="color: var(--ui-tint-red-text)">{{ implode(' · ', $_p['fontes']) }}</span>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                @if($_p['quando'])
                                    <span class="font-mono text-sm text-gray-500">{{ $_p['quando'] }}</span>
                                @endif
                                @if($_p['lote_id'])
                                    <a href="{{ route('app.consulta.lote.show', ['id' => $_p['lote_id']]) }}" data-link
                                       class="text-sm underline" style="color: #2563eb">ver o resultado</a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if($_pv['totais']['pioras'] > count($_pv['pioras']))
                    <p class="px-4 py-1.5 text-sm text-gray-500">
                        e mais {{ $_pv['totais']['pioras'] - count($_pv['pioras']) }}, 
                        <a href="/app/monitoramento/historico" data-link class="underline">ver o histórico</a>
                    </p>
                @endif
            </div>
        @endif

        {{-- ── Certidão vencendo ─────────────────────────────────────────────────────────────
             Mesma janela de 30 dias do alerta (`AvaliarMudancaSituacao::JANELA_VALIDADE_DIAS`).
             O vocabulário é de VENCIMENTO e não reusa `PrazoRelativo`, que mede início de prazo
             processual e proíbe as próprias palavras de sugerirem vencimento. --}}
        @if(! empty($_pv['vencendo']))
            <div class="border-b border-gray-200">
                <div class="px-4 py-2 border-b border-gray-100">
                    <span class="text-sm font-bold text-gray-600">Certidão a vencer</span>
                </div>
                <ul class="divide-y divide-gray-100">
                    @foreach($_pv['vencendo'] as $_v)
                        <li class="px-4 py-2.5 flex items-center justify-between gap-3 flex-wrap" data-vencendo="{{ $_v['assinatura_id'] }}">
                            <span class="text-sm font-medium text-gray-900 min-w-0 truncate">{{ $_v['alvo_nome'] }}</span>
                            <span class="flex items-center gap-2 shrink-0">
                                <span class="text-sm font-semibold" style="color: {{ $_v['cor'] }}">{{ $_v['rotulo'] }}</span>
                                <span class="font-mono text-sm text-gray-500">{{ $_v['data'] }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
                @if($_pv['totais']['vencendo'] > count($_pv['vencendo']))
                    <p class="px-4 py-1.5 text-sm text-gray-500">e mais {{ $_pv['totais']['vencendo'] - count($_pv['vencendo']) }} na lista abaixo</p>
                @endif
            </div>
        @endif

        {{-- ── Pausado ───────────────────────────────────────────────────────────────────────
             Pausa é silêncio indistinguível de "nada aconteceu": a linha continua na lista com
             cara de coberta e o ciclo não roda. Vermelho, e sem saldo primeiro — é a única pausa
             que o usuário resolve sozinho, e a única que volta a acontecer amanhã se não resolver. --}}
        @if(! empty($_pv['pausadas']))
            <div class="border-b border-gray-200">
                <div class="px-4 py-2 border-b border-gray-100 flex items-center justify-between gap-2">
                    <span class="text-sm font-bold text-gray-600">
                        {{ $_pv['totais']['pausadas'] }} {{ $_pv['totais']['pausadas'] === 1 ? 'monitorado pausado' : 'monitorados pausados' }}
                    </span>
                    @if(collect($_pv['pausadas'])->contains('sem_saldo', true))
                        <a href="/app/saldo" data-link class="text-sm font-semibold underline" style="color: var(--ui-tint-red-text)">Adicionar saldo</a>
                    @endif
                </div>
                <ul class="divide-y divide-gray-100">
                    @foreach($_pv['pausadas'] as $_pa)
                        <li class="px-4 py-2.5 flex items-center justify-between gap-3 flex-wrap" data-pausada="{{ $_pa['assinatura_id'] }}">
                            <span class="text-sm font-medium text-gray-900 min-w-0 truncate">{{ $_pa['alvo_nome'] }}</span>
                            <span class="w-44 shrink-0 text-center"><span class="inline-flex px-1.5 py-0.5 rounded text-white text-sm" style="background-color: {{ $_pa['sem_saldo'] ? '#b91c1c' : '#6b7280' }}">{{ $_pa['motivo_label'] }}</span></span>
                        </li>
                    @endforeach
                </ul>
                <p class="px-4 py-1.5 text-sm text-gray-500">
                    Enquanto a pausa durar, o alvo não é reconsultado, nem por alerta, nem nesta tela.
                    Reative na lista abaixo.
                </p>
            </div>
        @endif
    </div>
    @endif

    @include('autenticado.monitoramento._carteira-monitorada')

    {{-- A marcação abaixo é preservada por uma entrega para facilitar rollback visual, mas não é
         renderizada. A ficha responsiva acima substitui a tabela desktop e os cards mobile
         duplicados por um único contrato de informação. --}}
    @if(false)
    {{-- ═══ Monitorados ═══════════════════════════════════════════════════════════════════════
         🔴 A tabela tinha 9 colunas e QUATRO delas repetiam o mesmo valor em toda linha (plano,
         frequência, custo/ciclo, custo/mês são propriedades do KIT contratado, não do alvo). Uma
         coluna que nunca varia não informa nada e ainda rouba largura das que variam. Aqui:

           · Plano e frequência viram UMA célula ("Compliance · mensal") — são a mesma resposta.
           · Custo/ciclo e custo/mês viram UMA célula empilhada — o mês é derivado do ciclo.
           · "Última execução: —" (o estado de toda linha nova) virou uma frase que diz o que vai
             acontecer, não um travessão que não diz nada.
           · "Próxima: 13/09/2026" ganhou o "em N dias" e uma barra fina de cadência: a data
             absoluta obriga o leitor a fazer a subtração, e é a subtração que ele quer.
           · Status deixou de ser uma pílula verde gritando "ativo" em TODA linha — verde em tudo
             não é sinal, é ruído de fundo. Ativo é um ponto discreto; pílula só para exceção
             (pausado, sem saldo, aguardando ciclo), que é onde o olho precisa ir.
           · As duas ações viraram um menu ⋮ (mesmo componente do resto do app), o que devolve
             largura à tabela e tira dois links sublinhados de dentro de cada linha. --}}
    <div id="painel-monitorados" class="bg-white rounded border border-gray-300 overflow-hidden">
        <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-2 flex-wrap">
            <span class="text-base font-semibold text-gray-900">Monitorados ({{ $assinaturas->count() }})</span>
            @if($custoMes > 0)
                <span class="text-sm text-gray-500">
                    {{ $nAtivos === 1 ? 'O ativo custa' : "Os {$nAtivos} ativos custam" }}
                    <span class="font-semibold text-gray-800">≈ {{ \App\Support\Dinheiro::brl($custoMes) }}</span> por mês
                </span>
            @endif
        </div>
        @if($assinaturas->isEmpty())
            <div class="px-6 py-8 text-center">
                <p class="text-sm font-medium text-gray-700">Nenhum alvo sob monitoramento</p>
                <p class="mx-auto mt-1 max-w-sm text-sm text-gray-500">
                    Escolha um alvo em “Novo monitorado” e diga com que frequência devemos reconsultar.
                </p>
            </div>
        @else
            {{-- Filtro e busca aparecem quando a lista deixa de caber no olho de uma vez. Com 4
                 linhas eles seriam mais cromo do que ajuda; com 15 são a diferença entre achar e
                 rolar. Tudo client-side: a lista inteira já está na página. --}}
            @if($assinaturas->count() >= 5)
                <div class="flex flex-wrap items-center gap-2 border-b border-gray-200 px-4 py-2.5" data-mon-filtros>
                    @php
                        $_chips = [
                            ['k' => 'todos', 'rotulo' => 'Todos', 'n' => $assinaturas->count()],
                            ['k' => 'piorou', 'rotulo' => 'Piorou', 'n' => $nPiorou],
                            ['k' => 'ativo', 'rotulo' => 'Ativos', 'n' => $nAtivos - $nPiorou],
                            ['k' => 'pausado', 'rotulo' => 'Parados', 'n' => $nPausados],
                        ];
                    @endphp
                    @foreach($_chips as $_c)
                        @continue($_c['k'] !== 'todos' && $_c['n'] === 0)
                        <button type="button" data-mon-chip="{{ $_c['k'] }}"
                            class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-sm font-medium transition {{ $_c['k'] === 'todos' ? 'border-gray-800 bg-gray-800 text-white' : 'border-gray-300 bg-white text-gray-600 hover:bg-gray-50' }}">
                            {{ $_c['rotulo'] }}
                            <span class="text-sm opacity-70">{{ $_c['n'] }}</span>
                        </button>
                    @endforeach
                    <div class="relative w-full sm:ml-auto sm:w-auto">
                        <svg class="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"></path></svg>
                        <input type="search" data-mon-busca placeholder="Buscar nome ou CNPJ" autocomplete="off"
                            class="h-8 w-full rounded border border-gray-300 pl-8 pr-2 text-sm text-gray-700 focus:border-gray-500 focus:outline-none sm:w-52 sm:focus:w-64">
                    </div>
                </div>
                <p data-mon-vazio hidden class="px-4 py-8 text-center text-sm text-gray-500">Nenhum monitorado bate com esse filtro.</p>
            @endif

            {{-- Mobile: cards empilhados (a tabela não cabe em tela estreita). Os pares
                 "rótulo: valor" que enchiam o card viraram duas colunas de fato — o cartão antigo
                 repetia "Plano:", "Frequência:", "Custo/ciclo:", "Custo/mês:", "Próxima:" e
                 "Última execução:" em CADA alvo, seis rótulos para quatro dados. --}}
            <div class="md:hidden divide-y divide-gray-100" data-mon-lista>
                @foreach($assinaturas as $a)
                    @php
                        $sit = strtolower((string) ($a['ultima']['situacao'] ?? ''));
                        $hex = $sit === 'regular' ? '#047857'
                             : ($sit === 'irregular' ? '#dc2626'
                             : ($sit === 'atencao' ? '#b45309'
                             : (($a['ultima']['status'] ?? '') === 'erro' ? '#b45309' : '#9ca3af')));
                        $piorou = ($a['urgencia'] ?? 3) === 0;
                        $ativo = $a['status'] === 'ativo';
                        $pd = $a['proxima_dias'] ?? null;
                        $freqDias = max(1, (int) ($a['frequencia_dias'] ?? 30));
                        // Quanto do intervalo entre duas varreduras já correu. Vencida (pd < 0)
                        // fica cheia: o ciclo acabou, ela está na fila.
                        $prog = ($ativo && $pd !== null)
                            ? max(0, min(100, (int) round((($freqDias - $pd) / $freqDias) * 100)))
                            : 0;
                        $filtro = $piorou ? 'piorou' : ($ativo ? 'ativo' : 'pausado');
                        $chave = mb_strtolower($a['alvo_nome'].' '.($a['alvo_doc'] ?? ''));
                    @endphp
                    <div class="px-4 py-3 {{ $piorou ? 'border-l-2' : '' }}" @if($piorou) style="border-left-color: var(--ui-tint-red-text)" @endif
                         data-mon-item data-mon-estado="{{ $filtro }}" data-mon-chave="{{ $chave }}">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <span class="block text-sm font-semibold text-gray-900">{{ $a['alvo_nome'] }}</span>
                                @if($a['alvo_tipo'] === 'grupo')
                                    <span class="mt-0.5 inline-flex rounded px-1.5 py-0.5 text-sm text-white" style="background-color: #6366f1">grupo · {{ $a['membros'] }} {{ $a['membros'] === 1 ? 'membro' : 'membros' }}</span>
                                @else
                                    <span class="block font-mono text-sm text-gray-500">{{ $a['alvo_doc'] }}</span>
                                @endif
                            </div>
                            <div class="flex shrink-0 items-center gap-1">
                                @if($piorou)
                                    <span class="inline-flex rounded px-1.5 py-0.5 text-sm font-semibold text-white" style="background-color: #b91c1c">piorou</span>
                                @endif
                                @if(! $ativo)
                                    <span class="inline-flex rounded px-1.5 py-0.5 text-sm font-semibold text-white" style="background-color: {{ ($a['pausada_motivo'] ?? null) === 'saldo' ? '#b91c1c' : '#b45309' }}">
                                        {{ ['saldo' => 'sem saldo', 'falhas' => 'falhas seguidas', 'manual' => 'pausado'][$a['pausada_motivo'] ?? ''] ?? 'pausado' }}
                                    </span>
                                @elseif(!empty($a['aguardando_ciclo']))
                                    <span class="inline-flex rounded px-1.5 py-0.5 text-sm font-semibold text-white" style="background-color: #6b7280">aguardando próximo ciclo</span>
                                @endif
                                <x-acoes-menu trigger="kebab" label="Ações de {{ $a['alvo_nome'] }}">
                                    @if($a['ultima'] && $a['ultima']['lote_id'])
                                        <a href="{{ route('app.consulta.lote.show', ['id' => $a['ultima']['lote_id']]) }}" data-link data-acoes-item role="menuitem"
                                           class="flex w-full items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm text-gray-700 transition-colors hover:bg-gray-50">Ver último resultado</a>
                                    @endif
                                    @if($ativo)
                                        <button type="button" data-acoes-item role="menuitem" onclick="painelAcao('{{ route('app.monitoramento.assinatura.pausar', ['id' => $a['id']]) }}', 'POST')"
                                            class="flex w-full items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm text-gray-700 transition-colors hover:bg-gray-50">Pausar</button>
                                    @else
                                        <button type="button" data-acoes-item role="menuitem" onclick="painelAcao('{{ route('app.monitoramento.assinatura.reativar', ['id' => $a['id']]) }}', 'POST')"
                                            class="flex w-full items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm transition-colors hover:bg-gray-50" style="color: var(--ui-tint-green-text)">Reativar</button>
                                    @endif
                                    <button type="button" data-acoes-item role="menuitem" data-confirmar="Cancelar este monitoramento?" onclick="painelAcao('{{ route('app.monitoramento.assinatura.cancelar', ['id' => $a['id']]) }}', 'DELETE')"
                                        class="flex w-full items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm transition-colors hover:bg-red-50" style="color: var(--ui-tint-red-text)">Cancelar monitoramento</button>
                                </x-acoes-menu>
                            </div>
                        </div>

                        <p class="mt-1.5 text-sm text-gray-500">{{ $a['plano_nome'] }} <span class="text-gray-300">·</span> <span class="capitalize">{{ $a['frequencia'] }}</span> <span class="text-gray-300">·</span> {{ \App\Support\Dinheiro::brl($a['custo_ciclo']) }}/varredura</p>

                        <div class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1">
                            <div class="min-w-0">
                                <span class="block text-sm text-gray-500">Última</span>
                                @if($a['ultima'])
                                    <span class="mt-0.5 flex items-center gap-1.5">
                                        <span class="inline-flex rounded px-1.5 py-0.5 text-sm capitalize text-white" style="background-color: {{ $hex }}">{{ $a['ultima']['situacao'] ?? $a['ultima']['status'] }}</span>
                                        <span class="text-sm text-gray-500">{{ $faz($a['ultima']['dias']) }}</span>
                                    </span>
                                @else
                                    <span class="mt-0.5 block text-sm text-gray-500">ainda não rodou</span>
                                @endif
                            </div>
                            <div class="min-w-0">
                                <span class="block text-sm text-gray-500">Próxima</span>
                                @if($ativo && $pd !== null)
                                    <span class="mt-0.5 block text-sm font-semibold {{ $pd < 0 ? '' : 'text-gray-700' }}" @if($pd < 0) style="color: var(--ui-tint-amber-text)" @endif>{{ $emDias($pd) }}</span>
                                    <span class="block font-mono text-sm text-gray-500">{{ $a['proxima_em'] }}</span>
                                @else
                                    <span class="mt-0.5 block text-sm text-gray-500">parada</span>
                                @endif
                            </div>
                        </div>

                        @if($ativo && $pd !== null)
                            <div class="mt-2 h-0.5 w-full overflow-hidden rounded bg-gray-100" aria-hidden="true">
                                <div class="h-0.5 rounded" style="width: {{ $prog }}%; background-color: {{ $pd < 0 ? '#b45309' : 'var(--ui-tint-action-bg)' }}"></div>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="hidden overflow-x-auto md:block" data-mon-lista>
                <table class="min-w-full">
                    <thead>
                        <tr class="border-b border-gray-200 text-sm text-gray-500">
                            <th class="w-full px-4 py-2.5 text-left font-semibold">Alvo</th>
                            <th class="whitespace-nowrap px-3 text-left font-semibold">O que monitoramos</th>
                            <th class="whitespace-nowrap px-3 text-center font-semibold">Última varredura</th>
                            <th class="whitespace-nowrap px-3 text-left font-semibold">Próxima</th>
                            <th class="px-3 text-right font-semibold">Custo</th>
                            <th class="whitespace-nowrap px-3 text-center font-semibold">Situação</th>
                            <th class="px-2 text-right font-semibold"><span class="sr-only">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($assinaturas as $a)
                            @php
                                $sit = strtolower((string) ($a['ultima']['situacao'] ?? ''));
                                $hex = $sit === 'regular' ? '#047857'
                                     : ($sit === 'irregular' ? '#dc2626'
                                     : ($sit === 'atencao' ? '#b45309'
                                     : (($a['ultima']['status'] ?? '') === 'erro' ? '#b45309' : '#9ca3af')));
                                $piorou = ($a['urgencia'] ?? 3) === 0;
                                $ativo = $a['status'] === 'ativo';
                                $pd = $a['proxima_dias'] ?? null;
                                $freqDias = max(1, (int) ($a['frequencia_dias'] ?? 30));
                                $prog = ($ativo && $pd !== null)
                                    ? max(0, min(100, (int) round((($freqDias - $pd) / $freqDias) * 100)))
                                    : 0;
                                $filtro = $piorou ? 'piorou' : ($ativo ? 'ativo' : 'pausado');
                                $chave = mb_strtolower($a['alvo_nome'].' '.($a['alvo_doc'] ?? ''));
                            @endphp
                            <tr class="transition-colors hover:bg-gray-50"
                                data-mon-item data-mon-estado="{{ $filtro }}" data-mon-chave="{{ $chave }}">
                                {{-- Alvo. O filete vermelho fica NA célula (borda esquerda da <tr>
                                     não pinta em todos os browsers com border-collapse). --}}
                                <td class="px-4 py-3 {{ $piorou ? 'border-l-2' : 'border-l-2 border-transparent' }}"
                                    @if($piorou) style="border-left-color: var(--ui-tint-red-text)" @endif>
                                    <span class="block text-sm font-semibold text-gray-900">{{ $a['alvo_nome'] }}</span>
                                    @if($a['alvo_tipo'] === 'grupo')
                                        <span class="mt-0.5 inline-flex rounded px-1.5 py-0.5 text-sm text-white" style="background-color: #6366f1">grupo · {{ $a['membros'] }} {{ $a['membros'] === 1 ? 'membro' : 'membros' }}</span>
                                    @else
                                        <span class="block font-mono text-sm text-gray-500">{{ $a['alvo_doc'] }}</span>
                                    @endif
                                </td>

                                {{-- Plano + frequência: uma resposta só ("o quê, de quanto em quanto tempo"). --}}
                                <td class="px-3 py-3">
                                    <span class="block text-sm text-gray-700">{{ $a['plano_nome'] }}</span>
                                    <span class="block text-sm capitalize text-gray-500">{{ $a['frequencia'] }}</span>
                                </td>

                                <td class="text-center px-3 py-3">
                                    @if($a['ultima'])
                                        <span class="flex justify-center items-center gap-1.5">
                                            <span class="inline-flex rounded px-1.5 py-0.5 text-sm capitalize text-white" style="background-color: {{ $hex }}">{{ $a['ultima']['situacao'] ?? $a['ultima']['status'] }}</span>
                                            {{-- Sem este selo a linha do alvo que ACABOU de piorar exibe "Regular" em verde
                                                 logo abaixo do bloco vermelho que o denuncia. Não é bug do badge: ele mostra
                                                 `situacao_geral`, que resume o ciclo olhando só as certidões de regularidade
                                                 e a situação cadastral — protesto, CADIN e sanção não o movem. São dois
                                                 fatos diferentes, e calar o segundo faz o primeiro parecer errado. --}}
                                            @if($piorou)
                                                <span class="inline-flex rounded px-1.5 py-0.5 text-sm font-semibold text-white" style="background-color: #b91c1c" title="Uma das consultas monitoradas piorou em relação ao ciclo anterior">piorou</span>
                                            @endif
                                        </span>
                                        <span class="mt-0.5 block text-sm text-gray-500">{{ $faz($a['ultima']['dias']) }} <span class="font-mono">· {{ $a['ultima']['data'] }}</span></span>
                                    @else
                                        {{-- Era um travessão. Um alvo recém-contratado tem TODAS as
                                             linhas assim, e a coluna inteira virava um campo de "—". --}}
                                        <span class="text-sm text-gray-500">ainda não rodou</span>
                                    @endif
                                </td>

                                <td class="px-3 py-3">
                                    @if($ativo && $pd !== null)
                                        <span class="block text-sm font-semibold {{ $pd < 0 ? '' : 'text-gray-800' }}" @if($pd < 0) style="color: var(--ui-tint-amber-text)" @endif>{{ $emDias($pd) }}</span>
                                        <span class="block font-mono text-sm text-gray-500">{{ $a['proxima_em'] }}</span>
                                        {{-- Cadência: quanto do intervalo já correu. É o único
                                             elemento da linha que muda sozinho todo dia — sem ele
                                             a lista parece um cadastro, não um serviço rodando. --}}
                                        <span class="mt-1 block h-0.5 w-16 overflow-hidden rounded bg-gray-100" aria-hidden="true">
                                            <span class="block h-0.5 rounded" style="width: {{ $prog }}%; background-color: {{ $pd < 0 ? '#b45309' : 'var(--ui-tint-action-bg)' }}"></span>
                                        </span>
                                    @else
                                        <span class="text-sm text-gray-500">-</span>
                                    @endif
                                </td>

                                <td class="whitespace-nowrap px-3 py-3 text-right">
                                    <span class="block text-sm text-gray-800">{{ \App\Support\Dinheiro::brl($a['custo_ciclo']) }}</span>
                                    <span class="block text-sm text-gray-500">≈ {{ \App\Support\Dinheiro::brl($a['custo_mes']) }}/mês</span>
                                </td>

                                {{-- Ativo é o normal: ponto, não pílula. Pílula só para o que
                                     desvia do normal, que é onde o olho tem de parar. --}}
                                <td class="text-center whitespace-nowrap px-3 py-3">
                                    @if($ativo && empty($a['aguardando_ciclo']))
                                        <span class="inline-flex items-center gap-1.5 text-sm text-gray-600">
                                            <span class="inline-block h-1.5 w-1.5 rounded-full" style="background-color: #047857"></span>
                                            ativo
                                        </span>
                                    @elseif($ativo)
                                        <span class="inline-flex max-w-[6.5rem] rounded px-1.5 py-0.5 text-sm font-semibold leading-tight whitespace-normal text-white" style="background-color: #6b7280" title="O freio de consumo segurou o disparo até o próximo ciclo">aguardando próximo ciclo</span>
                                    @else
                                        <span class="inline-flex rounded px-1.5 py-0.5 text-sm font-semibold text-white" style="background-color: {{ ($a['pausada_motivo'] ?? null) === 'saldo' ? '#b91c1c' : '#b45309' }}">
                                            {{ ['saldo' => 'sem saldo', 'falhas' => 'falhas seguidas', 'manual' => 'pausado'][$a['pausada_motivo'] ?? ''] ?? 'pausado' }}
                                        </span>
                                    @endif
                                </td>

                                <td class="px-2 py-3 text-right">
                                    <x-acoes-menu trigger="kebab" label="Ações de {{ $a['alvo_nome'] }}">
                                        @if($a['ultima'] && $a['ultima']['lote_id'])
                                            <a href="{{ route('app.consulta.lote.show', ['id' => $a['ultima']['lote_id']]) }}" data-link data-acoes-item role="menuitem"
                                               class="flex w-full items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm text-gray-700 transition-colors hover:bg-gray-50">Ver último resultado</a>
                                        @endif
                                        @if($ativo)
                                            <button type="button" data-acoes-item role="menuitem" onclick="painelAcao('{{ route('app.monitoramento.assinatura.pausar', ['id' => $a['id']]) }}', 'POST')"
                                                class="flex w-full items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm text-gray-700 transition-colors hover:bg-gray-50">Pausar</button>
                                        @else
                                            <button type="button" data-acoes-item role="menuitem" onclick="painelAcao('{{ route('app.monitoramento.assinatura.reativar', ['id' => $a['id']]) }}', 'POST')"
                                                class="flex w-full items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm transition-colors hover:bg-gray-50" style="color: var(--ui-tint-green-text)">Reativar</button>
                                        @endif
                                        <button type="button" data-acoes-item role="menuitem" data-confirmar="Cancelar este monitoramento?" onclick="painelAcao('{{ route('app.monitoramento.assinatura.cancelar', ['id' => $a['id']]) }}', 'DELETE')"
                                            class="flex w-full items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm transition-colors hover:bg-red-50" style="color: var(--ui-tint-red-text)">Cancelar monitoramento</button>
                                    </x-acoes-menu>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    @endif

    <section class="bg-white rounded border border-gray-300 overflow-hidden" aria-labelledby="como-funciona-monitoramento">
        <div class="border-b border-gray-200 px-4 py-3 sm:px-5">
            <h2 id="como-funciona-monitoramento" class="text-sm font-bold text-gray-900">Como o acompanhamento funciona</h2>
            <p class="mt-1 text-sm text-gray-500">Você escolhe uma vez. Depois disso, o trabalho é automático.</p>
        </div>
        <ol class="grid divide-y divide-gray-200 md:grid-cols-3 md:divide-x md:divide-y-0">
            <li class="flex gap-3 px-4 py-4 sm:px-5">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-sm font-bold text-white" style="background-color: var(--ui-action)">1</span>
                <div>
                    <p class="text-base font-semibold text-gray-900">Verificamos as fontes</p>
                    <p class="mt-1 text-sm leading-relaxed text-gray-500">Repetimos exatamente os itens listados em cada ficha, na frequência escolhida.</p>
                </div>
            </li>
            <li class="flex gap-3 px-4 py-4 sm:px-5">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-sm font-bold text-white" style="background-color: var(--ui-action)">2</span>
                <div>
                    <p class="text-base font-semibold text-gray-900">Comparamos os resultados</p>
                    <p class="mt-1 text-sm leading-relaxed text-gray-500">Cada nova leitura é comparada com a anterior para separar mudança real de repetição.</p>
                </div>
            </li>
            <li class="flex gap-3 px-4 py-4 sm:px-5">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-sm font-bold text-white" style="background-color: var(--ui-action)">3</span>
                <div>
                    <p class="text-base font-semibold text-gray-900">Avisamos o que importa</p>
                    <p class="mt-1 text-sm leading-relaxed text-gray-500">Se algo piorar, vencer ou parar de ser consultado, esta tela mostra o motivo e o próximo passo.</p>
                </div>
            </li>
        </ol>
    </section>

    {{-- Freio de consumo do auto-monitor (trava). O resumo fica sempre visível e os
         detalhes abrem nativamente via <details>, sem depender do ciclo de vida da SPA. --}}
    <details id="painel-trava" class="group bg-white rounded border border-gray-300 overflow-hidden">
        <summary data-consumo-toggle class="cursor-pointer select-none list-none bg-gray-50 px-4 py-3 [&::-webkit-details-marker]:hidden">
            <div class="flex items-center justify-between gap-4">
                <div class="min-w-0">
                    <span class="block text-base font-semibold text-gray-900">Limite de gastos automáticos</span>
                    @if($freioVisivel)
                        <span class="block mt-1 text-sm text-gray-600">
                            @if($capEfetivo > 0)
                                {{ \App\Support\Dinheiro::brl(($consumoCiclo)) }} de {{ \App\Support\Dinheiro::brl(($capEfetivo)) }} usados neste ciclo · {{ $pctConsumo }}%
                            @else
                                Sem teto definido · {{ \App\Support\Dinheiro::brl(($consumoCiclo)) }} consumidos neste ciclo
                            @endif
                        </span>
                    @else
                        <span class="block mt-1 text-sm text-gray-500">Disponível com uma assinatura de monitoramento</span>
                    @endif
                </div>
                <div class="flex shrink-0 items-center gap-2 text-sm font-medium text-gray-600">
                    <span class="hidden sm:inline">{{ $assinaturaConta ? 'Ajustar limite' : 'Como funciona' }}</span>
                    <svg class="h-4 w-4 transition-transform group-open:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                    </svg>
                </div>
            </div>
            @if($capEfetivo > 0)
                <div class="mt-2 h-1 w-full overflow-hidden rounded bg-gray-200" aria-hidden="true">
                    <div class="h-1 rounded" style="width: {{ $pctConsumo }}%; background-color: {{ $corBarra }}"></div>
                </div>
            @endif
        </summary>
        <div class="border-t border-gray-200 p-4">
            <p class="text-sm text-gray-500 mb-4 max-w-2xl">Escolha quanto o acompanhamento automático pode gastar durante o ciclo. Quando esse valor for atingido, as próximas verificações esperam o ciclo seguinte e retomam sozinhas. Nenhum monitoramento é cancelado.</p>
            @if($freioVisivel)
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-4">
                    <div class="bg-gray-50 border border-gray-200 rounded p-3">
                        <p class="text-sm font-semibold text-gray-600">Teto efetivo</p>
                        <p class="text-base font-bold text-gray-900"><span id="teto-efetivo-valor">{{ \App\Support\Dinheiro::brl(($capEfetivo)) }}</span> <span class="text-sm font-normal text-gray-500">/ciclo</span></p>
                    </div>
                    <div class="bg-gray-50 border border-gray-200 rounded p-3">
                        <p class="text-sm font-semibold text-gray-600">Consumido no ciclo</p>
                        <p class="text-base font-bold text-gray-900">{{ \App\Support\Dinheiro::brl(($consumoCiclo)) }}</p>
                    </div>
                    <div class="bg-gray-50 border border-gray-200 rounded p-3">
                        <p class="text-sm font-semibold text-gray-600">{{ $assinaturaConta ? 'Padrão do plano' : 'Padrão da conta' }}</p>
                        <p class="text-base font-bold text-gray-900">{{ \App\Support\Dinheiro::brl(($capPadrao)) }}</p>
                    </div>
                </div>
                <div id="consumo-ciclo-progresso" class="mb-4{{ $capEfetivo > 0 ? '' : ' hidden' }}">
                    <div class="flex items-center justify-between text-sm text-gray-500 mb-1">
                        <span>Consumo do ciclo: <span id="consumo-ciclo-percentual" data-consumo-creditos="{{ $consumoCiclo }}">{{ $pctConsumo }}%</span></span>
                        <span>Projetado até o fim do ciclo: {{ \App\Support\Dinheiro::brl(($projecaoCiclo)) }}</span>
                    </div>
                    <div class="w-full h-2 rounded bg-gray-200 overflow-hidden">
                        <div id="consumo-ciclo-barra" class="h-2 rounded" style="width: {{ $pctConsumo }}%; background-color: {{ $corBarra }}"></div>
                    </div>
                </div>
                @if($assinaturaConta && app(\App\Support\AccountContext::class)->isOwner())
                <div class="flex flex-wrap items-end gap-3">
                    <div>
                        <label class="block text-sm text-gray-500 mb-1">Teto personalizado (R$)</label>
                        {{-- O usuário digita e visualiza o teto em R$. --}}
                        <input type="text" id="input-limite-consumo" inputmode="decimal" autocomplete="off"
                               value="{{ $limiteAtual !== null && $limiteAtual !== '' ? number_format(($limiteAtual), 2, ',', '.') : '' }}"
                               data-max-unidades="1000000" aria-describedby="limite-feedback"
                               placeholder="Padrão do plano" class="h-10 text-sm py-2 px-3 border border-gray-300 rounded w-48">
                    </div>
                    <button id="btn-salvar-limite" type="button" class="auth-control rounded bg-gray-800 hover:bg-gray-700 text-white transition">Salvar</button>
                    <span id="limite-feedback" class="text-sm"></span>
                </div>
                <p class="text-sm text-gray-500 mt-2">Deixe em branco para usar o padrão da conta: três vezes a mensalidade do plano, com mínimo de {{ \App\Support\Dinheiro::brl((float) config('monitoramento.freio.piso', 150)) }} (hoje {{ \App\Support\Dinheiro::brl(($capPadrao)) }}). Use <span class="font-semibold">0</span> para não impor limite (o saldo passa a ser o único controle).</p>
                @elseif($assinaturaConta)
                <p class="text-sm text-gray-500 mt-2">Só o dono da conta pode alterar o limite de gastos automáticos.</p>
                @else
                <div class="bg-blue-50 border border-blue-200 rounded p-3 text-sm text-gray-700 flex items-start gap-2">
                    <svg class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <div>
                        <p class="font-semibold text-gray-800 mb-0.5">Sua conta usa o limite padrão</p>
                        <p>Sem assinatura ativa, o gasto automático do monitoramento fica limitado a {{ \App\Support\Dinheiro::brl(($capPadrao)) }} por ciclo. Com uma assinatura ativa o limite passa a ser de três vezes a mensalidade e pode ser personalizado aqui.</p>
                        <a href="/app/planos" data-link class="inline-block mt-1 text-blue-600 hover:underline font-semibold">Ver planos de monitoramento →</a>
                    </div>
                </div>
                @endif
            @endif
        </div>
    </details>

    <div id="painel-grupos" class="bg-white rounded border border-gray-300 overflow-hidden">
        <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
            <span class="text-base font-semibold text-gray-900">Grupos ({{ $grupos->count() }})</span>
            <button type="button" onclick="painelGrupoModal(null, '')" class="text-sm font-semibold px-2.5 py-1 rounded text-white" style="background-color: #334155">+ Novo grupo</button>
        </div>
        @if($grupos->isEmpty())
            {{-- O texto antigo era um parágrafo corrido de três linhas centralizado, que explicava
                 o recurso E ditava dois caminhos para chegar nele. A explicação cabe numa frase; o
                 caminho é o botão que já está no cabeçalho desta seção. --}}
            <div class="px-6 py-6 text-center">
                <p class="text-sm text-gray-500">Um grupo monitora vários participantes de uma vez, com um pedido só.</p>
                <p class="mt-0.5 text-sm text-gray-500">Você ainda não criou nenhum.</p>
            </div>
        @else
            <div class="divide-y divide-gray-100">
                @foreach($grupos as $g)
                    <div class="px-4 py-2.5 flex items-center justify-between gap-2 flex-wrap">
                        <div>
                            <span class="text-sm font-medium text-gray-800">{{ $g->nome }}</span>
                            <span class="text-sm text-gray-500 ml-2">{{ $g->participantes_count }} {{ $g->participantes_count === 1 ? 'membro' : 'membros' }}</span>
                            @if(in_array($g->id, $gruposMonitorados))
                                <span class="inline-flex px-1.5 py-0.5 rounded text-white text-sm ml-1" style="background-color: #047857">monitorado</span>
                            @endif
                        </div>
                        <div class="whitespace-nowrap">
                            <button type="button" onclick="painelGrupoModal({{ $g->id }}, {{ json_encode($g->nome) }})" class="text-sm underline" style="color: #2563eb">gerenciar</button>
                            <button type="button" data-confirmar="Excluir o grupo? Um monitoramento ativo dele será cancelado." onclick="painelAcao('{{ route('app.monitoramento.grupos.excluir', ['id' => $g->id]) }}', 'DELETE')" class="text-sm underline ml-2" style="color: var(--ui-tint-red-text)">excluir</button>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Modal Novo monitorado: fluxo único — busca alvos (multi-seleção) e, opcionalmente,
         agrupa (grupo existente ou novo). Assinatura de grupo é dinâmica: membros avaliados
         a cada ciclo. --}}
    <x-modal-painel id="modal-monitorar" titulo="Novo monitorado" tamanho="pequena">
        <x-slot:corpo>
            <form id="form-monitorar" class="p-4 space-y-3">
                <div>
                    <label class="text-sm text-gray-500 block mb-1">Buscar em</label>
                    <select id="mon-tipo" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" onchange="painelTipoChange()">
                        <option value="participante">Participantes</option>
                        <option value="cliente">Clientes</option>
                    </select>
                    <p class="text-sm text-gray-500 mt-1">Pode misturar: alterne a fonte e selecione participantes e clientes no mesmo pedido.</p>
                </div>
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="text-sm text-gray-500">Buscar por nome ou CNPJ</label>
                        <button type="button" onclick="painelVerTodos('mon')" class="text-sm underline" style="color: #2563eb">ver todos</button>
                    </div>
                    <input id="mon-busca" type="text" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" placeholder="Digite pelo menos 3 caracteres" oninput="painelBuscar()">
                    <div id="mon-busca-resultados" class="mt-1 border border-gray-200 rounded divide-y divide-gray-100 overflow-y-auto hidden" style="max-height: 14rem"></div>
                    <div id="mon-selecionados-bar" class="mt-1.5 items-center justify-between gap-2 flex-wrap" style="display: none">
                        <span id="mon-selecionados-count" class="text-sm text-gray-500"></span>
                        <span class="flex items-center gap-3">
                            <button type="button" id="mon-sugerir-grupo" onclick="painelSugerirGrupo()" class="text-sm underline font-semibold" style="color: var(--ui-tint-green-text); display: none"></button>
                            <button type="button" onclick="monLimparSelecao()" class="text-sm underline text-gray-600">limpar seleção</button>
                        </span>
                    </div>
                    {{-- Chips com teto de altura + scroll: adicionar muitos CNPJs não estica o modal. --}}
                    <div id="mon-selecionados" class="mt-1 flex flex-wrap gap-1.5 overflow-y-auto" style="max-height: 6.5rem"></div>
                </div>
                <div id="mon-grupo-bloco">
                    <label class="text-sm text-gray-500 block mb-1">Grupo (opcional)</label>
                    <select id="mon-grupo-opcao" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" onchange="painelGrupoChange()">
                        <option value="">Sem grupo: monitorar individualmente</option>
                        @foreach($grupos as $g)
                            <option value="{{ $g->id }}" data-monitorado="{{ in_array($g->id, $gruposMonitorados) ? 1 : 0 }}" data-membros="{{ $g->participantes_count }}">{{ $g->nome }}: {{ $g->participantes_count }} {{ $g->participantes_count === 1 ? 'membro' : 'membros' }}{{ in_array($g->id, $gruposMonitorados) ? ' · já monitorado' : '' }}</option>
                        @endforeach
                        <option value="novo">+ Criar novo grupo…</option>
                    </select>
                    <input id="mon-grupo-nome" type="text" class="hidden mt-2 w-full text-sm py-2.5 px-3 border border-gray-300 rounded" placeholder="Nome do novo grupo">
                    <p id="mon-grupo-hint" class="hidden text-sm text-gray-500 mt-1"></p>
                </div>
                <div id="mon-plano-freq" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="text-sm text-gray-500 block mb-1">Plano</label>
                        <select id="mon-plano" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" onchange="monPlanoMudou()">
                            @foreach($planos as $pl)
                                <option value="{{ $pl['id'] }}" data-custo="{{ $pl['custo'] }}" data-gratuito="{{ $pl['gratuito'] ? '1' : '0' }}" @if(!empty($pl['fontes'])) data-fontes="{{ json_encode($pl['fontes']) }}" @endif>{{ $pl['nome'] }}: {{ \App\Support\Dinheiro::brl(($pl['custo'])) }}/CNPJ</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="text-sm text-gray-500 block mb-1">Frequência</label>
                        <select id="mon-frequencia" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" onchange="monAtualizarCusto()">
                            <option value="diario">Diária</option>
                            <option value="semanal">Semanal</option>
                            <option value="quinzenal">Quinzenal</option>
                            <option value="mensal" selected>Mensal</option>
                        </select>
                        <p id="mon-freq-hint" class="text-sm text-gray-500 mt-1">O cadastral gratuito é mensal. Produtos pagos liberam todas as frequências, conforme saldo.</p>
                    </div>
                </div>
                {{-- Estimador de custo: transparência de preço antes de confirmar. Display-only —
                     o débito real e o aviso de cap continuam 100% no backend. --}}
                <p id="mon-custo-estimado" class="hidden text-sm text-gray-600 bg-gray-50 border border-gray-200 rounded px-3 py-2"></p>
            </form>
        </x-slot:corpo>
        {{-- O `submit` mora no rodapé e o `<form>` no corpo: são divs irmãs no esqueleto do modal,
             então o botão alcança o formulário pelo atributo `form=` do HTML5 em vez de estar
             dentro dele. Sem isso o custo e a ação saíam da tela no celular junto com o resto. --}}
        <x-slot:rodape>
            <x-acoes-modal fechar="modalPainel('modal-monitorar', false)">
                <x-botao-modal tipo="submit" form="form-monitorar">Monitorar</x-botao-modal>
            </x-acoes-modal>
        </x-slot:rodape>
    </x-modal-painel>

    {{-- Modal do grupo: criar, renomear e gerenciar membros num lugar só. Criou o grupo →
         o modal vira edição na hora, pra já adicionar membros sem sair dele. --}}
    {{-- Título dinâmico: o JS troca o texto de `#grupo-titulo` ao abrir em edição, por isso ele
         vai como SLOT (elemento próprio dentro do `<h2>`) e não como prop de texto. --}}
    <x-modal-painel id="modal-grupo" tamanho="pequena" fechar="grupoFechar()">
        <x-slot:titulo><span id="grupo-titulo">Novo grupo</span></x-slot:titulo>
        <x-slot:corpo>
            <div class="p-4 space-y-3">
                <div>
                    <label class="text-sm text-gray-500 block mb-1">Nome do grupo</label>
                    <div class="flex gap-2">
                        <input id="grupo-nome" type="text" class="flex-1 text-sm py-2.5 px-3 border border-gray-300 rounded" placeholder="Ex.: Fornecedores críticos"
                            onkeydown="if (event.key === 'Enter') { event.preventDefault(); grupoSalvar(); }">
                        <button type="button" id="grupo-salvar" onclick="grupoSalvar()" class="text-sm px-3 py-1.5 rounded text-white whitespace-nowrap" style="background-color: #047857">Criar grupo</button>
                    </div>
                </div>
                <div id="grupo-membros-sec" class="hidden space-y-3">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="text-sm text-gray-500">Adicionar participante</label>
                            <button type="button" onclick="painelVerTodos('membros')" class="text-sm underline" style="color: #2563eb">ver todos</button>
                        </div>
                        <input id="membros-busca" type="text" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" placeholder="Digite pelo menos 3 caracteres" oninput="membrosBuscar()">
                        <div id="membros-busca-resultados" class="mt-1 border border-gray-200 rounded divide-y divide-gray-100 overflow-y-auto hidden" style="max-height: 14rem"></div>
                    </div>
                    <div id="membros-lista" class="border border-gray-200 rounded divide-y divide-gray-100 overflow-y-auto" style="max-height: 15rem">
                        <div class="px-3 py-2 text-sm text-gray-500">Carregando…</div>
                    </div>
                </div>
                <p class="text-sm text-gray-500">O monitoramento de grupo é dinâmico: quem entra no grupo passa a ser consultado no próximo ciclo; o custo acompanha o nº de membros.</p>
            </div>
        </x-slot:corpo>
        <x-slot:rodape>
            {{-- Só a saída: quem salva é o botão ao lado do nome, e criar o grupo NÃO fecha o
                 modal — ele vira edição na hora, para já adicionar membros sem sair. --}}
            <x-acoes-modal fechar="grupoFechar()" rotulo-cancelar="Fechar" class="justify-end" />
        </x-slot:rodape>
    </x-modal-painel>

    {{-- `[hidden]` do UA perde para o `display: table-row` que o browser aplica a <tr>; sem esta
         regra o filtro esconde os cards do mobile e não esconde as linhas da tabela. --}}
    <style>[data-mon-item][hidden] { display: none !important; }</style>
    <script>
    // Filtro e busca da lista de monitorados. Client-side de propósito: a lista inteira já veio
    // no HTML, e ir ao servidor para esconder linha que já está na página é latência de graça.
    // Roda no escopo do bloco desta view — a SPA re-executa os <script> do miolo a cada troca.
    (function () {
        var filtros = document.querySelector('[data-mon-filtros]');
        if (!filtros) return; // lista curta: os controles nem são renderizados

        var chips = Array.prototype.slice.call(filtros.querySelectorAll('[data-mon-chip]'));
        var busca = filtros.querySelector('[data-mon-busca]');
        var vazio = document.querySelector('[data-mon-vazio]');
        var itens = Array.prototype.slice.call(document.querySelectorAll('[data-mon-item]'));
        var estado = 'todos';

        function pintar() {
            chips.forEach(function (c) {
                var on = c.getAttribute('data-mon-chip') === estado;
                c.className = 'inline-flex min-h-10 items-center gap-1.5 rounded border px-3 text-sm font-medium transition '
                    + (on ? 'text-blue-700' : 'border-gray-300 bg-white text-gray-600 hover:bg-gray-50');
                c.style.backgroundColor = on ? 'var(--ui-tint-action-bg)' : '';
                c.style.borderColor = on ? 'var(--ui-tint-action-border)' : '';
            });
        }

        function aplicar() {
            var termo = (busca && busca.value || '').trim().toLowerCase();
            // Contagem por VIEWPORT: mobile e desktop renderizam a mesma lista duas vezes, e
            // somar as duas diria "0 visíveis" com a tabela cheia (a metade oculta zera).
            var visiveisPorLista = {};
            itens.forEach(function (el) {
                var okEstado = estado === 'todos' || el.getAttribute('data-mon-estado') === estado;
                var okTermo = !termo || (el.getAttribute('data-mon-chave') || '').indexOf(termo) !== -1;
                var mostrar = okEstado && okTermo;
                el.hidden = !mostrar;
                var lista = el.closest('[data-mon-lista]');
                if (lista && mostrar) {
                    var id = lista.className.indexOf('md:hidden') !== -1 ? 'mob' : 'desk';
                    visiveisPorLista[id] = (visiveisPorLista[id] || 0) + 1;
                }
            });
            if (vazio) {
                vazio.hidden = (visiveisPorLista.mob || 0) + (visiveisPorLista.desk || 0) > 0;
            }
        }

        chips.forEach(function (c) {
            c.addEventListener('click', function () {
                estado = c.getAttribute('data-mon-chip');
                pintar();
                aplicar();
            });
        });
        if (busca) busca.addEventListener('input', aplicar);
    })();

    function painelCsrf() { return document.querySelector('meta[name=csrf-token]').content; }
    function painelAcao(url, method) {
        fetch(url, { method: method, headers: { 'X-CSRF-TOKEN': painelCsrf(), 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function (r) { return r.json().catch(function () { return {}; }); })
            .then(function () { window.location.reload(); })
            .catch(function () { alert('Falha de rede.'); });
    }
    // A mesma ação em várias assinaturas (as renovações de uma ficha): todas as chamadas, um reload só.
    function painelAcaoVarias(urls, method) {
        Promise.all(urls.map(function (url) {
            return fetch(url, { method: method, headers: { 'X-CSRF-TOKEN': painelCsrf(), 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
        }))
            .then(function () { window.location.reload(); })
            .catch(function () { alert('Falha de rede.'); });
    }
    // POST/PUT/DELETE JSON com erro legível — rejeita com a mensagem do backend.
    function painelPost(url, method, body) {
        return fetch(url, {
            method: method,
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': painelCsrf(), 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: body ? JSON.stringify(body) : undefined
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) {
                if (!r.ok || j.success === false) { throw new Error((j && (j.error || j.message)) || 'Falha na operação.'); }
                return j;
            });
        });
    }

    // Seleção mista: chips carregam o tipo (participante escuro, cliente teal) e o
    // backend aceita participantes[] + clientes[] no mesmo request. Só grupo é exclusivo
    // — e recebe apenas os participantes da seleção.
    var monSelecionados = [];
    function monLimparSelecao() {
        monSelecionados = [];
        monRenderSelecionados();
    }
    function monRenderSelecionados() {
        var nParticipantes = monSelecionados.filter(function (s) { return s.tipo === 'participante'; }).length;
        var nClientes = monSelecionados.length - nParticipantes;
        var partes = [];
        if (nParticipantes) { partes.push(nParticipantes + ' participante(s)'); }
        if (nClientes) { partes.push(nClientes + ' cliente(s)'); }
        var bar = document.getElementById('mon-selecionados-bar');
        bar.style.display = monSelecionados.length ? 'flex' : 'none';
        document.getElementById('mon-selecionados-count').textContent = partes.join(' · ');
        var box = document.getElementById('mon-selecionados');
        box.innerHTML = '';
        monSelecionados.forEach(function (s, i) {
            var chip = document.createElement('span');
            chip.className = 'inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-sm text-white';
            chip.style.backgroundColor = s.tipo === 'cliente' ? '#0e7490' : '#334155';
            chip.title = s.tipo === 'cliente' ? 'Cliente' : 'Participante';
            chip.appendChild(document.createTextNode(s.nome));
            var x = document.createElement('button');
            x.type = 'button';
            x.textContent = '×';
            x.className = 'leading-none font-bold';
            x.onclick = function () { monSelecionados.splice(i, 1); monRenderSelecionados(); };
            chip.appendChild(x);
            box.appendChild(chip);
        });
        painelAtualizarGrupoBloco();
        painelAtualizarSugestaoGrupo();
        monAtualizarCusto();
    }
    function painelAtualizarSugestaoGrupo() {
        // Selecionou 2+ participantes e ainda não escolheu grupo? Sugere criar um com eles.
        var nP = monSelecionados.filter(function (s) { return s.tipo === 'participante'; }).length;
        var semGrupo = document.getElementById('mon-grupo-opcao').value === '';
        var btn = document.getElementById('mon-sugerir-grupo');
        btn.textContent = 'criar grupo com estes ' + nP + ' participantes?';
        btn.style.display = (nP >= 2 && semGrupo) ? '' : 'none';
    }
    function painelSugerirGrupo() {
        document.getElementById('mon-grupo-opcao').value = 'novo';
        painelGrupoChange();
        document.getElementById('mon-grupo-nome').focus();
    }
    function painelAtualizarGrupoBloco() {
        // Grupo só faz sentido com participantes: some quando a busca está em clientes
        // E não há participante selecionado.
        var tipo = document.getElementById('mon-tipo').value;
        var temParticipante = monSelecionados.some(function (s) { return s.tipo === 'participante'; });
        document.getElementById('mon-grupo-bloco').classList.toggle('hidden', tipo !== 'participante' && !temParticipante);
    }
    function painelTipoChange() {
        // Trocar a fonte da busca NÃO limpa a seleção — é assim que se mistura
        // participantes e clientes no mesmo pedido.
        document.getElementById('mon-busca').value = '';
        document.getElementById('mon-busca-resultados').classList.add('hidden');
        painelAtualizarGrupoBloco();
    }
    function painelGrupoChange() {
        var sel = document.getElementById('mon-grupo-opcao');
        var opt = sel.selectedOptions[0];
        var hint = document.getElementById('mon-grupo-hint');
        var monitorado = opt && opt.dataset.monitorado === '1';
        document.getElementById('mon-grupo-nome').classList.toggle('hidden', sel.value !== 'novo');
        // Grupo já monitorado: só adiciona membros à assinatura existente — plano/frequência não se aplicam.
        document.getElementById('mon-plano-freq').classList.toggle('hidden', monitorado);
        if (sel.value === 'novo') {
            hint.textContent = 'Os participantes selecionados acima formarão o grupo. O monitoramento de grupo é dinâmico: quem entrar depois passa a ser consultado no próximo ciclo, e o custo acompanha o nº de membros.';
        } else if (monitorado) {
            hint.textContent = 'Este grupo já está monitorado, os participantes selecionados acima serão adicionados a ele e entram no próximo ciclo.';
        } else if (sel.value !== '') {
            hint.textContent = 'Os selecionados acima serão adicionados ao grupo; o monitoramento cobre todos os membros a cada ciclo.';
        } else {
            hint.textContent = '';
        }
        hint.classList.toggle('hidden', hint.textContent === '');
        painelAtualizarSugestaoGrupo();
        monAtualizarCusto();
    }
    // ── Estimador de custo do novo monitoramento (display-only) ─────────────
    // Espelha a matemática do backend: custo_ciclo = N alvos × custo do plano;
    // por período = custo_ciclo × (dias do período / frequencia_dias), como o
    // custo_mes do painel. Débito real e aviso de cap seguem no backend.
    function monPlanoMudou() {
        var plano = document.getElementById('mon-plano').selectedOptions[0];
        var gratuito = plano && plano.dataset.gratuito === '1';
        var frequencia = document.getElementById('mon-frequencia');
        Array.from(frequencia.options).forEach(function (option) {
            option.disabled = gratuito && option.value !== 'mensal';
        });
        if (gratuito) frequencia.value = 'mensal';
        monAtualizarCusto();
    }
    function monAtualizarCusto() {
        var box = document.getElementById('mon-custo-estimado');
        var gsel = document.getElementById('mon-grupo-opcao');
        var gopt = gsel.selectedOptions[0];
        var grupoMonitorado = gsel.value !== '' && gsel.value !== 'novo' && gopt && gopt.dataset.monitorado === '1';
        var nAlvos = monSelecionados.length;
        if (gsel.value !== '' && gsel.value !== 'novo' && !grupoMonitorado) {
            // Grupo existente: membros atuais + participantes sendo adicionados + clientes avulsos.
            nAlvos += parseInt(gopt.dataset.membros, 10) || 0;
        }
        var popt = document.getElementById('mon-plano').selectedOptions[0];
        var custoCreditos = popt ? parseFloat(popt.dataset.custo) || 0 : 0;
        // Grupo já monitorado só adiciona membros à assinatura existente (sem plano novo) —
        // o custo dela muda, mas quem dita é o plano da assinatura antiga, não este form.
        if (grupoMonitorado || nAlvos < 1 || custoCreditos <= 0) {
            box.classList.add('hidden');
            return;
        }
        var freqDias = { diario: 1, semanal: 7, quinzenal: 15, mensal: 30 }[document.getElementById('mon-frequencia').value] || 30;
        var brlFmt = function (reais) {
            return 'R$ ' + (Math.round(reais * 100) / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        };
        var ciclo = nAlvos * custoCreditos;
        box.textContent = 'Custo estimado: ' + brlFmt(ciclo * 30 / freqDias) + '/mês · '
            + brlFmt(ciclo * 90 / freqDias) + '/trimestre ('
            + nAlvos + ' CNPJ' + (nAlvos > 1 ? 's' : '') + ' × ' + brlFmt(custoCreditos) + ' por consulta)';
        box.classList.remove('hidden');
    }
    monPlanoMudou();
    // ── Lista de alvos (busca e "ver todos") ─────────────────────────────────
    // Compartilhada pelos modais "Novo monitorado" (mon) e do grupo (membros).
    // Participantes vêm do endpoint da consulta, ordenados por volume movimentado
    // (ordenar=valor, default do backend) e com o volume exibido ao lado do CNPJ.
    var painelListaCfg = {
        mon: {
            input: 'mon-busca',
            box: 'mon-busca-resultados',
            tipo: function () { return document.getElementById('mon-tipo').value; },
            escolher: function (item) {
                var tipo = document.getElementById('mon-tipo').value;
                if (!monSelecionados.some(function (s) { return s.id === item.id && s.tipo === tipo; })) {
                    monSelecionados.push({ id: item.id, nome: item.nome, tipo: tipo });
                }
                monRenderSelecionados();
            }
        },
        membros: {
            input: 'membros-busca',
            box: 'membros-busca-resultados',
            tipo: function () { return 'participante'; },
            escolher: function (item) { membrosAssociar([item.id], 'adicionar'); }
        }
    };
    function painelCarregarLista(key, opts) {
        opts = opts || {};
        var cfg = painelListaCfg[key];
        var tipo = cfg.tipo();
        var box = document.getElementById(cfg.box);
        var q = document.getElementById(cfg.input).value.trim();
        if (!opts.todos && q.length < 3) { box.classList.add('hidden'); return; }
        var params = ['ordenar=valor', 'per_page=50', 'page=' + (opts.page || 1)];
        if (!opts.todos) { params.push('busca=' + encodeURIComponent(q)); }
        var url = (tipo === 'cliente'
            ? '{{ route('app.consulta.nova.clientes') }}'
            : '{{ route('app.consulta.nova.participantes') }}') + '?' + params.join('&');
        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                var itens = (j.data || []);
                var mais = box.querySelector('[data-mais]');
                if (mais) { mais.remove(); }
                if (!opts.append) { box.innerHTML = ''; }
                itens.forEach(function (it) {
                    var nome = it.razao_social || it.nome || '-';
                    var b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'w-full flex items-center justify-between gap-2 text-left px-3 py-1.5 text-sm hover:bg-gray-50';
                    var esq = document.createElement('span');
                    esq.className = 'text-gray-700 truncate min-w-0';
                    esq.textContent = nome + ' · ' + (it.documento_formatado || it.documento || '-');
                    var dir = document.createElement('span');
                    dir.className = 'text-gray-500 whitespace-nowrap text-sm';
                    dir.textContent = tipo === 'cliente'
                        ? ((it.participantes_count != null ? it.participantes_count : 0) + ' participante(s)')
                        : (it.fiscal_resumo && it.fiscal_resumo.total_formatado ? it.fiscal_resumo.total_formatado : 'sem movimentação');
                    b.appendChild(esq);
                    b.appendChild(dir);
                    b.onclick = function () {
                        cfg.escolher({ id: it.id, nome: nome });
                        if (opts.todos) {
                            // Multi-seleção: a lista fica aberta; o item clicado é marcado.
                            b.disabled = true;
                            b.classList.add('opacity-50');
                            esq.textContent = '✓ ' + esq.textContent;
                        } else {
                            document.getElementById(cfg.input).value = '';
                            box.classList.add('hidden');
                        }
                    };
                    box.appendChild(b);
                });
                if (!box.children.length) {
                    box.innerHTML = '<div class="px-3 py-1.5 text-sm text-gray-500">Nenhum resultado.</div>';
                }
                var pag = j.pagination;
                if (pag && pag.current_page <pag.last_page) {
                    var m = document.createElement('button');
                    m.type = 'button';
                    m.dataset.mais = '1';
                    m.className = 'w-full text-center px-3 py-1.5 text-sm underline';
                    m.style.color = '#2563eb';
                    m.textContent = 'Carregar mais (' + (pag.total - pag.current_page * pag.per_page) + ' restantes)';
                    m.onclick = function () { painelCarregarLista(key, { todos: opts.todos, page: pag.current_page + 1, append: true }); };
                    box.appendChild(m);
                }
                box.classList.remove('hidden');
            })
            .catch(function () {
                box.innerHTML = '<div class="px-3 py-1.5 text-sm text-red-600">Falha ao carregar a lista.</div>';
                box.classList.remove('hidden');
            });
    }
    function painelVerTodos(key) {
        document.getElementById(painelListaCfg[key].input).value = '';
        painelCarregarLista(key, { todos: true });
    }
    var painelBuscaTimer = null;
    function painelBuscar() {
        clearTimeout(painelBuscaTimer);
        painelBuscaTimer = setTimeout(function () { painelCarregarLista('mon'); }, 300);
    }
    (function () {
        var form = document.getElementById('form-monitorar');
        if (!form || form.dataset.bound) return;
        form.dataset.bound = '1';
        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            var pIds = monSelecionados.filter(function (s) { return s.tipo === 'participante'; }).map(function (s) { return s.id; });
            var cIds = monSelecionados.filter(function (s) { return s.tipo !== 'participante'; }).map(function (s) { return s.id; });
            var assinatura = function (extra) {
                // À la carte (data-fontes na opção) submete a seleção de fontes; senão, plano legado.
                var opt = document.getElementById('mon-plano').selectedOptions[0];
                var fontesAttr = opt && opt.getAttribute('data-fontes');
                if (fontesAttr) {
                    extra.fontes = JSON.parse(fontesAttr);
                } else {
                    extra.plano_id = parseInt(opt.value, 10);
                }
                extra.frequencia = document.getElementById('mon-frequencia').value;
                return painelPost('{{ route('app.monitoramento.assinatura.criar') }}', 'POST', extra).then(function (j) {
                    if (j && j.aviso) { alert(j.aviso); }
                    return j;
                });
            };
            var associar = function (grupoId) {
                return painelPost('{{ route('app.participantes.associar-grupo') }}', 'POST', { grupo_id: grupoId, participantes: pIds });
            };
            // grupo_id não combina com clientes[] no mesmo request (regra do backend);
            // clientes da seleção mista viram uma 2ª chamada individual.
            var clientesDepois = function () { return cIds.length ? assinatura({ clientes: cIds }) : null; };
            var sel = document.getElementById('mon-grupo-opcao');
            var grupoVisivel = !document.getElementById('mon-grupo-bloco').classList.contains('hidden');
            var gsel = grupoVisivel ? sel.value : '';
            var fluxo;
            if (gsel === '') {
                if (!pIds.length && !cIds.length) { alert('Busque e selecione ao menos um participante ou cliente.'); return; }
                var payload = {};
                if (pIds.length) { payload.participantes = pIds; }
                if (cIds.length) { payload.clientes = cIds; }
                fluxo = assinatura(payload);
            } else if (gsel === 'novo') {
                var nome = document.getElementById('mon-grupo-nome').value.trim();
                if (!nome) { alert('Dê um nome ao novo grupo.'); return; }
                if (!pIds.length) { alert('Selecione os participantes que formarão o grupo (clientes não entram em grupos).'); return; }
                fluxo = painelPost('{{ route('app.monitoramento.grupos.criar') }}', 'POST', { nome: nome })
                    .then(function (j) {
                        var gid = j.grupo.id;
                        return associar(gid).then(function () { return assinatura({ grupo_id: gid }); });
                    })
                    .then(clientesDepois);
            } else {
                var gid = parseInt(gsel, 10);
                var jaMonitorado = sel.selectedOptions[0].dataset.monitorado === '1';
                if (jaMonitorado && !pIds.length && !cIds.length) { alert('Este grupo já está monitorado. Selecione participantes para adicionar a ele.'); return; }
                // Grupo existente sem novos participantes = monitorar o grupo como está.
                fluxo = (pIds.length ? associar(gid) : Promise.resolve())
                    .then(function () { return jaMonitorado ? null : assinatura({ grupo_id: gid }); })
                    .then(clientesDepois);
            }
            fluxo.then(function () { window.location.reload(); })
                 .catch(function (e) { alert(e.message || 'Falha de rede.'); });
        });
    })();

    // ── Modal do grupo (criar / renomear / membros) ──────────────────────────
    var membrosGrupoId = null;   // null = criando grupo novo
    var membrosAlterado = false;
    function painelGrupoModal(id, nome) {
        membrosGrupoId = id || null;
        membrosAlterado = false;
        document.getElementById('grupo-titulo').textContent = id ? 'Grupo: ' + nome : 'Novo grupo';
        document.getElementById('grupo-nome').value = nome || '';
        document.getElementById('grupo-salvar').textContent = id ? 'Salvar nome' : 'Criar grupo';
        document.getElementById('grupo-membros-sec').classList.toggle('hidden', !id);
        document.getElementById('membros-busca').value = '';
        document.getElementById('membros-busca-resultados').classList.add('hidden');
        modalPainel('modal-grupo', true);
        if (id) { membrosCarregar(); } else { document.getElementById('grupo-nome').focus(); }
    }
    function grupoFechar() {
        modalPainel('modal-grupo', false);
        // Nome/contagem de membros/custo por ciclo mudaram — recarrega o painel.
        if (membrosAlterado) { window.location.reload(); }
    }
    function grupoSalvar() {
        var nome = document.getElementById('grupo-nome').value.trim();
        if (!nome) { alert('Dê um nome ao grupo.'); return; }
        var btn = document.getElementById('grupo-salvar');
        if (!membrosGrupoId) {
            painelPost('{{ route('app.monitoramento.grupos.criar') }}', 'POST', { nome: nome })
                .then(function (j) {
                    // Criou → vira edição na hora: já dá pra adicionar membros sem fechar o modal.
                    membrosGrupoId = j.grupo.id;
                    membrosAlterado = true;
                    document.getElementById('grupo-titulo').textContent = 'Grupo: ' + nome;
                    btn.textContent = 'Salvar nome';
                    document.getElementById('grupo-membros-sec').classList.remove('hidden');
                    membrosCarregar();
                })
                .catch(function (e) { alert(e.message || 'Falha de rede.'); });
        } else {
            painelPost('/app/monitoramento/grupos/' + membrosGrupoId, 'PUT', { nome: nome })
                .then(function () {
                    membrosAlterado = true;
                    document.getElementById('grupo-titulo').textContent = 'Grupo: ' + nome;
                    btn.textContent = 'Salvo ✓';
                    setTimeout(function () { btn.textContent = 'Salvar nome'; }, 1500);
                })
                .catch(function (e) { alert(e.message || 'Falha de rede.'); });
        }
    }
    function membrosCarregar() {
        var lista = document.getElementById('membros-lista');
        lista.innerHTML = '<div class="px-3 py-2 text-sm text-gray-500">Carregando…</div>';
        fetch('/app/monitoramento/grupos/' + membrosGrupoId + '/participantes', {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function (r) { return r.json(); })
          .then(function (j) {
              var itens = j.participantes || [];
              lista.innerHTML = '';
              if (!itens.length) {
                  lista.innerHTML = '<div class="px-3 py-2 text-sm text-gray-500">Nenhum membro. Use a busca acima para adicionar.</div>';
                  return;
              }
              itens.forEach(function (p) {
                  var row = document.createElement('div');
                  row.className = 'px-3 py-1.5 flex items-center justify-between gap-2 text-sm';
                  var info = document.createElement('span');
                  info.className = 'text-gray-700 truncate min-w-0';
                  info.textContent = p.nome + (p.documento ? ' · ' + p.documento : '');
                  var btn = document.createElement('button');
                  btn.type = 'button';
                  btn.className = 'text-sm underline';
                  btn.style.color = 'var(--ui-tint-red-text)';
                  btn.textContent = 'remover';
                  btn.onclick = function () { membrosAssociar([p.id], 'remover'); };
                  row.appendChild(info);
                  row.appendChild(btn);
                  lista.appendChild(row);
              });
          })
          .catch(function () { lista.innerHTML = '<div class="px-3 py-2 text-sm text-red-600">Falha ao carregar membros.</div>'; });
    }
    function membrosAssociar(participanteIds, acao) {
        painelPost('{{ route('app.participantes.associar-grupo') }}', 'POST', {
            grupo_id: membrosGrupoId,
            participantes: participanteIds,
            acao: acao
        }).then(function () { membrosAlterado = true; membrosCarregar(); })
          .catch(function (e) { alert(e.message || 'Falha de rede.'); });
    }
    var membrosBuscaTimer = null;
    function membrosBuscar() {
        clearTimeout(membrosBuscaTimer);
        membrosBuscaTimer = setTimeout(function () { painelCarregarLista('membros'); }, 300);
    }
    </script>

    @if($assinaturaConta)
    <script>
    (function () {
        // Freio de consumo do auto-monitor: salvar teto. Listener no botão do render atual
        // (SPA reinsere o partial → elemento antigo some, sem vazamento).
        var btn = document.getElementById('btn-salvar-limite');
        var input = document.getElementById('input-limite-consumo');
        var feedback = document.getElementById('limite-feedback');
        var tetoEfetivo = document.getElementById('teto-efetivo-valor');
        var progresso = document.getElementById('consumo-ciclo-progresso');
        var percentual = document.getElementById('consumo-ciclo-percentual');
        var barra = document.getElementById('consumo-ciclo-barra');
        if (!btn || !input) { return; }

        var token = document.querySelector('meta[name="csrf-token"]') ? document.querySelector('meta[name="csrf-token"]').getAttribute('content') : '';
        // Input, storage e retorno são em R$.
        var maxReais = parseInt(input.dataset.maxUnidades, 10) || 1000000;
        var consumoCreditos = percentual ? parseFloat(percentual.dataset.consumoCreditos) || 0 : 0;
        var numeroBrl = function (valor) {
            return valor.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        };
        var brl = function (reais) {
            return 'R$ ' + numeroBrl(Math.round(reais * 100) / 100);
        };
        var filtrarMoeda = function (valor) {
            var limpo = String(valor || '').replace(/[^\d,.]/g, '');
            var separador = Math.max(limpo.lastIndexOf(','), limpo.lastIndexOf('.'));
            var inteiro = (separador >= 0 ? limpo.slice(0, separador) : limpo).replace(/\D/g, '');
            var decimal = separador >= 0 ? limpo.slice(separador + 1).replace(/\D/g, '').slice(0, 2) : '';

            inteiro = inteiro.replace(/^0+(?=\d)/, '');
            if (separador >= 0) {
                return (inteiro || '0') + ',' + decimal;
            }

            return inteiro;
        };
        var parseMoeda = function (valor) {
            var normalizado = filtrarMoeda(valor);
            if (normalizado === '' || normalizado === '0,') { return normalizado === '' ? null : 0; }

            return parseFloat(normalizado.replace(',', '.'));
        };
        var atualizarResumo = function (capCreditos) {
            if (tetoEfetivo) {
                tetoEfetivo.textContent = brl(capCreditos);
            }

            if (!progresso || !percentual || !barra) { return; }
            if (capCreditos <= 0) {
                progresso.classList.add('hidden');
                return;
            }

            var pct = Math.min(100, Math.round(consumoCreditos * 100 / capCreditos));
            var cor = pct >= 100 ? '#dc2626' : (pct >= 80 ? '#b45309' : '#1f2937');
            percentual.textContent = pct + '%';
            barra.style.width = pct + '%';
            barra.style.backgroundColor = cor;
            progresso.classList.remove('hidden');
        };

        input.addEventListener('input', function () {
            input.value = filtrarMoeda(input.value);
        });
        input.addEventListener('blur', function () {
            var valor = parseMoeda(input.value);
            if (valor !== null && !isNaN(valor)) {
                input.value = numeroBrl(valor);
            }
        });

        btn.addEventListener('click', function () {
            var valor = parseMoeda(input.value);
            var limite = valor === null ? null : Math.round(valor * 100) / 100;
            if (limite !== null && (isNaN(limite) || limite < 0 || limite > maxReais)) {
                feedback.textContent = 'Valor inválido.';
                feedback.style.color = 'var(--ui-tint-red-text)';
                return;
            }
            btn.disabled = true;
            feedback.textContent = 'Salvando…';
            feedback.style.color = 'var(--ui-text-muted)';
            fetch('{{ route('app.monitoramento.limite-consumo') }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: JSON.stringify({ limite: limite })
            }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
              .then(function (res) {
                  if (res.ok && res.j.success) {
                      var limiteSalvo = res.j.limite_consumo_automatico;
                      var capEfetivo = Number(res.j.cap_efetivo);
                      input.value = limiteSalvo === null ? '' : numeroBrl(Number(limiteSalvo));
                      atualizarResumo(capEfetivo);
                      feedback.textContent = '✓ Teto atualizado (' + brl(capEfetivo) + '/ciclo).';
                      feedback.style.color = 'var(--ui-tint-green-text)';
                  } else {
                      feedback.textContent = (res.j && (res.j.error || res.j.message)) || 'Não foi possível salvar.';
                      feedback.style.color = 'var(--ui-tint-red-text)';
                  }
              }).catch(function () {
                  feedback.textContent = 'Erro de conexão.';
                  feedback.style.color = 'var(--ui-tint-red-text)';
              }).finally(function () { btn.disabled = false; });
        });
    })();
    </script>
    @endif
    </div>
</div>
