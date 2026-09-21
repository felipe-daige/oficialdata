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
     `processos.js` já liga, e o clique no fundo continua com o handler da tela. --}}
<style>
    #modal-novo-processo > div > div:first-child { padding: 20px 24px; background: var(--ui-action-solido) !important; }
    #modal-novo-processo-titulo { font-size: 24px; line-height: 1.25; }
    #modal-novo-processo-titulo + p { margin-top: 8px; color: #d4e2f3 !important; }
    #btn-fechar-processo { width: 44px; height: 44px; margin: 0; border: 1px solid #ffffff45; border-radius: 6px; color: white !important; }
    .cnj-identificacao { padding: 18px; border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface-muted); }
    .cnj-configuracao { padding: 4px 0; }
    .cnj-custo { padding: 14px 16px; border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface); }
    .cnj-custo strong { font-size: 24px; white-space: nowrap; }
    #btn-confirmar-processo { background: var(--ui-action-solido) !important; }
    @media (max-width: 639px) {
        #modal-novo-processo > div > div:first-child { padding: 16px; }
        #modal-novo-processo-titulo { font-size: 20px; }
        .cnj-identificacao { padding: 12px; }
        #input-numero-processo { letter-spacing: normal; padding-left: 8px; padding-right: 8px; }
    }
</style>
<x-modal-painel id="modal-novo-processo"
                titulo="Buscar por número CNJ"
                subtitulo="Localize o processo e configure o acompanhamento por e-mail."
                largura="640px"
                fechar-id="btn-fechar-processo"
                :esc-externo="true"
                :fundo="false">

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
                <option value="">Automático — diário, afrouxando se o processo ficar parado</option>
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
                    Você paga R$ {{ number_format($precoVarredura, 2, ',', '.') }} por verificação,
                    então verificar a cada 3 dias custa um terço de verificar todo dia. O que
                    você troca é a janela: o tribunal devolve só as últimas movimentações, e
                    quanto maior o intervalo maior a chance de uma cair fora dela — a
                    porcentagem ao lado de cada opção é medida, não estimada. No modo
                    automático não é preciso escolher: verificamos todo dia e afrouxamos
                    sozinhos enquanto o processo estiver parado, apertando de volta na primeira
                    movimentação.
                </p>
            </details>
        </div>

        {{-- 🔴 A pasta deixou de ser opcional em 2026-09-16. Enquanto havia "Sem vínculo" aqui,
             processo podia nascer sem dono — e processo sem dono cai em `avulso{id}` na
             `Processo::chaveDeVarredura()`, ou seja UMA CHAMADA PAGA SÓ PARA ELE em vez de
             entrar na chamada da parte. Em produção foram 3 de 5 processos monitorados de uma
             conta. Quem decide a pasta agora é `ParteDoProcesso`, e o backend recusa sem ela. --}}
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
                {{-- Sem nenhum cadastro não há o que escolher, e o backend recusaria com um erro
                     sem saída. A tela oferece a saída antes de o usuário gastar o clique. --}}
                <div class="rounded border p-3 text-sm leading-relaxed"
                     style="background-color: #FEF3C7; border-color: #FCD34D; color: #92400E">
                    Cadastre um cliente antes de monitorar — é a pasta onde o processo vai ficar.
                    <a href="{{ route('app.cliente.novo') }}" data-link
                       class="font-semibold underline">Cadastrar cliente</a>
                </div>
                <input type="hidden" id="select-cliente-processo" value="">
            @else
                <select id="select-cliente-processo"
                        class="w-full text-base border border-gray-300 rounded py-2.5 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    @if($empresaPropria)
                        {{-- Pré-selecionada, e VISÍVEL: o usuário vê onde o processo vai antes de
                             confirmar. Default escondido seria vínculo surpresa. --}}
                        <optgroup label="Minha empresa">
                            <option value="{{ $empresaPropria->id }}" selected>
                                {{ $empresaPropria->nomeExibicao() ?: ($empresaPropria->documento_formatado ?: 'Minha empresa') }}
                            </option>
                        </optgroup>
                    @else
                        <option value="" disabled selected>Selecione o cliente</option>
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
                    A pasta define onde o processo aparece no acervo — e processos da mesma parte
                    são consultados juntos, numa cobrança só.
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
            <span class="text-sm font-semibold text-gray-500">Custo por verificação</span>
            {{-- Valor colado nas tags: quebrar a linha entre o número e o `</strong>` derruba a
                 asserção da tela que confere o preço no HTML — e o espaço em branco não muda nada
                 na renderização. --}}
            <strong class="text-base font-bold tabular-nums" style="color: var(--ui-action)">R$ {{ number_format($precoVarredura, 2, ',', '.') }}</strong>
        </div>
        <p class="text-sm text-gray-500 mt-1 leading-relaxed">
            A primeira é debitada do seu saldo agora, junto com a consulta ao tribunal. Verificando
            todo dia, dá cerca de
            R$ {{ number_format($precoVarredura * \App\Services\Monitoramento\PrecoMonitoramento::DIAS_DO_MES, 2, ',', '.') }}/mês —
            menos se o processo ficar parado. Você pode parar quando quiser e a cobrança para junto.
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

