@php
    use Illuminate\Support\Carbon;

    $fmtData = fn ($d) => $d ? Carbon::parse($d)->format('d/m/Y H:i') : null;
    $fmtDia = fn ($d) => $d ? Carbon::parse($d)->format('d/m/Y') : null;
    // locale explícito: `app.locale` é 'en' e o diffForHumans sairia "1 month ago" na tela.
    $fmtRelativo = fn ($d) => $d ? Carbon::parse($d)->locale('pt_BR')->diffForHumans() : null;

    // Dois estados distintos, que a tela antiga fundia num "Sem registro de aceite" mudo:
    //  · versão carimbada != vigente  → o texto mudou, o titular precisa reaceitar (RequireCurrentTerms);
    //  · sem `terms_accepted_at`      → conta anterior à trilha; não há nada a reaceitar.
    $semRegistroAceite = $user->terms_accepted_at === null;
    $termosVersaoEmDia = $user->terms_version === $versaoTermos;
    $privacidadeVersaoEmDia = $user->privacy_version === $versaoPrivacidade;
    $versaoDefasada = ! $termosVersaoEmDia || ! $privacidadeVersaoEmDia;
    $documentosEmDia = ! $versaoDefasada && ! $semRegistroAceite;
    $exclusaoPendente = (bool) $user->deletion_requested_at;

    $VERDE = '#047857';
    $AMBAR = '#b45309';
    $VERMELHO = '#dc2626';
    $CINZA = '#6b7280';
    $NAVY = '#0b1f3a';

    $tipoLabels = [
        'termos' => 'Termos de Uso',
        'privacidade' => 'Política de Privacidade',
        'marketing' => 'Marketing',
        'exclusao' => 'Exclusão de conta',
    ];
    $acaoLabels = [
        'aceite' => 'Aceite',
        'revogacao' => 'Revogação',
        'solicitacao' => 'Solicitação',
        'cancelamento' => 'Cancelamento',
    ];
    $acaoCores = [
        'aceite' => $VERDE,
        'revogacao' => $AMBAR,
        'solicitacao' => $VERMELHO,
        'cancelamento' => '#1e4679',
    ];

    $tiposNoHistorico = $historico->pluck('tipo')->unique()->values();
@endphp

