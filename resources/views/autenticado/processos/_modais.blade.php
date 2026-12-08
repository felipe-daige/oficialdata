{{-- Os dois modais de entrada do monitoramento, compartilhados pelo painel e pelo acervo.

     Ficam num partial porque as duas telas oferecem as MESMAS duas portas (colar um número CNJ ou
     buscar pela parte) e cada uma renderiza o partial no seu próprio documento — não há colisão de
     id, e não há um segundo markup para divergir.

     Markup próprio, e não o componente de modal do design system, porque estes precisam de
     max-w-lg e de handlers ligados pelo processos.js; os tokens visuais são os mesmos do
     componente. (A tag do componente não pode ser citada literalmente nem em comentário: o Blade a
     compila como componente real e quebra a view.) --}}

{{-- Modal: monitorar processo.

     Chrome do componente canônico (faixa navy, corpo rolável, rodapé fixo); o `id` do X é o que o
     `processos.js` já liga, e o clique no fundo pede confirmação (`fundo="confirma"`: há número
     de processo digitado aqui dentro). --}}
<style>
    .cnj-identificacao { padding: 18px; border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface-muted); }
    .cnj-configuracao { padding: 4px 0; }
    .cnj-custo { padding: 14px 16px; border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface); }
    .cnj-custo strong { font-size: 24px; white-space: nowrap; }
    #btn-confirmar-processo { background: var(--ui-action-solido) !important; }
    @media (max-width: 639px) {
        .cnj-identificacao { padding: 12px; }
        #input-numero-processo { letter-spacing: normal; padding-left: 8px; padding-right: 8px; }
    }