{{-- ═══ Modal: buscar processos por CPF/CNPJ ═══
     A consulta é uma chamada PAGA ao tribunal, então o modal responde três perguntas antes do
     clique: de quem, onde, e quanto custa.

     Redesenhado em 2026-09-02, e desde então no esqueleto canônico (faixa navy, corpo rolável,
     rodapé fixo). O que estava errado, medido nas duas larguras:

     - **Não rolava.** A caixa não tinha altura máxima nem área rolável. Com o bloco de associação
       aberto (documento novo), a finalidade da LGPD e a lista de tribunais, o conteúdo passava da
       viewport do celular e o rodapé — onde ficam o custo e o botão que executa — saía da tela sem
       nenhum jeito de chegar até ele. O modal ficava literalmente sem saída no 390px.
     - **Zoom automático no iOS.** Campo em `text-sm` (14px): abaixo de 16px o Safari dá zoom ao
       focar e não volta, então a tela inteira ficava deslocada depois de digitar o documento.
     - **Alvos de toque de 13px.** Os tribunais eram checkbox nativo + texto solto; só o quadradinho
       recebia o toque com precisão, e o preço vinha como texto corrido no meio da frase.

     Revisado em 2026-09-05, com três mudanças:

     - **Marcar/desmarcar todos** (`#check-todas-fontes`), com estado `indeterminate` para a seleção
       parcial. A lista nasce inteira marcada, então tirar todos menos um custava N cliques e não
       tinha volta em um só.
     - **A parte é identificada enquanto se digita** (`#identidade-busca`): o peek do
       `resolverAlvo` diz se o documento já está na base e, quando é novo, o prefill de
       `/app/consulta/nova/alvo/prefill` traz a razão social de graça pela Minha Receita — o mesmo
       que `/app/consultas` faz. Antes, descobrir que o documento não estava cadastrado exigia
       clicar em "Buscar", tomar um erro e clicar de novo; e a consulta PAGA saía sabendo só 14
       dígitos, sem ninguém conferir de quem eram.
     - **A lista virou uma caixa com divisórias** (`.odf-fontes`) em vez de N caixinhas com
       `mt-1.5`: o preço passa a ler como coluna, e o marcado se distingue do hover pela barra
       à esquerda (`box-shadow: inset`), não só pelo fundo tingido.

     Revisado em 2026-09-06, depois do lote #591:

     - **A escolha de tribunais SOBREVIVE à reabertura do modal** (`processos:busca:tribunais-fora`
       no `localStorage`, guardando as EXCLUSÕES). Antes ela voltava ao padrão "todos" a cada
       abertura — e como o SPA refaz o DOM ao trocar de tela, desmarcar 15 tribunais numa abertura
       e buscar na seguinte saía nos 17, cobrado, sem aviso.
     - **O botão diz o número** (`Buscar em 17 tribunais · R$ 0,24`). A lista rola — com o bloco de
       associação aberto sobram 3 linhas de 17 na tela —, então o rótulo do botão é o último lugar
       onde o tamanho do que se compra ainda é visível.

     Revisado em 2026-09-16:

     - **O seletor da base virou lista INLINE.** Ele era um painel flutuante de 380px dentro de
       uma coluna de 300px e abria no `focus` do campo — ou seja, o modal nascia com a carteira
       de clientes tapando o passo 2 inteiro. Escolher a parte escondia os tribunais, que são o
       que se está comprando. Agora a lista empurra a coluna em vez de cobrir a vizinha; o
       porquê e os limites estão no bloco `.odf-alvos` do `<style>` abaixo.

     ⚠️ Contrato com `public/js/processos.js` (`ligarBuscaPorDocumento`): todos os `id`
     (inclusive `#check-todas-fontes`, `#contagem-fontes`, `#resumo-fontes-busca`,
     `#identidade-busca` + `#identidade-marca`/`-nome`/`-origem`/`-selo` e `#status-nome-busca`) e
     os `data-fonte-linha` / `data-tipos-pessoa` / `data-fonte-busca` / `data-preco` são lidos de
     lá, e `hidden` é a classe que o JS liga e desliga (linha de fonte, bloco de associação,
     cliente, finalidade, ficha da parte). Mudar qualquer um deles quebra a busca em silêncio. --}}
