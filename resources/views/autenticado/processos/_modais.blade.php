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
<x-modal-painel id="modal-novo-processo"
                titulo="Monitorar processo"
                subtitulo="Cole o número CNJ; verificamos todo dia e avisamos por e-mail."
                largura="32rem"
                fechar-id="btn-fechar-processo"
                :esc-externo="true"
                :fundo="false">

    {{-- Ordem deliberada: o campo que o usuário veio preencher vem PRIMEIRO. A escada de preço
         estava no topo, empurrando o número do processo para o meio do modal — quem abriu isto
         já decidiu pagar; o que falta é digitar. O custo reaparece colado no botão, que é onde
         o compromisso acontece. --}}
    <div class="space-y-4">
        <div>
            <label for="input-numero-processo"
                   class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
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
            <p id="feedback-cobertura" class="text-[11px] mt-1.5 text-gray-500 leading-relaxed">
                Conferimos o tribunal antes de cobrar qualquer coisa.
            </p>
        </div>

        <div>
            <label for="select-periodo-processo"
                   class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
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
            <p id="aviso-periodo" class="text-[11px] mt-1.5 hidden"></p>

            {{-- ⚠️ A conclusão desta linha INVERTEU em 2026-08-18. Enquanto o preço era mensal
                 ela dizia "intervalo maior não reduz o preço"; com R$ 0,60 por verificação,
                 reduz — e esconder isso seria vender caro por omissão. O que continua valendo
                 é o aviso de risco, que agora precisa ser dito no mesmo fôlego da economia,
                 senão a linha vira um cupom de desconto para perder prazo. --}}
            <details class="mt-1.5 group">
                <summary class="text-[11px] text-gray-600 hover:text-gray-900 cursor-pointer list-none flex items-center gap-1">
                    <span class="text-gray-400 group-open:rotate-90 transition-transform">&#9656;</span>
                    <span>Intervalo maior custa menos — e o que você troca por isso</span>
                </summary>
                <p class="text-[11px] text-gray-500 mt-1 pl-4 leading-relaxed">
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

        <div>
            <label for="select-cliente-processo"
                   class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
                Cliente <span class="normal-case font-normal text-gray-400">(opcional)</span>
            </label>
            <select id="select-cliente-processo"
                    class="w-full text-base border border-gray-300 rounded py-2.5 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                <option value="">Sem vínculo</option>
                @foreach($clientes as $c)
                    <option value="{{ $c->id }}">{{ $c->razao_social }}</option>
                @endforeach
            </select>
            <p class="text-[11px] text-gray-500 mt-1 leading-relaxed">
                Processos do mesmo CNPJ são consultados juntos — vincular deixa a verificação
                mais barata para você.
            </p>
        </div>
    </div>

    <x-slot:rodape>
        {{-- Zona de compromisso: o custo fica COLADO no botão, não no topo do modal.
             "Debitado do seu saldo" não diz QUANDO, e desde a cobrança na ativação o dinheiro
             sai em segundos, não no próximo ciclo horário. Ver o saldo cair sem ter sido
             avisado é o tipo de silêncio que faz o usuário achar que foi cobrado duas vezes. --}}
        <div class="flex items-baseline justify-between gap-3">
            <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide">Custo por verificação</span>
            {{-- Valor colado nas tags: quebrar a linha entre o número e o `</strong>` derruba a
                 asserção da tela que confere o preço no HTML — e o espaço em branco não muda nada
                 na renderização. --}}
            <strong class="text-base font-bold tabular-nums" style="color: var(--ui-action)">R$ {{ number_format($precoVarredura, 2, ',', '.') }}</strong>
        </div>
        <p class="text-[11px] text-gray-500 mt-1 leading-relaxed">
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
                Monitorar processo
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

     ⚠️ Contrato com `public/js/processos.js` (`ligarBuscaPorDocumento`): todos os `id` e os
     `data-fonte-linha` / `data-tipos-pessoa` / `data-fonte-busca` / `data-preco` são lidos de lá, e
     `hidden` é a classe que o JS liga e desliga (linha de fonte, bloco de associação, cliente,
     finalidade). Mudar qualquer um deles quebra a busca em silêncio. --}}