<div class="min-h-screen bg-gray-100 pb-10">
    {{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
         tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">

        {{-- ── Cabeçalho ─────────────────────────────────────────────────────────── --}}
        <x-abas-pagina class="mb-5" familia="conta" atual="privacidade"
            descricao="Seus direitos como titular (LGPD): ver e mudar consentimentos, exportar tudo o que guardamos sobre você e pedir a exclusão da conta." />

        {{-- Situação: as três perguntas que a tela responde, na LARGURA TOTAL. Como cartão
             estreito à direita ele disputava a linha com uma frase solta e sobrava meia tela
             vazia; cada estado agora cabe com a frase que diz o que ele significa — a base é
             leiga, e "Sem registro" sozinho não informa nada. --}}
        <div class="bg-white rounded border border-gray-300 mb-5 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3 flex-wrap">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Situação</span>
                @if(!empty($contaLgpd) && $contaLgpd['conta'])
                    <span class="text-[11px] text-gray-500">
                        Você é <strong class="font-semibold text-gray-700">{{ $contaLgpd['eh_dono'] ? 'dono' : 'membro' }}</strong> da conta {{ $contaLgpd['conta'] }}
                    </span>
                @endif
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-gray-200">
                @foreach([
                    [
                        'Documentos legais',
                        $documentosEmDia ? 'Aceites em dia' : ($versaoDefasada ? 'Reaceite pendente' : 'Sem registro'),
                        $documentosEmDia ? $VERDE : ($versaoDefasada ? $AMBAR : $CINZA),
                        $documentosEmDia
                            ? 'Termos e Política aceitos na versão vigente.'
                            : ($versaoDefasada
                                ? 'O texto mudou desde o seu aceite — o reaceite aparece no próximo acesso.'
                                : 'Conta anterior à trilha de aceite; nada a reaceitar.'),
                    ],
                    [
                        'Marketing',
                        $user->marketing_opt_in ? 'Autorizado' : 'Não autorizado',
                        $user->marketing_opt_in ? $VERDE : $CINZA,
                        $user->marketing_opt_in
                            ? 'Você recebe novidades e conteúdo. Dá para revogar a qualquer momento.'
                            : 'E-mails do serviço (alertas, cobrança) continuam — eles não dependem deste consentimento.',
                    ],
                    [
                        'Conta',
                        $exclusaoPendente ? 'Exclusão solicitada' : 'Ativa',
                        $exclusaoPendente ? $VERMELHO : $VERDE,
                        $exclusaoPendente
                            ? 'Pedido aberto e ainda não processado — pode ser cancelado enquanto pendente.'
                            : 'Nenhum pedido de exclusão em aberto.',
                    ],
                ] as [$rotulo, $estado, $cor, $ajuda])
                    <div class="px-4 py-4 flex items-start gap-3">
                        <span class="w-2.5 h-2.5 rounded-full shrink-0 mt-1.5" style="background-color: {{ $cor }}"></span>
                        <div class="min-w-0">
                            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-widest">{{ $rotulo }}</p>
                            <p class="text-[15px] font-bold text-gray-900 mt-0.5">{{ $estado }}</p>
                            <p class="text-[11px] text-gray-500 mt-1 leading-relaxed">{{ $ajuda }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        @if(session('status'))
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color: {{ $VERDE }}">
                {{ session('status') }}
            </div>
        @endif

        {{-- Pedido de exclusão pendente é estado da conta inteira: sobe pro topo em vez de ficar
             escondido no último bloco da página. --}}
        @if($exclusaoPendente)
            <div class="bg-white rounded border border-gray-300 mb-5 p-4 flex flex-col sm:flex-row sm:items-center gap-3 justify-between" style="border-left: 4px solid {{ $VERMELHO }}">
                <div class="min-w-0">
                    <p class="text-sm font-bold text-gray-900">Exclusão de conta solicitada em {{ $fmtData($user->deletion_requested_at) }}</p>
                    <p class="text-xs text-gray-600 mt-1">
                        Ainda não foi processada ({{ $fmtRelativo($user->deletion_requested_at) }}). Nossa equipe respeita a retenção fiscal obrigatória de SPED/XML antes de anonimizar. Você pode cancelar enquanto o pedido estiver pendente.
                    </p>
                </div>
                <form method="POST" action="{{ route('app.privacidade.exclusao.cancelar') }}" class="shrink-0">
                    @csrf
                    <button type="submit" class="auth-control cursor-pointer inline-flex items-center rounded text-[12px] font-bold uppercase tracking-wide text-white hover:opacity-90" style="background-color: #374151">
                        Cancelar pedido
                    </button>
                </form>
            </div>
        @endif

        {{-- O bloco "Dados desta conta" (clientes/participantes/importações/consultas) saiu em
             2026-08-17: é volume ADMINISTRADO, não dado pessoal do titular, e ocupava a dobra
             inteira antes das ações que a tela existe para oferecer. Os números continuam
             saindo no export (`PrivacidadeController::titularidade`, usado no PDF da trilha). --}}

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">

            {{-- ══ Coluna principal ═════════════════════════════════════════════════ --}}
            <div class="lg:col-span-7 space-y-5">

                {{-- Consentimentos --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Consentimentos</span>
                    </div>
                    <div class="divide-y divide-gray-200">

                        {{-- Conta --}}
                        <div class="px-4 py-3.5 flex items-start gap-3">
                            <span class="w-8 h-8 rounded shrink-0 flex items-center justify-center" style="background-color: var(--ui-tint-action-bg)">
                                <svg class="w-4 h-4" style="color: {{ $NAVY }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207"></path></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-gray-900">Conta</p>
                                <p class="text-xs text-gray-500 mt-0.5 break-words">{{ $user->email }}</p>
                            </div>
                            <span class="text-[11px] text-gray-500 shrink-0 text-right">desde {{ $fmtDia($user->created_at) ?? '—' }}</span>
                        </div>

                        {{-- Termos + Política: uma linha cada, com versão aceita × vigente.
                             A leitura acontece no leitor em modal (x-legal-leitor) — a página
                             pública é só para visitante sem conta. --}}
                        @foreach([
                            [\App\Support\DocumentoLegal::TERMOS, $user->terms_version, $versaoTermos, $termosVersaoEmDia],
                            [\App\Support\DocumentoLegal::PRIVACIDADE, $user->privacy_version, $versaoPrivacidade, $privacidadeVersaoEmDia],
                        ] as [$docSlug, $versaoAceita, $versaoVigente, $versaoEmDia])
                            @php
                                $doc = \App\Support\DocumentoLegal::titulo($docSlug);
                                $aceiteDoc = $aceitesPorDocumento[$docSlug] ?? null;
                                $pill = $semRegistroAceite
                                    ? ['Sem registro', $CINZA]
                                    : ($versaoEmDia ? ['Em dia', $VERDE] : ['Desatualizado', $AMBAR]);
                            @endphp
                            <div class="px-4 py-3.5 flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-3">
                                <div class="min-w-0 flex-1 flex items-start gap-3">
                                    <span class="w-8 h-8 rounded shrink-0 flex items-center justify-center" style="background-color: var(--ui-tint-action-bg)">
                                        <svg class="w-4 h-4" style="color: {{ $NAVY }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                    </span>
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-gray-900">{{ $doc }}</p>
                                        <p class="text-xs text-gray-500 mt-0.5">
                                            @if($aceiteDoc)
                                                Aceito em {{ $fmtData($aceiteDoc->created_at) }} · versão {{ $versaoAceita ?? $aceiteDoc->versao ?? '—' }}
                                            @elseif($semRegistroAceite)
                                                Sem data de aceite registrada · sua conta consta na versão {{ $versaoAceita ?? '—' }}
                                            @else
                                                Aceito em {{ $fmtData($user->terms_accepted_at) }} · versão {{ $versaoAceita ?? '—' }}
                                            @endif
                                            @unless($versaoEmDia)
                                                <span style="color: {{ $AMBAR }}">· vigente agora é a v{{ $versaoVigente }}</span>
                                            @endunless
                                        </p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2 shrink-0 pl-11 sm:pl-0">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $pill[1] }}">
                                        {{ $pill[0] }}
                                    </span>
                                    @if($versaoEmDia)
                                        {{-- em dia: só releitura. Reconfirmar aqui geraria evento
                                             de aceite redundante na trilha, sem mudar nada. --}}
                                        <button type="button" data-legal-abrir="{{ $docSlug }}"
                                                class="cursor-pointer text-[12px] font-medium text-blue-600 hover:underline">Ler</button>
                                    @else
                                        <button type="button" data-legal-abrir="{{ $docSlug }}"
                                                data-legal-modo="aceite" data-legal-apos="recarregar"
                                                class="cursor-pointer px-2.5 py-1 rounded text-[11px] font-bold uppercase tracking-wide text-white hover:opacity-90"
                                                style="background-color: {{ $AMBAR }}">Ler e aceitar</button>
                                    @endif
                                </div>
                            </div>
                        @endforeach

                        @if($versaoDefasada)
                            <div class="px-4 py-3 text-xs" style="background-color: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text)">
                                Atualizamos o texto desde o seu último aceite. Use o botão
                                <strong>Ler e aceitar</strong> na linha do documento — ele abre o texto aqui mesmo
                                e registra o aceite na sua trilha.
                            </div>
                        @elseif($semRegistroAceite)
                            <div class="px-4 py-3 text-xs text-gray-500" style="background-color: var(--ui-surface-muted)">
                                Sua conta é anterior à trilha de consentimento, por isso não há data de aceite gravada. Nada precisa ser feito — o texto vigente é o mesmo que consta na conta.
                            </div>
                        @endif

                        {{-- Marketing — revogável E concedível de novo --}}
                        <div class="px-4 py-3.5 flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-3">
                            <div class="min-w-0 flex-1 flex items-start gap-3">
                                <span class="w-8 h-8 rounded shrink-0 flex items-center justify-center" style="background-color: var(--ui-tint-action-bg)">
                                    <svg class="w-4 h-4" style="color: {{ $NAVY }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                                </span>
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-gray-900">Comunicações de marketing</p>
                                    <p class="text-xs text-gray-500 mt-0.5">
                                        @if($user->marketing_opt_in)
                                            Novidades, conteúdo e ofertas por e-mail{{ $fmtData($user->marketing_opt_in_at) ? ' — autorizado em '.$fmtData($user->marketing_opt_in_at) : '' }}.
                                        @else
                                            Você não recebe e-mails de marketing. E-mails do serviço (alertas, cobrança) continuam — eles não dependem deste consentimento.
                                        @endif
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0 pl-11 sm:pl-0">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $user->marketing_opt_in ? $VERDE : $CINZA }}">
                                    {{ $user->marketing_opt_in ? 'Autorizado' : 'Desativado' }}
                                </span>
                                <form method="POST" action="{{ $user->marketing_opt_in ? route('app.privacidade.marketing.revogar') : route('app.privacidade.marketing.conceder') }}">
                                    @csrf
                                    <button type="submit" class="cursor-pointer px-3 py-1.5 rounded text-[12px] font-semibold border hover:bg-gray-50"
                                            style="border-color: {{ $user->marketing_opt_in ? $AMBAR : 'var(--ui-border)' }}; color: {{ $user->marketing_opt_in ? $AMBAR : 'var(--ui-text-soft)' }}">
                                        {{ $user->marketing_opt_in ? 'Revogar' : 'Autorizar' }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Histórico de consentimentos --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden" data-hist>
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Histórico de consentimentos</span>
                        {{-- download de arquivo: nunca leva data-link, senão o SPA injeta o binário no #app --}}
                        <a href="{{ route('app.privacidade.exportar-pdf') }}" class="cursor-pointer inline-flex items-center gap-1 px-2.5 py-1 rounded border border-gray-300 bg-white text-[11px] font-semibold text-gray-600 hover:bg-gray-100">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                            Comprovante PDF
                        </a>
                    </div>

                    @if($historico->isEmpty())
                        <div class="px-4 py-10 text-center">
                            <svg class="w-8 h-8 mx-auto text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            <p class="text-sm font-semibold text-gray-700 mt-3">Nenhum evento registrado ainda</p>
                            <p class="text-xs text-gray-500 mt-1 max-w-md mx-auto">
                                Cada aceite, revogação ou pedido feito a partir daqui vira uma linha imutável com data, versão do documento e IP. Contas criadas antes da trilha não têm registro retroativo.
                            </p>
                        </div>
                    @else
                        <div class="px-4 py-2.5 border-b border-gray-200 flex flex-wrap items-center gap-1.5">
                            <button type="button" data-hist-chip="*" data-ativo="1"
                                    class="cursor-pointer px-2.5 py-1 rounded-full border text-[11px] font-semibold"
                                    style="background-color: #1f2937; color: #ffffff; border-color: #1f2937"
                                    onclick="privHistFiltrar(this)">Todos ({{ $historico->count() }})</button>
                            @foreach($tiposNoHistorico as $tipo)
                                <button type="button" data-hist-chip="{{ $tipo }}" data-ativo="0"
                                        class="cursor-pointer px-2.5 py-1 rounded-full border text-[11px] font-semibold"
                                        style="background-color: var(--ui-surface); color: var(--ui-text-soft); border-color: var(--ui-border)"
                                        onclick="privHistFiltrar(this)">{{ $tipoLabels[$tipo] ?? ucfirst($tipo) }} ({{ $historico->where('tipo', $tipo)->count() }})</button>
                            @endforeach
                        </div>

                        <ol class="relative divide-y divide-gray-100">
                            @foreach($historico as $log)
                                @php $cor = $acaoCores[$log->acao] ?? $CINZA; @endphp
                                <li data-hist-item="{{ $log->tipo }}" class="relative flex items-start gap-3 px-4 py-3">
                                    <span class="relative shrink-0 flex items-center justify-center" style="width: 1rem; height: 1.25rem">
                                        <span class="rounded-full" style="width: 0.5rem; height: 0.5rem; background-color: {{ $cor }}"></span>
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-sm text-gray-900">
                                            <span class="font-semibold">{{ $tipoLabels[$log->tipo] ?? ucfirst($log->tipo) }}</span>
                                            <span class="text-gray-400">·</span>
                                            <span style="color: {{ $cor }}">{{ $acaoLabels[$log->acao] ?? ucfirst($log->acao) }}</span>
                                            @if($log->versao)
                                                <span class="ml-1 px-1.5 py-0.5 rounded text-[10px] font-semibold text-white align-middle" style="background-color: {{ $CINZA }}">v{{ $log->versao }}</span>
                                            @endif
                                        </p>
                                        <p class="text-[11px] text-gray-400 mt-0.5">
                                            {{ $fmtData($log->created_at) ?? '—' }}
                                            @if($log->ip)<span class="text-gray-300">·</span> IP {{ $log->ip }}@endif
                                        </p>
                                    </div>
                                    <span class="text-[11px] text-gray-400 shrink-0 hidden sm:inline">{{ $fmtRelativo($log->created_at) }}</span>
                                </li>
                            @endforeach
                        </ol>

                        <p data-hist-vazio class="hidden px-4 py-8 text-center text-xs text-gray-500">Nenhum evento deste tipo.</p>

                        <div class="px-4 py-2.5 border-t border-gray-200 bg-gray-50 text-[11px] text-gray-500">
                            @if($historicoTotal > $historicoLimite)
                                Mostrando os {{ $historicoLimite }} eventos mais recentes de {{ number_format($historicoTotal, 0, ',', '.') }}. O histórico completo sai no CSV e no JSON.
                            @else
                                Registro imutável (append-only): nunca editamos nem apagamos uma linha da trilha.
                            @endif
                        </div>
                    @endif
                </div>
            </div>

            {{-- ══ Coluna lateral ═══════════════════════════════════════════════════ --}}
            <div class="lg:col-span-5 space-y-5">

                {{-- Exportar --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Exportar meus dados</span>
                    </div>
                    <div class="p-4">
                        <p class="text-xs text-gray-500">Portabilidade e acesso (art. 18, LGPD). Download imediato, sem pedido por e-mail.</p>

                        {{-- Mesmo peso visual pros dois: um é o documento, o outro é o dado bruto —
                             nenhum é "o certo", então destacar um deles só induziria a escolha errada. --}}
                        <div class="mt-3 space-y-1.5">
                            @foreach([
                                ['PDF', 'Comprovante de consentimento', 'Situação, trilha e hash de integridade', route('app.privacidade.exportar-pdf')],
                                ['JSON', 'Dados completos do titular', 'Cadastro, saldo e trilha, legível por máquina', route('app.privacidade.exportar')],
                                ['CSV', 'Trilha em planilha', 'Um evento por linha, para abrir no Excel', route('app.privacidade.exportar-csv')],
                            ] as [$formato, $titulo, $descricao, $url])
                                {{-- download de arquivo: sem data-link, senão o SPA injeta o binário no #app --}}
                                <a href="{{ $url }}" class="cursor-pointer flex items-center gap-2.5 px-2.5 py-2 rounded border border-gray-300 hover:bg-gray-50">
                                    <span class="shrink-0 w-11 text-center px-1 py-0.5 rounded text-[9px] font-bold tracking-wide text-white" style="background-color: {{ $CINZA }}">{{ $formato }}</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[13px] font-semibold text-gray-900 leading-tight">{{ $titulo }}</span>
                                        <span class="block text-[11px] text-gray-500 truncate">{{ $descricao }}</span>
                                    </span>
                                    <svg class="w-3.5 h-3.5 shrink-0 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- Direitos do titular --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Outros direitos do titular</span>
                    </div>
                    <div class="p-4">
                        <p class="text-sm text-gray-600">Correção, anonimização, informação sobre compartilhamento e revisão de decisões automatizadas não têm botão próprio aqui — são pedidos atendidos pela equipe.</p>
                        <div class="mt-3 flex flex-col sm:flex-row gap-2">
                            <a href="mailto:{{ \App\Support\Marca::emailContato() }}?subject=Solicita%C3%A7%C3%A3o%20LGPD" class="auth-control cursor-pointer flex-1 inline-flex items-center justify-center gap-1.5 rounded border border-gray-300 text-[12px] font-semibold text-gray-700 hover:bg-gray-50">{{ \App\Support\Marca::emailContato() }}
                            </a>
                            <a href="https://wa.me/5567999844366" target="_blank" rel="noopener" class="auth-control cursor-pointer inline-flex items-center justify-center gap-1.5 rounded border border-gray-300 text-[12px] font-semibold text-gray-700 hover:bg-gray-50">
                                WhatsApp
                            </a>
                        </div>
                        <p class="text-[11px] text-gray-400 mt-3">Também é seu direito reclamar à ANPD. Detalhes de bases legais, retenção e sub-operadores estão na <button type="button" data-legal-abrir="{{ \App\Support\DocumentoLegal::PRIVACIDADE }}" class="cursor-pointer text-blue-600 hover:underline">Política de Privacidade</button>.</p>
                    </div>
                </div>

                {{-- Exclusão de conta --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden" style="border-left: 4px solid {{ $VERMELHO }}">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Exclusão de conta</span>
                    </div>
                    <div class="p-4">
                        @if($exclusaoPendente)
                            <p class="text-sm text-gray-700">
                                <span class="font-semibold" style="color: {{ $AMBAR }}">Pedido registrado em {{ $fmtData($user->deletion_requested_at) }}.</span>
                                Enquanto não for processado, a conta funciona normalmente.
                            </p>
                            <form method="POST" action="{{ route('app.privacidade.exclusao.cancelar') }}" class="mt-3">
                                @csrf
                                <button type="submit" class="auth-control cursor-pointer w-full inline-flex items-center justify-center rounded text-[12px] font-bold uppercase tracking-wide text-white hover:opacity-90" style="background-color: #374151">Cancelar pedido</button>
                            </form>
                        @else
                            <p class="text-sm text-gray-600">O pedido é registrado para processamento — nada é apagado no clique, e dá para cancelar enquanto estiver pendente.</p>

                            <ul class="mt-3 space-y-1.5 text-xs text-gray-600">
                                @foreach([
                                    'Seus dados pessoais são anonimizados e o login é desativado',
                                    'Documentos fiscais (SPED/XML) podem ser retidos pelo prazo legal',
                                    'Saldo em reais não é reembolsado',
                                ] as $item)
                                    <li class="flex items-start gap-2">
                                        <span class="w-1 h-1 rounded-full shrink-0" style="background-color: {{ $CINZA }}; margin-top: 0.4rem"></span>
                                        <span>{{ $item }}</span>
                                    </li>
                                @endforeach
                            </ul>

                            {{-- Conta multiusuário: a consequência é OPOSTA para dono e colaborador, e
                                 "sua conta" sozinho não distingue as duas. O botão é irreversível. --}}
                            @if(!empty($contaLgpd))
                                @if($contaLgpd['eh_dono'] && !$contaLgpd['sozinho'])
                                    <div class="mt-3 p-3 text-xs" style="border-left:4px solid {{ $AMBAR }};background-color:var(--ui-tint-amber-bg);color:var(--ui-tint-amber-text)">
                                        Você é o dono de <strong>{{ $contaLgpd['conta'] }}</strong>, que hoje tem
                                        <strong>{{ $contaLgpd['membros'] }} {{ $contaLgpd['membros'] === 1 ? 'pessoa' : 'pessoas' }}</strong> além de você.
                                        Ao processar o pedido, esses acessos ficam sem responsável e ninguém consegue mais mexer em cobrança e assinatura.
                                        Antes de processar, transfira a posse da conta ou remova os membros em <a href="/app/perfil/equipe" data-link class="underline font-semibold">Equipe e acessos</a>.
                                    </div>
                                @elseif(!$contaLgpd['eh_dono'])
                                    <div class="mt-3 p-3 text-xs" style="border-left:4px solid #1d4ed8;background-color:var(--ui-tint-action-bg);color:var(--ui-tint-action-text)">
                                        Isto <strong>encerra o seu acesso</strong> a <strong>{{ $contaLgpd['conta'] }}</strong> e apaga os seus dados pessoais.
                                        A conta, o saldo e os documentos fiscais continuam com o responsável — eles não são seus.
                                        Seu assento volta para a equipe quando o pedido for processado.
                                    </div>
                                @endif
                            @endif

                            <button type="button" onclick="document.getElementById('modal-exclusao-conta').classList.remove('hidden')"
                                    class="auth-control cursor-pointer w-full mt-4 inline-flex items-center justify-center rounded text-[12px] font-bold uppercase tracking-wide text-white hover:opacity-90"
                                    style="background-color: {{ $VERMELHO }}">
                                Solicitar exclusão da conta
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@unless($exclusaoPendente)
    {{-- Confirmação digitada em vez de window.confirm(): o pedido derruba o acesso de quem for
         processado e um "OK" reflexo não é decisão consciente. --}}
    <x-modal id="modal-exclusao-conta" titulo="Confirmar pedido de exclusão">
        <p class="text-sm text-gray-700">
            Vamos registrar o pedido de exclusão de <strong>{{ $user->email }}</strong>. A conta continua funcionando até o processamento, e você pode cancelar nesta mesma tela.
        </p>
        <form method="POST" action="{{ route('app.privacidade.exclusao.solicitar') }}" class="mt-4">
            @csrf
            <label for="confirmacao-exclusao" class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">
                Digite <span class="font-mono text-gray-900">EXCLUIR</span> para confirmar
            </label>
            <input id="confirmacao-exclusao" type="text" autocomplete="off" spellcheck="false"
                   class="auth-control w-full rounded border border-gray-300 font-mono uppercase"
                   oninput="privConfirmarExclusao(this)">
            <div class="mt-4 flex items-center justify-end gap-2">
                <button type="button" class="cursor-pointer px-3 py-2 rounded text-[12px] font-semibold text-gray-600 hover:bg-gray-100"
                        onclick="document.getElementById('modal-exclusao-conta').classList.add('hidden')">Voltar</button>
                <button type="submit" id="btn-exclusao-confirmar" disabled
                        class="auth-control cursor-pointer inline-flex items-center justify-center rounded text-[12px] font-bold uppercase tracking-wide text-white"
                        style="background-color: {{ $VERMELHO }}; opacity: 0.4; pointer-events: none">
                    Registrar pedido
                </button>
            </div>
        </form>
    </x-modal>
@endunless

<script>
    // Handlers inline (padrão DS cache-robusto): funcionam no full-load e quando o SPA injeta a
    // view, sem depender de listener em document nem de arquivo JS externo.
    function privHistFiltrar(botao) {
        var raiz = botao.closest('[data-hist]');
        if (!raiz) return;
        var alvo = botao.getAttribute('data-hist-chip');

        raiz.querySelectorAll('[data-hist-chip]').forEach(function (chip) {
            var ativo = chip === botao;
            chip.setAttribute('data-ativo', ativo ? '1' : '0');
            chip.style.backgroundColor = ativo ? '#1f2937' : 'var(--ui-surface)';
            chip.style.color = ativo ? '#ffffff' : 'var(--ui-text-soft)';
            chip.style.borderColor = ativo ? '#1f2937' : 'var(--ui-border)';
        });

        var visiveis = 0;
        raiz.querySelectorAll('[data-hist-item]').forEach(function (item) {
            var mostra = alvo === '*' || item.getAttribute('data-hist-item') === alvo;
            // display inline, não [hidden]: no Tailwind v4 o utilitário de layout vence [hidden].
            item.style.display = mostra ? '' : 'none';
            if (mostra) visiveis++;
        });

        var vazio = raiz.querySelector('[data-hist-vazio]');
        if (vazio) vazio.classList.toggle('hidden', visiveis > 0);
    }

    function privConfirmarExclusao(campo) {
        var botao = document.getElementById('btn-exclusao-confirmar');
        if (!botao) return;
        var ok = campo.value.trim().toUpperCase() === 'EXCLUIR';
        botao.disabled = !ok;
        botao.style.opacity = ok ? '1' : '0.4';
        botao.style.pointerEvents = ok ? 'auto' : 'none';
    }
</script>

{{-- Leitor dos documentos legais em modal: /termos e /privacidade viraram superfície
     pública. De dentro do app, ler é aqui — link para rota pública faz full-load e
     joga o usuário na landing (o SPA só intercepta /app/*). --}}
<x-legal-leitor />