@if(count($fontesBusca) > 0)
<style>
    /* Escopo local: mantém os contratos de abertura, seleção e cobrança compartilhados. */
    #modal-busca-documento > div > div:first-child { padding: 16px 24px; background-color: var(--ui-action-solido) !important; }
    #modal-busca-documento-titulo { font-size: 24px; line-height: 1.25; }
    #modal-busca-documento-titulo + p { margin-top: 8px; color: #d4e2f3 !important; }
    #btn-fechar-busca { width: 44px; height: 44px; margin: 0; border: 1px solid #ffffff45; border-radius: 6px; color: white !important; }
    .odf-layout { display: grid; grid-template-columns: 300px minmax(0, 1fr); }
    .odf-parte { min-width: 0; padding: 24px; background: var(--ui-surface-muted); border-right: 1px solid var(--ui-border); }
    .odf-catalogo { min-width: 0; padding: 24px; }
    .odf-passo { width: 24px; height: 24px; border-radius: 50%; background: var(--ui-action-solido); color: white; font-size: 14px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .odf-fontes { position: relative; }
    .odf-todos { border-bottom: 1px solid var(--ui-border); margin-bottom: 12px; border-radius: 6px 6px 0 0; background: var(--ui-surface-muted); }
    .odf-fontes-lista { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; max-height: 360px; overflow-y: auto; overscroll-behavior: contain; padding: 3px 3px 18px; scrollbar-gutter: stable; }
    /* Não definir display na fonte: o filtro CPF/CNPJ controla a classe hidden. */
    .odf-fonte { flex-wrap: wrap; align-content: start; border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface); transition: background-color .12s ease, box-shadow .12s ease; }
    .odf-fonte > span:first-of-type { font-size: 16px; overflow-wrap: anywhere; }
    .odf-fonte > span:last-child { width: 100%; padding-top: 10px; margin-top: 2px; border-top: 1px solid var(--ui-border); text-align: right; }
    .odf-fonte:hover, .odf-todos:hover { background: var(--ui-tint-action-bg); }
    .odf-fonte:has(input:checked) { border-color: var(--ui-action); background: var(--ui-tint-action-bg); box-shadow: inset 3px 0 0 var(--ui-action); }
    .odf-fontes input[type="checkbox"] { width: 18px; height: 18px; accent-color: var(--ui-action-solido); }
    .odf-fonte:focus-within, .odf-todos:focus-within { outline: 2px solid var(--ui-action); outline-offset: 1px; }
    .odf-fontes--rola::after { content: ''; position: absolute; bottom: 0; left: 0; right: 0; height: 18px; pointer-events: none; background: linear-gradient(transparent, var(--ui-surface)); }
    .odf-resumo { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 12px 32px; align-items: center; }
    .odf-acoes { display: flex; align-items: center; gap: 8px; }
    /* Documento novo já tem o nome editável e a origem no cadastro abaixo. */
    .odf-parte:has(#bloco-associacao-busca:not(.hidden)) #identidade-busca { display: none; }
    #bloco-associacao-busca { margin-top: 12px; }
    #bloco-associacao-busca > div { padding: 0; border: 0; background: transparent; }
    .odf-parte input, .odf-parte select { padding-top: 8px; padding-bottom: 8px; }
    #status-nome-busca { line-height: 1.35; }
    .odf-custo-card { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 2px 8px; margin-top: 14px; padding: 10px 12px; border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface); }
    #custo-busca { grid-column: 2; grid-row: 1 / 3; font-size: 22px; line-height: 1.25; white-space: nowrap; }
    #resumo-fontes-busca { grid-column: 1; }
    @media (pointer: coarse) { .odf-parte input, .odf-parte select { min-height: 44px; } }
    #btn-confirmar-busca { background-color: var(--ui-action-solido) !important; }

    /* ── Seletor de alvos da base (passo 1) ──────────────────────────────────────────────
       INLINE na coluna, não flutuando sobre ela (2026-09-16). Até aqui o painel era
       `position: absolute` com 380px fixos dentro de uma coluna de 300px, de propósito: a
       linha do alvo queria nome + documento + rótulo sem quebrar em três alturas. O preço
       disso era o modal INTEIRO: a lista abre no `focus` do campo (`processos.js`,
       `abrirAlvos`), então o modal NASCIA com um painel opaco de 380×264 em cima do passo 2 —
       os tribunais, que são o que o usuário veio escolher e o que ele está pagando. Escolher
       a parte tapava onde procurar.

       Agora a lista EMPURRA em vez de cobrir: ocupa a largura da coluna e o que vem abaixo
       dela (ficha da parte, bloco de arquivamento, card de custo) desce enquanto ela está
       aberta. Quem rola é o corpo do modal (`x-modal-painel`, a única área rolável).

       Consequências que sustentam esta caixa — mexer numa delas volta a atropelar a outra:
       - **Largura é a da coluna**, ~252px úteis. Não devolver `width` fixa aqui: qualquer
         valor acima da coluna volta a invadir `.odf-catalogo`, porque o corpo do modal não
         clipa na horizontal. Quem absorve nome longo é o `overflow-wrap: anywhere` de
         `.odf-alvo-nome`/`-meta`, que já eram `display: block` (duas alturas, nunca três).
       - **`max-height` continua curta** (240px): a coluna cresce dentro de um corpo de 92dvh,
         e lista sem teto empurraria o card de custo para fora em telas baixas.
       - **Sem sombra e sem `z-index`**: é bloco da coluna, não camada sobre ela. Sombra aqui
         voltaria a anunciar "flutuo em cima de alguma coisa". */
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
    @media (max-width: 899px) { .odf-layout { grid-template-columns: 280px minmax(0, 1fr); } .odf-fontes-lista { grid-template-columns: minmax(0, 1fr); } }
    @media (max-width: 639px) {
        #modal-busca-documento > div > div:first-child { padding: 16px; }
        #modal-busca-documento-titulo { font-size: 20px; }
        .odf-layout, .odf-resumo { grid-template-columns: minmax(0, 1fr); }
        .odf-parte, .odf-catalogo { padding: 16px; }
        .odf-parte { border-right: 0; border-bottom: 1px solid var(--ui-border); }
        .odf-fontes-lista { max-height: none; overflow: visible; padding-bottom: 3px; }
        .odf-fontes--rola::after { display: none; }
    }