</style>
<link rel="stylesheet" href="{{ asset('css/processos-redesign.css') }}?v={{ filemtime(public_path('css/processos-redesign.css')) }}">
<x-modal-painel id="modal-novo-processo"
                data-processos-drawer="1"
                titulo="Buscar e monitorar"
                subtitulo="Localize o processo e configure o acompanhamento por e-mail."
                largura="640px"
                fechar-id="btn-fechar-processo"
                :esc-externo="true"
                fundo="confirma">

    {{-- Ordem deliberada: o campo que o usuário veio preencher vem PRIMEIRO. A escada de preço
         estava no topo, empurrando o número do processo para o meio do modal — quem abriu isto
         já decidiu pagar; o que falta é digitar. O custo reaparece colado no botão, que é onde
         o compromisso acontece. --}}
    <div class="space-y-4">
        <div class="cnj-identificacao">
            <label for="input-numero-processo"
                   class="block text-base font-semibold text-gray-900 mb-1.5">
                Número do processo (CNJ)
            </label>
            {{-- `maxlength` = 20 dígitos + 5 separadores da máscara CNJ. `inputmode` sobe o
                 teclado numérico no celular; o `type` continua `text` porque `number` recusa
                 os separadores que a máscara insere.
                 ⚠️ `text-base` (16px) obrigatório: com fonte menor o Safari do iPhone dá zoom ao
                 focar o campo e não desfaz — o modal termina fora do enquadramento. --}}
            <input type="text" id="input-numero-processo" placeholder="0000000-00.0000.0.00.0000"
                   inputmode="numeric" maxlength="25" autocomplete="off"
                   class="w-full text-base font-mono tracking-wide border border-gray-300 rounded py-3 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
            {{-- Nasce com texto NEUTRO em vez de escondido: o botão "Monitorar" começa
                 desabilitado, e sem esta linha o usuário não tem como saber que ele destrava ao
                 digitar um número de tribunal atendido. O JS troca o texto conforme verifica. --}}
            <p id="feedback-cobertura" class="text-sm mt-1.5 text-gray-500 leading-relaxed">
                Conferimos o tribunal antes de cobrar qualquer coisa.
            </p>
        </div>

        <div class="cnj-configuracao">
            <label for="select-periodo-processo"
                   class="block text-base font-semibold text-gray-900 mb-1.5">
                Com que frequência verificar
            </label>
            <select id="select-periodo-processo"
                    class="w-full text-base border border-gray-300 rounded py-2.5 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                <option value="">Automático: diário, afrouxando se o processo ficar parado</option>
                @foreach(\App\Models\Processo::PERIODOS as $dias => $opt)
                    <option value="{{ $dias }}" data-risco="{{ $opt['risco'] }}">
                        {{ $opt['label'] }}{{ $opt['recomendado'] ? ' (recomendado)' : '' }}
                    </option>
                @endforeach
            </select>
            {{-- O risco é MEDIDO no corpus de 147 processos: fração cujas 5 últimas
                 movimentações cobrem menos que o período escolhido — ou seja, onde a janela
                 estoura entre duas verificações. Escolher "mensal" sem saber que 38% perdem
                 movimentação seria vender silêncio com aparência de escolha. --}}
            <p id="aviso-periodo" class="text-sm mt-1.5 hidden"></p>

            {{-- ⚠️ A conclusão desta linha INVERTEU em 2026-08-18. Enquanto o preço era mensal
                 ela dizia "intervalo maior não reduz o preço"; com R$ 0,60 por verificação,
                 reduz — e esconder isso seria vender caro por omissão. O que continua valendo
                 é o aviso de risco, que agora precisa ser dito no mesmo fôlego da economia,
                 senão a linha vira um cupom de desconto para perder prazo. --}}
            <details class="mt-1.5 group">
                <summary class="text-sm text-gray-600 hover:text-gray-900 cursor-pointer list-none flex items-center gap-1">
                    <span class="text-gray-500 group-open:rotate-90 transition-transform">&#9656;</span>
                    <span>Como o intervalo afeta o custo e as movimentações</span>
                </summary>
                <p class="text-sm text-gray-500 mt-1 pl-4 leading-relaxed">
                    @if(($unidadeVarredura ?? 'verificação') === 'mês')
                    Você paga R$ {{ number_format($precoVarredura, 2, ',', '.') }} por mês por processo,
                    qualquer que seja o intervalo.
                    @else
                    Você paga R$ {{ number_format($precoVarredura, 2, ',', '.') }} por verificação,
                    então verificar a cada 3 dias custa um terço de verificar todo dia.
                    @endif O que
                    você troca é a janela: o tribunal devolve só as últimas movimentações, e
                    quanto maior o intervalo maior a chance de uma cair fora dela, a
                    porcentagem ao lado de cada opção é medida, não estimada. No modo
                    automático não é preciso escolher: verificamos todo dia e afrouxamos
                    sozinhos enquanto o processo estiver parado, apertando de volta na primeira
                    movimentação.
                </p>
            </details>
        </div>

        {{-- 🔴 A pasta voltou a ser opcional em 2026-10-21 (decisão do Felipe; era obrigatória
             desde 2026-09-16). Quem cola vários números ou busca um só nem sempre tem o cliente à
             mão. Sem cliente o processo fica órfão de propósito e NÃO cai na empresa própria: a
             varredura buscaria pelo documento do escritório, que não é parte do processo. O custo
             aceito é `avulso{id}` na `Processo::chaveDeVarredura()` (uma chamada paga por processo)
             até o usuário vincular pelo acervo. `ParteDoProcesso` decide, com semPastaPermitido. --}}
        @php
            $empresaPropria = $clientes->firstWhere('is_empresa_propria', true);
            $outrosClientes = $clientes->filter(fn ($c) => ! $c->is_empresa_propria)->values();
        @endphp
        <div>
            <label for="select-cliente-processo"
                   class="block text-base font-semibold text-gray-900 mb-1.5">
                Pasta do processo
            </label>

            @if($clientes->isEmpty())
                {{-- Sem nenhum cadastro não há o que escolher: segue sem cliente. --}}
                <p class="text-sm text-gray-500 leading-relaxed">
                    Sem cliente: você pode vincular depois, pelo acervo.
                </p>
                <input type="hidden" id="select-cliente-processo" value="">
            @else
                <select id="select-cliente-processo"
                        class="w-full text-base border border-gray-300 rounded py-2.5 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    {{-- Default "Sem cliente": a empresa própria segue disponível, mas não vem pré-selecionada. --}}
                    <option value="" selected>Sem cliente</option>
                    @if($empresaPropria)
                        <optgroup label="Minha empresa">
                            <option value="{{ $empresaPropria->id }}">
                                {{ $empresaPropria->nomeExibicao() ?: ($empresaPropria->documento_formatado ?: 'Minha empresa') }}
                            </option>
                        </optgroup>
                    @endif
                    @if($outrosClientes->isNotEmpty())
                        <optgroup label="Clientes">
                            @foreach($outrosClientes as $c)
                                <option value="{{ $c->id }}">{{ $c->nomeExibicao() ?: ($c->documento_formatado ?: 'Cliente #'.$c->id) }}</option>
                            @endforeach
                        </optgroup>
                    @endif
                </select>
                <p class="text-sm text-gray-500 mt-1 leading-relaxed">
                    Opcional. O cliente define a pasta do processo no acervo, e processos do mesmo
                    cliente são consultados juntos.
                </p>
            @endif
        </div>
    </div>

    <x-slot:rodape>
        {{-- Zona de compromisso: o custo fica COLADO no botão, não no topo do modal.
             "Debitado do seu saldo" não diz QUANDO, e desde a cobrança na ativação o dinheiro
             sai em segundos, não no próximo ciclo horário. Ver o saldo cair sem ter sido
             avisado é o tipo de silêncio que faz o usuário achar que foi cobrado duas vezes. --}}
        <div class="cnj-custo flex items-baseline justify-between gap-3">
            <span class="text-sm font-semibold text-gray-500">Custo por {{ $unidadeVarredura ?? 'verificação' }}</span>
            {{-- Valor colado nas tags: quebrar a linha entre o número e o `</strong>` derruba a
                 asserção da tela que confere o preço no HTML — e o espaço em branco não muda nada
                 na renderização. --}}
            <strong class="text-base font-bold tabular-nums" style="color: var(--ui-action)">R$ {{ number_format($precoVarredura, 2, ',', '.') }}</strong>
        </div>
        <p class="text-sm text-gray-500 mt-1 leading-relaxed">
            @if(($unidadeVarredura ?? 'verificação') === 'mês')
                O primeiro mês é debitado do saldo agora, junto com a consulta ao tribunal.
                O acompanhamento renova por R$ {{ number_format($precoVarredura, 2, ',', '.') }}/mês até você cancelar.
            @else
                A primeira verificação é debitada do saldo agora, junto com a consulta ao tribunal.
                Verificando todo dia, dá cerca de R$ {{ number_format($precoVarredura * \App\Services\Monitoramento\PrecoMonitoramento::DIAS_DO_MES, 2, ',', '.') }}/mês.
                O custo diminui se o processo ficar parado. Você pode parar quando quiser.
            @endif
        </p>

        {{-- A escada de volume que ficava aqui morreu em 2026-08-18: o preço é o mesmo em
             qualquer carteira. Não recriar — não há faixa para onde subir. O que substitui o
             incentivo é a cadência adaptativa, dita acima. --}}

        {{-- Celular: a ação principal ocupa o resto da linha e a saída encolhe. Os dois com 44px
             de altura — o par de antes tinha 34px e ficava colado no canto direito. --}}
        <div class="flex items-center gap-2 mt-3">
            <button type="button" id="btn-cancelar-processo"
                    class="shrink-0 inline-flex items-center justify-center rounded border border-gray-300 bg-white text-gray-600 hover:bg-gray-50 text-sm font-medium px-4"
                    style="min-height: 2.75rem">
                Cancelar
            </button>
            <button type="button" id="btn-confirmar-processo" disabled
                    class="flex-1 inline-flex items-center justify-center rounded text-white text-sm font-semibold px-4 transition-opacity hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed"
                    style="background-color: var(--ui-action); min-height: 2.75rem">
                Buscar e monitorar
            </button>
        </div>
    </x-slot:rodape>
