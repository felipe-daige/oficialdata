@php
    /**
     * O acervo visto por PARTE: uma linha por cliente, que abre os processos dele sob demanda.
     *
     * Número de processo não é como advogado pensa o próprio trabalho — ele pensa "o que está
     * acontecendo com o cliente X". A linha fechada precisa responder isso sem abrir: quantos
     * processos, quantos já pagos, e quantas movimentações ele ainda não viu.
     *
     * **Hierarquia visual (2026-08-18).** O cabeçalho do cliente e os processos dele eram os dois
     * brancos, na mesma margem esquerda e com a mesma altura de texto: aberto um grupo, não havia
     * como saber se a linha seguinte era mais um processo daquele cliente ou já o próximo cliente.
     * Agora o cabeçalho é uma FAIXA (cinza, nome em corpo maior, iniciais à esquerda) e o corpo é
     * um bloco recuado com trilho vertical e um cartão branco por processo — o grupo tem começo,
     * dentro e fim visíveis sem ler uma palavra.
     *
     * Espera: $grupos (AcervoAgrupado::paginar).
     */
@endphp

<div class="bg-white">
    @foreach($grupos as $g)
        @php
            // Processo sem vínculo não tem `?alvo=` — ele é a AUSÊNCIA de parte, não uma parte de
            // id vazio. O sentinela explícito evita que o endpoint receba um filtro em branco e
            // devolva o acervo inteiro achando que o recorte não se aplicava.
            $grupoChave = $g['chave'] !== '' ? $g['chave'] : 'sem-vinculo';
            $grupoId = 'grupo-'.str_replace(':', '-', $grupoChave);

            // Iniciais da parte: âncora visual da varredura numa lista de dezenas de nomes. A regra
            // (nome de uma palavra só rende DUAS letras) mora em `App\Support\Iniciais` porque o
            // acervo patrimonial desenha o mesmo bloco no cabeçalho dos alvos dele.
            $iniciais = \App\Support\Iniciais::de($g['nome']);

            // Documento com pontuação: `02916265000160` é 14 dígitos que ninguém confere de
            // relance — e conferir o CNPJ do cliente é exatamente o que se faz nesta linha.
            $docGrupo = preg_replace('/\D/', '', (string) $g['documento']);
            $docGrupo = match (strlen($docGrupo)) {
                14 => \App\Support\Cnpj::formatar($docGrupo),
                11 => \App\Support\Cpf::formatar($docGrupo),
                default => $g['documento'],
            };
        @endphp

        {{-- Borda de separação entre GRUPOS mais forte que a de dentro do grupo: é a fronteira que
             o usuário perdia. Cor inline porque `divide-gray-300` não existe no CSS compilado. --}}
        <div data-grupo="{{ $grupoChave }}" @class(['border-t' => ! $loop->first]) @style(['border-color:#d1d5db' => ! $loop->first])>
            {{-- A linha inteira é o botão: alvo de clique pequeno numa lista de 40 clientes é o
                 tipo de atrito que faz o usuário desistir da visão agrupada e voltar para a
                 lista plana. --}}
            {{-- Faixa cinza, e não mais uma linha branca. O cabeçalho e o corpo do grupo usam o
                 MESMO cinza (#f3f4f6): juntos eles formam um bloco só, e o que é branco lá dentro
                 é processo. Antes o cabeçalho era branco como as linhas que ele abria. --}}
            {{-- Faixa AZULADA com filete navy à esquerda, não o cinza chapado de antes. O cinza
                 dizia "cabeçalho de tabela" e a parte é o TÍTULO do grupo — quem se lê primeiro na
                 tela. O filete de 3px é o mesmo recurso que a fila de trabalho usa para marcar
                 atenção, aqui em navy porque é identidade, não alerta. --}}
            <button type="button"
                    class="w-full text-left px-4 py-3 transition-colors hover:brightness-95"
                    style="background-color: var(--ui-surface); border-left: 3px solid var(--ui-action)"
                    aria-expanded="false" aria-controls="{{ $grupoId }}"
                    data-abrir-grupo="{{ $grupoChave }}"
                    data-grupo-alvo="{{ $grupoId }}">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0 flex items-center gap-2.5">
                        {{-- Seta em SVG de 14px dentro de um alvo de 20px: o `▸` de 11px em
                             cinza-400 era o único sinal de que a linha ABRIA, e sumia ao lado do
                             nome. Rotaciona 90° na abertura (transform inline, pelo JS). --}}
                        <span class="shrink-0 inline-flex items-center justify-center"
                              style="width:20px;height:20px;transition:transform .15s ease;color:var(--ui-action)"
                              data-grupo-seta>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
                                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
                                 style="width:14px;height:14px">
                                <path d="m9 18 6-6-6-6"/>
                            </svg>
                        </span>

                        {{-- Iniciais: âncora de varredura. Numa carteira de dezenas de partes o
                             olho acha o bloco antes de ler o nome. --}}
                        {{-- Iniciais em navy: é a âncora de varredura da lista, e em cinza sobre
                             cinza ela não ancorava nada. --}}
                        <span class="shrink-0 inline-flex items-center justify-center rounded font-bold"
                              style="width:34px;height:34px;background-color:var(--ui-action);color:#ffffff;font-size:12px"
                              aria-hidden="true">{{ $iniciais }}</span>

                        <div class="min-w-0">
                            {{-- Nome em corpo maior que o número de processo: o cliente é o TÍTULO
                                 do grupo, e em `text-sm` ele pesava igual às linhas de dentro. --}}
                            <p class="text-base font-bold truncate leading-tight" style="color: var(--ui-action)">{{ $g['nome'] }}</p>
                            {{-- Documento e o que falta assinar na MESMA linha: eram dois
                                 parágrafos e o cabeçalho fechado ocupava três alturas de texto. --}}
                            <p class="text-xs text-gray-500 mt-0.5">
                                <span class="font-mono">{{ $docGrupo ?: '—' }}</span>
                                @if($g['total'] > $g['monitorados'])
                                    @php $foraDoMonitoramento = $g['total'] - $g['monitorados']; @endphp
                                    <span class="text-gray-400"> · </span>{{ $foraDoMonitoramento.' '.($foraDoMonitoramento === 1
                                        ? 'processo ainda não monitorado'
                                        : 'processos ainda não monitorados') }}
                                @endif
                            </p>
                        </div>
                    </div>

                    <div class="shrink-0 flex items-center gap-1.5 flex-wrap justify-end">
                        {{-- Novidade primeiro e em âmbar: é o único badge que pede AÇÃO hoje. --}}
                        @if($g['nao_vistas'] > 0)
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
                                  style="background-color: #b45309">
                                {{ $g['nao_vistas'] }} nova{{ $g['nao_vistas'] > 1 ? 's' : '' }}
                            </span>
                        @endif

                        {{-- Oferta do grupo: quantos processos DESTE cliente movimentaram sem
                             assinatura. Vermelho da trava (#b91c1c), igual à linha e à trilha —
                             o cadeado significa a mesma coisa nas três telas. --}}
                        @if(($g['travados'] ?? 0) > 0)
                            {{-- SVG e não emoji, mesmo motivo do badge da linha: `🔒` saiu como
                                 tofu no render de verificação. --}}
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
                                  style="background-color: #b91c1c"
                                  title="Movimentaram depois que os encontramos. Assine para ver.">
                                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"
                                     style="width:9px;height:9px">
                                    <path d="M12 1a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-9a2 2 0 0 0-2-2h-1V6a5 5 0 0 0-5-5Zm-3 8V6a3 3 0 1 1 6 0v3H9Z"/>
                                </svg>
                                {{ $g['travados'] }} sem acompanhar
                            </span>
                        @endif

                        {{-- Teal do grupo "Alterações" da linha do tempo: o badge diz onde
                             procurar depois de expandir o cliente. --}}
                        @if(($g['alteracoes_novas'] ?? 0) > 0)
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
                                  style="background-color: #0f766e">
                                Dados alterados
                            </span>
                        @endif

                        @if($g['monitorados'] > 0)
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
                                  style="background-color: #047857">
                                {{ $g['monitorados'] }} monitorado{{ $g['monitorados'] > 1 ? 's' : '' }}
                            </span>
                        @endif

                        {{-- Contagem numa interpolação só: com o número e o substantivo em linhas
                             diferentes o Blade injeta a indentação entre eles, e o texto vira
                             "3⏎ processos" — que quebra tanto a leitura quanto qualquer asserção. --}}
                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold text-gray-600 bg-gray-100">
                            {{ $g['total'].' processo'.($g['total'] === 1 ? '' : 's') }}
                        </span>
                    </div>
                </div>

            </button>

            {{-- Páginas restantes da relação daquela parte. Fica FORA do botão de abrir: é uma
                 compra, e clique de compra dentro de um acordeão seria armadilha. Aparece fechado
                 ou aberto, porque a decisão "meu cliente tem mais processos que o tribunal não me
                 mostrou" não depende de eu abrir a lista. --}}
            @if(!empty($g['expansao']))
                {{-- Mesma faixa cinza do cabeçalho: a oferta é do CLIENTE, não do primeiro
                     processo dele — em branco ela flutuava entre os dois. --}}
                <div class="px-4 pb-3 pl-9" style="background-color: var(--ui-canvas)">
                    @if($g['expansao']['em_andamento'])
                        <div class="rounded border px-2.5 py-2" style="border-color:var(--ui-tint-amber-border);background-color:var(--ui-tint-amber-bg)">
                            <p class="text-[11px] leading-snug" style="color:var(--ui-tint-amber-text)">
                                Já estamos buscando as páginas restantes desta parte. Os processos
                                aparecem aqui assim que a origem responder.
                            </p>
                        </div>
                    @else
                        @include('autenticado.consulta.partials._expansao-paginas-oferta', [
                            'exp' => $g['expansao'],
                            'expId' => 'exp-'.$grupoId,
                            'expFonte' => $g['expansao']['fonte_nome'],
                            'expIntro' => 'O tribunal informou que esta parte tem resultados adicionais.',
                        ])
                    @endif
                </div>
            @endif

            {{-- Os processos entram aqui via AJAX no primeiro clique. Renderizar os 8 processos de
                 cada um dos 40 clientes de saída seria carregar o acervo inteiro para mostrar 40
                 linhas — e abrir um cliente NUNCA dispara consulta paga, é leitura de banco.

                 O corpo é um BLOCO: fundo cinza mais escuro que o cabeçalho, recuo à esquerda e
                 trilho vertical. É o que responde "esta linha ainda é do mesmo cliente?" sem ler. --}}
            <div id="{{ $grupoId }}" class="hidden border-t border-gray-300"
                 style="background-color: var(--ui-canvas)" data-grupo-corpo>
                <div class="relative py-3 pr-3" style="padding-left: 2.75rem">
                    {{-- Trilho: liga visualmente os cartões ao cabeçalho de onde saíram. --}}
                    <span aria-hidden="true" class="absolute"
                          style="left:1.65rem;top:0.75rem;bottom:0.75rem;width:2px;background-color:var(--ui-tint-action-bg);border-radius:2px"></span>

                    {{-- O JS troca o conteúdo DESTE slot, não do corpo inteiro: o rodapé de
                         fechamento abaixo é renderizado pelo servidor (só ele conhece o nome e a
                         contagem do grupo) e seria varrido por um `innerHTML` no pai. --}}
                    <div data-grupo-slot>
                        <div class="text-[11px] text-gray-500 py-1" data-grupo-carregando>Carregando os processos…</div>
                    </div>

                    {{-- Fim explícito do grupo: com 25 cartões abertos, a borda inferior sozinha
                         chega longe demais do nome para ainda significar alguma coisa. --}}
                    <div class="mt-2.5 flex items-center justify-between gap-2 flex-wrap text-[11px] text-gray-500">
                        <span>
                            {{ 'Fim dos '.$g['total'].' processo'.($g['total'] === 1 ? '' : 's').' de ' }}<span class="font-semibold text-gray-600">{{ $g['nome'] }}</span>
                        </span>
                        @if($g['chave'] !== '')
                            <a href="{{ route('app.processos.acervo', ['alvo' => $g['chave']]) }}" data-link
                               class="text-gray-600 hover:text-gray-900 hover:underline">
                                Abrir só esta parte
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>
