@php
    /**
     * Rede do alvo — empresas, pessoas e contatos ligados a este CPF/CNPJ.
     *
     * 🔴 O dossiê respondia só "o que este documento TEM". Metade da pergunta de execução é a outra:
     * "com QUEM ele se liga" — sócio que responde solidariamente, empresa em que ele está no quadro,
     * pessoa que divide a sociedade, telefone e endereço para citação. Isso existia no canvas
     * (`/app/investigacao`) e em lugar nenhum de quem lê o dossiê.
     *
     * ⚠️ **Nada aqui consulta e nada aqui cobra.** Vem de `RelacoesDoAlvo` → `GrafoService::derivarLocal()`,
     * com orçamento ZERO de chamada pública nova: acervo + ficha já cacheada. O que faltar de razão
     * social ou contato se enriquece abrindo o quadro, que é onde o orçamento existe.
     *
     * 🔴 **Segundo grau nunca aparece como vínculo direto.** Sócio da empresa do alvo NÃO é sócio do
     * alvo, e uma lista que não diz "por meio de X" transforma contexto em acusação — num produto de
     * execução, é a diferença entre incluir e não incluir alguém numa petição.
     *
     * Espera: $relacoes (BuscaBensController::alvo → RelacoesDoAlvo::paraAlvo).
     */
    $rel = $relacoes ?? ['empresas' => [], 'pessoas' => [], 'contatos' => [], 'totais' => ['empresas' => 0, 'pessoas' => 0, 'contatos' => 0], 'truncado' => false];
    $relEmpresas = $rel['empresas'] ?? [];
    $relPessoas = $rel['pessoas'] ?? [];
    $relContatos = $rel['contatos'] ?? [];
    $relTemAlgo = $relEmpresas !== [] || $relPessoas !== [] || $relContatos !== [];

    // Link para o dossiê do relacionado quando o documento também é cadastro do usuário. Sem
    // cadastro não há dossiê para abrir — e mandar para uma tela vazia é pior que não linkar.
    $relHref = fn (array $linha) => is_array($linha['alvo'] ?? null)
        ? '/app/bens/'.$linha['alvo']['tipo'].'/'.$linha['alvo']['id']
        : null;

    $relCapital = function ($valor) {
        if ($valor === null || $valor === '') {
            return null;
        }

        // O grafo devolve capital já formatado ("R$ 5.000,00") na ficha da raiz e cru (5000) no
        // vínculo societário. Formatar o que já é texto imprimiria "R$ R$ 5.000,00".
        return is_numeric($valor) ? \App\Support\Dinheiro::brl((float) $valor) : trim((string) $valor);
    };

    $relSituacaoHex = fn (?string $s) => match (mb_strtoupper(trim((string) $s))) {
        'ATIVA', '02' => '#047857',
        'SUSPENSA' => '#ea580c',
        'INAPTA', 'BAIXADA', 'NULA' => '#b91c1c',
        default => '#6b7280',
    };
@endphp

{{-- 🔴 Gaveta desde 2026-09-05. A rede é CONTEXTO de execução: quem abre o dossiê pergunta
     primeiro o que o alvo tem, e depois com quem ele se liga. Como cartão aberto de peso igual ao
     dos bens, ela empurrava o achado para baixo e somava ~500px de sócios e telefones à tela de
     quem só queria a lista de matrículas. O resumo — "2 pessoas · 4 contatos" — fica na linha do
     disparador, então nada some: o que muda é quem pede. --}}