</x-modal-painel>

@include('autenticado.processos._modal-lote-cnj')

{{-- Busca compartilhada pelo painel e acervo: parte no topo, tribunais em lista e
     custo/ação no rodapé fixo. O corpo do modal é a área de rolagem dos tribunais.
     Os IDs e atributos data-* são contratos com processos.js. A classe hidden indica
     incompatibilidade CPF/CNPJ; o atributo hidden aplica filtros visuais sem alterar cobrança. --}}
@if(count($fontesBusca) > 0)
<style>
    /* Escopo local: mantém os contratos de abertura, seleção e cobrança compartilhados. */
    .odf-layout { display: grid; grid-template-columns: minmax(0, 1fr); }
    .odf-parte { min-width: 0; padding: 24px; border-bottom: 1px solid var(--ui-border); }
    .odf-catalogo { min-width: 0; padding: 24px; }
    .odf-passo { width: 24px; height: 24px; border-radius: 50%; background: var(--ui-action-solido); color: white; font-size: 14px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .odf-todos { border-bottom: 1px solid var(--ui-border); background: var(--ui-surface-muted); }
    .odf-fontes-lista { padding: 3px; }
    /* Compatibilidade usa .hidden; filtros visuais usam hidden, sem mudar a seleção. */
    .odf-fonte[hidden] { display: none !important; }
    .odf-fonte { min-height: 48px; border-bottom: 1px solid var(--ui-border-soft); transition: background-color .12s ease; }
    .odf-fonte > span:first-of-type { font-size: 16px; overflow-wrap: anywhere; }
    .odf-fonte > span:last-child { white-space: nowrap; text-align: right; }
    .odf-fonte:hover, .odf-todos:hover { background: var(--ui-tint-action-bg); }
    .odf-fonte:has(input:checked) { background: var(--ui-tint-action-bg); }
    .odf-fontes input[type="checkbox"], .odf-filtros input[type="checkbox"] { width: 18px; height: 18px; accent-color: var(--ui-action-solido); }
    .odf-fonte:focus-within, .odf-todos:focus-within { outline: 2px solid var(--ui-action); outline-offset: -2px; }
    .odf-filtros { display: flex; align-items: end; flex-wrap: wrap; gap: 12px 24px; margin: 16px 0 8px; }
    .odf-filtro-texto { flex: 1 1 240px; min-width: 0; }
    .odf-filtro-selecionados { display: flex; align-items: center; gap: 8px; min-height: 44px; cursor: pointer; font-size: 14px; }
    .odf-resumo { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 12px 24px; align-items: center; }
    .odf-acoes { display: flex; align-items: center; gap: 8px; }
    .odf-parte:has(#bloco-associacao-busca:not(.hidden)) #identidade-busca { display: none; }
    #bloco-associacao-busca { margin-top: 16px; }
    #bloco-associacao-busca > div { padding: 0; border: 0; background: transparent; }
    .odf-parte input, .odf-parte select { padding-top: 8px; padding-bottom: 8px; min-height: 44px; }
    #status-nome-busca { line-height: 1.35; }
    .odf-custo { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 12px; }
    #custo-busca { font-size: 22px; line-height: 1.25; white-space: nowrap; color: var(--ui-action); }
    .odf-nota-custo { grid-column: 1 / -1; }
    #btn-confirmar-busca { background-color: var(--ui-action-solido) !important; }

    /* Lista de partes inline: não cobre os tribunais nem os campos de cadastro. */
    .odf-alvos { width: 100%; margin-top: 6px; max-height: 240px; overflow-y: auto; overscroll-behavior: contain; border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface); }
    .odf-alvo { display: block; width: 100%; padding: 8px 12px; text-align: left; border-bottom: 1px solid var(--ui-border-soft); }
    .odf-alvo:last-child { border-bottom: 0; }
    /* `data-marcado` é a navegação por seta: o teclado precisa do MESMO destaque do mouse,
       senão a seta move uma seleção invisível. */
    .odf-alvo:hover, .odf-alvo[data-marcado="1"] { background: var(--ui-tint-action-bg); }
    .odf-alvo-nome { display: block; font-size: 14px; font-weight: 600; line-height: 1.35; color: var(--ui-text); overflow-wrap: anywhere; }
    .odf-alvo-meta { display: block; margin-top: 1px; font-size: 13px; line-height: 1.35; color: var(--ui-text-muted); overflow-wrap: anywhere; }
    .odf-alvo mark { background-color: #fef08a; color: inherit; padding: 0 1px; border-radius: 2px; }
    .odf-alvos-vazio { padding: 10px 12px; font-size: 13px; line-height: 1.45; color: var(--ui-text-muted); }
    @media (pointer: coarse) { .odf-alvo { padding-top: 11px; padding-bottom: 11px; } }
    @media (max-width: 767px) {
        .odf-resumo { grid-template-columns: minmax(0, 1fr); }
        .odf-acoes { flex-wrap: wrap; }
        #btn-confirmar-busca { min-width: 0; padding-top: 10px; padding-bottom: 10px; }
    }
    @media (max-width: 639px) {
        .odf-parte, .odf-catalogo { padding: 16px; }
        .odf-resumo { gap: 8px; }
    }
</style>
<x-modal-painel id="modal-busca-documento"
                data-pedido-usuario="{{ auth()->id() }}"
                data-processos-drawer="1"
                :titulo="($relatorioJudicial ?? false) ? 'Revisar relatório judicial' : 'Revisar busca'"
                subtitulo="Informe a parte e escolha os tribunais que deseja consultar."
                largura="580px"
                fechar-id="btn-fechar-busca"
                :esc-externo="true"
                fundo="confirma">

    <x-slot:corpo>
    <div class="odf-layout">
        <div class="odf-parte">
        <div>
            <label for="input-documento-busca" class="flex items-center gap-2 mb-1.5">
                <span class="odf-passo">1</span>
                <span class="text-base font-semibold text-gray-900">Quem é a parte</span>
            </label>
            {{-- Campo ÚNICO para os dois caminhos: escolher alguém que JÁ está na base (o
                 comum — escritório busca o processo do próprio cliente) ou digitar um CPF/CNPJ
                 de fora. O seletor abaixo filtra a base pelo que está escrito aqui; digitar os
                 11/14 dígitos de quem não está cadastrado cai no fluxo de arquivamento de
                 sempre, logo abaixo.

                 ⚠️ `text-base` (16px) obrigatório: com fonte menor o Safari do iPhone dá zoom ao
                 focar o campo e não desfaz — o modal termina fora do enquadramento.

                 ⚠️ Sem `inputmode="numeric"`: o teclado numérico do celular não tem letras, e o
                 caminho principal do campo passou a ser procurar por NOME. `font-mono` também
                 saiu daqui — o JS a liga só quando o que está escrito é documento, porque razão
                 social em monoespaçada fica ilegivelmente larga em 300px. --}}
            {{-- Agrupa campo + lista porque são UM controle (`combobox` + `listbox`): a lista é
                 irmã do input, logo abaixo, e empurra o resto da coluna quando abre. Não tem
                 mais `position: relative` — ela deixou de flutuar em 2026-09-16, ver o CSS. --}}
            <div>
                <input type="text" id="input-documento-busca" placeholder="Nome, CPF ou CNPJ"
                       maxlength="120" autocomplete="off"
                       role="combobox" aria-expanded="false" aria-autocomplete="list"
                       aria-controls="alvos-busca"
                       class="w-full text-base border border-gray-300 rounded py-3 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">

                {{-- Lista da base do usuário. Vem dos MESMOS endpoints do painel de consulta
                     (`/app/consulta/nova/clientes` + `/nova/participantes`), pela mesma razão que
                     a busca paga reusa `alvo/resolver` + `fontes/executar`: uma segunda listagem
                     de alvos divergiria da primeira no dia em que uma delas ganhasse um filtro.
                     Preenchida pelo `processos.js`. --}}
                <div id="alvos-busca" class="odf-alvos hidden" role="listbox"
                     aria-label="Clientes e participantes da sua base"></div>
            </div>

            {{-- Ficha da parte, preenchida sozinha assim que o documento fecha os 11/14 dígitos —
                 o mesmo prefill de `/app/consultas` (`/app/consulta/nova/alvo/prefill`, razão
                 social de graça pela Minha Receita).

                 Duas coisas que ela conserta:
                 - **Consulta às cegas.** Antes o modal executava uma chamada PAGA sabendo apenas
                   14 dígitos; um dígito trocado só aparecia depois, na tela de resultado vazia.
                 - **A ida e volta inútil.** Descobrir que o documento não estava cadastrado exigia
                   clicar em "Buscar", tomar um erro e clicar de novo. Agora o `resolverAlvo` é
                   consultado em modo peek (sem `associacao` ele NÃO cria nada) enquanto o usuário
                   ainda está no campo, e o bloco de arquivamento já abre preenchido. --}}
            <div id="identidade-busca" class="hidden mt-2 rounded px-3 py-2.5">
                <div class="flex items-start gap-2.5">
                    <span id="identidade-marca" class="shrink-0 mt-0.5 w-2 h-2 rounded-full"></span>
                    <div class="min-w-0 flex-1">
                        <p id="identidade-nome" class="text-sm font-semibold leading-snug break-words"></p>
                        <p id="identidade-origem" class="text-sm text-gray-500 leading-relaxed mt-0.5"></p>
                    </div>
                    <span id="identidade-selo" class="hidden shrink-0 rounded px-1.5 py-0.5 text-sm font-semibold"></span>
                </div>
            </div>

            <p id="feedback-documento" class="text-sm mt-1.5 text-gray-500 leading-relaxed">
                O tribunal devolve os processos em que esse documento figura como parte.
            </p>
        </div>

        {{-- Só aparece quando o documento ainda não existe no cadastro: consultar exige um
             alvo, e o alvo precisa de dono. Vem do mesmo fluxo do painel de consulta. --}}
        <div id="bloco-associacao-busca" class="hidden">
            <div class="rounded border border-gray-200 bg-gray-50 px-3 py-3 space-y-2">
                <div>
                    <label for="select-associacao-busca"
                           class="block text-sm font-semibold text-gray-500 mb-1">
                        {{ \App\Support\VinculoParticipante::tituloCampo() }}
                    </label>
                    <select id="select-associacao-busca" required
                            class="w-full text-base border border-gray-300 rounded py-2.5 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        {{-- Sem "Selecione…": a opção padrão nasce escolhida, na mesma ordem de toda
                             tela que faz esta pergunta (`VinculoParticipante::opcoes()`/`padrao()`). --}}
                        @foreach(\App\Support\VinculoParticipante::opcoes() as $opcao)
                            <option value="{{ $opcao['valor'] }}" @selected($opcao['valor'] === \App\Support\VinculoParticipante::padrao())>{{ $opcao['titulo'] }}</option>
                        @endforeach
                    </select>
                </div>

                <select id="select-cliente-busca"
                        class="hidden w-full text-base border border-gray-300 rounded py-2.5 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    <option value="">Escolha o cliente</option>
                    @foreach($clientes as $c)
                        <option value="{{ $c->id }}">{{ $c->nomeExibicao() ?: ($c->documento_formatado ?: 'Cliente #'.$c->id) }}</option>
                    @endforeach
                </select>

                {{-- Obrigatório desde 2026-08-20, como no modal de /app/consultas: alvo sem nome
                     reaparece como "Sem razão social" na lista do lote, no PDF e no e-mail de
                     alerta. `ConsultaController::resolverAlvo` recusa do lado do servidor.
                     Chega PREENCHIDO com a razão social da Receita quando ela responde — o campo
                     continua editável, porque nome fantasia é escolha de quem cadastra. --}}
                <div>
                    <input type="text" id="input-nome-busca" required placeholder="Nome ou razão social" aria-label="Nome ou razão social"
                           class="w-full text-base border border-gray-300 rounded py-2.5 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    <p id="status-nome-busca" class="hidden text-sm mt-1 leading-relaxed"></p>
                </div>

                {{-- LGPD: cadastrar PESSOA FÍSICA é criar registro de dado pessoal, e a base legal
                     do sistema (art. 11, II, d) depende de uma finalidade declarada por quem
                     cadastra. Só aparece para CPF. --}}
                <div id="bloco-finalidade-busca" class="hidden">
                    <textarea id="input-finalidade-busca" rows="2"
                              placeholder="Finalidade do cadastro (ex.: cliente do processo nº ...)"
                              class="w-full text-base border border-gray-300 rounded py-2.5 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400"></textarea>
                    <p class="text-sm text-gray-500 mt-1 leading-relaxed">
                        Cadastro de pessoa física exige finalidade declarada (LGPD, art. 11, II, d
, exercício regular de direitos). Fica registrado na trilha de auditoria.
                    </p>
                </div>
            </div>
        </div>


        </div>
        <div class="odf-catalogo">
            <div class="flex items-center justify-between gap-2 mb-1.5">
                <span class="flex items-center gap-2">
                    <span class="odf-passo">2</span>
                    <span class="text-base font-semibold text-gray-900">Onde procurar</span>
                </span>
                <span class="text-sm text-gray-500">Valor fora da cota</span>
            </div>

            <div class="odf-filtros">
                <div class="odf-filtro-texto">
                    <label for="filtro-tribunais-busca" class="block text-sm font-semibold mb-1">Filtrar tribunais</label>
                    <input type="search" id="filtro-tribunais-busca" placeholder="Digite o nome ou a sigla"
                           aria-controls="lista-tribunais-busca" autocomplete="off"
                           class="w-full text-base border border-gray-300 rounded py-2.5 px-3">
                </div>
                <label class="odf-filtro-selecionados">
                    <input type="checkbox" id="somente-selecionados-busca" aria-controls="lista-tribunais-busca">
                    Somente selecionados
                </label>
            </div>
            <p id="status-filtro-tribunais" class="text-sm text-gray-500 mb-3" role="status" aria-live="polite"></p>

            <div class="odf-fontes" id="caixa-fontes-busca">
                @if(config('varredura_judicial.habilitado', false))
                    @php
                        $documentosKit = collect(config('varredura_judicial.pessoas_lancamento', ['PJ']))
                            ->intersect(['PF', 'PJ'])
                            ->map(fn ($pessoa) => $pessoa === 'PF' ? 'CPF' : 'CNPJ')
                            ->implode(' e ');
                    @endphp
                    <div class="p-3" style="background-color: var(--ui-surface-muted); color: var(--ui-text)">
                        <button type="button" id="selecionar-kit-judicial" class="btn-secondary px-4 py-2 font-semibold" style="min-height: 44px; background-color: var(--ui-surface); color: var(--ui-text); border: 1px solid var(--ui-border-soft); border-radius: 8px"
                                data-pessoas-lancamento="{{ implode(',', config('varredura_judicial.pessoas_lancamento', ['PJ'])) }}">
                            Selecionar Varredura Judicial
                        </button>
                        <p class="text-sm mt-2">Pesquisa de {{ $documentosKit }} nos acervos indicados abaixo, com seus limites. A cobertura não inclui todos os tribunais ou processos criminais.</p>
                        <p class="text-sm mt-2">Certidões, detalhes adicionais e monitoramento são opcionais, contratados separadamente.</p>
                        <p id="estado-kit-judicial" class="text-sm mt-2" role="status" aria-live="polite"></p>
                    </div>
                @endif
                {{-- Marcar/desmarcar todos. Com a lista nascendo inteira marcada, quem quer UM
                     tribunal tinha de desmarcar os outros um a um — e quem desmarcou demais não
                     tinha volta em um clique. `indeterminate` mostra a seleção parcial, que é o
                     estado em que o usuário passa a maior parte do tempo. --}}
                <label class="odf-todos flex items-center gap-3 px-3 py-2.5 cursor-pointer">
                    <input type="checkbox" id="check-todas-fontes" class="shrink-0 cursor-pointer" checked>
                    <span class="min-w-0 flex-1 text-sm font-semibold text-gray-700 leading-snug">
                        Todas as fontes compatíveis
                    </span>
                    <span id="contagem-fontes" class="shrink-0 text-sm text-gray-500 tabular-nums"></span>
                </label>

                <div class="odf-fontes-lista" id="lista-tribunais-busca">
                @foreach($fontesBusca as $f)
                    <label class="odf-fonte flex items-center gap-3 px-3 py-3 cursor-pointer"
                           data-fonte-linha="{{ $f['chave'] }}"
                           data-kit-pessoas="{{ implode(',', $f['kit_pessoas'] ?? []) }}"
                           data-nome-tribunal="{{ $f['nome'] }}"
                           data-tipos-pessoa="{{ implode(',', $f['tipos_pessoa']) }}">
                        {{-- Todas marcadas na PRIMEIRA vez: quem busca uma parte quer o acervo
                             dela, e cada tribunal é uma base independente — deixar só o primeiro
                             marcado entregava uma relação parcial que PARECE completa. O custo
                             total fica somado no rodapé, e desmarcar é um clique.
                             Depois disso vale a última escolha do usuário, restaurada pelo JS a
                             cada abertura (`processos:busca:tribunais-fora`) — o `checked` daqui
                             é só o ponto de partida de quem nunca desmarcou nada. --}}
                        <input type="checkbox" class="shrink-0 cursor-pointer"
                               data-fonte-busca="{{ $f['chave'] }}"
                               data-preco="{{ $f['preco'] }}" checked>
                        <x-logo-tribunal :chave="$f['chave']" />
                        <span class="min-w-0 flex-1 text-sm text-gray-900 leading-snug">
                            {{ $f['nome'] }}
                            @if($f['kit_limite'] ?? null)
                                <span class="block text-sm mt-1" style="color: var(--ui-text-soft)">{{ $f['kit_limite'] }}</span>
                            @endif
                        </span>
                        {{-- "Incluído" e não "R$ 0,00": o plano do comprador pode zerar a fonte
                             (escada por plano), e uma coluna de zeros lê como preço faltando.
                             Mesmo rótulo do modal de cobertura. --}}
                        <span class="shrink-0 text-sm font-semibold tabular-nums text-right" style="color: var(--ui-action)">
                            @if($f['ordinaria'] ?? false)
                                <span class="block">Ordinária</span>
                            @endif
                            @if($f['preco'] <= 0)
                                Incluído
                            @else
                                R$ {{ number_format($f['preco'], 2, ',', '.') }}
                            @endif
                        </span>
                    </label>
                @endforeach
                </div>
                <p id="vazio-filtro-tribunais" class="hidden text-sm text-gray-500 py-6 text-center">
                    Nenhum tribunal encontrado. Ajuste os filtros para ver outras opções.
                </p>
            </div>

            <p class="text-sm text-gray-500 mt-2 leading-relaxed">
                Cobrança por tribunal e instância selecionados. Consulte os
                <button type="button" onclick="coberturaModal('modal-cobertura-busca-processos', true)"
                        class="text-gray-600 hover:text-gray-900 underline">limites de cobertura</button>.
            </p>
        </div>
    </div>

    </x-slot:corpo>
    <x-slot:rodape>
        <div class="odf-resumo">
        <div class="odf-custo" aria-live="polite" aria-atomic="true">
            <span class="text-sm font-semibold">Total da busca</span>
            <strong id="custo-busca" class="font-bold tabular-nums">R$ 0,00</strong>
            <span id="resumo-fontes-busca" class="text-sm text-gray-500"></span>
            <p id="cota-busca" class="text-sm text-gray-500"></p>
            <button type="button" id="recalcular-custo-busca" class="hidden text-sm underline" style="min-height: 44px">Recalcular valor</button>
        </div>
        <div class="odf-acoes">
            <button type="button" id="btn-cancelar-busca"
                    class="shrink-0 inline-flex items-center justify-center rounded border border-gray-300 bg-white text-gray-600 hover:bg-gray-50 text-sm font-medium px-4"
                    style="min-height: 2.75rem">
                Cancelar
            </button>
            <button type="button" id="btn-confirmar-busca" disabled
                    class="flex-1 inline-flex items-center justify-center rounded text-white text-sm font-semibold px-4 transition-opacity hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed"
                    style="background-color: var(--ui-action); min-height: 2.75rem">
                Buscar processos
            </button>
        </div>
        <p class="odf-nota-custo text-sm text-gray-500 leading-relaxed">
            Esta busca é
            <strong class="text-gray-700">abatida do primeiro processo que você monitorar</strong>
            desta parte. Monitorar é decisão sua depois, a
            R$ {{ number_format($precoVarredura, 2, ',', '.') }} por {{ $unidadeVarredura ?? 'verificação' }}.
        </p>
        </div>
    </x-slot:rodape>
