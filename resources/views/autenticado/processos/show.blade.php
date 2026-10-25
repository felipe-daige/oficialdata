@php
    $movimentacoes = $movimentacoes ?? collect();
    $linhaDoTempo = $linhaDoTempo ?? collect();
    $contagensLinha = $contagensLinha ?? [];
    $precoVarredura = $precoVarredura ?? \App\Models\Processo::PRECO_VARREDURA;
    // "mês" no Gratuito (mensalidade por processo, 2026-10-08); "verificação" nos demais.
    $unidadeVarredura = $unidadeVarredura ?? app(\App\Services\Monitoramento\PrecoMonitoramento::class)->unidadeDe(auth()->user());
    $previaValor = $previaValor ?? null;
    $totalMovimentacoes = $totalMovimentacoes ?? $movimentacoes->count();
    $calculosDoProcesso = $calculosDoProcesso ?? collect();
    $brl = fn ($cents) => 'R$ '.number_format(((int) $cents) / 100, 2, ',', '.');

    $grupos = \App\Services\Monitoramento\LinhaDoTempoProcesso::GRUPOS;
    $novasNaTrilha = $linhaDoTempo->where('nova', true)->count();
    // Partes já vêm parseadas do controller (nome separado dos advogados + link do cadastro).
    $partes = $partes ?? [];
    $localizacao = \App\Support\Monitoramento\PortalProcessualOficial::localizacao($processo);
@endphp

{{-- `id="processos-page"` é requisito do initProcessosPage (ele sai cedo sem esse nó, e é nele que
     a delegação de clique/change é ligada). Sem o wrapper e sem o script abaixo, o seletor de
     período e o "Parar de monitorar" desta tela não faziam nada — nem em navegação SPA nem em
     carga direta. --}}