</style>
<x-modal-painel id="modal-busca-documento"
                titulo="Buscar processos por CPF/CNPJ"
                subtitulo="Informe a parte e escolha os tribunais que deseja consultar."
                largura="960px"
                fechar-id="btn-fechar-busca"
                :esc-externo="true"
                :fundo="false">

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
                        — exercício regular de direitos). Fica registrado na trilha de auditoria.
                    </p>
                </div>
            </div>
        </div>

        <div class="odf-custo-card">
            <p class="text-sm font-semibold text-gray-700">Custo da busca</p>
            <strong class="font-bold tabular-nums" id="custo-busca" aria-live="polite" style="color: var(--ui-action)">R$ 0,00</strong>
            <p id="resumo-fontes-busca" class="text-sm text-gray-500"></p>
        </div>

        </div>
        <div class="odf-catalogo">
            <div class="flex items-center justify-between gap-2 mb-1.5">
                <span class="flex items-center gap-2">
                    <span class="odf-passo">2</span>
                    <span class="text-base font-semibold text-gray-900">Onde procurar</span>
                </span>
                <span class="text-sm text-gray-500">Preço por tribunal</span>
            </div>

            {{-- Cada tribunal é uma LINHA inteira clicável (`<label>`), com no mínimo 44px de
                 altura e o preço alinhado à direita em `tabular-nums`. Antes era checkbox nativo
                 de 13px com o preço no meio da frase: no celular só acertava o quadradinho quem
                 mirava, e não dava para comparar os valores em coluna. --}}
            <div class="odf-fontes" id="caixa-fontes-busca">
                {{-- Marcar/desmarcar todos. Com a lista nascendo inteira marcada, quem quer UM
                     tribunal tinha de desmarcar os outros um a um — e quem desmarcou demais não
                     tinha volta em um clique. `indeterminate` mostra a seleção parcial, que é o
                     estado em que o usuário passa a maior parte do tempo. --}}
                <label class="odf-todos flex items-center gap-3 px-3 py-2.5 cursor-pointer">
                    <input type="checkbox" id="check-todas-fontes" class="shrink-0 cursor-pointer" checked>
                    <span class="min-w-0 flex-1 text-sm font-semibold text-gray-700 leading-snug">
                        Todos os tribunais
                    </span>
                    <span id="contagem-fontes" class="shrink-0 text-sm text-gray-500 tabular-nums"></span>
                </label>

                <div class="odf-fontes-lista">
                @foreach($fontesBusca as $f)
                    <label class="odf-fonte flex items-center gap-3 px-3 py-3 cursor-pointer"
                           data-fonte-linha="{{ $f['chave'] }}"
                           data-tipos-pessoa="{{ implode(',', $f['tipos_pessoa']) }}">
                        {{-- Todas marcadas na PRIMEIRA vez: quem busca uma parte quer o acervo
                             dela, e cada tribunal é uma base independente — deixar só o primeiro
                             marcado entregava uma relação parcial que PARECE completa. O custo
                             total fica somado no card lateral, e desmarcar é um clique.
                             Depois disso vale a última escolha do usuário, restaurada pelo JS a
                             cada abertura (`processos:busca:tribunais-fora`) — o `checked` daqui
                             é só o ponto de partida de quem nunca desmarcou nada. --}}
                        <input type="checkbox" class="shrink-0 cursor-pointer"
                               data-fonte-busca="{{ $f['chave'] }}"
                               data-preco="{{ $f['preco'] }}" checked>
                        <x-logo-tribunal :chave="$f['chave']" />
                        <span class="min-w-0 flex-1 text-sm text-gray-900 leading-snug">{{ $f['nome'] }}</span>
                        {{-- "Incluído" e não "R$ 0,00": o plano do comprador pode zerar a fonte
                             (escada por plano), e uma coluna de zeros lê como preço faltando.
                             Mesmo rótulo do modal de cobertura. --}}
                        <span class="shrink-0 text-sm font-semibold tabular-nums" style="color: var(--ui-action)">
                            @if($f['preco'] <= 0)
                                Incluído
                            @else
                                R$ {{ number_format($f['preco'], 2, ',', '.') }}
                            @endif
                        </span>
                    </label>
                @endforeach
                </div>
            </div>

            <p class="text-sm text-gray-500 mt-2 leading-relaxed">
                Cobrança por tribunal e instância selecionados. Consulte os
                <button type="button" onclick="coberturaModal('modal-cobertura-processos', true)"
                        class="text-gray-600 hover:text-gray-900 underline">limites de cobertura</button>.
            </p>
        </div>
    </div>

    </x-slot:corpo>
    <x-slot:rodape>
        <div class="odf-resumo">
        <div>
        <p class="text-sm text-gray-500 mt-1 leading-relaxed">
            Esta busca é
            <strong class="text-gray-700">abatida do primeiro processo que você monitorar</strong>
            desta parte. Monitorar é decisão sua depois, a
            R$ {{ number_format($precoVarredura, 2, ',', '.') }} por verificação.
        </p>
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
        </div>
    </x-slot:rodape>