</x-modal-painel>
@endif

{{-- A busca por documento tem cobertura e regra próprias: a lista é a mesma do seletor.
     Classificação vem da EscadaPlanos; não reservar nem simular saldo/cota ao abrir a cobertura. --}}
@php
    // Uma linha por TRIBUNAL, como no monitoramento: os selos dizem sistema e instâncias. Quando a
    // classificação muda entre os sistemas do mesmo tribunal, ela vai no próprio selo ("e-SAJ 2ª
    // instância · À parte"). Fonte sem sistema (descoberta por certidão no TJBA) entra como texto.
    // Gêmeas que leem o mesmo sistema (TJSP direto e revendido) somem na união dos graus.
    $classeDaBusca = static fn (array $f) => ($f['ordinaria'] ?? false) ? 'Ordinária' : (($f['preco'] ?? 0) <= 0 ? 'Sem débito' : 'À parte');
    $coberturaDaBusca = collect($fontesBusca ?? [])->groupBy(static fn (array $f) => $f['sigla'] ?? $f['nome'])
        ->map(static function ($fontes, string $sigla) use ($classeDaBusca) {
            $mista = $fontes->map($classeDaBusca)->unique()->count() > 1;
            $graus = static fn ($grupo) => $grupo->flatMap(static fn (array $f) => $f['graus'] ?? [])->map(static fn ($g) => (int) $g)->unique()->sort()->values()->all();
            // O que a origem DEVOLVE por documento, não só o que aceita: no CE o e-SAJ 1ª não
            // devolve CPF e o PJe 1ª devolve. Ressalva por selo e grau (`PessoasPorDocumento`).
            $pessoas = static fn (array $f) => $f['pessoas_documento'] ?? $f['tipos_pessoa'] ?? [];
            $doTribunal = $fontes->flatMap($pessoas)->unique()->sort()->values()->all();
            $porGrau = static function ($grupo) use ($pessoas) {
                $mapa = [];
                foreach ($grupo as $f) {
                    foreach ($f['graus'] ?? [] as $g) {
                        $mapa[(int) $g] = array_merge($mapa[(int) $g] ?? [], $pessoas($f));
                    }
                }

                return $mapa;
            };

            return [
                'segmento' => $fontes->first()['segmento'] ?? '',
                'sigla' => $sigla,
                'descricao' => collect([
                    $fontes->first()['localidade'] ?? '',
                    collect($doTribunal)->map(static fn ($tipo) => $tipo === 'PF' ? 'CPF' : 'CNPJ')->implode(' / '),
                ])->filter()->implode(' · '),
                'graus' => $graus($fontes),
                'sistemas' => $fontes->filter(static fn (array $f) => ! empty($f['sistema']))
                    ->groupBy(static fn (array $f) => $f['sistema'].($mista ? '|'.$classeDaBusca($f) : ''))
                    ->map(static fn ($grupo) => [
                        'codigo' => $grupo->first()['sistema'],
                        'graus' => $graus($grupo),
                        'nota' => collect([
                            \App\Support\Monitoramento\PessoasPorDocumento::nota($porGrau($grupo), $doTribunal),
                            $mista ? $classeDaBusca($grupo->first()) : null,
                        ])->filter()->implode(' · ') ?: null,
                    ])->values()->all(),
                'outras' => $fontes->filter(static fn (array $f) => empty($f['sistema']))
                    ->map(static fn (array $f) => preg_replace('/^[^—:]*[—:]\s*/u', '', (string) $f['nome']).($mista ? ' · '.$classeDaBusca($f) : ''))
                    ->unique()->values()->all(),
                'classificacao' => $mista ? 'Varia por sistema' : $classeDaBusca($fontes->first()),
            ];
        })->values()->all();
    $usaOrdinarias = \App\Support\Planos\EscadaPlanos::ativa(auth()->user());
    $cotaDaBusca = $usaOrdinarias ? \App\Support\Consultas\FranquiaConsumo::paraUsuario(auth()->id())['consultas'] : null;