@if($relTemAlgo)
    <details class="group bg-white rounded border border-gray-300 mb-4 overflow-hidden">
        <summary class="list-none [&::-webkit-details-marker]:hidden cursor-pointer select-none bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2 hover:bg-gray-100">
            {{-- `span`, não `div`: o modelo de conteúdo de `summary` é phrasing content, e um
                 bloco ali é HTML inválido (os navegadores perdoam, o validador não). --}}
            <span class="min-w-0 flex items-center gap-2">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"
                     class="shrink-0 text-gray-400 transition-transform group-open:rotate-90">
                    <path d="m9 18 6-6-6-6" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span class="min-w-0">
                    <span class="block text-sm font-semibold text-gray-900">Rede deste documento</span>
                    <span class="block text-sm text-gray-600 leading-relaxed">
                        {{ trim(implode(' · ', array_filter([
                            $rel['totais']['empresas'] > 0 ? $rel['totais']['empresas'].' '.($rel['totais']['empresas'] === 1 ? 'empresa' : 'empresas') : null,
                            $rel['totais']['pessoas'] > 0 ? $rel['totais']['pessoas'].' '.($rel['totais']['pessoas'] === 1 ? 'pessoa' : 'pessoas') : null,
                            $rel['totais']['contatos'] > 0 ? $rel['totais']['contatos'].' '.($rel['totais']['contatos'] === 1 ? 'contato' : 'contatos') : null,
                        ]))) }}
                        — do que já está no seu acervo, sem consultar nada.
                    </span>
                </span>
            </span>
            {{-- O quadro é a superfície que ENRIQUECE (tem orçamento de chamada pública) e permite
                 seguir a rede além do 2º grau. Daqui é só leitura.
                 `stopPropagation`: link dentro de `summary` navega E abre a gaveta; sem isto o
                 usuário sai da tela vendo a seção piscar aberta no caminho. --}}
            <a href="/app/investigacao" data-link data-no-active onclick="event.stopPropagation()"
               class="text-sm font-semibold text-blue-700 hover:underline shrink-0">Abrir no quadro de investigação</a>
        </summary>

        @if($rel['truncado'])
            {{-- Rede cortada que não se declara cortada é a mesma classe de erro da relação
                 truncada na página 1: a lista parece completa. --}}
            <p class="px-4 py-2 text-sm leading-relaxed border-b border-gray-200"
               style="background-color: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text)">
                A rede foi cortada no limite de nós desta leitura — há mais vínculos do que os
                listados. O quadro de investigação abre o restante.
            </p>
        @endif

        <div class="divide-y divide-gray-200">

            @foreach([
                ['titulo' => 'Empresas ligadas a este documento', 'linhas' => $relEmpresas, 'vazio_de' => 'empresa'],
                ['titulo' => 'Pessoas ligadas a este documento', 'linhas' => $relPessoas, 'vazio_de' => 'pessoa'],
            ] as $bloco)
                @continue($bloco['linhas'] === [])
                <div class="px-4 py-2.5">
                    <p class="text-sm font-semibold text-gray-600">{{ $bloco['titulo'] }}</p>
                    <ul class="mt-1.5 space-y-2">
                        @foreach($bloco['linhas'] as $linha)
                            @php
                                $href = $relHref($linha);
                                // Meta da linha: só o que existe. Campo vazio some — linha com
                                // "Porte: —" gasta a largura que o nome precisava.
                                $meta = array_values(array_filter([
                                    $linha['nome_fantasia'] ? 'Nome fantasia: '.$linha['nome_fantasia'] : null,
                                    $linha['natureza'],
                                    $linha['porte'],
                                    $relCapital($linha['capital']) ? 'Capital '.$relCapital($linha['capital']) : null,
                                    $linha['cnae'],
                                    $linha['socios'] !== null ? $linha['socios'].' '.($linha['socios'] === 1 ? 'sócio no quadro' : 'sócios no quadro') : null,
                                ]));
                                $periodo = array_values(array_filter([
                                    $linha['desde'] ? 'desde '.$linha['desde'] : null,
                                    $linha['ate'] ? 'até '.$linha['ate'] : null,
                                ]));
                            @endphp
                            <li class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
                                <div class="min-w-0 flex-1">
                                    <p class="text-base font-semibold text-gray-900">
                                        @if($href)
                                            <a href="{{ $href }}" data-link data-no-active class="hover:underline">{{ $linha['nome'] }}</a>
                                        @else
                                            {{ $linha['nome'] }}
                                        @endif
                                        <span class="font-normal font-mono text-sm text-gray-500">{{ $linha['documento_fmt'] }}</span>
                                    </p>

                                    <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
                                        @if($linha['qualificacao'])
                                            <span class="px-1.5 py-0.5 rounded text-sm font-semibold"
                                                  style="background-color: var(--ui-tint-action-bg); border: 1px solid var(--ui-tint-action-border); color: var(--ui-tint-action-text)">
                                                {{ $linha['qualificacao'] }}{{ $periodo !== [] ? ' · '.implode(' ', $periodo) : '' }}
                                            </span>
                                        @endif
                                        @if($linha['situacao'])
                                            <span class="px-1.5 py-0.5 rounded text-sm font-semibold text-white"
                                                  style="background-color: {{ $relSituacaoHex($linha['situacao']) }}"
                                                  title="Situação cadastral na Receita Federal">
                                                {{ $linha['situacao'] }}
                                            </span>
                                        @endif
                                        @if($linha['qsa_exterior'])
                                            <span class="px-1.5 py-0.5 rounded text-sm font-semibold"
                                                  style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)"
                                                  title="A RFB não publica o quadro societário de sócio domiciliado no exterior.">
                                                Sócio no exterior
                                            </span>
                                        @endif
                                    </div>

                                    @if($meta !== [])
                                        <p class="text-sm text-gray-500 leading-relaxed mt-0.5">{{ implode(' · ', $meta) }}</p>
                                    @endif

                                    {{-- 🔴 A frase que impede o 2º grau de virar vínculo direto. --}}
                                    @if($linha['via'])
                                        <p class="text-sm leading-relaxed mt-0.5 border-l-2 border-gray-200 pl-2 text-gray-500">
                                            Não se liga direto a este documento — aparece <strong>por meio de {{ $linha['via'] }}</strong>.
                                        </p>
                                    @endif
                                </div>

                                <div class="flex flex-wrap items-center justify-end gap-1.5 shrink-0">
                                    @if($linha['identificado'])
                                        <span class="px-1.5 py-0.5 rounded text-sm font-semibold"
                                              style="background-color: var(--ui-tint-green-bg); border: 1px solid var(--ui-tint-green-border); color: var(--ui-tint-green-text)">
                                            {{ $linha['identificado'] }}
                                        </span>
                                    @endif
                                    @if($linha['competencia'])
                                        <span class="text-sm text-gray-500" title="Competência do dump societário da Receita Federal que informou este vínculo.">
                                            base {{ $linha['competencia'] }}
                                        </span>
                                    @endif
                                    @if($href)
                                        <a href="{{ $href }}" data-link data-no-active
                                           class="inline-flex items-center px-2 py-1 rounded text-sm border border-gray-300 text-gray-700 hover:bg-gray-50 cursor-pointer">
                                            Ver o patrimônio
                                        </a>
                                    @else
                                        {{-- Sem cadastro não há dossiê. O caminho é a consulta, que
                                             cria o alvo e cobra no painel — nunca aqui. --}}
                                        <a href="/app/consultas?documento={{ $linha['documento'] }}" data-link data-no-active
                                           class="inline-flex items-center px-2 py-1 rounded text-sm border border-gray-300 text-gray-700 hover:bg-gray-50 cursor-pointer"
                                           title="Abre o painel de consultas com este documento preenchido. A cobrança acontece lá.">
                                            Consultar
                                        </a>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach

            @if($relContatos !== [])
                <div class="px-4 py-2.5">
                    <p class="text-sm font-semibold text-gray-600">Contatos e endereços</p>
                    <ul class="mt-1.5 space-y-2">
                        @foreach($relContatos as $contato)
                            <li class="flex flex-wrap items-start gap-x-3 gap-y-1">
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm text-gray-900">
                                        <span class="text-base font-semibold text-gray-900">{{ $contato['rotulo'] }}</span>
                                        <span class="ml-1.5">{{ $contato['valor'] }}</span>
                                    </p>
                                    @if($contato['de'])
                                        <p class="text-sm text-gray-500 leading-relaxed">Cadastrado em {{ $contato['de'] }}</p>
                                    @endif
                                </div>

                                {{-- Miniatura já resolvida pela prévia de endereço. Sem prévia
                                     pronta, nada aparece: gerar uma aqui seria chamada nova ao
                                     Google no meio de um render de leitura. --}}
                                @if(data_get($contato, 'previa.dados.satelite.miniatura'))
                                    <a href="{{ data_get($contato, 'previa.dados.mapa_url') }}" target="_blank" rel="noopener"
                                       class="motion-midia shrink-0 rounded border border-gray-300" title="Abrir no Google Maps"
                                       style="width: 136px; height: 64px">
                                        {{-- Miniatura de satélite: uma por contato, e a lista passa de 50 itens em
                                             réu de volume. `lazy` no HTML porque só o atributo chega a tempo do
                                             preload scanner; a caixa já vem dimensionada, então nada salta. --}}
                                        <img src="{{ data_get($contato, 'previa.dados.satelite.miniatura') }}"
                                             alt="Vista de satélite do endereço"
                                             loading="lazy" decoding="async" width="136" height="64"
                                             class="rounded" style="width: 136px; height: 64px; object-fit: cover">
                                    </a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </details>
@endif