<link rel="stylesheet" href="{{ asset('css/processo-ficha.css') }}?v={{ filemtime(public_path('css/processo-ficha.css')) }}">
<div class="min-h-screen bg-gray-100" id="processos-page">
{{-- Largura total do shell, o container canônico do design system. A tela nasceu em `max-w-4xl`
     (leitura de documento) e ficava com metade do monitor vazia enquanto o teor dos atos quebrava
     em coluna estreita; passou por `max-w-7xl` e, com a sidebar retrátil, ocupa o shell inteiro —
     o espaço que o rail devolve é conteúdo, não margem. Spec: docs/plataforma/design-system/README.md --}}
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-6">

    <x-colaboracao-acoes tipo="processo" :id="$processo->id" class="mb-4" />
    {{-- ═══ Cabeçalho do processo ═══ --}}
    {{-- 🔴 A faixa do cabeçalho é NAVY (#1e4679, a cor da marca) e não o `bg-gray-50` dos demais
         cartões. Não é enfeite: esta tela tinha 14 superfícies brancas e ZERO uso do navy — o
         processo, que é o assunto da página, tinha exatamente o mesmo peso visual de um card
         lateral qualquer. A faixa dá âncora à leitura e devolve a marca à tela.
         Spec: docs/plataforma/design-system/README.md --}}
    <div class="bg-white rounded border border-gray-300 overflow-hidden mt-3 mb-4">
        <div class="px-4 py-2.5 flex items-center justify-between gap-2 flex-wrap"
             style="background-color: var(--ui-action)">
            <div class="flex items-center gap-1.5 flex-wrap">
                <span class="text-base font-semibold" style="color: #bfd4ec">Processo</span>
                <span class="text-sm font-semibold" style="color: #dbeafe">{{ $localizacao['sigla'] }}</span>
            </div>

            <div class="flex items-center gap-2 flex-wrap sm:ml-auto">
                {{-- ── SELOS DE ESTADO SOBRE O NAVY ──────────────────────────────────────────
                     🔴 Pílula sólida colorida não funciona aqui, e as duas tentativas erradas já
                     foram feitas: o verde escuro original (#047857) SUMIA no navy, e o verde claro
                     que o substituiu virou doce — chapado, infantil, fora do DANFE sóbrio.

                     O que resolve é inverter quem carrega a cor: o PONTO é colorido e sólido, o
                     texto fica claro, e o fundo é a própria faixa com um véu translúcido. O estado
                     continua legível de longe (o olho acha o ponto), sem uma pastilha berrante
                     disputando com o número do processo, que é a informação principal da tela. --}}
                @if($processo->monitorado)
                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-sm font-semibold"
                          style="background-color: rgba(255,255,255,0.12); color: #d1fae5; border: 1px solid rgba(167,243,208,0.45)">
                        <span class="rounded-full" aria-hidden="true"
                              style="width:6px;height:6px;background-color:#34d399"></span>
                        Monitorado
                    </span>
                @endif
                @if($processo->monitoramento_pausado_motivo === 'saldo')
                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-sm font-semibold"
                          style="background-color: rgba(255,255,255,0.12); color: #fde68a; border: 1px solid rgba(253,230,138,0.5)">
                        <span class="rounded-full" aria-hidden="true"
                              style="width:6px;height:6px;background-color:#f59e0b"></span>
                        Pausado — sem saldo
                    </span>
                @elseif($processo->monitoramento_pausado_motivo === 'cobertura')
                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-sm font-semibold"
                          style="background-color: rgba(255,255,255,0.12); color: #e5e7eb; border: 1px solid rgba(229,231,235,0.4)">
                        <span class="rounded-full" aria-hidden="true"
                              style="width:6px;height:6px;background-color:#9ca3af"></span>
                        Tribunal indisponível
                    </span>
                @elseif($processo->monitoramento_pausado_motivo === 'migrado')
                    {{-- O tribunal levou o processo para outro sistema, que ainda não lemos (2026-10-01). --}}
                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-sm font-semibold"
                          title="O tribunal migrou este processo para outro sistema, que ainda não acompanhamos. Nada é cobrado enquanto isso."
                          style="background-color: rgba(255,255,255,0.12); color: #e5e7eb; border: 1px solid rgba(229,231,235,0.4)">
                        <span class="rounded-full" aria-hidden="true"
                              style="width:6px;height:6px;background-color:#9ca3af"></span>
                        Pausado — migrou para o {{ (($processo->extras['migrado_para'] ?? '') === 'pje') ? 'PJe' : 'eproc' }}
                    </span>
                @endif

            </div>

            {{-- Ações em linha própria no celular: selos ficam ao lado de "Processo", e o botão de
                 leitura ocupa a largura que sobra ao lado do monitorar/parar. No desktop tudo segue
                 junto à direita. --}}
            <div class="flex items-center gap-3 w-full sm:w-auto">
                {{-- Leitura avulsa no tribunal, ao lado do monitoramento (2026-09-30). --}}
                <x-processos.botao-consultar-agora :processo="$processo" />

                {{-- A ação de assinar/parar vivia só na listagem: quem chegava ao detalhe pelo link
                     do acervo não tinha como ligar o monitoramento sem voltar. --}}
                @if($processo->monitorado)
                    <button type="button" data-desmonitorar="{{ $processo->id }}"
                            class="text-sm whitespace-nowrap shrink-0 hover:underline transition-opacity hover:opacity-80" style="color: #bfd4ec">
                        Parar de monitorar
                    </button>
                @else
                    {{-- Sobre o navy, o botão de ação inverte: fundo branco, texto navy. Sólido
                         escuro sobre escuro desapareceria. --}}
                    <x-processos.botao-monitorar :numero="$processo->numero_cnj" :grau="$processo->grau" :inverso="true" />
                @endif
            </div>
        </div>

        <div class="px-4 py-3">
            <h1 class="font-mono text-lg sm:text-xl font-bold text-gray-900 break-all">
                {{ $processo->numero_formatado ?: $processo->numero_cnj }}
            </h1>
            <p class="text-sm text-gray-700 mt-0.5">
                {{ $processo->classe ?: 'Classe não informada' }}
                @if($processo->assunto)<span class="text-gray-500"> · {{ $processo->assunto }}</span>@endif
                @if($processo->area)
                    <span class="ml-1 px-2 py-0.5 rounded text-sm font-semibold text-white align-middle"
                          style="background-color: #374151">{{ $processo->area }}</span>
                @endif
            </p>

            {{-- Numeração antiga: é como o processo vive na pasta do escritório. Sem isto o
                 advogado não reconhece que o feito da pasta de 1995 é este.
                 Ver docs/verticais/advocacia/feats/busca-por-numeracao-antiga.md. --}}
            @if(!empty($processo->numeros_alternativos))
                <p class="text-sm text-gray-500 mt-1.5">
                    <span class="text-gray-600 font-semibold">Também consta como</span>
                    @foreach($processo->numerosAlternativosDetalhados() as $i => $alt)
                        @if($i > 0)<span class="text-gray-300">·</span>@endif
                        <span class="font-mono ml-1">{{ $alt['numero'] }}</span>
                        {{-- Marca só quando o segmento J.TR difere: o número de outro tribunal não
                             tem andamento nesta vara, e procurá-lo aqui é tempo perdido. --}}
                        @if($alt['outro_tribunal'])
                            <span class="px-1.5 py-0.5 rounded text-sm font-semibold text-white"
                                  style="background-color: #b45309">{{ $alt['sigla'] }}</span>
                        @endif
                    @endforeach
                </p>
            @endif
        </div>

        {{-- Faixa de KPIs do padrão DANFE: o que se olha primeiro num processo é quanto vale, desde
             quando corre e se a vigilância está em dia. --}}
        {{-- Fundo levemente azulado (#f7fafd) em vez de branco puro: a faixa de números precisa
             se separar do corpo do cartão sem virar mais uma borda. --}}
        <dl class="grid grid-cols-2 lg:grid-cols-4 divide-x divide-gray-200 border-t border-gray-200"
            style="background-color: var(--ui-surface-muted)">
            @foreach([
                'Valor da ação' => $processo->valor_acao
                    ? 'R$ '.number_format((float) $processo->valor_acao, 2, ',', '.')
                    : null,
                'Distribuição' => $processo->distribuicao_em?->format('d/m/Y'),
                'Última verificação' => $processo->ultima_verificacao_em?->format('d/m/Y H:i'),
                'Próxima verificação' => $processo->monitorado
                    ? $processo->proxima_varredura_em?->format('d/m/Y')
                    : null,
            ] as $rotulo => $valor)
                <div class="px-4 py-3">
                    <dt class="text-sm font-semibold text-gray-600">{{ $rotulo }}</dt>
                    <dd class="text-[15px] font-bold mt-0.5 break-words"
                        style="color: {{ $valor ? 'var(--ui-action)' : 'var(--ui-text-faint)' }}">{{ $valor ?: '—' }}</dd>
                </div>
            @endforeach
        </dl>

        {{-- 🔴 O que a ORIGEM não publica, dito onde a falta aparece.
             Sem isto o KPI "Valor da ação" sai "—" e se lê como defeito nosso — no TJDFT o tribunal
             não publica esse dado em canal nenhum (medido em 4 frentes). A frase vem do MESMO chip
             que a vitrine mostra antes da compra (`especificidades[].leitura`), então editar um
             lugar corrige os dois. --}}
        @if(!empty($ressalvasFonte))
            <div class="px-4 py-3 border-t border-gray-200 space-y-1">
                @foreach($ressalvasFonte as $ressalva)
                    <p class="text-sm leading-relaxed flex items-start gap-1.5" style="color: #b45309">
                        <span aria-hidden="true">⚠</span>
                        <span class="min-w-0">{{ $ressalva }}</span>
                    </p>
                @endforeach
            </div>
        @endif

        <section class="px-4 py-3 border-t border-gray-200" aria-label="Localização do processo" data-processo-localizacao>
            <div class="flex items-start gap-3">
                <x-logo-tribunal :sigla="$localizacao['sigla']" />
                <div class="min-w-0 flex-1">
                    <p class="text-base font-semibold text-gray-900">{{ $localizacao['sigla'] }} · {{ $localizacao['descricao'] }}</p>
                    {{-- Sistema do tribunal com o logo dele (2026-10-25): é a "fonte" que o cliente
                         reconhece. Nunca o fornecedor por trás. --}}
                    <div class="flex items-center flex-wrap gap-x-2 gap-y-1 mt-1 text-sm text-gray-700" data-processo-sistema>
                        <span>Sistema:</span>
                        @if(\App\Support\Monitoramento\SistemaProcessual::info($localizacao['sistema_codigo'] ?? null))
                            <x-sistema-processual :codigo="$localizacao['sistema_codigo']" :detalhe="$processo->grau ? (int) $processo->grau.'º grau' : null" />
                        @else
                            <span>{{ $localizacao['sistema'] ?? 'Não informado' }}</span>@if($processo->grau)<span> · {{ (int) $processo->grau }}º grau</span>@endif
                        @endif
                    </div>
                    <p class="text-sm text-gray-700 mt-1 break-words">Comarca / foro: {{ $processo->foro ?: 'Não informado' }}</p>
                    <p class="text-sm text-gray-700 mt-0.5 break-words">Vara / órgão julgador: {{ $processo->vara ?: 'Não informado' }}</p>
                    @if($localizacao['portal'])
                        <a href="{{ $localizacao['portal'] }}" target="_blank" rel="noopener noreferrer"
                           class="inline-flex items-center min-h-11 text-sm font-semibold underline mt-1" style="color: var(--ui-action)">Abrir no tribunal ↗</a>
                        <p class="text-sm text-gray-600">Use o número acima na consulta pública do tribunal.</p>
                    @endif
                </div>
            </div>
        </section>

        @if(!empty($processo->extras['ressalva_origem']))
            <p class="px-4 py-3 border-t border-gray-200 text-sm text-gray-600">{{ $processo->extras['ressalva_origem'] }}</p>
        @endif

        {{-- Quanto o valor da causa vale hoje. O advogado que lê "R$ 71.661,45 — distribuído em
             2019" quer esse número; sem ele, sai do produto para fazer a conta em outro lugar.
             Não persiste e não cobra (IPEADATA e BCB são gratuitos).
             Ver docs/verticais/advocacia/feats/calculo-judicial-no-processo.md --}}
        @if($previaValor)
            <div class="px-4 py-3 border-t border-gray-200 flex items-center justify-between gap-3 flex-wrap"
                 style="background-color: var(--ui-surface-muted)">
                <div>
                    <p class="text-sm font-semibold text-gray-600">
                        Valor da causa corrigido
                    </p>
                    <p class="text-[15px] font-bold text-gray-900 mt-0.5">
                        {{ $brl($previaValor['total_cents']) }}
                        <span class="text-sm font-normal text-gray-500">
                            (+{{ $brl($previaValor['correcao_cents']) }})
                        </span>
                    </p>
                    {{-- A base fica explícita de propósito: o que a fonte publica é o valor da causa
                         NA DISTRIBUIÇÃO, não o débito do processo. Sem dizer isso, o número vira um
                         compromisso que o tribunal não sustenta. --}}
                    <p class="text-sm text-gray-500 mt-0.5 leading-relaxed">
                        Partindo do valor da causa em {{ $previaValor['data_base']->format('d/m/Y') }},
                        pelo {{ $previaValor['indice_label'] }}@if($previaValor['corrigido_ate']) até {{ $previaValor['corrigido_ate'] }}@endif.
                        Sem juros, multa ou honorários.
                    </p>
                </div>
                <a href="{{ route('app.atualizacao-judicial.create', ['processo' => $processo->id]) }}" data-link
                   class="px-3 py-1.5 rounded text-sm font-medium text-white transition-opacity hover:opacity-90 shrink-0"
                   style="background-color: var(--ui-action)">
                    Atualizar este valor
                </a>
            </div>
        @endif
    </div>

    @if(strlen(preg_replace('/\D/', '', $processo->numero_cnj)) === 20 && substr(preg_replace('/\D/', '', $processo->numero_cnj), 13, 3) === '809')
        @include('autenticado.processos._tjgo-publicacoes')
    @endif

    @if(strlen(preg_replace('/\D/', '', $processo->numero_cnj)) === 20 && substr(preg_replace('/\D/', '', $processo->numero_cnj), 13, 3) === '809')
        @include('autenticado.processos._tjgo-publicacoes')
    @endif

    {{-- Linha de base a caminho. Timeline vazia num processo que o usuário ACABOU de assinar é
         indistinguível de defeito — o banner é a diferença entre "está vindo" e "não funciona".
         Gatilho é NUNCA TER VERIFICADO (`ultima_verificacao_em` nulo), não timeline vazia: zero
         movimentação é desfecho legítimo e permanente (tribunal sem novidade), e com o gatilho
         antigo o banner "primeira consulta" voltava em TODO reload de um processo já verificado
         que simplesmente não tinha nada pra trazer. Progresso em curso também mantém a espera
         visível quando a ficha já começou a ser gravada. --}}
    @include('autenticado.processos._conferencia')

    @include('autenticado.processos._banner-progresso', [
        'bannerVisivel' => ($consultaEmAndamento ?? false) || ($desfechoSemHistorico ?? false)
            || ($processo->monitorado && $processo->ultima_verificacao_em === null),
        'bannerIds' => $processo->id,
        'bannerTitulo' => 'Buscando as movimentações no tribunal…',
        'bannerDetalhe' => 'Pode deixar esta página aberta — ela se atualiza sozinha quando a consulta terminar.',
    ])

    {{-- Lacuna declarada --}}
    @if($processo->possivel_lacuna && $processo->lacuna_de && $processo->lacuna_ate)
        <div class="mb-4 px-4 py-3 rounded text-sm leading-relaxed"
             style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
            <strong>Pode ter havido movimentação entre
            {{ $processo->lacuna_de->format('d/m/Y') }} e
            {{ $processo->lacuna_ate->format('d/m/Y') }}</strong>
            que não conseguimos listar. O tribunal devolve apenas as 5 últimas movimentações por
            consulta; passamos a verificar este processo diariamente para reduzir o risco.
            {{-- A lacuna sobrepõe o período escolhido. Sem dizer isso, o usuário veria "Mensal"
                 no seletor e o sistema verificando todo dia, sem entender por quê. --}}
            @if($processo->periodoFixadoPeloCliente() && $processo->frequencia_escolhida > 1)
                <strong>Isso substitui temporariamente o período que você escolheu</strong>
                ({{ \App\Models\Processo::PERIODOS[$processo->frequencia_escolhida]['label'] ?? '—' }});
                ele volta a valer quando não houver mais risco de lacuna.
            @endif
        </div>
    @endif

    {{-- Duas colunas no desktop: a trilha é a tela (é onde o advogado trabalha) e a ficha vira
         referência lateral fixa. No mobile a ficha vem PRIMEIRO — ali a rolagem é cara e ler
         "vara/juiz" antes da trilha é o comportamento natural de quem abre um processo. --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">

        {{-- ═══ Linha do tempo ═══
             Trilha ÚNICA: movimentações, alterações cadastrais detectadas, petições, audiências,
             reclassificações e marcos, em ordem. Antes eram quatro blocos separados espelhando as
             coleções da resposta da fonte — o advogado não pensa em "coleções da API", pensa em "o
             que aconteceu neste processo, em ordem".
             Spec: docs/produtos/monitoramento-processos/linha-do-tempo.md --}}
        <div class="lg:col-span-2 order-2 lg:order-1">
            <div class="bg-white rounded border border-gray-300 overflow-hidden" id="linha-do-tempo">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-2">
                    <span class="text-base font-semibold" style="color: var(--ui-action)">Linha do tempo</span>
                    <div class="flex items-center gap-1.5">
                        @if($novasNaTrilha > 0)
                            <span class="px-2 py-0.5 rounded text-sm font-semibold text-white"
                                  style="background-color: #b45309">{{ $novasNaTrilha }} nova{{ $novasNaTrilha === 1 ? '' : 's' }}</span>
                        @endif
                        <span class="text-sm font-semibold text-gray-500 bg-gray-200 px-2 py-0.5 rounded">
                            {{ $linhaDoTempo->count() }} evento{{ $linhaDoTempo->count() === 1 ? '' : 's' }}
                        </span>
                    </div>
                </div>

                @if($linhaDoTempo->isNotEmpty())
                    {{-- Filtro por tipo. Só entram os grupos que ESTE processo tem: chip com "0" ao
                         lado é ruído que promete conteúdo inexistente.
                         NÃO é `sticky`: o bloco pai tem `overflow-hidden` (é o que arredonda os
                         cantos), e sticky dentro de ancestral com overflow escondido não gruda em
                         lugar nenhum — ficaria uma promessa quebrada no CSS. --}}
                    <div class="bg-white px-4 py-2.5 border-b border-gray-200 flex items-center gap-1.5 flex-wrap"
                         data-filtro-linha>
                        <button type="button" onclick="filtrarLinhaTempo(this, 'tudo')"
                                data-chip="tudo" aria-pressed="true"
                                class="px-2.5 py-1 rounded-full text-sm font-semibold text-white"
                                style="background-color: #1f2937">
                            Tudo ({{ $linhaDoTempo->count() }})
                        </button>
                        @foreach($grupos as $chave => $grupo)
                            @if(($contagensLinha[$chave] ?? 0) > 0)
                                <button type="button" onclick="filtrarLinhaTempo(this, '{{ $chave }}')"
                                        data-chip="{{ $chave }}" aria-pressed="false"
                                        class="px-2.5 py-1 rounded-full text-sm font-semibold text-gray-700 bg-gray-100 hover:bg-gray-200 border border-gray-200 flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-full inline-block"
                                          style="background-color: {{ $grupo['cor'] }}"></span>
                                    {{ $grupo['label'] }} ({{ $contagensLinha[$chave] }})
                                </button>
                            @endif
                        @endforeach
                    </div>

                    {{-- Faixa cinza atrás dos cards: é o que dá profundidade à trilha. Card branco
                         sobre fundo branco vira lista de parágrafos com borda. --}}
                    <div class="px-3 sm:px-4 py-3" style="background-color: var(--ui-surface-muted)">
                        <ul data-linha-eventos>
                            @php $anoCorrente = null; @endphp
                            @foreach($linhaDoTempo as $ev)
                                @if($ev['data']->format('Y') !== $anoCorrente)
                                    @php $anoCorrente = $ev['data']->format('Y'); @endphp
                                    {{-- Corte por ANO, não por mês: o histórico é esparso (petição
                                         de 2013 ao lado de movimentação de 2026) e o cabeçalho
                                         mensal produzia 20 títulos para 27 eventos — mais moldura
                                         que conteúdo. O mês fica na coluna de data de cada linha.
                                         `data-mes` é o que o filtro usa para esconder cabeçalho que
                                         ficou órfão. --}}
                                    <li class="flex gap-2 sm:gap-3" data-mes>
                                        <div class="hidden sm:block w-[64px] shrink-0"></div>
                                        <div class="relative flex justify-center shrink-0 w-4">
                                            <span class="absolute inset-y-0 w-px bg-gray-200"></span>
                                        </div>
                                        <div class="flex-1 pt-2 pb-1.5">
                                            <span class="text-sm font-bold text-gray-500 tracking-[0.2em]">
                                                {{ $anoCorrente }}
                                            </span>
                                        </div>
                                    </li>
                                @endif

                                @include('autenticado.processos._evento-linha', [
                                    'ev' => $ev + ['preco_varredura' => $precoVarredura, 'unidade_varredura' => $unidadeVarredura],
                                ])
                            @endforeach
                        </ul>

                        <p class="hidden text-sm text-gray-500 text-center py-8" data-linha-vazia>
                            Nenhum evento deste tipo neste processo.
                        </p>
                    </div>

                    {{-- Deixa explícito que a rasura do histórico é da FONTE, não nossa: o tribunal
                         devolve só as 5 últimas movimentações por consulta, então a trilha de
                         andamentos começa no dia em que passamos a acompanhar e cresce daí em
                         diante. Petição e audiência fogem disso — vêm com histórico profundo na
                         mesma chamada. Fica no RODAPÉ porque é nota de método: no topo, empurrava
                         a trilha para baixo e era lido como aviso de erro. --}}
                    <p class="bg-white px-4 py-2.5 border-t border-gray-200 text-sm text-gray-500 leading-relaxed">
                        {{-- Contagem REAL (withCount), não a da coleção: a trilha carrega no
                             máximo 200 movimentações, e usar o tamanho dela mentiria o total num
                             feito antigo. --}}
                        {{ $totalMovimentacoes }}
                        {{ $totalMovimentacoes === 1 ? 'movimentação registrada' : 'movimentações registradas' }}
                        {{-- "Desde que começamos a acompanhar" só vale para quem assinou. Sem
                             assinatura o marco é a DESCOBERTA, e usar a mesma frase para os dois
                             era o que fazia a tela prometer acompanhamento que não existe. --}}
                        @if($processo->monitorado && $processo->monitorado_desde)
                            desde que começamos a acompanhar, em
                            {{ $processo->monitorado_desde->format('d/m/Y') }}.
                        @elseif($processo->lidoDeCarona())
                            {{-- "Nada foi acrescentado depois dessa data" é FALSO na carona: o
                                 processo segue sendo relido junto com um irmão monitorado, a data
                                 anda sozinha e movimentação nova entra. Repetir a frase padrão aqui
                                 negaria o que está desenhado logo acima na trilha. --}}
                            até a leitura de
                            {{ ($processo->ultima_verificacao_em ?? $processo->primeira_vez_em)?->format('d/m/Y') ?? '—' }}.
                            Este processo não tem monitoramento próprio — ele é relido de carona com
                            outro processo monitorado da mesma parte, e essa leitura para sem aviso
                            quando o outro parar.
                        @else
                            na leitura de
                            {{ ($processo->ultima_verificacao_em ?? $processo->primeira_vez_em)?->format('d/m/Y') ?? '—' }}.
                            Este processo não está sendo monitorado, então nada foi acrescentado
                            depois dessa data.
                        @endif
                        {{-- 🔴 A profundidade é propriedade da ORIGEM, não uma constante do produto.
                             Esta frase dizia "o tribunal devolve apenas as 5 últimas" — verdade da
                             InfoSimples, aposentada em 2026-09-01. Com o e-SAJ direto a captura traz
                             o processo INTEIRO; na porta do eproc traz 10 e declara a janela.
                             Mantê-la contradizia o marco "Antes daqui o tribunal não publica" logo
                             acima, que diz 71 atos e 10 visíveis: duas afirmações opostas na mesma
                             tela, e o usuário sem saber em qual acreditar. --}}
                        @if($processo->historicoTruncado())
                            O que veio antes disso está indicado na trilha, no limite da origem.
                        @endif
                    </p>
                @else
                    {{-- Com o banner de coleta acima, "nenhuma registrada" soa como veredito e
                         contradiz o "estamos buscando" logo ali — o vazio precisa concordar com ele. --}}
                    <p class="py-12 text-sm text-gray-500 text-center">
                        @if($processo->monitorado)
                            Aguardando a primeira consulta ao tribunal.
                        @else
                            Nenhum evento registrado ainda.
                        @endif
                    </p>
                @endif
            </div>
        </div>

        {{-- ═══ Coluna lateral: ficha e vigilância ═══ --}}
        <aside class="processo-ficha lg:col-span-1 order-1 lg:order-2" aria-label="Ficha e ações do processo">

            @if($processo->monitorado)
                <details class="processo-ficha__secao" name="processo-ficha" open>
                    <summary>Verificação</summary>
                    <div class="px-4 py-3">
                        <select data-periodo-processo="{{ $processo->id }}"
                                class="w-full text-sm border border-gray-300 rounded py-2.5 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                            <option value="" @selected(! $processo->periodoFixadoPeloCliente())>Automático</option>
                            @foreach(\App\Models\Processo::PERIODOS as $dias => $opt)
                                <option value="{{ $dias }}" @selected($processo->frequencia_escolhida === $dias)>
                                    {{ $opt['label'] }}
                                </option>
                            @endforeach
                        </select>
                        <p id="hint-periodo" class="text-sm text-gray-500 mt-1.5 leading-relaxed">
                            @if($processo->periodoFixadoPeloCliente())
                                Verificando a cada {{ $processo->frequencia_dias }}
                                {{ $processo->frequencia_dias === 1 ? 'dia' : 'dias' }}.
                            @else
                                Automático — verificamos diariamente e afrouxamos se o processo ficar parado.
                            @endif
                        </p>
                        <p class="text-sm text-gray-500 mt-1">
                            R$ {{ number_format($precoVarredura, 2, ',', '.') }} por {{ $unidadeVarredura }}
                            @if($processo->cobrado_ate)
                                · pago até {{ $processo->cobrado_ate->format('d/m/Y') }}
                            @endif
                        </p>

                        {{-- Onde a verificação lê este processo, sem chamar origem nenhuma: o mesmo
                             roteamento da varredura (`FontesDoProcesso`). Migrado fica de fora: o
                             selo do cabeçalho já diz que esse sistema ainda não é lido. --}}
                        @php $fontesDoProcesso = app(\App\Services\Monitoramento\FontesDoProcesso::class)->para($processo); @endphp
                        @if($fontesDoProcesso['principal'] && $processo->monitoramento_pausado_motivo !== 'migrado')
                            @php
                                $principal = $fontesDoProcesso['principal'];
                                $rotuloPrincipal = \App\Support\Monitoramento\SistemaProcessual::rotulo($principal['codigo']);
                                $grausLidos = $principal['graus'];
                                $textoGraus = $grausLidos === [] ? null : implode(' e ', array_map(fn (int $g) => $g.'º', $grausLidos)).' grau';
                            @endphp
                            <div class="mt-3 pt-3 border-t border-gray-200" data-processo-fontes>
                                <p class="text-sm font-semibold text-gray-700">Fonte oficial consultada</p>
                                <div class="flex flex-wrap gap-1.5 mt-1.5">
                                    <x-sistema-processual :codigo="$principal['codigo']" :detalhe="$textoGraus" />
                                </div>
                                @if($principal['outro_grau'])
                                    <p class="text-sm text-gray-500 mt-1.5 leading-relaxed">
                                        Também verificamos o {{ in_array(2, $grausLidos, true) ? 1 : 2 }}º grau no {{ $rotuloPrincipal }} quando há remessa ou recurso.
                                    </p>
                                @endif
                                @if($fontesDoProcesso['alternativos'] !== [])
                                    <p class="text-sm text-gray-500 mt-1.5 leading-relaxed">Se o processo não for localizado no {{ $rotuloPrincipal }}, procuramos também em:</p>
                                    <div class="flex flex-wrap gap-1.5 mt-1.5">
                                        @foreach($fontesDoProcesso['alternativos'] as $alternativo)
                                            <x-sistema-processual :codigo="$alternativo" />
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>
                </details>
            @endif

            {{-- ── CHAVE DO EPROC ────────────────────────────────────────────────────────────
                 🔴 Só aparece onde RESOLVE algo: processo cuja origem declarou janela rasa. No
                 e-SAJ a captura já traz o processo inteiro, e oferecer a chave ali seria pedir uma
                 credencial para comprar nada. --}}
            @if($processo->historicoTruncado() && (str_contains($processo->fonte_chave ?? '', 'eproc') || str_contains($processo->fonte_chave ?? '', 'esaj')))
                @php $contagemEventos = $processo->extras['eventos_janela'] ?? null; @endphp
                <details class="processo-ficha__secao" name="processo-ficha">
                    <summary>Histórico completo
                        <span class="text-sm font-semibold px-2 py-0.5 rounded"
                              style="background-color: var(--ui-tint-action-bg); color: var(--ui-tint-action-text); border: 1px solid var(--ui-tint-action-border)">Beta</span>
                    </summary>
                    <div class="px-4 py-3">
                        <p class="text-sm text-gray-600 leading-relaxed">
                            @if(is_array($contagemEventos) && ($contagemEventos['total'] ?? 0) > ($contagemEventos['visiveis'] ?? 0))
                                O tribunal registra <strong>{{ $contagemEventos['total'] }}</strong> atos
                                neste processo e a consulta pública mostra
                                <strong>{{ $contagemEventos['visiveis'] }}</strong>.
                            @else
                                {{-- Sem numeração, a prova do corte é a data: há movimentação entre a
                                     distribuição e o ato mais antigo visível. Ver `historicoTruncado()`. --}}
                                Há atos anteriores ao mais antigo que a consulta pública mostra.
                            @endif
                            A chave de acesso do eproc pode ampliar o histórico, conforme as permissões do tribunal.
                        </p>
                        <button type="button" data-chave-eproc="{{ $processo->id }}"
                                data-numero="{{ $processo->numero_formatado }}"
                                data-tem-chave="{{ $processo->eproc_chave ? '1' : '0' }}"
                                class="filtro-acao mt-2.5 w-full rounded text-sm font-semibold px-3 py-2 transition-opacity hover:opacity-90"
                                style="background-color: var(--ui-tint-action-bg); border: 1px solid var(--ui-action); color: var(--ui-action)">
                            {{ $processo->eproc_chave ? 'Trocar a chave de acesso' : 'Informar chave de acesso' }}
                        </button>
                        @if($processo->eproc_chave)
                            <p class="text-sm text-gray-500 mt-1.5">Chave guardada para este processo.</p>
                        @endif
                    </div>
                </details>
            @endif

            @if($processo->vinculos->isNotEmpty())
                <details class="processo-ficha__secao" name="processo-ficha">
                    <summary>Processos ligados <span class="processo-ficha__contagem">{{ $processo->vinculos->count() }}</span>
                        @if($semMonitoramento = $processo->apensosDescobertos()->count())
                            <span class="processo-ficha__alerta">{{ $semMonitoramento }} sem monitoramento</span>
                        @endif
                    </summary>
                    <div class="processo-ficha__lista">
                        @include('autenticado.processos._vinculos', ['fichaCompacta' => true])
                    </div>
                </details>
            @endif

            {{-- Cálculos que apontam para este processo. O vínculo é por NÚMERO (dígitos), não por
                 FK: cálculo avulso, sem processo no acervo, continua existindo. --}}
            @if($calculosDoProcesso->isNotEmpty())
                <details class="processo-ficha__secao" name="processo-ficha">
                    <summary>Cálculos deste processo <span class="processo-ficha__contagem">{{ $calculosDoProcesso->count() }}</span></summary>
                    <ul class="divide-y divide-gray-100">
                        @foreach($calculosDoProcesso as $calc)
                            <li class="px-4 py-2.5">
                                <a href="{{ route('app.atualizacao-judicial.show', $calc->id) }}" data-link
                                   class="text-sm text-gray-800 hover:underline leading-snug break-words">
                                    {{ $calc->titulo ?: 'Atualização de débito judicial' }}
                                </a>
                                <p class="text-sm text-gray-500 mt-0.5">
                                    @if($calc->data_correcao)
                                        Corrigido até {{ $calc->data_correcao->format('d/m/Y') }} ·
                                    @endif
                                    salvo em {{ $calc->updated_at?->format('d/m/Y') }}
                                </p>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif

            {{-- Calculadoras que já existem no produto e não conheciam o acervo. O link de
                 atualização só aparece aqui quando NÃO houve prévia no cabeçalho — senão seriam
                 dois botões para a mesma tela na mesma página. --}}
            <details class="processo-ficha__secao" name="processo-ficha">
                <summary>Calculadoras</summary>
                <div class="px-4 py-3 space-y-1.5">
                    @unless($previaValor)
                        <a href="{{ route('app.atualizacao-judicial.create', ['processo' => $processo->id]) }}" data-link
                           class="block text-sm text-gray-800 hover:underline">
                            Atualizar um valor deste processo
                        </a>
                    @endunless
                    {{-- Custo do processo não recebe o valor da causa: ela responde quanto o
                         escritório GASTA, e nenhum número cruza de uma calculadora para a outra. --}}
                    <a href="{{ route('app.custo-processo.create', ['processo' => $processo->id]) }}" data-link
                       class="block text-sm text-gray-800 hover:underline">
                        Estimar o custo deste processo
                    </a>
                </div>
            </details>

            {{-- Relatório PDF: o entregável que o escritório repassa ao cliente final.
                 Três links em vez de menu com JS — o recorte é navegação, não interação de estado,
                 e link puro funciona no SPA e com o bundle de JS em cache.
                 Ver docs/verticais/advocacia/feats/relatorio-pdf-do-processo.md --}}
            <details class="processo-ficha__secao" name="processo-ficha">
                <summary>Relatório</summary>
                <div class="px-4 py-3 space-y-1.5">
                    @foreach([
                        ['rotulo' => 'Trilha completa', 'params' => []],
                        ['rotulo' => 'Só prazos e decisões', 'params' => ['grupo' => 'prazo']],
                        ['rotulo' => 'Últimos 90 dias', 'params' => ['dias' => 90]],
                    ] as $opcao)
                        {{-- Sem `data-link`: é download de arquivo, não navegação do SPA. --}}
                        <a href="{{ route('app.processos.relatorio', array_merge(['id' => $processo->id], $opcao['params'])) }}"
                           class="block text-sm text-gray-800 hover:underline">
                            {{ $opcao['rotulo'] }} <span class="text-gray-500">(PDF)</span>
                        </a>
                    @endforeach
                    {{-- Lote pela PARTE, na chave canônica do acervo. Participante vence cliente,
                         igual a AcervoAgrupado::chaveParteSql — no acervo real o vínculo do
                         processo é com o participante. --}}
                    @php
                        $parteDoLote = $processo->participante
                            ? ['chave' => 'participante:'.$processo->participante->id,
                               'nome' => $processo->participante->razao_social ?: $processo->participante->documento]
                            : ($processo->cliente
                                ? ['chave' => 'cliente:'.$processo->cliente->id,
                                   'nome' => $processo->cliente->nome ?: $processo->cliente->razao_social]
                                : null);
                    @endphp
                    @if($parteDoLote)
                        <a href="{{ route('app.processos.relatorio-lote', ['alvo' => $parteDoLote['chave']]) }}"
                           class="block text-sm text-gray-800 hover:underline pt-1.5 border-t border-gray-100">
                            Todos os processos de {{ $parteDoLote['nome'] }} <span class="text-gray-500">(PDF)</span>
                        </a>
                    @endif
                </div>
            </details>

            <details class="processo-ficha__secao" name="processo-ficha">
                <summary>Onde tramita</summary>
                <dl class="divide-y divide-gray-100">
                    @php
                        // Os quatro primeiros aparecem SEMPRE, com "—" quando faltam: vazio ali é
                        // informação (a origem devia publicar e não publicou).
                        //
                        // 🔴 Os dois últimos só aparecem quando existem, porque são campos de UMA
                        // família de origem. `Controle` é do e-SAJ e o eproc não tem; `Colegiado` é
                        // do 2º grau do eproc e o e-SAJ não tem. Desenhar os dois sempre enchia a
                        // ficha de traços que o tribunal nunca vai preencher — e o usuário lê isso
                        // como dado faltando por nossa causa.
                        $ondeTramita = [
                            'Foro' => $processo->foro,
                            'Vara' => $processo->vara,
                            'Juiz' => $processo->juiz,
                            'Grau' => $processo->grau ? $processo->grau.'º grau' : null,
                        ];

                        // Nome legível da câmara no 2º grau ("19ª CÂMARA CÍVEL"), ao lado do órgão
                        // em código de pauta ("19ª CACIV - Assento 5") que vem em `vara`.
                        if (($colegiado = $processo->extras['colegiado'] ?? null)) {
                            $ondeTramita['Colegiado'] = $colegiado;
                        }

                        // Protocolo do distribuidor: é por ele que o usuário casa a tela com o
                        // papel/ofício na mão.
                        if (($controle = $processo->extras['controle'] ?? null)) {
                            $ondeTramita['Controle'] = $controle;
                        }
                    @endphp
                    @foreach($ondeTramita as $rotulo => $valor)
                        <div class="px-4 py-2.5">
                            <dt class="text-sm text-gray-600 font-semibold">{{ $rotulo }}</dt>
                            <dd class="text-sm text-gray-800 mt-0.5 leading-snug break-words">{{ $valor ?: '—' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </details>

            {{-- Polos: o e-SAJ nomeia o campo conforme a classe processual (autor/reqte/reqdo/
                 exectdo…) e manda null nos não aplicáveis, então a lista é variável por processo —
                 não dá para fixar "Autor × Réu" em colunas.
                 O nome vem separado dos advogados (que a fonte gruda no mesmo campo) e vira link
                 quando bate com exatamente UM cadastro do usuário.
                 Ver docs/verticais/advocacia/feats/partes-do-processo.md --}}
            @if(!empty($partes))
                <details class="processo-ficha__secao" name="processo-ficha">
                    <summary>Partes <span class="processo-ficha__contagem">{{ count($partes) }}</span></summary>
                    <dl class="divide-y divide-gray-100">
                        @foreach($partes as $parte)
                            <div class="px-4 py-2.5">
                                <dt class="flex items-center gap-1.5 flex-wrap">
                                    <span class="text-sm text-gray-600 font-semibold font-mono">{{ $parte['papel'] }}</span>
                                    @if($parte['polo'])
                                        <span class="text-sm text-gray-500">
                                            · polo {{ $parte['polo'] }}
                                        </span>
                                    @endif
                                </dt>
                                <dd class="mt-0.5">
                                    @if($parte['url'])
                                        <a href="{{ $parte['url'] }}" data-link
                                           class="text-sm text-gray-900 font-medium leading-snug break-words hover:underline">
                                            {{ $parte['nome'] }}
                                        </a>
                                        <span class="ml-1 text-sm text-white px-1.5 py-0.5 rounded align-middle"
                                              style="background-color: #0f766e">No seu cadastro</span>
                                    @else
                                        <span class="text-sm text-gray-800 leading-snug break-words">{{ $parte['nome'] }}</span>
                                    @endif

                                    @if(!empty($parte['advogados']))
                                        {{-- Advogado da parte é dado de contexto, não a parte: fica
                                             em linha secundária, sem competir com o nome. --}}
                                        <p class="text-sm text-gray-500 mt-1 leading-snug break-words">
                                            {{ count($parte['advogados']) === 1 ? 'Advogado' : 'Advogados' }}:
                                            {{ implode(' · ', $parte['advogados']) }}
                                        </p>
                                    @endif

                                    {{-- "Consultar esta parte" só aparece com documento conhecido —
                                         o polo chega da fonte SEM CPF/CNPJ, e consultar por nome
                                         cobraria por homônimo. Leva ao painel à la carte de sempre,
                                         com o alvo já resolvido pelo documento.
                                         Ver docs/verticais/advocacia/feats/partes-do-processo.md (F4). --}}
                                    @if($parte['consulta_url'])
                                        <a href="{{ $parte['consulta_url'] }}" data-link
                                           class="inline-block mt-1.5 px-2.5 py-1 rounded text-sm font-medium text-white transition-opacity hover:opacity-90"
                                           style="background-color: var(--ui-action)">
                                            Consultar esta parte
                                        </a>
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </details>
            @endif

            @if($processo->cliente || $processo->participante)
                <details class="processo-ficha__secao" name="processo-ficha">
                    <summary>No seu cadastro</summary>
                    <div class="px-4 py-2.5">
                        {{-- Era texto morto: mostrava o nome do cliente e não levava à ficha dele. --}}
                        <a href="{{ $processo->cliente
                                ? route('app.cliente.detalhes', $processo->cliente->id)
                                : route('app.participante', $processo->participante->id) }}" data-link
                           class="text-sm text-gray-900 font-medium leading-snug break-words hover:underline">
                            {{ $processo->cliente?->nome ?? $processo->participante?->razao_social ?? '—' }}
                        </a>
                        <p class="text-sm text-gray-500 mt-0.5">
                            {{ $processo->cliente ? 'Cliente' : 'Participante' }}
                        </p>
                    </div>
                </details>
            @else
                {{-- Processo sem pasta é legado: a porta que os criava fechou em 2026-09-16. O que
                     sobra é o conserto, e ele custa dinheiro enquanto não é feito — sem parte, a
                     `Processo::chaveDeVarredura()` manda o processo para `avulso{id}` e ele é
                     consultado sozinho, numa cobrança só dele. --}}
                <details class="processo-ficha__secao processo-ficha__secao--aviso" name="processo-ficha">
                    <summary>Sem pasta</summary>
                    <div class="px-4 py-2.5">
                        <p class="text-sm text-gray-600 leading-relaxed">
                            Este processo não está em nenhuma pasta, então é consultado sozinho —
                            uma cobrança só dele.
                        </p>
                        <button type="button" data-vincular-parte="{{ $processo->id }}"
                                class="mt-2 inline-flex items-center justify-center rounded text-white text-sm font-semibold px-3 transition-opacity hover:opacity-90"
                                style="background-color: var(--ui-action); min-height: 2.25rem">
                            Vincular a uma pasta
                        </button>
                    </div>
                </details>
            @endif

            <details class="processo-ficha__secao" name="processo-ficha">
                <summary>Sobre o acompanhamento</summary>
                <p class="px-4 py-3 text-sm text-gray-600 leading-relaxed">
                    Serviço auxiliar de acompanhamento. Não substitui a consulta ao Diário de Justiça nem
                    ao sistema do tribunal, e não constitui aviso oficial de prazo.
                </p>
            </details>

            {{-- Ação de saída no pé da coluna, longe dos botões do dia a dia. Confirma no
                 `_modal-excluir-processos`; processo já excluído não mostra o botão. --}}
            @if(! $processo->excluido_em)
                <button type="button"
                        data-excluir-processo="{{ $processo->id }}"
                        data-excluir-numero="{{ $processo->numero_formatado ?: $processo->numero_cnj }}"
                        data-excluir-classe="{{ collect([$processo->classe ?: 'Classe não informada', $processo->tribunal])->filter()->implode(' · ') }}"
                        data-excluir-monitorado="{{ $processo->monitorado ? '1' : '' }}"
                        class="w-full inline-flex items-center justify-center rounded text-sm font-semibold px-4"
                        style="min-height: 2.75rem; background-color: var(--ui-tint-red-bg); border: 1px solid var(--ui-tint-red-border); color: var(--ui-tint-red-text)">
                    Excluir processo
                </button>
            @endif
        </aside>
    </div>
</div>

{{-- O detalhe NÃO inclui `_modais` (aquele partial exige $clientes/$fontesBusca/$precoVarredura do
     acervo), mas o botão "Parar de monitorar" vive nas duas telas — então o modal dele é um
     partial próprio, sem dependência de variável. --}}
@include('autenticado.processos._modal-parar-monitoramento')
@include('autenticado.processos._modal-confirmar-monitoramento')

{{-- Também sem dependência de variável: carrega as pastas por fetch. --}}
@include('autenticado.processos._modal-vincular-parte')
@include('autenticado.processos._modal-excluir-processos')

{{-- Chave de acesso do eproc — só existe nesta tela: é ajuste POR PROCESSO, não do acervo. --}}
@include('autenticado.processos._modal-chave-eproc')
</div>

<script src="{{ asset('js/processos.js') }}?v={{ filemtime(public_path('js/processos.js')) }}"></script>

<script>
    /**
     * Filtro da linha do tempo. Inline e por `onclick` de propósito: o nginx serve os .js com 1h de
     * cache, então listener novo em arquivo externo fica inerte para quem já tem o bundle antigo —
     * o padrão do design system para interação nova é `onclick` na blade (memory
     * project_design_system_modal). Sem estado no servidor: filtrar é leitura, não navegação.
     */
    /**
     * "Consultar agora" / "Verificar agora" (`x-processos.botao-consultar-agora`). Inline pelo mesmo
     * motivo do filtro abaixo (cache de 1h dos .js). Deu certo → recarrega a tela, que já abre com
     * o cartão de espera (`consultaEmAndamento`) e acompanha até o desfecho.
     */
    window.consultarProcessoAgora = function (botao) {
        if (!botao || botao.disabled) return;
        const id = botao.dataset.consultarAgora;
        if (!/^\d+$/.test(id || '')) return;
        const rotulo = botao.textContent;
        const avisar = (msg, tipo) => {
            if (typeof window.showToast === 'function') window.showToast(msg, tipo);
            else window.alert(msg);
        };
        const token = document.querySelector('meta[name="csrf-token"]')?.content || '';

        botao.disabled = true;
        botao.textContent = 'Enviando ao tribunal…';

        fetch('/app/processos/' + id + '/consultar', {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        })
            .then((r) => r.json().catch(() => ({})).then((j) => ({ ok: r.ok, j })))
            .then(({ ok, j }) => {
                if (ok && j.ok) {
                    const destino = '/app/processos/' + id;
                    if (typeof window.navigateTo === 'function') window.navigateTo(destino);
                    else window.location.href = destino;
                    return;
                }
                avisar(j.erro || 'Não foi possível consultar agora. Tente novamente.', 'error');
                botao.disabled = false;
                botao.textContent = rotulo;
            })
            .catch(() => {
                avisar('Não foi possível consultar agora. Tente novamente.', 'error');
                botao.disabled = false;
                botao.textContent = rotulo;
            });
    };

    window.filtrarLinhaTempo = function (botao, grupo) {
        const raiz = botao.closest('#linha-do-tempo');
        if (!raiz) return;

        raiz.querySelectorAll('[data-chip]').forEach((chip) => {
            const ativo = chip === botao;
            chip.setAttribute('aria-pressed', ativo ? 'true' : 'false');
            chip.style.backgroundColor = ativo ? '#1f2937' : '';
            chip.classList.toggle('text-white', ativo);
            chip.classList.toggle('text-gray-700', !ativo);
            chip.classList.toggle('bg-gray-100', !ativo);
            chip.classList.toggle('hover:bg-gray-200', !ativo);
            chip.classList.toggle('border', !ativo);
            chip.classList.toggle('border-gray-200', !ativo);
        });

        let visiveis = 0;
        let cabecalho = null;
        let noCabecalho = 0;

        // Percorre na ORDEM do DOM porque o cabeçalho de ano só pode ser escondido depois de saber
        // quantos eventos sobraram embaixo dele — senão o filtro deixa "2015" órfão.
        raiz.querySelectorAll('[data-linha-eventos] > li').forEach((item) => {
            if (item.hasAttribute('data-mes')) {
                if (cabecalho) cabecalho.classList.toggle('hidden', noCabecalho === 0);
                cabecalho = item;
                noCabecalho = 0;
                return;
            }

            // A TRAVA sobrevive a qualquer chip. Ela não é um tipo de evento — é a fronteira do que
            // se sabe, e some justamente no recorte em que a ausência mais engana: quem filtra
            // "Prazos e decisões" num processo não monitorado veria só os prazos já lidos e
            // concluiria que não há mais nada, que é a leitura errada que a trava existe para
            // impedir. Não entra na contagem de visíveis pelo mesmo motivo: sozinha ela não é
            // conteúdo, e contá-la esconderia o "nenhum evento deste tipo".
            if (item.hasAttribute('data-trava')) {
                item.classList.remove('hidden');
                noCabecalho++;

                return;
            }

            const mostrar = grupo === 'tudo' || item.dataset.grupo === grupo;
            item.classList.toggle('hidden', !mostrar);

            if (mostrar) {
                visiveis++;
                noCabecalho++;
            }
        });

        if (cabecalho) cabecalho.classList.toggle('hidden', noCabecalho === 0);

        const vazio = raiz.querySelector('[data-linha-vazia]');
        if (vazio) vazio.classList.toggle('hidden', visiveis > 0);
    };
</script>