@endphp
<x-modal-cobertura id="modal-cobertura-busca-processos" :tribunais="$coberturaDaBusca"
                   titulo="Cobertura da busca" subtitulo="Fontes por CPF/CNPJ e uso da cota do plano."
                   item-singular="tribunal" item-plural="tribunais" rotulo-coluna="Na busca"
                   variante="denso" :z="60">
    <x-slot:resumo>
        @if(\App\Support\Planos\EscadaPlanos::cotaDiaria())
        <p>As fontes <strong>da cota</strong> usam a cota do dia do seu plano, enquanto houver unidades disponíveis: uma por fonte e documento.</p>
        @else
        <p>As fontes <strong>ordinárias</strong> usam a cota mensal do seu plano, enquanto houver unidades disponíveis: uma por fonte e documento.</p>
        @endif
        <p class="mt-2">Fontes à parte e consultas acima da cota usam saldo. Confira o valor na revisão antes de confirmar.</p>
    </x-slot:resumo>
    <x-slot:cobranca>
        @if($cotaDaBusca !== null)
            @if($cotaDaBusca['diaria'] ?? false)
            <p><strong>{{ max(0, (int) $cotaDaBusca['limite'] - $cotaDaBusca['usado']) }} de {{ (int) $cotaDaBusca['limite'] }} consultas disponíveis</strong> hoje.</p>
            @else
            <p><strong>{{ max(0, (int) $cotaDaBusca['limite'] - $cotaDaBusca['usado']) }} de {{ (int) $cotaDaBusca['limite'] }} ordinárias disponíveis</strong> neste ciclo.</p>
            @endif
            <p>Uma unidade por fonte e documento, compartilhada com as outras consultas e certidões.</p>
        @else
            <p>Ordinárias usam a cota do plano, quando disponível. Consulte suas condições e o valor antes de confirmar.</p>
        @endif
    </x-slot:cobranca>
    <x-slot:limite>
        <p><strong>Cobertura em expansão.</strong> A lista informa CPF/CNPJ compatíveis e instâncias por fonte; cada base tem seu acervo e seus limites.</p>
        <p><strong>Segredo de justiça não é coberto.</strong> Ausência de resultado não prova inexistência de processos.</p>
    </x-slot:limite>
    <x-slot:nota>
        <p><strong>Monitoramento tem cobrança própria.</strong> Buscar por CNJ abre sua contratação; OAB tem seleção própria de estados.</p>
        <button type="button" class="mt-2 underline" style="color: var(--ui-action); min-height: 44px"
                onclick="coberturaModal('modal-cobertura-busca-processos', false); coberturaModal('modal-cobertura-processos', true)">Ver cobertura e valores do monitoramento →</button>
    </x-slot:nota>