@if(count($fontesBusca) > 0)
<style>
    /* Linha de tribunal. O `display` NÃO mora aqui: quem esconde a linha é a classe `hidden` do
       Tailwind (o JS filtra por tipo de pessoa), e uma regra de página declarando `display: flex`
       venceria o utilitário — a fonte escondida voltaria a aparecer marcada. */
    .odf-fonte {
        border: 1px solid var(--ui-border-soft);
        background-color: var(--ui-surface);
        border-radius: 4px;
        transition: border-color .12s ease, background-color .12s ease;
    }
    .odf-fonte:hover { border-color: var(--ui-tint-action-border); background-color: var(--ui-tint-action-bg); }
    /* Estado marcado visível na LINHA, não só no quadradinho: com todos marcados por padrão,
       desmarcar um precisa de confirmação que se lê de longe. */
    .odf-fonte:has(input:checked) { border-color: var(--ui-action); background-color: var(--ui-tint-action-bg); }
    .odf-fonte input[type="checkbox"] { width: 1.05rem; height: 1.05rem; accent-color: #1e4679; }
</style>
<x-modal-painel id="modal-busca-documento"
                titulo="Buscar processos por CPF/CNPJ"
                subtitulo="O tribunal lista o que existe no nome da parte."
                fechar-id="btn-fechar-busca"
                :esc-externo="true"
                :fundo="false">

    <div class="space-y-4">
        <div>
            <label for="input-documento-busca"
                   class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
                CPF ou CNPJ da parte
            </label>
            {{-- ⚠️ `text-base` (16px) obrigatório: com fonte menor o Safari do iPhone dá zoom ao
                 focar o campo e não desfaz — o modal termina fora do enquadramento. --}}
            <input type="text" id="input-documento-busca" placeholder="00.000.000/0000-00"
                   inputmode="numeric" maxlength="18" autocomplete="off"
                   class="w-full text-base font-mono tracking-wide border border-gray-300 rounded py-3 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
            <p id="feedback-documento" class="text-[11px] mt-1.5 text-gray-500 leading-relaxed">
                O tribunal devolve os processos em que esse documento figura como parte.
            </p>
        </div>

        {{-- Só aparece quando o documento ainda não existe no cadastro: consultar exige um
             alvo, e o alvo precisa de dono. Vem do mesmo fluxo do painel de consulta. --}}
        <div id="bloco-associacao-busca" class="hidden">
            <div class="rounded border border-gray-200 bg-gray-50 px-3 py-3 space-y-2">
                <p class="text-[11px] text-gray-500 leading-relaxed">
                    Documento novo por aqui — diga onde arquivar antes de gastar a consulta.
                </p>

                <div>
                    <label for="select-associacao-busca"
                           class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">
                        {{ \App\Support\VinculoParticipante::tituloCampo() }}
                    </label>
                    <select id="select-associacao-busca" required
                            class="w-full text-base border border-gray-300 rounded py-2.5 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        <option value="">Selecione…</option>
                        @foreach(\App\Support\VinculoParticipante::opcoes() as $opcao)
                            <option value="{{ $opcao['valor'] }}">{{ $opcao['titulo'] }}</option>
                        @endforeach
                    </select>
                </div>

                <select id="select-cliente-busca"
                        class="hidden w-full text-base border border-gray-300 rounded py-2.5 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    <option value="">Escolha o cliente</option>
                    @foreach($clientes as $c)
                        <option value="{{ $c->id }}">{{ $c->razao_social }}</option>
                    @endforeach
                </select>

                {{-- Obrigatório desde 2026-08-20, como no modal de /app/consultas: alvo sem nome
                     reaparece como "Sem razão social" na lista do lote, no PDF e no e-mail de
                     alerta. `ConsultaController::resolverAlvo` recusa do lado do servidor. --}}
                <input type="text" id="input-nome-busca" required placeholder="Nome ou razão social"
                       class="w-full text-base border border-gray-300 rounded py-2.5 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">

                {{-- LGPD: cadastrar PESSOA FÍSICA é criar registro de dado pessoal, e a base legal
                     do sistema (art. 11, II, d) depende de uma finalidade declarada por quem
                     cadastra. Só aparece para CPF. --}}
                <div id="bloco-finalidade-busca" class="hidden">
                    <textarea id="input-finalidade-busca" rows="2"
                              placeholder="Finalidade do cadastro (ex.: cliente do processo nº ...)"
                              class="w-full text-base border border-gray-300 rounded py-2.5 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400"></textarea>
                    <p class="text-[11px] text-gray-500 mt-1 leading-relaxed">
                        Cadastro de pessoa física exige finalidade declarada (LGPD, art. 11, II, d
                        — exercício regular de direitos). Fica registrado na trilha de auditoria.
                    </p>
                </div>
            </div>
        </div>

        <div>
            <div class="flex items-baseline justify-between gap-2 mb-2">
                <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide">
                    Onde procurar
                </span>
                <span class="text-[11px] text-gray-400">Preço por tribunal</span>
            </div>

            {{-- Cada tribunal é uma LINHA inteira clicável (`<label>`), com no mínimo 44px de
                 altura e o preço alinhado à direita em `tabular-nums`. Antes era checkbox nativo
                 de 13px com o preço no meio da frase: no celular só acertava o quadradinho quem
                 mirava, e não dava para comparar os valores em coluna.
                 Espaçamento por `mt-1.5` no item, e não por `space-y-*` no container. --}}
            <div>
                @foreach($fontesBusca as $f)
                    <label class="odf-fonte flex items-center gap-3 px-3 py-3 cursor-pointer {{ $loop->first ? '' : 'mt-1.5' }}"
                           data-fonte-linha="{{ $f['chave'] }}"
                           data-tipos-pessoa="{{ implode(',', $f['tipos_pessoa']) }}">
                        {{-- Todas marcadas por padrão: quem busca uma parte quer o acervo dela,
                             e cada tribunal é uma base independente — deixar só o primeiro
                             marcado entregava uma relação parcial que PARECE completa. O custo
                             total fica somado no rodapé do modal, e desmarcar é um clique. --}}
                        <input type="checkbox" class="shrink-0 cursor-pointer"
                               data-fonte-busca="{{ $f['chave'] }}"
                               data-preco="{{ $f['preco'] }}" checked>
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

            <p class="text-[11px] text-gray-500 mt-2 leading-relaxed">
                Cada item é uma consulta separada ao tribunal, cobrada uma vez. Ainda não
                atendemos todos &mdash;
                <button type="button" onclick="coberturaModal('modal-cobertura-processos', true)"
                        class="text-gray-600 hover:text-gray-900 underline">ver a cobertura</button>.
            </p>
        </div>
    </div>

    <x-slot:rodape>
        {{-- Zona de compromisso: o que se paga AGORA (a busca) fica separado do que se paga
             DEPOIS (o monitoramento), porque são decisões diferentes e em momentos diferentes.
             Misturar as duas faria o usuário achar que buscar já assina. --}}
        <div class="flex items-baseline justify-between gap-3">
            <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide">Custo da busca</span>
            <strong class="text-base font-bold tabular-nums" id="custo-busca" style="color: var(--ui-action)">R$ 0,00</strong>
        </div>
        <p class="text-[11px] text-gray-500 mt-1 leading-relaxed">
            Esta busca é
            <strong class="text-gray-700">abatida do primeiro processo que você monitorar</strong>
            desta parte. Monitorar é decisão sua depois, a
            R$ {{ number_format($precoVarredura, 2, ',', '.') }} por verificação.
        </p>

        <div class="flex items-center gap-2 mt-3">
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
        Verificamos os processos monitorados todo dia e avisamos quando houver movimentação.<span class="hidden sm:inline">
        Só processo em monitoramento gera verificação.</span>
    </x-slot:resumo>

    <x-slot:limite>
        <p>
            <strong>Cobertura em expansão.</strong> Tribunal fora da lista é avisado no cadastro —
            você nunca paga por um processo que não conseguimos acompanhar. Peça o seu: priorizamos
            pelos pedidos que recebemos.
        </p>
        <p>
            <strong>Processo em segredo de justiça</strong> não aparece na consulta pública e não
            pode ser monitorado. Serviço auxiliar: não substitui o Diário de Justiça nem o sistema
            do tribunal.
        </p>
    </x-slot:limite>
</x-modal-cobertura>