</x-modal-painel>
@endif

{{-- ═══ Cobertura do monitoramento ═══
     Era a página `/app/processos/cobertura`, apagada em 2026-09-01: uma tela inteira para uma
     lista que se lê de uma vez e que só interessa NO MOMENTO de cadastrar o processo. Como modal
     ela responde a pergunta sem tirar o usuário de onde ele está.

     Mora aqui porque `_modais` é incluído pelo painel E pelo acervo — as duas telas que perguntam
     "vocês atendem o meu tribunal?". `z` = 60 porque um dos gatilhos vive DENTRO do modal de busca
     por documento; em z-50 ela abriria atrás dele.
     A lista é a `coberturaDetalhada()`: aqui o endereço é o NÚMERO do processo, então entra também
     o tribunal que não aceita busca por documento. --}}
<x-modal-cobertura id="modal-cobertura-processos" :tribunais="$tribunaisCobertura ?? []"
                   titulo="Cobertura e limites"
                   {{-- Sem subtítulo no denso: ele dizia o mesmo que a linha de resumo logo abaixo,
                        e no celular as duas somadas empurravam o limite mais um scroll para baixo. --}}
                   :plano="$planoNome ?? null"
                   unidade-preco="verificação"
                   variante="denso"
                   :z="60">
    {{-- Denso: quem abre isto quer a LISTA. Os dois cards de antes ("O que fazemos" / "Como
         cobramos") diziam em quatro parágrafos o que cabe nesta linha — e empurravam a lista e o
         limite para baixo da dobra do modal. --}}
    <x-slot:resumo>
        Verificamos seus processos monitorados diariamente e avisamos sobre novas movimentações.
    </x-slot:resumo>

    <x-slot:limite>
        <p>
            <strong>Cobertura em expansão.</strong> Tribunais fora da lista são avisados no cadastro, sem cobrança.
        </p>
        <p>
            <strong>Segredo de justiça não é coberto.</strong> O serviço não substitui o Diário de Justiça nem o sistema do tribunal.
        </p>
    </x-slot:limite>
</x-modal-cobertura>