</x-modal-cobertura>

{{-- ═══ Cobertura do monitoramento ═══
     Era a página `/app/processos/cobertura`, apagada em 2026-09-01: uma tela inteira para uma
     lista que se lê de uma vez e que só interessa NO MOMENTO de cadastrar o processo. Como modal
     ela responde a pergunta sem tirar o usuário de onde ele está.

     Mora aqui porque `_modais` é incluído pelo painel E pelo acervo — as duas telas que perguntam
     "vocês atendem o meu tribunal?". `z` = 60 porque um dos gatilhos vive DENTRO do modal de busca
     por documento; em z-50 ela abriria atrás dele.
     A lista é a `coberturaDetalhada()`: aqui o endereço é o NÚMERO do processo, então entra também
     o tribunal que não aceita busca por documento. --}}
<x-modal-cobertura id="modal-cobertura-processos" :tribunais="$tribunaisCobertura ?? []" :unidade-preco="$unidadeVarredura ?? 'verificação'"
                   titulo="Cobertura do monitoramento"
                   {{-- Sem subtítulo no denso: ele dizia o mesmo que a linha de resumo logo abaixo,
                        e no celular as duas somadas empurravam o limite mais um scroll para baixo. --}}
                   :plano="$planoNome ?? null"
                   variante="denso"
                   :z="60">
    {{-- Denso: quem abre isto quer a LISTA. Os dois cards de antes ("O que fazemos" / "Como
         cobramos") diziam em quatro parágrafos o que cabe nesta linha — e empurravam a lista e o
         limite para baixo da dobra do modal. --}}
    <x-slot:resumo>
        <p>Verificamos seus processos monitorados na frequência contratada e avisamos sobre novas movimentações.</p>
        <p class="mt-2"><strong>Os valores desta lista são do acompanhamento por processo</strong>, por {{ $unidadeVarredura ?? 'verificação' }}. {{ \App\Support\Planos\EscadaPlanos::cotaDiaria() ? 'A cota de consultas do plano não inclui essas verificações recorrentes.' : 'A cota de buscas ordinárias não inclui essas verificações recorrentes.' }}</p>
    </x-slot:resumo>

    <x-slot:limite>
        <p>
            <strong>Cobertura em expansão.</strong> Tribunais fora da lista são avisados no cadastro, sem cobrança.
        </p>
        <p>
            <strong>Segredo de justiça não é coberto.</strong> O serviço não substitui o Diário de Justiça nem o sistema do tribunal.
        </p>
    </x-slot:limite>
    <x-slot:nota>
        <button type="button" class="underline" style="color: var(--ui-action); min-height: 44px"
                onclick="coberturaModal('modal-cobertura-processos', false); coberturaModal('modal-cobertura-busca-processos', true)">{{ \App\Support\Planos\EscadaPlanos::cotaDiaria() ? 'Ver fontes da busca e cota do plano' : 'Ver fontes da busca e cota ordinária' }} →</button>
    </x-slot:nota>
</x-modal-cobertura>
