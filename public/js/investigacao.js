/**
 * Canvas de investigação — a rede de um CPF/CNPJ, arrastável.
 *
 * Dois consumidores no mesmo arquivo (a lista e o quadro): o SPA deriva UM nome de função do slug
 * `/app/investigacao`, e as duas telas moram sob ele. `initInvestigacao` olha o DOM e liga o que
 * estiver presente.
 *
 * ## O que faz o quadro parecer fluido
 *
 * 1. **Um único `transform`.** As arestas (SVG) e os nós (DOM) vivem dentro do MESMO `.inv-world`
 *    transformado. Pan e zoom no mesmo nível mexem só na matriz; trocar o detalhe atualiza as
 *    âncoras das arestas sem reorganizar os nós.
 * 2. **Zoom ancorado no cursor.** `pos' = cursor - (cursor - pos) * (z'/z)`. Sem isso o conteúdo
 *    foge do ponteiro e a navegação vira caça ao nó.
 * 3. **Arrastar não redesenha o mundo.** Só o `transform` do card movido e o `d` das arestas dele.
 *
 * ## O que ele NÃO faz
 *
 * 🔴 **Não cria um segundo caminho de cobrança.** A lupa abre, num único drawer, a expansão
 * societária e as demais fontes aplicáveis ao nó. Qualquer fonte paga continua passando pelo
 * endpoint canônico do painel à la carte, com preço visível, saldo, safeguard e estorno.
 *
 * Spec: docs/produtos/investigacao/README.md
 */
(function () {
    'use strict';

    // v13: as folhas repetidas passaram a nascer dentro de uma pasta (`Telefones · 10`). As
    // coordenadas salvas apontam para cards que agora moram dentro de um nó que ainda não existia,
    // então o quadro reabria com um punhado de posições órfãs e a rede espremida num canto. Trocar
    // a versão descarta a coordenada da anatomia anterior — comportamento de sempre da troca, e o
    // mesmo motivo do v10: coordenada é apresentação, não preferência eterna. Nó manual preserva a
    // posição; quem arrastou um card perde o `fixado`.
    var LAYOUT_VERSION = 13;
    var LARGURA_NO = 280;
    var ALTURA_PADRAO = 138;
    // O corredor horizontal precisa comportar vínculos como “Sócio-Administrador”; com os 80 px
    // anteriores, o texto inevitavelmente entrava sob os cards. A folga vertical também reserva
    // uma faixa legível para ligações entre nós que acabam na mesma coluna.
    var COLUNA = 480;
    // Reserva a faixa da lupa, dos três pontos e do retorno “nenhuma empresa nova”. Essas peças
    // são sobrepostas e não entram no offsetHeight do card: a barra de ações nasce em
    // `top: calc(100% + 9px)` e mede 32 px, e o kicker de origem do card de baixo come outros
    // 19 px acima dele. 60 px é o piso real; o resto era respiro que multiplicava por 25 gaps.
    var LINHA = 72;
    // Dentro do deck de consultas os cards são todos do MESMO dono, e o deck é lido como bloco.
    // Apertar aqui é o que permite pendurar sete certidões sob uma empresa sem empurrar os
    // irmãos dela para fora da tela.
    var LINHA_DECK = 64;
    // O card de resultado é recuado sob o hub para ler como sub-lista do dono, e não como mais
    // um irmão na coluna dele. Dois recuos ainda cabem na folga da coluna (32*2 + 280 < 480).
    var RECUO_DECK = 32;
    // A linha do deck desce por uma espinha vertical no meio do recuo e entra no card pela
    // esquerda, como galho de árvore de arquivos. Reta ligando hub e card atravessava por trás
    // dos cards do meio — quatro das sete linhas sobre card da investigação 8 eram deste tipo.
    var ESPINHA_DECK = RECUO_DECK / 2;
    // Corredor livre entre duas colunas: (COLUNA - LARGURA_NO) / 2. É por ele que desce a
    // espinha que liga dois cards da MESMA coluna sem atravessar quem está entre eles.
    var CORREDOR = (COLUNA - LARGURA_NO) / 2;
    // Afastamento entre duas espinhas do mesmo corredor. O vão útil vai do transbordo do deck
    // (64 px) até a coluna seguinte (200 px): 14 px por faixa cabe quatro vezes com folga.
    var PASSO_ESPINHA = 14;
    // Raio do arredondamento nos vértices da espinha — a linha entre colunas é reta e não tem
    // vértice nenhum, então isto só existe para as duas figuras de pilha (deck e espinha).
    var RAIO_CANTO = 14;
    // Altura da pílula do rótulo (o `rect` do badge mede 20). Entra na conta de quanto trecho ela
    // precisa quando o pedaço em que se apoia é vertical.
    var ALTURA_BADGE = 20;
    // Respiro entre a borda do card e a pílula do rótulo. Perto o bastante para o olho ler as duas
    // como a mesma coisa, longe o bastante para a pílula não parecer parte do card.
    var FOLGA_ROTULO = 10;
    // Um fan-out costuma devolver muitos irmãos (18 imóveis na Investigação 4, 17 empresas na 5).
    // Empilhar todos na mesma coluna faz o quadro crescer por milhares de pixels: o nível pode
    // ganhar subcolunas balanceadas, que preservam cada fato e trocam altura por largura — o eixo
    // natural de navegação do canvas.
    //
    // 🔴 Desde a rede reta (2026-08-26) essa troca tem VETO: subcoluna só é aceita se não puser
    // linha por trás de card. Ver `travessiasDe` no arranjo — com a linha reta, quem está na
    // subcoluna 1 só é alcançado ATRAVESSANDO a subcoluna 0.
    //
    // 🔴 O teto por FAMÍLIA que existia aqui (6 irmãos) não resolvia, porque ele mede a maior
    // família e o que cansa a tela é a SOMA do nível. Na investigação 8 as 13 folhas de contato
    // vinham repartidas em famílias de 2 a 4 — nenhuma perto de 6 — e ainda assim o nível media
    // 2.900 px: o quadro inteiro só cabia a 25 % de zoom, que é onde o texto do card deixa de
    // existir. A proporção abaixo é o alvo de FORMATO do quadro (largura ÷ altura, uma tela
    // deitada); o arranjo abre subcolunas enquanto for a altura que decide o zoom do “ajustar à
    // tela”, e para quando a largura assume.
    var PROPORCAO_ALVO = 1.6;
    var MAX_FAIXAS_POR_NIVEL = 6;
    // 🔴 O piso é 0,10, não 0,25.
    //
    // Enquanto o arranjo trocava altura por subcolunas, quadro nenhum passava de ~2.300 px e
    // 0,25 nunca era alcançado. Com o veto da subcoluna (§17.7 do README) um leque grande vira
    // uma tira alta — 8.411 px no quadro do Banco do Brasil —, e o "enquadrar" batia no piso e
    // devolvia um recorte CENTRADO em vez do quadro inteiro: o gesto que existe para dizer "onde
    // eu estou" passou a mentir justamente onde a pergunta aparece. Aqui o piso é o do CONTEÚDO,
    // não do texto: a 0,10 o card é uma marca de 28 px e ninguém lê nada — é o mapa, e é para
    // isso que se pede enquadrar. `Investigacao::viewport()` guarda o mesmo piso, senão recarregar
    // desfaz o enquadramento.
    var ZOOM_MIN = 0.1;
    var ZOOM_MAX = 2.5;
    // 0,1% por pixel deixava mouse/trackpad de desktop com sensação de atraso. Com 0,25%, uma
    // roda comum (~100 px) muda cerca de 22%, sem dar saltos porque o delta é limitado abaixo.
    var ZOOM_WHEEL_INTENSIDADE = 0.0025;

    var ICONES = {
        buscar: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><circle cx="11" cy="11" r="7" stroke-width="2"/><path d="m20 20-3.5-3.5" stroke-width="2" stroke-linecap="round"/></svg>',
        detalhes: '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.7"/><circle cx="12" cy="12" r="1.7"/><circle cx="19" cy="12" r="1.7"/></svg>',
        pessoa: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><circle cx="12" cy="8" r="3.2" stroke-width="1.8"/><path d="M5.5 20c.4-4 2.6-6 6.5-6s6.1 2 6.5 6" stroke-width="1.8" stroke-linecap="round"/></svg>',
        empresa: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="M5 21V7l7-4v18M12 9h7v12M3 21h18M8 9h1m-1 4h1m-1 4h1m7-4h1m-1 4h1" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        bem: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="m3 11 9-7 9 7M5.5 9.5V21h13V9.5M9 21v-6h6v6" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        nota: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3Z" stroke-width="1.7" stroke-linejoin="round"/><path d="M9 8h6M9 12h6" stroke-width="1.7" stroke-linecap="round"/></svg>',
        imagem: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2" stroke-width="1.8"/><circle cx="9" cy="10" r="2" stroke-width="1.8"/><path d="m5 18 4.5-4 3.2 2.7 2.8-2.5L19 18" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        telefone: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="M7.4 3.5 10 8l-2.2 2a15.7 15.7 0 0 0 6.2 6.2l2-2.2 4.5 2.6v2.2a2 2 0 0 1-2.1 2C10.1 20.3 3.7 13.9 3.2 5.6a2 2 0 0 1 2-2.1h2.2Z" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        email: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2" stroke-width="1.8"/><path d="m4.5 7 7.5 5 7.5-5" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        localizacao: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z" stroke-width="1.8" stroke-linejoin="round"/><circle cx="12" cy="10" r="2.5" stroke-width="1.8"/></svg>',
        ligar: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><circle cx="6" cy="12" r="3" stroke-width="1.8"/><circle cx="18" cy="12" r="3" stroke-width="1.8"/><path d="M9 12h6" stroke-width="1.8" stroke-linecap="round"/></svg>',
        consulta: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="M6 3h8l4 4v14H6Z" stroke-width="1.7" stroke-linejoin="round"/><path d="M14 3v4h4" stroke-width="1.7" stroke-linejoin="round"/><path d="m9.5 13 2 2 3.5-4" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        // Casa e carro são as duas classes de bem que o quadro desenha lado a lado. Com o mesmo
        // ícone de telhado nos dois, a única diferença entre um card de imóvel e um de veículo
        // era ler o texto — e num quadro de trinta nós ninguém lê, reconhece.
        veiculo: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="M4 16.5h16v-3.3a2 2 0 0 0-1.5-1.94l-1.3-.33-1.5-3.2A2 2 0 0 0 13.9 6h-3.8a2 2 0 0 0-1.8 1.13l-1.5 3.4-1.3.33A2 2 0 0 0 4 12.8Z" stroke-width="1.6" stroke-linejoin="round"/><path d="M6 16.5v1.6a1 1 0 0 0 1 1h1a1 1 0 0 0 1-1v-1.6m6 0v1.6a1 1 0 0 0 1 1h1a1 1 0 0 0 1-1v-1.6" stroke-width="1.6" stroke-linecap="round"/><path d="M7.2 10.9h9.6" stroke-width="1.3" stroke-linecap="round"/><circle cx="7.6" cy="14" r=".9" fill="currentColor" stroke="none"/><circle cx="16.4" cy="14" r=".9" fill="currentColor" stroke="none"/></svg>',
    };

    /** Um AbortController por inicialização: navegação SPA religa a tela, e listener de window
     *  sobrevive à troca do #app. Sem isto, cada visita empilha um teclado e um resize a mais. */
    var escopoAtual = null;

    function csrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function esc(valor) {
        return String(valor === null || valor === undefined ? '' : valor)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function usaCota(item) {
        return item && item.cota && !item.cota.cheia;
    }

    function precoPlanoTexto(item) {
        item = item || {};
        if (item.cota && item.cota.rotulo) { return item.cota.rotulo; }
        var preco = Number(item.preco || 0);

        if (preco <= 0) { return 'Incluso'; }

        return (item.preco_a_partir_de ? 'a partir de ' : '')
            + preco.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    }

    function cotaGratuitaHtml(item) {
        var cap = item.cap_gratuito;
        if (!cap) { return ''; }
        var esgotada = cap.restantes <= 0;
        return '<span class="inv-cota-gratuita" style="display:inline-flex;align-items:center;font-size:14px;line-height:1.5;'
            + 'font-weight:600;padding:3px 9px;border-radius:999px;background-color:'
            + (esgotada ? '#fffbeb;color:#92400e;border:1px solid #fde68a' : '#eff6ff;color:#1e40af;border:1px solid #bfdbfe') + '"'
            + ' title="' + esc(cap.restantes) + ' consultas restantes. Cota compartilhada entre consultas gratuitas até o primeiro depósito confirmado.">'
            + esc(cap.usados) + ' de ' + esc(cap.limite) + ' usadas'
            + (esgotada ? ' · limite atingido' : '') + '</span>';
    }

    // Os botões usam o índice original para consultar a fonte certa após a ordenação visual.
    function ordenarOfertas(ofertas, habilitada = oferta => oferta.disponivel) {
        return ofertas.map((oferta, indice) => ({ oferta, indice, disponivel: !!habilitada(oferta) }))
            .sort((a, b) => Number(b.disponivel) - Number(a.disponivel));
    }

    function precoPlanoHtml(item) {
        item = item || {};
        if (item.cota && item.cota.rotulo) {
            return window.seloCotaHtml(item.cota);
        }
        var preco = Number(item.preco || 0);
        var cheio = Number(item.preco_cheio === undefined ? preco : item.preco_cheio);
        var original = cheio > preco
            ? '<span class="inv-preco-original">'
                + esc(cheio.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }))
                + '</span>'
            : '';
        var efetivo = preco <= 0
            ? '<strong class="inv-preco-efetivo is-incluso">Incluso</strong>'
            : '<strong class="inv-preco-efetivo">' + esc(precoPlanoTexto(item)) + '</strong>';

        return '<span class="inv-preco-plano">' + original + efetivo + '</span>';
    }

    function limitar(valor, min, max) {
        return Math.min(max, Math.max(min, valor));
    }

    function digitos(valor) {
        return String(valor || '').replace(/\D/g, '');
    }

    /** Máscara progressiva `000.000.000-00`, aplicada a cada tecla do campo de CPF. */
    function formatarCpfParcial(valor) {
        return digitos(valor).slice(0, 11)
            .replace(/^(\d{3})(\d)/, '$1.$2')
            .replace(/^(\d{3})\.(\d{3})(\d)/, '$1.$2.$3')
            .replace(/^(\d{3})\.(\d{3})\.(\d{3})(\d)/, '$1.$2.$3-$4');
    }

    /** A máscara que a Receita publicaria para este CPF: `168.233.629-87` → `***233629**`. */
    function mascaraDeCpf(valor) {
        var d = digitos(valor);

        return d.length === 11 ? '***' + d.slice(3, 9) + '**' : null;
    }

    /** Dígitos verificadores mod-11 — o MESMO cálculo do `App\Support\Cpf` que o servidor aplica. */
    function cpfValido(valor) {
        var d = digitos(valor);

        if (d.length !== 11 || /^(\d)\1{10}$/.test(d)) { return false; }

        function dv(numeros) {
            var peso = numeros.length + 1;
            var soma = 0;
            for (var i = 0; i < numeros.length; i++) { soma += parseInt(numeros[i], 10) * (peso - i); }
            var resto = soma % 11;

            return resto < 2 ? 0 : 11 - resto;
        }

        var d1 = dv(d.slice(0, 9));

        return d1 === parseInt(d[9], 10) && dv(d.slice(0, 9) + d1) === parseInt(d[10], 10);
    }

    /**
     * O diagnóstico do CPF digitado, ANTES de gastar um POST.
     *
     * O servidor devolvia um `CPF inválido.` seco para dois defeitos diferentes — número
     * impossível e número de outra pessoa — e quem digitou o CPF certo com um dígito trocado lia
     * aquilo como bug da tela. Aqui cada caso tem nome, e o dígito verificador é conferido no
     * navegador: a máscara da Receita pode bater com um número que não existe.
     *
     * @return {{estado: string, mensagem: string}} estado: vazio · incompleto · dv · mascara · ok
     */
    function conferirCpf(valor, mascara) {
        var d = digitos(valor);

        if (d.length === 0) {
            return { estado: 'vazio', mensagem: '' };
        }

        if (d.length < 11) {
            return { estado: 'incompleto', mensagem: 'Faltam ' + (11 - d.length) + ' dígito(s).' };
        }

        if (!cpfValido(d)) {
            return {
                estado: 'dv',
                mensagem: 'Este número não é um CPF válido: os dois dígitos verificadores não '
                    + 'fecham. Confira o final, é onde quase sempre está a troca.',
            };
        }

        if (mascara && mascaraDeCpf(d) !== mascara) {
            return {
                estado: 'mascara',
                mensagem: 'CPF válido, mas os dígitos do meio dão ' + mascaraDeCpf(d)
                    + ' e a Receita publica ' + mascara + ' para esta pessoa. É outro CPF.',
            };
        }

        return { estado: 'ok', mensagem: 'Confere com a máscara ' + (mascara || '') + '.' };
    }

    /**
     * Mínimo da finalidade LGPD, espelhando `advocacia.sensivel.finalidade_min` (10).
     *
     * Vive aqui porque DOIS painéis a pedem — a fonte sensível e a busca de CPF por nome — e o
     * número estava escrito à mão só num deles: o outro mandava o POST e deixava o 422 explicar,
     * o que só funciona quando a tela sabe LER o 422 (ver `mensagemDeErro`).
     */
    var FINALIDADE_MIN = 10;

    /**
     * A mensagem que o servidor mandou, na forma que ELE escolheu mandar.
     *
     * São dois envelopes: os nossos `response()->json(['error' => …])` e o do Laravel, que um
     * `$request->validate()` recusado devolve como `{message, errors:{campo:[…]}}`. Ler só `error`
     * — o que `postJson` e `getJson` faziam — descartava toda mensagem de validação e mostrava
     * "Não foi possível concluir a operação." no lugar de "a finalidade precisa de pelo menos 10
     * caracteres". O usuário ficava sem saber o que corrigir, e o texto certo já existia no
     * controller.
     */
    function mensagemDeErro(dados, padrao) {
        if (!dados) { return padrao; }

        var validacao = dados.errors ? Object.values(dados.errors)[0] : null;

        return (validacao && validacao[0]) || dados.error || dados.message || padrao;
    }

    async function postJson(url, corpo) {
        var resposta = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify(corpo || {}),
        });

        var dados = null;
        try { dados = await resposta.json(); } catch (e) { dados = null; }

        if (!resposta.ok || !dados || dados.success === false) {
            var falha = new Error(mensagemDeErro(dados, 'Não foi possível concluir a operação.'));
            // A recusa costuma dizer mais do que a frase: QUAL campo faltou, se exige finalidade,
            // se pede o cliente raiz. Jogar isso fora obrigava cada chamador a refazer o `fetch`
            // para saber o que a resposta já tinha dito.
            falha.campo = dados && dados.campo
                ? dados.campo
                : (dados && dados.errors ? Object.keys(dados.errors)[0] || null : null);
            falha.dados = dados || null;
            throw falha;
        }

        if (dados.oferta?.cota) window.atualizarSaldoCota?.(dados.oferta.cota);
        if (url.endsWith('/fontes/executar') || url.endsWith('/busca-nacional')) {
            document.dispatchEvent(new Event('consultas:iniciadas'));
        }
        return dados;
    }

    async function getJson(url) {
        var resposta = await fetch(url, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });

        var dados = null;
        try { dados = await resposta.json(); } catch (e) { dados = null; }

        if (!resposta.ok || !dados || dados.success === false) {
            throw new Error(mensagemDeErro(dados, 'Não foi possível carregar os dados.'));
        }

        return dados;
    }

    async function postForm(url, corpo) {
        var resposta = await fetch(url, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: corpo,
        });
        var dados = null;
        try { dados = await resposta.json(); } catch (e) { dados = null; }

        if (!resposta.ok || !dados || dados.success === false) {
            throw new Error(mensagemDeErro(dados, 'Não foi possível enviar a imagem.'));
        }

        return dados;
    }

    // ═════════════════════════════════════════════════════════════════════════
    // Tela 1 — lista de investigações
    // ═════════════════════════════════════════════════════════════════════════

    /**
     * O campo de abertura é um COMBOBOX sobre o acervo da conta, não uma caixa de texto surda.
     *
     * A versão anterior só aceitava o documento digitado de cor. Numa carteira com dezenas de
     * clientes, quem sabia o nome e não o CPF precisava sair da tela para copiar o número — e a
     * tela de investigação virava um formulário em vez de um ponto de partida.
     *
     * Três peças ligadas aqui:
     *   1. busca-viva (`/app/investigacao/busca`) — nome OU documento, com o acervo de cada alvo;
     *   2. prévia (`/app/investigacao/previa`) — a rede desenhada em miniatura ANTES de trocar de
     *      tela, para "Abrir canvas" deixar de ser um salto no escuro;
     *   3. filtro/ordenação da lista salva, tudo no cliente (o teto é 100 linhas).
     *
     * 🔴 Nenhuma das três consulta origem externa ou cobra. O servidor garante isso; o cliente não
     * tem endpoint pago à mão nesta tela.
     */
    function ligarLista(sinal) {
        var campo = document.getElementById('inv-documento');
        var campoNome = document.getElementById('inv-nome-mascarado');
        var nomeWrap = document.getElementById('inv-nome-mascarado-wrap');
        var botao = document.getElementById('inv-abrir');
        var erro = document.getElementById('inv-erro');

        if (!campo || !botao) {
            return;
        }

        var caixa = document.getElementById('inv-sugestoes');
        var limpar = document.getElementById('inv-limpar');
        var verTodos = document.getElementById('inv-todos');
        var painel = document.getElementById('inv-previa');
        var carregando = document.getElementById('inv-previa-carregando');
        // Identificação do alvo — o alvo virou Cliente na abertura, e cadastro precisa de nome.
        var ident = document.getElementById('inv-identificacao');
        var identNome = document.getElementById('inv-ident-nome');
        var identNascimento = document.getElementById('inv-ident-nascimento');
        var identFinalidade = document.getElementById('inv-ident-finalidade');
        // O bloco da finalidade tem gate PRÓPRIO (nome digitado), separado do `data-ident-so-pf`.
        var identFinalidadeBloco = document.querySelector('[data-ident-finalidade-bloco]');
        var botaoDescobrir = document.getElementById('inv-descobrir');
        // Começar só pelo nome — a porta para quem chega sem cadastro nenhum. A linha convida; a
        // escolha (pessoa/empresa + finalidade) vive no modal, para não crescer no fluxo.
        var porNome = document.getElementById('inv-por-nome');
        var modalNome = document.getElementById('modal-alvo-por-nome');
        var porNomeFinalidade = document.getElementById('inv-alvo-nome-finalidade');
        var candidatosNome = modalNome && modalNome.querySelector('[data-alvo-nome-candidatos]');
        var tipoPorNome = null;
        // Chave de idempotência da busca paga, UMA por abertura do modal. O servidor guarda o
        // resultado por 10 minutos sob ela: tentar de novo depois de um erro de rede devolve a
        // mesma lista sem cobrar segunda vez.
        var chaveBuscaNome = null;
        // Enquanto verdadeiro, o modal não fecha: há uma chamada paga no ar (ver `fecharModalNome`).
        var buscaEmVooNome = false;
        var precoBuscaNome = {
            cota: modalNome ? JSON.parse(modalNome.dataset.alvoNomeCota || 'null') : null,
            preco: modalNome ? Number(modalNome.getAttribute('data-alvo-nome-busca-preco') || 0) : 0,
            preco_cheio: modalNome ? Number(modalNome.getAttribute('data-alvo-nome-busca-preco-cheio') || 0) : 0,
            incluso_no_plano: !!(modalNome && modalNome.getAttribute('data-alvo-nome-busca-incluso')),
        };
        var buscaNomeAtiva = !!(modalNome && modalNome.getAttribute('data-alvo-nome-busca-ativa'));
        // Gate e preço de cada semente, vindos do servidor. Preço `0` é legítimo (fonte inclusa no
        // plano), então o default só cobre o caso de o atributo não existir.
        var sementes = (function () {
            try {
                return JSON.parse((modalNome && modalNome.getAttribute('data-alvo-sementes')) || '{}');
            } catch (e) {
                return {};
            }
        }());
        // A semente que o campo de abertura reconheceu — `{ tipo, valor }` — ou `null` quando o
        // que foi digitado é um nome.
        var sementeAtual = null;

        // ── Comece por ────────────────────────────────────────────────────
        //
        // A entrada escolhida no seletor (`[data-inv-porta]`, radiogroup) decide exemplo, teclado,
        // máscara e a ajuda do campo — no padrão de "Outras formas de consultar" em Consultas, sem
        // modal no meio. O FORMATO do que for digitado continua decidindo o caminho (§1.3): por
        // isso a seleção acompanha a digitação quando o formato é inequívoco (`ABC1D23` → Placa).
        var modo = 'documento';
        var statusEl = document.getElementById('inv-status');
        var lidoEl = document.getElementById('inv-lido');
        // Quantos alvos da carteira a busca achou para `termoAchados`; `null` = ainda não voltou.
        var achadosNaConta = null;
        var termoAchados = '';

        function precoDe(tipo) {
            return tipo === 'nome' ? precoBuscaNome : (sementes[tipo] || {});
        }

        /** "R$ 1,00" ou "incluso no plano" — o número que sai do saldo, nunca o da tabela. */
        function precoFrase(tipo) {
            var item = precoDe(tipo);

            return !item.cota && Number(item.preco || 0) <= 0 ? 'incluso no plano' : precoPlanoTexto(item);
        }

        /**
         * O custo dito por extenso no status: o preço que sai do saldo e, quando o plano dá
         * desconto, a tabela entre parênteses. É aqui que o preço riscado aparece — nas opções do
         * seletor ele ocupava espaço demais e quebrava a fileira em duas.
         */
        function custoFrase(tipo) {
            var item = precoDe(tipo);
            if (item.cota) { return precoPlanoTexto(item) + '. Você confirma antes de consultar.'; }
            var preco = Number(item.preco || 0);
            var cheio = Number(item.preco_cheio === undefined ? preco : item.preco_cheio);
            var tabela = cheio > preco
                ? ' (tabela ' + cheio.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }) + ')'
                : '';

            return preco <= 0
                ? 'Incluso no seu plano' + tabela + '; você confirma antes.'
                : 'Custa ' + precoPlanoTexto(item) + tabela + ', confirmado antes de cobrar.';
        }

        var MODOS = {
            documento: {
                exemplo: 'CPF, CNPJ ou nome na sua carteira',
                teclado: 'text',
                ajuda: function () { return 'Abre direto e sem custo. Também procura pelo nome entre seus clientes e investigados.'; },
                vazio: 'Digite um CPF, um CNPJ ou o nome de alguém da sua carteira.',
            },
            nome: {
                exemplo: 'Nome completo ou razão social',
                teclado: 'text',
                ajuda: function () {
                    return 'Para pessoa, descobrimos o CPF pelo nome (' + precoFrase('nome') + '); '
                        + 'para empresa, o CNPJ sai grátis da base da Receita. Você confirma antes.';
                },
                vazio: 'Digite nome e sobrenome, como no documento.',
            },
            mascara: {
                exemplo: '***123456**',
                teclado: 'text',
                ajuda: function () { return 'O CPF como a Receita publica no quadro de sócios. Pede o nome civil completo; os vínculos entram como indício.'; },
                vazio: 'Digite a máscara como a Receita publica: ***123456**.',
            },
            telefone: {
                exemplo: '(67) 99999-9999',
                teclado: 'tel',
                ajuda: function () {
                    return 'Descobre o titular da linha (' + precoFrase('telefone') + ', confirmado antes). '
                        + 'Número portado ou reaproveitado pode apontar outra pessoa.';
                },
                vazio: 'Digite o telefone com DDD.',
            },
            placa: {
                exemplo: 'ABC1D23',
                teclado: 'text',
                ajuda: function () { return 'Descobre o dono e grava o veículo como bem dele (' + precoFrase('placa') + ', confirmado antes).'; },
                vazio: 'Digite a placa, como ABC1D23.',
            },
            email: {
                exemplo: 'nome@provedor.com.br',
                teclado: 'email',
                ajuda: function () { return 'Mostra quem a base liga ao e-mail (' + precoFrase('email') + '). Indício fraco: você escolhe entre os resultados.'; },
                vazio: 'Digite o e-mail completo.',
            },
        };

        /** Porta trancada = semente com a origem fora do ar. Documento, máscara e nome nunca trancam. */
        function portaTrancada(tipo) {
            return ehTipoSemente(tipo) && !sementeDisponivel(tipo);
        }

        /**
         * Marca a opção no seletor e ajusta o campo. `porDigitacao` vem do formato reconhecido:
         * aí só a seleção acompanha, sem mexer no que a pessoa está escrevendo.
         */
        function selecionarModo(novo, porDigitacao) {
            if (!MODOS[novo]) { return; }
            modo = novo;

            document.querySelectorAll('[data-inv-porta]').forEach(function (b) {
                var marcada = b.getAttribute('data-inv-porta') === novo;
                b.setAttribute('aria-checked', marcada ? 'true' : 'false');
                b.setAttribute('tabindex', marcada ? '0' : '-1');
            });

            campo.setAttribute('placeholder', MODOS[novo].exemplo);
            campo.setAttribute('inputmode', MODOS[novo].teclado);
            // Placa e e-mail não querem a primeira letra maiúscula do teclado do celular.
            campo.setAttribute('autocapitalize', novo === 'nome' ? 'words' : 'off');

            if (!porDigitacao) { atualizarStatus(); }
        }

        /** O que o formato do texto diz que ele é — a mesma régua do botão "Abrir". */
        function tipoDetectado(valor) {
            if (!valor) { return null; }
            if (ehMascara()) { return 'mascara'; }

            var semente = detectarSemente(valor);
            if (semente) { return semente.tipo; }

            var qtd = digitos(valor).length;
            if (pareceDocumento(valor) && (qtd === 11 || qtd === 14)) { return 'documento'; }
            if (podeAbrirPorNome(valor)) { return 'nome'; }

            return null;
        }

        function formatarTelefone(valor) {
            var d = digitos(valor);
            if (d.length > 11 && d.indexOf('55') === 0) { d = d.slice(2); }
            d = d.slice(0, 11);

            if (d.length === 0) { return ''; }
            if (d.length <= 2) { return '(' + d; }
            if (d.length <= 6) { return '(' + d.slice(0, 2) + ') ' + d.slice(2); }
            if (d.length <= 10) { return '(' + d.slice(0, 2) + ') ' + d.slice(2, 6) + '-' + d.slice(6); }

            return '(' + d.slice(0, 2) + ') ' + d.slice(2, 7) + '-' + d.slice(7);
        }

        /**
         * Máscara do modo, só quando o texto cabe nela. Telefone colado com letras, ou um e-mail
         * no modo placa, passa intacto: o formato reconhecido troca a seleção logo depois.
         */
        function formatarPeloModo(valor) {
            if (modo === 'telefone' && /^[\d\s()+\-]*$/.test(valor)) {
                return formatarTelefone(valor);
            }

            if (modo === 'placa' && /^[A-Za-z0-9\-]*$/.test(valor)) {
                return valor.toUpperCase().slice(0, 8);
            }

            if ((modo === 'documento' || modo === 'mascara') && pareceDocumento(valor) && valor.indexOf('*') === -1) {
                return formatarDocumento(valor);
            }

            return valor;
        }

        /** Texto do botão para o caminho em jogo: o preço vai escrito quando o clique leva a cobrar. */
        function rotuloBotaoAbrir(tipo) {
            if (ehTipoSemente(tipo) && sementeDisponivel(tipo)) {
                var verbo = { telefone: 'Descobrir titular', placa: 'Descobrir dono', email: 'Buscar pelo e-mail' }[tipo];
                var preco = precoDe(tipo);

                return verbo + ' · ' + (usaCota(preco) ? 'Usar cota' : precoPlanoTexto(preco));
            }

            if (tipo === 'nome') { return 'Buscar pelo nome'; }

            return 'Abrir investigação';
        }

        /**
         * Linha de status + selo "lido como" + texto do botão — o que vai acontecer com o que foi
         * digitado e quanto custa, antes de qualquer clique.
         */
        function atualizarStatus() {
            if (!statusEl) { return; }

            var valor = String(campo.value || '').trim();
            var tipo = tipoDetectado(valor);
            var semente = detectarSemente(valor);
            var tom = 'neutro';
            var texto = MODOS[modo].ajuda();
            var lido = '';

            if (!valor) {
                tom = portaTrancada(modo) ? 'alerta' : 'neutro';
            } else if (tipo === 'documento') {
                lido = digitos(valor).length === 11 ? 'CPF' : 'CNPJ';
                tom = 'ok';
                texto = lido + ' completo. Abrir não cobra: a prévia da rede aparece logo abaixo.';
            } else if (tipo === 'mascara') {
                lido = 'CPF mascarado';
                tom = 'info';
                texto = 'Máscara da Receita. Informe o nome civil completo ao lado: os vínculos entram como indício e a máscara nunca vira participante.';
            } else if (semente) {
                lido = { placa: 'Placa', telefone: 'Telefone', email: 'E-mail' }[semente.tipo];

                if (!sementeDisponivel(semente.tipo)) {
                    tom = 'alerta';
                    texto = 'A busca por ' + lido.toLowerCase() + ' está fora do ar agora. O quadro abre do mesmo jeito, e a busca fica lá dentro.';
                } else {
                    tom = 'pago';
                    texto = {
                        placa: 'Placa ' + sementeFormatada(semente) + '. Descobre o dono e grava o veículo como bem dele. ',
                        telefone: 'Telefone ' + sementeFormatada(semente) + '. Descobre o titular da linha. ',
                        email: 'E-mail reconhecido. Mostra quem a base liga a ele, como indício fraco. ',
                    }[semente.tipo] + custoFrase(semente.tipo);
                }
            } else if (tipo === 'nome') {
                lido = 'Nome';
                var achados = termoAchados === valor ? achadosNaConta : null;

                if (achados === null) {
                    texto = 'Procurando na sua carteira…';
                } else if (achados > 0) {
                    tom = 'ok';
                    texto = (achados === 1 ? 'Encontramos 1 alvo' : 'Encontramos ' + achados + ' alvos')
                        + ' com esse nome na sua carteira. Escolha na lista para abrir sem custo.';
                } else {
                    tom = 'pago';
                    texto = 'Ninguém com esse nome na sua carteira. Para pessoa, descobrimos o CPF pelo nome ('
                        + precoFrase('nome') + '); para empresa, o CNPJ sai grátis da base da Receita. Você confirma antes.';
                }
            } else if (pareceDocumento(valor)) {
                texto = modo === 'telefone'
                    ? 'Continue digitando: DDD + número.'
                    : 'Continue digitando: CPF tem 11 dígitos, CNPJ tem 14.';
            } else if (ehTipoSemente(modo) && PORTAS_MODAL[modo]) {
                texto = PORTAS_MODAL[modo].dica;
            } else if (modo === 'documento' || modo === 'nome') {
                texto = 'Digite nome e sobrenome para procurar, ou um CPF/CNPJ.';
            }

            statusEl.textContent = texto;
            statusEl.setAttribute('data-tom', tom);

            if (lidoEl) {
                lidoEl.textContent = lido ? 'Lido como ' + lido.toLowerCase().replace('cpf', 'CPF').replace('cnpj', 'CNPJ') : '';
                lidoEl.hidden = !lido;
                campo.classList.toggle('tem-lido', !!lido);
            }

            if (!botao.disabled) {
                // Formato ainda incompleto fala pela entrada escolhida: `ABC1` na Placa já é
                // "Descobrir dono", e o botão não pisca de volta para "Abrir investigação".
                botao.textContent = rotuloBotaoAbrir(tipo || modo);
            }
        }

        var sugestoes = [];
        var ativo = -1;
        var timerBusca = null;
        var timerPrevia = null;
        var buscaEmVoo = null;
        var previaEmVoo = null;
        var previaDe = '';
        var previaAtual = null;

        function mostrarErro(mensagem) {
            if (!erro) { return; }
            erro.textContent = mensagem || '';
            erro.hidden = !mensagem;
        }

        function ehMascara() {
            return String(campo.value || '').indexOf('*') !== -1;
        }

        /** Só dígitos + o `*` da máscara: é o que separa "documento" de "nome" na mesma caixa. */
        function pareceDocumento(valor) {
            return /^[\d.\-/*\s]+$/.test(String(valor || '').trim()) && /[\d*]/.test(valor);
        }

        function formatarDocumento(digitosBrutos) {
            var d = digitos(digitosBrutos);
            if (d.length <= 11) {
                return d.replace(/^(\d{3})(\d)/, '$1.$2')
                    .replace(/^(\d{3})\.(\d{3})(\d)/, '$1.$2.$3')
                    .replace(/^(\d{3})\.(\d{3})\.(\d{3})(\d)/, '$1.$2.$3-$4');
            }
            return d.slice(0, 14)
                .replace(/^(\d{2})(\d)/, '$1.$2')
                .replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3')
                .replace(/^(\d{2})\.(\d{3})\.(\d{3})(\d)/, '$1.$2.$3/$4')
                .replace(/^(\d{2})\.(\d{3})\.(\d{3})\/(\d{4})(\d)/, '$1.$2.$3/$4-$5');
        }

        function atualizarTipoEntrada() {
            var mascarado = ehMascara();
            if (nomeWrap) { nomeWrap.hidden = !mascarado; }
            if (limpar) { limpar.hidden = String(campo.value || '') === ''; }
            // A regra da máscara é exceção: fica escondida até alguém digitar uma. Impressa sempre,
            // ela ocupava três linhas de aviso acima da porta principal.
            var ajudaMascara = document.getElementById('inv-ajuda-mascara');
            if (ajudaMascara) { ajudaMascara.hidden = !mascarado; }
            marcarPortaAtiva();
        }

        /**
         * Acende a porta que o campo reconheceu. É a confirmação, ANTES de qualquer clique, de
         * que `ABC1D23` foi lido como placa e não como nome — o mesmo papel do card do modal,
         * só que enquanto a pessoa ainda digita.
         */
        function marcarPortaAtiva() {
            var tipo = tipoDetectado(String(campo.value || '').trim());

            // Nome cabe na entrada padrão (ela procura na carteira); fora dela e de "Nome", um
            // nome digitado volta para a padrão, que é onde a carteira responde. Formato ainda
            // incompleto não mexe na seleção: `(67` é o começo de um telefone.
            if (tipo === 'nome') {
                tipo = modo === 'nome' ? 'nome' : 'documento';
            }

            if (tipo && tipo !== modo) {
                selecionarModo(tipo, true);

                // `abc1d23` digitado na entrada padrão vira `ABC1D23` no instante em que é lido
                // como placa, sem esperar a próxima tecla.
                var valor = String(campo.value || '');
                var formatado = formatarPeloModo(valor);
                if (formatado !== valor && campo.selectionStart === valor.length) { campo.value = formatado; }
            }

            atualizarStatus();
        }

        // ── Identificação do alvo ─────────────────────────────────────────
        //
        // O bloco existe porque abrir o quadro passou a GUARDAR o alvo como Cliente, e cadastro
        // precisa de nome. Ele só aparece quando a pergunta é real: documento fechado, quadro
        // ainda inexistente, e ninguém na conta sabendo de quem o documento é. Alvo já cadastrado
        // traz o nome do acervo e CNPJ tem a razão social publicada de graça — perguntar o que já
        // se sabe é atrito puro, e atrito na porta de entrada é onde o usuário desiste.
        //
        // 🔴 Esconder o bloco NÃO é a validação. Quem recusa é o servidor (`criar()` devolve 422
        // com o campo), e é ele que a tela obedece: o cliente só decide o que MOSTRAR.

        function marcarErroCampo(alvo) {
            [identNome, identFinalidade].forEach(function (el) {
                if (el) { el.classList.remove('invl-campo-erro'); }
            });

            if (!alvo) { return; }
            alvo.classList.add('invl-campo-erro');
            alvo.focus();
        }

        /**
         * Oferece abrir a diligência SÓ pelo nome.
         *
         * Só aparece quando as três coisas valem: o texto não é documento, tem pelo menos duas
         * palavras (uma só devolve meio país na origem e queima a chamada paga) e a conta não tem
         * ninguém com esse nome. A última condição é a que evita vender uma descoberta de CPF para
         * quem já tem o CPF guardado.
         *
         * 🔴 Isto NÃO abre o modal. A linha é convite; quem abre é o clique. Modal que aparece
         * enquanto a pessoa digita interrompe alguém que ainda não pediu nada.
         */
        /**
         * Régua ÚNICA do "dá para abrir só com este nome".
         *
         * A linha inline e o botão "Abrir canvas" precisam concordar: com duas respostas
         * diferentes, o usuário lê "abra só com o nome" logo abaixo de um erro dizendo que só
         * documento serve.
         */
        function podeAbrirPorNome(texto) {
            var valor = String(texto || '').trim();

            return valor.length >= 5
                && valor.split(/\s+/).filter(Boolean).length >= 2
                && !pareceDocumento(valor);
        }

        /**
         * O que foi digitado é um E-MAIL, um TELEFONE ou uma PLACA?
         *
         * 🔴 **Onze dígitos sem pontuação nenhuma continuam sendo CPF, sempre.** Celular e CPF têm
         * o mesmo comprimento, e é o CPF que o campo existe para receber: ler `11144477735` como
         * telefone abriria uma diligência de linha telefônica para quem colou um documento. Por
         * isso o telefone de 11 dígitos só é reconhecido quando vem com separador — `(67) 99999-9999`,
         * `67 99999-9999`, `+55 67 …` —, que é como gente escreve telefone e ninguém escreve CPF.
         * Dez dígitos (fixo) não colidem com documento nenhum e passam soltos. E **ponto ou barra
         * em qualquer posição derrubam o palpite de telefone**: `669.996.722-08` traz separador e
         * onze dígitos, mas a pontuação é de documento, não de linha telefônica.
         *
         * O espelho servidor destas três regras é `ComandoSkynet::normalizar()`, e é ele que manda:
         * aqui a conferência existe só para não gastar uma ida à rede antes do 422.
         */
        function detectarSemente(texto) {
            var valor = String(texto || '').trim();

            if (!valor) { return null; }

            if (valor.indexOf('@') !== -1) {
                return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(valor)
                    ? { tipo: 'email', valor: valor.toLowerCase() }
                    : null;
            }

            var alfanumerico = valor.replace(/[^A-Za-z0-9]/g, '').toUpperCase();

            if (/^[A-Z]{3}[0-9][0-9A-Z][0-9]{2}$/.test(alfanumerico)) {
                return { tipo: 'placa', valor: alfanumerico };
            }

            // 🔴 Ponto e barra são pontuação de DOCUMENTO, nunca de telefone. `669.996.722-08`
            // tem os mesmos 11 dígitos de `(66) 99967-2208` e caía como celular: a tela oferecia
            // "descobrir de quem é este telefone" logo abaixo do erro dizendo que o CPF não valia.
            // Ninguém escreve telefone com ponto, e nem CPF nem CNPJ se escrevem sem — a
            // pontuação é o desempate. Espelho servidor: `ComandoSkynet::telefone()`.
            if (/[./]/.test(valor)) { return null; }

            var digitos = valor.replace(/\D/g, '');
            // Só separador de TELEFONE conta aqui: o ponto saiu da lista no bloco acima.
            var comSeparador = /[\s()\-+]/.test(valor);

            if ((digitos.length === 12 || digitos.length === 13) && digitos.indexOf('55') === 0) {
                digitos = digitos.slice(2);
            } else if (digitos.length === 11 && !comSeparador) {
                // CPF colado. Ver o bloco acima.
                return null;
            }

            if (digitos.length === 10 || digitos.length === 11) {
                return { tipo: 'telefone', valor: digitos };
            }

            return null;
        }

        /** O identificador como gente lê — espelha `InvestigacaoController::sementeFormatada`. */
        function sementeFormatada(semente) {
            if (!semente) { return ''; }

            if (semente.tipo === 'telefone') {
                var m = /^(\d{2})(\d{4,5})(\d{4})$/.exec(semente.valor);

                return m ? '(' + m[1] + ') ' + m[2] + '-' + m[3] : semente.valor;
            }

            if (semente.tipo === 'placa') {
                return semente.valor.slice(0, 3) + '-' + semente.valor.slice(3);
            }

            return semente.valor;
        }

        function sementeDisponivel(tipo) {
            return !!(sementes[tipo] || {}).disponivel;
        }

        function atualizarPorNome(termo, achadosNaConta) {
            // O status é quem conta o que a carteira achou (o convite antigo saiu da tela).
            termoAchados = String(termo || '').trim();
            achadosNaContaAtual(achadosNaConta);

            if (!porNome) { return; }

            var texto = String(termo || '').trim();
            var semente = detectarSemente(texto);
            // A LINHA some quando a conta já tem alguém com esse nome — aí o caminho barato é
            // escolher da lista. O BOTÃO não usa essa condição: quem apertou "Abrir canvas" com um
            // nome já decidiu abrir, e mandá-lo de volta à lista seria recusar sem alternativa.
            var vale = (!!semente || podeAbrirPorNome(texto)) && !achadosNaConta;

            porNome.hidden = !vale;

            if (!vale) { return; }

            var eco = porNome.querySelector('[data-por-nome-eco]');
            if (eco) { eco.textContent = semente ? sementeFormatada(semente) : texto; }

            // O convite nomeia o que a tela leu. "Abrir diligência só com o nome" em cima de uma
            // placa faria o usuário concluir que ela foi lida como nome de gente.
            var acao = porNome.querySelector('[data-por-nome-acao]');

            if (acao) {
                acao.textContent = semente
                    ? 'Descobrir de quem é ' + estaSemente(semente.tipo)
                    : 'Abrir diligência só com o nome';
            }
        }

        function achadosNaContaAtual(total) {
            achadosNaConta = termoAchados === '' ? null : Number(total || 0);
            atualizarStatus();
        }

        /** `esta placa` / `este telefone` / `este e-mail` — o rótulo do bot não carrega gênero. */
        function estaSemente(tipo) {
            return { placa: 'esta placa', telefone: 'este telefone', email: 'este e-mail' }[tipo] || 'este dado';
        }

        function ehTipoSemente(tipo) {
            return tipo === 'placa' || tipo === 'telefone' || tipo === 'email';
        }

        function rotuloSemente(tipo) {
            return (sementes[tipo] || {}).rotulo || ({
                email: 'E-mail', telefone: 'Telefone', placa: 'Placa de veículo',
            }[tipo] || tipo);
        }

        // ── Modal: abrir sem documento ────────────────────────────────────

        /**
         * 🔴 Não fecha no meio da busca PAGA.
         *
         * Enquanto o `/alvo/buscar` está no ar, `Escape`, véu e Cancelar viram um aviso em vez de
         * fechar. Fechar ali deixaria dois desfechos ruins e nenhum bom: ou o `irPara` da resposta
         * atirava o usuário para outra tela depois de ele ter mandado cancelar, ou a resposta era
         * descartada e o R$ 1,00 comprava uma tela que ninguém viu. O pedido já saiu — a única
         * saída honesta é esperá-lo (o teto é o timeout do bot) com o botão dizendo o que faz.
         */
        function fecharModalNome() {
            if (!modalNome) { return; }

            if (buscaEmVooNome) {
                erroModalNome('A busca já está em andamento e é cobrada uma vez. Aguarde o resultado.');

                return;
            }

            modalNome.classList.add('hidden');
            modalNome.classList.remove('flex');

            // Aberto por uma porta, o dado digitado no modal já está espelhado no campo principal;
            // o `input` sintético roda a busca na conta (local, grátis) para o campo não ficar com
            // um texto que a lista abaixo dele ignora.
            if (portaModal) {
                portaModal = null;
                campo.dispatchEvent(new Event('input'));
            }
        }

        function erroModalNome(mensagem) {
            var alvo = modalNome && modalNome.querySelector('[data-alvo-nome-erro]');
            if (!alvo) { return; }
            var texto = alvo.querySelector('[data-alvo-nome-erro-texto]');
            if (texto) { texto.textContent = mensagem || ''; }
            alvo.hidden = !mensagem;
            if (mensagem) { mostrarNoModal(alvo); }
        }

        /**
         * Recusa ligada ao dado da porta precisa devolver a pessoa para a porta.
         *
         * Nome, documento, e-mail, telefone e placa vivem no campo atrás do modal. Manter o modal
         * aberto e imprimir a recusa dentro dele cria um beco: a tela diz o que corrigir, mas
         * cobre justamente o campo onde a correção acontece. Finalidade fica no modal porque o
         * textarea dela está aqui.
         */
        function devolverAoCampoDeAbertura(mensagem) {
            if (!modalNome) { return; }

            erroModalNome('');
            modalNome.classList.add('hidden');
            modalNome.classList.remove('flex');
            portaModal = null;
            mostrarErro(mensagem);
            campo.classList.add('invl-campo-erro');
            campo.focus();

            if (typeof campo.select === 'function') { campo.select(); }
        }

        /** Contador e atalhos do motivo são a peça global (`finalidade-contador.js`, 15/12/2026); aqui só
         *  avisa quando o valor foi trocado por código, que não dispara evento. */
        function atualizarContadorFinalidade() {
            if (porNomeFinalidade && window.campoMotivo) { window.campoMotivo.atualizar(porNomeFinalidade); }
        }

        /** Porta do "Comece por" que abriu o modal, ou `null` quando ele veio do campo principal. */
        var portaModal = null;

        var PORTAS_MODAL = {
            nome: {
                titulo: 'Começar pelo nome',
                subtitulo: 'Descubra o CPF ou o CNPJ e abra a rede de quem você procura.',
                rotulo: 'Nome completo',
                exemplo: 'Maria Souza Lima',
                dica: 'Nome e sobrenome, como no documento. Uma palavra só devolve meio país na origem.',
                invalido: 'Digite pelo menos nome e sobrenome.',
            },
            telefone: {
                titulo: 'Começar pelo telefone',
                subtitulo: 'Descubra de quem é este telefone e abra a rede dessa pessoa.',
                rotulo: 'Telefone com DDD',
                exemplo: '(67) 99999-9999',
                dica: 'DDD + número. Celular precisa de espaço, parêntese ou hífen, onze dígitos colados são lidos como CPF.',
                invalido: 'Ainda não é um telefone: use DDD + número, como (67) 99999-9999.',
            },
            placa: {
                titulo: 'Começar pela placa',
                subtitulo: 'Descubra de quem é esta placa e abra a rede dessa pessoa.',
                rotulo: 'Placa do veículo',
                exemplo: 'ABC1D23',
                dica: 'Padrão antigo (ABC1234) ou Mercosul (ABC1D23), com ou sem hífen.',
                invalido: 'Ainda não é uma placa: três letras e quatro caracteres, como ABC1D23.',
            },
            email: {
                titulo: 'Começar pelo e-mail',
                subtitulo: 'Veja quem a base liga a este e-mail e escolha quem investigar.',
                rotulo: 'E-mail',
                exemplo: 'nome@provedor.com.br',
                dica: 'Indício fraco: a base liga cadastros ao endereço sem dizer como, e você escolhe entre os resultados.',
                invalido: 'Ainda não é um e-mail completo.',
            },
        };

        function entradaModal() {
            return modalNome ? modalNome.querySelector('[data-alvo-entrada]') : null;
        }

        /** O dado em jogo no modal: a entrada própria (porta) ou o campo principal. */
        function valorDoModal() {
            var entrada = entradaModal();

            return String((portaModal && entrada ? entrada.value : campo.value) || '').trim();
        }

        /**
         * Dá para confirmar? Semente reconhecida confirma direto; nome precisa de duas palavras E
         * de pessoa/empresa escolhida. Régua única do botão — `escolherTipoPorNome` e a digitação
         * no modal perguntam aqui, senão um deles habilitaria o que o outro trava.
         */
        function podeConfirmarModal() {
            // Semente com a busca desligada também confirma: o quadro abre e a busca fica lá dentro.
            if (sementeAtual) { return true; }

            return podeAbrirPorNome(valorDoModal())
                && (tipoPorNome === 'nome' || tipoPorNome === 'razao_social');
        }

        function atualizarConfirmarModal() {
            var confirmar = modalNome && modalNome.querySelector('[data-alvo-nome-confirmar]');
            if (!confirmar || buscaEmVooNome) { return; }

            confirmar.disabled = !podeConfirmarModal();
            confirmar.textContent = rotuloConfirmarNome();
            desenharPrecoModal();
            desenharIconeModal();
        }

        /**
         * Relê o dado do modal e redesenha o que depende dele: card da semente, grade
         * pessoa/empresa, finalidade, dica e botão.
         *
         * A porta sugere, o FORMATO decide: quem clicou em "Placa" e colou um telefone vê o card
         * do telefone. Pedir que a pessoa volte e clique na outra porta seria recusar um dado que
         * a tela já entendeu.
         */
        function lerEntradaDoModal() {
            var valor = valorDoModal();
            sementeAtual = detectarSemente(valor);

            // 🔴 Espelho no campo principal: `abrirPorNome()` lê o nome de lá, e uma recusa do
            // servidor (`devolverAoCampoDeAbertura`) devolve o usuário para lá com o dado escrito.
            if (portaModal) {
                campo.value = valor;
                atualizarTipoEntrada();
            }

            var eco = modalNome.querySelector('[data-alvo-nome-eco]');
            if (eco) { eco.textContent = sementeAtual ? sementeFormatada(sementeAtual) : valor; }

            desenharSemente();

            // Um dado, dito UMA vez. Semente vinda do campo principal: a faixa "Lido como" já
            // mostra o valor, então a caixa "Dado informado" e a frase de explicação saem. Na
            // porta, a entrada e a linha de status fazem esse papel.
            var caixaDado = modalNome.querySelector('.invl-modal-nome-alvo');
            var explicaEco = modalNome.querySelector('[data-alvo-nome-explica]');
            if (caixaDado) { caixaDado.hidden = !portaModal && !!sementeAtual; }
            if (explicaEco) { explicaEco.hidden = !!portaModal; }

            var tituloModal = document.getElementById('modal-alvo-por-nome-titulo');
            var subtituloModal = document.getElementById('modal-alvo-por-nome-subtitulo');
            var cfgTitulo = PORTAS_MODAL[portaModal || (sementeAtual && sementeAtual.tipo)];
            if (tituloModal) { tituloModal.textContent = cfgTitulo ? cfgTitulo.titulo : 'Abrir sem documento'; }
            if (subtituloModal && cfgTitulo) { subtituloModal.textContent = cfgTitulo.subtitulo; }

            if (sementeAtual) {
                tipoPorNome = sementeAtual.tipo;
            } else if (ehTipoSemente(tipoPorNome)) {
                tipoPorNome = null;
            }
            marcarTipoNome(tipoPorNome);

            var cfg = portaModal ? PORTAS_MODAL[portaModal] : null;
            var grade = modalNome.querySelector('[data-alvo-nome-grade]');
            var dica = modalNome.querySelector('[data-alvo-entrada-dica]');

            if (cfg) {
                var reconhecido = !!sementeAtual || (!ehTipoSemente(portaModal) && podeAbrirPorNome(valor));
                // Porta de semente sem semente reconhecida: a grade pessoa/empresa não é a pergunta
                // (ninguém clicou em "Placa" para escolher entre pessoa e empresa).
                if (grade && ehTipoSemente(portaModal) && !sementeAtual && !podeAbrirPorNome(valor)) {
                    grade.hidden = true;
                }
                if (dica) {
                    var alerta = valor !== '' && !reconhecido && !podeAbrirPorNome(valor);
                    var ok = valor !== '' && (!!sementeAtual || podeAbrirPorNome(valor));
                    dica.textContent = alerta ? cfg.invalido
                        : ok ? (sementeAtual
                            ? ({ placa: 'Placa reconhecida', telefone: 'Telefone reconhecido', email: 'E-mail reconhecido' }[sementeAtual.tipo] || 'Reconhecido')
                                + ': ' + sementeFormatada(sementeAtual)
                            : 'Nome completo. Diga se é pessoa ou empresa.')
                        : cfg.dica;
                    dica.classList.toggle('is-alerta', alerta);
                    dica.classList.toggle('is-ok', ok && !alerta);
                }
            }

            atualizarConfirmarModal();
        }

        function abrirModalNome(porta) {
            // A placa digitada no campo principal usa o mesmo campo visual na confirmação.
            var sementeDeEntrada = detectarSemente(String(campo.value || '').trim());
            if (!porta && sementeDeEntrada && sementeDeEntrada.tipo === 'placa') { porta = 'placa'; }
            if (!modalNome) { return; }

            portaModal = porta && PORTAS_MODAL[porta] ? porta : null;
            var cfg = portaModal ? PORTAS_MODAL[portaModal] : null;
            var entrada = entradaModal();
            var blocoEntrada = modalNome.querySelector('[data-alvo-entrada-bloco]');
            var rotuloEco = modalNome.querySelector('[data-alvo-nome-rotulo]');
            var eco = modalNome.querySelector('[data-alvo-nome-eco]');
            var titulo = document.getElementById('modal-alvo-por-nome-titulo');

            if (blocoEntrada) { blocoEntrada.hidden = !cfg; }
            // A porta decide o FORMATO do campo (placa Mercosul, `+55` do telefone) via CSS.
            modalNome.setAttribute('data-porta', portaModal || '');
            if (rotuloEco) { rotuloEco.hidden = !!cfg; }
            if (eco) { eco.hidden = !!cfg; }
            if (titulo) { titulo.textContent = cfg ? cfg.titulo : 'Abrir sem documento'; }

            if (cfg && entrada) {
                var rotuloEntrada = modalNome.querySelector('[data-alvo-entrada-rotulo]');
                if (rotuloEntrada) { rotuloEntrada.textContent = cfg.rotulo; }
                entrada.setAttribute('placeholder', cfg.exemplo);

                // Reaproveita o que já estava no campo principal quando é do mesmo tipo da porta.
                var atual = String(campo.value || '').trim();
                var detectado = detectarSemente(atual);
                var casa = portaModal === 'nome'
                    ? (!detectado && podeAbrirPorNome(atual))
                    : (!!detectado && detectado.tipo === portaModal);
                entrada.value = casa ? atual : '';
            }

            // Cada abertura recomeça do zero: o tipo escolhido da vez anterior não é resposta para
            // um nome novo, e a finalidade sobrando na caixa viraria declaração de outra diligência.
            //
            // 🔴 A semente é a exceção, e não é atalho: o formato do que foi digitado JÁ diz qual
            // é o caminho (`@` é e-mail, `ABC1D23` é placa), e perguntar seria pedir ao usuário que
            // repita o que a tela leu. O card acima diz em letras o que ela entendeu, antes de
            // qualquer cobrança.
            tipoPorNome = null;
            if (porNomeFinalidade) { porNomeFinalidade.value = ''; }
            atualizarContadorFinalidade();
            erroModalNome('');
            limparCandidatosNome();
            // Nome novo, busca nova: reaproveitar a chave devolveria do cache o resultado do nome
            // ANTERIOR, e o usuário abriria um quadro com o CPF de outra pessoa.
            chaveBuscaNome = null;

            lerEntradaDoModal();

            modalNome.classList.remove('hidden');
            modalNome.classList.add('flex');

            if (cfg && entrada && entrada.value === '') { entrada.focus(); return; }

            if (sementeAtual) {
                if (porNomeFinalidade) { porNomeFinalidade.focus(); }

                return;
            }

            var primeiro = modalNome.querySelector('[data-alvo-nome-tipo]');
            if (primeiro) { primeiro.focus(); }
        }

        /**
         * Desenha (ou esconde) o card da semente e some com a grade pessoa/empresa.
         *
         * As duas ressalvas escritas aqui são MEDIÇÕES, e é por isso que elas aparecem antes do
         * clique e não depois: o e-mail devolveu, no smoke de 2026-08-27, uma pessoa que não é a
         * titular do endereço; a placa devolve proprietário E possuidor, que divergem em leasing e
         * alienação fiduciária. Quem lê antes de pagar decide melhor do que quem lê no resultado.
         */
        function desenharSemente() {
            if (!modalNome) { return; }

            var bloco = modalNome.querySelector('[data-alvo-semente-bloco]');
            var grade = modalNome.querySelector('[data-alvo-nome-grade]');
            var explica = modalNome.querySelector('[data-alvo-nome-explica]');

            if (bloco) { bloco.hidden = !sementeAtual; }
            if (grade) { grade.hidden = !!sementeAtual; }

            if (!sementeAtual) {
                var subtituloNome = document.getElementById('modal-alvo-por-nome-subtitulo');
                if (subtituloNome) { subtituloNome.textContent = 'Confirme o tipo do alvo antes de procurar o documento.'; }

                if (explica) {
                    explica.textContent = 'O documento é procurado aqui mesmo, na confirmação. '
                        + 'Achando um só, o quadro já abre com ele; havendo homônimos, você escolhe antes de entrar.';
                }

                return;
            }

            var tipo = sementeAtual.tipo;
            var indisponivel = !sementeDisponivel(tipo);
            var titulo = modalNome.querySelector('[data-alvo-semente-titulo]');
            var explicaSemente = modalNome.querySelector('[data-alvo-semente-explica]');
            var ressalva = modalNome.querySelector('[data-alvo-semente-ressalva]');

            if (explica) {
                explica.textContent = 'Lido como ' + rotuloSemente(tipo).toLowerCase()
                    + '. A busca acontece aqui mesmo, na confirmação: achando um dono só, o quadro já abre '
                    + 'com ele; havendo mais de um, você escolhe antes de entrar.';
            }

            var subtitulo = document.getElementById('modal-alvo-por-nome-subtitulo');
            if (subtitulo) { subtitulo.textContent = 'Descubra de quem é ' + estaSemente(tipo) + ' e abra a rede dessa pessoa.'; }

            var lido = modalNome.querySelector('[data-alvo-semente-botao]');
            var lidoIcone = modalNome.querySelector('[data-alvo-semente-icone]');

            // Aberto por uma porta, o cabeçalho e a linha de status já dizem o que foi lido.
            if (lido) { lido.hidden = !!portaModal; }
            if (lidoIcone) { lidoIcone.innerHTML = ICONE_DO_TIPO[tipo] || ''; }
            if (titulo) { titulo.textContent = rotuloSemente(tipo) + ' ' + sementeFormatada(sementeAtual); }
            if (explicaSemente) { explicaSemente.textContent = indisponivel ? 'Busca indisponível' : ''; }

            // As duas ressalvas são MEDIÇÕES (e-mail que devolveu quem não é o titular; placa com
            // proprietário ≠ possuidor), por isso aparecem ANTES do clique pago.
            var resumo = RESUMO_SEMENTE[tipo];
            if (ressalva) {
                ressalva.innerHTML = resumo
                    ? '<div><dt>Traz</dt><dd>' + esc(resumo.traz) + '</dd></div>'
                        + '<div class="is-atencao"><dt>Atenção</dt><dd>' + esc(resumo.atencao) + '</dd></div>'
                    : '';
            }
        }

        var RESUMO_SEMENTE = {
            placa: {
                traz: 'Proprietário e possuidor do registro, com modelo, cor e cidade do veículo.',
                atencao: 'Carro de locadora, frota ou financeira, ou dono diferente de quem usa, volta para você escolher.',
            },
            telefone: {
                traz: 'Titular da linha e endereço cadastrado.',
                atencao: 'A origem não diz desde quando: número portado ou reaproveitado aponta o titular antigo.',
            },
            email: {
                traz: 'Cadastros que a base liga a este endereço.',
                atencao: 'Indício fraco: ninguém vira alvo sozinho. Você escolhe e confere.',
            },
        };

        var ICONE_DO_TIPO = {
            placa: ICONES.veiculo,
            telefone: ICONES.telefone,
            email: ICONES.email,
            nome: ICONES.pessoa,
            razao_social: ICONES.empresa,
        };
        var iconeModalOriginal = null;

        /** O ícone do cabeçalho diz o que está em jogo; a lupa é o "ainda não sei". */
        function desenharIconeModal() {
            var alvo = modalNome && modalNome.querySelector('[data-alvo-icone]');
            if (!alvo) { return; }
            if (iconeModalOriginal === null) { iconeModalOriginal = alvo.innerHTML; }

            var tipo = (sementeAtual && sementeAtual.tipo) || tipoPorNome || portaModal;
            alvo.innerHTML = ICONE_DO_TIPO[tipo] || iconeModalOriginal;
        }

        /**
         * Preço no rodapé, ao lado da ação. O número é o mesmo que o botão prometia antes — só
         * mudou de lugar, para o botão dizer apenas o verbo.
         */
        function desenharPrecoModal() {
            var alvo = modalNome && modalNome.querySelector('[data-alvo-preco]');
            if (!alvo) { return; }

            var item = null;
            var nota = '';

            if (sementeAtual) {
                if (!sementeDisponivel(sementeAtual.tipo)) {
                    alvo.hidden = false;
                    alvo.innerHTML = '<small>Busca indisponível agora. O quadro abre e a busca fica para depois.</small>';
                    return;
                }
                item = sementes[sementeAtual.tipo];
            } else if (portaModal && ehTipoSemente(portaModal) && sementeDisponivel(portaModal)) {
                // Preço à vista antes mesmo de o formato fechar: quem clicou em "Placa" quer saber.
                item = sementes[portaModal];
            } else if (tipoPorNome === 'nome' && buscaNomeAtiva) {
                item = precoBuscaNome;
            } else if (tipoPorNome === 'razao_social') {
                item = { preco: 0, preco_cheio: 0 };
                nota = 'Busca na base da Receita';
            }

            if (!item) { alvo.hidden = true; alvo.innerHTML = ''; return; }

            if (!nota) {
                nota = usaCota(item) ? 'Usa a cota do plano' : Number(item.preco || 0) > 0 ? 'Devolvido se a origem não responder' : 'Incluso no seu plano';
            }

            alvo.hidden = false;
            alvo.innerHTML = precoPlanoHtml(item) + '<small>' + esc(nota) + '</small>';
        }

        function marcarTipoNome(tipo) {
            if (!modalNome) { return; }

            modalNome.querySelectorAll('[data-alvo-nome-tipo]').forEach(function (b) {
                b.classList.toggle('is-escolhido', b.getAttribute('data-alvo-nome-tipo') === tipo);
            });

            var blocoFinalidade = modalNome.querySelector('[data-alvo-nome-finalidade]');
            var avisoPj = modalNome.querySelector('[data-alvo-nome-aviso-pj]');

            // Pessoa declara finalidade; empresa lê o aviso de cobertura parcial. Nunca os dois:
            // o texto de um é ruído no fluxo do outro.
            if (blocoFinalidade) { blocoFinalidade.hidden = !(tipo === 'nome' || ehTipoSemente(tipo)); }
            if (avisoPj) { avisoPj.hidden = tipo !== 'razao_social'; }
        }

        /**
         * O que o botão do modal PROMETE, escrito com o preço que vai sair do saldo.
         *
         * O rótulo muda com o tipo porque a ação muda: pessoa custa (bot) e empresa não (dump
         * local da Receita). Escrever "Abrir quadro" nos dois casos escondia justamente a parte
         * que o usuário precisa saber ANTES de clicar — que o clique agora também consulta.
         */
        function rotuloConfirmarNome() {
            // Porta de semente ainda sem valor válido: o botão já diz o que vai fazer (desabilitado).
            if (!tipoPorNome && portaModal && ehTipoSemente(portaModal)) {
                return portaModal === 'telefone' ? 'Descobrir o titular' : 'Descobrir o dono';
            }

            if (tipoPorNome === 'razao_social') { return 'Procurar o CNPJ'; }

            if (ehTipoSemente(tipoPorNome)) {
                return sementeDisponivel(tipoPorNome)
                    ? 'Descobrir o ' + (tipoPorNome === 'telefone' ? 'titular' : 'dono')
                    // Origem fora do ar: o quadro abre e a busca fica para dentro dele.
                    : 'Abrir quadro';
            }

            if (tipoPorNome === 'nome') {
                return buscaNomeAtiva
                    ? 'Buscar o CPF'
                    // Origem fora do ar: o quadro ainda abre, e a busca fica para dentro dele.
                    : 'Abrir quadro';
            }

            return 'Abrir quadro';
        }

        function limparCandidatosNome() {
            if (modalNome) { modalNome.classList.remove('is-escolhendo'); }
            if (!candidatosNome) { return; }
            candidatosNome.innerHTML = '';
            candidatosNome.hidden = true;
        }

        function escolherTipoPorNome(tipo) {
            tipoPorNome = tipo;
            marcarTipoNome(tipo);
            erroModalNome('');
            limparCandidatosNome();

            atualizarConfirmarModal();

            if (tipo === 'nome' && porNomeFinalidade) { porNomeFinalidade.focus(); }
        }

        /**
         * Abre o quadro E procura o documento no mesmo clique.
         *
         * Até 2026-08-26 esta função só criava a diligência e mandava o usuário para o canvas, onde
         * ele encontrava um painel com um botão para fazer a busca que já tinha pedido — o nome
         * estava digitado, o tipo escolhido e a finalidade declarada, e ainda faltava um clique
         * dentro de outra tela. As duas etapas viraram uma:
         *
         *   1. cria (ou reabre) a diligência só-nome — nada é cobrado aqui;
         *   2. busca o documento — pago para pessoa, grátis para empresa;
         *   3. **um só resultado** → o servidor já promove o alvo e o quadro abre com o documento;
         *      **vários** → a escolha aparece aqui mesmo, sem entrar no quadro;
         *      **nenhum** → a diligência existe e o usuário decide se entra assim mesmo.
         *
         * 🔴 A busca falhar NÃO desfaz a abertura. O quadro já existe (e o passo pago se estorna
         * sozinho no serviço); esconder o link dele deixaria o usuário sem a diligência que ele
         * acabou de criar. Por isso o erro vem acompanhado de "Abrir o quadro mesmo assim".
         */
        async function abrirPorNome() {
            if (!tipoPorNome) {
                erroModalNome('Escolha se o alvo é uma pessoa ou uma empresa.');
                return;
            }

            var nome = String(campo.value || '').trim();
            var finalidade = porNomeFinalidade ? porNomeFinalidade.value.trim() : '';

            // O servidor recusa de qualquer forma — é ele quem manda. Conferir aqui evita gastar
            // uma ida à rede para descobrir o que a tela já sabe.
            var porSemente = ehTipoSemente(tipoPorNome) && !!sementeAtual;
            var exigeFinalidade = tipoPorNome === 'nome' || porSemente;

            if (exigeFinalidade && finalidade.length < FINALIDADE_MIN) {
                erroModalNome('Descreva a finalidade desta investigação (mínimo de '
                    + FINALIDADE_MIN + ' caracteres) antes de '
                    + (porSemente ? 'descobrir de quem é ' + estaSemente(tipoPorNome) : 'pesquisar uma pessoa pelo nome') + '.');
                if (porNomeFinalidade) { porNomeFinalidade.focus(); }
                return;
            }

            erroModalNome('');
            limparCandidatosNome();

            var confirmar = modalNome && modalNome.querySelector('[data-alvo-nome-confirmar]');
            var soltarBotao = function (rotulo) {
                if (!confirmar) { return; }
                confirmar.disabled = false;
                confirmar.textContent = rotulo || rotuloConfirmarNome();
            };

            if (confirmar) {
                confirmar.disabled = true;
                confirmar.textContent = 'Abrindo…';
            }

            var quadro = null;

            try {
                // 🔴 Semente vai em `semente`, não em `nome`: é o campo que `criarPorSemente`
                // valida. Até 2026-09-25 a tela mandava `nome` e a abertura por telefone/placa
                // morria num 422 que ninguém via — o backend estava pronto e nunca foi usado.
                quadro = await postJson('/app/investigacao', porSemente
                    ? { alvo_tipo: tipoPorNome, semente: sementeAtual.valor, finalidade: finalidade }
                    : {
                        alvo_tipo: tipoPorNome,
                        nome: nome,
                        finalidade: tipoPorNome === 'nome' ? finalidade : null,
                    });
            } catch (e) {
                if (['nome', 'documento', 'semente'].indexOf(e.campo) !== -1) {
                    devolverAoCampoDeAbertura(e.message);
                    soltarBotao();
                    return;
                }

                erroModalNome(e.message);
                soltarBotao();
                return;
            }

            // Origem desligada: nada a procurar, o quadro abre como antes.
            if ((tipoPorNome === 'nome' && !buscaNomeAtiva) || (porSemente && !sementeDisponivel(tipoPorNome))) {
                irPara(quadro.url);
                return;
            }

            if (confirmar) {
                confirmar.textContent = porSemente
                    ? 'Consultando ' + estaSemente(tipoPorNome) + '…'
                    : (tipoPorNome === 'nome' ? 'Buscando o CPF…' : 'Procurando o CNPJ…');
            }

            if (!chaveBuscaNome) {
                chaveBuscaNome = (window.crypto && window.crypto.randomUUID)
                    ? window.crypto.randomUUID()
                    : String(Date.now()) + Math.random().toString(16).slice(2, 12);
            }

            // 🔴 `finally`, sempre: bandeira que só cai no caminho feliz tranca o modal para
            // sempre no primeiro erro — e o botão de fechar deixa de fechar.
            buscaEmVooNome = true;
            // 🔴 Navegando, o botão NÃO volta a clicar. A troca de tela do SPA é assíncrona, e um
            // segundo clique na janela entre o `irPara` e a tela nova reabriria o fluxo inteiro —
            // com o alvo já promovido, `alvo_nome_canonico` está zerado e o mesmo nome não
            // reencontra este quadro: sairia um quadro DUPLICADO e uma segunda cobrança.
            var navegandoNome = false;

            try {
                var busca = porSemente
                    ? await postJson('/app/investigacao/' + quadro.id + '/alvo/resolver', {
                        idempotency_key: chaveBuscaNome, preco_confirmado: precoDe(tipoPorNome).preco,
                    })
                    : await postJson('/app/investigacao/' + quadro.id + '/alvo/buscar',
                        tipoPorNome === 'nome' ? { idempotency_key: chaveBuscaNome, preco_confirmado: precoBuscaNome.preco } : {});
                if (busca.oferta) Object.assign(precoDe(tipoPorNome), busca.oferta);

                // Resultado único: o servidor já promoveu o alvo. Não há pergunta a fazer.
                if (busca.definido) {
                    navegandoNome = true;
                    irPara(quadro.url);

                    return;
                }

                var candidatos = busca.candidatos || [];

                if (!candidatos.length) {
                    // ⚠️ Base fora do ar NÃO é "nada consta". Dizer "nada encontrado" quando a
                    // origem nem foi lida é a tela afirmando o que ninguém verificou.
                    erroModalNome(busca.status === 'base_indisponivel'
                        ? 'A base da Receita está indisponível agora, ninguém foi procurado. '
                            + 'O quadro está aberto: informe o CNPJ direto ou tente de novo lá dentro.'
                        : (porSemente
                            ? 'A origem não encontrou dono para ' + estaSemente(tipoPorNome) + '.'
                            : 'Nada encontrado para este nome.')
                            + (busca.aviso ? ' ' + busca.aviso : '')
                            + ' O quadro está aberto: você ainda pode informar o documento direto.');
                    mostrarAtalhoQuadro(quadro.url, 'Abrir o quadro assim mesmo');

                    return;
                }

                mostrarCandidatosNome(quadro, candidatos, busca.aviso, porSemente ? busca.contexto : null);
            } catch (e) {
                erroModalNome(e.message);
                mostrarAtalhoQuadro(quadro.url, 'Abrir o quadro mesmo assim');
            } finally {
                buscaEmVooNome = false;
                if (!navegandoNome) { soltarBotao(); }
            }
        }

        /**
         * Resultado e erro nascem no FIM do corpo do modal, que rola por dentro. No celular eles
         * caíam abaixo da dobra e a busca paga parecia não ter voltado.
         */
        function mostrarNoModal(el) {
            if (el && typeof el.scrollIntoView === 'function') {
                el.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }
        }

        /** O quadro EXISTE mesmo quando a busca não deu em nada — e o usuário precisa do caminho. */
        function mostrarAtalhoQuadro(url, rotulo) {
            if (!candidatosNome) { return; }

            candidatosNome.hidden = false;
            candidatosNome.innerHTML = '<button type="button" data-alvo-nome-ir="' + esc(url) + '" '
                + 'class="invl-modal-nome-btn invl-modal-nome-btn-cancelar" style="width:100%">'
                + esc(rotulo) + '</button>';
            mostrarNoModal(candidatosNome);
        }

        /**
         * A lista de homônimos, dentro do modal.
         *
         * A busca já foi paga e o resultado está no cache do servidor: mandar o usuário escolher
         * no canvas seria uma tela a mais entre ele e a resposta que acabou de comprar. Escolher
         * aqui chama o MESMO `/alvo/definir` do painel do quadro — o caminho de escrita é um só.
         */
        function mostrarCandidatosNome(quadro, candidatos, aviso, contexto) {
            if (!candidatosNome) { return; }

            var cabeca = contexto
                ? (candidatos.length === 1 ? 'Confirme se é quem você procura' : candidatos.length + ' pessoas no registro. Escolha o alvo')
                : candidatos.length + ' resultados para este nome. Escolha o alvo';

            // A busca já foi paga: o que sobra é ESCOLHER. Resumo, finalidade e o botão de buscar
            // saem de cena (CSS `.is-escolhendo`); editar o dado lá em cima devolve tudo.
            modalNome.classList.add('is-escolhendo');
            candidatosNome.hidden = false;
            candidatosNome.innerHTML = resumoContextoSemente(contexto)
                + (aviso ? '<p class="invl-semente-aviso">' + esc(aviso) + '</p>' : '')
                + '<p class="invl-candidatos-cabeca">' + esc(cabeca) + '</p>'
                + candidatos.map(function (c) {
                    var pj = c.tipo_pessoa === 'PJ';
                    var etiquetas = [
                        c.papel ? '<span class="invl-etiqueta">' + esc(c.papel) + '</span>' : '',
                        pj ? '<span class="invl-etiqueta is-empresa">Empresa</span>' : '',
                        c.nascimento ? '<span class="invl-etiqueta">' + esc(c.nascimento) + '</span>' : '',
                        c.sexo ? '<span class="invl-etiqueta">' + esc(c.sexo) + '</span>' : '',
                    ].join('');

                    return '<button type="button" class="invl-candidato" '
                        + 'data-alvo-nome-escolher="' + esc(c.documento) + '" '
                        + 'data-alvo-nome-quadro="' + esc(quadro.id) + '" '
                        + 'data-alvo-nome-url="' + esc(quadro.url) + '" '
                        + 'data-alvo-nome-candidato="' + esc(c.nome || '') + '" '
                        + 'data-alvo-nome-nascimento="' + esc(c.nascimento_iso || '') + '">'
                        + '<span class="invl-candidato-selo' + (pj ? ' is-pj' : '') + '" aria-hidden="true">' + (pj ? 'PJ' : 'PF') + '</span>'
                        + '<span class="invl-candidato-texto">'
                        + '<span class="invl-candidato-nome">' + esc(c.nome || c.documento_formatado) + '</span>'
                        + '<span class="invl-candidato-doc">' + esc(c.documento_formatado) + '</span>'
                        + (etiquetas ? '<span class="invl-candidato-etiquetas">' + etiquetas + '</span>' : '')
                        + '</span>'
                        + '<span class="invl-candidato-seta" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor">'
                        + '<path d="m9 6 6 6-6 6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>'
                        + '</button>';
                }).join('');
            // O começo da lista (contexto do carro/linha) é o que precisa aparecer primeiro.
            if (candidatosNome.scrollIntoView) { candidatosNome.scrollIntoView({ block: 'start', behavior: 'smooth' }); }
        }

        /**
         * O que veio junto da busca e não é candidato: o carro (modelo, cor, cidade) ou o endereço
         * da linha. É com isto que o usuário reconhece o caso dele antes de escolher quem investigar.
         */
        function resumoContextoSemente(contexto) {
            if (!contexto) { return ''; }

            var veiculo = [contexto.marca_modelo, contexto.ano_modelo, contexto.cor].filter(Boolean).join(', ');
            var endereco = contexto.logradouro
                ? [contexto.logradouro, contexto.numero, contexto.bairro].filter(Boolean).join(', ')
                : '';
            var lugar = [contexto.municipio, contexto.uf].filter(Boolean).join('/');
            var titulo = veiculo || endereco || lugar;
            var linhas = [
                veiculo && endereco ? endereco : '',
                titulo !== lugar ? lugar : '',
                contexto.emissao_ultimo_crv ? 'Último CRV emitido em ' + contexto.emissao_ultimo_crv : '',
            ].filter(Boolean);

            if (!titulo) { return ''; }

            var placa = contexto.placa
                ? '<span class="invl-placa-mini" aria-label="Placa ' + esc(contexto.placa) + '"><span>'
                    + esc(String(contexto.placa).slice(0, 3) + '-' + String(contexto.placa).slice(3)) + '</span></span>'
                : '';

            return '<div class="invl-semente-contexto">' + placa
                + '<span class="invl-contexto-texto"><strong>' + esc(titulo) + '</strong>'
                + linhas.map(function (l) { return '<span>' + esc(l) + '</span>'; }).join('')
                + '</span></div>';
        }

        /** Promove o candidato escolhido e entra no quadro já com o documento no lugar. */
        async function definirAlvoDoModal(botao) {
            var url = botao.getAttribute('data-alvo-nome-url');

            botao.disabled = true;
            erroModalNome('');

            try {
                await postJson('/app/investigacao/' + botao.getAttribute('data-alvo-nome-quadro') + '/alvo/definir', {
                    documento: botao.getAttribute('data-alvo-nome-escolher'),
                    nome: botao.getAttribute('data-alvo-nome-candidato') || null,
                    nascimento: botao.getAttribute('data-alvo-nome-nascimento') || null,
                });
                irPara(url);
            } catch (e) {
                botao.disabled = false;
                erroModalNome(e.message);
            }
        }

        /**
         * O `dd/mm/aaaa` que o browser desenha num `input[type=date]` VAZIO sai na cor do texto
         * digitado: ao lado de um campo de nome de fato vazio, o campo de data parecia preenchido.
         * A classe deixa o vazio em cor de placeholder e some assim que existe data.
         */
        /** Tipo do alvo da prévia corrente — o gate da finalidade precisa dele fora do `atualizar`. */
        var identEhPf = false;

        function marcarNascimentoVazio() {
            if (!identNascimento) { return; }
            identNascimento.classList.toggle('is-vazio', !identNascimento.value);
        }

        /**
         * Documento cuja prévia já preencheu os campos. O prefill acontece UMA vez por alvo: a
         * prévia é repedida a cada tecla do campo de busca, e reescrever o input a cada resposta
         * apagaria por baixo a data que o usuário está digitando agora.
         */
        var identPreenchidoDe = '';

        function atualizarIdentificacao() {
            if (!ident) { return; }

            var d = previaAtual;
            var pf = !!d && d.tipo_pessoa === 'PF';
            // O que ainda falta saber deste alvo. Nome e nascimento são perguntas SEPARADAS: o
            // nascimento não é dado do cadastro, é o campo que `cadastro_pf`, CND Federal e BCB
            // exigem depois — e um CPF pode ter nome conhecido no acervo e data nenhuma.
            var faltaNome = !!d && !d.nome;
            var faltaNascimento = pf && !d.nascimento;
            // Máscara nunca vira cliente (a RFB publica 6 dígitos) e quadro já existente reabre sem
            // perguntar nada.
            var precisa = !!d && !d.mascarado && !d.investigacao_id && (faltaNome || faltaNascimento);

            ident.hidden = !precisa;

            if (!precisa) {
                marcarErroCampo(null);
                identPreenchidoDe = '';
                return;
            }

            identEhPf = pf;

            ident.querySelectorAll('[data-ident-so-pf]').forEach(function (el) { el.hidden = !pf; });

            var rotulo = ident.querySelector('[data-ident-nome-rotulo]');
            if (rotulo) { rotulo.textContent = pf ? 'Nome completo' : 'Razão social'; }

            // 🔴 O que a conta JÁ SABE entra nos campos. Perguntar de novo o que está guardado é o
            // mesmo atrito que o card da `Ficha da pessoa` já evita no canvas — e aqui era pior,
            // porque a tela nem dizia que sabia.
            if (d.documento !== identPreenchidoDe) {
                identPreenchidoDe = d.documento;

                if (identNome && !identNome.value.trim() && d.nome) { identNome.value = d.nome; }
                if (identNascimento) { identNascimento.value = d.nascimento || ''; }
                marcarNascimentoVazio();
            }

            var dica = ident.querySelector('[data-ident-dica]');
            if (dica) {
                // CONVITE, não muro: o quadro abre com ou sem isto. A frase antiga ("ele será
                // guardado como cliente ao abrir") descrevia uma consequência automática que hoje
                // depende do nome — e o campo era obrigatório, então ninguém lia isso como escolha.
                //
                // Quando o nome já é conhecido e só a data falta, a frase do cadastro seria
                // mentira: o alvo já está guardado, e o que a data resolve é a fonte seguinte.
                dica.textContent = (! faltaNome && faltaNascimento)
                    ? 'Já sabemos de quem é este CPF. Falta a data de nascimento, que a Receita e a CND Federal exigem.'
                    : (pf
                        ? 'Preencha para já guardar o CPF em Clientes. Em branco, o quadro abre igual e o cadastro fica pendente.'
                        : 'A Receita não publicou a razão social deste CNPJ. Em branco, o quadro abre igual e o cadastro fica pendente.');
            }

            if (identNome) { identNome.setAttribute('placeholder', pf ? 'Nome civil completo' : 'Razão social da empresa'); }

            atualizarFinalidade(pf);
        }

        /**
         * A finalidade LGPD só aparece quando há NOME digitado: ela guarda o cadastro, e sem nome
         * nenhum cadastro acontece na abertura (`GuardarRaizComoCliente` recusa com `MOTIVO_NOME` e
         * o alvo entra no quadro com cadastro pendente). Pedir base legal a quem só vai abrir o
         * quadro é cobrar declaração por uma operação que não trata dado pessoal nenhum.
         */
        function atualizarFinalidade(pf) {
            if (!identFinalidadeBloco) { return; }

            var temNome = !!(identNome && identNome.value.trim());
            // 🔴 Alvo que JÁ tem cadastro nesta conta não passa por cadastro nenhum:
            // `GuardarRaizComoCliente` sai antes, ligando o cliente existente ou recusando o
            // participante. Desde que o nome passou a vir preenchido do acervo, esse caso ficaria
            // com o campo de finalidade aberto — cobrando base legal por uma operação que não
            // acontece, num alvo que a pessoa já cadastrou um dia.
            var vaiCadastrar = !(previaAtual && previaAtual.cadastro);

            identFinalidadeBloco.hidden = !(pf && temNome && vaiCadastrar);
        }

        // ── Combobox ──────────────────────────────────────────────────────

        function fecharSugestoes() {
            if (!caixa) { return; }
            caixa.hidden = true;
            caixa.innerHTML = '';
            campo.setAttribute('aria-expanded', 'false');
            if (verTodos) {
                verTodos.classList.remove('is-aberto');
                verTodos.setAttribute('aria-expanded', 'false');
            }
            sugestoes = [];
            ativo = -1;
        }

        function marcarAtivo(indice) {
            if (!caixa) { return; }
            var opcoes = caixa.querySelectorAll('[role="option"]');
            ativo = indice;
            opcoes.forEach(function (opcao, i) {
                var eh = i === indice;
                opcao.classList.toggle('is-ativa', eh);
                opcao.setAttribute('aria-selected', eh ? 'true' : 'false');
                if (eh && opcao.scrollIntoView) { opcao.scrollIntoView({ block: 'nearest' }); }
            });
        }

        function resumoDoItem(item) {
            var partes = [];
            if (item.empresas) { partes.push(item.empresas + (item.empresas === 1 ? ' empresa' : ' empresas')); }
            if (item.bens) { partes.push(item.bens + (item.bens === 1 ? ' bem' : ' bens')); }
            if (item.consultas) { partes.push(item.consultas + (item.consultas === 1 ? ' consulta' : ' consultas')); }
            if (item.local) { partes.push(item.local); }
            if (!partes.length) { partes.push(item.origem === 'digitado' ? 'nunca consultado nesta conta' : 'sem acervo ainda'); }
            return partes.join(' · ');
        }

        function marcaDoItem(item) {
            if (item.investigacao_id) {
                return '<span class="invl-sugestao-marca is-quadro">Quadro aberto</span>';
            }
            if (item.origem === 'digitado') {
                return '<span class="invl-sugestao-marca is-novo">Documento novo</span>';
            }
            // No modo folhear, distinguir cliente de investigado é metade da utilidade da lista:
            // são cadastros diferentes, com papéis diferentes no quadro.
            if (item.origem === 'cliente') {
                return '<span class="invl-sugestao-marca is-cadastro">Cliente</span>';
            }
            if (item.origem === 'participante') {
                return '<span class="invl-sugestao-marca is-cadastro">Investigado</span>';
            }
            return '';
        }

        function desenharSugestoes(dados, termo) {
            if (!caixa) { return; }

            var folhear = dados.modo === 'todos';
            sugestoes = dados.itens || [];

            if (!sugestoes.length) {
                caixa.innerHTML = '<p class="invl-sugestoes-vazio">'
                    + (folhear
                        ? 'Você ainda não tem cliente nem investigado cadastrado. Cole um CPF ou CNPJ para abrir o primeiro quadro.'
                        // A frase antiga terminava em "cole um CPF ou CNPJ" e era um beco para
                        // quem não tem o número. Hoje o bloco abaixo abre a diligência só com o
                        // nome, e a mensagem aponta para ele.
                        //
                        // 🔴 …mas só quando o convite existe de fato. Documento fechado e VÁLIDO
                        // entra na lista como "Documento novo" (o servidor o injeta), então lista
                        // vazia com cara de documento significa dígito errado — e mandar essa
                        // pessoa "abrir a diligência só com o nome, abaixo" apontava para uma
                        // faixa escondida, porque `podeAbrirPorNome` recusa documento.
                        : 'Nada na sua conta casa com <strong>' + esc(termo) + '</strong>. '
                            + (pareceDocumento(termo)
                                ? 'Confira os dígitos: CPF tem 11 e CNPJ tem 14, e os dois últimos são verificadores.'
                                : 'Cole um CPF ou CNPJ, ou abra a diligência só com o nome, abaixo.'))
                    + '</p>';
                caixa.hidden = false;
                campo.setAttribute('aria-expanded', 'true');
                if (verTodos) { verTodos.setAttribute('aria-expanded', 'true'); }
                ativo = -1;
                return;
            }

            var total = Math.max(dados.total || 0, sugestoes.length);
            var topo = folhear
                ? '<p class="invl-sugestoes-topo">Seus clientes e investigados · ' + total + '</p>'
                : '';
            // Lista truncada sem aviso parece a carteira inteira. O rodapé é o que impede alguém
            // de concluir que o cliente "não existe" porque ficou na posição 61.
            var rodape = folhear && total > sugestoes.length
                ? '<p class="invl-sugestoes-rodape">Mostrando ' + sugestoes.length + ' de ' + total
                    + '. Digite parte do nome ou do documento para achar o resto.</p>'
                : '';

            caixa.innerHTML = topo + sugestoes.map(function (item, i) {
                return '<button type="button" role="option" aria-selected="false" class="invl-sugestao" data-indice="' + i + '">'
                    + '<span class="invl-sugestao-icone is-' + (item.tipo_pessoa === 'PF' ? 'pf' : 'pj') + '">'
                    + esc(item.tipo_pessoa) + '</span>'
                    + '<span class="invl-sugestao-texto">'
                    + '<span class="invl-sugestao-nome">' + esc(item.nome || item.documento_formatado) + '</span>'
                    + '<span class="invl-sugestao-sub">' + esc(item.documento_formatado) + ' · ' + esc(resumoDoItem(item)) + '</span>'
                    + '</span>' + marcaDoItem(item) + '</button>';
            }).join('') + rodape;

            caixa.querySelectorAll('[role="option"]').forEach(function (opcao) {
                opcao.addEventListener('mousedown', function (ev) {
                    // `mousedown` e não `click`: o `blur` do campo fecha a caixa antes do clique.
                    ev.preventDefault();
                    escolher(sugestoes[parseInt(opcao.getAttribute('data-indice'), 10)]);
                });
            });

            caixa.hidden = false;
            campo.setAttribute('aria-expanded', 'true');
            if (verTodos) {
                verTodos.classList.toggle('is-aberto', folhear);
                verTodos.setAttribute('aria-expanded', 'true');
            }
            // Folhear não pré-seleciona: Enter numa lista que a pessoa abriu para OLHAR abriria o
            // quadro de um alvo qualquer. Na busca, o primeiro resultado é o palpite certo.
            marcarAtivo(folhear ? -1 : 0);
        }

        async function buscar(termo) {
            if (buscaEmVoo) { buscaEmVoo.abort(); }
            buscaEmVoo = new AbortController();

            try {
                var resposta = await fetch('/app/investigacao/busca?q=' + encodeURIComponent(termo), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: buscaEmVoo.signal,
                });
                var dados = await resposta.json();
                if (dados && dados.success) {
                    desenharSugestoes(dados, termo);
                    // A oferta de abrir por nome depende do que a busca ACHOU: com cadastro seu na
                    // lista, o caminho barato é escolher da lista, não abrir um quadro sem
                    // documento e pagar para descobrir o que você já tem.
                    atualizarPorNome(termo, (dados.itens || []).length);
                }
            } catch (e) {
                // Busca é conveniência: falhar em silêncio mantém o campo utilizável na mão.
                if (e.name !== 'AbortError') { fecharSugestoes(); }
            }
        }

        function escolher(item) {
            if (!item) { return; }

            campo.value = item.documento_formatado;
            atualizarTipoEntrada();
            fecharSugestoes();
            pedirPrevia(true);
        }

        // ── Prévia ────────────────────────────────────────────────────────

        function esconderPrevia() {
            previaAtual = null;
            previaDe = '';
            if (painel) { painel.hidden = true; }
            atualizarIdentificacao();
            esconderEsqueleto();
        }

        /**
         * O esqueleto só entra depois de 140 ms.
         *
         * A prévia lê o banco local, não a rede: com a ficha já cacheada ela volta em algumas
         * dezenas de milissegundos, e um desenho fantasma que aparece e some nesse intervalo vira
         * pisca — lê pior do que não mostrar nada. Passados 140 ms a espera já é percebida, e aí o
         * fantasma paga por si: ele tem a silhueta do painel real e segura o lugar dele, enquanto a
         * tarja de uma linha que existia antes deixava a página SALTAR na hora da troca.
         */
        var esqueletoEm = null;

        function mostrarEsqueleto() {
            if (!carregando || esqueletoEm !== null) { return; }

            esqueletoEm = setTimeout(function () {
                esqueletoEm = null;
                carregando.hidden = false;
            }, 140);
        }

        function esconderEsqueleto() {
            if (esqueletoEm !== null) { clearTimeout(esqueletoEm); esqueletoEm = null; }
            if (carregando) { carregando.hidden = true; }
        }

        function chavePrevia() {
            var entrada = String(campo.value || '').trim();
            var mascarado = ehMascara();
            var nome = campoNome ? campoNome.value.trim() : '';

            if (mascarado) {
                return digitos(entrada).length === 6 && nome.length >= 5 ? entrada + '|' + nome : '';
            }

            var d = digitos(entrada);
            return (d.length === 11 || d.length === 14) ? d : '';
        }

        async function pedirPrevia(imediata) {
            var chave = chavePrevia();

            if (!chave) { esconderPrevia(); return; }
            if (chave === previaDe && previaAtual) { return; }

            previaDe = chave;

            if (previaEmVoo) { previaEmVoo.abort(); }
            previaEmVoo = new AbortController();

            if (painel) { painel.hidden = true; }
            mostrarEsqueleto();

            var partes = chave.split('|');
            var url = '/app/investigacao/previa?documento=' + encodeURIComponent(partes[0])
                + (partes[1] ? '&nome=' + encodeURIComponent(partes[1]) : '');

            try {
                var resposta = await fetch(url, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: previaEmVoo.signal,
                });
                var dados = await resposta.json();

                esconderEsqueleto();

                if (!dados || !dados.success) {
                    esconderPrevia();
                    return;
                }

                previaAtual = dados;
                desenharPrevia(dados);
                atualizarIdentificacao();
            } catch (e) {
                if (e.name === 'AbortError') { return; }
                esconderEsqueleto();
                esconderPrevia();
            }

            if (imediata !== true) { return; }
        }

        function plural(n, um, muitos) {
            return n + ' ' + (n === 1 ? um : muitos);
        }

        function desenharPrevia(d) {
            if (!painel) { return; }

            var semNome = !d.nome;

            painel.querySelector('[data-previa-tipo]').textContent = d.mascarado ? '?' : d.tipo_pessoa;
            painel.querySelector('[data-previa-nome]').textContent = d.nome || d.documento_formatado;
            // Sem nome, o título JÁ é o documento: repeti-lo embaixo imprimia o mesmo número duas
            // vezes, uma sobre a outra.
            painel.querySelector('[data-previa-documento]').textContent = semNome ? '' : d.documento_formatado;

            var extras = [];
            if (d.situacao) { extras.push(d.situacao); }
            if (d.local) { extras.push(d.local); }
            if (d.cadastro) { extras.push(d.cadastro.rotulo); }
            if (d.mascarado) { extras.push('identidade provisória'); }
            if (semNome && !d.cadastro) { extras.push('documento ainda não consultado nesta conta'); }
            painel.querySelector('[data-previa-extra]').textContent = extras.length
                ? (semNome ? '' : '· ') + extras.join(' · ')
                : '';

            var estado = painel.querySelector('[data-previa-estado]');
            estado.hidden = !d.investigacao_id;
            if (d.investigacao_id) { estado.textContent = 'Você já tem um quadro deste alvo'; }

            var abrir = painel.querySelector('[data-previa-abrir]');
            abrir.textContent = d.investigacao_id ? 'Reabrir canvas' : 'Abrir canvas';

            // Revelar ANTES de desenhar: a miniatura escolhe a geometria pela largura real do
            // bloco, e um elemento `hidden` mede 0 — a figura larga saía sempre, ilegível no
            // celular.
            painel.hidden = false;

            desenharNumeros(d);
            desenharMiniatura(d);
            desenharPassos(d);

            var rodape = painel.querySelector('[data-previa-rodape]');
            var avisos = [];
            if (d.truncado) { avisos.push('A rede é grande e a prévia foi cortada, o quadro mostra o resto.'); }
            if (d.mascarado) {
                avisos.push('Máscara + nome não identificam um CPF: tudo aqui é indício, e nada vira cadastro.');
            }
            rodape.hidden = !avisos.length;
            rodape.textContent = avisos.join(' ');
        }

        function desenharNumeros(d) {
            var c = d.contagens || {};
            var tipos = d.bens_por_tipo || [];
            // Um tipo só não precisa repetir o número que já está do lado ("18 · 18 imóvel
            // urbano"); dois ou mais viram a repartição, que é a informação nova.
            var bensDetalhe = tipos.length === 1
                ? 'só ' + tipos[0].rotulo.toLowerCase()
                : tipos.slice(0, 3).map(function (b) { return b.total + ' ' + b.rotulo.toLowerCase(); }).join(', ');

            var linhas = [
                { valor: c.empresas || 0, um: 'empresa ligada', muitos: 'empresas ligadas', detalhe: '' },
                { valor: c.bens || 0, um: 'bem localizado', muitos: 'bens localizados', detalhe: bensDetalhe },
                { valor: c.pessoas || 0, um: 'pessoa identificada', muitos: 'pessoas identificadas', detalhe: '' },
                {
                    valor: c.hipoteses || 0, um: 'sócio só com máscara', muitos: 'sócios só com máscara',
                    detalhe: 'CPF não identificado',
                },
                {
                    valor: c.informacoes || 0, um: 'telefone, e-mail ou endereço',
                    muitos: 'telefones, e-mails e endereços', detalhe: '',
                },
            ];

            painel.querySelector('[data-previa-numeros]').innerHTML = linhas.map(function (l) {
                return '<div class="invl-numero' + (l.valor ? '' : ' is-zero') + '">'
                    + '<span class="invl-numero-valor">' + l.valor + '</span>'
                    + '<span class="invl-numero-rotulo">' + esc(l.valor === 1 ? l.um : l.muitos)
                    + (l.valor && l.detalhe ? '<br><span class="invl-numero-detalhe">' + esc(l.detalhe) + '</span>' : '')
                    + '</span></div>';
            }).join('');
        }

        var COR_CLASSE = {
            raiz: { fundo: '#1e4679', borda: '#1e4679', texto: '#ffffff' },
            empresa: { fundo: '#e2f3f0', borda: '#7fc2b6', texto: '#0f766e' },
            pessoa: { fundo: '#e7eefa', borda: '#93b0d6', texto: '#1e4679' },
            bem: { fundo: '#eef6ee', borda: '#9dc79d', texto: '#2f6b32' },
            hipotese: { fundo: '#fef3c7', borda: '#e3b95f', texto: '#92400e' },
            informacao: { fundo: '#ffffff', borda: '#cbd5e1', texto: '#475569' },
        };

        // Régua de texto da miniatura: um canvas só para todas as medidas — o contexto guarda a
        // fonte entre chamadas, e criar um por rótulo custaria mais que o desenho inteiro.
        var FAMILIA_MINI = 'Inter, ui-sans-serif, system-ui, sans-serif';
        var reguaMini = null;

        function medirMini(texto, tamanho, peso) {
            if (reguaMini === null) {
                var tela = document.createElement('canvas');
                reguaMini = tela.getContext ? tela.getContext('2d') : false;
            }

            // Sem canvas (contexto negado): 0.62em por caractere é o pior caso de maiúscula nesta
            // família — erra para o lado de cortar cedo, nunca de vazar para fora do card.
            if (!reguaMini) { return texto.length * tamanho * 0.62; }

            reguaMini.font = peso + ' ' + tamanho + 'px ' + FAMILIA_MINI;

            return reguaMini.measureText(texto).width;
        }

        function encurtarMini(texto, tamanho, peso, limite) {
            texto = String(texto === null || texto === undefined ? '' : texto);

            if (texto === '' || medirMini(texto, tamanho, peso) <= limite) { return texto; }

            var corte = texto.length;
            while (corte > 1 && medirMini(texto.slice(0, corte) + '…', tamanho, peso) > limite) { corte--; }

            return texto.slice(0, corte).replace(/[\s,.;:–-]+$/, '') + '…';
        }

        /** Onde a reta que sai de `p` na direção (dx, dy) cruza a borda do card, com folga. */
        function bordaMini(p, meiaL, meiaA, dx, dy, folga) {
            var t = Infinity;

            if (dx !== 0) { t = Math.min(t, (meiaL + folga) / Math.abs(dx)); }
            if (dy !== 0) { t = Math.min(t, (meiaA + folga) / Math.abs(dy)); }

            return isFinite(t) ? { x: p.x + dx * t, y: p.y + dy * t } : { x: p.x, y: p.y };
        }

        // Ordem fixa: o verbete muda de figura para figura conforme a amostra, e ler a mesma
        // legenda em ordem diferente a cada alvo cansa quem compara dois quadros.
        var ORDEM_CLASSE = ['empresa', 'pessoa', 'bem', 'hipotese', 'informacao'];
        var NOME_CLASSE = {
            empresa: 'Empresa', pessoa: 'Pessoa', bem: 'Bem',
            hipotese: 'Hipótese', informacao: 'Informação',
        };

        /**
         * A miniatura da rede em SVG puro, em dois desenhos.
         *
         * **Largo:** anéis concêntricos a partir da raiz, com a profundidade medida sobre as
         * arestas da amostra e o filho pendurado no ÂNGULO DO PAI. É o que faz a figura PARECER
         * com o quadro (a empresa perto do alvo, o telefone pendurado na empresa) em vez de virar
         * uma nuvem de pontos sem hierarquia. Espalhar o anel externo por igual, como antes, jogava
         * o telefone da construtora no lado oposto a ela e cruzava a figura inteira de arestas.
         *
         * **Estreito:** camadas empilhadas, duas por linha, cada filho na ordem do pai da linha de
         * cima. Anel não cabe em 340 px de viewBox — dois cards em lados opostos da raiz se
         * sobrepõem a ela, e nenhuma repulsão resolve isso porque a raiz é fixa.
         *
         * Quatro regras valem nos dois desenhos:
         *
         * 1. **O rótulo é cortado por PIXEL, não por contagem de caractere.** "MARCOS ANTONIO
         *    SILVEIRA" cabia nos 21 caracteres do corte antigo e vazava ~40 px para fora do card:
         *    em maiúscula cada letra mede quase o dobro de um "i". O corte mede na MESMA fonte que
         *    o SVG declara — por isso a família vai escrita no `<svg>`, e não herdada.
         * 2. **Card de duas linhas.** A segunda é o `sub` que o servidor já manda e o desenho
         *    jogava fora dentro do `<title>`: CNPJ, "Imóvel · São Paulo/SP", "Sócia · 40%". Sem
         *    ela, dois cards verdes ("Matrícula 12562", "Matrícula 21916") não dizem NADA sobre o
         *    que a rede achou — e tooltip não existe no celular.
         * 3. **A aresta para na borda do card**, não no centro. Linha até o centro entrava por
         *    baixo do retângulo e reaparecia do outro lado, lendo como vínculo com o card errado.
         * 4. **A qualificação do vínculo entra no card da pessoa**, não na aresta. Escrever
         *    "Sócio-Administrador" sobre a reta foi a primeira tentativa e morreu na medição: com
         *    dez cards e repulsão, o vão livre entre dois deles ficou em 10–51 px contra 98 px de
         *    texto — nenhuma etiqueta cabia sem cobrir card vizinho. No card ela sempre cabe, e
         *    quem escolhe a segunda linha por classe está no `segunda` lá embaixo.
         */
        function desenharMiniatura(d) {
            var alvo = painel.querySelector('[data-previa-mini]');
            var legenda = alvo.querySelector('.invl-mini-legenda');
            var nos = (d.amostra && d.amostra.nos) || [];
            var arestas = (d.amostra && d.amostra.arestas) || [];

            alvo.innerHTML = '';

            if (nos.length <= 1) {
                var vazio = document.createElement('p');
                vazio.className = 'invl-mini-vazio';
                vazio.innerHTML = 'Este documento ainda não tem rede desenhável.<br>'
                    + 'O quadro abre com o alvo sozinho, os vínculos aparecem conforme você consulta.';
                alvo.appendChild(vazio);
                alvo.appendChild(legenda);
                return;
            }

            // A geometria sai da largura REAL do bloco. O SVG é escalado pelo navegador: a caixa
            // larga (680 px de viewBox) espremida em 350 px de tela renderiza o rótulo a ~5 px,
            // ilegível. Por isso o painel é revelado ANTES de desenhar — elemento `hidden` mede 0.
            var estreito = (alvo.clientWidth || 700) < 560;

            if (estreito && nos.length > 9) {
                // Corta pelo fim da amostra, que já vem em rodízio por classe: o que sai é o
                // excedente da classe mais numerosa, nunca a variedade.
                var mantidos = {};
                nos = nos.slice(0, 9);
                nos.forEach(function (no) { mantidos[no.id] = true; });
                arestas = arestas.filter(function (a) { return mantidos[a.de] && mantidos[a.para]; });
            }

            var mapaNo = {};
            nos.forEach(function (no) { mapaNo[no.id] = no; });

            // Aresta repetida (ida e volta, ou duas qualificações do mesmo par) desenha duas retas
            // sobrepostas e imprime o rótulo em cima de si mesmo.
            var jaVista = {};
            arestas = arestas.filter(function (a) {
                if (!mapaNo[a.de] || !mapaNo[a.para] || a.de === a.para) { return false; }

                var chave = a.de < a.para ? a.de + ' ' + a.para : a.para + ' ' + a.de;
                if (jaVista[chave]) { return false; }
                jaVista[chave] = true;

                return true;
            });

            var L = estreito ? 340 : 680;
            var A = estreito ? 400 : 300;
            var cx = L / 2, cy = A / 2;

            // Card baixo de propósito: a miniatura divide a faixa com a coluna de números e com
            // os passos, e cada pixel a mais aqui empurra o botão "Abrir canvas" para fora da
            // primeira dobra no notebook de 13".
            var card = estreito
                ? { l: 152, a: 36, rotulo: 11, sub: 9, raizL: 236, raizA: 40, raizRotulo: 12 }
                : { l: 156, a: 34, rotulo: 10.5, sub: 8.5, raizL: 194, raizA: 38, raizRotulo: 11.5 };

            function medidaDe(no) {
                return no && no.classe === 'raiz'
                    ? { l: card.raizL, a: card.raizA }
                    : { l: card.l, a: card.a };
            }

            var vizinhos = {};
            arestas.forEach(function (a) {
                (vizinhos[a.de] = vizinhos[a.de] || []).push(a.para);
                (vizinhos[a.para] = vizinhos[a.para] || []).push(a.de);
            });

            // Largura primeiro a partir da raiz: nó sem caminho até ela cai no anel externo, que
            // é honesto — ele existe na rede, mas a amostra não trouxe a ligação. A BFS também
            // guarda o PAI de cada nó, que é o que ancora o filho perto de quem o trouxe.
            var raiz = nos[0].id;
            var nivel = {}; nivel[raiz] = 0;
            var paiDe = {};
            var fila = [raiz];
            while (fila.length) {
                var atual = fila.shift();
                (vizinhos[atual] || []).forEach(function (v) {
                    if (nivel[v] === undefined) {
                        nivel[v] = nivel[atual] + 1;
                        paiDe[v] = atual;
                        fila.push(v);
                    }
                });
            }

            function camadaDe(no) {
                return no.id === raiz ? 0 : (nivel[no.id] === undefined ? 2 : nivel[no.id]);
            }

            // Vínculo de cada nó com quem o trouxe: é o que vira a segunda linha do card das
            // pessoas e empresas. `paiDe` só existe depois da BFS, por isso a volta é aqui.
            var vinculoDe = {};
            arestas.forEach(function (a) {
                if (!a.rotulo) { return; }
                if (paiDe[a.para] === a.de) { vinculoDe[a.para] = a.rotulo; }
                if (paiDe[a.de] === a.para) { vinculoDe[a.de] = a.rotulo; }
            });

            var pos = {};

            if (estreito) {
                var camadas = {};
                nos.forEach(function (no) {
                    var n = camadaDe(no);
                    (camadas[n] = camadas[n] || []).push(no);
                });

                var y = 5;
                var meia = card.l / 2 + 4;
                var ordemNaLinha = {};
                ordemNaLinha[raiz] = 0;

                Object.keys(camadas).sort(function (a, b) { return a - b; }).forEach(function (chave) {
                    var itens = camadas[chave];

                    // Sem esta ordenação a camada sai na ordem da amostra e o filho nasce embaixo
                    // de um tio: a reta atravessa a linha inteira para achar o pai do outro lado.
                    itens.sort(function (a, b) {
                        var pa = ordemNaLinha[paiDe[a.id]], pb = ordemNaLinha[paiDe[b.id]];

                        return (pa === undefined ? 99 : pa) - (pb === undefined ? 99 : pb);
                    });
                    itens.forEach(function (no, i) { ordemNaLinha[no.id] = i; });

                    for (var i = 0; i < itens.length; i += 2) {
                        var linha = itens.slice(i, i + 2);
                        var alturaLinha = 0;

                        linha.forEach(function (no) { alturaLinha = Math.max(alturaLinha, medidaDe(no).a); });
                        linha.forEach(function (no, j) {
                            pos[no.id] = {
                                x: linha.length === 1 ? cx : (j === 0 ? cx - meia : cx + meia),
                                y: y + alturaLinha / 2,
                            };
                        });

                        y += alturaLinha + 20;
                    }

                    y += 8;
                });

                A = y - 8 + 2;
            } else {
                pos[raiz] = { x: cx, y: cy };

                var aneis = {};
                nos.forEach(function (no) {
                    var n = camadaDe(no);
                    if (n === 0) { return; }
                    (aneis[n] = aneis[n] || []).push(no);
                });

                var angulo = {};
                var internos = aneis[1] || [];

                internos.forEach(function (no, i) {
                    var ang = (i / internos.length) * Math.PI * 2 - Math.PI / 2;
                    angulo[no.id] = ang;
                    pos[no.id] = { x: cx + 174 * Math.cos(ang), y: cy + 78 * Math.sin(ang) };
                });

                var externos = [];
                Object.keys(aneis).forEach(function (chave) {
                    if (parseInt(chave, 10) >= 2) { externos = externos.concat(aneis[chave]); }
                });

                // Filho no ângulo do pai: o telefone da construtora sai atrás da construtora, e não
                // do outro lado da figura. Irmãos abrem em leque de 0,42 rad em torno desse eixo.
                var porPai = {};
                externos.forEach(function (no) {
                    var pai = paiDe[no.id];
                    var chave = (pai !== undefined && angulo[pai] !== undefined) ? pai : ' orfaos';
                    (porPai[chave] = porPai[chave] || []).push(no);
                });

                Object.keys(porPai).forEach(function (chave) {
                    var filhos = porPai[chave];
                    var base = chave === ' orfaos' ? null : angulo[chave];

                    filhos.forEach(function (no, i) {
                        // Órfão (sem caminho até a raiz na amostra) não tem eixo: espalha no anel
                        // externo com meia-volta de defasagem, senão empilha na coluna do interno.
                        var ang = base === null
                            ? ((i + 0.5) / filhos.length) * Math.PI * 2 - Math.PI / 2
                            : base + (i - (filhos.length - 1) / 2) * 0.42;

                        angulo[no.id] = ang;
                        pos[no.id] = { x: cx + 252 * Math.cos(ang), y: cy + 118 * Math.sin(ang) };
                    });
                });

                // Os anéis por si só não impedem colisão: um nó de nível 2 pendurado numa empresa
                // cai ao lado dela e os dois cards se sobrepõem — foi o que aconteceu com "LENITA
                // DE CAMPOS" sobre "Matrícula 12562". Poucas passadas de repulsão resolvem para a
                // dezena de cards da amostra e mantêm o desenho previsível (sem física).
                var ids = nos.map(function (no) { return no.id; });

                for (var passada = 0; passada < 60; passada++) {
                    var mexeu = false;

                    for (var a = 0; a < ids.length; a++) {
                        for (var b = a + 1; b < ids.length; b++) {
                            var p1 = pos[ids[a]], p2 = pos[ids[b]];
                            if (!p1 || !p2) { continue; }

                            var m1 = medidaDe(mapaNo[ids[a]]), m2 = medidaDe(mapaNo[ids[b]]);
                            var folgaX = (m1.l + m2.l) / 2 + 10, folgaY = (m1.a + m2.a) / 2 + 8;
                            var dx = p2.x - p1.x, dy = p2.y - p1.y;
                            var sobraX = folgaX - Math.abs(dx), sobraY = folgaY - Math.abs(dy);

                            if (sobraX <= 0 || sobraY <= 0) { continue; }

                            mexeu = true;
                            // Empurra pelo eixo de MENOR sobreposição: mover no outro desmontaria
                            // o anel inteiro para resolver um encosto de poucos pixels.
                            if (sobraX / folgaX < sobraY / folgaY) {
                                var passoX = (sobraX / 2 + 1) * (dx < 0 ? -1 : 1);
                                if (ids[a] !== raiz) { p1.x -= passoX; }
                                if (ids[b] !== raiz) { p2.x += passoX; }
                            } else {
                                var passoY = (sobraY / 2 + 1) * (dy < 0 ? -1 : 1);
                                if (ids[a] !== raiz) { p1.y -= passoY; }
                                if (ids[b] !== raiz) { p2.y += passoY; }
                            }
                        }
                    }

                    if (!mexeu) { break; }
                }

                ids.forEach(function (id) {
                    if (!pos[id]) { return; }
                    var m = medidaDe(mapaNo[id]);
                    pos[id].x = limitar(pos[id].x, m.l / 2 + 4, L - m.l / 2 - 4);
                    pos[id].y = limitar(pos[id].y, m.a / 2 + 6, A - m.a / 2 - 6);
                });
            }

            var linhas = arestas.map(function (a) {
                var p1 = pos[a.de], p2 = pos[a.para];
                if (!p1 || !p2) { return ''; }

                var m1 = medidaDe(mapaNo[a.de]), m2 = medidaDe(mapaNo[a.para]);
                var dx = p2.x - p1.x, dy = p2.y - p1.y;
                if (dx === 0 && dy === 0) { return ''; }

                var q1 = bordaMini(p1, m1.l / 2, m1.a / 2, dx, dy, 1.5);
                var q2 = bordaMini(p2, m2.l / 2, m2.a / 2, -dx, -dy, 1.5);

                // Cards encostados: a borda de um cai ALÉM da borda do outro e a reta sai invertida,
                // desenhando um traço que aponta para fora dos dois. Melhor não desenhar nada.
                if ((q2.x - q1.x) * dx + (q2.y - q1.y) * dy <= 0) { return ''; }

                return '<line x1="' + q1.x.toFixed(1) + '" y1="' + q1.y.toFixed(1) + '" x2="' + q2.x.toFixed(1)
                    + '" y2="' + q2.y.toFixed(1) + '" stroke="#b9c7d6" stroke-width="1.4" stroke-linecap="round"/>';
            }).join('');

            // Rótulo de vínculo é enfeite caro: só entra onde a reta é longa o bastante para caber
            // o texto sem encostar nos dois cards, e no máximo cinco por figura — acima disso a
            // miniatura vira um muro de palavras de 8 px e some a rede, que é o assunto dela.
            var cards = nos.map(function (no) {
                var p = pos[no.id];
                if (!p) { return ''; }

                var cor = COR_CLASSE[no.classe] || COR_CLASSE.informacao;
                var m = medidaDe(no);
                var ehRaiz = no.classe === 'raiz';
                var tamRotulo = ehRaiz ? card.raizRotulo : card.rotulo;
                var peso = ehRaiz ? '700' : '600';
                var limite = m.l - 18;
                var rotulo = encurtarMini(no.rotulo || '', tamRotulo, peso, limite);
                // PESSOA e HIPÓTESE: a qualificação vence o documento — "Sócio-Administrador" no
                // card de alguém pendurado numa empresa se lê sozinho, e é o que separa sócio de
                // laranja. EMPRESA fica com o CNPJ: ali o vínculo é o papel do ALVO dentro dela, e
                // escrito no card da empresa leria como se a empresa fosse a sócia. BEM e
                // INFORMAÇÃO ficam com o `sub` — "Imóvel · Santos/SP" diz mais que "Proprietária".
                var segunda = (no.classe === 'pessoa' || no.classe === 'hipotese')
                    ? (vinculoDe[no.id] || no.sub || '')
                    : (no.sub || vinculoDe[no.id] || '');
                var sub = encurtarMini(segunda, card.sub, '500', limite);
                var x = p.x - m.l / 2, y = p.y - m.a / 2;
                var tracejado = no.classe === 'hipotese' ? ' stroke-dasharray="4 2.5"' : '';

                // Halo da raiz: o alvo tem de ser achável de relance numa figura de onze cards, e
                // só a cor de fundo não bastava contra o fundo pontilhado claro.
                var halo = ehRaiz
                    ? '<rect x="' + (x - 3.5).toFixed(1) + '" y="' + (y - 3.5).toFixed(1) + '" width="' + (m.l + 7)
                        + '" height="' + (m.a + 7) + '" rx="10.5" fill="none" stroke="#1e4679"'
                        + ' stroke-opacity=".18" stroke-width="3"/>'
                    : '';

                var texto = sub
                    ? '<text x="' + p.x.toFixed(1) + '" y="' + (p.y - 2).toFixed(1) + '" text-anchor="middle" font-size="'
                        + tamRotulo + '" font-weight="' + peso + '" fill="' + cor.texto + '">' + esc(rotulo) + '</text>'
                        + '<text x="' + p.x.toFixed(1) + '" y="' + (p.y + 9.5).toFixed(1) + '" text-anchor="middle" font-size="'
                        + card.sub + '" font-weight="500" fill="' + cor.texto + '" fill-opacity="' + (ehRaiz ? '.78' : '.72')
                        + '">' + esc(sub) + '</text>'
                    : '<text x="' + p.x.toFixed(1) + '" y="' + (p.y + tamRotulo / 3).toFixed(1)
                        + '" text-anchor="middle" font-size="' + tamRotulo + '" font-weight="' + peso
                        + '" fill="' + cor.texto + '">' + esc(rotulo) + '</text>';

                var titulo = [no.rotulo, no.sub, vinculoDe[no.id]].filter(function (parte) {
                    return parte;
                }).join(' - ');

                return '<g><title>' + esc(titulo) + '</title>' + halo
                    + '<rect x="' + x.toFixed(1) + '" y="' + y.toFixed(1) + '" width="' + m.l + '" height="' + m.a
                    + '" rx="8" fill="' + cor.fundo + '" stroke="' + cor.borda + '" stroke-width="1.3"' + tracejado + '/>'
                    + texto + '</g>';
            }).join('');

            alvo.insertAdjacentHTML('afterbegin',
                '<svg viewBox="0 0 ' + L + ' ' + A.toFixed(0) + '" preserveAspectRatio="xMidYMid meet" role="img" '
                + 'font-family="' + FAMILIA_MINI + '" '
                + 'aria-label="Miniatura da rede com ' + nos.length + ' pontos">'
                + linhas + cards + '</svg>');

            // Cor sem verbete é enigma: cinco tons de card e nada na tela dizendo qual é bem e qual
            // é hipótese. Só entram as classes que a figura realmente desenhou.
            var presentes = ORDEM_CLASSE.filter(function (classe) {
                return nos.some(function (no) { return no.classe === classe; });
            });

            if (presentes.length > 1) {
                alvo.insertAdjacentHTML('beforeend', '<ul class="invl-mini-classes">'
                    + presentes.map(function (classe) {
                        var cor = COR_CLASSE[classe];

                        return '<li><span class="invl-mini-ponto" style="background:' + cor.fundo
                            + ';border-color:' + cor.borda + '"></span>' + esc(NOME_CLASSE[classe]) + '</li>';
                    }).join('') + '</ul>');
            }

            alvo.appendChild(legenda);

            larguraDesenhada = alvo.clientWidth;

            var sobrando = (d.contagens.total || 0) - (nos.length - 1);
            legenda.textContent = sobrando > 0
                ? 'Amostra de ' + (nos.length - 1) + ' pontos: mais ' + sobrando + ' no quadro'
                : 'Miniatura da rede: o quadro real é arrastável';
        }

        /**
         * Girar o celular troca o desenho, não só a escala.
         *
         * A geometria é escolhida UMA vez, pela largura do bloco no momento do desenho: virar o
         * aparelho em retrato com a figura larga já pronta deixava um viewBox de 680 px espremido
         * em 350 px de tela, com rótulo a 5 px — o mesmo defeito que a escolha por largura existe
         * para evitar. Redesenhar só quando a largura MUDA DE FAIXA (larga ↔ estreita) ou muda
         * mais de 40 px: o teclado virtual do Android dispara `resize` a cada tecla, e refazer a
         * figura a cada uma delas custaria mais que o desenho inteiro.
         */
        var larguraDesenhada = 0;
        var resizeEm = null;

        function redesenharSePreciso() {
            if (resizeEm !== null) { clearTimeout(resizeEm); }

            resizeEm = setTimeout(function () {
                resizeEm = null;

                if (!previaAtual || !painel || painel.hidden) { return; }

                var largura = painel.querySelector('[data-previa-mini]').clientWidth;
                if (largura === 0) { return; }

                var trocouFaixa = (largura < 560) !== (larguraDesenhada < 560);

                if (trocouFaixa || Math.abs(largura - larguraDesenhada) > 40) {
                    desenharMiniatura(previaAtual);
                }
            }, 180);
        }

        function desenharPassos(d) {
            var bloco = painel.querySelector('[data-previa-passos]');
            var lista = painel.querySelector('[data-previa-passos-lista]');
            var passos = d.proximos_passos || [];

            bloco.hidden = !passos.length;

            lista.innerHTML = passos.map(function (p) {
                var incluso = Number(p.preco || 0) <= 0;

                return '<span class="invl-passo' + (incluso ? ' is-gratis' : '')
                    + (p.disponivel ? '' : ' is-indisponivel') + '">'
                    + esc(p.titulo) + ' ' + precoPlanoHtml(p) + '</span>';
            }).join('');
        }

        // ── Abrir ─────────────────────────────────────────────────────────

        async function abrir() {
            var entrada = String(campo.value || '').trim();
            var documento = digitos(entrada);
            var mascarado = ehMascara();
            var nome = campoNome ? campoNome.value.trim() : '';

            // O quadro já existente é reaberto direto: o POST devolveria a mesma URL depois de uma
            // ida ao servidor que a prévia já fez.
            if (previaAtual && previaAtual.investigacao_id && chavePrevia() === previaDe) {
                irPara('/app/investigacao/' + previaAtual.investigacao_id);
                return;
            }

            if (entrada === '') {
                mostrarErro(MODOS[modo].vazio);
                campo.focus();
                return;
            }

            // 🔴 Semente ANTES do teste de documento. `(67) 99999-9999` tem 11 dígitos e caía como
            // CPF inválido; `ABC1D23` tem quatro dígitos e caía no "informe o nome completo". O
            // `detectarSemente` já devolve `null` para 11 dígitos sem separador (CPF colado),
            // então documento nenhum é desviado para cá.
            if (!mascarado && detectarSemente(entrada)) {
                mostrarErro('');
                abrirModalNome();
                return;
            }

            if (mascarado && documento.length !== 6) {
                mostrarErro('Use a máscara publicada pela Receita: ***123456**.');
                campo.focus();
                return;
            }

            if (mascarado && nome.length < 5) {
                mostrarErro('Informe o nome civil completo para separar pessoas que compartilham a máscara.');
                if (campoNome) { campoNome.focus(); }
                return;
            }

            if (!mascarado && documento.length !== 11 && documento.length !== 14) {
                // 🔴 Texto que não é documento NÃO é mais erro: é o caso de quem só tem o nome, e
                // agora ele tem caminho. A frase antiga ("informe um CPF completo…") mandava o
                // usuário fazer o que ele acabou de dizer que não consegue — e a saída ficava numa
                // linha abaixo, que ninguém lê depois de levar um erro em vermelho no topo.
                if (podeAbrirPorNome(entrada)) {
                    mostrarErro('');
                    abrirModalNome();
                    return;
                }

                // Na entrada de telefone, placa ou e-mail, o erro fala do formato DELA.
                if (ehTipoSemente(modo) && PORTAS_MODAL[modo]) {
                    mostrarErro(PORTAS_MODAL[modo].invalido);
                    campo.focus();
                    return;
                }

                // Uma palavra continua sendo erro, e por motivo de origem: tanto o bot quanto o
                // dump exigem nome completo — com uma palavra só a busca devolve meio país e
                // queima a chamada paga.
                mostrarErro(pareceDocumento(entrada)
                    ? 'Não reconhecemos este número. Use um CPF (11 dígitos), um CNPJ (14), a máscara ***123456** '
                        + 'ou um telefone com DDD, como (67) 99999-9999.'
                    : 'Informe o nome completo (pelo menos duas palavras), um CPF/CNPJ, um telefone com DDD, '
                        + 'uma placa (ABC1D23) ou um e-mail.');
                campo.focus();
                return;
            }

            mostrarErro('');
            marcarErroCampo(null);
            botao.disabled = true;
            botao.textContent = 'Abrindo…';

            var identVisivel = ident && !ident.hidden;

            try {
                var dados = await postJson('/app/investigacao', {
                    documento: mascarado ? entrada : documento,
                    nome: mascarado ? nome : (identVisivel && identNome ? identNome.value.trim() || null : null),
                    nascimento: identVisivel && identNascimento ? identNascimento.value || null : null,
                    finalidade: identVisivel && identFinalidade ? identFinalidade.value.trim() || null : null,
                });
                irPara(dados.url);
            } catch (e) {
                mostrarErro(e.message);
                // O servidor diz QUAL campo faltou. Sem isto, uma recusa de finalidade acendia uma
                // frase no topo e deixava o usuário procurando onde, num bloco de três campos.
                if (ident && e.campo) {
                    ident.hidden = false;

                    // O bloco da finalidade pode estar fechado pelo gate do nome. Recusa apontando
                    // para um campo invisível deixa a frase vermelha no topo sem lugar para agir.
                    if (e.campo === 'finalidade' && identFinalidadeBloco) { identFinalidadeBloco.hidden = false; }

                    marcarErroCampo(e.campo === 'finalidade' ? identFinalidade : identNome);
                }
                botao.disabled = false;
                atualizarStatus();
            }
        }

        /**
         * Descobre nome e nascimento a partir do CPF — o passo pago que existe para o campo de nome
         * deixar de ser um muro.
         *
         * 🔴 Cobra. Por isso a finalidade é conferida ANTES do pedido: o servidor recusaria de
         * qualquer forma (é ele quem manda), mas gastar uma ida à rede para descobrir o que a tela
         * já sabe é atrito à toa. A chave de idempotência sobrevive à tentativa: repetir depois de
         * um erro de rede devolve o mesmo resultado sem uma segunda cobrança.
         */
        var chaveDescoberta = null;

        async function descobrirIdentidade() {
            if (!botaoDescobrir || !identNome) { return; }

            var documento = digitos(String(campo.value || ''));
            var finalidade = identFinalidade ? identFinalidade.value.trim() : '';

            if (documento.length !== 11) {
                mostrarErro('A descoberta parte de um CPF inteiro.');
                return;
            }

            if (finalidade.length < FINALIDADE_MIN) {
                mostrarErro('Descreva a finalidade desta investigação antes de buscar dados pessoais.');
                marcarErroCampo(identFinalidade);
                return;
            }

            if (!chaveDescoberta) {
                chaveDescoberta = (window.crypto && window.crypto.randomUUID)
                    ? window.crypto.randomUUID()
                    : String(Date.now()) + Math.random().toString(16).slice(2, 12);
            }

            mostrarErro('');
            marcarErroCampo(null);
            var rotulo = botaoDescobrir.innerHTML;
            botaoDescobrir.disabled = true;
            botaoDescobrir.textContent = 'Consultando…';

            try {
                var dados = await postJson('/app/investigacao/identidade', {
                    documento: documento,
                    finalidade: finalidade,
                    idempotency_key: chaveDescoberta,
                    preco_confirmado: Number(botaoDescobrir.dataset.preco || 0),
                });
                if (dados.oferta) {
                    botaoDescobrir.dataset.preco = dados.oferta.preco;
                    botaoDescobrir.innerHTML = rotulo;
                    botaoDescobrir.querySelector('.invl-preco-selo').innerHTML = precoPlanoHtml(dados.oferta);
                    rotulo = botaoDescobrir.innerHTML;
                }

                identNome.value = dados.nome || '';
                if (identNascimento && dados.nascimento) { identNascimento.value = dados.nascimento; }
                marcarNascimentoVazio();
                atualizarFinalidade(identEhPf);
                identNome.focus();
            } catch (e) {
                mostrarErro(e.message);
            } finally {
                botaoDescobrir.disabled = false;
                botaoDescobrir.innerHTML = rotulo;
            }
        }

        function irPara(url) {
            // `navigateTo` é o que o `spa.js` expõe; recarga cheia é o fallback e custa o
            // reboot inteiro da área logada.
            if (typeof window.navigateTo === 'function') {
                window.navigateTo(url);
            } else {
                window.location.href = url;
            }
        }

        // ── Ligações ──────────────────────────────────────────────────────

        campo.addEventListener('input', function () {
            var valor = String(campo.value || '');

            // Formatação progressiva conforme a entrada escolhida, e só com o cursor no fim:
            // documento no padrão, telefone e placa nos seus modos. Num nome não se aplica nada —
            // "Ana" viraria nada e travaria a digitação.
            var cursorNoFim = campo.selectionStart === valor.length;
            var formatado = formatarPeloModo(valor);
            if (formatado !== valor && cursorNoFim) { campo.value = formatado; }

            atualizarTipoEntrada();
            mostrarErro('');
            campo.classList.remove('invl-campo-erro');

            var termo = String(campo.value || '').trim();

            clearTimeout(timerBusca);
            clearTimeout(timerPrevia);

            if (termo === '') {
                esconderPrevia();
                atualizarPorNome('', 0);
                if (ehTipoSemente(modo) || modo === 'mascara') {
                    fecharSugestoes();
                } else {
                    timerBusca = setTimeout(function () { buscar(''); }, 120);
                }
                return;
            }

            if (termo.length < 2) {
                fecharSugestoes();
                esconderPrevia();
                return;
            }

            // Máscara não tem o que sugerir: ela não casa com cadastro nenhum (a conta guarda CPF
            // inteiro), e a lista respondia "nada casa com ***233629**" — um erro aparente para
            // uma entrada perfeitamente válida. O caminho dela é o campo de nome ao lado.
            // Telefone, placa e e-mail também: a carteira guarda nome e documento, e a lista
            // responderia "nada casa" para uma entrada válida.
            if (ehMascara() || detectarSemente(termo) || ehTipoSemente(modo)) {
                fecharSugestoes();
            } else {
                timerBusca = setTimeout(function () { buscar(termo); }, 180);
            }
            // A prévia é mais cara que a busca e só faz sentido com documento fechado: 400 ms
            // depois da última tecla evita derivar a rede a cada dígito de um CNPJ.
            timerPrevia = setTimeout(function () { pedirPrevia(false); }, 400);
        }, { signal: sinal });

        if (botaoDescobrir) {
            botaoDescobrir.addEventListener('click', descobrirIdentidade, { signal: sinal });
        }

        if (identNascimento) {
            identNascimento.addEventListener('input', marcarNascimentoVazio, { signal: sinal });
            identNascimento.addEventListener('change', marcarNascimentoVazio, { signal: sinal });
            marcarNascimentoVazio();
        }

        if (identNome) {
            identNome.addEventListener('input', function () { atualizarFinalidade(identEhPf); }, { signal: sinal });
        }

        if (porNome) {
            porNome.addEventListener('click', function (ev) {
                if (ev.target.closest('[data-por-nome-abrir-modal]')) { abrirModalNome(); }
            }, { signal: sinal });
        }

        // Opção do "Comece por": troca a entrada do campo ali mesmo e dá foco. O que já estava
        // escrito fica quando cabe na nova entrada; senão o campo recomeça — como Consultas, onde
        // cada entrada tem campo próprio. Pagar continua exigindo o clique no botão, que abre a
        // confirmação com preço e finalidade.
        var portas = document.getElementById('inv-combo-ajuda');

        function escolherPorta(porta) {
            var chave = porta.getAttribute('data-inv-porta');

            if (portaTrancada(chave)) {
                // Trancada explica em vez de sumir — e não troca a entrada.
                if (statusEl) {
                    statusEl.textContent = 'A busca por ' + rotuloSemente(chave).toLowerCase()
                        + ' está fora do ar agora. Tente de novo mais tarde ou comece por outra entrada.';
                    statusEl.setAttribute('data-tom', 'alerta');
                }
                return;
            }

            var atual = String(campo.value || '').trim();
            var detectado = tipoDetectado(atual);
            var cabe = !atual || detectado === chave || (detectado === 'nome' && chave === 'documento');

            mostrarErro('');
            campo.classList.remove('invl-campo-erro');
            selecionarModo(chave, false);
            if (ehTipoSemente(chave) || chave === 'mascara') { fecharSugestoes(); }

            if (!cabe) {
                campo.value = '';
                fecharSugestoes();
                esconderPrevia();
                atualizarTipoEntrada();
            }

            campo.focus();
        }

        if (portas) {
            portas.addEventListener('click', function (ev) {
                var porta = ev.target.closest('[data-inv-porta]');
                if (porta) { escolherPorta(porta); }
            }, { signal: sinal });

            // Radiogroup: setas andam entre as opções (e escolhem), Home/End vão às pontas.
            portas.addEventListener('keydown', function (ev) {
                var lista = Array.prototype.slice.call(portas.querySelectorAll('[data-inv-porta]'));
                var i = lista.indexOf(document.activeElement);
                if (i === -1) { return; }

                var alvo = null;
                if (ev.key === 'ArrowRight' || ev.key === 'ArrowDown') { alvo = lista[(i + 1) % lista.length]; }
                if (ev.key === 'ArrowLeft' || ev.key === 'ArrowUp') { alvo = lista[(i - 1 + lista.length) % lista.length]; }
                if (ev.key === 'Home') { alvo = lista[0]; }
                if (ev.key === 'End') { alvo = lista[lista.length - 1]; }
                if (!alvo) { return; }

                ev.preventDefault();
                alvo.focus();
                if (!portaTrancada(alvo.getAttribute('data-inv-porta'))) {
                    selecionarModo(alvo.getAttribute('data-inv-porta'), false);
                }
            }, { signal: sinal });
        }

        if (modalNome) {
            // 🔴 Escape registrado UMA vez, no `sinal` do SPA, e guardado pela visibilidade — não
            // adicionado ao abrir e removido ao fechar. Listener de `document` preso a um ciclo de
            // abre/fecha vaza quando a navegação SPA troca a tela com o modal aberto, que é
            // justamente o caso em que ninguém vai chamar o `fechar`.
            document.addEventListener('keydown', function (ev) {
                if (ev.key === 'Escape' && !modalNome.classList.contains('hidden')) {
                    fecharModalNome();
                }
            }, { signal: sinal });

            var entradaPorta = entradaModal();

            if (entradaPorta) {
                entradaPorta.addEventListener('input', function () {
                    if (portaModal === 'placa') {
                        var pos = entradaPorta.selectionStart;
                        entradaPorta.value = entradaPorta.value.toUpperCase();
                        try { entradaPorta.setSelectionRange(pos, pos); } catch (e) { /* tipo sem seleção */ }
                    }
                    // Dado novo, busca nova: a lista e a chave da busca anterior não servem mais.
                    limparCandidatosNome();
                    erroModalNome('');
                    chaveBuscaNome = null;
                    lerEntradaDoModal();
                }, { signal: sinal });

                entradaPorta.addEventListener('keydown', function (ev) {
                    if (ev.key !== 'Enter') { return; }
                    ev.preventDefault();

                    if (!podeConfirmarModal()) { return; }
                    // Semente e pessoa ainda pedem a finalidade: Enter leva até ela antes de cobrar.
                    var exigeFinalidade = tipoPorNome === 'nome' || ehTipoSemente(tipoPorNome);
                    if (exigeFinalidade && porNomeFinalidade
                        && porNomeFinalidade.value.trim().length < FINALIDADE_MIN) {
                        porNomeFinalidade.focus();
                        return;
                    }
                    abrirPorNome();
                }, { signal: sinal });
            }

            if (porNomeFinalidade) {
            }

            modalNome.addEventListener('click', function (ev) {
                var tipo = ev.target.closest('[data-alvo-nome-tipo]');
                if (tipo) { escolherTipoPorNome(tipo.getAttribute('data-alvo-nome-tipo')); return; }

                if (ev.target.closest('[data-alvo-nome-confirmar]')) { abrirPorNome(); return; }
                if (ev.target.closest('[data-alvo-nome-fechar]')) { fecharModalNome(); return; }

                var escolha = ev.target.closest('[data-alvo-nome-escolher]');
                if (escolha) { definirAlvoDoModal(escolha); return; }

                var atalho = ev.target.closest('[data-alvo-nome-ir]');
                if (atalho) { irPara(atalho.getAttribute('data-alvo-nome-ir')); return; }

                // Clique no véu fecha. O alvo é o próprio contêiner de fundo, nunca o cartão.
                if (ev.target === modalNome) { fecharModalNome(); }
            }, { signal: sinal });
        }

        campo.addEventListener('keydown', function (ev) {
            var aberta = caixa && !caixa.hidden && sugestoes.length;

            if (ev.key === 'ArrowDown' && aberta) {
                ev.preventDefault();
                marcarAtivo((ativo + 1) % sugestoes.length);
                return;
            }
            if (ev.key === 'ArrowUp' && aberta) {
                ev.preventDefault();
                marcarAtivo((ativo - 1 + sugestoes.length) % sugestoes.length);
                return;
            }
            if (ev.key === 'Escape' && aberta) {
                ev.preventDefault();
                fecharSugestoes();
                return;
            }
            if (ev.key === 'Enter') {
                ev.preventDefault();
                if (aberta && ativo >= 0) { escolher(sugestoes[ativo]); return; }
                abrir();
            }
        }, { signal: sinal });

        campo.addEventListener('blur', function () {
            // Atraso para o `mousedown` da opção chegar antes do fechamento em navegadores que
            // disparam `blur` primeiro. Voltar pelo botão da carteira cancela o fechamento antigo.
            setTimeout(function () {
                if (document.activeElement !== campo && document.activeElement !== verTodos) {
                    fecharSugestoes();
                }
            }, 120);
        }, { signal: sinal });

        campo.addEventListener('focus', function () {
            var termo = String(campo.value || '').trim();
            if (ehMascara() || sugestoes.length) { return; }
            // Telefone, placa, e-mail e máscara não casam com a carteira — e no celular a lista
            // aberta cobria o botão logo abaixo do campo. "Ver minha carteira" continua abrindo.
            if (ehTipoSemente(modo) || modo === 'mascara') { return; }
            // Campo vazio abre a carteira: é a diferença entre um formulário e um ponto de partida.
            if (termo === '' || termo.length >= 2) { buscar(termo); }
        }, { signal: sinal });

        if (verTodos) {
            verTodos.addEventListener('mousedown', function (ev) {
                // Mantém o foco no campo até o click; teclado e toque usam a mesma ação nativa.
                ev.preventDefault();
            }, { signal: sinal });
            verTodos.addEventListener('click', function () {
                if (caixa && !caixa.hidden) { fecharSugestoes(); return; }

                campo.focus();
                buscar(String(campo.value || '').trim());
            }, { signal: sinal });
        }

        if (limpar) {
            limpar.addEventListener('click', function () {
                campo.value = '';
                if (campoNome) { campoNome.value = ''; }
                atualizarTipoEntrada();
                esconderPrevia();
                mostrarErro('');
                campo.focus();
                // Limpar volta ao estado inicial de verdade: campo vazio COM a carteira à vista,
                // não uma caixa muda que obriga a clicar de novo.
                buscar('');
            }, { signal: sinal });
        }

        if (campoNome) {
            campoNome.addEventListener('input', function () {
                clearTimeout(timerPrevia);
                timerPrevia = setTimeout(function () { pedirPrevia(false); }, 500);
            }, { signal: sinal });
            campoNome.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter') { ev.preventDefault(); abrir(); }
            }, { signal: sinal });
        }

        botao.addEventListener('click', abrir, { signal: sinal });
        // Estado inicial do seletor, do status e do botão (o campo pode voltar preenchido pelo
        // navegador ao restaurar a aba).
        marcarPortaAtiva();

        if (painel) {
            painel.querySelector('[data-previa-abrir]').addEventListener('click', abrir, { signal: sinal });
            window.addEventListener('resize', redesenharSePreciso, { signal: sinal });
        }

        document.querySelectorAll('[data-inv-atalho]').forEach(function (atalho) {
            atalho.addEventListener('click', function () {
                campo.value = formatarDocumento(atalho.getAttribute('data-inv-atalho'));
                atualizarTipoEntrada();
                fecharSugestoes();
                pedirPrevia(true);
                campo.focus();
            }, { signal: sinal });
        });

        atualizarTipoEntrada();

        // Chegou preenchida pela Clara (`?preparo=`): máscara e nome já no campo, então a prévia sai
        // sozinha, como sairia depois de a pessoa digitar os dois. Sem nome, o campo dele fica à vista
        // e é ele que falta. A prévia é leitura do acervo: não consulta origem nem cobra.
        if (ehMascara() && campoNome && campoNome.value.trim().length >= 5) {
            pedirPrevia(true);
        } else if (ehMascara() && campoNome) {
            campoNome.focus();
        }

        ligarFiltroDaLista(sinal);
        ligarExclusao(sinal);
    }

    /**
     * Filtro, tipo e ordenação da lista salva — tudo no cliente.
     *
     * O teto é 100 investigações por usuário (`InvestigacaoController::MAX_POR_USUARIO`), então
     * paginar no servidor custaria uma ida ao banco por tecla para reordenar 100 nós de DOM que já
     * estão na tela. Acima desse teto isto vira consulta paginada.
     */
    function ligarFiltroDaLista(sinal) {
        var container = document.getElementById('inv-linhas');
        var filtro = document.getElementById('inv-filtro');

        if (!container || !filtro) { return; }

        var ordem = document.getElementById('inv-ordem');
        var contagem = document.getElementById('inv-contagem');
        var semResultado = document.getElementById('inv-sem-resultado');
        var limparFiltro = document.getElementById('inv-limpar-filtro');
        var chips = document.querySelectorAll('[data-inv-tipo]');
        var total = document.getElementById('inv-total');
        // Relida do DOM (e não fixada no boot) porque excluir tira uma linha depois: array
        // congelado faria a contagem "x de N" e os chips falarem de linha que não existe mais.
        var linhas = [];
        var tipoAtivo = 'todos';

        function coletar() {
            linhas = Array.prototype.slice.call(container.querySelectorAll('[data-inv-linha]'));
        }

        coletar();

        // "há 3 dias" responde a pergunta que a lista faz de verdade ("isto está parado?"); a data
        // exata continua no `title` para quem precisa dela.
        function quando(epoch) {
            if (!epoch) { return '-'; }
            var segundos = Math.floor(Date.now() / 1000) - epoch;
            if (segundos < 90) { return 'agora há pouco'; }
            var minutos = Math.floor(segundos / 60);
            if (minutos < 60) { return 'há ' + minutos + ' min'; }
            var horas = Math.floor(minutos / 60);
            if (horas < 24) { return 'há ' + horas + (horas === 1 ? ' hora' : ' horas'); }
            var dias = Math.floor(horas / 24);
            if (dias < 30) { return 'há ' + dias + (dias === 1 ? ' dia' : ' dias'); }
            var meses = Math.floor(dias / 30);
            if (meses < 12) { return 'há ' + meses + (meses === 1 ? ' mês' : ' meses'); }
            return 'há ' + Math.floor(meses / 12) + ' ano(s)';
        }

        container.querySelectorAll('[data-inv-quando]').forEach(function (el) {
            el.textContent = quando(parseInt(el.getAttribute('data-inv-quando'), 10) || 0);
        });

        function normalizar(texto) {
            return String(texto || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        }

        function aplicar() {
            var termo = normalizar(filtro.value.trim());
            var termoDigitos = digitos(filtro.value);
            var visiveis = 0;

            linhas.forEach(function (linha) {
                var casaTipo = tipoAtivo === 'todos' || linha.getAttribute('data-tipo') === tipoAtivo;
                var casaTexto = !termo
                    || normalizar(linha.getAttribute('data-nome')).indexOf(termo) !== -1
                    || (termoDigitos && linha.getAttribute('data-documento').indexOf(termoDigitos) !== -1);

                var mostra = casaTipo && casaTexto;
                linha.hidden = !mostra;
                if (mostra) { visiveis++; }
            });

            if (semResultado) { semResultado.hidden = visiveis > 0; }
            if (total) {
                total.textContent = linhas.length + (linhas.length === 1
                    ? ' investigação salva' : ' investigações salvas');
            }
            if (contagem) {
                var filtrando = termo !== '' || tipoAtivo !== 'todos';
                contagem.hidden = !filtrando;
                contagem.textContent = visiveis + ' de ' + linhas.length + ' investigações';
            }
        }

        function ordenar() {
            var criterio = ordem ? ordem.value : 'recentes';
            var copia = linhas.slice();

            copia.sort(function (a, b) {
                if (criterio === 'nome') {
                    return normalizar(a.getAttribute('data-nome')).localeCompare(normalizar(b.getAttribute('data-nome')));
                }
                if (criterio === 'rede') {
                    return (parseInt(b.getAttribute('data-acervo'), 10) || 0)
                        - (parseInt(a.getAttribute('data-acervo'), 10) || 0);
                }
                var ta = parseInt(a.getAttribute('data-atualizada'), 10) || 0;
                var tb = parseInt(b.getAttribute('data-atualizada'), 10) || 0;
                return criterio === 'antigas' ? ta - tb : tb - ta;
            });

            copia.forEach(function (linha) { container.appendChild(linha); });
        }

        filtro.addEventListener('input', aplicar, { signal: sinal });

        chips.forEach(function (chip) {
            chip.addEventListener('click', function () {
                tipoAtivo = chip.getAttribute('data-inv-tipo');
                chips.forEach(function (outro) { outro.classList.toggle('is-ativo', outro === chip); });
                aplicar();
            }, { signal: sinal });
        });

        if (ordem) {
            ordem.addEventListener('change', function () { ordenar(); aplicar(); }, { signal: sinal });
        }

        if (limparFiltro) {
            limparFiltro.addEventListener('click', function () {
                filtro.value = '';
                tipoAtivo = 'todos';
                chips.forEach(function (chip) {
                    chip.classList.toggle('is-ativo', chip.getAttribute('data-inv-tipo') === 'todos');
                });
                aplicar();
                filtro.focus();
            }, { signal: sinal });
        }

        // Tipos sem nenhuma investigação viram ruído: o chip "Hipóteses" numa conta que nunca
        // abriu uma promete um filtro que só devolve tela vazia.
        chips.forEach(function (chip) {
            var tipo = chip.getAttribute('data-inv-tipo');
            if (tipo === 'todos') { return; }
            var existe = linhas.some(function (linha) { return linha.getAttribute('data-tipo') === tipo; });
            chip.hidden = !existe;
        });

        function sincronizarChips() {
            chips.forEach(function (chip) {
                var tipo = chip.getAttribute('data-inv-tipo');
                if (tipo === 'todos') { return; }
                chip.hidden = !linhas.some(function (linha) {
                    return linha.getAttribute('data-tipo') === tipo;
                });
            });
            // Chip escondido não pode continuar sendo o filtro ativo: a lista ficaria vazia
            // sem nenhum controle visível para desfazer.
            var ativo = document.querySelector('[data-inv-tipo].is-ativo');
            if (ativo && ativo.hidden) {
                tipoAtivo = 'todos';
                chips.forEach(function (outro) {
                    outro.classList.toggle('is-ativo', outro.getAttribute('data-inv-tipo') === 'todos');
                });
            }
        }

        // Excluir a ÚLTIMA investigação tem de trocar a tela pelo bloco "Nenhuma investigação
        // salva ainda", que é servidor: a barra de filtro sozinha numa lista vazia é beco sem
        // saída. Recarregar a view é o caminho barato — sem consulta nova, sem cobrança.
        document.addEventListener('inv:lista-mudou', function () {
            coletar();
            if (linhas.length === 0) {
                if (window.navigateTo) { window.navigateTo('/app/investigacao'); }
                else { window.location.reload(); }
                return;
            }
            sincronizarChips();
            aplicar();
        }, { signal: sinal });

        aplicar();
    }

    /**
     * Excluir uma investigação, com o que se perde CONTADO na tela.
     *
     * O `confirm()` nativo dizia "o arranjo do quadro se perde; as consultas continuam no
     * histórico" — sem dizer qual investigação, sem dizer o tamanho do estrago (anotação, nó
     * desenhado à mão, identidade de sócio mascarado confirmada: trabalho manual que derivação
     * nenhuma reconstrói) e assustando com o que não estava em risco.
     */
    function ligarExclusao(sinal) {
        var modal = document.getElementById('modal-excluir-investigacao');
        var botoes = document.querySelectorAll('[data-inv-excluir]');

        if (!modal || !botoes.length) { return; }

        var nome = modal.querySelector('[data-inv-excluir-nome]');
        var documento = modal.querySelector('[data-inv-excluir-documento]');
        var perde = modal.querySelector('[data-inv-excluir-perde]');
        var erro = modal.querySelector('[data-inv-excluir-erro]');
        var confirmar = modal.querySelector('[data-inv-excluir-confirmar]');
        var confirmarRotulo = modal.querySelector('[data-inv-excluir-confirmar-rotulo]');
        var manter = modal.querySelector('[data-inv-excluir-manter]');
        var alvo = null;
        // Devolver o foco a QUEM abriu: sem isso o Tab depois de fechar recomeça no topo do
        // documento, e quem navega por teclado perde o lugar na lista.
        var focoAnterior = null;

        function rotularConfirmar(texto, ocupado) {
            confirmarRotulo.textContent = texto;
            var giro = confirmar.querySelector('.invl-modal-giro');
            if (ocupado && !giro) {
                giro = document.createElement('span');
                giro.className = 'invl-modal-giro';
                giro.setAttribute('aria-hidden', 'true');
                confirmar.insertBefore(giro, confirmarRotulo);
            } else if (!ocupado && giro) {
                giro.remove();
            }
        }

        function plural(n, singular, plural) {
            return n + ' ' + (n === 1 ? singular : plural);
        }

        function oQueSePerde(botao) {
            var partes = [];
            var nos = parseInt(botao.getAttribute('data-inv-nos'), 10) || 0;
            var notas = parseInt(botao.getAttribute('data-inv-notas'), 10) || 0;
            var manuais = parseInt(botao.getAttribute('data-inv-manuais'), 10) || 0;
            var identidades = parseInt(botao.getAttribute('data-inv-identidades'), 10) || 0;

            if (nos) { partes.push('<strong>' + plural(nos, 'nó arranjado', 'nós arranjados') + '</strong>'); }
            if (notas) { partes.push('<strong>' + plural(notas, 'anotação', 'anotações') + '</strong>'); }
            if (manuais) { partes.push('<strong>' + plural(manuais, 'nó desenhado à mão', 'nós desenhados à mão') + '</strong>'); }
            if (identidades) {
                partes.push('<strong>' + plural(identidades, 'identidade confirmada', 'identidades confirmadas')
                    + '</strong> de sócio mascarado');
            }

            if (!partes.length) {
                return 'Este quadro ainda não tem arranjo salvo, não há trabalho manual a perder.';
            }

            var lista = partes.length === 1
                ? partes[0]
                : partes.slice(0, -1).join(', ') + ' e ' + partes[partes.length - 1];

            return 'O quadro vai embora com ' + lista + '. Nada disso volta ao reabrir o documento: '
                + 'a rede é redesenhada, o seu arranjo não.';
        }

        function fechar() {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            document.removeEventListener('keydown', teclado);
            alvo = null;
            if (focoAnterior && document.contains(focoAnterior)) { focoAnterior.focus(); }
            focoAnterior = null;
        }

        // Esc fecha; Tab fica PRESO no modal. Sem a trava o Tab sai do cartão e vai para a lista
        // atrás dele — inclusive para o `Excluir` de outra linha, ainda clicável por teclado.
        function teclado(ev) {
            if (ev.key === 'Escape') { fechar(); return; }
            if (ev.key !== 'Tab') { return; }

            var focaveis = [modal.querySelector('[data-inv-excluir-x]'), confirmar, manter]
                .filter(function (el) { return el && !el.disabled; });
            if (!focaveis.length) { return; }

            var primeiro = focaveis[0];
            var ultimo = focaveis[focaveis.length - 1];

            if (ev.shiftKey && document.activeElement === primeiro) {
                ev.preventDefault();
                ultimo.focus();
            } else if (!ev.shiftKey && document.activeElement === ultimo) {
                ev.preventDefault();
                primeiro.focus();
            }
        }

        botoes.forEach(function (botao) {
            botao.addEventListener('click', function () {
                alvo = botao;
                nome.textContent = botao.getAttribute('data-inv-nome') || 'Investigação';
                documento.textContent = botao.getAttribute('data-inv-documento') || '';
                perde.innerHTML = oQueSePerde(botao);
                erro.classList.add('hidden');
                erro.textContent = '';
                confirmar.disabled = false;
                rotularConfirmar('Excluir investigação', false);
                focoAnterior = botao;
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                document.addEventListener('keydown', teclado);
                // O foco nasce no botão que PRESERVA: Enter sem ler não pode apagar trabalho.
                // Era `[data-inv-excluir-fechar]:last-of-type`, que devolvia o "×" do cabeçalho
                // (`:last-of-type` olha os IRMÃOS, e o `querySelector` para no primeiro casamento
                // do documento) — o foco nascia na saída, não no botão seguro.
                if (manter) { manter.focus(); }
            }, { signal: sinal });
        });

        modal.querySelectorAll('[data-inv-excluir-x], [data-inv-excluir-manter]').forEach(function (el) {
            el.addEventListener('click', fechar, { signal: sinal });
        });

        // Clique no fundo escuro fecha; clique dentro do cartão, não.
        modal.addEventListener('click', function (ev) {
            if (ev.target === modal) { fechar(); }
        }, { signal: sinal });

        confirmar.addEventListener('click', async function () {
            if (!alvo) { return; }

            var botao = alvo;
            confirmar.disabled = true;
            rotularConfirmar('Excluindo…', true);
            erro.classList.add('hidden');

            try {
                await postJson('/app/investigacao/' + botao.getAttribute('data-inv-excluir') + '/excluir', {});
                // 🔴 A lista deixou de ser <table> e virou grid de <div data-inv-linha>: o
                // `closest('tr')` de antes devolvia null, nada saía da tela e só o F5 mostrava
                // a exclusão que o servidor já tinha feito.
                var linha = botao.closest('[data-inv-linha]');
                if (linha) { linha.remove(); }
                fechar();
                // O filtro/ordenação guarda a lista de linhas numa closure e escreve "x de N":
                // sem avisar, a contagem e os chips continuariam contando a linha excluída.
                document.dispatchEvent(new CustomEvent('inv:lista-mudou'));
            } catch (e) {
                erro.textContent = e.message;
                erro.classList.remove('hidden');
                confirmar.disabled = false;
                rotularConfirmar('Excluir investigação', false);
            }
        }, { signal: sinal });
    }

    // ═════════════════════════════════════════════════════════════════════════
    // Tela 2 — o canvas
    // ═════════════════════════════════════════════════════════════════════════

    function ligarCanvas(sinal) {
        var app = document.getElementById('inv-app');
        var canvas = document.getElementById('inv-canvas');
        var mundo = document.getElementById('inv-world');
        var svg = document.getElementById('inv-edges');
        var camadaNos = document.getElementById('inv-nodes');
        // 🔴 O RÓTULO vive numa camada acima de TODAS as linhas.
        //
        // Em SVG quem manda é a ordem do documento, e com a pílula dentro do grupo da própria
        // aresta ela ficava sob as linhas desenhadas depois: 245 pares pílula-riscada-por-linha
        // nos nove quadros, contra 96 antes de a subcoluna deixar de ser aceita — a rede reta
        // ficou mais densa e cada risco passa por cima de um nome de vínculo. Duas camadas
        // resolvem sem tocar em traçado: linha embaixo, nome em cima, sempre.
        var camadaLinhas = null;
        var camadaRotulos = null;
        var lacoEl = document.getElementById('inv-laco');
        var pagina = document.getElementById('inv-page');
        var conteudoApp = document.getElementById('app');

        if (!app || !canvas || !mundo || !svg || !camadaNos || !pagina || !conteudoApp) {
            return;
        }

        /**
         * Esta view é um espaço de trabalho, não uma página longa: o documento fica parado e a
         * navegação dentro da rede acontece exclusivamente por pan/zoom. A altura usa a posição
         * documental do #app para descontar topbar e eventual faixa de impersonação sem número
         * mágico. O cleanup é obrigatório porque o SPA troca só o conteúdo de #app.
         */
        function ajustarAlturaView() {
            var topo = conteudoApp.getBoundingClientRect().top + window.scrollY;
            pagina.style.setProperty('--inv-view-height', Math.max(320, window.innerHeight - topo) + 'px');
        }

        function limparViewFixa() {
            document.documentElement.classList.remove('inv-view-fixa');
            document.body.classList.remove('inv-view-fixa');
            conteudoApp.classList.remove('inv-fullscreen-fallback');
            pagina.style.removeProperty('--inv-view-height');
            if (document.fullscreenElement === conteudoApp && document.exitFullscreen) {
                document.exitFullscreen().catch(function () {});
            }
        }

        window.scrollTo(0, 0);
        ajustarAlturaView();
        document.documentElement.classList.add('inv-view-fixa');
        document.body.classList.add('inv-view-fixa');
        sinal.addEventListener('abort', limparViewFixa, { once: true });
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.investigacaoCanvas = function () {
            limparViewFixa();
            if (escopoAtual && escopoAtual.signal === sinal) { escopoAtual.abort(); }
        };

        var st = {
            id: app.getAttribute('data-id'),
            documento: app.getAttribute('data-documento'),
            nos: [],
            arestas: [],
            nosRemovidos: [],
            arestasRemovidas: [],
            nosRemovidosDetalhes: [],
            arestasRemovidasDetalhes: [],
            porId: {},
            elementos: {},
            linhasElementos: {},
            rotulosElementos: {},
            arestasPorNo: {},
            view: { x: 0, y: 0, z: 1 },
            viewDesktop: { x: 0, y: 0, z: 1 },
            // `selecionados` manda; `selecionado` é o espelho do caso de UM só nó — nenhum ou
            // vários marcados o deixam em `null`. É isso que mantém drawer, rastro, ações do card
            // e o Delete de um nó funcionando sem nunca enxergar a seleção múltipla.
            selecionados: new Set(),
            selecionado: null,
            arestaSelecionada: null,
            // Seleção em duas etapas existe só como alternativa de teclado nos conectores. Com
            // ponteiro, a ligação nasce diretamente do arraste, como num editor de fluxo.
            modoLigacao: null,
            ligacaoArraste: null,
            // Clique simples no nó revela esta escolha no próprio card. O painel direito só abre
            // depois que a pessoa escolhe entre buscar algo novo ou ver o que já temos.
            menuNo: null,
            modoDrawer: null,
            // A ficha lateral aberta. É estado visual transitório e não entra no POST /salvar;
            // o objeto conserva a compatibilidade com recargas do grafo durante uma consulta.
            infos: {},
            infoZ: 10,
            pilhaDesfazer: [],
            salvarTimer: null,
            salvando: false,
            salvarPendente: false,
            revisaoLocal: 0,
            revisaoSalva: 0,
            carregado: false,
            // Nós com lote em curso: id do nó -> { loteId, timer, progresso, cronometro }.
            // Sobrevive ao redesenho, senão o anel de execução some quando a rede é recarregada.
            execucoes: {},
            // Fase do painel de cada nó: `{ nome, acao, valores, finalidade }`. Só existe enquanto
            // o painel está aberto — parâmetro digitado não é fato e nunca entra no jsonb.
            fases: {},
            // Último payload de `/acoes` por nó, para repintar o painel (fase, progresso, chegada
            // de documento) sem uma segunda ida ao servidor.
            acoesDados: {},
            // Documentos pagos e ainda em fila na origem, por nó: `{ lista, entregues, timer }`.
            // Leitura do que já foi comprado — não consulta e não cobra.
            pedidos: {},
            // Finalidade e disponibilidade da busca por nome vêm do servidor. A declaração é da
            // investigação inteira; candidatos ficam apenas no drawer durante a escolha.
            finalidadeDeclarada: null,
            buscaCpf: { disponivel: false, preco: 1, preco_cheio: 1, incluso_no_plano: false },
            // A busca INVERSA: CPF inteiro sem nome (`/cpf3`). Gate e preço próprios, nunca
            // deduzidos do `buscaCpf` — são duas fontes pagas diferentes.
            descobertaCpf: { disponivel: false, preco: 1, preco_cheio: 1, incluso_no_plano: false },
            // Resposta curta da última lupa por nó. Fica só nesta abertura: não é fato, não vai
            // para o jsonb e desaparece naturalmente ao reabrir a investigação.
            resultadosBusca: {},
            filtrosVinculo: {},
            nivelZoom: null,
            noEmHover: null,
            medidasNos: {},
            fontePilula: null,
            cameraAviso: null,
            // Quem pediu "guardar o alvo principal" de dentro do painel de outra entidade:
            // `{ de, raiz }`. O aviso promete "depois volte a esta entidade" — isto é a volta.
            guardarVoltarPara: null,
            layoutAtualizado: false,
            // Molduras transitórias do arranjo: explicam a procedência dos blocos densos, mas não
            // são fatos nem layout persistido. Arrastar um card deliberadamente as remove.
            gruposLayout: [],
            // Um tab_id por sessão do quadro: é a chave do progresso no cache, e o
            // mesmo contrato que `/app/consultas` usa.
            tabId: (window.crypto && window.crypto.randomUUID)
                ? window.crypto.randomUUID()
                : 'inv-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10),
        };
        restaurarEstadoQuadroInformacoes();

        sinal.addEventListener('abort', function () {
            Object.keys(st.execucoes).forEach(function (id) { pararRodando({ id: id }); });
            Object.keys(st.pedidos).forEach(function (id) {
                if (st.pedidos[id].timer) { window.clearTimeout(st.pedidos[id].timer); }
            });
        }, { once: true });

        var confirmarHipotese = document.getElementById('inv-confirmar-hipotese');
        if (confirmarHipotese) {
            confirmarHipotese.addEventListener('click', async function () {
                var bloco = document.getElementById('inv-hipotese');
                var texto = bloco ? bloco.querySelector('[data-inv-hipotese-texto]') : null;
                var erroHipotese = bloco ? bloco.querySelector('[data-inv-hipotese-erro]') : null;

                confirmarHipotese.disabled = true;
                confirmarHipotese.textContent = 'Confirmando…';
                if (erroHipotese) { erroHipotese.classList.add('hidden'); }

                try {
                    var resposta = await postJson('/app/investigacao/' + st.id + '/confirmar-hipotese', {});
                    if (texto) {
                        texto.textContent = 'Hipótese aceita por você em ' + resposta.confirmada_em
                            + '. Os vínculos continuam sendo indícios da RFB; nenhum CPF foi identificado ou cadastrado.';
                    }
                    confirmarHipotese.remove();
                    status('hipótese registrada');
                } catch (e) {
                    confirmarHipotese.disabled = false;
                    confirmarHipotese.textContent = 'Confirmar como hipótese';
                    if (erroHipotese) {
                        erroHipotese.textContent = e.message;
                        erroHipotese.classList.remove('hidden');
                    }
                }
            }, { signal: sinal });
        }

        var statusEl = document.getElementById('inv-status');
        var vazioEl = document.getElementById('inv-vazio');
        var zoomValor = document.getElementById('inv-zoom-valor');
        var avisoFora = document.getElementById('inv-fora-tela');
        var carregandoEl = document.getElementById('inv-carregando');
        var carregandoTexto = document.getElementById('inv-carregando-texto');

        function status(texto) {
            if (statusEl) { statusEl.textContent = texto; }
        }

        /**
         * O fantasma do quadro — a silhueta da rede enquanto o servidor a monta.
         *
         * 🔴 Só na PRIMEIRA carga. Recarregar depois de uma consulta (`preservarView`) mantém a
         * rede desenhada na tela de propósito: cobri-la com o fantasma esconderia justamente o nó
         * de onde a consulta partiu, que é onde a pessoa está olhando. Ali quem informa é a barra
         * ("atualizando a rede…") e o anel do card em execução.
         */
        function mostrarFantasma(texto) {
            if (!carregandoEl) { return; }
            if (carregandoTexto && texto) { carregandoTexto.textContent = texto; }
            carregandoEl.hidden = false;
        }

        function esconderFantasma() {
            if (carregandoEl) { carregandoEl.hidden = true; }
        }

        function chaveEstadoQuadroInformacoes() {
            return 'investigacao:quadro-informacoes:' + st.id;
        }

        function restaurarEstadoQuadroInformacoes() {
            try {
                var salvo = JSON.parse(window.sessionStorage.getItem(chaveEstadoQuadroInformacoes()) || 'null');
                if (!salvo) { return; }

                // Compatibilidade com o formato anterior, que permitia apenas um quadro.
                var quadros = Array.isArray(salvo.quadros) ? salvo.quadros
                    : (typeof salvo.no_id === 'string' ? [salvo] : []);

                quadros.forEach(function (quadro) {
                    if (typeof quadro.no_id !== 'string' || !quadro.posicao
                        || !Number.isFinite(quadro.posicao.x) || !Number.isFinite(quadro.posicao.y)) {
                        return;
                    }

                    st.infos[quadro.no_id] = {
                        posicao: { x: quadro.posicao.x, y: quadro.posicao.y },
                        movido: !!quadro.movido,
                    };
                });
            } catch (e) {
                // sessionStorage bloqueado não pode impedir o canvas de abrir.
            }
        }

        function salvarEstadoQuadroInformacoes() {
            var quadros = Object.keys(st.infos).map(function (noId) {
                var info = st.infos[noId];
                return { no_id: noId, posicao: info.posicao, movido: info.movido };
            }).filter(function (quadro) { return !!quadro.posicao; });

            try {
                if (!quadros.length) {
                    window.sessionStorage.removeItem(chaveEstadoQuadroInformacoes());
                    return;
                }

                window.sessionStorage.setItem(chaveEstadoQuadroInformacoes(), JSON.stringify({ quadros: quadros }));
            } catch (e) {
                // Persistência visual é conveniência; o quadro continua funcional sem ela.
            }
        }

        // ── Transformação do mundo ───────────────────────────────────────────

        function modoCompacto() {
            return canvas.getBoundingClientRect().width <= 640;
        }

        function aplicarView() {
            var compacto = modoCompacto();
            if (st.cameraAviso && (st.view.x !== st.cameraAviso.x || st.view.y !== st.cameraAviso.y || st.view.z !== st.cameraAviso.z)) {
                if (avisoFora) { avisoFora.hidden = true; }
                st.cameraAviso = null;
            }
            mundo.style.transform = 'translate(' + st.view.x + 'px,' + st.view.y + 'px) scale(' + st.view.z + ')';
            var nivel = st.view.z < 0.55 ? 'longe' : (st.view.z < 0.9 ? 'medio' : 'perto');
            if (nivel !== st.nivelZoom) {
                st.nivelZoom = nivel;
                canvas.setAttribute('data-nivel-zoom', nivel);
                atualizarLeituraZoom();
            }
            atualizarEscalaControlesAresta();
            if (zoomValor) { zoomValor.textContent = Math.round(st.view.z * 100) + '%'; }
            if (!compacto) {
                st.viewDesktop = { x: st.view.x, y: st.view.y, z: st.view.z };
            }
            desenharMinimapa();
        }

        function zoomPara(novoZoom, cx, cy) {
            var z = st.view.z;
            var alvo = limitar(novoZoom, ZOOM_MIN, ZOOM_MAX);

            if (alvo === z) { return; }

            // Âncora no ponteiro: sem esta conta o conteúdo escapa do cursor a cada passo.
            st.view.x = cx - (cx - st.view.x) * (alvo / z);
            st.view.y = cy - (cy - st.view.y) * (alvo / z);
            st.view.z = alvo;
            aplicarView();
            agendarSalvar();
        }

        function pontoNoCanvas(ev) {
            var caixa = canvas.getBoundingClientRect();
            return { x: ev.clientX - caixa.left, y: ev.clientY - caixa.top };
        }

        // Sem arranjo nem escrita de x/y. Alturas medidas na carga e acompanhadas pelo observer;
        // pan e passos de zoom dentro do mesmo nível continuam alterando só o transform.
        function atualizarLeituraZoom(soClasses) {
            st.nos.forEach(function (no) {
                var el = st.elementos[no.id];
                if (!el) { return; }
                el.classList.toggle('is-zoom-reduzido', st.nivelZoom !== 'perto');
                el.classList.toggle('is-zoom-longe', st.nivelZoom === 'longe');
                el.classList.toggle('is-zoom-medio', st.nivelZoom === 'medio');
                el.classList.toggle('is-detalhado', estaSelecionado(no.id) || st.noEmHover === no.id);
                el.classList.toggle('is-satelite-recolhido', st.nivelZoom !== 'perto' && no.estado === 'consulta'
                    && !estaSelecionado(no.id) && st.noEmHover !== no.id);
            });
            st.arestas.forEach(function (aresta) {
                var rotulo = rotuloDaAresta(aresta.id);
                if (rotulo) {
                    var detalhada = estaSelecionado(aresta.de) || estaSelecionado(aresta.para)
                        || st.noEmHover === aresta.de || st.noEmHover === aresta.para
                        || st.arestaSelecionada === aresta.id || st.arestaEmFoco === aresta.id || st.arestaEmHover === aresta.id;
                    rotulo.classList.toggle('is-detalhada', detalhada);
                    rotulo.classList.toggle('is-rotulo-recolhido', !detalhada && !rotulo.classList.contains('is-contagem'));
                }
            });
            if (!soClasses) { atualizarArestas(); }
        }

        function prepararMedidasLeitura() {
            ['longe', 'medio', 'perto'].forEach(function (nivel) {
                st.nivelZoom = nivel;
                atualizarLeituraZoom(true);
                if (nivel !== 'perto') {
                    Object.keys(st.elementos).forEach(function (id) {
                        st.elementos[id].classList.remove('is-detalhado');
                    });
                }
                if (nivel === 'longe') {
                    var rotuloPilula = camadaNos.querySelector('.inv-no-rotulo');
                    st.fontePilula = rotuloPilula ? parseFloat(getComputedStyle(rotuloPilula).fontSize) : null;
                }
                // Ler TODAS as caixas antes de escrever: uma passagem de layout por nível.
                var medidas = st.nos.map(function (no) {
                    var el = st.elementos[no.id];
                    return el ? { altura: el.offsetHeight, largura: el.offsetWidth } : null;
                });
                st.nos.forEach(function (no, i) {
                    if (medidas[i]) {
                        var cache = st.medidasNos[no.id] || (st.medidasNos[no.id] = {});
                        cache[nivel] = medidas[i].altura;
                        cache.larguras = cache.larguras || {};
                        cache.larguras[nivel] = medidas[i].largura;
                    }
                });
            });
            st.nivelZoom = null;
        }

        // Uma imagem carregada ou uma nota editada pode mudar a altura depois da carga.
        // O observer roda após o layout, antes da pintura; não participa do arranjo nem salva.
        var observarAlturas = new ResizeObserver(function (entradas) {
            if (!st.carregado) { return; }
            entradas.forEach(function (entrada) {
                var el = entrada.target;
                var nivel = nivelDaMedida(el);
                if (entrada.contentRect.height > 0) {
                    var id = el.getAttribute('data-no');
                    var cache = st.medidasNos[id] || (st.medidasNos[id] = {});
                    cache[nivel] = entrada.borderBoxSize && entrada.borderBoxSize.length
                        ? entrada.borderBoxSize[0].blockSize : el.offsetHeight;
                    cache.larguras = cache.larguras || {};
                    cache.larguras[st.nivelZoom] = entrada.borderBoxSize && entrada.borderBoxSize.length
                        ? entrada.borderBoxSize[0].inlineSize : el.offsetWidth;
                }
            });
            atualizarArestas();
        });
        sinal.addEventListener('abort', function () { observarAlturas.disconnect(); }, { once: true });

        function chaveFiltrosVinculo() {
            return 'investigacao:filtros:' + app.getAttribute('data-usuario') + ':' + st.id;
        }

        try {
            var filtrosSalvos = JSON.parse(window.localStorage.getItem(chaveFiltrosVinculo()) || '{}');
            Object.keys(filtrosSalvos || {}).forEach(function (grupo) {
                if (typeof filtrosSalvos[grupo] === 'boolean') { st.filtrosVinculo[grupo] = filtrosSalvos[grupo]; }
            });
        } catch (e) { /* Preferência opcional: storage indisponível não impede a leitura. */ }

        // ── Carga ────────────────────────────────────────────────────────────

        /**
         * Recarrega a rede DEPOIS de uma consulta, sem sacudir a tela.
         *
         * Preserva o enquadramento e a seleção: o usuário estava olhando um nó quando mandou
         * consultar, e reabrir o quadro no zoom inicial faria ele procurar de novo onde estava.
         */
        function recarregar() {
            return carregar({ preservarView: true });
        }

        var cargaGrafo = 0;
        var vistaCaso = 'quadro';
        var listaAbertos = {};
        var listaCaso = document.getElementById('inv-lista');

        function chaveVistaCaso() {
            return 'inv-vista:' + app.dataset.usuario + ':' + st.id + ':'
                + (window.matchMedia('(max-width: 620px)').matches ? 'celular' : 'desktop');
        }

        function escolherVistaCaso(vista, lembrar) {
            vistaCaso = vista === 'lista' ? 'lista' : 'quadro';
            canvas.classList.toggle('is-lista', vistaCaso === 'lista');
            listaCaso.hidden = vistaCaso !== 'lista';
            app.querySelectorAll('[data-inv-vista]').forEach(function (botao) {
                botao.setAttribute('aria-pressed', String(botao.dataset.invVista === vistaCaso));
            });
            if (lembrar) { try { window.localStorage.setItem(chaveVistaCaso(), vistaCaso); } catch (e) { /* Preferência só na sessão. */ } }
            renderListaCaso();
        }

        function categoriaDaLista(no) {
            if (no.estado === 'consulta') { return 'consultas'; }
            if (no.tipo_pessoa === 'PJ' || String(no.id).indexOf('pj_') === 0) { return 'empresas'; }
            if (no.estado === 'bem') { return 'bens'; }
            if (no.tipo_informacao === 'pessoa_relacionada' || no.tipo_pessoa === 'PF' || no.estado === 'incompleto') { return 'pessoas'; }
            return no.estado === 'manual' ? 'anotacoes' : 'contatos';
        }

        function renderListaCaso() {
            if (!listaCaso || vistaCaso !== 'lista') { return; }
            var categorias = { empresas: ['Empresas', []], bens: ['Imóveis/Bens', []], pessoas: ['Pessoas', []], contatos: ['Contatos', []], consultas: ['Consultas', []], anotacoes: ['Anotações', []] };
            var vistos = new Set();
            var termo = normalizar((document.getElementById('inv-busca') || {}).value || '');
            function incluir(no, pasta) {
                if (vistos.has(no.id)) { return; }
                var real = st.porId[no.id];
                var elemento = st.elementos[real ? real.id : pasta ? pasta.id : no.id];
                if ((real && real.oculto) || (elemento && elemento.classList.contains('is-filtrado'))) { return; }
                // Na pasta fechada o valor do contato está em rotulo, e a origem está em sub.
                var texto = pasta && !real && no.estado === 'informacao' ? no.rotulo : identificaVizinho(no);
                if (termo && normalizar([texto, no.rotulo, no.sub, no.documento].join(' ')).indexOf(termo) < 0) { return; }
                vistos.add(no.id);
                categorias[categoriaDaLista(no)][1].push({ no: no, pasta: pasta, texto: texto });
            }
            st.nos.forEach(function (no) {
                if (no.estado === 'grupo') {
                    (no.grupo.itens || []).forEach(function (item) { incluir(st.porId[item.id] || item, no); });
                } else { incluir(no, null); }
            });
            listaCaso.innerHTML = (st.truncado ? '<p class="inv-dica">Rede parcial: itens disponíveis neste quadro.</p>' : '')
                + Object.keys(categorias).filter(function (chave) { return chave !== 'anotacoes' || categorias[chave][1].length; }).map(function (chave) {
                    var categoria = categorias[chave], itens = categoria[1];
                    var hubs = itens.filter(function (item) { return item.no.consulta && item.no.consulta.hub; });
                    var total = itens.reduce(function (soma, item) {
                        var consulta = item.no.consulta;
                        if (consulta && consulta.hub) { return soma + Number(consulta.total || 0); }
                        if (consulta && hubs.some(function (hub) { return hub.no.consulta.alvo_id === consulta.alvo_id; })) { return soma; }
                        return soma + 1;
                    }, 0);
                    var aberto = listaAbertos[chave] === undefined ? true : listaAbertos[chave];
                    return '<details data-inv-lista-grupo="' + chave + '"' + (aberto ? ' open' : '') + '><summary>'
                        + categoria[0] + ' · ' + total + '</summary><ul>' + itens.map(function (item) {
                            var real = st.porId[item.no.id];
                            var detalhe = origemContatoQuod(item.no) || item.no.sub || '';
                            return '<li><button type="button" data-inv-lista-no="' + esc(real ? item.no.id : item.pasta.id)
                                + '" data-inv-lista-item="' + esc(item.no.id) + '">' + esc(item.texto)
                                + '<small>' + esc(item.pasta ? [item.pasta.rotulo, detalhe].filter(Boolean).join(' · ') : detalhe)
                                + '</small></button></li>';
                        }).join('') + (itens.length ? '' : '<li>Nenhum item com os filtros atuais.</li>') + '</ul></details>';
                }).join('');
        }

        app.querySelectorAll('[data-inv-vista]').forEach(function (botao) {
            botao.addEventListener('click', function () { escolherVistaCaso(botao.dataset.invVista, true); }, { signal: sinal });
        });
        if (listaCaso) {
            listaCaso.addEventListener('toggle', function (ev) {
                if (ev.target.dataset.invListaGrupo) { listaAbertos[ev.target.dataset.invListaGrupo] = ev.target.open; }
            }, { capture: true, signal: sinal });
            listaCaso.addEventListener('click', function (ev) {
                var botao = ev.target.closest('[data-inv-lista-no]');
                var no = botao && st.porId[botao.dataset.invListaNo];
                if (!no) { return; }
                selecionar(no.id);
                abrirQuadroInformacoes(no);
                focoRetorno = botao;
                var item = drawerCorpo.querySelector('[data-inv-grupo-item="' + CSS.escape(botao.dataset.invListaItem) + '"]');
                if (item) { item.scrollIntoView({ block: 'nearest' }); item.focus({ preventScroll: true }); }
            }, { signal: sinal });
        }
        var vistaInicial = window.matchMedia('(max-width: 620px)').matches ? 'lista' : 'quadro';
        try { vistaInicial = window.localStorage.getItem(chaveVistaCaso()) || vistaInicial; } catch (e) { /* Usa o padrão do dispositivo. */ }
        escolherVistaCaso(vistaInicial, false);

        function pintarResumoCaso(resumo) {
            var caixa = document.getElementById('inv-resumo-caso');
            var novidade = document.getElementById('inv-caso-novidade');
            if (!caixa || !resumo) { return; }
            caixa.textContent = (resumo.parcial ? 'Rede parcial · ' : '')
                + resumo.empresas + ' empresas · ' + resumo.bens + ' bens · '
                + resumo.pessoas + ' pessoas ligadas · ' + resumo.consultas + ' consultas feitas';
            caixa.title = 'Entidades desta rede, incluindo pastas sem duplicar folhas. Consultas do acervo dos documentos da rede.';
            var itens = resumo.novidades || [];
            novidade.hidden = !itens.length;
            novidade.textContent = itens.length ? ({ cruzamento: 'Cruzamento', entregue: 'Documento entregue', origem: 'Na origem' }[itens[0].tipo]
                + (itens.length > 1 ? ' +' + (itens.length - 1) : '')) : '';
            novidade.title = itens.map(function (item) { return item.titulo + ' - ' + item.detalhe; }).join('\n');
        }

        async function carregar(opcoes) {
            var tokenCarga = ++cargaGrafo;
            var preservar = !!(opcoes && opcoes.preservarView);
            var viewAnterior = { x: st.view.x, y: st.view.y, z: st.view.z };
            var selecaoAnterior = st.selecionado;
            // O Set inteiro, não só o nó único: quem mandou consultar com um bloco marcado tem de
            // reencontrar o bloco marcado.
            var marcadosAntes = new Set(st.selecionados);

            status(preservar ? 'atualizando a rede…' : 'carregando…');
            if (!preservar) { mostrarFantasma('Montando a rede deste caso…'); }

            try {
                var resposta = await fetch('/app/investigacao/' + st.id + '/grafo', {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: sinal,
                });
                var dados = await resposta.json();

                if (sinal.aborted || tokenCarga !== cargaGrafo) { return; }

                if (!resposta.ok || dados.success === false) {
                    throw new Error(dados.error || 'Falha ao carregar a rede.');
                }

                var conhecidos = Object.keys(st.porId);
                var nosAnteriores = st.porId;
                var arestasAnteriores = {};
                st.arestas.forEach(function (aresta) { arestasAnteriores[aresta.id] = true; });
                var viewportRecebido = dados.viewport || {};
                var layoutCompativel = Number(viewportRecebido.layout_version || 1) === LAYOUT_VERSION;
                // Sem viewport, o backend normaliza para 0/0/1, versão 1. O canvas grava a
                // versão junto da câmera, inclusive quando ela está exatamente na origem.
                var temViewportSalvo = Number.isFinite(Number(viewportRecebido.x))
                    && Number.isFinite(Number(viewportRecebido.y))
                    && Number(viewportRecebido.zoom) > 0
                    && (Number(viewportRecebido.layout_version) > 1 || Number(viewportRecebido.x) !== 0
                        || Number(viewportRecebido.y) !== 0 || Number(viewportRecebido.zoom) !== 1);
                var ancoraSelecao = preservar && selecaoAnterior && nosAnteriores[selecaoAnterior]
                    ? {
                        x: viewAnterior.x + (nosAnteriores[selecaoAnterior].x || 0) * viewAnterior.z,
                        y: viewAnterior.y + (nosAnteriores[selecaoAnterior].y || 0) * viewAnterior.z,
                    }
                    : null;

                st.nos = dados.nos || [];
                st.truncado = !!dados.truncado;
                pintarResumoCaso(dados.resumo_caso);
                st.arestas = dados.arestas || [];
                st.nosRemovidos = dados.nos_removidos || [];
                st.arestasRemovidas = dados.arestas_removidas || [];
                st.nosRemovidosDetalhes = dados.nos_removidos_detalhes || [];
                st.arestasRemovidasDetalhes = dados.arestas_removidas_detalhes || [];
                st.finalidadeDeclarada = dados.finalidade_declarada || null;
                st.buscaCpf = dados.busca_cpf || {
                    disponivel: false, preco: 1, preco_cheio: 1, incluso_no_plano: false,
                };
                st.descobertaCpf = dados.descoberta_cpf || {
                    disponivel: false, preco: 1, preco_cheio: 1, incluso_no_plano: false,
                };
                // Gate e preço da semente que abriu ESTE quadro, ou `null`. O painel da raiz
                // provisória escreve o botão com ele — e chama `/alvo/resolver`, não `/alvo/buscar`.
                st.semente = dados.semente || null;

                // O card mudou de anatomia e largura. Coordenada da versão anterior é dado de
                // apresentação, não preferência eterna: reaplicá-la colocaria as linhas no lugar
                // antigo e cortaria a cadeia da investigação 4. Nós manuais preservam a posição.
                if (!layoutCompativel) {
                    st.nos.forEach(function (no) {
                        if (preservar && nosAnteriores[no.id]) {
                            no.x = nosAnteriores[no.id].x;
                            no.y = nosAnteriores[no.id].y;
                        } else if (no.estado !== 'manual') {
                            no.x = null;
                            no.y = null;
                            no.fixado = false;
                        }
                    });
                }

                var viewSalva = {
                    x: Number(viewportRecebido.x) || 0,
                    y: Number(viewportRecebido.y) || 0,
                    z: limitar(Number(viewportRecebido.zoom) || 1, ZOOM_MIN, ZOOM_MAX),
                };
                if (!preservar) { st.viewDesktop = viewSalva; }
                st.view = preservar ? viewAnterior : (temViewportSalvo
                    ? viewSalva : { x: 0, y: 0, z: 1 });

                indexar();
                var estruturaMudou = preservar && (
                    st.nos.length !== conhecidos.length
                    || st.nos.some(function (no) { return !nosAnteriores[no.id]; })
                    || st.arestas.length !== Object.keys(arestasAnteriores).length
                    || st.arestas.some(function (aresta) { return !arestasAnteriores[aresta.id]; })
                );
                var arranjou = posicionarFaltantes(estruturaMudou);
                if (!arranjou) { calcularGruposLayout(); }
                // O arranjo continua medindo o cartão completo, independente do zoom salvo.
                st.nivelZoom = 'perto';
                canvas.setAttribute('data-nivel-zoom', 'perto');
                desenhar(true);

                // Em layout já salvo, a primeira moldura usa ALTURA_PADRAO porque o DOM ainda não
                // existia. Recalcula agora com a altura real sem mover nenhum card.
                if (!arranjou) {
                    calcularGruposLayout();
                    reposicionarGruposLayout();
                    atualizarArestas();
                }

                // 🔴 Segunda passada, e ela não é preciosismo: a altura de um card só existe
                // depois que ele está no DOM. Na primeira o arranjo usa o palpite de
                // ALTURA_PADRAO, e card de duas linhas de título passa disso — os nós de um
                // mesmo nível saíam empilhados uns por cima dos outros (visto no render de
                // 2026-08-23, três sócios ocupando o mesmo retângulo).
                if (arranjou) {
                    arranjar(arranjou.todos ? null : arranjou.lista);
                    reposicionar();
                }

                // Ampliar pode recompor várias colunas. O nó de onde a consulta partiu continua
                // exatamente sob o mesmo ponto da tela, para a pessoa não perder o contexto no
                // instante em que a rede cresce ao redor dele.
                if (ancoraSelecao && st.porId[selecaoAnterior]) {
                    st.view.x = ancoraSelecao.x - (st.porId[selecaoAnterior].x || 0) * st.view.z;
                    st.view.y = ancoraSelecao.y - (st.porId[selecaoAnterior].y || 0) * st.view.z;
                }

                prepararMedidasLeitura();
                aplicarView();

                if (!temViewportSalvo && !preservar) {
                    ajustarAoAlvo();
                }

                st.carregado = true;
                if (!layoutCompativel && !preservar) {
                    st.layoutAtualizado = true;
                    agendarSalvar();
                }

                // Nó com lote em curso mantém o anel: o redesenho recria o card, e sem isto a
                // consulta em andamento parecia ter acabado.
                Object.keys(st.execucoes).forEach(function (id) {
                    var el = st.elementos[id];
                    if (el) { el.classList.add('is-rodando'); }
                });

                if (selecaoAnterior && st.porId[selecaoAnterior]) {
                    selecionar(selecaoAnterior);
                    if (st.modoDrawer === 'buscar' && st.porId[selecaoAnterior].documento) {
                        abrirBusca(st.porId[selecaoAnterior]);
                    }
                    // A ficha do grupo é repintada do dado NOVO: é ela que carrega o botão de
                    // mostrar/recolher, e o rótulo dele precisa contar o estado de agora.
                    var noAnterior = st.porId[selecaoAnterior];
                    if (st.modoDrawer === 'informacoes' && noAnterior.estado === 'consulta'
                        && noAnterior.consulta && noAnterior.consulta.hub) {
                        abrirDrawerHubConsultas(noAnterior);
                    } else if (st.modoDrawer === 'informacoes' && noAnterior.tipo_pessoa === 'PF'
                        && noAnterior.documento && !drawer.hidden) {
                        abrirQuadroInformacoes(noAnterior);
                    }
                } else if (marcadosAntes.size > 1) {
                    definirSelecao(Array.from(marcadosAntes).filter(function (id) { return st.porId[id]; }));
                }

                var visiveis = st.nos.filter(function (n) { return !n.oculto; }).length;
                var novos = preservar
                    ? st.nos.filter(function (n) { return conhecidos.indexOf(n.id) === -1; }).length
                    : 0;

                status(
                    visiveis + (visiveis === 1 ? ' nó' : ' nós')
                    + (novos > 0 ? ' · ' + novos + (novos === 1 ? ' novo' : ' novos') : '')
                    + (dados.truncado ? ' · rede grande: mostrando os primeiros ' + visiveis : '')
                );

                if (arranjou) { agendarSalvar(); }

                atualizarOcultos();
                atualizarRemovidos();

                // A raiz já é um nó útil: mesmo sem uma consulta anterior, clicar nela abre as
                // expansões disponíveis (ficha/QSA para CNPJ, fontes aplicáveis para CPF). O
                // estado vazio só vale quando a derivação não conseguiu produzir NENHUM nó;
                // mantê-lo sobre uma raiz interceptava o clique e fazia o painel parecer morto.
                if (vazioEl) { vazioEl.hidden = st.nos.length > 0; }
            } catch (e) {
                if (sinal.aborted || tokenCarga !== cargaGrafo) { return; }
                status('erro ao carregar');
                if (vazioEl) {
                    vazioEl.hidden = false;
                    var titulo = vazioEl.querySelector('.inv-vazio-titulo');
                    if (titulo) { titulo.textContent = e.message; }
                }
            } finally {
                // `finally` e não a ponta do `try`: o ramo de erro precisa MOSTRAR a mensagem, e o
                // fantasma cobre o painel de estado vazio onde ela é escrita. Falha silenciosa sob
                // um esqueleto girando para sempre é pior do que a falha.
                if (!sinal.aborted && tokenCarga === cargaGrafo) { esconderFantasma(); }
            }
        }

        function indexar() {
            st.porId = {};
            st.arestasPorNo = {};

            st.nos.forEach(function (no) { st.porId[no.id] = no; });

            // Aresta cujo nó sumiu (rede truncada no teto) não pode ser desenhada: ela apontaria
            // para o vazio. Some junto, em silêncio — o aviso de truncamento já está no status.
            st.arestas = st.arestas.filter(function (a) {
                return st.porId[a.de] && st.porId[a.para];
            });

            st.arestas.forEach(function (a) {
                (st.arestasPorNo[a.de] = st.arestasPorNo[a.de] || []).push(a);
                (st.arestasPorNo[a.para] = st.arestasPorNo[a.para] || []).push(a);
            });
        }

        var GRUPOS_VINCULO = {
            societario: { rotulo: 'Societário', cor: '#84cc16' },
            // Quem administra sem ter cota. Filtro próprio porque a pergunta "quem é dono" e a
            // pergunta "quem assina" são pesquisas diferentes, e antes as duas vinham na mesma cor.
            administracao: { rotulo: 'Administração', cor: '#0d9488' },
            historico: { rotulo: 'Ex-vínculos', cor: '#f87171' },
            imoveis: { rotulo: 'Imóveis', cor: '#15803d' },
            patrimonio: { rotulo: 'Patrimônio', cor: '#16a34a' },
            cadastro: { rotulo: 'Contato e localização', cor: '#1d4ed8' },
            // Filiação e possível parente vinham da Fonte Investigativa e caíam em "Outros": o
            // filtro de contato desligava metade do que a fonte trouxe e a outra metade ficava
            // acesa sem rótulo que a explicasse. Família é uma pergunta própria numa diligência.
            parentesco: { rotulo: 'Parentesco', cor: '#be185d' },
            consultas: { rotulo: 'Consultas feitas', cor: '#818cf8' },
            manual: { rotulo: 'Meus vínculos', cor: '#64748b' },
            outros: { rotulo: 'Outros', cor: '#64748b' },
        };

        /**
         * Societário E administração: para o ARRANJO, as duas são ligação entre pessoas e empresas
         * e sustentam a mesma caminhada em largura. Separá-las só no filtro deixa a pergunta
         * ("quem é dono?") isolada sem soltar do quadro a empresa que só tem administrador.
         */
        function ehLigacaoDePessoa(aresta) {
            var grupo = grupoDaAresta(aresta);

            return grupo === 'societario' || grupo === 'administracao';
        }

        function ehNoImovel(no) {
            return !!(no && no.bem && String(no.bem.tipo || '').indexOf('imovel_') === 0);
        }

        function ehNoVeiculo(no) {
            return !!(no && no.bem && no.bem.tipo === 'veiculo');
        }

        /**
         * Restrições gravadas no registro do veículo, contadas.
         *
         * ⚠️ Lista VAZIA e lista AUSENTE não são a mesma coisa e a tela não pode confundi-las: a
         * descoberta por CPF nunca consultou restrição nenhuma, e `PatrimonioService` grava `null`
         * quando a confirmação não devolveu nenhuma. Quem decide se cabe dizer "nenhuma" é
         * `veiculoConfirmado()`, não este contador.
         */
        function restricoesDoVeiculo(no) {
            var lista = (no.bem && no.bem.detalhes && no.bem.detalhes.restricoes) || [];

            return Array.isArray(lista) ? lista.length : (lista ? 1 : 0);
        }

        /**
         * A confirmação por placa (`/placa`) rodou neste veículo?
         *
         * 🔴 É o que separa "consta 6 placas ligadas ao CPF em base anual" de "este carro está
         * hoje no nome dele". Sem essa distinção o card afirmaria propriedade atual sobre um
         * retrato anual — exatamente o que a fonte de descoberta se recusa a afirmar.
         */
        function veiculoConfirmado(no) {
            var detalhes = (no.bem && no.bem.detalhes) || {};

            return !!(detalhes.proprietario_nome || detalhes.emissao_ultimo_crv || detalhes.situacao_veiculo);
        }

        /**
         * A placa DESENHADA como placa, com a tarja Mercosul. Um `OOU-3291` em texto corrido
         * some no meio de chassi, RENAVAM e ano; o selo é o que o olho acha antes de ler.
         */
        function htmlPlacaVeiculo(placa) {
            return '<span class="inv-placa"><span class="inv-placa-br" aria-hidden="true">BR</span>'
                + '<span class="inv-placa-num">' + esc(placa) + '</span></span>';
        }

        /**
         * Imóvel OU a pasta que recolhe imóveis — para tudo que separa a faixa patrimonial da
         * relacional no arranjo (§17.1) e para o filtro de vínculo.
         *
         * A pasta não tem `bem`, então `ehNoImovel` não a reconhece; e as três leituras que usam
         * `ehNoImovel` para ABRIR a ficha de um imóvel dependem de `no.bem` existir. Por isso são
         * duas funções, e não uma mais permissiva.
         */
        function ehNoPatrimonial(no) {
            return ehNoImovel(no) || (ehNoGrupo(no) && no.grupo.familia === 'imovel');
        }

        function nomeCurtoDoNo(no) {
            var partes = String((no && no.rotulo) || '').trim().split(/\s+/).filter(Boolean);
            if (!partes.length) { return 'origem'; }
            return partes[0].charAt(0).toUpperCase() + partes[0].slice(1).toLowerCase();
        }

        function origensSocietarias(no) {
            if (!no || no.estado === 'raiz' || no.tipo_pessoa !== 'PJ') { return []; }

            var origens = [];
            (st.arestasPorNo[no.id] || []).forEach(function (aresta) {
                if (!ehLigacaoDePessoa(aresta)) { return; }
                var outroId = aresta.de === no.id ? aresta.para : aresta.de;
                var outro = st.porId[outroId];
                if (!outro || (outro.tipo_pessoa !== 'PF' && outro.estado !== 'incompleto')) { return; }
                if (!origens.some(function (item) { return item.id === outro.id; })) { origens.push(outro); }
            });

            return origens.sort(function (a, b) {
                return ((a.y || 0) - (b.y || 0)) || String(a.id).localeCompare(String(b.id));
            });
        }

        function rotuloDasOrigens(no) {
            var origens = origensSocietarias(no);
            if (!origens.length) { return null; }
            var nomes = origens.slice(0, 2).map(nomeCurtoDoNo);
            if (origens.length > 2) { nomes.push('+' + (origens.length - 2)); }
            return {
                curto: 'Via ' + nomes.join(' + '),
                completo: 'Origem societária: ' + origens.map(function (origem) { return origem.rotulo; }).join(' + '),
            };
        }

        function calcularGruposLayout() {
            st.gruposLayout = [];
            var raiz = st.nos.find(function (no) { return no.estado === 'raiz'; }) || st.nos[0];
            if (!raiz) { return; }

            var vizinhosSocietarios = {};
            st.arestas.forEach(function (aresta) {
                if (!ehLigacaoDePessoa(aresta)) { return; }
                (vizinhosSocietarios[aresta.de] = vizinhosSocietarios[aresta.de] || []).push(aresta.para);
                (vizinhosSocietarios[aresta.para] = vizinhosSocietarios[aresta.para] || []).push(aresta.de);
            });

            var nivel = {};
            var fila = [raiz.id];
            nivel[raiz.id] = 0;
            while (fila.length) {
                var atual = fila.shift();
                (vizinhosSocietarios[atual] || []).forEach(function (vizinho) {
                    if (nivel[vizinho] !== undefined) { return; }
                    nivel[vizinho] = nivel[atual] + 1;
                    fila.push(vizinho);
                });
            }

            var proveniencia = mapaProveniencia();
            var familias = {};
            st.nos.forEach(function (no) {
                var n = nivel[no.id];
                if (n === undefined || n < 2 || ehNoPatrimonial(no)) { return; }
                var pais = (vizinhosSocietarios[no.id] || []).filter(function (id) {
                    return nivel[id] === n - 1 && st.porId[id];
                }).sort();
                if (!pais.length) { return; }
                var assinatura = n + ':' + pais.join('|');
                if (!familias[assinatura]) { familias[assinatura] = { pais: pais, ids: [] }; }
                familias[assinatura].ids.push(no.id);
            });

            Object.keys(familias).sort().forEach(function (assinatura) {
                var familia = familias[assinatura];
                if (familia.ids.length < 2) { return; }
                var nosDaFamilia = familia.ids.map(function (id) { return st.porId[id]; }).filter(Boolean);
                if (nosDaFamilia.some(function (no) { return no.fixado || no.x === null || no.x === undefined; })) { return; }

                // O deck de consultas do membro entra na conta: ele é do mesmo dono e a moldura
                // que o deixasse de fora desenharia a certidão pendurada para fora da família.
                var extremos = nosDaFamilia.map(function (no) {
                    return deckDeConsultas(no.id, proveniencia).reduce(function (caixa, item) {
                        return {
                            maxX: Math.max(caixa.maxX, (item.no.x || 0) + LARGURA_NO),
                            maxY: Math.max(caixa.maxY, (item.no.y || 0) + alturaDe(item.no)),
                        };
                    }, { maxX: (no.x || 0) + LARGURA_NO, maxY: (no.y || 0) + alturaDe(no) });
                });

                var minX = Math.min.apply(null, nosDaFamilia.map(function (no) { return no.x || 0; }));
                var minY = Math.min.apply(null, nosDaFamilia.map(function (no) { return no.y || 0; }));
                var maxX = Math.max.apply(null, extremos.map(function (caixa) { return caixa.maxX; }));
                var maxY = Math.max.apply(null, extremos.map(function (caixa) { return caixa.maxY; }));
                var nomes = familia.pais.map(function (id) { return nomeCurtoDoNo(st.porId[id]); });
                var compartilhada = familia.pais.length > 1;

                st.gruposLayout.push({
                    id: 'grupo_' + assinatura,
                    x: minX - 24,
                    y: minY - 38,
                    largura: maxX - minX + 48,
                    altura: maxY - minY + 62,
                    rotulo: compartilhada ? 'Compartilhadas por ' + nomes.join(' + ') : 'Ligadas a ' + nomes[0],
                    total: familia.ids.length,
                    ids: familia.ids.slice(),
                    compartilhada: compartilhada,
                });
            });
        }

        function grupoDaAresta(aresta) {
            var vinculoBruto = String(aresta.vinculo || '').toLowerCase();

            // 🔴 A busca reversa é UM subgrafo, e um filtro só tem de governá-lo inteiro: a linha
            // alvo→número (proveniência, sem badge de confiança) e a linha número→titular. Julgadas
            // separadamente, "Consultas" apagaria a primeira e deixaria o número pendurado em nada,
            // com o titular ao lado — um par solto que lê como afirmação sem origem. Vem ANTES do
            // teste de proveniência justamente por isso.
            if (['telefone_pesquisado', 'email_pesquisado', 'titular_da_linha',
                'cadastro_no_email'].indexOf(vinculoBruto) !== -1) {
                return 'cadastro';
            }

            // Proveniência ("este alvo foi consultado aqui") não é vínculo entre entidades: tem
            // grupo próprio para poder ser desligada inteira sem apagar sociedade nem patrimônio.
            if (aresta.proveniencia) { return 'consultas'; }

            // A pesquisa prévia do ONR não confirma o papel do alvo na matrícula e, corretamente,
            // grava vínculo INDETERMINADO. Isso não torna a relação "Outros": o objeto ligado é
            // inequivocamente um imóvel e precisa de um filtro próprio, sem promover titularidade.
            if (ehNoPatrimonial(st.porId[aresta.de]) || ehNoPatrimonial(st.porId[aresta.para])) {
                return 'imoveis';
            }

            var vinculo = String(aresta.vinculo || '').toLowerCase();
            // Contato/endereço tem DUAS origens: o cadastro da Receita e a ficha que o usuário
            // mantém (`*_informado`, origem `cadastro_local`). Só a primeira estava listada, e o
            // telefone digitado à mão caía em "Outros" — o filtro "Contato e localização"
            // desligava metade das linhas de contato e deixava a outra metade acesa.
            // Filiação e parente da Fonte Investigativa: relação entre PESSOAS, não contato. Ficava
            // em "Outros" — o único grupo sem cor própria — junto de vínculo indeterminado de bem.
            if (['mae_informada', 'pai_informado', 'parente_possivel'].indexOf(vinculo) !== -1) {
                return 'parentesco';
            }
            // Contato/endereço tem TRÊS origens, não duas: a Receita, a ficha que o usuário mantém
            // e, desde a Fonte Investigativa, a base agregada. A terceira faltava, então o filtro
            // "Contato e localização" não desligava nada do que a fonte nova trouxe.
            if (aresta.origem === 'cadastro' || aresta.origem === 'cadastro_local'
                || ['contato_telefonico', 'email_cadastral', 'endereco_cadastral',
                    'telefone_informado', 'email_informado', 'endereco_informado',
                    'telefone_investigativo', 'email_investigativo', 'endereco_investigativo'].indexOf(vinculo) !== -1) {
                return 'cadastro';
            }
            if (vinculo === 'manual' || aresta.manual) { return 'manual'; }
            if (vinculo === 'socio') { return 'societario'; }
            if (vinculo === 'administrador') { return 'administracao'; }
            if (vinculo === 'ex_socio' || vinculo === 'ex_administrador' || vinculo === 'ex_proprietario') { return 'historico'; }
            if (['proprietario', 'credor', 'usufrutuario', 'locador', 'ocupante', 'detentor', 'titular'].indexOf(vinculo) !== -1) {
                return 'patrimonio';
            }
            return 'outros';
        }

        function renderFiltros() {
            var caixa = document.getElementById('inv-filtros-opcoes');
            if (!caixa) { return; }

            var presentes = [];
            st.arestas.forEach(function (aresta) {
                var grupo = grupoDaAresta(aresta);
                if (presentes.indexOf(grupo) === -1) { presentes.push(grupo); }
            });
            presentes.sort(function (a, b) {
                return Object.keys(GRUPOS_VINCULO).indexOf(a) - Object.keys(GRUPOS_VINCULO).indexOf(b);
            });

            caixa.innerHTML = presentes.map(function (grupo) {
                var definicao = GRUPOS_VINCULO[grupo];
                // 🔴 Conta ITENS, não linhas. Uma pasta de 17 matrículas é UMA aresta: contar
                // linhas fazia o chip dizer "Imóveis 2" ao lado de um card escrito "17
                // matrículas" — dois números da mesma coisa, um deles falso.
                var total = st.arestas.reduce(function (soma, aresta) {
                    if (grupoDaAresta(aresta) !== grupo) { return soma; }

                    var destino = st.porId[aresta.para];

                    return soma + (ehNoGrupo(destino) ? destino.grupo.total : 1);
                }, 0);
                if (st.filtrosVinculo[grupo] === undefined) {
                    st.filtrosVinculo[grupo] = !(grupo === 'cadastro' && total > 12);
                }
                return '<button type="button" class="inv-filtro" data-inv-filtro="' + grupo + '" aria-pressed="'
                    + (st.filtrosVinculo[grupo] ? 'true' : 'false') + '" style="--inv-filtro-cor:' + definicao.cor + '">'
                    + esc(definicao.rotulo) + ' ' + total
                    + (st.filtrosVinculo[grupo] ? '' : ' ocultos') + '</button>';
            }).join('');

            caixa.querySelectorAll('[data-inv-filtro]').forEach(function (botao) {
                botao.addEventListener('click', function () {
                    var grupo = botao.getAttribute('data-inv-filtro');
                    st.filtrosVinculo[grupo] = !st.filtrosVinculo[grupo];
                    try {
                        window.localStorage.setItem(chaveFiltrosVinculo(), JSON.stringify(st.filtrosVinculo));
                    } catch (e) { /* Mantém a escolha nesta abertura. */ }
                    renderFiltros();
                    var novoBotao = caixa.querySelector('[data-inv-filtro="' + CSS.escape(grupo) + '"]');
                    if (novoBotao) { novoBotao.focus({ preventScroll: true }); }
                });
            });

            marcarFiltrosRolaveis();
            aplicarFiltrosVinculo();
        }

        /**
         * A barra de relações rola de lado quando os chips não cabem — no celular, quase sempre.
         * O CSS esmaece a borda direita para dizer que há mais, mas só sob esta classe: sem a
         * medida, a lista curta apagaria o próprio último chip sem ter nada escondido atrás.
         */
        function marcarFiltrosRolaveis() {
            var caixa = document.getElementById('inv-filtros-opcoes');
            if (!caixa) { return; }

            caixa.classList.toggle('is-rolavel', caixa.scrollWidth > caixa.clientWidth + 1);
        }

        function aplicarFiltrosVinculo() {
            var nosAtivos = {};
            var nosComAresta = {};

            st.arestas.forEach(function (aresta) {
                nosComAresta[aresta.de] = true;
                nosComAresta[aresta.para] = true;
                var ativo = st.filtrosVinculo[grupoDaAresta(aresta)] !== false;
                var grupo = st.linhasElementos[aresta.id];
                var grupoRotulo = rotuloDaAresta(aresta.id);
                if (grupo) { grupo.classList.toggle('is-filtrada', !ativo); }
                if (grupoRotulo) { grupoRotulo.classList.toggle('is-filtrada', !ativo); }
                if (ativo) { nosAtivos[aresta.de] = true; nosAtivos[aresta.para] = true; }
            });

            st.nos.forEach(function (no) {
                var el = st.elementos[no.id];
                if (!el) { return; }
                // 🔴 Nó SEM nenhuma aresta não é "filtrado por relação" — ele não tem relação
                // nenhuma. Remover os cards vizinhos apaga as arestas dele, e sem esta guarda o
                // órfão ficava preso em `opacity: .14` para sempre: nenhum toggle de "Relações"
                // o traz de volta, porque não há aresta de grupo algum para religar.
                var orfao = !nosComAresta[no.id];
                var manter = orfao
                    || no.estado === 'raiz' || no.raiz_provisoria || no.estado === 'manual'
                    || nosAtivos[no.id];
                el.classList.toggle('is-filtrado', !manter);
            });
            renderListaCaso();
        }

        /**
         * Caminho mais curto do nó até a raiz do quadro, em passos `{ no, aresta }`.
         *
         * BFS pelo grafo inteiro, com as arestas de relação varridas ANTES das de proveniência:
         * empatadas em número de saltos, a trilha prefere a cadeia societária ao deck de
         * consultas pendurado no meio dela.
         *
         * Devolve lista vazia para nó órfão (sem caminho até a raiz) — nesse caso o rastro fica
         * só com o anel de vizinhos, que é tudo o que existe para mostrar.
         */
        function caminhoAteRaiz(noId) {
            var raiz = st.nos.filter(function (n) {
                return n.estado === 'raiz' || n.raiz_provisoria;
            })[0];

            if (!raiz) { return []; }
            if (raiz.id === noId) { return [{ no: raiz.id, aresta: null }]; }

            var veio = {};
            veio[noId] = null;
            var fila = [noId];

            while (fila.length) {
                var atual = fila.shift();
                if (atual === raiz.id) { break; }

                (st.arestasPorNo[atual] || []).slice().sort(function (a, b) {
                    return (a.proveniencia ? 1 : 0) - (b.proveniencia ? 1 : 0);
                }).forEach(function (aresta) {
                    var vizinho = aresta.de === atual ? aresta.para : aresta.de;
                    if (veio[vizinho] !== undefined) { return; }
                    veio[vizinho] = { de: atual, aresta: aresta.id };
                    fila.push(vizinho);
                });
            }

            if (veio[raiz.id] === undefined) { return []; }

            var passos = [];
            var cursor = raiz.id;

            while (cursor !== null && cursor !== undefined) {
                var origem = veio[cursor];
                passos.push({ no: cursor, aresta: origem ? origem.aresta : null });
                cursor = origem ? origem.de : null;
            }

            return passos;
        }

        /**
         * Em rede densa, revela a procedência sem exigir que a pessoa siga uma linha no meio de
         * vinte outras: hover é temporário; clique mantém o ramo aceso. Um CNPJ compartilhado
         * acende os dois PFs de origem, tornando a duplicidade informativa em vez de confusa.
         *
         * O rastro é a soma de três coisas: o anel de vizinhos diretos, o que aquela consulta
         * trouxe para o quadro, e o CAMINHO INTEIRO até a raiz (`caminhoAteRaiz`) — sem o último,
         * "de onde isto vem" ficava respondido pela metade em qualquer nó a 2+ saltos.
         */
        function aplicarRastro(noId, arestaId) {
            var nosRastreados = {};
            var arestasRastreadas = {};

            if (noId && st.porId[noId]) {
                nosRastreados[noId] = true;
                (st.arestasPorNo[noId] || []).forEach(function (aresta) {
                    arestasRastreadas[aresta.id] = true;
                    nosRastreados[aresta.de] = true;
                    nosRastreados[aresta.para] = true;
                });

                // O card de consulta acende TAMBÉM o que aquela consulta trouxe para o quadro. É a
                // resposta visual para "o que eu ganhei com isso?" — e vem do servidor
                // (`bens_encontrados` guarda lote e fonte de cada bem), não de um diff que só
                // existia na aba que executou e se perdia no primeiro recarregamento.
                var noRastro = st.porId[noId];
                ((noRastro.consulta && noRastro.consulta.produziu) || []).forEach(function (id) {
                    if (!st.porId[id]) { return; }
                    nosRastreados[id] = true;
                    (st.arestasPorNo[id] || []).forEach(function (aresta) {
                        arestasRastreadas[aresta.id] = true;
                    });
                });

                // 🔴 A trilha não para no vizinho: ela sobe até a raiz.
                //
                // O rastro acendia só o anel de 1 salto. Um sócio que chega à raiz PELA empresa
                // via a empresa acender e a raiz continuar apagada — a procedência que o realce
                // promete saía pela metade justo no caso que ele existe para explicar. O caminho
                // até a raiz entra inteiro AQUI, somado ao anel (que fica: CNPJ compartilhado
                // segue acendendo os dois PFs de origem).
                caminhoAteRaiz(noId).forEach(function (passo) {
                    nosRastreados[passo.no] = true;
                    if (passo.aresta) { arestasRastreadas[passo.aresta] = true; }
                });
            } else if (arestaId) {
                var aresta = st.arestas.find(function (item) { return item.id === arestaId; });
                if (aresta) {
                    arestasRastreadas[aresta.id] = true;
                    nosRastreados[aresta.de] = true;
                    nosRastreados[aresta.para] = true;
                }
            }

            var ativo = Object.keys(arestasRastreadas).length > 0;
            mundo.classList.toggle('is-rastreando', ativo);
            Object.keys(st.elementos).forEach(function (id) {
                st.elementos[id].classList.toggle('is-rastreado', !!nosRastreados[id]);
            });
            svg.querySelectorAll('.inv-aresta-grupo').forEach(function (grupo) {
                grupo.classList.toggle('is-rastreada', !!arestasRastreadas[grupo.getAttribute('data-aresta')]);
            });
        }

        function restaurarRastro() {
            aplicarRastro(st.selecionado, st.selecionado ? null : st.arestaSelecionada);
        }

        function temPosicaoSalva() {
            return st.nos.some(function (no) { return no.x !== null && no.x !== undefined; });
        }

        // ── Deck de consultas ────────────────────────────────────────────────
        //
        // Hub e cards de consulta não são entidades do fluxo: são o que já se perguntou SOBRE uma
        // entidade. Por isso eles não disputam coluna com sócio, contato ou imóvel — moram
        // embaixo do dono, recuados, como uma sub-lista dele.

        function ehNoConsulta(no) {
            return !!no && no.estado === 'consulta';
        }

        /** De quem cada nó de consulta pendura. A aresta de proveniência é o único vínculo. */
        function mapaProveniencia() {
            var mapa = {};

            st.arestas.forEach(function (aresta) {
                if (aresta.proveniencia) { mapa[aresta.para] = aresta.de; }
            });

            return mapa;
        }

        /**
         * Hub e cards pendurados num dono, na ordem de empilhamento e com o recuo de cada um.
         *
         * A ordem é estável por id porque "Reorganizar" não pode embaralhar um quadro que a
         * pessoa já reconhece. O imóvel não tem hub — o documento registral pendura direto nele,
         * e cai no recuo 1 pelo mesmo caminho.
         */
        function deckDeConsultas(donoId, proveniencia) {
            function filhos(paiId) {
                return st.nos.filter(function (no) {
                    return ehNoConsulta(no) && proveniencia[no.id] === paiId;
                }).sort(function (a, b) { return String(a.id).localeCompare(String(b.id)); });
            }

            var pilha = [];

            filhos(donoId).forEach(function (filho) {
                pilha.push({ no: filho, recuo: 1 });
                filhos(filho.id).forEach(function (card) { pilha.push({ no: card, recuo: 2 }); });
            });

            return pilha;
        }

        // ── Arranjo automático ───────────────────────────────────────────────

        /**
         * Hierárquico por nível, com os filhos puxados para a média dos pais e fan-outs numerosos
         * quebrados em subcolunas balanceadas.
         *
         * Não é Sugiyama completo (não minimiza cruzamento de verdade), mas resolve o que importa:
         * a rede sai em colunas legíveis por profundidade em vez de uma nuvem, e o resultado é
         * DETERMINÍSTICO — o mesmo grafo cai sempre no mesmo lugar, então "Reorganizar" não embaralha
         * o quadro que a pessoa já reconhece.
         */
        function arranjar(nosParaArranjar) {
            var alvos = nosParaArranjar || st.nos;
            var conjunto = {};
            alvos.forEach(function (no) { conjunto[no.id] = true; });

            var vizinhos = {};
            st.arestas.forEach(function (a) {
                (vizinhos[a.de] = vizinhos[a.de] || []).push(a.para);
                (vizinhos[a.para] = vizinhos[a.para] || []).push(a.de);
            });

            // 🔴 Satélite de consulta NÃO entra no esqueleto da rede.
            //
            // Ele entrou junto com o resto por ser nó como qualquer outro, e quebrou o
            // "Reorganizar": a largura de cada nível é `quantidadeFaixas * COLUNA`, então um alvo
            // com 12 consultas abria faixas novas e empurrava a cadeia societária inteira para a
            // direita. Pior, o card de documento pendurado num IMÓVEL caía na faixa relacional
            // enquanto o imóvel ficava na patrimonial, lá embaixo — a linha atravessava o quadro.
            //
            // Aqui eles saem do cálculo do esqueleto; a altura deles é RESERVADA na coluna do
            // dono e `posicionarDecks` os pendura no fim, embaixo de quem os trouxe.
            var proveniencia = mapaProveniencia();

            // Memoizado por CHAMADA de `arranjar`, nunca além dela: a altura real de um card só
            // existe depois de ele estar no DOM, e a segunda passada do arranjo mede de novo.
            var alturasOcupadas = {};

            /** Espaço vertical do nó na coluna: o card MAIS o deck de consultas pendurado nele. */
            function alturaOcupada(no) {
                if (alturasOcupadas[no.id] === undefined) {
                    alturasOcupadas[no.id] = deckDeConsultas(no.id, proveniencia).reduce(function (total, item) {
                        return total + LINHA_DECK + alturaDe(item.no);
                    }, alturaDe(no));
                }

                return alturasOcupadas[no.id];
            }

            var raiz = st.nos.filter(function (n) { return n.estado === 'raiz'; })[0] || st.nos[0];
            if (!raiz) { return; }

            var nivel = {};
            var ordem = [];
            var fila = [raiz.id];
            nivel[raiz.id] = 0;

            while (fila.length) {
                var atual = fila.shift();
                ordem.push(atual);
                (vizinhos[atual] || []).forEach(function (vizinho) {
                    if (nivel[vizinho] === undefined) {
                        nivel[vizinho] = nivel[atual] + 1;
                        fila.push(vizinho);
                    }
                });
            }

            // Ilhas (nó manual, ou nó que perdeu a aresta) ficam numa coluna própria à direita.
            //
            // ⚠️ Recomeçar o BFS dentro da ilha, para ela virar uma árvore em camadas como a rede
            // principal, foi tentado e é PIOR: empilhada numa coluna só, as ligações internas dela
            // medem a distância entre dois cards vizinhos; espalhada em camadas, cada uma passa a
            // medir uma coluna inteira. Num quadro com uma ilha de 4 nós as três arestas internas
            // saíram de 222/222/366 px para 480/961/966 px.
            //
            // O nível BFS dos imóveis é preservado: se raiz → empresa e raiz → imóvel, ambos são
            // filhos da raiz. Empurrar o imóvel para depois da cadeia societária desenhava uma
            // sequência falsa empresa → imóvel, embora essa aresta não existisse.
            var maxNivel = Object.keys(nivel).reduce(function (maior, id) {
                return Math.max(maior, nivel[id]);
            }, 0);
            st.nos.forEach(function (no) {
                if (nivel[no.id] === undefined) { nivel[no.id] = maxNivel + 1; ordem.push(no.id); }
            });

            var porNivelRelacional = {};
            var porNivelImoveis = {};
            ordem.forEach(function (id) {
                if (ehNoConsulta(st.porId[id])) { return; }

                var n = nivel[id];
                var destino = ehNoPatrimonial(st.porId[id]) ? porNivelImoveis : porNivelRelacional;
                (destino[n] = destino[n] || []).push(id);
            });

            // A rede societária define o avanço horizontal. Imóveis usam a MESMA abscissa do seu
            // nível real, mas numa faixa vertical inferior. Assim os 18 irmãos da Investigação 4
            // podem ocupar subcolunas sem empurrar sócios/netos para a direita nem parecer filhos
            // da última empresa desenhada.
            var todosNiveis = Object.keys(nivel).map(function (id) { return nivel[id]; });
            var ultimoNivel = Math.max.apply(null, todosNiveis);
            var chavesNiveis = [];
            for (var indiceNivel = 0; indiceNivel <= ultimoNivel; indiceNivel += 1) {
                chavesNiveis.push(String(indiceNivel));
            }
            // ── Repartição do quadro em subcolunas ───────────────────────────

            // Pais imediatos de cada nó, calculados UMA vez. A busca de formato roda a colocação
            // dezenas de vezes, e a lista de pais não muda entre elas: ela alimenta a assinatura
            // da família e uma média de alturas, e ambas são indiferentes à ordem.
            var paisDoNo = {};

            st.nos.forEach(function (no) {
                var n = nivel[no.id];

                paisDoNo[no.id] = (vizinhos[no.id] || []).filter(function (vizinho) {
                    return nivel[vizinho] === n - 1 && st.porId[vizinho];
                }).sort();
            });

            /**
             * Uma família é o conjunto de nós que veio exatamente dos mesmos pais imediatos.
             * Exclusivos de Fernando, compartilhados Fernando+João e exclusivos de João são três
             * blocos — misturá-los por round-robin era a origem do emaranhado da Investigação 5.
             *
             * A PARTIÇÃO é fixa; só a ordem vertical das famílias depende de onde os pais caíram.
             */
            var particoes = {};

            function particaoDoNivel(chave) {
                if (!particoes[chave]) {
                    var porAssinatura = {};

                    (porNivelRelacional[chave] || []).forEach(function (id) {
                        var pais = paisDoNo[id] || [];
                        var assinatura = pais.length ? pais.join('|') : 'sem_pai';

                        if (!porAssinatura[assinatura]) {
                            porAssinatura[assinatura] = { assinatura: assinatura, pais: pais, ids: [] };
                        }

                        porAssinatura[assinatura].ids.push(id);
                    });

                    particoes[chave] = Object.keys(porAssinatura).sort().map(function (assinatura) {
                        return porAssinatura[assinatura];
                    });
                }

                return particoes[chave];
            }

            function familiasDoNivel(chave, yDe) {
                function centroDosPais(familia) {
                    if (!familia.pais.length) { return 0; }

                    return familia.pais.reduce(function (soma, id) {
                        return soma + yDe(id) + alturaDe(st.porId[id]) / 2;
                    }, 0) / familia.pais.length;
                }

                return particaoDoNivel(chave).slice().sort(function (a, b) {
                    return (centroDosPais(a) - centroDosPais(b))
                        || (a.pais.length - b.pais.length)
                        || a.assinatura.localeCompare(b.assinatura);
                });
            }

            /** Reparte os irmãos de uma família nas subcolunas que o nível abriu. */
            function distribuirEmFaixas(ids, faixasDesejadas) {
                var quantidadeFaixas = Math.max(1, Math.min(faixasDesejadas || 1, ids.length));
                var idsPorFaixa = [];

                ids.forEach(function (id, indice) {
                    // Round-robin deixa as faixas com diferença máxima de um card (16 => 6/5/5),
                    // em vez de uma última coluna curta e visualmente pendurada.
                    var faixa = indice % quantidadeFaixas;
                    (idsPorFaixa[faixa] = idsPorFaixa[faixa] || []).push(id);
                });

                return idsPorFaixa;
            }

            /**
             * A que distância do topo do bloco está o card que deve mirar o pai.
             *
             * 🔴 É o card do MEIO, não o centro da caixa. A caixa inclui o deck de consultas
             * pendurado em cada irmão, e o deck do último é altura que não existe acima dele:
             * centrar a caixa jogava os irmãos para muito acima do pai — 250 px na investigação
             * 8 — e nenhuma das linhas saía reta. Mirando o meio, a linha do meio fica horizontal
             * e as de cima e de baixo saem espelhadas. Com número par de irmãos o alvo é o vão
             * entre os dois centrais, que é simétrico do mesmo jeito.
             */
            function eixoDaFaixa(idsDaFaixa) {
                var centros = [];
                var cursor = 0;

                (idsDaFaixa || []).forEach(function (id) {
                    centros.push(cursor + alturaDe(st.porId[id]) / 2);
                    cursor += alturaOcupada(st.porId[id]) + LINHA;
                });

                if (!centros.length) { return 0; }

                var meio = (centros.length - 1) / 2;

                return (centros[Math.floor(meio)] + centros[Math.ceil(meio)]) / 2;
            }

            // Duas idas e duas voltas bastam para o quadro parar de mudar de forma; acima disso o
            // ganho é de poucos pixels e a busca de formato roda esta conta centenas de vezes.
            var PASSADAS_REFINO = st.nos.length > 300 ? 2 : 4;

            /**
             * Endireita as linhas e fecha o sanfonado vertical, DEPOIS de a colocação por famílias
             * já ter decidido quem fica em qual coluna.
             *
             * 🔴 A colocação só sabe olhar para trás. Ela centra cada família nos PAIS e empurra
             * para baixo quem não cabe, então quem tem muitos filhos nunca descobre onde eles
             * couberam, e o vão aberto por uma família que se afastou fica aberto para sempre —
             * era daí que vinham as diagonais longas atravessando o quadro e os quilômetros de
             * branco entre uma coluna cheia e a vizinha vazia.
             *
             * Aqui cada nó pede o centro dos vizinhos de um lado só (pais nas passadas de ida,
             * filhos nas de volta) e a coluna inteira é resolvida de uma vez: entre todas as
             * posições que respeitam a ORDEM vertical e o vão mínimo, escolhe-se a que menos
             * desvia do que os nós pediram. Preservar a ordem é o que mantém a moldura "Via
             * Fulano" um retângulo e o resultado determinístico; o ajuste ótimo é o que fecha o
             * vão, porque nada segura um nó acima do vizinho de cima quando ninguém o puxa.
             *
             * Card fixado à mão entra como âncora de peso alto: ele restringe os vizinhos e não
             * sai do lugar.
             */
            function refinar(posicoes) {
                var colunas = {};

                // Agrupar por ABSCISSA, não por (nível, faixa): o card que a pessoa fixou tem x
                // próprio e precisa constar da coluna em que ele de fato aterrissou, senão vira
                // obstáculo invisível e o refino pousa um nó automático em cima dele.
                Object.keys(posicoes).forEach(function (id) {
                    if (!st.porId[id]) { return; }
                    var chaveColuna = String(Math.round(posicoes[id].x));
                    (colunas[chaveColuna] = colunas[chaveColuna] || []).push(id);
                });

                var ordemColunas = Object.keys(colunas).sort(function (a, b) { return a - b; });

                ordemColunas.forEach(function (chaveColuna) {
                    colunas[chaveColuna].sort(function (a, b) {
                        return (posicoes[a].y - posicoes[b].y) || String(a).localeCompare(String(b));
                    });
                });

                function centroDe(id) {
                    return posicoes[id].y + alturaDe(st.porId[id]) / 2;
                }

                /** Mediana dos centros dos vizinhos de UM lado; `null` quando não há nenhum. */
                function alvoDoNo(id, lado) {
                    var n = nivel[id];
                    var centros = (vizinhos[id] || []).filter(function (vizinho) {
                        return posicoes[vizinho] && st.porId[vizinho] && nivel[vizinho] === n + lado;
                    }).map(centroDe).sort(function (a, b) { return a - b; });

                    if (!centros.length) { return null; }

                    // Mediana, não média: a média entorta o nó um pouco por causa de cada vizinho
                    // distante: a mediana deixa a linha do meio reta e reparte o resto.
                    var meio = (centros.length - 1) / 2;

                    return (centros[Math.floor(meio)] + centros[Math.ceil(meio)]) / 2;
                }

                for (var passada = 0; passada < PASSADAS_REFINO; passada += 1) {
                    // 🔴 A PRIMEIRA passada olha para os FILHOS, não para os pais.
                    //
                    // A colocação que acabou de rodar já centrou cada família nos pais, então
                    // repetir esse lado só confirma o que ela decidiu; o que falta ao quadro é a
                    // informação que ela não tinha como ter — onde os filhos couberam. Começar
                    // pelos pais custou caro nos dois quadros medidos: no da Sollosit o arranjo
                    // ficava 3.640 px de largura contra 2.680, com a aresta mais longa em 1.936 px
                    // contra 1.120.
                    var lado = passada % 2 === 0 ? 1 : -1;
                    // A varredura acompanha o lado: indo para os filhos, da direita para a
                    // esquerda, para cada coluna já enxergar a seguinte recolocada.
                    var varredura = lado === -1 ? ordemColunas : ordemColunas.slice().reverse();

                    varredura.forEach(function (chaveColuna) {
                        var ids = colunas[chaveColuna];
                        var deslocamentos = [];
                        var desejados = [];
                        var pesos = [];
                        var acumulado = 0;

                        ids.forEach(function (id) {
                            var no = st.porId[id];
                            var alvo = alvoDoNo(id, lado);
                            var fixo = !posicoes[id].mover;

                            deslocamentos.push(acumulado);
                            desejados.push((fixo || alvo === null ? centroDe(id) : alvo)
                                - alturaDe(no) / 2 - acumulado);
                            // Folha sem vizinho daquele lado não tem opinião: peso baixo para ela
                            // ceder espaço a quem tem linha para endireitar, em vez de travar a
                            // coluna na posição em que caiu.
                            pesos.push(fixo ? 1e6 : (alvo === null ? 0.05 : 1));
                            // `alturaOcupada`: o deck de consultas do nó desce junto com ele.
                            acumulado += alturaOcupada(no) + LINHA;
                        });

                        crescente(desejados, pesos).forEach(function (valor, indice) {
                            var id = ids[indice];

                            if (!posicoes[id].mover) { return; }

                            posicoes[id].y = Math.round(valor + deslocamentos[indice]);
                        });
                    });
                }
            }

            /**
             * Coloca a rede inteira para uma repartição de subcolunas e DEVOLVE as coordenadas,
             * em vez de escrever nos nós.
             *
             * 🔴 Devolver é o que permite medir o quadro antes de aceitá-lo. Estimar a altura de
             * um nível pela soma dos blocos erra por um fator de três: o que estica um nível não
             * é o volume dele, é o espalhamento dos pais — cada família é centrada no pai e as
             * que não cabem se afastam. Só a colocação de verdade sabe disso, então a busca de
             * formato mede rodando esta função.
             */
            /**
             * Quantas linhas passariam POR TRÁS de um card se o quadro ficasse assim.
             *
             * 🔴 É o veto da subcoluna. Com a linha reta, o card da subcoluna 1 só é alcançado
             * atravessando a subcoluna 0: repartir um nível deixou de ser troca de altura por
             * largura e virou troca de altura por linha ilegível. Medido nos nove quadros reais,
             * 100 das 108 linhas sobre card vinham daí, e todas as 100 somem quando o nível volta
             * a ser uma coluna só.
             *
             * A conta refaz aqui o traçado de `atualizarArestas` porque é ele que decide o que a
             * pessoa vê; a ligação dentro da MESMA coluna fica de fora porque ela contorna pela
             * espinha (`rotaDeEspinha`) e nunca atravessa ninguém.
             */
            function travessiasDe(posicoes) {
                var obstaculos = [];

                Object.keys(posicoes).forEach(function (id) {
                    var no = st.porId[id];

                    if (!no || no.oculto) { return; }

                    var altura = alturaDe(no);

                    obstaculos.push({ id: id, x: posicoes[id].x, y: posicoes[id].y, w: LARGURA_NO, h: altura });

                    // O deck de consultas ainda não foi pendurado, mas o espaço dele já está
                    // reservado na coluna — e ele transborda o recuo para dentro do corredor.
                    var deck = alturaOcupada(no) - altura;

                    if (deck > 0) {
                        obstaculos.push({
                            id: id,
                            x: posicoes[id].x + RECUO_DECK,
                            y: posicoes[id].y + altura,
                            w: LARGURA_NO,
                            h: deck,
                        });
                    }
                });

                /** Liang–Barsky: o segmento entra no retângulo por mais que um raspão? */
                function atravessa(x1, y1, x2, y2, alvo) {
                    var inicio = 0;
                    var fim = 1;
                    var dx = x2 - x1;
                    var dy = y2 - y1;
                    var bordas = [-dx, dx, -dy, dy];
                    var folgas = [x1 - alvo.x, alvo.x + alvo.w - x1, y1 - alvo.y, alvo.y + alvo.h - y1];
                    var i;

                    for (i = 0; i < 4; i += 1) {
                        if (bordas[i] === 0) {
                            if (folgas[i] < 0) { return false; }
                        } else {
                            var corte = folgas[i] / bordas[i];

                            if (bordas[i] < 0) {
                                if (corte > fim) { return false; }
                                if (corte > inicio) { inicio = corte; }
                            } else {
                                if (corte < inicio) { return false; }
                                if (corte < fim) { fim = corte; }
                            }
                        }
                    }

                    return (fim - inicio) * Math.hypot(dx, dy) > 4;
                }

                var total = 0;

                st.arestas.forEach(function (aresta) {
                    if (aresta.proveniencia) { return; }

                    var de = st.porId[aresta.de];
                    var para = st.porId[aresta.para];

                    if (!de || !para || de.oculto || para.oculto) { return; }
                    if (!posicoes[aresta.de] || !posicoes[aresta.para]) { return; }

                    var origem = posicoes[aresta.de];
                    var destino = posicoes[aresta.para];

                    if (Math.abs(destino.x - origem.x) < LARGURA_NO * 0.75) { return; }

                    var direita = destino.x >= origem.x;
                    var x1 = origem.x + (direita ? LARGURA_NO : 0);
                    var y1 = origem.y + alturaDe(de) / 2;
                    var x2 = destino.x + (direita ? 0 : LARGURA_NO);
                    var y2 = destino.y + alturaDe(para) / 2;
                    var i;

                    for (i = 0; i < obstaculos.length; i += 1) {
                        if (obstaculos[i].id === aresta.de || obstaculos[i].id === aresta.para) { continue; }

                        if (atravessa(x1, y1, x2, y2, obstaculos[i])) { total += 1; return; }
                    }
                });

                return total;
            }

            function simular(faixasRelacional, faixasImoveis) {
                var posicoes = {};

                function yDe(id) {
                    if (posicoes[id]) { return posicoes[id].y; }

                    var no = st.porId[id];

                    return (no && no.y) || 0;
                }

                function registrar(id, x, y) {
                    var no = st.porId[id];

                    // Card fixado não anda: a coordenada dele continua sendo a real, e é ela que
                    // os filhos vão mirar. O cursor da coluna, porém, conta com ele.
                    posicoes[id] = conjunto[id]
                        ? { x: x, y: y, mover: true }
                        : { x: (no.x || 0), y: (no.y || 0), mover: false };
                }

                var inicioPorNivel = {};
                var inicioImoveis = {};
                var larguraTotal = 0;
                var fimPatrimonio = 0;

                // 🔴 A faixa patrimonial NÃO paga largura na rede relacional.
                //
                // Enquanto o avanço de cada nível era o MAIOR entre as subcolunas das duas faixas,
                // os 18 imóveis da investigação 4 abriam 5 subcolunas no nível 1 e empurravam os
                // contatos da empresa para 1.900 px à direita dela — um vão vazio no meio do
                // quadro, atravessado por três linhas longas. As duas faixas não podem colidir:
                // o patrimônio começa abaixo de toda a rede. Então cada uma anda no seu ritmo, e o
                // bloco patrimonial só respeita o bloco patrimonial anterior.
                chavesNiveis.forEach(function (chave) {
                    inicioPorNivel[chave] = larguraTotal;
                    larguraTotal += (faixasRelacional[chave] || 1) * COLUNA;

                    inicioImoveis[chave] = Math.max(inicioPorNivel[chave], fimPatrimonio);

                    if ((porNivelImoveis[chave] || []).length) {
                        fimPatrimonio = inicioImoveis[chave] + (faixasImoveis[chave] || 1) * COLUNA;
                    }
                });

                Object.keys(porNivelRelacional).sort(function (a, b) { return a - b; }).forEach(function (chave) {
                    var familias = familiasDoNivel(chave, yDe);
                    var faixasDoNivel = Math.max(1, faixasRelacional[chave] || 1);

                    // 🔴 Uma família ocupa quantas subcolunas o TAMANHO dela pedir, e nenhuma a
                    // mais.
                    //
                    // Fan-out de um pai só (18 imóveis, 20 sócios) precisa ser repartido por
                    // dentro: os irmãos são intercambiáveis e continuam sob o mesmo pai. Já um
                    // nível com dezenas de famílias pequenas — 17 empresas com composições
                    // societárias diferentes, como na investigação 5 — não tem o que repartir por
                    // dentro, e era esse o caso que empilhava 5.000 px numa coluna só: ali o que
                    // resolve é cada família INTEIRA numa subcoluna.
                    //
                    // ⚠️ Isso já foi um `if` entre os dois modos, e o `if` quebrava a busca de
                    // formato: no nível [10, 1, 1] o modo virava só quando as subcolunas passavam
                    // de três, e a subida 1→2→3 não melhorava nada — a busca desistia antes de
                    // chegar no arranjo bom. A cota por coluna abaixo é o mesmo comportamento nos
                    // dois extremos, sem degrau no meio.
                    var totalDoNivel = familias.reduce(function (soma, familia) {
                        return soma + familia.ids.length;
                    }, 0);
                    var cotaPorColuna = Math.max(1, Math.ceil(totalDoNivel / faixasDoNivel));
                    var cursorPorFaixa = [];
                    var indiceFaixa;
                    for (indiceFaixa = 0; indiceFaixa < faixasDoNivel; indiceFaixa += 1) {
                        cursorPorFaixa.push(-Infinity);
                    }

                    var blocos = [];

                    familias.forEach(function (familia, indiceFamilia) {
                        var colunas = Math.max(1, Math.min(
                            faixasDoNivel,
                            Math.ceil(familia.ids.length / cotaPorColuna)
                        ));
                        var idsPorFaixa = distribuirEmFaixas(familia.ids, colunas);

                        // A família fica em subcolunas CONTÍGUAS: a moldura "Via Fulano" é um
                        // retângulo, e família furada por uma vizinha deixaria de ser um bloco.
                        // Entre as janelas possíveis, a menos carregada; empate na de menor
                        // índice, que é estável.
                        var faixaBase = 0;
                        var piso = Infinity;
                        var inicio;
                        var deslocamentoJanela;

                        for (inicio = 0; inicio + idsPorFaixa.length <= faixasDoNivel; inicio += 1) {
                            var carga = -Infinity;

                            for (deslocamentoJanela = 0; deslocamentoJanela < idsPorFaixa.length; deslocamentoJanela += 1) {
                                carga = Math.max(carga, cursorPorFaixa[inicio + deslocamentoJanela]);
                            }

                            if (carga < piso) { piso = carga; faixaBase = inicio; }
                        }

                        var alturasFaixas = idsPorFaixa.map(function (idsDaFaixa) {
                            return idsDaFaixa.reduce(function (altura, id, indice) {
                                return altura + alturaOcupada(st.porId[id]) + (indice > 0 ? LINHA : 0);
                            }, 0);
                        });
                        var alturaBloco = Math.max.apply(null, [0].concat(alturasFaixas));
                        var centroDesejado = familia.pais.length
                            ? familia.pais.reduce(function (soma, id) {
                                return soma + yDe(id) + alturaDe(st.porId[id]) / 2;
                            }, 0) / familia.pais.length
                            : indiceFamilia * (ALTURA_PADRAO + LINHA) + alturaBloco / 2;
                        var eixoBloco = eixoDaFaixa(idsPorFaixa[0]);
                        var topo = Math.max(centroDesejado - eixoBloco, piso + LINHA * 1.5);

                        blocos.push({
                            faixaBase: faixaBase,
                            idsPorFaixa: idsPorFaixa,
                            altura: alturaBloco,
                            eixo: eixoBloco,
                            quantidade: familia.ids.length,
                            topo: topo,
                            centroDesejado: centroDesejado,
                        });

                        idsPorFaixa.forEach(function (ignorado, indice) {
                            cursorPorFaixa[faixaBase + indice] = topo + alturaBloco;
                        });
                    });

                    // As famílias podem precisar se afastar para não colidir, e a colocação acima
                    // só empurra para BAIXO: sem recentrar, o nível inteiro escorrega para longe
                    // dos pais.
                    //
                    // 🔴 O deslocamento é a mediana PONDERADA pelo tamanho das famílias, não a
                    // média. A média reparte o erro igualmente e entorta todo mundo um pouco:
                    // na investigação 8, o leque de 4 empresas do sócio e a única empresa vinda
                    // pelo telefone ficavam ambos 230 px fora do eixo do pai. A mediana zera o
                    // resíduo de quem tem mais nós — quatro linhas ficam retas e sobra uma
                    // torta, que é o mínimo de desvio total possível quando os dois blocos
                    // disputam a mesma altura.
                    var residuos = blocos.map(function (bloco) {
                        return { valor: bloco.centroDesejado - (bloco.topo + bloco.eixo), peso: bloco.quantidade };
                    }).sort(function (a, b) { return a.valor - b.valor; });
                    var pesoTotal = residuos.reduce(function (soma, residuo) { return soma + residuo.peso; }, 0);
                    var acumulado = 0;
                    var deslocamento = 0;

                    residuos.some(function (residuo) {
                        acumulado += residuo.peso;

                        if (acumulado * 2 >= pesoTotal) { deslocamento = residuo.valor; return true; }

                        return false;
                    });

                    blocos.forEach(function (bloco) {
                        bloco.idsPorFaixa.forEach(function (idsDaFaixa, faixa) {
                            var cursor = bloco.topo + deslocamento;

                            idsDaFaixa.forEach(function (id) {
                                registrar(id, inicioPorNivel[chave] + (bloco.faixaBase + faixa) * COLUNA, Math.round(cursor));
                                cursor += alturaOcupada(st.porId[id]) + LINHA;
                            });
                        });
                    });
                });

                refinar(posicoes);

                // A faixa patrimonial começa abaixo de toda a rede relacional. Além de eliminar
                // colisões, o corredor vazio deixa claro que as linhas diagonais voltam ao verdadeiro
                // dono; não existe uma continuação horizontal a partir da última empresa.
                var fundoRelacional = 0;

                Object.keys(porNivelRelacional).forEach(function (chave) {
                    porNivelRelacional[chave].forEach(function (id) {
                        var no = st.porId[id];

                        // Nota/imagem manual pode estar deliberadamente muito abaixo do grafo. Ela é
                        // uma anotação livre, não o limite semântico da rede que deve empurrar o
                        // patrimônio.
                        if (!no || no.estado === 'manual' || !posicoes[id]) { return; }

                        // `alturaOcupada`, não `alturaDe`: o deck de consultas do último sócio
                        // ainda não foi pendurado, e é ele quem diz onde a rede realmente acaba.
                        fundoRelacional = Math.max(fundoRelacional, posicoes[id].y + alturaOcupada(no));
                    });
                });

                var topoPatrimonio = Math.round(fundoRelacional + LINHA * 2);

                Object.keys(porNivelImoveis).sort(function (a, b) { return a - b; }).forEach(function (chave) {
                    var idsPorFaixa = distribuirEmFaixas(porNivelImoveis[chave], faixasImoveis[chave] || 1);

                    idsPorFaixa.forEach(function (idsDaFaixa, faixa) {
                        var cursor = topoPatrimonio;

                        idsDaFaixa.forEach(function (id) {
                            registrar(id, inicioImoveis[chave] + faixa * COLUNA, Math.round(cursor));

                            // O documento registral desce junto com o imóvel: ele é o deck do bem, e
                            // `posicionarDecks` o pendura pela mesma regra do hub de uma empresa. O
                            // cursor conta com ele, senão o próximo imóvel nasce por cima do PDF.
                            cursor += alturaOcupada(st.porId[id]) + LINHA;
                        });
                    });
                });

                var topo = Infinity;
                var fundo = -Infinity;

                Object.keys(posicoes).forEach(function (id) {
                    topo = Math.min(topo, posicoes[id].y);
                    fundo = Math.max(fundo, posicoes[id].y + alturaOcupada(st.porId[id]));
                });

                return {
                    posicoes: posicoes,
                    travessias: travessiasDe(posicoes),
                    largura: Math.max(LARGURA_NO, Math.max(larguraTotal, fimPatrimonio) - COLUNA + LARGURA_NO),
                    altura: isFinite(topo) ? fundo - topo : 0,
                };
            }

            // 🔴 Aqui é onde o quadro deixa de virar um fio vertical.
            //
            // O custo é o lado que está RESTRINGINDO o "ajustar à tela": a altura do quadro, ou a
            // largura reduzida à proporção de uma tela deitada. Abrir uma subcoluna troca altura
            // por largura, então a busca aceita a troca enquanto ela baixar esse custo e para
            // sozinha quando a largura assume — não há constante de altura para calibrar à mão.
            //
            // O teto de cada nível é o próprio tamanho dele: subcoluna que ninguém preenche só
            // gasta largura.
            var faixasRelacional = {};
            var faixasImoveis = {};
            var ajustes = [];

            chavesNiveis.forEach(function (chave) {
                faixasRelacional[chave] = 1;
                faixasImoveis[chave] = 1;

                // O teto é o que o nível consegue PREENCHER: ou uma subcoluna por família, ou uma
                // por irmão da maior família. Abrir além disso só gasta largura.
                var familias = particaoDoNivel(chave);
                var tetoRelacional = familias.reduce(function (maior, familia) {
                    return Math.max(maior, familia.ids.length);
                }, familias.length);
                var imoveis = (porNivelImoveis[chave] || []).length;

                if (tetoRelacional > 1) {
                    ajustes.push({ mapa: faixasRelacional, chave: chave, teto: Math.min(MAX_FAIXAS_POR_NIVEL, tetoRelacional) });
                }
                if (imoveis > 1) {
                    ajustes.push({ mapa: faixasImoveis, chave: chave, teto: Math.min(MAX_FAIXAS_POR_NIVEL, imoveis) });
                }
            });

            function custoDoQuadro(medida) {
                return Math.max(medida.largura / PROPORCAO_ALVO, medida.altura);
            }

            var arranjo = simular(faixasRelacional, faixasImoveis);
            var custoAtual = custoDoQuadro(arranjo);

            for (var rodada = 0; rodada < ajustes.length * MAX_FAIXAS_POR_NIVEL; rodada += 1) {
                var melhor = null;

                // A ordem de `ajustes` é a dos níveis, que é estável: "Reorganizar" precisa cair
                // sempre no mesmo lugar para o quadro continuar reconhecível.
                ajustes.forEach(function (ajuste) {
                    if (ajuste.mapa[ajuste.chave] >= ajuste.teto) { return; }

                    ajuste.mapa[ajuste.chave] += 1;
                    var candidato = simular(faixasRelacional, faixasImoveis);
                    ajuste.mapa[ajuste.chave] -= 1;

                    var valor = custoDoQuadro(candidato);

                    // 🔴 O veto. Formato nenhum paga uma linha por trás de card: é a diferença
                    // entre "o quadro é alto" e "não dá para seguir a linha". A comparação é com
                    // o arranjo ACEITO, não com zero — quadro que já nasce com travessia (card
                    // fixado à mão em cima de um corredor) continua podendo melhorar de formato.
                    if (candidato.travessias > arranjo.travessias) { return; }

                    // A margem de 1 px evita ficar trocando altura por largura por ganho nenhum.
                    if (valor < custoAtual - 1 && (!melhor || valor < melhor.valor)) {
                        melhor = { ajuste: ajuste, valor: valor, arranjo: candidato };
                    }
                });

                if (!melhor) { break; }

                melhor.ajuste.mapa[melhor.ajuste.chave] += 1;
                custoAtual = melhor.valor;
                arranjo = melhor.arranjo;
            }

            Object.keys(arranjo.posicoes).forEach(function (id) {
                var lugar = arranjo.posicoes[id];
                var no = st.porId[id];

                if (!no || !lugar.mover) { return; }

                no.x = lugar.x;
                no.y = lugar.y;
            });

            // 🔴 O deck vai por último, e ancorado na posição REAL do dono.
            //
            // Até a versão 9 do layout o hub e os cards de consulta iam para uma coluna própria à
            // direita de tudo. Na investigação 8 isso pôs a certidão a 2.400 px do CNPJ que ela
            // certifica: a linha de proveniência atravessava o quadro inteiro, a coluna abria mil
            // pixels de vazio à direita e responder "o que já consultei desta empresa" exigia
            // varrer a rede com o olho. Agora o deck nasce embaixo do dono, e o espaço dele já foi
            // reservado na coluna pelo `alturaOcupada` — nada colide e nada anda para a direita.
            //
            // Ancorar no dono, e não no cursor do arranjo, é o que faz o deck seguir também o card
            // que a pessoa fixou à mão e o que `afastarDosFixos` acabou de deslocar.
            function posicionarDecks() {
                st.nos.forEach(function (dono) {
                    if (ehNoConsulta(dono) || dono.x === null || dono.x === undefined) { return; }

                    var cursor = (dono.y || 0) + alturaDe(dono);

                    deckDeConsultas(dono.id, proveniencia).forEach(function (item) {
                        cursor += LINHA_DECK;

                        if (conjunto[item.no.id]) {
                            item.no.x = (dono.x || 0) + RECUO_DECK * item.recuo;
                            item.no.y = Math.round(cursor);
                        }

                        cursor += alturaDe(item.no);
                    });
                });
            }

            // O deck acompanha o dono, então ele não entra no empurra-empurra: seria afastado do
            // próprio card que descreve.
            if (nosParaArranjar) {
                afastarDosFixos(
                    nosParaArranjar.filter(function (no) { return !ehNoConsulta(no); }),
                    conjunto,
                    alturaOcupada
                );
            }

            posicionarDecks();

            // Molduras usam a posição final real e também são rederivadas ao reabrir o quadro.
            calcularGruposLayout();
        }

        /**
         * A sequência não-decrescente mais próxima de `desejados`, pesada por `pesos`.
         *
         * É o passo que resolve uma coluna inteira de uma vez no refino: cada nó diz onde queria
         * estar (a mediana dos vizinhos), e aqui sai a colocação que menos desvia desses pedidos
         * SEM inverter a ordem vertical nem invadir o vão do vizinho — o vão já saiu da conta
         * antes, descontado de cada pedido, então "não-decrescente" e "não colide" viram a mesma
         * coisa.
         *
         * Algoritmo de blocos adjacentes: enquanto o último bloco quiser ficar acima do anterior,
         * os dois viram um só na média pesada. Cada nó entra e sai uma vez — a coluna sai
         * resolvida em tempo linear, e a busca de formato pode rodar isto centenas de vezes.
         */
        function crescente(desejados, pesos) {
            var blocos = [];

            desejados.forEach(function (desejado, indice) {
                var peso = Math.max(pesos[indice] || 0, 0.001);
                var bloco = { soma: desejado * peso, peso: peso, valor: desejado, total: 1 };

                blocos.push(bloco);

                while (blocos.length > 1 && blocos[blocos.length - 2].valor > blocos[blocos.length - 1].valor) {
                    var ultimo = blocos.pop();
                    var anterior = blocos.pop();
                    var soma = anterior.soma + ultimo.soma;
                    var pesoFundido = anterior.peso + ultimo.peso;

                    blocos.push({
                        soma: soma,
                        peso: pesoFundido,
                        valor: soma / pesoFundido,
                        total: anterior.total + ultimo.total,
                    });
                }
            });

            var saida = [];

            blocos.forEach(function (bloco) {
                for (var repeticao = 0; repeticao < bloco.total; repeticao += 1) { saida.push(bloco.valor); }
            });

            return saida;
        }

        /**
         * Um card arrastado é obstáculo, não sugestão. Depois do arranjo hierárquico, encontra a
         * vaga vertical livre mais próxima para cada nó automático. Assim a expansão respeita a
         * decisão manual sem aceitar que ela recrie justamente a sobreposição que estamos
         * eliminando. A ordem e os candidatos são determinísticos.
         *
         * 🔴 A altura de um obstáculo é a do card MAIS o deck de consultas pendurado nele
         * (`alturaOcupada`). O deck não está em `ocupados` — ele é reancorado logo depois, no
         * `posicionarDecks` — e medir só o card faria um nó automático pousar em cima da certidão
         * de um card que a pessoa fixou à mão.
         */
        function afastarDosFixos(moveis, conjuntoMoveis, alturaOcupada) {
            var margemHorizontal = 32;
            var ocupados = st.nos.filter(function (no) {
                return !conjuntoMoveis[no.id] && no.x !== null && no.x !== undefined;
            });

            function cruzaHorizontal(a, b) {
                return a.x < b.x + LARGURA_NO + margemHorizontal
                    && a.x + LARGURA_NO + margemHorizontal > b.x;
            }

            function cabe(no, y) {
                var altura = alturaOcupada(no);
                return !ocupados.some(function (outro) {
                    if (!cruzaHorizontal(no, outro)) { return false; }
                    var topoOutro = outro.y || 0;
                    return y < topoOutro + alturaOcupada(outro) + LINHA
                        && y + altura + LINHA > topoOutro;
                });
            }

            moveis.slice().sort(function (a, b) {
                return (a.x - b.x) || (a.y - b.y) || String(a.id).localeCompare(String(b.id));
            }).forEach(function (no) {
                var desejado = no.y || 0;
                var altura = alturaOcupada(no);
                var candidatos = [desejado];

                ocupados.forEach(function (outro) {
                    if (!cruzaHorizontal(no, outro)) { return; }
                    candidatos.push((outro.y || 0) - altura - LINHA);
                    candidatos.push((outro.y || 0) + alturaOcupada(outro) + LINHA);
                });

                candidatos.sort(function (a, b) {
                    return Math.abs(a - desejado) - Math.abs(b - desejado) || a - b;
                });

                var livre = candidatos.find(function (y) { return cabe(no, y); });
                no.y = Math.round(livre === undefined ? desejado : livre);
                ocupados.push(no);
            });
        }

        function alturaDe(no) {
            var el = st.elementos[no.id];
            return el ? el.offsetHeight : ALTURA_PADRAO;
        }

        function posicionarFaltantes(estruturaMudou) {
            var faltantes = st.nos.filter(function (no) { return no.x === null || no.x === undefined; });

            if (faltantes.length === 0 && !estruturaMudou) { return false; }

            // Primeira abertura: arranja tudo. Quando uma expansão acrescenta nós OU apenas novas
            // ligações, recompõe toda a rede automática; posicionar só os recém-chegados calculava
            // coordenadas contra um layout ideal que os antigos não ocupavam mais e criava
            // sobreposições (caso real: duas PFs ligadas às mesmas três empresas).
            //
            // Card arrastado fica fixado e nó manual preserva a posição. O botão Organizar é a
            // intenção explícita de limpar essas exceções e reconstruir o quadro inteiro.
            var primeiraAbertura = faltantes.length === st.nos.length;
            var alvos = primeiraAbertura ? null : st.nos.filter(function (no) {
                return no.estado !== 'manual' && !no.fixado;
            });

            if (alvos && alvos.length === 0) { return false; }

            arranjar(alvos);

            return alvos === null ? { todos: true } : { todos: false, lista: alvos };
        }

        /** Reposiciona sem recriar o DOM — usado na 2ª passada do arranjo e depois do desfazer. */
        function reposicionar() {
            st.nos.forEach(function (no) {
                var el = st.elementos[no.id];
                if (el) { el.style.transform = 'translate(' + (no.x || 0) + 'px,' + (no.y || 0) + 'px)'; }
            });

            reposicionarGruposLayout();

            atualizarArestas();
            desenharMinimapa();
        }

        // ── Desenho ──────────────────────────────────────────────────────────

        /**
         * Uma faixa de cor por FAMÍLIA do quadro, e nenhuma família a menos de ~40° da vizinha.
         *
         * 🔴 Pessoa era violeta (#6d28d9) e consulta é índigo (#4338ca): 18° de matiz separando as
         * DUAS famílias mais numerosas do quadro. No ícone de 38px, com zoom afastado, os dois
         * quadrados liam como o mesmo roxo — quem olhava a rede não distinguia quem é gente do que
         * é certidão paga. Pessoa passou para magenta profundo, do outro lado da roda; o índigo da
         * consulta fica intacto, porque ele já carrega fundo, borda, kicker e atalho no CSS.
         *
         * Contato (telefone, e-mail, localização) virou UMA faixa de azul-céu: o telefone estava no
         * violeta da pessoa e o e-mail no rosa que agora é dela. Os três se distinguem por ÍCONE e
         * kicker, não por matiz — são a mesma família e cabem na mesma faixa. O tom é mais claro
         * que o marinho da raiz de propósito: `#0369a1` ficava a ΔE 16 dela, perto demais para
         * três tipos de nó passarem a usá-lo. Imagem desceu para a pedra da anotação: as duas são
         * material que o usuário mesmo colou no quadro, não dado de origem.
         *
         * ⚠️ Cor de família é ÍCONE (grafismo, 3:1 basta). O chip continua vindo de `chipDoNo` —
         * `informacao` usa a ardósia `#475569` — então nenhum texto miúdo depende destes valores.
         */
        var CHIP = {
            raiz: { cor: '#1e4679', rotulo: 'Raiz' },
            provisoria: { cor: '#b45309', rotulo: 'Raiz provisória' },
            PF: { cor: '#be185d', rotulo: 'CPF' },
            PJ: { cor: '#0f766e', rotulo: 'CNPJ' },
            incompleto: { cor: '#b45309', rotulo: 'Sem CPF' },
            // Raiz aberta sem virar Cliente: abrir deixou de exigir nome (2026-08-28), então o
            // card é o único lugar em que essa pendência aparece antes de ela virar beco na
            // primeira tentativa de guardar um relacionado.
            semCadastro: { cor: '#b45309', rotulo: 'Cadastro pendente' },
            bem: { cor: '#166534', rotulo: 'Bem' },
            manual: { cor: '#78716c', rotulo: 'Nota' },
            imagem: { cor: '#44403c', rotulo: 'Imagem' },
            informacao: { cor: '#475569', rotulo: 'Cadastro' },
            consultas: { cor: '#4338ca', rotulo: 'Consultas' },
            grupo: { cor: '#475569', rotulo: 'Grupo' },
        };

        /**
         * Pasta de folhas: ícone, cor e o rótulo do kicker, por família.
         *
         * A cor é a MESMA do card que ela recolhe — a pasta de telefones é azul-contato porque é
         * disso que ela é feita. Cor própria faria a pasta parecer uma quarta natureza de nó.
         */
        var GRUPOS_FOLHA = {
            telefone: { tipo: 'Telefones', icone: ICONES.telefone, cor: '#0284c7' },
            email: { tipo: 'E-mails', icone: ICONES.email, cor: '#0284c7' },
            localizacao: { tipo: 'Endereços', icone: ICONES.localizacao, cor: '#0284c7' },
            parente: { tipo: 'Pessoas ligadas', icone: ICONES.pessoa, cor: '#be185d' },
            imovel: { tipo: 'Imóveis', icone: ICONES.bem, cor: '#166534' },
        };

        function ehNoGrupo(no) {
            return !!(no && no.estado === 'grupo' && no.grupo);
        }

        function familiaDoGrupo(no) {
            return (ehNoGrupo(no) && GRUPOS_FOLHA[no.grupo.familia]) || GRUPOS_FOLHA.telefone;
        }

        // ── Prévia do endereço (satélite + fachada) ──────────────────────────

        /**
         * O grafo entrega `no.previa = {token, dados}`: `dados` já vem pronto quando o servidor
         * tinha tudo em cache, e vem `null` quando falta ir à rede. Buscar aqui, e não no grafo,
         * é o que impede uma rede de vinte empresas de geocodificar vinte endereços antes do
         * primeiro pixel — o custo é nosso e prévia que ninguém abriu não se paga.
         */
        function previaDoNo(no) {
            return (no.previa && no.previa.dados) || null;
        }

        function imagemDaPrevia(previa, tamanho) {
            if (!previa) { return null; }

            // A fachada é o que se reconhece; o satélite é o que sempre existe. Onde a rua nunca
            // foi fotografada, o telhado ainda situa o lote.
            if (previa.fachada) {
                return {
                    url: previa.fachada[tamanho],
                    data: previa.fachada.capturada_em_rotulo,
                    tipo: 'fachada',
                };
            }

            return previa.satelite ? { url: previa.satelite[tamanho], data: null, tipo: 'satelite' } : null;
        }

        var AVISO_SEM_FACHADA = {
            sem_cobertura: 'O Google Street View nunca fotografou esta rua.',
            endereco_impreciso: 'O endereço cadastral não tem número, então a coordenada é o centro da região, mostrar uma fachada aqui seria mostrar a casa errada.',
            pendente: 'Prévia ainda não carregada.',
        };

        /**
         * Quem tem direito à foto do endereço: o card de localização E a pasta que recolhe vários.
         *
         * A pasta herda a prévia do primeiro item (`GrafoService::pendurarGrupo`), então os dois
         * passam pelo mesmo carregamento preguiçoso — não há uma segunda máquina de imagem.
         */
        function ehNoLocalizacao(no) {
            if (!no) { return false; }
            if (no.estado === 'informacao') { return no.tipo_informacao === 'localizacao'; }

            return ehNoGrupo(no) && no.grupo.familia === 'localizacao';
        }

        /** Quantas linhas da pasta cabem no card sem ele virar uma lista rolável dentro do quadro. */
        var AMOSTRA_GRUPO = 3;

        /**
         * O miolo do card de pasta: as primeiras linhas de verdade + o resto contado.
         *
         * 🔴 A pasta MOSTRA antes de abrir. Um card escrito só "Telefones · 10" obriga a abrir para
         * saber se há algo ali, e aí a pasta não economizou nada — trocou 10 cards por 1 clique e
         * 10 cards. Com três linhas visíveis, a maioria das perguntas ("é o mesmo DDD?", "tem
         * e-mail corporativo?") se responde com o quadro fechado.
         */
        function htmlAmostraDoGrupo(no) {
            var dados = no.grupo || {};
            var itens = dados.itens || [];
            var amostra = itens.slice(0, AMOSTRA_GRUPO);
            var restante = Math.max(0, (dados.total || itens.length) - amostra.length);

            if (!amostra.length) { return ''; }

            return '<div class="inv-grupo-amostra">'
                + amostra.map(function (item) {
                    return '<div class="inv-grupo-linha">'
                        + '<span class="inv-grupo-valor">' + esc(item.rotulo || '') + '</span>'
                        + (item.sub ? '<span class="inv-grupo-detalhe">' + esc(item.sub) + '</span>' : '')
                        + '</div>';
                }).join('')
                // Affordance explícita: chevron sozinho não diz que há mais nem quanto. O rodapé
                // conta o resto e nomeia o gesto — abrir a pasta é ler, desenhar é outro botão.
                + '<div class="inv-grupo-rodape">'
                + (dados.aberto
                    ? 'desenhados no quadro'
                    : (restante ? '+' + restante + ' · ver todos' : 'ver todos'))
                + '</div>'
                + '</div>';
        }

        function htmlMiniaturaPrevia(no) {
            var imagem = imagemDaPrevia(previaDoNo(no), 'miniatura');

            if (!imagem) {
                // Placeholder só enquanto existe token: sem ele não há prévia a esperar, e um
                // retângulo cinza permanente no card seria ruído.
                return no.previa && no.previa.token
                    ? '<span class="inv-no-previa" data-inv-previa><span class="inv-no-previa-vazio">Carregando imagem…</span></span>'
                    : '';
            }

            // 🔴 Na PASTA a foto é de UM dos endereços, não do conjunto. Sem dizer qual, ela se
            // apresenta como "o endereço desta pessoa" — o mesmo defeito que a data da captura
            // existe para evitar (§18.3). O selo nomeia a posição, e a linha correspondente é a
            // primeira da amostra logo abaixo.
            var deQuantos = ehNoGrupo(no) && no.grupo.total > 1
                ? '<span class="inv-no-previa-ordem">1 de ' + no.grupo.total + '</span>'
                : '';

            // `return_error_code=true` faz o Google devolver 404 em vez de um cinza "sem imagem":
            // o card esconde a tira inteira em vez de exibir ícone de imagem quebrada.
            return '<span class="inv-no-previa" data-inv-previa>'
                + '<img src="' + esc(imagem.url) + '" alt="' + esc(imagem.tipo === 'fachada'
                    ? 'Fachada do endereço' : 'Vista aérea do endereço') + '" loading="lazy" draggable="false"'
                + ' onerror="this.closest(\'[data-inv-previa]\').remove()">'
                + deQuantos
                // 🔴 Carimbo colado na imagem, nunca em tooltip: foto de 2019 sem data, num
                // dossiê, é lida como o imóvel de hoje.
                + (imagem.data ? '<span class="inv-no-previa-data">' + esc(imagem.data) + '</span>' : '')
                + '</span>';
        }

        /**
         * Troca o token pela prévia de verdade. Uma vez por token por sessão: o resultado é
         * guardado no próprio nó, então reabrir o quadro ou repintar o card não repete a chamada.
         */
        var previasEmVoo = {};

        async function carregarPrevia(no) {
            if (!no.previa || !no.previa.token || no.previa.dados) { return false; }

            var token = no.previa.token;

            if (previasEmVoo[token]) { return previasEmVoo[token]; }

            // A promessa resolve com o RESULTADO, e quem espera é que o grava no próprio nó. Ela
            // guardar em `no` direto atenderia só o primeiro chamador: dois nós que compartilham
            // endereço compartilham o token, e o segundo ficaria esperando para sempre por um
            // dado que foi escrito no objeto do primeiro.
            previasEmVoo[token] = (async function () {
                try {
                    var dados = await getJson('/app/investigacao/' + st.id + '/localizacao/' + token);

                    return { previa: dados.previa || null, manterToken: true };
                } catch (e) {
                    // Endereço que a origem não resolve é caso comum, não erro de sistema: derrubar
                    // o token marca como resolvido-sem-imagem e evita repetir a cada repintura.
                    return { previa: null, manterToken: false };
                }
            })();

            var resultado;

            try {
                resultado = await previasEmVoo[token];
            } finally {
                delete previasEmVoo[token];
            }

            no.previa.dados = resultado.previa;

            if (!resultado.manterToken) { no.previa.token = null; }

            return true;
        }

        /**
         * Bloco do painel lateral: fachada grande, satélite e o link para andar pela rua.
         *
         * A rua arrastável (Embed API) vale mais que a foto parada numa diligência — dá para
         * conferir a numeração do vizinho e ver se o portão é de casa ou de galpão —, mas ela
         * carrega um iframe do Google, então só entra sob clique. O que abre junto do painel é
         * imagem estática.
         */
        function blocoPreviaLocalizacao(no) {
            var previa = previaDoNo(no);

            if (!previa) {
                return no.previa && no.previa.token
                    ? '<div class="inv-secao" data-inv-previa-painel><p class="inv-previa-aviso">Carregando imagens do endereço…</p></div>'
                    : '';
            }

            var partes = '';

            if (previa.fachada) {
                partes += '<figure class="inv-previa-figura">'
                    + '<img src="' + esc(previa.fachada.preview) + '" alt="Fachada do endereço" loading="lazy">'
                    + '<figcaption class="inv-previa-legenda"><span>Fachada · Google Street View</span>'
                    // 🔴 A data fica ao lado da imagem, não escondida: o Street View fotografa de
                    // meses a uma década atrás, e sem o carimbo a foto se apresenta como o imóvel
                    // de hoje dentro de um dossiê.
                    + (previa.fachada.capturada_em_rotulo
                        ? '<strong>Imagem de ' + esc(previa.fachada.capturada_em_rotulo) + '</strong>'
                        : '<strong>Data da captura não informada</strong>')
                    + '</figcaption></figure>';
            } else if (previa.fachada_ausente && previa.fachada_ausente !== 'pendente') {
                partes += '<p class="inv-previa-aviso">' + esc(AVISO_SEM_FACHADA[previa.fachada_ausente] || '') + '</p>';
            }

            if (previa.satelite) {
                partes += '<figure class="inv-previa-figura">'
                    + '<img src="' + esc(previa.satelite.preview) + '" alt="Vista aérea do endereço" loading="lazy">'
                    + '<figcaption class="inv-previa-legenda"><span>Vista aérea</span>'
                    + (previa.ponto && previa.ponto.precisao === 'aproximada'
                        ? '<strong>Centro da região</strong>'
                        : '<strong>Endereço localizado</strong>')
                    + '</figcaption></figure>';
            }

            if (!partes) { return ''; }

            var acoes = '<div class="inv-previa-legenda">'
                + (previa.fachada && previa.fachada.incorporavel
                    ? '<button type="button" class="inv-link-discreto" data-inv-abrir-rua>Andar pela rua</button>'
                    : '<span></span>')
                + '<a class="inv-link-discreto" href="' + esc(previa.mapa_url) + '" target="_blank" rel="noopener">Abrir no Google Maps</a>'
                + '</div>';

            return '<div class="inv-secao" data-inv-previa-painel>'
                + '<p class="inv-secao-titulo">Imagens do endereço</p>'
                + '<div class="inv-previa-grade">' + partes + '</div>'
                + acoes
                + '<div data-inv-rua></div>'
                + '</div>';
        }

        /** Espelho de `Bem::CONFIANCAS`, cortado para caber no chip. O longo fica no `title`. */
        var CONFIANCA_CURTA = {
            CONFIRMADO: 'Confirmado',
            REGISTRO_OFICIAL: 'Oficial',
            INDICIO: 'Indício',
            DECLARADO: 'Declarado',
        };

        // Vereditos do presenter que estouram os ~61px do chip e passavam por cima do título.
        // Mesma saída do nó de veículo: encurta o TEXTO; o rótulo inteiro fica no `title` e no
        // drawer. `chipDe` cai aqui só no ramo de consulta.
        var VEREDITO_CURTO = {
            'Óbito informado': 'Óbito',
            'Titular falecido': 'Óbito',
        };

        /** "Endereços associados" · "Possíveis parentes" → o rótulo que cabe na pílula do card. */
        function rotuloCurtoLista(titulo) {
            var mapa = {
                'Endereços associados': 'Endereços',
                'Telefones associados': 'Telefones',
                'E-mails associados': 'E-mails',
                'Possíveis parentes': 'Parentes',
                'Registros encontrados': 'Registros',
                'Quadro societário (QSA)': 'Sócios',
            };
            if (mapa[titulo]) { return mapa[titulo]; }

            var limpo = String(titulo || '')
                .replace(/\s+\(.*\)$/, '')
                .replace(/\s+(associad[oa]s?|localizad[oa]s?|encontrad[oa]s?|vinculad[oa]s?)$/i, '');

            return limpo.length > 20 ? limpo.slice(0, 19) + '…' : limpo;
        }

        // Relações cujo total corre CONTRA o alvo: pílula vermelha, não cinza.
        var RX_ACHADO_PERIGO = /óbito|falec|protesto|pend[êe]nc|d[íi]vida|execuç|sanç|impediment|embargo|autuaç|apontament|inid[ôo]ne|inabilit/i;

        /**
         * Faixa de achados do card de consulta: os TOTAIS das relações que a fonte trouxe, lidos
         * direto do `resumo` que o `GrafoService::resumoDoBloco` já monta — o mesmo do drawer.
         * "Consta" e a data não diziam QUANTOS: protestos, endereços, parentes exigiam abrir o
         * lote. Fonte negativa não tem relação com linha → a faixa não nasce.
         */
        function htmlAchadosDaConsulta(no) {
            if (no.estado !== 'consulta' || !no.consulta || no.consulta.hub) { return ''; }

            var listas = ((no.consulta.resumo || {}).listas || []).filter(function (lista) {
                return lista && lista.titulo && Number(lista.total || (lista.linhas || []).length) > 0;
            }).slice(0, 4);

            if (!listas.length) { return ''; }

            return '<div class="inv-no-achados">' + listas.map(function (lista) {
                var n = Number(lista.total || (lista.linhas || []).length);
                var perigo = RX_ACHADO_PERIGO.test(lista.titulo);

                return '<span class="inv-no-pilula' + (perigo ? ' is-perigo' : '') + '">'
                    + esc(rotuloCurtoLista(lista.titulo)) + ' <b>' + esc(String(n)) + '</b></span>';
            }).join('') + '</div>';
        }

        function chipDe(no) {
            // Óbito vence os demais chips da PF: muda o alvo prático do quadro (o patrimônio
            // passa a responder pelo espólio) e é o que quem lê precisa ver antes de tudo.
            // Sem gênero no rótulo — a Receita devolve o ano, não o gênero da pessoa.
            if (no.falecido) {
                return { cor: '#7f1d1d', rotulo: no.obito_ano ? 'Óbito ' + no.obito_ano : 'Óbito' };
            }
            if (no.tipo_pessoa === 'PF' && no.meta && no.meta.situacao_cpf) {
                var situacaoCpf = no.meta.situacao_cpf;
                return {
                    cor: situacaoCpf === 'Regular' ? '#166534' : (situacaoCpf === 'Cancelado' || situacaoCpf === 'Nulo' ? '#991b1b' : '#92400e'),
                    rotulo: 'CPF ' + situacaoCpf.toLocaleLowerCase('pt-BR') + ' · ' + no.cpf_origem,
                    curto: situacaoCpf === 'Pendente de regularização' ? 'CPF pendente'
                        : (situacaoCpf === 'Titular falecido' ? 'Óbito' : 'CPF ' + situacaoCpf.toLocaleLowerCase('pt-BR')),
                };
            }
            if (no.raiz_provisoria) { return CHIP.provisoria; }
            // A pasta não tem chip: o título já é "Telefones" e o contador já está no subtítulo.
            // Um terceiro rótulo dizendo "Grupo" seria a mesma informação escrita três vezes.
            if (ehNoGrupo(no)) { return CHIP.grupo; }
            if (no.hipotese) { return { cor: '#b45309', rotulo: 'Indício' }; }
            // Raiz que ainda não é Cliente. `participante` também conta como pendente: é o mesmo
            // critério de `guardavel` no servidor, onde a raiz antiga continua promovível.
            if (no.estado === 'raiz' && (!no.alvo || no.alvo.tipo !== 'cliente')) { return CHIP.semCadastro; }
            if (no.estado === 'raiz') { return CHIP.raiz; }
            if (no.estado === 'incompleto') { return CHIP.incompleto; }
            if (no.estado === 'manual') { return no.tipo_manual === 'imagem' ? CHIP.imagem : CHIP.manual; }
            if (no.estado === 'informacao') { return CHIP.informacao; }
            if (no.estado === 'consulta') {
                if (no.consulta && no.consulta.hub) { return CHIP.consultas; }

                // O card carrega o veredito do PRESENTER (o mesmo de `/app/consultas`): "Nada
                // consta" e "Consta" precisam ler igual nas duas telas.
                //
                // 🔴 Veredito que MUDOU rouba a cor do chip. O rótulo continua sendo o veredito de
                // hoje — quem troca é o vermelho, que só diz "olhe esta". Sem ele, quinze "Nada
                // consta" e a execução que virou "Consta" leem idênticas no quadro, e o dia em que
                // a certidão virou fica escondido no próprio histórico. O que era ANTES fica na
                // linha de meta logo abaixo: cor que alarma sem explicar é ruído.
                var veredito = (no.consulta && no.consulta.situacao) || 'Consultado';

                return {
                    cor: no.consulta && no.consulta.mudou_veredito
                        ? '#991b1b'
                        : ((no.consulta && no.consulta.situacao_cor) || CHIP.consultas.cor),
                    rotulo: veredito,
                    // "Óbito informado" tem ~85px e o chip é ABSOLUTO no canto — passava por cima
                    // do título. O texto inteiro segue no `title` e no drawer.
                    curto: VEREDITO_CURTO[veredito] || veredito,
                };
            }
            if (no.estado === 'bem') {
                // Imóvel e veículo mostram a CONFIANÇA no chip, e não o tipo do bem: o tipo já
                // está no kicker e no ícone, enquanto "Indício" × "Cadastro oficial" é o que
                // decide se aquele carro serve para pedir penhora hoje.
                if ((ehNoImovel(no) || ehNoVeiculo(no)) && no.bem && no.bem.confianca_rotulo) {
                    return {
                        cor: no.bem.confianca_cor || CHIP.bem.cor,
                        rotulo: no.bem.confianca_rotulo,
                        // 🔴 O chip é ABSOLUTO no canto do card e "Cadastro oficial" ocupava 104px
                        // dos 208 da linha de identidade — em cima da placa, que é o título do
                        // card de veículo. Encurtar o TEXTO (o rótulo inteiro segue no `title` e
                        // na ficha) resolve sem empurrar a placa nem crescer o card.
                        curto: CONFIANCA_CURTA[no.bem.confianca] || no.bem.confianca_rotulo,
                    };
                }

                return { cor: CHIP.bem.cor, rotulo: (no.bem && no.bem.tipo_rotulo) || CHIP.bem.rotulo };
            }
            return CHIP[no.tipo_pessoa] || CHIP.PJ;
        }

        function aparenciaNo(no) {
            if (ehNoGrupo(no)) { return familiaDoGrupo(no); }
            if (no.estado === 'consulta') {
                return {
                    tipo: no.consulta && no.consulta.hub ? 'Consultas realizadas' : 'Consulta',
                    icone: ICONES.consulta,
                    cor: '#4338ca',
                };
            }
            if (no.estado === 'informacao') {
                // Contato é UMA família, no azul-royal de `GRUPOS_VINCULO.cadastro`. O que separa
                // telefone de e-mail de endereço é o ícone e o kicker, não a matiz — e as matizes
                // que eles ocupavam eram justamente as da pessoa (violeta e rosa).
                var informacoes = {
                    telefone: { tipo: 'Telefone', icone: ICONES.telefone, cor: '#0284c7' },
                    email: { tipo: 'E-mail', icone: ICONES.email, cor: '#0284c7' },
                    // Só nasce como ponto de partida: a placa que abriu o caso e ainda não é bem
                    // desenhado do alvo. Placa que já é bem é o próprio card do veículo.
                    placa: { tipo: 'Placa', icone: ICONES.veiculo, cor: '#0284c7' },
                    localizacao: { tipo: 'Localização', icone: ICONES.localizacao, cor: '#0284c7' },
                    pessoa_relacionada: { tipo: 'Pessoa relacionada', icone: ICONES.pessoa, cor: '#be185d' },
                };
                return informacoes[no.tipo_informacao] || { tipo: 'Dado cadastral', icone: ICONES.detalhes, cor: '#475569' };
            }
            if (no.estado === 'manual') {
                // Imagem e anotação são a mesma família: material que o usuário colou no quadro.
                // A pedra as agrupa e tira a imagem do azul de contato, que já tem três tipos.
                return no.tipo_manual === 'imagem'
                    ? { tipo: 'Imagem', icone: ICONES.imagem, cor: '#44403c' }
                    : { tipo: 'Anotação', icone: ICONES.nota, cor: '#78716c' };
            }
            if (no.estado === 'bem') {
                // Veículo continua sendo patrimônio, mas com matiz e ícone próprios: grafite de
                // chapa contra o verde de imóvel. Sem isso as duas classes de bem que o quadro
                // mais desenha juntas eram o mesmo card com outro texto dentro.
                if (ehNoVeiculo(no)) {
                    return { tipo: (no.bem && no.bem.tipo_rotulo) || 'Veículo', icone: ICONES.veiculo, cor: '#334155' };
                }

                return { tipo: (no.bem && no.bem.tipo_rotulo) || 'Bem localizado', icone: ICONES.bem, cor: '#166534' };
            }
            if (no.tipo_pessoa === 'PF' || no.estado === 'incompleto') {
                return { tipo: 'Pessoa', icone: ICONES.pessoa, cor: no.estado === 'incompleto' ? '#b45309' : '#be185d' };
            }

            return { tipo: 'Empresa', icone: ICONES.empresa, cor: no.estado === 'raiz' ? '#1e4679' : '#0f766e' };
        }

        function statusCnpj(valor) {
            var normalizado = String(valor || '').trim().toUpperCase();

            if (normalizado.indexOf('ATIV') === 0) {
                return { fundo: '#dcfce7', texto: '#166534', icone: '✓', rotulo: 'Ativa' };
            }

            if (['BAIXADA', 'INAPTA', 'SUSPENSA', 'NULA'].indexOf(normalizado) !== -1) {
                return { fundo: '#fee2e2', texto: '#991b1b', icone: '×', rotulo: normalizado.charAt(0) + normalizado.slice(1).toLowerCase() };
            }

            return {
                fundo: '#fef3c7',
                texto: '#92400e',
                icone: '•',
                rotulo: normalizado ? normalizado.charAt(0) + normalizado.slice(1).toLowerCase() : 'Não informada',
            };
        }

        function statusInscricaoEstadual(valor) {
            var normalizado = String(valor || '').trim().toUpperCase();

            if (normalizado.indexOf('HABILIT') === 0 || normalizado.indexOf('ATIV') === 0 || normalizado.indexOf('REGULAR') === 0) {
                return { fundo: '#dcfce7', texto: '#166534', icone: '✓' };
            }

            if (['INAPT', 'BAIX', 'SUSPENS', 'INABILIT', 'NUL'].some(function (prefixo) { return normalizado.indexOf(prefixo) === 0; })) {
                return { fundo: '#fee2e2', texto: '#991b1b', icone: '×' };
            }

            return { fundo: '#fef3c7', texto: '#92400e', icone: '•' };
        }

        function descricaoAtividadePrincipal(valor) {
            var atividade = String(valor || '').trim();

            // A ficha cadastral interna preserva `codigo — descricao`; no card, o código CNAE
            // compete com a informação útil. Mantemos somente a descrição, sem alterar o dado.
            return atividade.replace(/^\s*[\d.\-/]+\s*(?:—|–|-)\s*/, '').trim() || atividade;
        }

        function valorMetaHtml(par) {
            var valor = par[1];
            var tipo = par[2] || 'texto';

            if (tipo === 'status') {
                var status = statusCnpj(valor);
                return '<strong class="inv-no-meta-valor is-status" style="background-color: ' + status.fundo
                    + '; color: ' + status.texto + '" title="' + esc(valor) + '"><span aria-hidden="true">'
                    + status.icone + '</span>' + esc(status.rotulo) + '</strong>';
            }

            if (tipo === 'tag') {
                return '<strong class="inv-no-meta-valor is-tag" style="background-color: var(--ui-tint-action-bg); color: var(--ui-tint-action-text)" title="'
                    + esc(valor) + '">' + esc(valor) + '</strong>';
            }

            if (tipo === 'atividade') {
                return '<strong class="inv-no-meta-valor is-atividade" style="background-color: var(--ui-tint-action-bg); color: var(--ui-tint-action-text)" title="'
                    + esc(valor) + '"><span>' + esc(valor) + '</span></strong>';
            }

            if (tipo === 'indisponivel') {
                return '<strong class="inv-no-meta-valor is-indisponivel" style="background-color: var(--ui-surface-muted); color: var(--ui-text-muted)" title="'
                    + esc(valor) + '">' + esc(valor) + '</strong>';
            }

            if (tipo === 'ie') {
                var statusIe = statusInscricaoEstadual(par[3]);
                return '<strong class="inv-no-meta-valor is-status is-ie" style="background-color: ' + statusIe.fundo
                    + '; color: ' + statusIe.texto + '" title="' + esc(valor) + '"><span aria-hidden="true">'
                    + statusIe.icone + '</span><span class="inv-no-meta-status-texto">' + esc(valor) + '</span></strong>';
            }

            if (tipo === 'alerta' || tipo === 'perigo') {
                var fundoAlerta = tipo === 'perigo' ? '#fee2e2' : '#fef3c7';
                var textoAlerta = tipo === 'perigo' ? '#991b1b' : '#92400e';
                return '<strong class="inv-no-meta-valor is-alerta" style="background-color: ' + fundoAlerta
                    + '; color: ' + textoAlerta + '" title="' + esc(valor) + '">' + esc(valor) + '</strong>';
            }

            return '<strong class="inv-no-meta-valor" title="' + esc(valor) + '">' + esc(valor) + '</strong>';
        }

        function linhasMetaDoNo(no) {
            if (no.estado === 'consulta') {
                var dadosConsulta = no.consulta || {};

                // Hub fechado precisa denunciar dinheiro parado em fila: sem isto, o único jeito de
                // saber que há documento pago esperando a origem é abrir o grupo.
                if (dadosConsulta.hub) {
                    var linhasHub = [];
                    if (dadosConsulta.aguardando > 0) {
                        linhasHub.push(['Aguardando a origem', String(dadosConsulta.aguardando)]);
                    }
                    // "12 fontes" não decide nada; o preço decide a PRÓXIMA compra. O rótulo já
                    // vem formatado do servidor — o canvas não tem formatador de moeda, e um
                    // improvisado aqui faria o mesmo valor ler diferente de `/app/consultas`.
                    if (dadosConsulta.gasto) {
                        linhasHub.push(['Gasto neste alvo', dadosConsulta.gasto.rotulo
                            + (dadosConsulta.gasto.rateado ? ' aprox.' : '')]);
                    }
                    // O outro lado da conta: o que o dinheiro trouxe. A lista já sobe deduplicada
                    // (o mesmo bem por duas fontes é um bem só) e é filtrada pelo que ESTE quadro
                    // desenha — bem removido pelo usuário não pode continuar contando.
                    var bensDoGrupo = bensNoQuadro(dadosConsulta.produziu);
                    if (bensDoGrupo.length) {
                        linhasHub.push(['Trouxe ao quadro', String(bensDoGrupo.length)]);
                    }

                    return linhasHub;
                }

                var linhasConsulta = [];
                // O achado do caso vem primeiro — antes do protocolo, dos bens e do contador.
                // Reconsultar só tem um motivo real, e é este.
                if (dadosConsulta.mudou_veredito) {
                    linhasConsulta.push(['Veredito mudou',
                        'era ' + (dadosConsulta.situacao_anterior || '-'), 'perigo']);
                }
                // ⚠️ Piso de ATENÇÃO, não vencimento. "12/01/2026" lê como recente sem esforço
                // nenhum; "há 7 meses" é o que faz o usuário conferir se aquilo ainda serve.
                if (dadosConsulta.velha) {
                    linhasConsulta.push(['Consultado', dadosConsulta.idade, 'alerta']);
                }
                if (dadosConsulta.aguardando && dadosConsulta.protocolo) {
                    linhasConsulta.push(['Protocolo', dadosConsulta.protocolo]);
                }
                if ((dadosConsulta.produziu || []).length) {
                    linhasConsulta.push(['Trouxe ao quadro', String(dadosConsulta.produziu.length)]);
                }
                if (dadosConsulta.repeticoes > 1) {
                    linhasConsulta.push(['Execuções', String(dadosConsulta.repeticoes)]);
                }

                return linhasConsulta;
            }

            // Óbito primeiro: é o único item da ficha que muda CONTRA QUEM a diligência corre.
            var prioridade = [
                'obito', 'situacao_cpf', 'renda_presumida', 'situacao_cadastral', 'qualificacao', 'capital_social', 'data_entrada',
                'nome_fantasia', 'porte', 'municipio', 'uf', 'competencia', 'confianca',
            ];
            var meta = no.meta || {};
            var chaves = prioridade.filter(function (chave) { return !!meta[chave]; });

            // A ficha de empresa replica a hierarquia útil da referência visual. A IE local pode
            // aparecer sozinha; situação/UF só entram quando vieram do SINTEGRA já persistido.
            // Abrir o canvas nunca executa nem cobra uma consulta estadual.
            if (no.tipo_pessoa === 'PJ' && !no.bem) {
                var natureza = String(meta.natureza_juridica || '').toLocaleLowerCase('pt-BR');
                var domiciliadaExterior = no.qsa_exterior === true || natureza.indexOf('exterior') !== -1;
                var rotuloIe = 'IE' + (meta.uf_inscricao_estadual ? ' · ' + meta.uf_inscricao_estadual : '');
                var valorIe = [meta.inscricao_estadual, meta.situacao_inscricao_estadual].filter(Boolean).join(' · ');
                var fichaEmpresa = [
                    meta.cnae_principal ? ['Atividade principal', descricaoAtividadePrincipal(meta.cnae_principal), 'atividade'] : null,
                    meta.situacao_cadastral ? ['Status CNPJ', meta.situacao_cadastral, 'status'] : null,
                    meta.capital_social ? ['Capital social', meta.capital_social] : null,
                    domiciliadaExterior
                        ? null
                        : (meta.inscricao_estadual
                            ? [rotuloIe, valorIe, meta.situacao_inscricao_estadual ? 'ie' : 'tag', meta.situacao_inscricao_estadual]
                            : ['IE', 'Não disponível', 'indisponivel']),
                ].filter(Boolean);

                var usadasEmpresa = [
                    'cnae_principal', 'situacao_cadastral', 'capital_social', 'inscricao_estadual',
                    'situacao_inscricao_estadual', 'uf_inscricao_estadual', 'porte', 'natureza_juridica',
                ];
                chaves.forEach(function (chave) {
                    if (fichaEmpresa.length < 4 && usadasEmpresa.indexOf(chave) === -1) {
                        fichaEmpresa.push([rotuloMeta(chave), meta[chave]]);
                    }
                });

                return fichaEmpresa.slice(0, 4);
            }

            Object.keys(meta).forEach(function (chave) {
                // O card destaca a estimativa pessoal; o restante da renda fica na ficha completa.
                if (no.tipo_pessoa === 'PF'
                    && ['renda_familiar', 'classe_economica', 'fonte_renda'].indexOf(chave) !== -1) { return; }
                if (meta[chave] && chaves.indexOf(chave) === -1) { chaves.push(chave); }
            });

            if (ehNoVeiculo(no)) {
                var doCarro = no.bem.detalhes || {};
                var linhasVeiculo = [];
                var confirmado = veiculoConfirmado(no);
                var quantasRestricoes = restricoesDoVeiculo(no);

                // 🔴 Ordem de quem lê para EXECUTAR: restrição e situação decidem se o carro
                // serve de garantia antes de qualquer ficha técnica; cor e combustível ficam na
                // ficha. Imóvel abre com CNS e protocolo — as duas listas não se parecem, que é
                // o ponto.
                if (quantasRestricoes > 0) {
                    linhasVeiculo.push(['Restrições',
                        quantasRestricoes + (quantasRestricoes === 1 ? ' restrição' : ' restrições'), 'perigo']);
                } else if (confirmado) {
                    // Só depois da confirmação por placa: na descoberta por CPF ninguém perguntou
                    // por restrição, e "nenhuma" ali seria um nada consta inventado.
                    linhasVeiculo.push(['Restrições', 'Nenhuma no registro']);
                }
                if (doCarro.situacao_veiculo) {
                    linhasVeiculo.push(['Situação', doCarro.situacao_veiculo,
                        /rouba|roubo|furt|sinistr|baixa|irregular|bloque/i.test(doCarro.situacao_veiculo)
                            ? 'perigo' : undefined]);
                }
                // Vendido é o desfecho que muda a diligência inteira: o chip diz de onde veio o
                // dado, não que o carro saiu do nome do alvo.
                if (no.bem.vinculo === 'ex_proprietario') {
                    linhasVeiculo.push(['Vínculo', no.bem.vinculo_rotulo || 'Ex-proprietário', 'alerta']);
                }
                if (doCarro.proprietario_nome) {
                    linhasVeiculo.push(['Proprietário', doCarro.proprietario_nome]);
                }
                if (doCarro.emissao_ultimo_crv) {
                    linhasVeiculo.push(['Último CRV', formatarDataImovel(doCarro.emissao_ultimo_crv)]);
                }
                // Sem confirmação o card tem pouco a dizer, e o chassi é o que sobrevive à troca
                // de placa — é ele que identifica o carro quando a placa muda de dono e de estado.
                if (!confirmado && doCarro.chassi) {
                    linhasVeiculo.push(['Chassi', doCarro.chassi]);
                }
                if (no.bem.municipio || no.bem.uf) {
                    linhasVeiculo.push(['Emplacado em', [no.bem.municipio, no.bem.uf].filter(Boolean).join('/')]);
                }
                if (!linhasVeiculo.length) {
                    linhasVeiculo.push(['Fonte', no.bem.fonte_rotulo || tituloFonteFallback(no.bem.fonte)]);
                }

                return linhasVeiculo.slice(0, 4);
            }

            if (ehNoImovel(no)) {
                var detalhes = no.bem.detalhes || {};
                var linhasImovel = [];

                if (detalhes.indisponivel) { linhasImovel.push(['Situação', 'Cartório indisponível', 'perigo']); }
                if (detalhes.acervo_incompleto) { linhasImovel.push(['Cobertura', 'Acervo incompleto', 'alerta']); }
                // Zona só aparece quando ALGUÉM a afirmou (o INCRA, ou quem leu a matrícula). O
                // card cala quando ninguém afirmou — é o que o registro de imóveis devolve, e o
                // silêncio aqui é honesto; a linha "não informada" fica no drawer, com o botão de
                // gravar ao lado, onde ela leva a alguma ação.
                var classif = no.bem.classificacao || {};
                if (classif.zona_rotulo) { linhasImovel.push(['Zona', classif.zona_rotulo]); }
                if (classif.dominio === 'uniao') { linhasImovel.push(['Domínio', classif.dominio_rotulo, 'alerta']); }
                if (detalhes.cns) { linhasImovel.push(['CNS', detalhes.cns]); }
                if (no.bem.municipio || no.bem.uf) {
                    linhasImovel.push(['Localização', [no.bem.municipio, no.bem.uf].filter(Boolean).join('/')]);
                }
                if (detalhes.protocolo) {
                    linhasImovel.push(['Protocolo', detalhes.protocolo]);
                }
                if (detalhes.data_pesquisa) {
                    linhasImovel.push(['Pesquisa', formatarDataImovel(detalhes.data_pesquisa)]);
                }

                return linhasImovel.slice(0, 4);
            }

            if (no.bem) {
                if (no.bem.medida) { chaves.push('__medida'); }
                if (no.bem.municipio || no.bem.uf) { chaves.push('__onde'); }
                if (no.bem.fonte_rotulo || no.bem.fonte) { chaves.push('__fonte'); }
            }

            return chaves.slice(0, 3).map(function (chave) {
                if (chave === '__medida') { return ['Medida', no.bem.medida]; }
                if (chave === '__onde') { return ['Onde', [no.bem.municipio, no.bem.uf].filter(Boolean).join('/')]; }
                if (chave === '__fonte') { return ['Fonte', no.bem.fonte_rotulo || tituloFonteFallback(no.bem.fonte)]; }
                return [rotuloMeta(chave), meta[chave]];
            });
        }

        function desenhar(medirDepois) {
            observarAlturas.disconnect();
            st.medidasNos = {};
            var infosAnteriores = Object.keys(st.infos).map(function (noId) {
                var info = st.infos[noId];
                return {
                    noId: noId,
                    posicao: info.posicao ? { x: info.posicao.x, y: info.posicao.y } : null,
                    movido: info.movido,
                };
            });
            camadaNos.textContent = '';
            svg.textContent = '';
            camadaLinhas = document.createElementNS('http://www.w3.org/2000/svg', 'g');
            camadaRotulos = document.createElementNS('http://www.w3.org/2000/svg', 'g');
            svg.appendChild(camadaLinhas);
            svg.appendChild(camadaRotulos);
            st.elementos = {};
            st.linhasElementos = {};
            st.rotulosElementos = {};

            renderGruposLayout();

            st.nos.forEach(function (no) {
                if (no.oculto) { return; }
                camadaNos.appendChild(criarNo(no));
                observarAlturas.observe(st.elementos[no.id]);
            });

            var pastasVisuais = {};
            st.arestas.forEach(function (aresta) {
                if (!aresta.manual && ehNoGrupo(st.porId[aresta.para])) {
                    var chave = aresta.de + '|' + aresta.para + '|' + grupoDaAresta(aresta);
                    (pastasVisuais[chave] = pastasVisuais[chave] || []).push(aresta);
                }
            });
            st.arestas.forEach(function (aresta) {
                var chave = aresta.de + '|' + aresta.para + '|' + grupoDaAresta(aresta);
                var juntas = pastasVisuais[chave];
                var agregada = juntas && juntas[0].id !== aresta.id;
                var visual = aresta;
                if (juntas && !agregada) {
                    visual = Object.assign({}, aresta, {
                        rotulo: '× ' + Number(st.porId[aresta.para].grupo.total || juntas.length),
                        contagemVisual: true,
                        indicioVisual: juntas.some(function (item) { return String(item.confianca).toUpperCase() === 'INDICIO'; }),
                        agrupadas: juntas,
                    });
                }
                var pecas = criarAresta(visual);

                if (!pecas) { return; }

                camadaLinhas.appendChild(pecas.linha);
                st.linhasElementos[aresta.id] = pecas.linha;
                st.rotulosElementos[aresta.id] = pecas.rotulo;
                pecas.linha.classList.toggle('is-agregada', !!agregada);
                if (pecas.rotulo) {
                    pecas.rotulo.classList.toggle('is-agregada', !!agregada);
                    pecas.rotulo.classList.toggle('is-contagem', !!visual.contagemVisual);
                }

                if (pecas.rotulo) { camadaRotulos.appendChild(pecas.rotulo); }
            });

            atualizarArestas();
            renderFiltros();
            atualizarLeituraZoom();
            restaurarRastro();
            infosAnteriores.forEach(function (info) {
                if (st.porId[info.noId] && !st.porId[info.noId].oculto) {
                    abrirQuadroInformacoes(st.porId[info.noId], {
                        posicao: info.posicao,
                        movido: info.movido,
                    });
                    return;
                }

                delete st.infos[info.noId];
            });
            salvarEstadoQuadroInformacoes();
            desenharMinimapa();
            if (!medirDepois) {
                prepararMedidasLeitura();
                aplicarView();
            }
        }

        function renderGruposLayout() {
            (st.gruposLayout || []).forEach(function (grupo) {
                var el = document.createElement('div');
                el.className = 'inv-grupo-layout' + (grupo.compartilhada ? ' is-compartilhado' : '');
                el.setAttribute('data-grupo-layout', grupo.id);
                el.style.width = grupo.largura + 'px';
                el.style.height = grupo.altura + 'px';
                el.style.transform = 'translate(' + grupo.x + 'px,' + grupo.y + 'px)';
                el.innerHTML = '<span>' + esc(grupo.rotulo) + '</span><strong>' + grupo.total + '</strong>';
                camadaNos.appendChild(el);
            });
        }

        function reposicionarGruposLayout() {
            (st.gruposLayout || []).forEach(function (grupo) {
                var el = camadaNos.querySelector('[data-grupo-layout="' + CSS.escape(grupo.id) + '"]');
                if (!el) { return; }
                el.style.width = grupo.largura + 'px';
                el.style.height = grupo.altura + 'px';
                el.style.transform = 'translate(' + grupo.x + 'px,' + grupo.y + 'px)';
            });
        }

        function limparGruposLayout() {
            st.gruposLayout = [];
            camadaNos.querySelectorAll('.inv-grupo-layout').forEach(function (el) { el.remove(); });
        }

        function criarNo(no) {
            var el = document.createElement('div');
            var chip = chipDe(no);
            var aparencia = aparenciaNo(no);
            var origem = rotuloDasOrigens(no);
            var informacao = no.estado === 'informacao';
            var grupo = ehNoGrupo(no);
            var statusCpf = no.tipo_pessoa === 'PF' && (no.falecido || (no.meta && no.meta.situacao_cpf));
            var chipHtml = informacao || grupo ? '' : '<span class="inv-no-chip" style="background-color: '
                + chip.cor + '" title="' + esc(chip.rotulo) + '">' + esc(chip.curto || chip.rotulo) + '</span>';

            el.className = 'inv-no'
                + (no.estado === 'raiz' || no.raiz_provisoria ? ' is-raiz' : '')
                + (statusCpf ? ' is-cpf-status' : '')
                + (no.hipotese ? ' is-hipotese' : '')
                + (no.estado === 'incompleto' ? ' is-incompleto' : '')
                + (no.estado === 'bem' ? ' is-bem' : '')
                + (no.estado === 'consulta' ? ' is-consulta' : '')
                + (no.estado === 'consulta' && no.consulta && no.consulta.hub ? ' is-consulta-hub' : '')
                + (no.consulta && no.consulta.aguardando ? ' is-consulta-aguardando' : '')
                // Espera de documento VENCE idade: um pedido em fila é âmbar pulsante por outro
                // motivo, e as duas marcas juntas no mesmo card leriam como uma coisa só.
                + (no.consulta && no.consulta.velha && !no.consulta.aguardando ? ' is-consulta-velha' : '')
                // Imóvel COM matrícula, e não "urbano": o registro de imóveis não separa zona, e
                // o achado do ONR nasce `imovel_matriculado` desde 2026-08-29. O tipo legado
                // continua na lista porque linha antiga de banco ainda chega aqui.
                + (no.bem && (no.bem.tipo === 'imovel_matriculado' || no.bem.tipo === 'imovel_urbano' || no.bem.tipo === 'imovel_rural') ? ' is-imovel-matricula' : '')
                + (ehNoVeiculo(no) ? ' is-veiculo' : '')
                + (no.tipo_pessoa === 'PJ' && !no.bem ? ' is-empresa' : '')
                + (informacao ? ' is-informacao is-' + (no.tipo_informacao || 'cadastro') : '')
                + (grupo ? ' is-grupo is-grupo-' + (no.grupo.familia || 'telefone')
                    + (no.grupo.aberto ? ' is-grupo-aberto' : '') : '')
                + (no.estado === 'manual' ? ' is-manual' : '')
                + (no.tipo_manual === 'imagem' ? ' is-imagem' : '')
                + (st.modoLigacao && st.modoLigacao.de === no.id ? ' is-alvo-ligacao' : '')
                // 🔴 O card ESPERA uma resposta — confirmar identidade, dizer se é a mesma pessoa.
                // Sem marca, a pergunta só existe para quem por acaso abrir aquele card, e o nó
                // fica incompleto para sempre no meio de dezenas de outros iguais.
                + (no.pede_acao ? ' is-pede-acao is-pede-' + no.pede_acao : '')
                + (estaSelecionado(no.id) ? ' is-selecionado' : '');
            el.setAttribute('data-no', no.id);
            el.setAttribute('tabindex', '0');
            el.setAttribute('role', 'group');
            el.setAttribute('title', no.rotulo || '');
            el.setAttribute('aria-label', (grupo ? [no.rotulo, no.sub] : [aparencia.tipo, no.rotulo, no.sub])
                .filter(Boolean).join(' · '));
            el.style.transform = 'translate(' + (no.x || 0) + 'px,' + (no.y || 0) + 'px)';

            var meta = linhasMetaDoNo(no);

            el.innerHTML =
                (no.estado === 'raiz' || no.raiz_provisoria ? '<span class="inv-no-alvo">Alvo</span>' : '')
                + (informacao || grupo ? '' : '<span class="inv-no-kicker' + (origem ? ' is-origem' : '') + '"'
                    + (origem ? ' title="' + esc(origem.completo) + '"' : '') + '>'
                    + esc(origem ? origem.curto : aparencia.tipo) + '</span>')
                + (no.tipo_manual === 'imagem' && no.imagem_url
                    ? '<img class="inv-no-imagem" src="' + esc(no.imagem_url) + '" alt="' + esc(no.rotulo || 'Imagem da investigação') + '" draggable="false">'
                    : '')
                + (ehNoLocalizacao(no) ? htmlMiniaturaPrevia(no) : '')
                + '<div class="inv-no-topo">'
                + '<span class="inv-no-icone" style="background-color: ' + aparencia.cor + '">' + aparencia.icone + '</span>'
                + '<div class="inv-no-identidade">'
                // A placa não é texto: marcar a linha desliga o corte de 2 linhas que existe para
                // título comprido — com ele, a caixa fecha em 24px e come a borda de baixo do selo.
                + '<div class="inv-no-rotulo' + (ehNoVeiculo(no) && no.bem.placa ? ' is-placa' : '') + '">'
                + '<span class="inv-no-nome-curto">' + esc(no.rotulo) + '</span>'
                + '<span class="inv-no-nome-completo">'
                + (ehNoVeiculo(no) && no.bem.placa ? htmlPlacaVeiculo(no.bem.placa) : esc(no.rotulo)) + '</span>'
                + '</div>'
                + (no.sub ? '<span class="inv-no-sub">' + esc(no.sub) + '</span>' : '')
                + (statusCpf ? chipHtml : '')
                + '</div>'
                + (statusCpf ? '' : chipHtml)
                + '</div>'
                + (meta.length ? '<div class="inv-no-meta">' + meta.map(function (par) {
                    return '<div class="inv-no-meta-linha"><span class="inv-no-meta-rotulo">' + esc(par[0])
                        + '</span>' + valorMetaHtml(par) + '</div>';
                }).join('') + '</div>' : '')
                + (grupo ? htmlAmostraDoGrupo(no) : '')
                // 🔴 O que a consulta RESPONDEU, no card. Sem esta linha o quadro dizia só
                // "Consta"/"Nada consta" e a data: saber quantos protestos, quais veículos ou até
                // quando a certidão vale exigia abrir o lote em outra aba — uma vez por card, toda
                // vez. O texto inteiro fica no `title` e na ficha; aqui ele é cortado em 2 linhas.
                + (no.estado === 'consulta' && no.consulta && no.consulta.resumo && no.consulta.resumo.linha
                    ? '<p class="inv-no-resumo" title="' + esc(no.consulta.resumo.linha) + '">'
                        + esc(no.consulta.resumo.linha) + '</p>'
                    : '')
                + htmlAchadosDaConsulta(no)
                + (no.nota ? '<div class="inv-no-nota">' + esc(no.nota) + '</div>' : '')
                + blocoAcoesInline(no)
                + '<button type="button" class="inv-no-conector is-esquerda" data-inv-conector="esquerda"'
                + ' title="Arraste para criar uma conexão" aria-label="Arrastar para ligar '
                + esc(no.rotulo || 'este elemento') + ' pela esquerda"></button>'
                + '<button type="button" class="inv-no-conector is-direita" data-inv-conector="direita"'
                + ' title="Arraste para criar uma conexão" aria-label="Arrastar para ligar '
                + esc(no.rotulo || 'este elemento') + ' pela direita"></button>';

            var hub = st.nos.find(function (item) {
                return item.consulta && item.consulta.hub && item.consulta.alvo_id === no.id && !item.oculto;
            });
            if (hub) {
                var selo = document.createElement('button');
                selo.type = 'button';
                selo.className = 'inv-no-fontes';
                selo.textContent = hub.consulta.total + (hub.consulta.total === 1 ? ' fonte' : ' fontes');
                selo.title = 'Consultas realizadas / Gasto neste alvo';
                selo.addEventListener('pointerdown', function (ev) { ev.stopPropagation(); });
                selo.addEventListener('click', function (ev) {
                    ev.stopPropagation();
                    selecionar(no.id);
                    abrirDrawerHubConsultas(hub);
                });
                el.appendChild(selo);
            }

            // O card já está no DOM: pedir a prévia agora só custa para os nós de localização
            // que a rede de fato tem, e repinta apenas este card quando a imagem chega.
            if (ehNoLocalizacao(no) && no.previa && no.previa.token && !no.previa.dados) {
                carregarPrevia(no).then(function () {
                    // Reconsulta o card pelo id em vez de usar o `el` capturado: entre o pedido e
                    // a resposta o nó pode ter sido redesenhado, e escrever no elemento antigo
                    // (já fora do documento) perde a imagem em silêncio.
                    var atual = st.elementos[no.id] || el;
                    var alvo = atual.querySelector('[data-inv-previa]');

                    if (!alvo) { return; }

                    if (!imagemDaPrevia(previaDoNo(no), 'miniatura')) { alvo.remove(); return; }

                    alvo.outerHTML = htmlMiniaturaPrevia(no);
                });
            }

            el.addEventListener('pointerdown', function (ev) { iniciarArrasteNo(ev, no, el); });
            el.addEventListener('pointerenter', function () {
                st.noEmHover = no.id;
                atualizarLeituraZoom();
                aplicarRastro(no.id);
            });
            el.addEventListener('pointerleave', function () {
                st.noEmHover = null;
                atualizarLeituraZoom();
                restaurarRastro();
            });
            el.querySelectorAll('[data-inv-conector]').forEach(function (conector) {
                conector.addEventListener('pointerdown', function (ev) {
                    iniciarLigacaoArrastada(ev, no, conector.getAttribute('data-inv-conector'), conector);
                });
                conector.addEventListener('keydown', function (ev) {
                    if (ev.key !== 'Enter' && ev.key !== ' ') { return; }
                    ev.preventDefault();
                    ev.stopPropagation();
                    if (!st.modoLigacao) { st.modoLigacao = { de: null }; }
                    selecionarParaLigacao(no);
                });
            });
            el.addEventListener('keydown', function (ev) {
                if (ev.target !== el || (ev.key !== 'Enter' && ev.key !== ' ')) { return; }
                ev.preventDefault();
                if (st.modoLigacao) {
                    selecionarParaLigacao(no);
                    return;
                }
                selecionar(no.id);
                abrirQuadroInformacoes(no);
            });
            el.querySelectorAll('[data-inv-no-acao]').forEach(function (botao) {
                // Sem isto o pointerdown do botão iniciaria o arraste do card pai.
                botao.addEventListener('pointerdown', function (ev) { ev.stopPropagation(); });
                botao.addEventListener('click', function (ev) {
                    ev.preventDefault();
                    ev.stopPropagation();
                    if (botao.getAttribute('data-inv-no-acao') === 'buscar') {
                        abrirBuscaPrincipal(no, botao);
                    } else {
                        var menu = el.querySelector('.inv-no-menu');
                        var abrir = menu && menu.hidden;
                        fecharMenusNos(no.id);
                        if (menu) { menu.hidden = !abrir; }
                        st.menuNo = abrir ? no.id : null;
                    }
                });
            });

            var menu = el.querySelector('.inv-no-menu');
            if (menu) {
                menu.addEventListener('pointerdown', function (ev) { ev.stopPropagation(); });
                menu.querySelectorAll('[data-inv-menu]').forEach(function (botao) {
                    botao.addEventListener('click', function (ev) {
                        ev.preventDefault();
                        ev.stopPropagation();
                        menu.hidden = true;
                        st.menuNo = null;
                        var acao = botao.getAttribute('data-inv-menu');

                        if (acao === 'detalhes') { abrirQuadroInformacoes(no); }
                        if (acao === 'ficha') {
                            // A ficha chega com o dossiê (assíncrono): quem abre o grupo e põe o
                            // foco é `pintarFichaEditavel`, quando o formulário existir.
                            st.fichaAbrir = { no: no.id, focar: true };
                            abrirQuadroInformacoes(no);
                        }
                        if (acao === 'anotar') {
                            abrirQuadroInformacoes(no);
                            trocarAbaInspetor('notas', false);
                            var nota = drawerCorpo ? drawerCorpo.querySelector('[data-inv-nota]') : null;
                            if (nota) { nota.focus(); }
                        }
                        if (acao === 'remover') { removerNo(no); }
                    });
                });
            }

            st.elementos[no.id] = el;
            return el;
        }

        function blocoResultadoBusca(no) {
            var resultado = st.resultadosBusca[no.id];
            if (!resultado) { return ''; }

            var icone = resultado.novos > 0
                ? '<path d="m5 12 4 4L19 6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>'
                : '<circle cx="11" cy="11" r="6" stroke-width="1.8"/><path d="m19 19-3.5-3.5" stroke-width="1.8" stroke-linecap="round"/>';

            return '<div class="inv-no-feedback' + (resultado.novos > 0 ? ' is-sucesso' : '')
                + (resultado.removidos > 0 ? ' is-alerta' : '') + '" role="status">'
                + '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">' + icone + '</svg>'
                + '<span>' + esc(resultado.mensagem) + '</span></div>';
        }

        function vizinhosDoNo(noId) {
            return (st.arestasPorNo[noId] || []).map(function (aresta) {
                return aresta.de === noId ? aresta.para : aresta.de;
            }).filter(Boolean).sort();
        }

        function registrarResultadoBusca(noId, execucao) {
            execucao = execucao || {};
            var anteriores = execucao.vizinhosAntes || [];
            var atuais = vizinhosDoNo(noId);
            var novos = atuais.filter(function (id) { return anteriores.indexOf(id) === -1; }).length;
            var chaves = execucao.chaves || [];
            var noAtual = st.porId[noId] || {};
            var totalSociosPublicados = Number.isInteger(noAtual.qsa_total)
                ? noAtual.qsa_total
                : null;
            var empresaExterior = noAtual.qsa_exterior === true;
            var consultaRelacional = chaves.some(function (chave) {
                return chave === 'participacao_societaria' || chave === 'cadastro';
            });
            var removidos = consultaRelacional ? removidosRelacionados(noId).length : 0;
            var consultouCadastro = chaves.indexOf('cadastro') !== -1;
            var vazio = chaves.indexOf('participacao_societaria') !== -1
                ? 'Nenhuma empresa nova encontrada'
                : (consultouCadastro && totalSociosPublicados === 0
                    ? (empresaExterior
                        ? 'Cadastro ativo no Brasil; proprietários no exterior não disponíveis nesta consulta'
                        : 'Ficha encontrada na Minha Receita; o QSA brasileiro não publicou sócios')
                    : (consultouCadastro && totalSociosPublicados !== null
                        ? (totalSociosPublicados === 1
                            ? 'O sócio publicado já estava conectado'
                            : 'Todos os ' + totalSociosPublicados + ' sócios publicados já estavam conectados')
                        : (consultouCadastro
                            ? 'Nenhum sócio novo encontrado'
                            : 'Nenhum vínculo novo encontrado')));
            var avisoRemovidos = removidos + (removidos === 1
                ? ' vínculo encontrado continua removido do quadro'
                : ' vínculos encontrados continuam removidos do quadro');
            var jaConectados = consultouCadastro && totalSociosPublicados !== null
                ? Math.max(0, totalSociosPublicados - novos)
                : 0;
            var mensagemNovos = novos + (novos === 1
                ? ' novo vínculo adicionado'
                : ' novos vínculos adicionados');

            if (novos > 0 && jaConectados > 0) {
                mensagemNovos += ' · ' + jaConectados
                    + (jaConectados === 1 ? ' já estava conectado' : ' já estavam conectados');
            }

            st.resultadosBusca[noId] = {
                novos: novos,
                removidos: removidos,
                mensagem: removidos > 0
                    ? (novos > 0
                        ? mensagemNovos + ' · ' + avisoRemovidos
                        : avisoRemovidos + ' · restaure em Itens removidos')
                    : (novos > 0
                        ? mensagemNovos
                        : vazio),
            };

            if (st.porId[noId] && st.elementos[noId]) {
                redesenharNo(st.porId[noId]);
                atualizarArestas(noId);
            }
        }

        function blocoAcoesInline(no) {
            // Sócio PF publicado no QSA vem sem CPF completo, mas máscara + nome ainda permitem
            // UMA busca local segura: participação societária no snapshot da RFB. A raiz
            // provisória já faz essa derivação ao abrir e não precisa de um segundo botão igual.
            var podeBuscarMascarado = !no.documento && no.estado === 'incompleto'
                && no.mascara && !no.raiz_provisoria;
            var resultado = blocoResultadoBusca(no);
            var busca = no.documento || podeBuscarMascarado
                ? '<button type="button" class="inv-no-acao is-primaria" data-inv-no-acao="buscar" aria-label="Abrir consultas e relações" title="Consultas e relações">'
                    + ICONES.buscar + '</button>'
                : '';

            // Nó sem CPF com candidato conhecido: o botão diz o que há para fazer ali. Ele abre o
            // mesmo quadro de sempre — o rótulo é que deixa de esconder a pergunta pendente.
            var pendente = !no.documento && (no.sugestoes || []).length > 0;

            return '<div class="inv-no-acoes">' + resultado + busca
                + '<button type="button" class="inv-no-acao' + (pendente ? ' is-primaria' : '') + '"'
                + ' data-inv-no-acao="informacoes" aria-label="Mais opções" title="Mais opções">' + ICONES.detalhes + '</button>'
                + '</div>'
                + '<div class="inv-no-menu" hidden>'
                + '<button type="button" data-inv-menu="detalhes">Ver detalhes</button>'
                + (no.documento ? '<button type="button" data-inv-menu="ficha">Editar ficha do cadastro</button>' : '')
                + '<button type="button" data-inv-menu="anotar">Adicionar anotação</button>'
                + '<button type="button" data-inv-menu="remover">Remover do quadro</button>'
                + '</div>';
        }

        function criarAresta(aresta) {
            var ns = 'http://www.w3.org/2000/svg';
            var grupo = document.createElementNS(ns, 'g');
            grupo.setAttribute('class', 'inv-aresta-grupo' + (aresta.manual ? ' is-manual' : '')
                + (st.arestaSelecionada === aresta.id ? ' is-selecionada' : ''));
            grupo.setAttribute('data-aresta', aresta.id);
            grupo.setAttribute('tabindex', '0');
            grupo.setAttribute('role', 'button');
            grupo.setAttribute('aria-label', 'Vínculo ' + (aresta.contagemVisual
                ? aresta.rotulo + ' itens em ' + st.porId[aresta.para].rotulo : aresta.rotulo || 'sem rótulo'));

            var caminho = document.createElementNS(ns, 'path');
            caminho.setAttribute('class', 'inv-aresta'
                + (String(aresta.confianca).toUpperCase() === 'INDICIO' || aresta.indicioVisual ? ' is-tracejada' : '')
                + (String(aresta.confianca).toUpperCase() === 'DECLARADO' || aresta.manual ? ' is-declarada' : '')
                // Proveniência é tracejada porque NÃO é vínculo: "foi consultado aqui" não liga
                // duas entidades, e uma linha cheia leria como relação societária ou patrimonial.
                + (aresta.proveniencia ? ' is-tracejada is-proveniencia' : '')
                // Hipótese de identidade: liga o que TALVEZ seja uma pessoa só. Tracejada e
                // apagada porque linha cheia entre dois nós leria como fato — e o ponto dela é
                // ser a pergunta desenhada, para a dúvida não ficar escondida dentro de um card.
                + (aresta.hipotese ? ' is-tracejada is-hipotese' : ''));
            caminho.setAttribute('stroke', aresta.cor || '#94a3b8');
            grupo.appendChild(caminho);

            var hit = document.createElementNS(ns, 'path');
            hit.setAttribute('class', 'inv-aresta-hit');
            grupo.appendChild(hit);

            // A pílula é irmã da linha, não filha: ela mora na camada de cima. Leva a MESMA
            // classe e o MESMO `data-aresta`, então os toggles de estado — que varrem
            // `.inv-aresta-grupo` inteiro — continuam pegando as duas peças de uma vez. Sem
            // `tabindex`/`role`: quem responde ao teclado e ao clique é a linha, e um segundo
            // ponto de foco pelo mesmo vínculo seria uma parada a mais no Tab por nada.
            var grupoRotulo = null;

            if (aresta.rotulo) {
                var rotulo = String(aresta.rotulo);
                var rotuloVisivel = rotulo.length > 36 ? rotulo.slice(0, 35) + '…' : rotulo;
                var larguraBadge = Math.min(210, Math.max(58, 27 + rotuloVisivel.length * 5.25));

                grupoRotulo = document.createElementNS(ns, 'g');
                grupoRotulo.setAttribute('class', grupo.getAttribute('class') + ' inv-aresta-legenda');
                grupoRotulo.setAttribute('data-aresta', aresta.id);

                var badge = document.createElementNS(ns, 'g');
                badge.setAttribute('class', 'inv-aresta-badge');
                badge.setAttribute('data-largura', String(larguraBadge));

                var fundoBadge = document.createElementNS(ns, 'rect');
                fundoBadge.setAttribute('x', String(-larguraBadge / 2));
                fundoBadge.setAttribute('y', '-10');
                fundoBadge.setAttribute('width', String(larguraBadge));
                fundoBadge.setAttribute('height', '20');
                fundoBadge.setAttribute('rx', '10');
                fundoBadge.setAttribute('class', 'inv-aresta-badge-fundo');
                badge.appendChild(fundoBadge);

                var ponto = document.createElementNS(ns, 'circle');
                ponto.setAttribute('cx', String(-larguraBadge / 2 + 11));
                ponto.setAttribute('cy', '0');
                ponto.setAttribute('r', '3.8');
                ponto.setAttribute('fill', aresta.cor || '#64748b');
                ponto.setAttribute('class', 'inv-aresta-badge-ponto');
                badge.appendChild(ponto);

                var texto = document.createElementNS(ns, 'text');
                texto.setAttribute('class', 'inv-aresta-rotulo');
                texto.setAttribute('x', String(-larguraBadge / 2 + 20));
                texto.setAttribute('y', '0');
                texto.setAttribute('text-anchor', 'start');
                texto.setAttribute('dominant-baseline', 'central');
                // Só o vínculo. A data entrava aqui e virava uma faixa de texto atravessando o
                // quadro em cada linha; ela vive no painel do nó, onde há espaço para lê-la.
                texto.textContent = rotuloVisivel;
                badge.appendChild(texto);
                grupoRotulo.appendChild(badge);
            }

            if (aresta.manual) {
                var desfazer = document.createElementNS(ns, 'g');
                desfazer.setAttribute('class', 'inv-aresta-remover');
                desfazer.setAttribute('tabindex', '0');
                desfazer.setAttribute('role', 'button');
                desfazer.setAttribute('aria-label', 'Desfazer associação manual');

                var titulo = document.createElementNS(ns, 'title');
                titulo.textContent = 'Desfazer associação';
                desfazer.appendChild(titulo);

                var fundo = document.createElementNS(ns, 'circle');
                fundo.setAttribute('class', 'inv-aresta-remover-fundo');
                fundo.setAttribute('r', '12');
                desfazer.appendChild(fundo);

                var xIcone = document.createElementNS(ns, 'path');
                xIcone.setAttribute('class', 'inv-aresta-remover-x');
                xIcone.setAttribute('d', 'M -4 -4 L 4 4 M 4 -4 L -4 4');
                desfazer.appendChild(xIcone);

                desfazer.addEventListener('pointerdown', function (ev) { ev.stopPropagation(); });
                desfazer.addEventListener('click', function (ev) {
                    ev.preventDefault();
                    ev.stopPropagation();
                    removerAresta(aresta);
                });
                desfazer.addEventListener('keydown', function (ev) {
                    if (ev.key !== 'Enter' && ev.key !== ' ') { return; }
                    ev.preventDefault();
                    ev.stopPropagation();
                    removerAresta(aresta);
                });
                // Fica com a LINHA, não com a pílula: ele se revela por `:hover` no grupo, e a
                // pílula tem `pointer-events: none` — na camada de cima o hover nunca chegaria.
                grupo.appendChild(desfazer);
            }

            grupo.addEventListener('pointerdown', function (ev) { ev.stopPropagation(); });
            grupo.addEventListener('click', function (ev) {
                ev.preventDefault();
                ev.stopPropagation();
                abrirAresta(aresta);
            });
            grupo.addEventListener('keydown', function (ev) {
                if (ev.key !== 'Enter' && ev.key !== ' ') { return; }
                ev.preventDefault();
                abrirAresta(aresta);
            });
            function revelarRotulo(ev) {
                if (ev.type === 'focus') { st.arestaEmFoco = aresta.id; } else { st.arestaEmHover = aresta.id; }
                if (grupoRotulo) { grupoRotulo.classList.remove('is-rotulo-recolhido'); }
            }
            function recolherRotulo(ev) {
                if (ev.type === 'blur') { st.arestaEmFoco = null; } else { st.arestaEmHover = null; }
                atualizarLeituraZoom(true);
            }
            grupo.addEventListener('pointerenter', revelarRotulo, { signal: sinal });
            grupo.addEventListener('pointerleave', recolherRotulo, { signal: sinal });
            grupo.addEventListener('focus', revelarRotulo, { signal: sinal });
            grupo.addEventListener('blur', recolherRotulo, { signal: sinal });

            return { linha: grupo, rotulo: grupoRotulo };
        }

        /** O grupo da pílula desta aresta, na camada de cima. */
        function rotuloDaAresta(id) {
            return st.rotulosElementos[id] || null;
        }

        // ── Traçado das linhas ───────────────────────────────────────────
        //
        // 🔴 A linha é RETA, sempre. Sai do meio de um lado do card e entra no meio do lado de
        // frente do outro — a figura de rede que se espera de um quadro de investigação, e a que
        // o cliente pediu olhando a concorrência.
        //
        // O que existia aqui era o oposto: tronco no vão da coluna, cotovelo pelo corredor e, em
        // último caso, Dijkstra sobre uma malha de ruas. Aquilo servia a UM invariante — nenhuma
        // linha passa por trás de card — e cobrava o quadro inteiro em ângulo reto, com a mesma
        // ligação mudando de desenho conforme o vizinho. Reta que raspa um card ainda lê como
        // reta; rede em cotovelo lê como fluxograma.
        //
        // Sobrou `caminhoDaRota` (com dois pontos, a própria reta) e `rotaDoDeck`: o deck de
        // consultas é uma PILHA sob o dono, não uma rede, e a reta até o quarto item passaria por
        // trás dos três primeiros.

        /** Polilinha com os cantos arredondados; com dois pontos, a reta de sempre. */
        function caminhoDaRota(pontos) {
            function recuar(meio, alvo, raio) {
                var comprimento = Math.hypot(alvo.x - meio.x, alvo.y - meio.y) || 1;
                var fracao = Math.min(raio, comprimento / 2) / comprimento;

                return {
                    x: meio.x + (alvo.x - meio.x) * fracao,
                    y: meio.y + (alvo.y - meio.y) * fracao,
                };
            }

            var d = 'M ' + pontos[0].x + ' ' + pontos[0].y;
            var i;

            for (i = 1; i < pontos.length - 1; i += 1) {
                var entrada = recuar(pontos[i], pontos[i - 1], RAIO_CANTO);
                var saida = recuar(pontos[i], pontos[i + 1], RAIO_CANTO);

                d += ' L ' + entrada.x + ' ' + entrada.y
                    + ' Q ' + pontos[i].x + ' ' + pontos[i].y + ' ' + saida.x + ' ' + saida.y;
            }

            var ultimo = pontos[pontos.length - 1];

            return d + ' L ' + ultimo.x + ' ' + ultimo.y;
        }

        /**
         * Último recurso do rótulo: um ponto no meio da linha.
         *
         * Só entra quando nenhum dos dois extremos comporta a pílula (dois cards quase encostados).
         * A fração por irmã é o que impede uma de cobrir a outra ali.
         */
        function ancoraDaRota(pontos, fracao) {
            var melhor = null;
            var primeiro = Math.floor((pontos.length - 1) / 2);
            var i;

            for (i = primeiro; i + 1 < pontos.length; i += 1) {
                var comprimento = Math.hypot(pontos[i + 1].x - pontos[i].x, pontos[i + 1].y - pontos[i].y);

                if (!melhor || comprimento > melhor.comprimento) {
                    melhor = { comprimento: comprimento, a: pontos[i], b: pontos[i + 1] };
                }
            }

            if (!melhor) { return { x: pontos[0].x, y: pontos[0].y, horizontal: true }; }

            var t = fracao === undefined ? 0.5 : fracao;

            return {
                x: melhor.a.x + (melhor.b.x - melhor.a.x) * t,
                y: melhor.a.y + (melhor.b.y - melhor.a.y) * t,
                horizontal: Math.abs(melhor.b.x - melhor.a.x) >= Math.abs(melhor.b.y - melhor.a.y),
            };
        }

        /**
         * O rótulo encosta no CARD, no pedaço de linha que só aquela ligação usa.
         *
         * 🔴 "De quem é este rótulo" era a pergunta que o quadro não respondia. Posta no meio da
         * linha, a descrição do vínculo caía no meio do feixe, cercada de linhas que não eram a
         * dela. Medido nos nove quadros: 494 pílulas por cima de uma linha de outra aresta, 41 por
         * cima de outra pílula e 49 a mais de 320 px dos dois cards que elas descrevem.
         *
         * Perto do card, cada pílula fica ao lado do que ela nomeia. Num leque as vinte linhas
         * PARTEM do mesmo ponto, então o extremo do pai é o cheio e o do filho é o vazio — daí o
         * chamador escolher o extremo pelo grau, e as irmãs que sobram no lado cheio entrarem em
         * FILA ao longo da linha em vez de empilhar no mesmo lugar.
         *
         * Devolve `null` quando a linha não é longa o bastante para a pílula sair do card — quem
         * chama tenta o outro extremo e, em último caso, volta para `ancoraDaRota`.
         */
        function ancoraNoExtremo(pontos, doFim, larguraBadge, posicao, card) {
            if (!pontos || pontos.length < 2) { return null; }

            var borda = doFim ? pontos[pontos.length - 1] : pontos[0];
            var vizinho = doFim ? pontos[pontos.length - 2] : pontos[1];
            var dx = vizinho.x - borda.x;
            var dy = vizinho.y - borda.y;
            var comprimento = Math.hypot(dx, dy);

            if (!comprimento) { return null; }

            var horizontal = Math.abs(dx) >= Math.abs(dy);
            var meia = (horizontal ? larguraBadge : ALTURA_BADGE) / 2;
            // Quando o extremo é compartilhado — três sócios entrando na mesma empresa pelo mesmo
            // ponto —, as pílulas entram em FILA ao longo do pedaço, em vez de empilhar no mesmo
            // lugar. Sem isso o quadro 5 saía com 46 pílulas sobre pílula.
            var recuoDaFila = (posicao || 0) * (meia * 2 + 6);
            var distancia = FOLGA_ROTULO + meia + recuoDaFila;

            // 🔴 Basta o CENTRO caber no pedaço; a pílula pode passar do vértice.
            //
            // O ramo que entra num card mede o meio do vão entre colunas — 100 px —, e uma pílula
            // como "Endereço associado" mede 122. Exigir que ela coubesse inteira reprovava 92 dos
            // 239 rótulos, que caíam de volta no meio da rota: os seis "Endereço associado" do
            // quadro 11 voltavam a empilhar no tronco, que é exatamente o defeito. Deixando o
            // centro decidir, ela fica ao lado do card certo e no máximo cobre a própria dobra —
            // dobra que é dela, e não o feixe de outras seis linhas. Medido nos nove quadros:
            // pílula sobre linha de outra aresta cai de 299 para 201, e sobre outra pílula de 16
            // para 11.
            // 🔴 Sair do PONTO de saída não é sair do CARD.
            //
            // Com a linha reta e inclinada, andar 70 px ao longo dela rende pouco no eixo que
            // importa: a pílula de "Sócio-Administrador" (210 px) encostava na borda e deitava
            // metade de si por cima do card que ela nomeia — 85 das 198 pílulas dos nove quadros,
            // contra 18 no traçado ortogonal, que saía sempre na perpendicular. O recuo é medido
            // até a pílula INTEIRA limpar o retângulo do card de onde a linha parte.
            var ux = dx / comprimento;
            var uy = dy / comprimento;
            var saidas = [];

            if (card) {
                if (ux < 0) { saidas.push((card.x - FOLGA_ROTULO - larguraBadge / 2 - borda.x) / ux); }
                if (ux > 0) { saidas.push((card.x + card.w + FOLGA_ROTULO + larguraBadge / 2 - borda.x) / ux); }
                if (uy < 0) { saidas.push((card.y - FOLGA_ROTULO - ALTURA_BADGE / 2 - borda.y) / uy); }
                if (uy > 0) { saidas.push((card.y + card.h + FOLGA_ROTULO + ALTURA_BADGE / 2 - borda.y) / uy); }
            }

            if (saidas.length) { distancia = Math.max(distancia, Math.min.apply(null, saidas)); }

            if (comprimento < distancia) { return null; }

            return {
                x: borda.x + ux * distancia,
                y: borda.y + uy * distancia,
                horizontal: horizontal,
            };
        }

        /**
         * O deck de consultas desce por uma espinha, como galho de árvore de arquivos: a linha
         * sai pela base do dono, desce no meio do recuo e entra no card pela esquerda.
         *
         * 🔴 A reta que existia aqui atravessava os cards do meio — com quatro certidões sob uma
         * empresa, a linha até a última passava por trás das duas primeiras. Eram quatro das sete
         * linhas sobre card da investigação 8.
         */
        function rotaDoDeck(de, para, hDe, hPara) {
            var espinha = (para.x || 0) - ESPINHA_DECK;

            if (espinha <= (de.x || 0) || (para.y || 0) < (de.y || 0) + hDe) { return null; }

            return [
                { x: espinha, y: (de.y || 0) + hDe },
                { x: espinha, y: (para.y || 0) + hPara / 2 },
                { x: para.x || 0, y: (para.y || 0) + hPara / 2 },
            ];
        }

        /**
         * Há alguém entre dois cards da mesma coluna?
         *
         * A ligação vertical curta é a figura certa para dois vizinhos de pilha — é assim que
         * "Telefone associado" liga dois telefones seguidos. Com um terceiro card no meio, a
         * mesma vertical vira um risco POR DENTRO dele: no quadro da Hidratop a linha entre o
         * primeiro telefone e a empresa passava por trás de outro telefone, de uma foto de
         * fachada e de um card de empresa.
         */
        function pilhaObstruida(de, para, topo, base, alturaMemo) {
            var esquerda = Math.min(de.x || 0, para.x || 0);
            var direita = Math.max((de.x || 0) + larguraNaLeitura(de), (para.x || 0) + larguraNaLeitura(para));

            return st.nos.some(function (no) {
                if (no.id === de.id || no.id === para.id) { return false; }
                if (no.oculto || no.x === null || no.x === undefined) { return false; }
                if ((no.x || 0) + larguraNaLeitura(no) <= esquerda || (no.x || 0) >= direita) { return false; }

                var y = no.y || 0;

                return y < base && y + alturaMemo(no) > topo;
            });
        }

        /**
         * Dois cards da mesma coluna com gente no meio: a linha sai pelo lado, desce pelo corredor
         * livre e volta pelo lado do outro.
         *
         * É a MESMA figura da espinha do deck, e pelo mesmo motivo: pilha não se atravessa,
         * contorna-se. O corredor da direita é escolhido porque o deck transborda o recuo para
         * dentro dele por 64 px e a espinha passa a 100 px — o vão restante é o único ponto da
         * coluna garantidamente vazio.
         *
         * A `faixa` afasta espinhas da mesma coluna: duas na mesma abscissa viram uma linha só aos
         * olhos, e no quadro da Hidratop são quatro descendo o mesmo corredor.
         */
        function rotaDeEspinha(de, para, hDe, hPara, faixa) {
            var espinha = Math.max((de.x || 0) + larguraNaLeitura(de), (para.x || 0) + larguraNaLeitura(para)) + CORREDOR
                + Math.min(faixa || 0, 3) * PASSO_ESPINHA;

            return [
                { x: (de.x || 0) + larguraNaLeitura(de), y: (de.y || 0) + hDe / 2 },
                { x: espinha, y: (de.y || 0) + hDe / 2 },
                { x: espinha, y: (para.y || 0) + hPara / 2 },
                { x: (para.x || 0) + larguraNaLeitura(para), y: (para.y || 0) + hPara / 2 },
            ];
        }

        function atualizarArestas(somenteDoNo) {
            var lista = somenteDoNo ? (st.arestasPorNo[somenteDoNo] || []) : st.arestas;
            var irmasPorOrigem = {};

            // 🔴 Todas as alturas são lidas AQUI, de uma vez, antes da primeira escrita.
            //
            // `alturaDe` lê `offsetHeight`, e o laço abaixo escreve o `d` de cada linha no SVG:
            // ler depois de escrever obriga o browser a refazer o layout na hora, uma vez por
            // aresta. Era o que fazia arrastar a raiz de um quadro de 44 nós custar 47 ms por
            // quadro de animação, contra 16 ms com as alturas em mãos.
            var alturas = {};

            st.nos.forEach(function (no) {
                if (no.oculto || no.x === null || no.x === undefined) { return; }

                var el = st.elementos[no.id];
                var nivel = nivelDaMedida(el);
                var medida = st.medidasNos[no.id] ? st.medidasNos[no.id][nivel] : NaN;
                alturas[no.id] = Number.isFinite(medida)
                    ? medida
                    : alturaDe(no);
                larguraNaLeitura(no);
            });

            function alturaMemo(no) {
                if (alturas[no.id] === undefined) { alturas[no.id] = alturaDe(no); }

                return alturas[no.id];
            }

            st.arestas.forEach(function (outra) {
                (irmasPorOrigem[outra.de] = irmasPorOrigem[outra.de] || []).push(outra.id);
            });

            Object.keys(irmasPorOrigem).forEach(function (origem) { irmasPorOrigem[origem].sort(); });

            // As que TERMINAM no mesmo nó, para o rótulo saber em que lugar da fila ele entra
            // quando o extremo é compartilhado.
            //
            // ⚠️ A posição vira MAPA aqui, e não um `indexOf` na hora de desenhar: este bloco roda
            // inteiro a cada movimento do ponteiro durante o arraste, e a busca linear dentro do
            // laço das arestas faria o custo virar quadrático no número de linhas.
            var irmasPorDestino = {};
            var posicaoNaSaida = {};
            var posicaoNaEntrada = {};

            st.arestas.forEach(function (outra) {
                (irmasPorDestino[outra.para] = irmasPorDestino[outra.para] || []).push(outra.id);
            });

            Object.keys(irmasPorDestino).forEach(function (destino) {
                irmasPorDestino[destino].sort().forEach(function (id, posicao) { posicaoNaEntrada[id] = posicao; });
            });

            Object.keys(irmasPorOrigem).forEach(function (origem) {
                irmasPorOrigem[origem].forEach(function (id, posicao) { posicaoNaSaida[id] = posicao; });
            });

            function posicaoNaFila(aresta, doFim) {
                return (doFim ? posicaoNaEntrada[aresta.id] : posicaoNaSaida[aresta.id]) || 0;
            }

            // Grau de cada nó entre colunas diferentes. O traçado não usa mais — quem usa é o
            // RÓTULO, para encostar no extremo com menos companhia: no leque que ABRE, o lado do
            // pai é onde vinte linhas se espremem; no que CONVERGE, é o lado do filho.
            var grausPorNo = {};

            st.arestas.forEach(function (outra) {
                var pai = st.porId[outra.de];
                var filho = st.porId[outra.para];

                if (!pai || !filho || outra.proveniencia || pai.oculto || filho.oculto) { return; }
                if (Math.abs((filho.x || 0) - (pai.x || 0)) < LARGURA_NO * 0.75) { return; }

                grausPorNo[outra.de] = grausPorNo[outra.de] || { saida: 0, entrada: 0 };
                grausPorNo[outra.para] = grausPorNo[outra.para] || { saida: 0, entrada: 0 };
                grausPorNo[outra.de].saida += 1;
                grausPorNo[outra.para].entrada += 1;
            });

            // Quais ligações de mesma coluna precisam contornar, e em que faixa do corredor cada
            // uma desce. A varredura é do grafo INTEIRO mesmo quando só um nó se mexeu: a faixa
            // tem de ser a mesma antes e depois do arraste, senão as espinhas trocam de lugar a
            // cada quadro de animação.
            var faixaDaEspinha = {};
            var espinhasPorCorredor = {};

            st.arestas.forEach(function (outra) {
                var pai = st.porId[outra.de];
                var filho = st.porId[outra.para];

                if (!pai || !filho || outra.proveniencia || pai.oculto || filho.oculto) { return; }
                if (pai.x === null || pai.x === undefined || filho.x === null || filho.x === undefined) { return; }
                if (Math.abs((filho.x || 0) - (pai.x || 0)) >= LARGURA_NO * 0.75) { return; }

                var alturaPai = alturaMemo(pai);
                var alturaFilho = alturaMemo(filho);
                var descendo = (filho.y || 0) + alturaFilho / 2 >= (pai.y || 0) + alturaPai / 2;
                var topoDoVao = descendo ? (pai.y || 0) + alturaPai : (filho.y || 0) + alturaFilho;
                var baseDoVao = descendo ? (filho.y || 0) : (pai.y || 0);

                if (!pilhaObstruida(pai, filho, topoDoVao, baseDoVao, alturaMemo)) { return; }

                var corredor = Math.max(pai.x || 0, filho.x || 0);

                (espinhasPorCorredor[corredor] = espinhasPorCorredor[corredor] || []).push(outra.id);
            });

            Object.keys(espinhasPorCorredor).forEach(function (corredor) {
                espinhasPorCorredor[corredor].sort().forEach(function (id, faixa) {
                    faixaDaEspinha[id] = faixa;
                });
            });

            lista.forEach(function (aresta) {
                var grupo = st.linhasElementos[aresta.id];
                if (!grupo) { return; }

                var de = st.porId[aresta.de];
                var para = st.porId[aresta.para];

                var grupoRotulo = rotuloDaAresta(aresta.id);

                var sateliteRecolhido = (st.elementos[aresta.de] && st.elementos[aresta.de].classList.contains('is-satelite-recolhido'))
                    || (st.elementos[aresta.para] && st.elementos[aresta.para].classList.contains('is-satelite-recolhido'));
                grupo.classList.toggle('is-satelite-recolhido', sateliteRecolhido);
                if (grupoRotulo) { grupoRotulo.classList.toggle('is-satelite-recolhido', sateliteRecolhido); }
                if (!de || !para || de.oculto || para.oculto || sateliteRecolhido) {
                    grupo.setAttribute('display', 'none');
                    if (grupoRotulo) { grupoRotulo.setAttribute('display', 'none'); }
                    return;
                }

                grupo.removeAttribute('display');
                if (grupoRotulo) { grupoRotulo.removeAttribute('display'); }

                var hDe = alturaMemo(de);
                var hPara = alturaMemo(para);
                var wDe = larguraNaLeitura(de);
                var wPara = larguraNaLeitura(para);
                var centroDeX = (de.x || 0) + wDe / 2;
                var centroParaX = (para.x || 0) + wPara / 2;
                var centroDeY = (de.y || 0) + hDe / 2;
                var centroParaY = (para.y || 0) + hPara / 2;
                var usarSaidaHorizontal = Math.abs(centroParaX - centroDeX) >= LARGURA_NO * 0.75;
                var pontos = aresta.proveniencia ? rotaDoDeck(de, para, hDe, hPara) : null;

                if (!pontos && usarSaidaHorizontal) {
                    // Colunas diferentes: sai pelo lado virado para o outro card e entra pelo lado
                    // de frente. Todas as linhas de um mesmo pai partem do MESMO ponto — é o que
                    // faz vinte sócios lerem como um feixe em vez de vinte diagonais soltas.
                    var paraDireita = centroParaX >= centroDeX;

                    pontos = [
                        { x: (de.x || 0) + (paraDireita ? wDe : 0), y: centroDeY },
                        { x: (para.x || 0) + (paraDireita ? 0 : wPara), y: centroParaY },
                    ];
                }

                if (!pontos) {
                    // Mesma coluna (ou quase): a reta sai pela base e entra pelo topo — mas só
                    // enquanto não houver ninguém entre os dois. Com card no meio ela passaria
                    // por dentro dele, e aí a ligação contorna pela espinha.
                    var paraAbaixo = centroParaY >= centroDeY;

                    pontos = faixaDaEspinha[aresta.id] === undefined
                        ? [
                            { x: centroDeX, y: (de.y || 0) + (paraAbaixo ? hDe : 0) },
                            { x: centroParaX, y: (para.y || 0) + (paraAbaixo ? 0 : hPara) },
                        ]
                        : rotaDeEspinha(de, para, hDe, hPara, faixaDaEspinha[aresta.id]);
                }

                var caminho = caminhoDaRota(pontos);

                grupo.firstChild.setAttribute('d', caminho);
                var hit = grupo.querySelector('.inv-aresta-hit');
                if (hit) { hit.setAttribute('d', caminho); }

                var badge = grupoRotulo ? grupoRotulo.querySelector('.inv-aresta-badge') : null;
                if (badge) {
                    var larguraBadge = Number(badge.getAttribute('data-largura')) || 58;

                    // 🔴 A pílula encosta no card do lado em que a linha tem MENOS companhia.
                    //
                    // Os dois extremos da rota são exclusivos desta aresta, mas o vão em volta
                    // deles não: no leque que abre, o lado do pai é onde vinte linhas se espremem;
                    // no que converge, é o lado do filho. Descer pelo grau já calculado para o
                    // tronco põe cada rótulo no extremo mais vazio, sem uma segunda regra.
                    //
                    // Empate vai para o destino, que é como a relação se lê: o vínculo qualifica
                    // quem CHEGA ("Sócio-Administrador" pertence à pessoa, não à empresa de onde
                    // a linha saiu).
                    var companhiaNaSaida = (grausPorNo[aresta.de] || {}).saida || 1;
                    var companhiaNaEntrada = (grausPorNo[aresta.para] || {}).entrada || 1;
                    var preferirFim = companhiaNaEntrada <= companhiaNaSaida;

                    // Extremo com companhia manda a pílula para a fila; extremo só dela encosta no
                    // card. `posicaoNaFila` é estável por id, então "Reorganizar" e arrastar não
                    // embaralham quem está na frente.
                    var cardDe = { x: de.x || 0, y: de.y || 0, w: wDe, h: hDe };
                    var cardPara = { x: para.x || 0, y: para.y || 0, w: wPara, h: hPara };
                    var ancora = ancoraNoExtremo(pontos, preferirFim, larguraBadge,
                        posicaoNaFila(aresta, preferirFim), preferirFim ? cardPara : cardDe)
                        || ancoraNoExtremo(pontos, !preferirFim, larguraBadge,
                            posicaoNaFila(aresta, !preferirFim), preferirFim ? cardDe : cardPara);

                    // Nenhum dos extremos comporta a pílula (dois cards quase encostados): ela
                    // volta para o meio da rota, e aí a fração por irmã ainda é o que impede uma
                    // de cobrir a outra.
                    if (!ancora) {
                        var irmas = irmasPorOrigem[aresta.de] || [aresta.id];
                        var posicaoEntreIrmas = irmas.indexOf(aresta.id);

                        ancora = ancoraDaRota(pontos, irmas.length > 1 && posicaoEntreIrmas !== -1
                            ? 0.3 + 0.4 * (posicaoEntreIrmas / (irmas.length - 1))
                            : 0.5);
                    }

                    var rotuloX = ancora.x;
                    var rotuloY = ancora.y - (ancora.horizontal ? 7 : 0);

                    badge.setAttribute('transform', 'translate(' + rotuloX + ' ' + rotuloY + ')');
                    badge.setAttribute('data-centro-x', rotuloX);
                    badge.setAttribute('data-centro-y', rotuloY);
                }

                var controleRemocao = grupo.querySelector('.inv-aresta-remover');
                if (controleRemocao) {
                    controleRemocao.setAttribute('data-centro-x', rotuloX);
                    controleRemocao.setAttribute('data-centro-y', rotuloY + (badge ? 20 : 0));
                    posicionarControleAresta(controleRemocao);
                }
            });

            if (!somenteDoNo) { atualizarVinculoInformacoes(); }
            else if (st.infos[somenteDoNo]) { atualizarVinculoInformacoes(somenteDoNo); }
        }

        /** Mantém o × com 24 px na tela mesmo quando o canvas está afastado em 25–35%. */
        function posicionarControleAresta(controle) {
            var x = Number(controle.getAttribute('data-centro-x'));
            var y = Number(controle.getAttribute('data-centro-y'));
            if (!Number.isFinite(x) || !Number.isFinite(y)) { return; }

            controle.setAttribute('transform', 'translate(' + x + ' ' + y + ') scale(' + (1 / st.view.z) + ')');
        }

        function atualizarEscalaControlesAresta() {
            svg.querySelectorAll('.inv-aresta-remover').forEach(posicionarControleAresta);
        }

        // ── Interação: pan, zoom, arraste ────────────────────────────────────

        var pan = null;
        var laco = null;
        // O arraste de card em curso, para a pinça poder desfazê-lo quando o segundo dedo chega.
        var arrasteAtivo = null;

        /**
         * Trava a seleção de texto enquanto um gesto do quadro está em curso.
         *
         * O `preventDefault` do `pointerdown` já impede a seleção NASCER no gesto, mas não
         * impede o navegador ESTENDER uma seleção que ficou de um clique anterior dentro da
         * ficha lateral (o único painel com `user-select: text`). Era isso que fazia o pan
         * "às vezes" pintar a descrição de azul no meio do arraste.
         */
        var travasDeSelecao = 0;

        function travarSelecaoDeTexto() {
            function barrar(ev) { ev.preventDefault(); }

            document.addEventListener('selectstart', barrar);
            travasDeSelecao += 1;
            document.body.classList.add('inv-arrastando');

            // Idempotente de propósito: `abrirPinca` desfaz o pan pelo caminho dela e o gesto
            // pode ainda receber o `pointerup` depois. Soltar a trava duas vezes deixaria a
            // PÁGINA INTEIRA sem seleção de texto até o próximo arraste.
            var solta = false;

            return function destravar() {
                if (solta) { return; }
                solta = true;
                document.removeEventListener('selectstart', barrar);
                travasDeSelecao = Math.max(0, travasDeSelecao - 1);
                if (travasDeSelecao === 0) { document.body.classList.remove('inv-arrastando'); }
            };
        }

        /* ── Pinça: o único zoom que existe no celular ────────────────────────
           🔴 O quadro tinha zoom por RODA DE MOUSE e por dois botões que a folha escondia abaixo
           de 760px. No telefone isso somava ZERO: a tela abria no enquadramento da carga — que em
           `ajustarATela` tem piso de 0,82 no modo compacto, para o card não virar tarja ilegível —
           e não havia gesto nenhum para sair dele. Numa rede de dez nós, três apareciam e os
           outros sete ficavam atrás de um pan às cegas. Aqui os dois dedos mandam em zoom E em
           deslocamento.

           Ouve na fase de CAPTURA do quadro de propósito: o segundo dedo quase sempre cai em cima
           de um card, e o `pointerdown` do card corta o evento antes de o fundo enxergar. Na
           captura o quadro vê os dois dedos primeiro, seja qual for o alvo. */
        var toques = new Map();
        var pinca = null;

        function centroDosToques() {
            var pontos = Array.from(toques.values()).slice(0, 2);

            return {
                x: (pontos[0].x + pontos[1].x) / 2,
                y: (pontos[0].y + pontos[1].y) / 2,
                d: Math.hypot(pontos[0].x - pontos[1].x, pontos[0].y - pontos[1].y),
            };
        }

        function abrirPinca() {
            // Pan e arraste de card começaram com UM dedo. O segundo muda a intenção do gesto:
            // sem desfazer os dois, o card viajaria junto com o zoom.
            if (pan) {
                try { canvas.releasePointerCapture(pan.id); } catch (e) { /* ponteiro já solto */ }
                pan.destravar();
                pan = null;
                canvas.classList.remove('is-panning');
            }

            if (arrasteAtivo) { arrasteAtivo.cancelar(); }

            var centro = centroDosToques();

            // Dois dedos colados não têm direção: a razão de distâncias explodiria no primeiro
            // pixel de afastamento e o quadro daria um salto de zoom.
            if (centro.d < 12) { pinca = null; return; }

            var caixa = canvas.getBoundingClientRect();

            pinca = { d: centro.d, x: centro.x - caixa.left, y: centro.y - caixa.top };
        }

        function encerrarToque(ev) {
            if (!toques.has(ev.pointerId)) { return; }

            toques.delete(ev.pointerId);

            // Ainda sobram dois: a pinça continua, reancorada nos dedos que ficaram.
            if (toques.size >= 2) { abrirPinca(); return; }

            if (pinca) {
                pinca = null;
                agendarSalvar();
            }
        }

        canvas.addEventListener('pointerdown', function (ev) {
            if (ev.pointerType !== 'touch') { return; }

            // Painéis sobrepostos rolam com o dedo; a pinça é do quadro, não deles.
            if (ev.target.closest('.inv-lista, .inv-drawer, .inv-removidos-painel, .inv-canvas-search, .inv-toolbar, .inv-filtros, .inv-lote, .inv-zoom, .inv-casebar')) {
                return;
            }

            toques.set(ev.pointerId, { x: ev.clientX, y: ev.clientY });

            if (toques.size === 2) { abrirPinca(); }
        }, { signal: sinal, capture: true });

        canvas.addEventListener('pointermove', function (ev) {
            if (!toques.has(ev.pointerId)) { return; }

            toques.set(ev.pointerId, { x: ev.clientX, y: ev.clientY });

            if (!pinca || toques.size < 2) { return; }

            ev.preventDefault();
            // Durante a pinça o quadro é o único dono do gesto: sem isto o `pointermove` ainda
            // desceria até o card e o pan do fundo.
            ev.stopPropagation();

            var centro = centroDosToques();

            if (centro.d < 12) { return; }

            var caixa = canvas.getBoundingClientRect();
            var x = centro.x - caixa.left;
            var y = centro.y - caixa.top;

            // Os dois dedos também ARRASTAM. Mover o par sem afastá-lo é pan, e exigir soltar um
            // dedo para deslocar cobraria um gesto a mais em cada passo da navegação.
            st.view.x += x - pinca.x;
            st.view.y += y - pinca.y;

            // Mesma âncora do zoom por roda: o ponto entre os dedos não pode escorregar.
            var alvo = limitar(st.view.z * (centro.d / pinca.d), ZOOM_MIN, ZOOM_MAX);
            st.view.x = x - (x - st.view.x) * (alvo / st.view.z);
            st.view.y = y - (y - st.view.y) * (alvo / st.view.z);
            st.view.z = alvo;

            pinca.d = centro.d;
            pinca.x = x;
            pinca.y = y;
            aplicarView();
        }, { signal: sinal, capture: true, passive: false });

        canvas.addEventListener('pointerup', encerrarToque, { signal: sinal, capture: true });
        canvas.addEventListener('pointercancel', encerrarToque, { signal: sinal, capture: true });

        canvas.addEventListener('pointerdown', function (ev) {
            // Dois dedos no quadro são pinça: um pan começado aqui arrastaria a rede junto com o
            // zoom, e a `abrirPinca` acabou de anular o pan do primeiro dedo por isso mesmo.
            if (pinca) { return; }

            // Controles sobrepostos continuam dentro do canvas no DOM. Se o pan capturar o
            // ponteiro deles, o `click` é redirecionado ao canvas e botões como “2 ocultos ·
            // mostrar” parecem vivos sem executar. Pan só começa no fundo livre do quadro.
            // `.inv-info-card` entra na lista porque ela é o único painel do quadro com
            // `user-select: text`: sem isto, apertar o texto da ficha começava um pan E uma
            // seleção nativa ao mesmo tempo, e arrastar deixava a descrição pintada de azul.
            if (ev.target.closest('.inv-lista, .inv-no, .inv-info-card, .inv-zoom, .inv-toolbar, .inv-removidos-painel, .inv-canvas-search, .inv-filtros, .inv-drawer, .inv-lote, .inv-laco, .inv-casebar')) {
                return;
            }

            // Shift no fundo abre o retângulo de seleção. Sem modificador não dá: arrastar o
            // fundo já é o pan, o gesto mais usado do quadro.
            if (ev.shiftKey && ev.button === 0) {
                iniciarLaco(ev);
                return;
            }

            // Sem `preventDefault` o Chrome ancora uma seleção de texto no fundo e o pan a
            // arrasta por cima de tudo que é selecionável no caminho (a ficha lateral). O foco
            // volta na mão porque `preventDefault` no `pointerdown` também engole o foco do
            // `tabindex="0"` do quadro.
            ev.preventDefault();
            canvas.focus({ preventScroll: true });

            pan = { x: ev.clientX, y: ev.clientY, vx: st.view.x, vy: st.view.y, id: ev.pointerId, destravar: travarSelecaoDeTexto() };
            canvas.classList.add('is-panning');
            canvas.setPointerCapture(ev.pointerId);
            selecionar(null);
        }, { signal: sinal });

        // ── Laço: retângulo de seleção ──────────────────────────────────────

        function larguraDe(no) {
            var el = st.elementos[no.id];
            return el ? el.offsetWidth : LARGURA_NO;
        }

        function nivelDaMedida(el) {
            if (!el || !el.classList.contains('is-detalhado')) { return st.nivelZoom; }
            return st.nivelZoom === 'longe' ? 'longe-detalhado' : 'perto';
        }

        function larguraNaLeitura(no) {
            var cache = st.medidasNos[no.id] || (st.medidasNos[no.id] = {});
            var largura = cache && cache.larguras ? cache.larguras[st.nivelZoom] : null;
            // Satélite recolhido mede zero. É uma medida válida: reler offsetWidth aqui força
            // layout durante cada troca de nível, depois de as classes já terem mudado.
            if (!Number.isFinite(largura)) {
                largura = larguraDe(no);
                cache.larguras = cache.larguras || {};
                cache.larguras[st.nivelZoom] = largura;
            }
            return largura;
        }

        /** Retângulo da tela para o mundo. O zoom vive no transform de `.inv-world`. */
        function retanguloNoMundo(caixa) {
            return {
                x1: (Math.min(caixa.x0, caixa.x1) - st.view.x) / st.view.z,
                y1: (Math.min(caixa.y0, caixa.y1) - st.view.y) / st.view.z,
                x2: (Math.max(caixa.x0, caixa.x1) - st.view.x) / st.view.z,
                y2: (Math.max(caixa.y0, caixa.y1) - st.view.y) / st.view.z,
            };
        }

        /** Encostou, entrou: interseção — não exige conter o card inteiro. */
        function idsDentroDoLaco(caixa) {
            var area = retanguloNoMundo(caixa);

            return st.nos.filter(function (no) {
                if (no.oculto) { return false; }

                var x = no.x || 0;
                var y = no.y || 0;

                return x < area.x2 && x + larguraDe(no) > area.x1
                    && y < area.y2 && y + alturaDe(no) > area.y1;
            }).map(function (no) { return no.id; });
        }

        function iniciarLaco(ev) {
            // Sem isto o Chrome inicia seleção de texto no Shift+arrasto e o retângulo fica preso
            // atrás de um bloco azul de texto marcado.
            ev.preventDefault();

            var ponto = pontoNoCanvas(ev);

            laco = {
                id: ev.pointerId,
                x0: ponto.x,
                y0: ponto.y,
                x1: ponto.x,
                y1: ponto.y,
                base: new Set(st.selecionados),
                abriu: false,
                destravar: travarSelecaoDeTexto(),
            };

            // Listeners no `window`, não `setPointerCapture`: o arrasto sobrevive ao ponteiro sair
            // do quadro, e o gesto continua reproduzível por evento sintético na verificação.
            window.addEventListener('pointermove', moverLaco, { signal: sinal });
            window.addEventListener('pointerup', encerrarLaco, { signal: sinal });
            window.addEventListener('pointercancel', encerrarLaco, { signal: sinal });
        }

        function moverLaco(ev) {
            if (!laco || laco.id !== ev.pointerId) { return; }

            var ponto = pontoNoCanvas(ev);
            laco.x1 = ponto.x;
            laco.y1 = ponto.y;

            // Mesmo limiar do arraste de card: abaixo de 3px o gesto ainda é um clique.
            if (!laco.abriu && Math.abs(laco.x1 - laco.x0) + Math.abs(laco.y1 - laco.y0) <= 3) {
                return;
            }

            laco.abriu = true;
            desenharLaco();

            var ids = new Set(laco.base);
            idsDentroDoLaco(laco).forEach(function (id) { ids.add(id); });
            definirSelecao(ids);
        }

        function desenharLaco() {
            if (!lacoEl || !laco) { return; }

            lacoEl.hidden = false;
            lacoEl.style.left = Math.min(laco.x0, laco.x1) + 'px';
            lacoEl.style.top = Math.min(laco.y0, laco.y1) + 'px';
            lacoEl.style.width = Math.abs(laco.x1 - laco.x0) + 'px';
            lacoEl.style.height = Math.abs(laco.y1 - laco.y0) + 'px';
        }

        function encerrarLaco(ev) {
            if (!laco || laco.id !== ev.pointerId) { return; }

            var abriu = laco.abriu;
            laco.destravar();
            laco = null;
            if (lacoEl) { lacoEl.hidden = true; }
            window.removeEventListener('pointermove', moverLaco);
            window.removeEventListener('pointerup', encerrarLaco);
            window.removeEventListener('pointercancel', encerrarLaco);

            // Shift+clique seco no fundo: nada de retângulo de área zero, e a seleção some.
            if (!abriu) { selecionar(null); }
        }

        canvas.addEventListener('pointermove', function (ev) {
            if (!pan || pan.id !== ev.pointerId) { return; }
            st.view.x = pan.vx + (ev.clientX - pan.x);
            st.view.y = pan.vy + (ev.clientY - pan.y);
            aplicarView();
        }, { signal: sinal });

        function encerrarPan(ev) {
            if (!pan || pan.id !== ev.pointerId) { return; }
            pan.destravar();
            pan = null;
            canvas.classList.remove('is-panning');
            agendarSalvar();
        }

        canvas.addEventListener('pointerup', encerrarPan, { signal: sinal });
        canvas.addEventListener('pointercancel', encerrarPan, { signal: sinal });

        canvas.addEventListener('wheel', function (ev) {
            ev.preventDefault();
            var ponto = pontoNoCanvas(ev);
            // `deltaMode` 1 é linha (Firefox): sem a conversão o passo lá é ~30x o do Chrome.
            var delta = ev.deltaMode === 1 ? ev.deltaY * 16 : ev.deltaY;
            delta = limitar(delta, -160, 160);
            zoomPara(st.view.z * Math.exp(-delta * ZOOM_WHEEL_INTENSIDADE), ponto.x, ponto.y);
        }, { signal: sinal, passive: false });

        /** Reposiciona o card e tudo que anda junto dele: as linhas e a ficha lateral aberta. */
        function posicionarNo(no) {
            var el = st.elementos[no.id];

            if (el) { el.style.transform = 'translate(' + (no.x || 0) + 'px,' + (no.y || 0) + 'px)'; }

            atualizarArestas(no.id);
            if (st.infos[no.id]) { reposicionarQuadroInformacoes(no); }
        }

        function iniciarArrasteNo(ev, no, el) {
            if (ev.button !== 0) { return; }

            // Segundo dedo em cima de um card, durante uma pinça, é zoom — não um arraste novo.
            if (pinca) { return; }

            ev.stopPropagation();

            if (st.modoLigacao) {
                ev.preventDefault();
                selecionarParaLigacao(no);
                return;
            }

            // Shift no card soma ou tira ele da seleção. Não arrasta: quem segura Shift está
            // montando um conjunto, não movendo o quadro.
            if (ev.shiftKey) {
                ev.preventDefault();
                alternarSelecao(no.id);
                return;
            }

            // Card fora da seleção troca a seleção inteira por ele; card já marcado preserva o
            // bloco, senão arrastar um conjunto exigiria remontá-lo a cada movimento.
            if (!estaSelecionado(no.id)) { selecionar(no.id); }

            var emBloco = st.selecionados.size > 1 && estaSelecionado(no.id);
            var arrastados = emBloco ? nosSelecionados() : [no];

            // 🔴 O deck de consultas vai junto. Ele mora colado embaixo do dono desde a versão 10
            // do layout: arrastar a empresa sozinha deixaria as certidões dela órfãs no meio do
            // quadro, presas por uma linha atravessada até o card que saiu de baixo delas.
            var provenienciaArraste = mapaProveniencia();
            var comDeck = [];

            arrastados.forEach(function (item) {
                if (comDeck.indexOf(item) === -1) { comDeck.push(item); }

                deckDeConsultas(item.id, provenienciaArraste).forEach(function (parte) {
                    if (comDeck.indexOf(parte.no) === -1) { comDeck.push(parte.no); }
                });
            });

            arrastados = comDeck;
            var inicio = { x: ev.clientX, y: ev.clientY, nx: no.x || 0, ny: no.y || 0 };
            var origens = arrastados.map(function (item) {
                return { no: item, nx: item.x || 0, ny: item.y || 0 };
            });
            var moveu = false;
            empilharDesfazer();

            // Mesmo motivo do pan: o card é `user-select: none`, mas a seleção nascida nele se
            // estende para fora e pinta a ficha lateral enquanto o card anda. O foco volta na
            // mão porque `preventDefault` engole o do `tabindex="0"`, e o card responde a
            // Enter/Espaço.
            ev.preventDefault();
            el.focus({ preventScroll: true });
            var destravarSelecao = travarSelecaoDeTexto();

            el.setPointerCapture(ev.pointerId);
            el.classList.add('is-dragging');

            function mover(evMove) {
                if (evMove.pointerId !== ev.pointerId) { return; }

                // Divide pelo zoom: sem isso o card foge do ponteiro em zoom diferente de 100%.
                var dx = (evMove.clientX - inicio.x) / st.view.z;
                var dy = (evMove.clientY - inicio.y) / st.view.z;

                if (Math.abs(evMove.clientX - inicio.x) + Math.abs(evMove.clientY - inicio.y) > 3) {
                    moveu = true;
                }

                origens.forEach(function (origem) {
                    origem.no.x = origem.nx + dx;
                    origem.no.y = origem.ny + dy;
                    posicionarNo(origem.no);
                });
            }

            function soltar(evUp) {
                if (evUp.pointerId !== ev.pointerId) { return; }

                arrasteAtivo = null;
                destravarSelecao();
                el.classList.remove('is-dragging');
                el.removeEventListener('pointermove', mover);
                el.removeEventListener('pointerup', soltar);
                el.removeEventListener('pointercancel', soltar);

                if (moveu) {
                    // Arredonda para a grade de 8px: alinhamento sai de graça e o jsonb salvo não
                    // guarda 12 casas decimais de posição. Quem encaixa na grade é o card que a
                    // pessoa pegou, e o mesmo ajuste vai para o resto — arredondar cada um por si
                    // entortava o deck (e um bloco selecionado) em até 7px.
                    var ajusteX = Math.round((no.x || 0) / 8) * 8 - (no.x || 0);
                    var ajusteY = Math.round((no.y || 0) / 8) * 8 - (no.y || 0);

                    origens.forEach(function (origem) {
                        origem.no.x = origem.no.x + ajusteX;
                        origem.no.y = origem.no.y + ajusteY;

                        // Card de consulta não vira fixo: ele é posição DERIVADA do dono, e
                        // marcá-lo faria o próximo "Reorganizar" deixar o deck para trás.
                        if (!ehNoConsulta(origem.no)) { origem.no.fixado = true; }

                        posicionarNo(origem.no);
                    });
                    limparGruposLayout();
                    agendarSalvar();
                } else {
                    st.pilhaDesfazer.pop();
                    // Clique seco dentro de um bloco desfaz o bloco: sem esta saída, um card
                    // marcado junto com outros nunca abriria a própria ficha.
                    if (emBloco) { selecionar(no.id); }
                    // Clique simples é leitura: abre a ficha lateral. Buscar continua sendo a
                    // lupa discreta do hover, sem misturar as duas intenções no mesmo painel.
                    abrirQuadroInformacoes(no);
                }

                desenharMinimapa();
            }

            el.addEventListener('pointermove', mover);
            el.addEventListener('pointerup', soltar);
            el.addEventListener('pointercancel', soltar);

            // Saída para a pinça: o primeiro dedo já estava arrastando o card quando o segundo
            // chegou. O card volta para onde estava e o passo sai da pilha — senão um Ctrl+Z
            // depois desfaria um arraste que ninguém quis fazer.
            arrasteAtivo = {
                cancelar: function () {
                    arrasteAtivo = null;
                    destravarSelecao();
                    el.classList.remove('is-dragging');
                    el.removeEventListener('pointermove', mover);
                    el.removeEventListener('pointerup', soltar);
                    el.removeEventListener('pointercancel', soltar);
                    try { el.releasePointerCapture(ev.pointerId); } catch (e) { /* ponteiro já solto */ }

                    origens.forEach(function (origem) {
                        origem.no.x = origem.nx;
                        origem.no.y = origem.ny;
                        posicionarNo(origem.no);
                    });
                    st.pilhaDesfazer.pop();
                },
            };
        }

        function fecharMenusNos(excetoId) {
            Object.keys(st.elementos).forEach(function (chave) {
                if (chave === excetoId) { return; }
                var menu = st.elementos[chave].querySelector('.inv-no-menu');
                if (menu) { menu.hidden = true; }
            });
            if (!excetoId) { st.menuNo = null; }
        }

        /** Única escritora da seleção. Aceita array, Set ou nada, e deriva todo o resto daí. */
        function definirSelecao(ids) {
            st.selecionados = new Set(ids || []);
            var unico = st.selecionados.size === 1 ? st.selecionados.values().next().value : null;

            st.selecionado = unico;
            st.arestaSelecionada = null;
            fecharMenusNos(unico);
            svg.querySelectorAll('.inv-aresta-grupo').forEach(function (grupo) {
                grupo.classList.remove('is-selecionada');
            });
            Object.keys(st.elementos).forEach(function (chave) {
                st.elementos[chave].classList.toggle('is-selecionado', st.selecionados.has(chave));
            });
            atualizarLeituraZoom();
            restaurarRastro();
            if (!unico) {
                st.menuNo = null;
                st.modoDrawer = null;
                fecharPainel();
            }
            atualizarBarraLote();
        }

        function selecionar(id) {
            definirSelecao(id ? [id] : []);
        }

        function estaSelecionado(id) {
            return st.selecionados.has(id);
        }

        /** Shift+clique: soma ou tira um card sem derrubar o resto da seleção. */
        function alternarSelecao(id) {
            var ids = new Set(st.selecionados);

            if (ids.has(id)) { ids.delete(id); } else { ids.add(id); }

            definirSelecao(ids);
        }

        function nosSelecionados() {
            var lista = [];
            st.selecionados.forEach(function (id) {
                if (st.porId[id]) { lista.push(st.porId[id]); }
            });

            return lista;
        }

        // ── Bloco: ações de layout com vários cards marcados ────────────────

        /**
         * A barra só existe de dois cards para cima. Com um, quem manda é o painel do nó — a
         * regra de um contexto por vez continua valendo.
         */
        function atualizarBarraLote() {
            var barra = document.getElementById('inv-lote');
            if (!barra) { return; }

            var total = st.selecionados.size;

            barra.hidden = total < 2;
            if (total < 2) { return; }

            var contador = document.getElementById('inv-lote-total');
            if (contador) { contador.textContent = total + ' selecionados'; }

            var fixar = document.getElementById('inv-lote-fixar');
            if (fixar) {
                var todosFixos = nosSelecionados().every(function (no) { return !!no.fixado; });
                fixar.textContent = todosFixos ? 'Soltar' : 'Fixar';
                fixar.setAttribute('aria-label', todosFixos
                    ? 'Soltar os cards do bloco'
                    : 'Fixar os cards do bloco na posição');
            }
        }

        function alinharLote(eixo) {
            var nos = nosSelecionados();
            if (nos.length < 2) { return; }

            empilharDesfazer();

            var alvo = Math.min.apply(null, nos.map(function (no) { return (eixo === 'x' ? no.x : no.y) || 0; }));

            nos.forEach(function (no) {
                no[eixo] = alvo;
                no.fixado = true;
                posicionarNo(no);
            });

            limparGruposLayout();
            agendarSalvar();
            status(nos.length + (eixo === 'x' ? ' cards alinhados à esquerda' : ' cards alinhados ao topo'));
        }

        /** Espaça igual no eixo em que o bloco está mais espalhado; o outro fica como estava. */
        function distribuirLote() {
            var nos = nosSelecionados();

            if (nos.length < 3) {
                status('distribuir precisa de três cards ou mais');
                return;
            }

            var xs = nos.map(function (no) { return no.x || 0; });
            var ys = nos.map(function (no) { return no.y || 0; });
            var eixo = (Math.max.apply(null, xs) - Math.min.apply(null, xs))
                >= (Math.max.apply(null, ys) - Math.min.apply(null, ys)) ? 'x' : 'y';

            empilharDesfazer();

            var ordenados = nos.slice().sort(function (a, b) { return (a[eixo] || 0) - (b[eixo] || 0); });
            var inicio = ordenados[0][eixo] || 0;
            var passo = ((ordenados[ordenados.length - 1][eixo] || 0) - inicio) / (ordenados.length - 1);

            ordenados.forEach(function (no, indice) {
                // Mesma grade de 8px do arraste: posição salva sem 12 casas decimais.
                no[eixo] = Math.round((inicio + passo * indice) / 8) * 8;
                no.fixado = true;
                posicionarNo(no);
            });

            limparGruposLayout();
            agendarSalvar();
            status(ordenados.length + ' cards distribuídos');
        }

        function alternarFixadoLote() {
            var nos = nosSelecionados();
            if (!nos.length) { return; }

            var soltar = nos.every(function (no) { return !!no.fixado; });

            empilharDesfazer();
            nos.forEach(function (no) { no.fixado = !soltar; });
            atualizarBarraLote();
            agendarSalvar();
            status(soltar
                ? nos.length + ' cards soltos · Reorganizar pode movê-los'
                : nos.length + ' cards fixados na posição');
        }

        /**
         * Primeiro escritor de `oculto` no cliente. O campo já ia e voltava no jsonb, e o desfazer
         * dele já existia na toolbar: “Mostrar N nós ocultos”. Ocultar não é remover — não grava
         * lápide, não mexe em cadastro, consulta ou fato.
         */
        function ocultarLote() {
            var nos = nosSelecionados();
            if (!nos.length) { return; }

            empilharDesfazer();
            nos.forEach(function (no) { no.oculto = true; });
            desenhar();
            selecionar(null);
            atualizarOcultos();
            agendarSalvar();
            status(nos.length + ' cards ocultos · traga de volta no olho da barra de ferramentas');
        }

        // ── Ajustar / reorganizar ────────────────────────────────────────────

        function ajustarAoAlvo() {
            var raiz = st.nos.find(function (no) { return !no.oculto && (no.estado === 'raiz' || no.raiz_provisoria); });
            if (!raiz) { ajustarATela(); return; }

            var contexto = new Set([raiz.id]);
            (st.arestasPorNo[raiz.id] || []).forEach(function (aresta) {
                if (st.filtrosVinculo[grupoDaAresta(aresta)] === false) { return; }
                var vizinho = st.porId[aresta.de === raiz.id ? aresta.para : aresta.de];
                if (vizinho && !vizinho.oculto && vizinho.estado !== 'consulta') { contexto.add(vizinho.id); }
            });

            var area = canvas.getBoundingClientRect();
            var faixa = canvas.querySelector('.inv-casebar');
            var toolbar = canvas.querySelector('.inv-toolbar');
            var compacto = modoCompacto();
            var topo = (faixa ? faixa.offsetHeight : 0) + 24;
            if (compacto && toolbar) { topo = Math.max(topo, toolbar.getBoundingClientRect().bottom - area.top + 16); }
            var esquerda = compacto ? 16 : 76;
            var larguraUtil = Math.max(1, area.width - esquerda - 20);
            var alturaUtil = Math.max(1, area.height - topo - (compacto ? 120 : 72));
            // Piso só da abertura automática: 12 px na tela, derivados da fonte real da pílula.
            var pisoLeitura = limitar(12 / (st.fontePilula || 14), ZOOM_MIN, ZOOM_MAX);
            var nivelPiso = pisoLeitura < 0.55 ? 'longe' : (pisoLeitura < 0.9 ? 'medio' : 'perto');
            var melhor = { z: pisoLeitura, nivel: nivelPiso, fx: 0.5, fy: 0.5 };

            // Mantém o alvo no terço central, dando mais espaço ao lado com mais vizinhos.
            // Cada candidato usa as medidas do próprio nível, sem mudar as posições dos nós.
            ['longe', 'medio', 'perto'].forEach(function (nivel, i) {
                var cacheRaiz = st.medidasNos[raiz.id];
                var cx = (raiz.x || 0) + cacheRaiz.larguras[nivel] / 2;
                var cy = (raiz.y || 0) + cacheRaiz[nivel] / 2;
                var antesX = 1, depoisX = 1, antesY = 1, depoisY = 1;
                contexto.forEach(function (id) {
                    var no = st.porId[id], cache = st.medidasNos[id];
                    antesX = Math.max(antesX, cx - (no.x || 0));
                    depoisX = Math.max(depoisX, (no.x || 0) + cache.larguras[nivel] - cx);
                    antesY = Math.max(antesY, cy - (no.y || 0));
                    depoisY = Math.max(depoisY, (no.y || 0) + cache[nivel] - cy);
                });
                var fx = limitar(antesX / (antesX + depoisX), 0.35, 0.65);
                var fy = limitar(antesY / (antesY + depoisY), 0.35, 0.65);
                var z = Math.min(larguraUtil * fx / antesX, larguraUtil * (1 - fx) / depoisX,
                    alturaUtil * fy / antesY, alturaUtil * (1 - fy) / depoisY, [0.5499, 0.8999, 1][i]);
                if (z >= [ZOOM_MIN, 0.55, 0.9][i] && z >= melhor.z) { melhor = { z: z, nivel: nivel, fx: fx, fy: fy }; }
            });

            var medidas = st.medidasNos[raiz.id];
            st.view.z = melhor.z;
            st.view.x = esquerda + larguraUtil * melhor.fx - ((raiz.x || 0) + medidas.larguras[melhor.nivel] / 2) * melhor.z;
            st.view.y = topo + alturaUtil * melhor.fy - ((raiz.y || 0) + medidas[melhor.nivel] / 2) * melhor.z;
            aplicarView();
            var fora = 0;
            contexto.forEach(function (id) {
                if (id === raiz.id) { return; }
                var no = st.porId[id], cache = st.medidasNos[id];
                var x = st.view.x + (no.x || 0) * melhor.z;
                var y = st.view.y + (no.y || 0) * melhor.z;
                if (x < esquerda || y < topo || x + cache.larguras[melhor.nivel] * melhor.z > esquerda + larguraUtil
                    || y + cache[melhor.nivel] * melhor.z > topo + alturaUtil) { fora++; }
            });
            if (avisoFora) {
                avisoFora.textContent = '+' + fora + ' fora da tela';
                avisoFora.setAttribute('aria-label', fora + ' vizinhos diretos fora da área visível. Enquadrar tudo');
                avisoFora.hidden = fora === 0;
                st.cameraAviso = fora ? { x: st.view.x, y: st.view.y, z: st.view.z } : null;
            }
            agendarSalvar();
        }

        function limites() {
            var visiveis = st.nos.filter(function (n) { return !n.oculto; });

            if (visiveis.length === 0) { return null; }

            var minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;

            visiveis.forEach(function (no) {
                var x = no.x || 0;
                var y = no.y || 0;
                minX = Math.min(minX, x);
                minY = Math.min(minY, y);
                maxX = Math.max(maxX, x + LARGURA_NO);
                maxY = Math.max(maxY, y + alturaDe(no));
            });

            return { minX: minX, minY: minY, maxX: maxX, maxY: maxY, w: maxX - minX, h: maxY - minY };
        }

        function ajustarATela() {
            var caixa = limites();
            if (!caixa) { return; }

            var area = canvas.getBoundingClientRect();
            var margem = 48;
            // A faixa do caso mora dentro do quadro, por cima do topo: enquadrar centraliza a
            // rede na área ABAIXO dela, senão a primeira fileira de cards nasce atrás do nome.
            var faixa = canvas.querySelector('.inv-casebar');
            var topo = faixa ? faixa.offsetHeight : 0;
            var alturaUtil = Math.max(area.height - topo, 1);
            var zoomCalculado = Math.min(
                (area.width - margem * 2) / Math.max(caixa.w, 1),
                (alturaUtil - margem * 2) / Math.max(caixa.h, 1)
            );
            var compacto = modoCompacto();
            // Em uma cadeia horizontal longa, "mostrar tudo" no celular deixaria os cards com
            // menos de 80 px — tecnicamente visíveis, mas impossíveis de ler ou tocar. Mantemos a
            // raiz inteira e legível; o restante da rede continua alcançável pelo pan horizontal.
            var zoom = limitar(zoomCalculado, compacto ? 0.82 : ZOOM_MIN, 1.2);

            st.view.z = zoom;
            if (compacto && zoomCalculado < 0.82) {
                var raiz = st.nos.find(function (no) {
                    return !no.oculto && (no.estado === 'raiz' || no.raiz_provisoria);
                }) || st.nos.find(function (no) { return !no.oculto; });

                st.view.x = 24 - (raiz.x || 0) * zoom;
                st.view.y = topo + (alturaUtil - alturaDe(raiz) * zoom) / 2 - (raiz.y || 0) * zoom;
            } else {
                st.view.x = (area.width - caixa.w * zoom) / 2 - caixa.minX * zoom;
                st.view.y = topo + (alturaUtil - caixa.h * zoom) / 2 - caixa.minY * zoom;
            }
            aplicarView();
            agendarSalvar();
        }

        // Mantido como no-op porque pan, zoom e arraste chamam a atualização visual em comum.
        // O minimapa foi removido da interface; enquadrar e zoom são suficientes para orientação.
        function desenharMinimapa() {}

        // ── Painel do nó ─────────────────────────────────────────────────────

        var drawer = document.getElementById('inv-drawer');
        var drawerTitulo = document.getElementById('inv-drawer-titulo');
        var drawerSub = document.getElementById('inv-drawer-sub');
        var drawerModo = document.getElementById('inv-drawer-modo');
        var drawerIcone = document.getElementById('inv-drawer-icone');
        var drawerCorpo = document.getElementById('inv-drawer-corpo');
        var inspetorAbas = document.getElementById('inv-inspetor-abas');
        var inspetorToken = 0;
        var inspetorNo = null;
        var inspetorAba = 'ficha';
        var focoRetorno = null;

        function trocarAbaInspetor(aba, focar) {
            inspetorAba = aba;
            st.modoDrawer = aba === 'passos' ? 'buscar' : 'informacoes';
            inspetorAbas.querySelectorAll('[data-inv-aba]').forEach(function (botao) {
                var ativa = botao.dataset.invAba === aba;
                botao.setAttribute('aria-selected', String(ativa));
                botao.tabIndex = ativa ? 0 : -1;
                if (ativa && focar) { botao.focus(); }
            });
            drawerCorpo.querySelectorAll('[data-inv-painel]').forEach(function (painel) {
                painel.hidden = painel.dataset.invPainel !== aba;
            });
            drawerCorpo.scrollTop = 0;
            if (aba === 'passos' && st.porId[inspetorNo]) { garantirProximosPassos(st.porId[inspetorNo]); }
        }

        function garantirProximosPassos(no) {
            var painel = drawerCorpo.querySelector('[data-inv-painel="passos"]');
            if (!painel || painel.dataset.carregado) { return; }
            painel.dataset.carregado = '1';
            if (no.bem || (!no.documento && no.estado !== 'incompleto')) { return; }
            var caixa = document.createElement('div');
            caixa.id = 'inv-acoes';
            caixa.dataset.invNo = no.id;
            caixa.innerHTML = esqueletoCarregando(3, 'lendo o catálogo deste documento…');
            painel.appendChild(caixa);
            carregarAcoes(no);
        }

        function distribuirLeituraInspetor() {
            if (!inspetorAbas || inspetorAbas.hidden) { return; }
            var relacoes = drawerCorpo.querySelector('[data-inv-painel="relacoes"]');
            var acervo = drawerCorpo.querySelector('[data-inv-painel="acervo"]');
            var notas = drawerCorpo.querySelector('[data-inv-painel="notas"]');
            drawerCorpo.querySelectorAll('.inv-detalhe').forEach(function (detalhe) {
                var nome = detalhe.querySelector(':scope > summary .inv-detalhe-nome');
                var titulo = nome ? nome.textContent : '';
                var destino = /^Anotação do caso$/.test(titulo) ? notas
                    : /^(Relações no quadro|Relações e patrimônio|Bens já localizados|No seu cadastro)$/.test(titulo) ? relacoes
                    : /^(Consultas e evidências|Consultas realizadas|Certidões|Processos e movimentações)$/.test(titulo) ? acervo : null;
                if (destino && !destino.contains(detalhe)) { destino.appendChild(detalhe); }
                if (destino === notas) { detalhe.open = true; }
            });
        }

        function prepararInspetor(no) {
            inspetorToken++;
            inspetorNo = no.id;
            focoRetorno = st.elementos[no.id] || canvas;
            var conteudo = document.createElement('section');
            conteudo.append.apply(conteudo, Array.from(drawerCorpo.childNodes));
            ['ficha', 'relacoes', 'acervo', 'notas', 'passos'].forEach(function (aba) {
                var painel = aba === 'ficha' ? conteudo : document.createElement('section');
                painel.id = 'inv-painel-' + aba;
                painel.dataset.invPainel = aba;
                painel.dataset.invNo = no.id;
                painel.setAttribute('role', 'tabpanel');
                painel.setAttribute('aria-labelledby', 'inv-aba-' + aba);
                painel.tabIndex = 0;
                drawerCorpo.appendChild(painel);
            });
            inspetorAbas.hidden = false;
            var remoto = conteudo.querySelector('[data-informacoes-remotas]');
            if (remoto) { drawerCorpo.querySelector('[data-inv-painel="acervo"]').appendChild(remoto); }
            var ofertas = conteudo.querySelector('[data-inv-ofertas-bem]');
            if (ofertas) { drawerCorpo.querySelector('[data-inv-painel="passos"]').appendChild(ofertas); }
            distribuirLeituraInspetor();
            trocarAbaInspetor('ficha', true);
        }

        if (inspetorAbas) {
            inspetorAbas.addEventListener('click', function (ev) {
                var botao = ev.target.closest('[data-inv-aba]');
                if (botao) { trocarAbaInspetor(botao.dataset.invAba, true); }
            }, { signal: sinal });
            inspetorAbas.addEventListener('keydown', function (ev) {
                var botoes = Array.from(inspetorAbas.querySelectorAll('[data-inv-aba]'));
                var indice = botoes.indexOf(ev.target);
                if (indice < 0 || ['ArrowLeft', 'ArrowRight', 'Home', 'End'].indexOf(ev.key) < 0) { return; }
                ev.preventDefault();
                var proximo = ev.key === 'Home' ? 0 : ev.key === 'End' ? botoes.length - 1
                    : (indice + (ev.key === 'ArrowLeft' ? -1 : 1) + botoes.length) % botoes.length;
                trocarAbaInspetor(botoes[proximo].dataset.invAba, true);
            }, { signal: sinal });
        }

        /**
         * Fechar a folha inferior arrastando-a para baixo.
         *
         * O pegador que o CSS desenha no topo dela PROMETE esse gesto; sem ele o traço seria
         * enfeite e fechar a ficha no celular dependeria de acertar o × no canto. Vale só no
         * cabeçalho: o corpo rola, e roubar o arraste dele deixaria ficha longa inalcançável.
         */
        function ligarArrasteFolha() {
            var topo = drawer ? drawer.querySelector('.inv-drawer-topo') : null;

            if (!topo) { return; }

            topo.addEventListener('pointerdown', function (ev) {
                // Na tela larga a peça é painel LATERAL: arrastar para baixo não quer dizer nada.
                //
                // 🔴 A pergunta certa é a do CSS, não a de `modoCompacto()`. Os dois limiares não
                // coincidem — a folha inferior nasce em `max-width: 760px`, e `modoCompacto()`
                // mede o QUADRO em 640px. Entre 700px e 760px de viewport o quadro tem ~652-712px:
                // o CSS já desenhou a folha e o pegador dela, e `modoCompacto()` ainda responde
                // "desktop". Gatilhar por ele deixaria o pegador prometendo um gesto morto
                // exatamente na faixa do tablet em pé.
                if (ev.pointerType !== 'touch' || !window.matchMedia('(max-width: 760px)').matches) { return; }
                if (ev.target.closest('.inv-drawer-x')) { return; }

                var inicio = ev.clientY;
                var altura = drawer.getBoundingClientRect().height;
                var deslocou = 0;

                function mover(evMove) {
                    if (evMove.pointerId !== ev.pointerId) { return; }

                    // Só para baixo: puxar para cima não aumenta a folha, e deixar o transform
                    // negativo a faria invadir o quadro.
                    deslocou = Math.max(0, evMove.clientY - inicio);
                    drawer.style.transform = 'translateY(' + deslocou + 'px)';
                }

                function soltar(evUp) {
                    if (evUp.pointerId !== ev.pointerId) { return; }

                    window.removeEventListener('pointermove', mover);
                    window.removeEventListener('pointerup', soltar);
                    window.removeEventListener('pointercancel', soltar);
                    drawer.style.transform = '';

                    // Um terço da folha, com teto de 120px: abaixo disso o gesto foi um toque
                    // torto no cabeçalho, e fechar a ficha por causa dele seria perder o trabalho.
                    if (deslocou > Math.min(altura / 3, 120)) { selecionar(null); }
                }

                // No `window`, e não no elemento com `setPointerCapture`: o dedo termina o gesto
                // FORA da folha por definição, e sem isto o `pointerup` se perderia com ela
                // pendurada no meio do caminho.
                window.addEventListener('pointermove', mover);
                window.addEventListener('pointerup', soltar);
                window.addEventListener('pointercancel', soltar);
            }, { signal: sinal });
        }

        ligarArrasteFolha();

        function identificarDrawer(no, modo) {
            inspetorToken++;
            inspetorNo = no.id;
            focoRetorno = st.elementos[no.id] || canvas;
            if (inspetorAbas) { inspetorAbas.hidden = true; }
            var aparencia = aparenciaNo(no);
            if (drawerIcone) {
                drawerIcone.innerHTML = aparencia.icone;
                drawerIcone.style.backgroundColor = aparencia.cor;
            }
            if (drawerModo) {
                drawerModo.textContent = modo || (no.tipo_pessoa === 'PF'
                    ? 'Pessoa investigada'
                    : (no.tipo_pessoa === 'PJ' ? 'Empresa investigada' : aparencia.tipo));
            }
            // Em nó de contato o `rotulo` é o TIPO ("Telefone") e o dado mora no `sub`: o
            // cabeçalho anunciava "Telefone" em corpo 16 e escondia o número na linha miúda.
            // A pessoa relacionada é o INVERSO: `rotulo` é o nome e `sub` o grau. Tratada como
            // contato, o cabeçalho dizia só "Mãe" e escondia de quem se tratava.
            var contato = no.estado === 'informacao' && !ehPessoaRelacionada(no);
            if (drawerTitulo) { drawerTitulo.textContent = (contato ? no.sub : no.rotulo) || '-'; }
            if (drawerSub) { drawerSub.textContent = (contato ? '' : no.sub) || ''; }
        }

        function cancelarModoLigacao() {
            st.modoLigacao = null;
            Object.keys(st.elementos).forEach(function (id) {
                st.elementos[id].classList.remove('is-alvo-ligacao');
            });
        }

        function limparDestinoLigacao() {
            Object.keys(st.elementos).forEach(function (id) {
                st.elementos[id].classList.remove('is-destino-ligacao');
            });
        }

        function pontoNoMundo(clientX, clientY) {
            var caixa = canvas.getBoundingClientRect();
            return {
                x: (clientX - caixa.left - st.view.x) / st.view.z,
                y: (clientY - caixa.top - st.view.y) / st.view.z,
            };
        }

        function ancoraConector(no, lado) {
            return {
                x: (no.x || 0) + (lado === 'esquerda' ? 0 : larguraNaLeitura(no)),
                y: (no.y || 0) + alturaDe(no) / 2,
            };
        }

        function caminhoLigacao(origem, destino) {
            return 'M ' + origem.x + ' ' + origem.y + ' L ' + destino.x + ' ' + destino.y;
        }

        function destinoLigacaoEm(clientX, clientY, origemId) {
            var elemento = document.elementFromPoint(clientX, clientY);
            var noEl = elemento && elemento.closest ? elemento.closest('.inv-no') : null;
            var noId = noEl ? noEl.getAttribute('data-no') : null;

            return noId && noId !== origemId ? st.porId[noId] : null;
        }

        function cancelarLigacaoArrastada() {
            if (!st.ligacaoArraste) { return; }
            st.ligacaoArraste.cancelar();
        }

        function iniciarLigacaoArrastada(ev, no, lado, conector) {
            if (ev.button !== 0 || st.ligacaoArraste) { return; }

            // Segundo dedo pousando sobre um conector durante a pinça é zoom, não uma ligação.
            if (pinca) { return; }

            ev.preventDefault();
            ev.stopPropagation();
            cancelarModoLigacao();
            selecionar(null);

            var ns = 'http://www.w3.org/2000/svg';
            var preview = document.createElementNS(ns, 'path');
            preview.setAttribute('class', 'inv-aresta-preview');
            svg.appendChild(preview);

            var origemEl = st.elementos[no.id];
            if (origemEl) { origemEl.classList.add('is-alvo-ligacao'); }
            conector.setPointerCapture(ev.pointerId);
            var destravarSelecao = travarSelecaoDeTexto();
            status('arraste até outro elemento');

            function atualizar(evMove) {
                if (evMove.pointerId !== ev.pointerId) { return; }

                var alvo = destinoLigacaoEm(evMove.clientX, evMove.clientY, no.id);
                limparDestinoLigacao();
                if (alvo && st.elementos[alvo.id]) {
                    st.elementos[alvo.id].classList.add('is-destino-ligacao');
                }

                var origem = ancoraConector(no, lado);
                var ladoDestino = alvo
                    ? (((alvo.x || 0) + larguraNaLeitura(alvo) / 2) >= origem.x ? 'esquerda' : 'direita')
                    : (evMove.clientX >= ev.clientX ? 'esquerda' : 'direita');
                var destino = alvo ? ancoraConector(alvo, ladoDestino) : pontoNoMundo(evMove.clientX, evMove.clientY);
                preview.setAttribute('d', caminhoLigacao(origem, destino, lado, ladoDestino));
            }

            function limpar() {
                destravarSelecao();
                conector.removeEventListener('pointermove', atualizar);
                conector.removeEventListener('pointerup', concluir);
                conector.removeEventListener('pointercancel', cancelar);
                if (conector.hasPointerCapture(ev.pointerId)) { conector.releasePointerCapture(ev.pointerId); }
                preview.remove();
                limparDestinoLigacao();
                if (origemEl) { origemEl.classList.remove('is-alvo-ligacao'); }
                st.ligacaoArraste = null;
            }

            function concluir(evUp) {
                if (evUp.pointerId !== ev.pointerId) { return; }
                var alvo = destinoLigacaoEm(evUp.clientX, evUp.clientY, no.id);
                limpar();
                if (alvo) {
                    abrirFormularioLigacao(no, alvo);
                } else {
                    status('solte sobre outro elemento para criar o vínculo');
                }
            }

            function cancelar(evCancel) {
                if (evCancel && evCancel.pointerId !== ev.pointerId) { return; }
                limpar();
                status('ligação cancelada');
            }

            st.ligacaoArraste = { cancelar: cancelar };
            conector.addEventListener('pointermove', atualizar);
            conector.addEventListener('pointerup', concluir);
            conector.addEventListener('pointercancel', cancelar);
            atualizar(ev);
        }

        function selecionarParaLigacao(no) {
            if (!st.modoLigacao) { return; }

            if (!st.modoLigacao.de) {
                st.modoLigacao.de = no.id;
                Object.keys(st.elementos).forEach(function (id) {
                    st.elementos[id].classList.toggle('is-alvo-ligacao', id === no.id);
                });
                status('agora selecione o segundo elemento');
                return;
            }

            if (st.modoLigacao.de === no.id) {
                status('selecione outro elemento');
                return;
            }

            var de = st.porId[st.modoLigacao.de];
            cancelarModoLigacao();
            if (de) { abrirFormularioLigacao(de, no); }
        }

        function abrirFormularioLigacao(de, para) {
            if (!drawer || !drawerCorpo) { return; }
            inspetorToken++;
            inspetorNo = null;
            inspetorAbas.hidden = true;

            st.modoDrawer = 'ligacao';
            drawer.hidden = false;
            if (drawerIcone) { drawerIcone.innerHTML = ICONES.ligar; drawerIcone.style.backgroundColor = '#64748b'; }
            if (drawerModo) { drawerModo.textContent = 'Novo vínculo manual'; }
            if (drawerTitulo) { drawerTitulo.textContent = (de.rotulo || 'Elemento') + ' ↔ ' + (para.rotulo || 'Elemento'); }
            if (drawerSub) { drawerSub.textContent = 'Relação declarada por você'; }
            drawerCorpo.innerHTML = '<div class="inv-secao">'
                + '<div class="inv-aviso">Este vínculo é uma anotação do caso. Ele não altera nem substitui relações vindas das fontes.</div>'
                + '<label class="inv-rotulo" for="inv-vinculo-rotulo">Como estes elementos se relacionam?</label>'
                + '<input id="inv-vinculo-rotulo" class="inv-campo" maxlength="120" placeholder="Ex.: mencionada na petição">'
                + '<div style="display:flex;gap:8px;margin-top:12px">'
                + '<button type="button" class="inv-btn inv-btn-primario" data-inv-criar-vinculo>Criar vínculo</button>'
                + '<button type="button" class="inv-btn" data-inv-cancelar-vinculo>Cancelar</button>'
                + '</div></div>';

            var campo = drawerCorpo.querySelector('#inv-vinculo-rotulo');
            var criar = drawerCorpo.querySelector('[data-inv-criar-vinculo]');
            var cancelar = drawerCorpo.querySelector('[data-inv-cancelar-vinculo]');

            function confirmar() {
                var id = 'lnk_' + ((window.crypto && window.crypto.randomUUID)
                    ? window.crypto.randomUUID().slice(0, 12)
                    : Math.random().toString(36).slice(2, 14));
                empilharDesfazer();
                st.arestas.push({
                    id: id,
                    de: de.id,
                    para: para.id,
                    rotulo: (campo && campo.value.trim()) || 'Vínculo manual',
                    vinculo: 'manual',
                    cor: '#64748b',
                    manual: true,
                });
                indexar();
                desenhar();
                fecharPainel();
                agendarSalvar();
                status('vínculo criado');
            }

            if (criar) { criar.addEventListener('click', confirmar); }
            if (cancelar) { cancelar.addEventListener('click', fecharPainel); }
            if (campo) {
                campo.addEventListener('keydown', function (ev) {
                    if (ev.key === 'Enter') { ev.preventDefault(); confirmar(); }
                });
                campo.focus();
            }
        }

        function abrirAresta(aresta) {
            if (!drawer || !drawerCorpo) { return; }
            var agrupadas = aresta.agrupadas || [];
            if (agrupadas.length) { aresta = agrupadas[0]; }
            inspetorToken++;
            inspetorNo = null;
            inspetorAbas.hidden = true;
            focoRetorno = st.linhasElementos[aresta.id] || canvas;

            cancelarModoLigacao();
            st.arestaSelecionada = aresta.id;
            st.selecionado = null;
            st.selecionados.clear();
            atualizarLeituraZoom(true);
            atualizarBarraLote();
            Object.keys(st.elementos).forEach(function (id) { st.elementos[id].classList.remove('is-selecionado'); });
            st.modoDrawer = 'aresta';
            svg.querySelectorAll('.inv-aresta-grupo').forEach(function (grupo) {
                grupo.classList.toggle('is-selecionada', grupo.getAttribute('data-aresta') === aresta.id);
            });
            restaurarRastro();
            drawer.hidden = false;
            var de = st.porId[aresta.de];
            var para = st.porId[aresta.para];
            if (drawerIcone) { drawerIcone.innerHTML = ICONES.ligar; drawerIcone.style.backgroundColor = aresta.manual ? '#64748b' : 'var(--ui-action)'; }
            if (drawerModo) { drawerModo.textContent = aresta.manual ? 'Vínculo manual' : 'Relação da fonte'; }
            if (drawerTitulo) { drawerTitulo.textContent = aresta.rotulo || 'Relação'; }
            // A relação tem SENTIDO: "de" é o que se afirma sobre "para". Com "↔" a linha
            // Fulano ↔ Empresa lia igual nos dois lados, e no telefone da empresa não dizia nada —
            // ali o nome do nó é o tipo ("Telefone") e o dado mora no `sub`.
            if (drawerSub) {
                drawerSub.textContent = [de && identificaVizinho(de), para && identificaVizinho(para)]
                    .filter(Boolean).join(' → ');
            }

            // O que a linha AFIRMA, antes do botão de remover. Sem isto o painel de uma relação só
            // sabia dizer o rótulo dela: "Administrador" sem fonte, sem período e sem o aviso de
            // que cargo publicado não é participação no capital.
            var fatos = '';
            var explicacoes = '';
            if (agrupadas.length > 1) {
                explicacoes += '<p class="inv-dica">' + agrupadas.length + ' vínculos compartilham este traço. Cada fonte e confiança permanece individual.</p>'
                    + agrupadas.map(function (item, indice) {
                        return '<button type="button" class="inv-btn" data-inv-vinculo-agrupado="' + indice + '">'
                            + esc(item.vinculo_rotulo || item.rotulo || 'Relação') + ' · '
                            + esc(item.confianca_rotulo || item.confianca || 'Sem confiança atribuída') + '</button>';
                    }).join('');
            }

            if (!aresta.manual) {
                fatos += linhaDl('Relação', aresta.vinculo_rotulo || aresta.rotulo || '-');
                if (aresta.qualificacao && aresta.qualificacao !== (aresta.vinculo_rotulo || '')) {
                    fatos += linhaDl('Qualificação publicada', aresta.qualificacao);
                }
                if (aresta.confianca_rotulo) { fatos += linhaDl('Confiança', aresta.confianca_rotulo); }
                if (aresta.fonte_rotulo) { fatos += linhaDl('Fonte', aresta.fonte_rotulo); }
                if (aresta.desde && aresta.ate) { fatos += linhaDl('Período', aresta.desde + ' - ' + aresta.ate); }
                else if (aresta.desde) { fatos += linhaDl('Desde', aresta.desde); }
                else if (aresta.ate) { fatos += linhaDl('Até', aresta.ate); }

                if (aresta.explicacao) { explicacoes += '<p class="inv-dica">' + esc(aresta.explicacao) + '</p>'; }
                if (aresta.confianca_explicacao) {
                    explicacoes += '<p class="inv-dica"><strong>' + esc(aresta.confianca_rotulo) + ':</strong> '
                        + esc(aresta.confianca_explicacao) + '</p>';
                }
            }

            drawerCorpo.innerHTML = (fatos || explicacoes
                ? '<div class="inv-secao"><p class="inv-secao-titulo">O que esta linha afirma</p>'
                    + fatos + explicacoes + '</div>'
                : '')
                + '<div class="inv-secao">'
                + (aresta.manual
                    ? '<div class="inv-aviso">Relação declarada por você; não é um fato confirmado por fonte.</div>'
                        + '<label class="inv-rotulo" for="inv-aresta-rotulo">Rótulo</label>'
                        + '<input id="inv-aresta-rotulo" class="inv-campo" maxlength="120" value="' + esc(aresta.rotulo || '') + '">'
                        + '<button type="button" class="inv-btn" style="margin-top:10px" data-inv-salvar-aresta>Salvar rótulo</button>'
                    : '<div class="inv-aviso">Remover tira a linha somente deste quadro. O dado de origem continua preservado e pode ser restaurado.</div>')
                + '<button type="button" class="inv-btn" style="margin-top:10px;border-color:#fecaca;color:#b91c1c" data-inv-remover-aresta>'
                + (aresta.manual ? 'Desfazer associação' : 'Remover vínculo do quadro') + '</button>'
                + '</div>';

            var salvarRotulo = drawerCorpo.querySelector('[data-inv-salvar-aresta]');
            if (salvarRotulo) {
                salvarRotulo.addEventListener('click', function () {
                    var campo = drawerCorpo.querySelector('#inv-aresta-rotulo');
                    aresta.rotulo = (campo && campo.value.trim()) || 'Vínculo manual';
                    desenhar();
                    agendarSalvar();
                    status('vínculo atualizado');
                });
            }
            drawerCorpo.querySelectorAll('[data-inv-vinculo-agrupado]').forEach(function (botao) {
                botao.addEventListener('click', function () {
                    abrirAresta(agrupadas[Number(botao.dataset.invVinculoAgrupado)]);
                }, { signal: sinal });
            });
            var remover = drawerCorpo.querySelector('[data-inv-remover-aresta]');
            if (remover) { remover.addEventListener('click', function () { removerAresta(aresta); }); }
        }

        function removerAresta(aresta) {
            empilharDesfazer();
            var restauravel = !aresta.manual;
            if (restauravel && st.arestasRemovidas.indexOf(aresta.id) === -1) {
                st.arestasRemovidas.push(aresta.id);
                st.arestasRemovidasDetalhes.push({
                    id: aresta.id,
                    rotulo: aresta.rotulo || 'Relação da fonte',
                    de: aresta.de,
                    para: aresta.para,
                    de_rotulo: st.porId[aresta.de] && st.porId[aresta.de].rotulo,
                    para_rotulo: st.porId[aresta.para] && st.porId[aresta.para].rotulo,
                    disponivel: true,
                });
            }
            st.arestas = st.arestas.filter(function (item) { return item.id !== aresta.id; });
            st.arestaSelecionada = null;
            indexar();
            desenhar();
            if (vazioEl) { vazioEl.hidden = st.nos.length > 0; }
            fecharPainel();
            atualizarRemovidos();
            agendarSalvar(true);
            status(restauravel
                ? 'vínculo removido do quadro · restaure em Itens removidos'
                : 'associação manual desfeita · Ctrl+Z para restaurar');
        }

        function fecharPainel() {
            inspetorToken++;
            inspetorNo = null;
            if (inspetorAbas) { inspetorAbas.hidden = true; }
            var devolverFoco = drawer && drawer.contains(document.activeElement);
            if (drawer) { drawer.hidden = true; }
            if (devolverFoco && focoRetorno && focoRetorno.isConnected) { focoRetorno.focus({ preventScroll: true }); }
            st.modoDrawer = null;
            st.arestaSelecionada = null;
            svg.querySelectorAll('.inv-aresta-grupo').forEach(function (grupo) {
                grupo.classList.remove('is-selecionada');
            });
            if (Object.keys(st.infos).length) {
                st.infos = {};
                salvarEstadoQuadroInformacoes();
            }
        }

        // ── Grade rótulo/valor: uma única primitiva para TODO o drawer ───────────────────
        // Antes cada bloco montava seu próprio par (resumo em grid de 42%, dossiê em flex
        // `space-between`, resultado de consulta em 2 colunas), e o valor alinhado à direita
        // fazia endereço, natureza jurídica e texto de movimentação quebrarem serrilhados.
        // `linhaDl` é a forma canônica; a terceira coluna é CONTEXTO do dado (desde quando,
        // validade, origem), nunca o dado.

        var RE_VALOR_NUMERICO = /^(R\$\s*)?[\d.,:/\s()+-]+$/;

        function ehValorNumerico(valor) {
            var texto = String(valor);

            return /\d/.test(texto) && RE_VALOR_NUMERICO.test(texto);
        }

        // Rede de segurança do lado do usuário: o grafo e a ficha já entregam pt-BR, mas o drawer
        // também exibe valor vindo de outros endpoints. Data ISO que ocupe o campo INTEIRO vira
        // d/m/Y; nunca se mexe dentro de texto corrido, onde número parecido com data não é data.
        function comDataBr(valor) {
            var texto = String(valor === null || valor === undefined ? '' : valor);
            var dia = texto.match(/^(\d{4})-(\d{2})-(\d{2})$/);

            if (dia) { return dia[3] + '/' + dia[2] + '/' + dia[1]; }

            var mes = texto.match(/^(\d{4})-(\d{2})$/);

            return mes ? mes[2] + '/' + mes[1] : texto;
        }

        function origemContatoQuod(no) {
            return no.estado === 'informacao' && no.meta && no.meta.quod ? 'Quod · ' + no.meta.quod : '';
        }

        /**
         * O que identifica o nó do OUTRO lado da aresta. Em telefone, e-mail e endereço o
         * `rotulo` é o TIPO ("Telefone") e o dado mora no `sub`: a linha "Contato telefônico →
         * Telefone" não dizia nada, o número é a informação.
         */
        function identificaVizinho(no) {
            // "Mãe → Mãe" não dizia nada: na pessoa relacionada o nome é o `rotulo`.
            if (ehPessoaRelacionada(no)) { return [no.rotulo, no.sub].filter(Boolean).join(' · ') || '-'; }
            if (no.estado === 'informacao') { return no.sub || no.rotulo || '-'; }

            return no.rotulo || no.sub || '-';
        }

        function linhaDl(rotulo, valor, contexto) {
            rotulo = comDataBr(rotulo);
            valor = comDataBr(valor);

            return '<div class="inv-linha"><span class="inv-linha-rotulo'
                + (ehValorNumerico(rotulo) ? ' is-num' : '') + '">' + esc(rotulo)
                + '</span><span class="inv-linha-valor' + (ehValorNumerico(valor) ? ' is-num' : '') + '">'
                + esc(valor)
                + (contexto ? '<span class="inv-dl-nota">' + esc(contexto) + '</span>' : '')
                + '</span></div>';
        }

        // A ficha remota e o `meta` do nó descrevem o MESMO cadastro com rótulos ligeiramente
        // diferentes. Sem esta normalização, "Porte"/"Porte da empresa" e "Início da
        // atividade"/"Início das atividades" apareciam duas vezes na mesma tela.
        var SINONIMOS_ROTULO = {
            porte: 'portedaempresa',
            iniciodaatividade: 'iniciodasatividades',
            situacao: 'situacaocadastral',
            nome: 'nomedapessoa',
        };

        function chaveRotulo(rotulo) {
            var base = String(rotulo || '')
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .toLowerCase()
                .replace(/[^a-z0-9]/g, '');

            return SINONIMOS_ROTULO[base] || base;
        }

        /**
         * @param {object} no
         * @param {Array<{label: string, valor: string}>} [fichaItens] itens da ficha pública,
         *        quando a leitura remota já respondeu. Preenchem o que o `meta` do nó não tem
         *        (CNAE, telefone, e-mail, endereço) em vez de virar um segundo bloco.
         */
        /**
         * O rótulo do nó SÓ quando ele é mesmo um nome.
         *
         * 🔴 Alvo aberto apenas com o documento nasce rotulado pelo PRÓPRIO documento
         * (`GrafoService::noPessoa` cai no `documentoFormatado` quando não há cadastro nem ficha),
         * e a ficha do card imprimia "Nome da pessoa · 714.963.590-38": uma linha que AFIRMA um
         * nome que ninguém informou, logo acima da linha "CPF" com o mesmo número. É o mesmo teste
         * que o formulário de guardar já fazia em `precisaNome` — aqui ele faltava.
         */
        function nomeDoNo(no) {
            var rotulo = String((no && no.rotulo) || '').trim();

            if (!rotulo
                || rotulo === String((no && no.sub) || '').trim()
                || rotulo === String((no && no.documento) || '').trim()) {
                return '';
            }

            return rotulo;
        }

        /** Pessoa citada sem CPF (filiação ou parente): nome no `rotulo`, grau no `sub`. */
        function ehPessoaRelacionada(no) {
            return !!no && no.estado === 'informacao' && no.tipo_informacao === 'pessoa_relacionada';
        }

        function linhasResumoDrawer(no, fichaItens) {
            var meta = no.meta || {};
            var linhas = [];
            var usadas = {};
            var rotulosUsados = {};

            function incluir(rotulo, valor, chave) {
                if (valor === null || valor === undefined || String(valor).trim() === '') { return; }
                if (rotulosUsados[chaveRotulo(rotulo)]) { return; }
                rotulosUsados[chaveRotulo(rotulo)] = true;
                linhas.push([rotulo, valor]);
                if (chave) { usadas[chave] = true; }
            }

            if (no.tipo_pessoa === 'PJ' && !no.bem) {
                incluir('CNPJ', no.sub || no.documento);
                incluir('Razão social', nomeDoNo(no));
                incluir('Nome fantasia', meta.nome_fantasia, 'nome_fantasia');
                incluir('Situação cadastral', meta.situacao_cadastral, 'situacao_cadastral');
                incluir('Início das atividades', meta.data_inicio_atividade, 'data_inicio_atividade');
                incluir('Porte da empresa', meta.porte, 'porte');
                incluir('Capital social', meta.capital_social, 'capital_social');
                incluir('Natureza jurídica', meta.natureza_juridica, 'natureza_juridica');
                incluir('Inscrição estadual', [meta.inscricao_estadual, meta.uf_inscricao_estadual]
                    .filter(Boolean).join(' · '), 'inscricao_estadual');
                usadas.cnae_principal = true;
                usadas.uf_inscricao_estadual = true;
                usadas.situacao_inscricao_estadual = true;
            } else if (ehPessoaRelacionada(no)) {
                incluir('Nome', no.rotulo);
                incluir('Parentesco', no.sub);
                incluir('Parente de', meta.parente_de, 'parente_de');
                incluir('CPF', 'Não informado pela fonte');
                incluir('Origem', meta.origem_parente, 'origem_parente');
            } else if (no.tipo_pessoa === 'PF') {
                incluir('Nome da pessoa', nomeDoNo(no));
                incluir('CPF', no.sub || no.documento || no.mascara);
                incluir('Qualificação', meta.qualificacao, 'qualificacao');
                incluir('Entrada na sociedade', meta.data_entrada, 'data_entrada');
                incluir('Nome na Receita', meta.nome_origem, 'nome_origem');
            }

            Object.keys(meta).forEach(function (chave) {
                if (!usadas[chave]) { incluir(rotuloMeta(chave), meta[chave], chave); }
            });

            if (ehNoImovel(no)) {
                var detalhesBem = no.bem.detalhes || {};
                incluir('Classe', no.bem.tipo_rotulo);
                incluir('Matrícula', detalhesBem.matricula);
                incluir('Cartório', detalhesBem.cartorio);
                incluir('CNS', detalhesBem.cns);
                incluir('Onde', [no.bem.municipio, no.bem.uf].filter(Boolean).join('/'));
                incluir('Data da pesquisa', detalhesBem.data_pesquisa
                    ? formatarDataImovel(detalhesBem.data_pesquisa) : null);
                incluir('Cobertura', detalhesBem.acervo_incompleto ? 'Acervo incompleto' : null);
                incluir('Situação', detalhesBem.indisponivel ? 'Cartório indisponível na busca' : null);
                incluir('Protocolo', detalhesBem.protocolo);
                incluir('Fonte', no.bem.fonte_rotulo || tituloFonteFallback(no.bem.fonte));
            } else if (ehNoVeiculo(no)) {
                var doVeiculo = no.bem.detalhes || {};
                // Contagem aqui, lista com explicação em `blocoRestricoesVeiculo` logo abaixo:
                // empilhar quatro frases jurídicas dentro de uma célula de tabela não se lê.
                var quantas = restricoesDoVeiculo(no);
                var restricoes = quantas > 0
                    ? quantas + (quantas === 1 ? ' restrição' : ' restrições')
                    : (veiculoConfirmado(no) ? 'Nenhuma no registro' : null);

                incluir('Classe', no.bem.tipo_rotulo);
                incluir('Placa', no.bem.placa || no.bem.identificador);
                incluir('Marca e modelo', doVeiculo.marca_modelo);
                incluir('Ano', [doVeiculo.ano_fabricacao, doVeiculo.ano_modelo].filter(Boolean).join('/')
                    || doVeiculo.ano);
                incluir('Cor', doVeiculo.cor);
                // Ficha técnica: não decide penhora (por isso fica fora do card), mas identifica o
                // veículo na diligência — caminhão e automóvel de mesma placa antiga se distinguem
                // aqui, e o dossiê já imprimia estes campos enquanto a ficha do canvas os perdia.
                incluir('Tipo de veículo', doVeiculo.tipo_veiculo);
                incluir('Espécie', doVeiculo.especie);
                incluir('Combustível', doVeiculo.combustivel);
                incluir('Origem do veículo', doVeiculo.origem_veiculo || doVeiculo.origem);
                incluir('Chassi', doVeiculo.chassi);
                incluir('RENAVAM', doVeiculo.renavam);
                incluir('Vínculo', no.bem.vinculo_rotulo);
                incluir('Proprietário atual', doVeiculo.proprietario_nome);
                incluir('CPF/CNPJ do proprietário', doVeiculo.proprietario_documento);
                // Proprietário e possuidor só divergem em alienação fiduciária, leasing e
                // consórcio — e é justamente aí que a penhora não presta. A fonte já só grava o
                // possuidor quando ele DIVERGE, então a linha aparecer é o próprio achado.
                incluir('Possuidor', doVeiculo.possuidor_nome);
                // ⚠️ Teto da posse atual, nunca data de compra: o CRV é reemitido em segunda via
                // e em mudança de município.
                incluir('Emissão do último CRV', doVeiculo.emissao_ultimo_crv
                    ? formatarDataImovel(doVeiculo.emissao_ultimo_crv) : null);
                incluir('Restrições', restricoes);
                incluir('Situação do veículo', doVeiculo.situacao_veiculo);
                incluir('Emplacado em', [no.bem.municipio, no.bem.uf].filter(Boolean).join('/'));
                incluir('Base atualizada em', doVeiculo.atualizado_em
                    ? formatarDataImovel(doVeiculo.atualizado_em) : null);
                incluir('Fonte', no.bem.fonte_rotulo || tituloFonteFallback(no.bem.fonte));
            } else if (no.bem) {
                incluir('Classe', no.bem.tipo_rotulo);
                incluir('Identificador', no.bem.identificador);
                incluir('Medida', no.bem.medida);
                incluir('Onde', [no.bem.municipio, no.bem.uf].filter(Boolean).join('/'));
                incluir('Fonte', no.bem.fonte_rotulo || tituloFonteFallback(no.bem.fonte));
            }

            (fichaItens || []).forEach(function (item) {
                incluir(item.label, item.valor);
            });

            return linhas.slice(0, 24);
        }

        function htmlResumoDrawer(no, fichaItens) {
            if (no.tipo_pessoa === 'PF' && no.documento && no.estado !== 'incompleto') {
                return '<div class="inv-pessoa-resumo">'
                    + linhaDl('CPF', no.sub || no.documento)
                    + (no.meta && no.meta.obito ? '<p class="inv-pessoa-obito">' + esc(no.meta.obito) + '</p>' : '')
                    + '<p class="inv-dica" role="status">Carregando a ficha das fontes já consultadas…</p></div>';
            }
            var linhas = linhasResumoDrawer(no, fichaItens);

            if (!linhas.length) { return ''; }

            return '<div class="inv-resumo">'
                + linhas.map(function (par) {
                    var valor = comDataBr(par[1]);

                    return '<div class="inv-resumo-item"><span>' + esc(par[0])
                        + '</span><strong' + (ehValorNumerico(valor) ? ' class="is-num"' : '') + '>'
                        + esc(valor) + '</strong></div>';
                }).join('')
                + '</div>'
                + (no.cpf_observacao ? '<p class="inv-resumo-fonte">' + esc(no.cpf_observacao) + '</p>' : '')
                + (no.renda_observacao ? '<p class="inv-resumo-fonte">' + esc(no.renda_observacao) + '</p>' : '');
        }

        /**
         * A ficha ocupa o mesmo drawer sobreposto usado pela busca. O nó continua visível ao fundo
         * e a geometria da rede não muda; em tela estreita, a própria CSS transforma a peça numa
         * folha inferior. O conteúdo continua transitório e nunca entra no POST /salvar.
         */
        /**
         * Abre ou fecha o grupo de consultas de um alvo.
         *
         * 🔴 **Não consulta e não cobra.** O endpoint só troca o estado do hub; os cards são
         * releitura do que a conta já pagou. Por isso o botão nunca pede confirmação de preço —
         * não há preço.
         *
         * Quem manda no conteúdo é o servidor: depois do toggle o quadro é RECARREGADO, em vez de
         * o navegador inventar os cards. Fonte, data e veredito congelados no cliente
         * envelheceriam calados, que é exatamente o que a regra de ouro proíbe.
         */
        /**
         * Abre ou recolhe uma pasta de folhas. Não consulta e não cobra: o servidor só troca a
         * intenção guardada e devolve a rede rederivada.
         */
        async function alternarGrupo(no) {
            var abrindo = !(no.grupo && no.grupo.aberto);
            var nome = (familiaDoGrupo(no).tipo || 'itens').toLowerCase();
            status(abrindo ? 'abrindo ' + nome + '…' : 'recolhendo ' + nome + '…');

            try {
                await postJson('/app/investigacao/' + st.id + '/informacoes/expandir', { no_id: no.id });
                await recarregar({ preservarView: true });

                // Abrir empurra os irmãos do dono para abrir espaço e o quadro reflui: sem
                // enquadrar a pasta, em quadro grande o botão parece não ter funcionado. Mesma
                // razão do hub de consultas.
                var atualizado = st.porId[no.id];
                if (abrindo && atualizado) { focarNo(atualizado); }

                status(abrindo ? nome + ' no quadro' : nome + ' recolhidos');
            } catch (e) {
                status(e.message || 'não deu para abrir o grupo');
            }
        }

        async function alternarConsultas(no) {
            var abrindo = !(no.consulta && no.consulta.aberta);
            status(abrindo ? 'abrindo as consultas deste alvo…' : 'recolhendo as consultas…');

            try {
                await postJson('/app/investigacao/' + st.id + '/consultas/expandir', { no_id: no.id });
                await recarregar({ preservarView: true });

                // Desde a versão 10 do layout os cards nascem embaixo do dono, não mais numa
                // coluna à direita de toda a rede — mas abrir o grupo ainda empurra os irmãos do
                // dono para abrir espaço, e o quadro reflui. Enquadrar o grupo é o que mantém a
                // ação visível: sem isso, em quadro grande, o botão parecia não ter funcionado.
                var atualizado = st.porId[no.id];
                if (abrindo && atualizado) { focarNo(atualizado); }

                status(abrindo ? 'consultas abertas no quadro' : 'consultas recolhidas');
            } catch (e) {
                status(e.message || 'não deu para abrir as consultas');
            }
        }

        /**
         * Dos bens que uma consulta trouxe, os que ESTE quadro ainda desenha.
         *
         * O usuário pode ter removido do quadro o bem que a consulta achou, e acender um id que
         * não existe não acende nada — nem serve de contagem.
         */
        function bensNoQuadro(ids) {
            return (ids || []).filter(function (id) { return !!st.porId[id]; });
        }

        /** Ficha do card de consulta: o que foi consultado, quando, e o caminho para o lote. */
        /**
         * O que a fonte respondeu — a prévia que dispensa abrir `/app/consulta/lote/{id}`.
         *
         * 🔴 **Nada é interpretado aqui.** Frase, pares rotulados e relações vêm prontos do
         * `ResultadoDetalhePresenter` (via `GrafoService::resumoDoBloco`), que é o MESMO que
         * desenha `/app/consultas`: o canvas não pode ter um segundo vocabulário para o mesmo
         * resultado. A lista é cortada no servidor; quando sobra coisa, a contagem diz quanto —
         * "3 de 17" é informação, "3" sozinho seria uma afirmação errada sobre o tamanho do achado.
         *
         * O botão "Abrir o resultado completo" continua onde estava: isto responde o de relance,
         * não substitui a trilha.
         */
        function blocoRespostaDaConsulta(dados) {
            var resumo = dados.resumo || {};
            var itens = resumo.itens || [];
            var listas = resumo.listas || [];

            if (!resumo.mensagem && !itens.length && !listas.length) { return ''; }

            var corpo = resumo.mensagem
                ? '<p class="inv-resposta-frase">' + esc(resumo.mensagem) + '</p>'
                : '';

            if (itens.length) {
                corpo += '<div class="inv-secao">' + itens.map(function (item) {
                    return linhaDl(item.label, item.valor, '');
                }).join('') + '</div>';
            }

            corpo += listas.map(function (lista) {
                var mostradas = (lista.linhas || []).length;
                var total = Number(lista.total || mostradas);

                return '<div class="inv-secao">'
                    + '<div class="inv-resposta-lista-titulo">' + esc(lista.titulo)
                    + '<span class="inv-dl-nota">'
                    + esc(total > mostradas ? mostradas + ' de ' + total : String(total))
                    + '</span></div>'
                    + (lista.linhas || []).map(function (linha) {
                        return '<p class="inv-resposta-linha">' + esc(linha) + '</p>';
                    }).join('')
                    + '</div>';
            }).join('');

            return grupoDetalhe('O que a consulta respondeu', null, corpo, true);
        }

        function blocoConsulta(no) {
            var dados = no.consulta || {};
            var linhas = linhaDl('Fonte', no.rotulo, dados.chave || '')
                + linhaDl('Situação', dados.situacao || 'Consultado',
                    dados.mudou_veredito ? 'mudou · antes era ' + dados.situacao_anterior : '')
                + linhaDl('Consultado em', dados.consultado_em || '-',
                    [dados.idade, dados.repeticoes > 1 ? dados.repeticoes + ' execuções desta fonte' : '']
                        .filter(Boolean).join(' · '));

            // 🔴 Documento assíncrono: pago, protocolado, e o PDF só existe horas depois. O que a
            // origem prometeu é dito aqui, com o mesmo relógio de expediente do card de
            // `/app/consultas` — espera cega faz o cliente pedir de novo e pagar um segundo
            // emolumento não estornável.
            if (dados.aguardando) {
                linhas += linhaDl('Previsão', dados.previsao || 'sem previsão da origem', dados.expediente || '')
                    + (dados.protocolo ? linhaDl('Protocolo', dados.protocolo, '') : '');
            }

            var produziu = bensNoQuadro(dados.produziu);
            var trouxe = produziu.length
                ? '<div class="inv-secao">' + produziu.map(function (id) {
                    var alvo = st.porId[id];

                    return linhaDl(alvo.rotulo || id, alvo.sub || '', '');
                }).join('') + '</div>'
                : '';

            // 🔴 **Reconsultar mora AQUI, no card da consulta já feita.** Antes ele só existia
            // dentro de "Execuções desta fonte", que só nasce a partir da SEGUNDA execução — uma
            // fonte consultada uma vez ficava sem nenhum caminho de repetição, e repetir exigia
            // voltar ao catálogo e reachar a linha no meio de 94. Ele não cobra: marca a fonte e
            // abre o painel do alvo, onde preço e confirmação já moram.
            var acoesDoCard = (dados.lote_id
                ? '<a class="inv-btn" href="/app/consulta/lote/' + encodeURIComponent(dados.lote_id)
                    + '" target="_blank" rel="noopener">Abrir o resultado completo</a>'
                : '')
                // O comprovante da execução MAIS RECENTE, que é a que este card mostra.
                + ((dados.execucoes || [])[0] && dados.execucoes[0].comprovante && dados.chave
                    ? '<a class="inv-btn" href="' + esc(urlComprovante(dados.execucoes[0], dados.chave))
                        + '" target="_blank" rel="noopener">Ver comprovante</a>'
                    : '')
                + (dados.chave && dados.alvo_id
                    ? '<button type="button" class="inv-btn"'
                        + ' data-inv-reconsultar="' + esc(dados.chave) + '"'
                        + ' data-inv-reconsultar-alvo="' + esc(dados.alvo_id) + '">Reconsultar</button>'
                    : '');

            return '<div class="inv-detalhes-grupo">'
                + grupoDetalhe('Consulta realizada', null, '<div class="inv-secao">' + linhas + '</div>'
                    + (acoesDoCard
                        ? '<div class="inv-secao inv-acoes-lado">' + acoesDoCard + '</div>'
                        : ''), true)
                // Vem ANTES de "o que trouxe para o quadro": a resposta da fonte é o motivo de a
                // consulta ter sido comprada; o que ela desenhou no canvas é consequência.
                + blocoRespostaDaConsulta(dados)
                + (trouxe ? grupoDetalhe('O que esta consulta trouxe', produziu.length, trouxe, true) : '')
                + historicoDaFonte(dados)
                + '</div>';
        }

        /**
         * O comprovante DAQUELA execução — não o da fonte, não o do lote.
         *
         * 🔴 Endereçado por `resultado_id`, que é o que separa a consulta de terça da de quinta.
         * `?preview=1` abre inline (modal no desktop, aba nativa no celular); sem ele o formato que
         * não tem visualizador cai em download, que é o comportamento correto do controller.
         */
        function urlComprovante(item, chave) {
            return '/app/consulta/resultado/' + encodeURIComponent(item.resultado_id)
                + '/comprovante/' + encodeURIComponent(chave) + '?preview=1';
        }

        /**
         * Os dois caminhos que cada execução deve ter: a VIEW do resultado e o COMPROVANTE.
         *
         * Sem eles a linha do histórico era só uma data: o usuário via que consultou quinze vezes e
         * não conseguia chegar a nenhuma das quinze. O comprovante só aparece quando existe de
         * verdade (arquivo local ou URL da origem) — botão que leva a 404 é pior que botão nenhum.
         */
        function atalhosDaExecucao(item, chave, alvoId) {
            var atalhos = '';

            if (item.lote_id) {
                atalhos += '<a class="inv-atalho" href="/app/consulta/lote/' + encodeURIComponent(item.lote_id)
                    + '" target="_blank" rel="noopener">Resultado</a>';
            }

            if (item.comprovante && item.resultado_id && chave) {
                atalhos += '<a class="inv-atalho" href="' + esc(urlComprovante(item, chave))
                    + '" target="_blank" rel="noopener">Comprovante</a>';
            }

            // 🔴 MARCAR NÃO É CONSULTAR. Repetir uma consulta exigia voltar ao catálogo e reachar a
            // fonte no meio de 94 linhas. Este botão leva ao painel do ALVO com a fonte já marcada
            // — e para no painel, onde o preço e a confirmação já existem. Ele nunca cobra.
            if (alvoId && chave) {
                atalhos += '<button type="button" class="inv-atalho is-acao"'
                    + ' data-inv-reconsultar="' + esc(chave) + '"'
                    + ' data-inv-reconsultar-alvo="' + esc(alvoId) + '">Reconsultar</button>';
            }

            return atalhos ? '<div class="inv-atalhos">' + atalhos + '</div>' : '';
        }

        /**
         * As execuções repetidas DESTA fonte — a resposta para "consultei quinze vezes, cadê?".
         *
         * 🔴 Repetição não vira card. Quinze consultas da mesma fonte no mesmo alvo continuam UM
         * card no quadro (a mais nova, que é a que vale) e viram quinze linhas aqui, cada uma com
         * o caminho para o próprio lote. Espalhar isso pela rede enterraria a sociedade, o
         * patrimônio e o resto do que o quadro existe para mostrar.
         */
        function historicoDaFonte(dados) {
            var execucoes = dados.execucoes || [];

            if (execucoes.length < 2) { return ''; }

            var linhas = execucoes.map(function (item, indice) {
                var quando = item.consultado_em || '-';
                var notas = [];
                if (indice === 0) { notas.push('a mais recente · é a que o card mostra'); }
                // A LINHA que virou o veredito. Num extrato de quinze datas iguais é a única que
                // interessa, e sem a marca ela se perde no meio das outras catorze.
                if (item.mudou_veredito) { notas.push('mudou · antes era ' + item.situacao_anterior); }
                if (item.idade) { notas.push(item.idade); }

                return '<div class="inv-execucao' + (item.mudou_veredito ? ' is-mudou' : '') + '">'
                    + linhaDl(quando, item.situacao || 'Consultado', notas.join(' · '))
                    + atalhosDaExecucao(item, dados.chave, dados.alvo_id)
                    + '</div>';
            }).join('');

            return grupoDetalhe('Execuções desta fonte', dados.repeticoes || execucoes.length,
                '<div class="inv-secao">' + linhas + '</div>'
                + (dados.repeticoes > execucoes.length
                    ? '<p class="inv-dica">As ' + (dados.repeticoes - execucoes.length)
                        + ' mais antigas ficam no histórico de consultas da conta.</p>'
                    : ''));
        }

        /**
         * Reconsultar a fonte DESTA linha, sem passar pelo catálogo.
         *
         * 🔴 **Marcar não é consultar, e este caminho não cobra.** Ele liga a fonte na seleção do
         * caso e abre o painel do alvo — as três fases (parâmetros, preço, confirmação) continuam
         * exatamente onde estavam. Um botão de linha que disparasse cobrança seria a pior forma de
         * gastar emolumento não estornável.
         *
         * ⚠️ O POST do catálogo SUBSTITUI a seleção inteira (`salvarCatalogo`). Mandar só esta
         * chave apagaria todas as outras fontes que a diligência já tinha ligado — por isso o GET
         * vem antes, e o que sobe é a união.
         */
        async function reconsultarDaLinha(alvoId, chave) {
            var alvo = alvoId ? st.porId[alvoId] : null;

            if (!alvo) {
                status('não achei o alvo desta consulta no quadro');
                return;
            }

            status('abrindo o painel do alvo com a fonte marcada…');

            try {
                var doAlvo = await getJson('/app/investigacao/' + st.id + '/catalogo?documento='
                    + encodeURIComponent(alvo.documento || ''));
                var escolhidas = doAlvo.escolhidas || [];
                var noCatalogo = (doAlvo.grupos || []).some(function (grupo) {
                    return (grupo.fontes || []).some(function (fonte) { return fonte.chave === chave; });
                });

                if (noCatalogo && escolhidas.indexOf(chave) === -1) {
                    await postJson('/app/investigacao/' + st.id + '/catalogo', {
                        chaves: escolhidas.concat([chave]),
                    });
                }

                abrirBusca(alvo);
                status(noCatalogo
                    ? 'fonte marcada no painel: o preço e a confirmação estão lá'
                    : 'painel aberto: esta fonte não está no catálogo deste documento');
            } catch (e) {
                status(e.message || 'não deu para abrir o painel do alvo');
            }
        }

        /**
         * Um listener só, no corpo do drawer: as fichas são repintadas por `innerHTML` a cada
         * abertura, e religar botão a botão a cada repintura é o caminho curto para vazar listener.
         */
        function ligarReconsultarDelegado() {
            ligarFichaEditavelDelegada();

            if (!drawerCorpo || drawerCorpo.dataset.invReconsultar) { return; }

            drawerCorpo.dataset.invReconsultar = '1';
            drawerCorpo.addEventListener('click', function (ev) {
                var botao = ev.target && ev.target.closest
                    ? ev.target.closest('[data-inv-reconsultar]')
                    : null;

                if (!botao) { return; }

                botao.disabled = true;
                reconsultarDaLinha(
                    botao.getAttribute('data-inv-reconsultar-alvo'),
                    botao.getAttribute('data-inv-reconsultar'),
                );
            });
        }

        /**
         * A ficha do GRUPO de consultas: tudo o que já foi consultado deste alvo, numa lista.
         *
         * 🔴 Este é o lugar onde a lista completa cabe. O quadro desenha no máximo
         * `MAX_CONSULTAS_POR_ALVO` cards, e mesmo esses só quando o usuário abre o grupo — a rede
         * é sobre quem é quem, não sobre o extrato do que foi comprado. Aqui a lista não tem teto,
         * rola, e cada fonte é uma linha só por mais vezes que tenha sido executada.
         */
        function blocoHubConsultas(no) {
            var dados = no.consulta || {};
            var fontes = dados.fontes || [];
            var aberta = !!dados.aberta;
            var bensDoGrupo = bensNoQuadro(dados.produziu);

            var linhas = fontes.map(function (fonte) {
                var contexto = [
                    fonte.consultado_em,
                    fonte.idade || '',
                    fonte.repeticoes > 1 ? fonte.repeticoes + ' execuções' : '',
                    fonte.aguardando ? 'documento a caminho' : '',
                    fonte.mudou_veredito ? 'mudou · antes era ' + fonte.situacao_anterior : '',
                ].filter(Boolean).join(' · ');

                return '<div class="inv-linha-fonte' + (fonte.aguardando ? ' is-aguardando' : '')
                    + (fonte.mudou_veredito ? ' is-mudou' : '')
                    + (fonte.velha && !fonte.aguardando ? ' is-velha' : '') + '">'
                    + '<span class="inv-linha-fonte-marca" style="background-color: '
                    + esc(fonte.situacao_cor || '#475569') + '"></span>'
                    + '<div class="inv-execucao">'
                    + linhaDl(fonte.titulo, fonte.situacao || 'Consultado', contexto)
                    // O que a fonte respondeu, na mesma linha da lista: esta ficha é onde o alvo é
                    // lido inteiro, e sem isso conferir doze consultas custava abrir doze lotes.
                    + (fonte.resumo_linha
                        ? '<p class="inv-resposta-linha">' + esc(fonte.resumo_linha) + '</p>'
                        : '')
                    + atalhosDaExecucao(fonte, fonte.chave, fonte.alvo_id || dados.alvo_id)
                    + '</div>'
                    + '</div>';
            }).join('');

            return '<div class="inv-detalhes-grupo">'
                + (bensDoGrupo.length
                    ? grupoDetalhe('O que estas consultas trouxeram', bensDoGrupo.length,
                        '<div class="inv-secao">' + bensDoGrupo.map(function (id) {
                            var bem = st.porId[id];

                            return linhaDl(bem.rotulo || id, bem.sub || '', '');
                        }).join('') + '</div>', true)
                    : '')
                + grupoDetalhe('Fontes já consultadas', fontes.length,
                    '<div class="inv-secao">' + (linhas || '<p class="inv-dica">Nada consultado ainda.</p>') + '</div>'
                    + '<div class="inv-secao"><button type="button" class="inv-btn" data-inv-mostrar-consultas>'
                    + (aberta ? 'Recolher os cards do quadro' : 'Mostrar os cards no quadro')
                    + '</button>'
                    + '<p class="inv-dica">' + (aberta
                        ? 'Os cards estão desenhados à direita da rede.'
                        : 'A rede continua limpa: abrir desenha um card por FONTE, nunca um por execução.')
                    + '</p></div>', true)
                // 🔴 O total é RATEIO quando o lote cobriu mais de um participante, e a ficha diz
                // isso com todas as letras. Não existe custo por fonte nem por resultado no banco:
                // fingir precisão sobre dinheiro é pior do que declarar a aproximação.
                + (dados.gasto
                    ? grupoDetalhe('Gasto neste alvo', null,
                        '<div class="inv-secao">'
                        + linhaDl('Total', dados.gasto.rotulo + (dados.gasto.rateado ? ' aprox.' : ''),
                            dados.gasto.lotes + (dados.gasto.lotes === 1 ? ' consulta paga' : ' consultas pagas'))
                        + '</div>'
                        + '<p class="inv-dica">' + (dados.gasto.rateado
                            ? 'Aproximado: a cobrança é por LOTE, e algum destes lotes cobriu mais de um '
                                + 'participante. O valor do lote é dividido pelo número de participantes, '
                                + 'não existe custo por fonte no sistema.'
                            : 'Valor cobrado, já descontado o que foi estornado.')
                        + ' Cobre também as consultas deste alvo que o quadro pendurou no imóvel.</p>', true)
                    : '')
                + (dados.aguardando > 0
                    ? grupoDetalhe('Esperando a origem', dados.aguardando,
                        '<p class="inv-dica">Há documento pago em fila. O resultado entra sozinho '
                        + 'quando o cartório responder.</p>', true)
                    : '')
                + '</div>';
        }

        /**
         * A ficha da pasta: a lista INTEIRA, sem teto, e o botão que decide se ela vira cards.
         *
         * Sem teto de propósito. O card mostra três; a pergunta "quais são todos os telefones deste
         * CPF?" tem de ter uma resposta em algum lugar da tela, e esse lugar é aqui — não uma
         * segunda ida a `/app/consultas`.
         */
        function blocoGrupo(no) {
            var dados = no.grupo || {};
            var itens = dados.itens || [];
            var familia = familiaDoGrupo(no);

            var linhas = itens.map(function (item) {
                // O valor da direita é o que IDENTIFICA (o CPF do parente, o cartório da
                // matrícula); a relação publicada desce para a nota, porque ela se repete em
                // quase toda linha e viraria uma coluna de "Telefone associado".
                return '<div data-inv-grupo-item="' + esc(item.id) + '" tabindex="-1">'
                    + linhaDl(item.rotulo || '-', item.sub || '', item.relacao || '')
                    + atalhoTitularidade(item, item.rotulo) + '</div>';
            }).join('');

            return '<div class="inv-detalhes-grupo">'
                + grupoDetalhe(familia.tipo, itens.length,
                    '<div class="inv-secao">' + (linhas || '<p class="inv-dica">Nada por aqui.</p>') + '</div>'
                    + '<div class="inv-secao"><button type="button" class="inv-btn" data-inv-mostrar-grupo>'
                    + (dados.aberto ? 'Recolher os cards do quadro' : 'Mostrar os cards no quadro')
                    + '</button>'
                    + '<p class="inv-dica">' + (dados.aberto
                        ? 'Cada item está desenhado como card próprio, pendurado nesta pasta.'
                        : 'A rede fica limpa enquanto estiver recolhida. Abra quando precisar ligar '
                            + 'um destes itens a outro ponto do quadro.')
                    + '</p></div>', true)
                // 🔴 O que NUNCA entra na pasta, dito na própria pasta. Sem esta frase, quem vê
                // "Telefones · 10" pode concluir que todo telefone do alvo está ali dentro — e o
                // que ficou de fora é justamente o que interessa: o valor que tem dois donos.
                + '<div class="inv-secao"><p class="inv-dica">Um valor ligado a <strong>duas ou mais</strong> '
                + 'pessoas nunca entra na pasta: ele continua desenhado solto no quadro, com as duas linhas '
                + 'à vista. É essa coincidência que a tela existe para mostrar.</p></div>'
                + '</div>';
        }

        function abrirDrawerGrupo(no) {
            if (!drawer || !drawerCorpo) { return; }

            Object.keys(st.infos).forEach(desmontarQuadroInformacoes);
            st.infos = {};
            st.modoDrawer = 'informacoes';
            st.infos[no.id] = { drawer: true };
            drawer.hidden = false;
            // O kicker não pode repetir o título: `no.rotulo` já é "Telefones". Ele diz a NATUREZA
            // do card — o mesmo papel que "Consultas realizadas" faz no hub de consultas.
            identificarDrawer(no, 'Grupo de ' + familiaDoGrupo(no).tipo.toLowerCase());
            drawerCorpo.innerHTML = blocoGrupo(no);
            drawerCorpo.scrollTop = 0;

            var botao = drawerCorpo.querySelector('[data-inv-mostrar-grupo]');
            if (botao) {
                botao.addEventListener('click', function () {
                    botao.disabled = true;
                    alternarGrupo(no);
                });
            }
        }

        function atalhoTitularidade(no, numero) {
            if (!no.titularidade_url) { return ''; }

            return '<div class="inv-secao"><a class="inv-btn" style="min-height:44px" data-link href="'
                + esc(no.titularidade_url) + '" aria-label="Buscar titularidade de '
                + esc(numero || no.sub || no.rotulo || 'telefone')
                + '">Buscar titularidade</a></div>';
        }

        /** O drawer do grupo: ficha de leitura, e o botão que decide se a rede ganha cards. */
        function abrirDrawerHubConsultas(no) {
            if (!drawer || !drawerCorpo) { return; }

            Object.keys(st.infos).forEach(desmontarQuadroInformacoes);
            st.infos = {};
            st.modoDrawer = 'informacoes';
            st.infos[no.id] = { drawer: true };
            drawer.hidden = false;
            identificarDrawer(no, 'Consultas realizadas');
            drawerCorpo.innerHTML = blocoHubConsultas(no);
            drawerCorpo.scrollTop = 0;
            ligarReconsultarDelegado();

            var botao = drawerCorpo.querySelector('[data-inv-mostrar-consultas]');
            if (botao) {
                botao.addEventListener('click', function () {
                    botao.disabled = true;
                    alternarConsultas(no);
                });
            }
        }

        function abrirQuadroInformacoes(no, opcoes) {
            opcoes = opcoes || {};

            // 🔴 O grupo TEM ficha. Ele era o único card do quadro cujo clique não abria nada:
            // disparava o toggle e o usuário via "nada acontecer", porque os cards nasciam numa
            // coluna à direita de toda a rede — fora da tela em quadro grande. Hoje eles nascem
            // embaixo do dono, mas a ficha ficou: o clique é leitura como o de qualquer outro
            // card (a lista inteira, sem teto), e desenhar no quadro é um botão explícito lá
            // dentro.
            if (no.estado === 'consulta' && no.consulta && no.consulta.hub) {
                abrirDrawerHubConsultas(no);
                return;
            }

            // Mesma decisão para a pasta de folhas, e pelo mesmo motivo: clicar numa pasta é LER o
            // que ela guarda. Explodir 18 matrículas no quadro é gesto caro de desfazer, e não pode
            // sair de um clique feito para conferir um telefone.
            if (ehNoGrupo(no)) {
                abrirDrawerGrupo(no);
                return;
            }

            Object.keys(st.infos).forEach(desmontarQuadroInformacoes);
            st.infos = {};

            var html = '';

            if (no.estado === 'consulta') {
                html += blocoConsulta(no);
            }

            if (no.estado === 'incompleto') {
                // 🔴 São dois "incompletos" diferentes e a oferta não pode ser a mesma. O nó
                // mascarado TEM seis dígitos publicados pela Receita e o caminho é conferi-los;
                // a raiz que nasceu só com o nome não tem dígito nenhum, e o caminho é descobrir
                // o documento do zero. Uma tela só para os dois pediria "informe o CPF inteiro"
                // a quem abriu a diligência justamente por não saber o CPF.
                html += no.so_nome ? blocoDescobrirAlvo(no) : blocoIdentificar(no);
            }

            if (no.identificacao) {
                html += blocoIdentidadeConfirmada(no);
            }

            if (no.ponto_de_partida) {
                html += '<div class="inv-secao"><div class="inv-aviso"><strong>Ponto de partida.</strong> '
                    + esc(no.ponto_de_partida.explicacao || '') + '</div></div>';
            }

            if (no.estado === 'manual') {
                html += blocoManual(no);
            }

            if (no.estado === 'informacao' && no.tipo_informacao === 'localizacao') {
                html += blocoPreviaLocalizacao(no);
            }

            html += blocoMesmaPessoa(no);

            // 🔴 ACIMA da tabela, e de propósito: a primeira linha dela é "Nome da pessoa", e num
            // alvo aberto só com o CPF esse é justamente o dado que falta. Oferecer a descoberta
            // depois da ficha seria responder a pergunta abaixo do lugar onde ela é feita.
            if (podeDescobrirNome(no)) {
                html += '<div class="inv-secao">' + blocoDescobrirNome(no, 'ficha', true) + '</div>';
            }

            // A tabela de identidade é repintada quando a ficha pública responde: os campos que
            // faltam no `meta` do nó entram AQUI, em vez de abrirem um segundo bloco
            // "Informações cadastrais" repetindo razão social, situação, porte e capital.
            html += '<div data-inv-identidade>' + htmlResumoDrawer(no) + '</div>';
            html += atalhoTitularidade(no);

            // Antes de "Informações avançadas": restrição decide se o bem presta, e é a primeira
            // pergunta de quem abriu a ficha do carro.
            html += blocoRestricoesVeiculo(no);

            // Zona/domínio do imóvel. Fica ANTES do avançado porque não é detalhe: é o que decide
            // se a matrícula que o ONR achou é um apartamento ou uma fazenda — e o registro de
            // imóveis não publica isso. Quem leu a matrícula grava aqui, sem sair do quadro.
            html += blocoClassificacaoImovel(no);

            html += '<section class="inv-avancado"><h2 class="inv-avancado-titulo">Informações avançadas</h2>';

            var vizinhos = (st.arestasPorNo[no.id] || []).map(function (a) {
                var outro = st.porId[a.de === no.id ? a.para : a.de];

                return outro ? { aresta: a, no: outro } : null;
            }).filter(Boolean);

            // Telefone, e-mail e endereço do próprio nó já são LINHAS da tabela acima. Como
            // aresta eles só informam alguma coisa quando o mesmo ponto toca outro nó — aí
            // deixam de ser atributo e viram pista. Listar os exclusivos era repetir a ficha.
            var relacoesQuadro = vizinhos.filter(function (vizinho) {
                if (vizinho.no.estado !== 'informacao') { return true; }

                return (st.arestasPorNo[vizinho.no.id] || []).length > 1;
            });

            var ligacoes = relacoesQuadro.map(function (vizinho) {
                var a = vizinho.aresta;
                var contexto = [];

                if (a.desde) { contexto.push('desde ' + a.desde); }
                if (String(a.confianca || '').toUpperCase() === 'INDICIO') { contexto.push('indício'); }

                if (vizinho.no.estado === 'informacao') {
                    var outrosNos = (st.arestasPorNo[vizinho.no.id] || []).length - 1;
                    contexto.push('compartilhado com ' + outrosNos
                        + (outrosNos === 1 ? ' outro nó' : ' outros nós'));
                }

                return linhaDl(a.rotulo || 'Relação', identificaVizinho(vizinho.no), contexto.join(' · '));
            }).join('');

            // A ficha do cadastro vem ANTES das relações: é o próprio nó, e as relações são o
            // entorno. Preenchida por `pintarFichaEditavel` quando o dossiê responde.
            if (no.documento) {
                html += '<div class="inv-detalhes-grupo" data-inv-ficha-slot hidden></div>';
            }

            if (ligacoes && no.tipo_pessoa !== 'PF') {
                var contatosOcultos = vizinhos.length - relacoesQuadro.length;
                html += '<div class="inv-detalhes-grupo">'
                    + grupoDetalhe('Relações no quadro', relacoesQuadro.length,
                        '<div class="inv-secao">' + ligacoes + '</div>'
                        + (contatosOcultos
                            ? '<p class="inv-dica">Telefone, e-mail e endereço que só este nó publica ficam na ficha acima.</p>'
                            : ''))
                    + '</div>';
            }

            if (no.documento) {
                html += '<div data-informacoes-remotas>'
                    + esqueletoCarregando(3, 'carregando correlações, certidões e histórico…', 'grupo')
                    + '</div>';
            }

            html += blocoOfertasDoBem(no);

            html += '<div class="inv-detalhes-grupo">'
                + grupoDetalhe('Anotação do caso', null,
                    '<textarea data-inv-nota rows="3" maxlength="2000" placeholder="O que você concluiu sobre este nó"'
                    + ' class="inv-campo">' + esc(no.nota || '') + '</textarea>', !!no.nota)
                + '</div>';

            html += '<div class="inv-secao">'
                + (no.estado === 'manual'
                    ? '<button type="button" class="inv-btn" data-inv-excluir-manual>Apagar este elemento</button>'
                    : '<button type="button" class="inv-btn" data-inv-remover>Remover do quadro</button>')
                + '</div></section>';

            if (!drawer || !drawerCorpo) { return; }

            st.modoDrawer = 'informacoes';
            st.infos[no.id] = { drawer: true };
            drawer.hidden = false;
            identificarDrawer(no);
            drawerCorpo.innerHTML = html;
            drawerCorpo.scrollTop = 0;
            prepararInspetor(no);
            ligarReconsultarDelegado();

            var quadro = drawerCorpo;

            var nota = quadro.querySelector('[data-inv-nota]');
            if (nota) {
                nota.addEventListener('input', function () {
                    no.nota = nota.value;
                    agendarSalvar();
                }, { signal: sinal });
                nota.addEventListener('blur', function () { redesenharNo(no); }, { signal: sinal });
            }

            var remover = quadro.querySelector('[data-inv-remover]');
            if (remover) { remover.addEventListener('click', function () { removerNo(no); }); }

            ligarRecursosAcao(quadro);
            ligarManual(no, quadro);
            ligarIdentificar(no, quadro);
            ligarDescobrirNome(no, quadro, function () {
                // A tabela repinta com o nome recém-descoberto: a linha "Nome da pessoa" existe
                // agora, e é o que o usuário veio buscar.
                var alvoIdentidade = quadro.querySelector('[data-inv-identidade]');
                if (alvoIdentidade) { alvoIdentidade.innerHTML = htmlResumoDrawer(no); }
            });
            if (no.so_nome) { ligarDescobrirAlvo(no); }
            ligarDesfazerIdentidade(no, quadro);
            ligarPreviaLocalizacao(no, quadro);
            ligarOfertasInline(no, quadro);

            if (no.documento) { carregarInformacoes(no, quadro); }
        }

        function desmontarQuadroInformacoes(noId) {
            var seletor = CSS.escape(noId);
            var quadro = camadaNos.querySelector('[data-info-no="' + seletor + '"]');
            if (quadro) { quadro.remove(); }
            var vinculo = svg.querySelector('[data-info-vinculo="' + seletor + '"]');
            if (vinculo) { vinculo.remove(); }
        }

        function fecharQuadroInformacoes(noId) {
            desmontarQuadroInformacoes(noId);
            delete st.infos[noId];
            salvarEstadoQuadroInformacoes();
            if (st.modoDrawer === 'informacoes') {
                st.modoDrawer = null;
                if (drawer) { drawer.hidden = true; }
            }
        }

        function posicaoInicialQuadroInformacoes(no) {
            var area = canvas.getBoundingClientRect();
            var esquerdaVisivel = -st.view.x / st.view.z;
            var direitaVisivel = esquerdaVisivel + area.width / st.view.z;
            var largura = 380;
            var x = (no.x || 0) + (LARGURA_NO - largura) / 2;

            return {
                x: Math.max(esquerdaVisivel + 20, Math.min(x, direitaVisivel - largura - 20)),
                // Nasce abaixo do nó; depois disso a posição pertence ao usuário até ele fechar.
                y: (no.y || 0) + alturaDe(no) + 28,
            };
        }

        function reposicionarQuadroInformacoes(no) {
            var info = st.infos[no.id];
            var quadro = camadaNos.querySelector('[data-info-no="' + CSS.escape(no.id) + '"]');
            if (!quadro || !info || info.movido) { return; }
            var posicao = posicaoInicialQuadroInformacoes(no);
            info.posicao = posicao;
            quadro.style.transform = 'translate(' + posicao.x + 'px,' + posicao.y + 'px)';
            atualizarVinculoInformacoes(no.id);
            salvarEstadoQuadroInformacoes();
        }

        function ligarArrasteQuadroInformacoes(topo, quadro) {
            topo.addEventListener('pointerdown', function (ev) {
                if (ev.button !== 0 || ev.target.closest('.inv-info-fechar')) { return; }

                var noId = quadro.getAttribute('data-info-no');
                var info = st.infos[noId];
                if (!info || !info.posicao) { return; }

                ev.preventDefault();
                ev.stopPropagation();
                var inicio = {
                    x: ev.clientX,
                    y: ev.clientY,
                    qx: info.posicao.x,
                    qy: info.posicao.y,
                    id: ev.pointerId,
                };
                var destravarSelecao = travarSelecaoDeTexto();
                topo.setPointerCapture(ev.pointerId);
                quadro.classList.add('is-arrastando');

                function mover(evMove) {
                    if (evMove.pointerId !== inicio.id) { return; }
                    info.posicao = {
                        x: inicio.qx + (evMove.clientX - inicio.x) / st.view.z,
                        y: inicio.qy + (evMove.clientY - inicio.y) / st.view.z,
                    };
                    info.movido = true;
                    quadro.style.transform = 'translate(' + info.posicao.x + 'px,' + info.posicao.y + 'px)';
                    atualizarVinculoInformacoes(noId);
                }

                function soltar(evUp) {
                    if (evUp.pointerId !== inicio.id) { return; }
                    destravarSelecao();
                    quadro.classList.remove('is-arrastando');
                    topo.removeEventListener('pointermove', mover);
                    topo.removeEventListener('pointerup', soltar);
                    topo.removeEventListener('pointercancel', soltar);
                    salvarEstadoQuadroInformacoes();
                }

                topo.addEventListener('pointermove', mover);
                topo.addEventListener('pointerup', soltar);
                topo.addEventListener('pointercancel', soltar);
            });
        }

        function atualizarVinculoInformacoes(noId) {
            var ns = 'http://www.w3.org/2000/svg';
            var ids = noId ? [noId] : Object.keys(st.infos);

            ids.forEach(function (id) {
                var seletor = CSS.escape(id);
                var info = st.infos[id];
                var no = st.porId[id];
                var quadro = camadaNos.querySelector('[data-info-no="' + seletor + '"]');
                var caminho = svg.querySelector('[data-info-vinculo="' + seletor + '"]');

                if (!no || !quadro || !info || !info.posicao) {
                    if (caminho) { caminho.remove(); }
                    return;
                }

                if (!caminho) {
                    caminho = document.createElementNS(ns, 'path');
                    caminho.setAttribute('class', 'inv-info-vinculo');
                    caminho.setAttribute('data-info-vinculo', id);
                    svg.appendChild(caminho);
                }

                var noCentro = {
                    x: (no.x || 0) + larguraNaLeitura(no) / 2,
                    y: (no.y || 0) + alturaDe(no) / 2,
                };
                var quadroCentro = {
                    x: info.posicao.x + quadro.offsetWidth / 2,
                    y: info.posicao.y + quadro.offsetHeight / 2,
                };
                var origem = pontoBordaRetangulo(
                    noCentro, larguraNaLeitura(no) / 2, alturaDe(no) / 2, quadroCentro
                );
                var destino = pontoBordaRetangulo(
                    quadroCentro, quadro.offsetWidth / 2, quadro.offsetHeight / 2, noCentro
                );

                caminho.setAttribute('d', 'M ' + origem.x + ' ' + origem.y + ' L '
                    + destino.x + ' ' + destino.y);
            });
        }

        function pontoBordaRetangulo(centro, meiaLargura, meiaAltura, alvo) {
            var dx = alvo.x - centro.x;
            var dy = alvo.y - centro.y;
            var escala = 1 / Math.max(
                Math.abs(dx) / Math.max(meiaLargura, 1),
                Math.abs(dy) / Math.max(meiaAltura, 1),
                0.0001
            );

            return { x: centro.x + dx * escala, y: centro.y + dy * escala };
        }

        function abrirBuscaPrincipal(no) {
            abrirBusca(no);
        }

        function abrirBusca(no) {
            if (!drawer || !drawerCorpo) { return; }
            selecionar(no.id);
            if (drawer.hidden || inspetorNo !== no.id || !drawerCorpo.querySelector('[data-inv-painel="passos"]')) {
                abrirQuadroInformacoes(no);
            }
            trocarAbaInspetor('passos', true);
        }

        // ── Raiz sem documento: descobrir quem é ─────────────────────────────

        /**
         * Painel da raiz que nasceu só com o nome.
         *
         * Pessoa e empresa não compartilham nada aqui: a pessoa se resolve no bot (pago, devolve
         * homônimos com CPF e nascimento) e a empresa na base local da Receita (grátis, devolve
         * CNPJ inteiro). Por isso o texto, o preço e o aviso mudam com o tipo — e o tipo veio
         * declarado na abertura, não é adivinhado aqui.
         */
        function blocoDescobrirAlvo(no) {
            if (no.semente) { return blocoDescobrirDonoDaSemente(no); }

            var pj = no.tipo_pessoa === 'PJ';
            var preco = pj
                ? precoPlanoHtml({ preco: 0, preco_cheio: 0 })
                : precoPlanoHtml(st.buscaCpf || {});
            var indisponivel = !pj && !(st.buscaCpf || {}).disponivel;

            return '<div class="inv-secao">'
                + '<div class="inv-aviso"><strong>Esta diligência começou só com o nome.</strong> '
                + 'Nada foi consultado e ninguém foi cadastrado ainda: o quadro monta a rede depois '
                + 'que o ' + (pj ? 'CNPJ' : 'CPF') + ' for descoberto.</div>'
                + '<div class="inv-acao">'
                + '<div class="inv-acao-titulo">' + (pj ? 'Procurar o CNPJ' : 'Procurar o CPF') + '</div>'
                + '<p class="inv-acao-explica">'
                + (pj
                    ? 'Procura a razão social na base de sócios da Receita Federal, aqui mesmo. '
                        + '⚠️ Ela lista apenas empresas que participam do quadro societário de outras: '
                        + 'empresa que não é sócia de ninguém não aparece, e isso não significa que não exista.'
                    : 'Pesquisa o nome completo e devolve cada pessoa encontrada com CPF, nascimento e sexo. '
                        + 'Achando uma só, ela vira o alvo na hora; havendo homônimos, quem escolhe é você.')
                + '</p>'
                + '<button type="button" class="inv-btn inv-btn-primario" data-inv-descobrir-alvo'
                + (indisponivel ? ' disabled' : '') + '>'
                + (pj ? 'Procurar na Receita' : 'Procurar CPF') + ' · ' + preco + '</button>'
                + (indisponivel ? '<p class="inv-dica">Busca temporariamente indisponível.</p>' : '')
                + '<div data-inv-descobrir-alvo-resultado></div>'
                + '</div>'
                + '</div>';
        }

        /**
         * A raiz que nasceu de um telefone, uma placa ou um e-mail: o passo é descobrir DE QUEM é.
         *
         * Irmã do painel só-nome, com o mesmo resultado (candidatos → escolha → quadro remontado),
         * mas outra rota (`/alvo/resolver`) e outra força de indício — por isso o texto muda.
         */
        function blocoDescobrirDonoDaSemente(no) {
            var sem = st.semente || {};
            var tipo = (no.semente && no.semente.tipo) || sem.tipo;
            var nomeDado = { placa: 'esta placa', telefone: 'este telefone', email: 'este e-mail' }[tipo] || 'este dado';
            var quem = tipo === 'telefone' ? 'o titular' : 'o dono';
            var explica = {
                placa: 'Consulta o registro do veículo e devolve proprietário e possuidor. Um dono só, pessoa física, '
                    + 'vira o alvo na hora; empresa (locadora, frota, financeira) ou dois nomes diferentes voltam '
                    + 'para você escolher.',
                telefone: 'Consulta a base agregada e devolve o titular da linha e o endereço cadastrado. A origem não '
                    + 'diz desde quando a linha é dele: número portado ou reaproveitado aponta o titular antigo.',
                email: 'Devolve os cadastros que a base liga a este endereço. ⚠️ Indício fraco: nenhum nome vira alvo '
                    + 'sozinho, você escolhe e confere.',
            }[tipo] || '';
            var indisponivel = !sem.disponivel;

            return '<div class="inv-secao">'
                + '<div class="inv-aviso"><strong>Esta investigação começou por ' + esc(nomeDado) + '.</strong> '
                + 'O quadro monta a rede depois que ' + quem + ' for descoberto.</div>'
                + '<div class="inv-acao">'
                + '<div class="inv-acao-titulo">Descobrir ' + quem + '</div>'
                + '<p class="inv-acao-explica">' + esc(explica) + '</p>'
                + '<button type="button" class="inv-btn inv-btn-primario" data-inv-descobrir-alvo'
                + (indisponivel ? ' disabled' : '') + '>Descobrir ' + quem + ' · ' + precoPlanoHtml(sem) + '</button>'
                + (indisponivel ? '<p class="inv-dica">Busca temporariamente indisponível.</p>' : '')
                + '<div data-inv-descobrir-alvo-resultado></div>'
                + '</div>'
                + '</div>';
        }

        /**
         * Liga o painel acima: procurar, listar e escolher.
         *
         * A escolha é UM sentido só. Depois de definida, a investigação passa a ser uma diligência
         * comum e o quadro é remontado do zero a partir do documento — por isso o recarregamento
         * completo em vez de um remendo no nó.
         *
         * 🔴 Candidato ÚNICO nem chega a virar lista: o servidor promove e a resposta já vem com
         * `definido`. A lista só existe quando há homônimo, que é quando a pergunta tem conteúdo.
         */
        function ligarDescobrirAlvo(no) {
            var botaoBusca = drawerCorpo.querySelector('[data-inv-descobrir-alvo]');
            var saida = drawerCorpo.querySelector('[data-inv-descobrir-alvo-resultado]');

            if (!botaoBusca || !saida) { return; }

            var chave = null;

            async function definir(documento, nome, nascimento) {
                saida.innerHTML = '<p class="inv-dica">Definindo o alvo…</p>';

                try {
                    await postJson('/app/investigacao/' + st.id + '/alvo/definir', {
                        documento: documento,
                        nome: nome || null,
                        nascimento: nascimento || null,
                    });
                    // O quadro inteiro muda de natureza: a raiz provisória some e a rede passa a
                    // ser derivada do documento. Remontar é mais honesto que remendar.
                    window.location.reload();
                } catch (e) {
                    saida.innerHTML = '<p class="inv-erro">' + esc(e.message) + '</p>';
                }
            }

            saida.addEventListener('click', function (ev) {
                var escolha = ev.target.closest('[data-inv-alvo-escolher]');
                if (!escolha) { return; }

                definir(
                    escolha.getAttribute('data-inv-alvo-escolher'),
                    escolha.getAttribute('data-inv-alvo-nome'),
                    escolha.getAttribute('data-inv-alvo-nascimento')
                );
            });

            botaoBusca.addEventListener('click', async function () {
                if (!chave) {
                    chave = (window.crypto && window.crypto.randomUUID)
                        ? window.crypto.randomUUID()
                        : String(Date.now()) + Math.random().toString(16).slice(2, 12);
                }

                var rotulo = botaoBusca.textContent;
                botaoBusca.disabled = true;
                botaoBusca.textContent = 'Procurando…';
                saida.innerHTML = '';

                try {
                    var dados = await postJson('/app/investigacao/' + st.id
                        + (no.semente ? '/alvo/resolver' : '/alvo/buscar'), {
                        idempotency_key: chave,
                        preco_confirmado: (no.semente ? st.semente : st.buscaCpf)?.preco,
                    });
                    if (dados.oferta) Object.assign(no.semente ? st.semente : st.buscaCpf, dados.oferta);

                    // Resultado único: o servidor já promoveu o alvo, e o quadro inteiro muda de
                    // natureza. Remontar é mais honesto que remendar — mesma razão do `definir`.
                    if (dados.definido) {
                        saida.innerHTML = '<p class="inv-dica">Alvo definido: '
                            + esc(dados.definido.documento_formatado) + '. Recarregando o quadro…</p>';
                        window.location.reload();
                        return;
                    }

                    var candidatos = dados.candidatos || [];

                    if (!candidatos.length) {
                        // ⚠️ Base fora do ar NÃO é "nada consta": a origem nem chegou a ser lida.
                        saida.innerHTML = '<p class="inv-dica">'
                            + (dados.status === 'base_indisponivel'
                                ? 'A base da Receita está indisponível agora, ninguém foi procurado. '
                                    + 'Tente de novo mais tarde ou informe o documento direto.'
                                : (no.semente ? 'A origem não encontrou dono para este dado.' : 'Nada encontrado para este nome.')
                                    + (dados.aviso ? ' ' + esc(dados.aviso) : '')
                                    + ' Você ainda pode informar o documento direto.')
                            + '</p>';
                        return;
                    }

                    var ctx = dados.contexto || {};
                    var ctxLinhas = [
                        [ctx.marca_modelo, ctx.ano_modelo, ctx.cor].filter(Boolean).join(' · '),
                        [ctx.logradouro, ctx.numero, ctx.bairro].filter(Boolean).join(', '),
                        [ctx.municipio, ctx.uf].filter(Boolean).join('/'),
                    ].filter(Boolean);

                    saida.innerHTML = (ctxLinhas.length
                            ? '<p class="inv-dica">' + ctxLinhas.map(function (l, i) {
                                return i === 0 ? '<strong>' + esc(l) + '</strong>' : esc(l);
                            }).join('<br>') + '</p>'
                            : '')
                        + (dados.aviso && no.semente ? '<div class="inv-aviso">' + esc(dados.aviso) + '</div>' : '')
                        + '<p class="inv-dica">'
                        + candidatos.length + (candidatos.length === 1 ? ' resultado' : ' resultados')
                        + '. Escolha quem é o alvo desta diligência:</p>'
                        + candidatos.map(function (c) {
                            var extra = [c.papel, c.tipo_pessoa === 'PJ' ? 'Empresa' : null, c.nascimento, c.sexo]
                                .filter(Boolean).join(' · ');

                            return '<button type="button" class="inv-btn inv-btn-bloco" '
                                + 'data-inv-alvo-escolher="' + esc(c.documento) + '" '
                                + 'data-inv-alvo-nome="' + esc(c.nome || '') + '" '
                                + 'data-inv-alvo-nascimento="' + esc(c.nascimento_iso || '') + '">'
                                + '<strong>' + esc(c.nome || c.documento_formatado) + '</strong>'
                                + '<span class="inv-mono">' + esc(c.documento_formatado) + '</span>'
                                + (extra ? '<span class="inv-dica">' + esc(extra) + '</span>' : '')
                                + '</button>';
                        }).join('');
                } catch (e) {
                    saida.innerHTML = '<p class="inv-erro">' + esc(e.message) + '</p>';
                } finally {
                    botaoBusca.disabled = false;
                    botaoBusca.textContent = rotulo;
                }
            });
        }

        // ── Nó COM CPF e sem nome: descobrir quem é ──────────────────────────

        /**
         * O inverso exato do `blocoIdentificar`, e é por isso que são duas fontes pagas distintas.
         *
         * Lá o quadro tem o nome e falta o documento (`/nome`, `busca_cpf_por_nome`). Aqui o quadro
         * tem o CPF inteiro e falta o NOME (`/cpf3`) — o caso de quem abre a diligência com uma
         * intimação na mão. Enquanto este passo só existia na tela de abertura, o usuário que já
         * estava dentro do quadro tinha de sair dele, voltar à lista e reabrir para chegar no
         * botão. O passo passa a morar onde a pergunta aparece: na ficha do card e no formulário
         * de guardar, imediatamente acima do campo "Nome da pessoa".
         */
        function podeDescobrirNome(no) {
            if (!no || no.bem || no.mascara || no.tipo_pessoa !== 'PF') { return false; }
            if (String(no.documento || '').replace(/\D/g, '').length !== 11) { return false; }

            return !nomeDoNo(no);
        }

        /**
         * @param {object} no
         * @param {string} contexto sufixo dos ids — dois formulários ficam abertos ao mesmo tempo.
         * @param {boolean} comFinalidade desenha o campo de finalidade. `false` no painel de
         *        guardar, que JÁ tem o dele (`data-inv-guardar-finalidade`): dois campos para a
         *        mesma declaração é o usuário preenchendo um e o clique lendo o outro.
         */
        function blocoDescobrirNome(no, contexto, comFinalidade) {
            var descoberta = st.descobertaCpf || {};
            var preco = precoPlanoHtml(descoberta);
            var sufixo = String(no.id).replace(/[^A-Za-z0-9_-]/g, '-') + '-' + (contexto || 'ficha');

            return '<div class="inv-acao" data-inv-descobrir-nome-caixa>'
                + '<div class="inv-acao-titulo">Não sei o nome: descobrir pelo CPF</div>'
                + '<p class="inv-acao-explica">Consulta o CPF <span class="inv-mono">'
                + esc(no.sub || '') + '</span> e devolve nome, data de nascimento e filiação. Cobra uma vez'
                // O destino do dado muda com o lugar: prometer "preenche o campo abaixo" na ficha,
                // que não tem campo nenhum, é descrever uma tela que não existe.
                + (contexto === 'guardar'
                    ? ' e preenche o campo abaixo, guardar como cliente continua sem custo.'
                    : ' e passa a nomear este card. Guardar em Clientes segue sendo um clique à parte, sem custo.')
                + '</p>'
                + (comFinalidade && !st.finalidadeDeclarada
                    ? '<label class="inv-rotulo" for="inv-descobrir-nome-fin-' + sufixo + '">Motivo da investigação</label>'
                        + '<textarea id="inv-descobrir-nome-fin-' + sufixo + '" data-inv-descobrir-nome-finalidade '
                        + 'class="inv-campo" rows="3" maxlength="2000" '
                        + 'placeholder="Escreva ou use um atalho abaixo"></textarea>'
                        + '<p class="inv-dica">A lei exige finalidade declarada (LGPD art. 11), '
                        + 'com pelo menos ' + FINALIDADE_MIN + ' caracteres. Vale para a investigação inteira: '
                        + 'só é pedida uma vez.</p>'
                    : '')
                + '<button type="button" class="inv-btn inv-btn-primario" data-inv-descobrir-nome'
                + (descoberta.disponivel ? '' : ' disabled') + '>Descobrir o nome · ' + preco + '</button>'
                + (descoberta.disponivel
                    ? '<p class="inv-dica">Identidade já conhecida pela plataforma não cobra de novo.</p>'
                    : '<p class="inv-dica">Descoberta temporariamente indisponível.</p>')
                + '<div data-inv-descobrir-nome-resultado></div>'
                + '</div>';
        }

        /**
         * Liga o botão acima. `aoAchar` recebe a resposta para o chamador decidir o que fazer com
         * ela: a ficha repinta a tabela de identidade, o formulário de guardar preenche o campo.
         *
         * 🔴 A chave de idempotência fica no BOTÃO. Clicar duas vezes com a mesma chave devolve a
         * resposta guardada em vez de comprar de novo — a mesma trava do `buscar-cpf`.
         */
        function ligarDescobrirNome(no, escopo, aoAchar) {
            var raiz = escopo || document;
            var botao = raiz.querySelector('[data-inv-descobrir-nome]');
            var saida = raiz.querySelector('[data-inv-descobrir-nome-resultado]');

            if (!botao || !saida) { return; }

            // O campo próprio quando existe; senão o do formulário de guardar, que está no mesmo
            // escopo e declara a MESMA finalidade da investigação.
            var campoFinalidade = raiz.querySelector('[data-inv-descobrir-nome-finalidade]')
                || raiz.querySelector('[data-inv-guardar-finalidade]');

            botao.addEventListener('click', async function () {
                var rotulo = botao.textContent;
                botao.disabled = true;
                botao.textContent = 'Consultando…';
                saida.innerHTML = '';

                try {
                    if (!st.finalidadeDeclarada) {
                        var finalidade = String(campoFinalidade ? campoFinalidade.value : '').trim();

                        // Mesmo teto do servidor: um POST que já se sabe que volta 422 é ruído.
                        if (finalidade.length < FINALIDADE_MIN) {
                            throw new Error('Descreva a finalidade desta investigação em pelo menos '
                                + FINALIDADE_MIN + ' caracteres antes de buscar dados pessoais. '
                                + 'Ela fica registrada na trilha e só é pedida uma vez.');
                        }

                        var declarada = await postJson('/app/investigacao/' + st.id + '/finalidade', {
                            finalidade: finalidade,
                        });
                        st.finalidadeDeclarada = declarada.finalidade;
                    }

                    var idempotencia = botao.getAttribute('data-idempotency-key');
                    if (!idempotencia) {
                        idempotencia = window.crypto && window.crypto.randomUUID
                            ? window.crypto.randomUUID()
                            : String(Date.now()) + '-' + Math.random().toString(16).slice(2);
                        botao.setAttribute('data-idempotency-key', idempotencia);
                    }

                    var dados = await postJson('/app/investigacao/' + st.id + '/descobrir-nome', {
                        no_id: no.id,
                        idempotency_key: idempotencia,
                        preco_confirmado: st.descobertaCpf.preco,
                    });
                    if (dados.oferta) Object.assign(st.descobertaCpf, dados.oferta);

                    var nome = String(dados.nome || '').trim();

                    if (nome) {
                        // O card para de se chamar pelo próprio CPF. O cadastro continua sendo o
                        // clique explícito do formulário ao lado — descobrir não guarda ninguém.
                        no.rotulo = nome;
                        redesenharNo(no);
                    }

                    var extras = [dados.nascimento, dados.mae ? 'mãe: ' + dados.mae : null]
                        .filter(Boolean).join(' · ');

                    saida.innerHTML = '<p class="inv-dica"><strong>' + esc(nome || 'Nome não devolvido')
                        + '</strong>' + (extras ? '<br>' + esc(extras) : '') + '</p>'
                        + '<p class="inv-dica">' + (dados.do_cache
                            ? 'Sem cobrança: esta identidade já era conhecida.'
                            : 'Cobrado ' + esc(Number(dados.preco || 0).toLocaleString('pt-BR', {
                                style: 'currency', currency: 'BRL'
                            })) + ' do seu saldo.') + '</p>';

                    // A compra não se repete: o botão sai e o campo de finalidade junto.
                    botao.remove();
                    var campoProprio = raiz.querySelector('[data-inv-descobrir-nome-finalidade]');
                    if (campoProprio) {
                        var rotuloFinalidade = campoProprio.id
                            ? raiz.querySelector('label[for="' + campoProprio.id + '"]')
                            : null;
                        if (rotuloFinalidade) { rotuloFinalidade.remove(); }
                        campoProprio.remove();
                    }

                    if (typeof aoAchar === 'function') { aoAchar(dados); }
                } catch (e) {
                    saida.innerHTML = '<p class="inv-erro">' + esc(e.message) + '</p>';
                    botao.disabled = false;
                    botao.textContent = rotulo;
                }
            });
        }

        // ── Nó sem CPF: informar o documento ─────────────────────────────────

        function blocoIdentificar(no) {
            var sufixo = String(no.id).replace(/[^A-Za-z0-9_-]/g, '-');
            // A pergunta vem primeiro: quando há candidato, ele é a ação da tela — o aviso explica
            // por que o nó está incompleto, e explicação antes de decisão vira parede de texto.
            var explicacao = no.raiz_provisoria
                ? '<strong>Este alvo começou sem CPF completo.</strong> A rede cruza a máscara '
                    + '<span class="inv-mono">' + esc(no.mascara || '***') + '</span> com o nome informado. '
                    + 'Os vínculos são indícios; esta identidade não consulta e não vira cadastro sozinha.'
                : '<strong>A Receita não publica o CPF do sócio.</strong> Da origem vem a máscara '
                    + '<span class="inv-mono">' + esc(no.mascara || '***') + '</span> e o nome. A sociedade é fato; '
                    + 'a identidade, não, por isso este nó não consulta nada e não vira cadastro sozinho.';
            var html = '<div class="inv-secao">'
                + blocoSugestoes(no)
                + '<div class="inv-aviso">' + explicacao + '</div>';

            var precoBusca = precoPlanoHtml(st.buscaCpf || {});
            var busca = '<div class="inv-acao">'
                + '<div class="inv-acao-titulo">Buscar CPF pelo nome</div>'
                + '<p class="inv-acao-explica">Pesquisa o nome completo, cruza cada resultado com a máscara '
                + esc(no.mascara || '') + ' e deixa você escolher quando houver homônimos.</p>'
                + (!st.finalidadeDeclarada
                    ? '<label class="inv-rotulo" for="inv-finalidade-cpf-' + sufixo + '">Motivo da investigação</label>'
                        + '<textarea id="inv-finalidade-cpf-' + sufixo + '" data-inv-buscar-cpf-finalidade '
                        + 'class="inv-campo" rows="3" maxlength="2000" '
                        + 'placeholder="Escreva ou use um atalho abaixo"></textarea>'
                        + '<p class="inv-dica">A lei exige finalidade declarada (LGPD art. 11), '
                        + 'com pelo menos ' + FINALIDADE_MIN + ' caracteres. Vale para a investigação inteira: '
                        + 'só é pedida uma vez.</p>'
                    : '')
                + '<button type="button" class="inv-btn inv-btn-primario" data-inv-buscar-cpf'
                + ((st.buscaCpf || {}).disponivel ? '' : ' disabled') + '>Buscar CPF · ' + precoBusca + '</button>'
                + ((st.buscaCpf || {}).disponivel
                    ? '<p class="inv-dica">A busca é feita uma vez. Confirmar o candidato não gera nova cobrança.</p>'
                    : '<p class="inv-dica">Busca temporariamente indisponível.</p>')
                + '<div data-inv-buscar-cpf-resultado></div>'
                + '</div>';

            return html
                + busca
                + '<label class="inv-rotulo" for="inv-cpf-' + sufixo + '">Informe o CPF inteiro</label>'
                + '<div class="inv-inline">'
                + '<input id="inv-cpf-' + sufixo + '" data-inv-cpf class="inv-campo" inputmode="numeric" '
                + 'autocomplete="off" maxlength="14" placeholder="000.000.000-00" '
                + 'data-inv-cpf-mascara="' + esc(no.mascara || '') + '">'
                + '<button type="button" class="inv-btn" data-inv-cpf-ok disabled>Confirmar</button>'
                + '</div>'
                + '<p class="inv-dica">Conferimos o dígito verificador e a máscara ANTES de gravar. '
                + 'Nada é consultado e ninguém é cadastrado neste passo: a identidade fica guardada '
                + 'nesta investigação.</p>'
                + '<p class="inv-erro" data-inv-cpf-msg hidden></p>'
                + '</div>';
        }

        /**
         * A máscara bate com um CPF que já está no quadro ou no cadastro, mas o nome escrito é
         * outro — o caso da raiz que reaparece no QSA da própria empresa. O servidor não promove
         * sozinho (a máscara vale ~1 em 1.000, evidência forte demais para calar e fraca demais
         * para decidir); aqui a pergunta é feita, com os dois nomes à vista.
         */
        function blocoSugestoes(no) {
            var sugestoes = no.sugestoes || [];

            if (!sugestoes.length) { return ''; }

            var ORIGEM = {
                raiz: 'é a raiz desta investigação',
                quadro: 'já está neste quadro',
                cadastro: 'está no seu cadastro',
                participante: 'está no seu cadastro',
                cliente: 'está no seu cadastro',
            };

            var html = '<div class="inv-sugestao">'
                + '<p class="inv-sugestao-titulo">' + (sugestoes.length === 1
                    ? 'Pode ser alguém que você já conhece'
                    : sugestoes.length + ' pessoas conhecidas têm este CPF parcial') + '</p>';

            sugestoes.forEach(function (sugestao) {
                html += '<div class="inv-sugestao-item">'
                    + '<div><p class="inv-sugestao-nome">' + esc(sugestao.nome) + '</p>'
                    + '<p class="inv-sugestao-sub"><span class="inv-mono">' + esc(sugestao.documento_formatado) + '</span> · '
                    + esc(ORIGEM[sugestao.origem] || 'documento conhecido') + '</p></div>'
                    + '<div class="inv-inline">'
                    + '<button type="button" class="inv-btn inv-btn-primario" data-inv-sug-confirmar="'
                    + esc(sugestao.documento) + '">É a mesma pessoa</button>'
                    + '<button type="button" class="inv-btn" data-inv-sug-recusar="'
                    + esc(sugestao.documento) + '">Não é</button>'
                    + '</div></div>';
            });

            return html
                + '<p class="inv-dica">Confirmar liga este sócio ao CPF inteiro e o nó passa a '
                + 'consultar. Nada é cobrado aqui, e a decisão vale só nesta investigação.</p>'
                + '<p class="inv-erro" data-inv-sug-erro hidden></p>'
                + '</div>';
        }

        /**
         * A pessoa CITADA sem CPF é alguém que já está no quadro com CPF?
         *
         * O caso: o agregador devolve a mãe como `LENITA ATANAZIO DE CAMPOS` e a Receita publica a
         * sócia como `LENITA DE CAMPOS`. Uma mulher, dois nós — e o da mãe é beco sem saída,
         * porque parente sem CPF não se consulta. Confirmar funde os dois, e a pessoa passa a
         * carregar as duas relações: mãe da investigada E sócia da empresa.
         *
         * 🔴 O servidor não funde sozinho: `JOSE DA SILVA` e `JOSE DA SILVA JUNIOR` são pai e
         * filho, e juntá-los inventaria um grafo de relações falso — pior que dois nós separados.
         */
        function blocoMesmaPessoa(no) {
            var sugestoes = no.sugestoes_pessoa || [];

            if (!sugestoes.length) { return ''; }

            var s = sugestoes[0];
            var motivo = (no.meta || {}).sugestao_motivo;

            return '<div class="inv-sugestao">'
                + '<p class="inv-sugestao-titulo">Pode ser a mesma pessoa</p>'
                + '<div class="inv-sugestao-item">'
                // `sub` é o que identifica o OUTRO lado, e ele muda de natureza conforme o card:
                // no nó citado o outro tem CPF; no nó com CPF o outro é uma citação sem documento,
                // e o que a identifica é a relação ("Mãe"). Imprimir CPF nos dois faria o card da
                // pessoa exibir o próprio número como se fosse do outro.
                + '<div><p class="inv-sugestao-nome">' + esc(s.nome) + '</p>'
                + '<p class="inv-sugestao-sub"><span class="inv-mono">' + esc(s.sub || '')
                + '</span> · já está neste quadro</p></div>'
                + '<div class="inv-inline">'
                + '<button type="button" class="inv-btn inv-btn-primario" data-inv-mesma-confirmar="'
                + esc(s.documento) + '">É a mesma pessoa</button>'
                + '<button type="button" class="inv-btn" data-inv-mesma-recusar="'
                + esc(s.documento) + '">Não é</button>'
                + '</div></div>'
                + (motivo ? '<p class="inv-dica">' + esc(motivo) + '</p>' : '')
                + '<p class="inv-dica">Confirmar junta os dois nós num só, e ele passa a mostrar '
                + 'todas as relações da pessoa. Nada é cobrado aqui.</p>'
                + '<p class="inv-erro" data-inv-mesma-erro hidden></p>'
                + '</div>';
        }

        function blocoIdentidadeConfirmada(no) {
            if (no.identificacao.origem === 'automatica') {
                return '<div class="inv-secao">'
                    + '<div class="inv-secao-titulo">Identidade</div>'
                    + '<p class="inv-dica">O sócio que a Receita publica como '
                    + esc(no.identificacao.nome || '') + ' foi reconhecido como este CPF. '
                    + esc(no.identificacao.motivo || '') + '</p>'
                    + '<button type="button" class="inv-btn" data-inv-desfazer-identidade>Não é a mesma pessoa</button>'
                    + '<p class="inv-erro" data-inv-desfazer-erro hidden></p>'
                    + '</div>';
            }

            if (no.identificacao.origem !== 'confirmada') { return ''; }

            return '<div class="inv-secao">'
                + '<div class="inv-secao-titulo">Identidade</div>'
                + '<p class="inv-dica">Você confirmou que o sócio que a Receita publica mascarado é '
                + 'este CPF. A ligação é refeita a cada abertura, sempre conferida contra a máscara.</p>'
                + '<button type="button" class="inv-btn" data-inv-desfazer-identidade>Desfazer identificação</button>'
                + '<p class="inv-erro" data-inv-desfazer-erro hidden></p>'
                + '</div>';
        }

        /**
         * Guarda, sem perguntar, o CPF que acabou de ser identificado.
         *
         * Chama o MESMO endpoint do formulário "Guardar" (`/app/consulta/nova/alvo/resolver`) com
         * `origem: 'investigacao'`: quem decide se o documento vira Cliente (raiz) ou Participante
         * investigado do Cliente raiz é o servidor, pela posição do nó — o navegador não manda
         * associação, papel nem finalidade.
         *
         * 🔴 Falhar aqui NÃO desfaz a identificação. Faltar o Cliente raiz ou a finalidade da
         * diligência são 422 legítimos e continuam com resposta própria na tela: o painel do nó
         * volta a oferecer o formulário de guardar com o motivo escrito. Engolir a identidade
         * confirmada por causa do cadastro seria cobrar de novo a busca por nome para refazer um
         * passo que já deu certo.
         *
         * @returns {Promise<boolean>} true quando o cadastro foi criado ou já existia.
         */
        async function guardarIdentificado(dados) {
            var nome = String(dados.nome || '').trim();
            if (!nome) { return false; }

            try {
                await postJson('/app/consulta/nova/alvo/resolver', {
                    documento: dados.documento,
                    nome: nome,
                    origem: 'investigacao',
                    investigacao_id: st.id,
                });

                return true;
            } catch (e) {
                return false;
            }
        }

        /**
         * Confirmar/recusar/digitar o CPF. Toda escrita passa por `POST /identificar`, que confere
         * a máscara antes de gravar — o canvas não decide identidade sozinho em lugar nenhum.
         */
        function ligarIdentificar(no, quadro) {
            var botao = quadro.querySelector('[data-inv-cpf-ok]');
            var campo = quadro.querySelector('[data-inv-cpf]');
            var msg = quadro.querySelector('[data-inv-cpf-msg]');
            var erroSug = quadro.querySelector('[data-inv-sug-erro]');

            async function identificar(corpo, botaoClicado, alvoErro) {
                if (botaoClicado) { botaoClicado.disabled = true; }
                if (alvoErro) { alvoErro.hidden = true; }

                try {
                    var dados = await postJson('/app/investigacao/' + st.id + '/identificar', corpo);

                    // 🔴 CPF resolvido já entra na carteira, sem uma segunda pergunta.
                    //
                    // Confirmar a identidade e depois perguntar "quer guardar como participante?"
                    // eram duas decisões para a MESMA intenção: quem acabou de pagar a busca por
                    // nome, conferir o candidato e clicar em confirmar já disse que é ela. O
                    // formulário de guardar só repetia o nome que a origem devolveu.
                    //
                    // O ESCRITOR continua sendo um só (`/app/consulta/nova/alvo/resolver`): o
                    // canvas não cria participante por conta própria, e é o servidor que rederiva
                    // o destino pela posição do nó (raiz → Cliente; descoberto → Participante
                    // investigado do Cliente raiz), o papel e a finalidade da diligência.
                    var guardado = corpo.acao === 'confirmar' && dados && dados.documento
                        ? await guardarIdentificado(dados)
                        : null;

                    // A rede é a fonte: quem promove o nó é a derivação, não este JavaScript. Por
                    // isso aqui só se recarrega — e o quadro do nó mascarado fecha com ele.
                    fecharQuadroInformacoes(no.id);
                    await recarregar();
                    status(corpo.acao === 'recusar'
                        ? 'sugestão descartada'
                        : (guardado === true ? 'identidade confirmada · participante guardado' : 'identidade atualizada'));

                    return dados;
                } catch (e) {
                    if (alvoErro) {
                        alvoErro.className = 'inv-erro';
                        alvoErro.textContent = e.message;
                        alvoErro.hidden = false;
                    }
                    if (botaoClicado) { botaoClicado.disabled = false; }

                    return null;
                }
            }

            var buscar = quadro.querySelector('[data-inv-buscar-cpf]');
            var resultadoBusca = quadro.querySelector('[data-inv-buscar-cpf-resultado]');
            var finalidadeBusca = quadro.querySelector('[data-inv-buscar-cpf-finalidade]');

            if (buscar && resultadoBusca) {
                buscar.addEventListener('click', async function () {
                    buscar.disabled = true;
                    resultadoBusca.innerHTML = '<p class="inv-dica">Consultando e filtrando nome + máscara…</p>';

                    try {
                        if (!st.finalidadeDeclarada) {
                            var finalidade = String(finalidadeBusca ? finalidadeBusca.value : '').trim();

                            // Recusa aqui, com o mesmo teto do servidor: um POST que já se sabe que
                            // volta 422 não é conferência, é ruído — e o painel de fonte sensível
                            // (`data-inv-finalidade`) já se comportava assim.
                            if (finalidade.length < FINALIDADE_MIN) {
                                throw new Error('Descreva a finalidade em pelo menos '
                                    + FINALIDADE_MIN + ' caracteres. Ela fica registrada na trilha da investigação.');
                            }

                            var declarada = await postJson('/app/investigacao/' + st.id + '/finalidade', {
                                finalidade: finalidade,
                            });
                            st.finalidadeDeclarada = declarada.finalidade;
                        }

                        var idempotencia = buscar.getAttribute('data-idempotency-key');
                        if (!idempotencia) {
                            idempotencia = window.crypto && window.crypto.randomUUID
                                ? window.crypto.randomUUID()
                                : String(Date.now()) + '-' + Math.random().toString(16).slice(2);
                            buscar.setAttribute('data-idempotency-key', idempotencia);
                        }

                        var dados = await postJson('/app/investigacao/' + st.id + '/buscar-cpf', {
                            no_id: no.id,
                            idempotency_key: idempotencia,
                            preco_confirmado: st.buscaCpf.preco,
                        });
                        if (dados.oferta) Object.assign(st.buscaCpf, dados.oferta);
                        var candidatos = dados.candidatos || [];

                        if (!candidatos.length) {
                            resultadoBusca.innerHTML = '<p class="inv-aviso">A origem respondeu, mas nenhum CPF '
                                + 'bateu ao mesmo tempo com o nome completo e a máscara. A consulta foi concluída.</p>';
                            return;
                        }

                        // 🔴 Candidato único já veio CONFIRMADO pelo servidor: os dois filtros
                        // (nome canônico + máscara da Receita) não deixaram alternativa, e pedir
                        // "confirme este CPF" seria pedir ao usuário que repita no olho a
                        // conferência que a máquina acabou de fazer dígito a dígito.
                        if (dados.confirmado) {
                            var nasceu = dados.confirmado.nascimento
                                ? ' Nascimento ' + esc(dados.confirmado.nascimento) + ' guardado na ficha.'
                                : '';

                            resultadoBusca.innerHTML = '<p class="inv-dica">CPF '
                                + esc(dados.confirmado.cpf_formatado) + ' confirmado pela máscara.'
                                + nasceu + '</p>';

                            fecharQuadroInformacoes(no.id);
                            await recarregar();
                            status('identidade atualizada');

                            return;
                        }

                        var titulo = 'Escolha entre ' + candidatos.length + ' candidatos';
                        var lista = candidatos.map(function (candidato, indice) {
                            var detalhes = [candidato.nascimento, candidato.sexo].filter(Boolean).join(' · ');

                            return '<div class="inv-sugestao-item"><div>'
                                + '<p class="inv-sugestao-nome">' + esc(candidato.nome) + '</p>'
                                + '<p class="inv-sugestao-sub"><span class="inv-mono">'
                                + esc(candidato.cpf_formatado) + '</span>'
                                + (detalhes ? ' · ' + esc(detalhes) : '') + '</p></div>'
                                + '<button type="button" class="inv-btn inv-btn-primario" data-inv-cpf-candidato="'
                                + indice + '">Confirmar este CPF</button></div>';
                        }).join('');

                        resultadoBusca.innerHTML = '<div class="inv-sugestao"><p class="inv-sugestao-titulo">'
                            + esc(titulo) + '</p>' + lista
                            + '<p class="inv-erro" data-inv-cpf-candidato-erro hidden></p></div>';

                        var erroCandidato = resultadoBusca.querySelector('[data-inv-cpf-candidato-erro]');
                        resultadoBusca.querySelectorAll('[data-inv-cpf-candidato]').forEach(function (botaoCandidato) {
                            botaoCandidato.addEventListener('click', function () {
                                var candidato = candidatos[Number(botaoCandidato.getAttribute('data-inv-cpf-candidato'))];
                                if (!candidato) { return; }

                                identificar({
                                    no_id: no.id,
                                    documento: candidato.cpf,
                                    acao: 'confirmar',
                                }, botaoCandidato, erroCandidato);
                            });
                        });
                    } catch (e) {
                        resultadoBusca.innerHTML = '<p class="inv-erro">' + esc(e.message) + '</p>';
                        buscar.disabled = false;
                    }
                });
            }

            quadro.querySelectorAll('[data-inv-sug-confirmar]').forEach(function (el) {
                el.addEventListener('click', function () {
                    identificar({
                        no_id: no.id,
                        documento: el.getAttribute('data-inv-sug-confirmar'),
                        acao: 'confirmar',
                    }, el, erroSug);
                });
            });

            quadro.querySelectorAll('[data-inv-sug-recusar]').forEach(function (el) {
                el.addEventListener('click', function () {
                    identificar({
                        no_id: no.id,
                        documento: el.getAttribute('data-inv-sug-recusar'),
                        acao: 'recusar',
                    }, el, erroSug);
                });
            });

            // "Esta pessoa citada é aquele CPF do quadro." Endpoint próprio, não `/identificar`:
            // lá a prova é a máscara publicada pela Receita, e aqui não existe máscara nenhuma —
            // o que sustenta a pergunta é o nome, e quem decide é o usuário.
            var erroMesma = quadro.querySelector('[data-inv-mesma-erro]');

            async function mesmaPessoa(documento, acao, botaoClicado) {
                if (botaoClicado) { botaoClicado.disabled = true; }
                if (erroMesma) { erroMesma.hidden = true; }

                try {
                    await postJson('/app/investigacao/' + st.id + '/mesma-pessoa', {
                        no_id: no.id,
                        documento: documento,
                        acao: acao,
                    });

                    // Quem funde os nós é a derivação, não este JavaScript: aqui só se recarrega.
                    fecharQuadroInformacoes(no.id);
                    await recarregar();
                    status(acao === 'recusar' ? 'sugestão descartada' : 'pessoas unidas');
                } catch (e) {
                    if (erroMesma) {
                        erroMesma.className = 'inv-erro';
                        erroMesma.textContent = e.message;
                        erroMesma.hidden = false;
                    }
                    if (botaoClicado) { botaoClicado.disabled = false; }
                }
            }

            quadro.querySelectorAll('[data-inv-mesma-confirmar]').forEach(function (el) {
                el.addEventListener('click', function () {
                    mesmaPessoa(el.getAttribute('data-inv-mesma-confirmar'), 'confirmar', el);
                });
            });

            quadro.querySelectorAll('[data-inv-mesma-recusar]').forEach(function (el) {
                el.addEventListener('click', function () {
                    mesmaPessoa(el.getAttribute('data-inv-mesma-recusar'), 'recusar', el);
                });
            });

            if (!botao || !campo) { return; }

            var mascaraDoNo = campo.getAttribute('data-inv-cpf-mascara') || '';

            /**
             * Máscara na digitação + veredito a cada tecla.
             *
             * O `Confirmar` só destrava com CPF que passa no dígito verificador E casa com a
             * máscara publicada: um POST que já se sabe que volta 422 não é conferência, é ruído.
             */
            function avaliarCampo() {
                var conferencia = conferirCpf(campo.value, mascaraDoNo);

                campo.classList.toggle('is-erro', conferencia.estado === 'dv' || conferencia.estado === 'mascara');
                botao.disabled = conferencia.estado !== 'ok';

                if (conferencia.estado === 'vazio' || conferencia.estado === 'incompleto') {
                    msg.hidden = conferencia.estado === 'vazio';
                    msg.className = 'inv-dica';
                    msg.textContent = conferencia.mensagem;

                    return conferencia;
                }

                msg.className = conferencia.estado === 'ok' ? 'inv-ok' : 'inv-erro';
                msg.textContent = conferencia.mensagem;
                msg.hidden = false;

                return conferencia;
            }

            function confirmarDigitado() {
                if (avaliarCampo().estado !== 'ok') { campo.focus(); return; }

                identificar({
                    no_id: no.id,
                    documento: digitos(campo.value),
                    acao: 'confirmar',
                }, botao, msg);
            }

            campo.addEventListener('input', function () {
                // O cursor no fim é a condição para reescrever o valor: reformatar no meio da
                // string jogaria o cursor para o fim a cada correção de um dígito do meio.
                var noFim = campo.selectionStart === String(campo.value || '').length;
                var formatado = formatarCpfParcial(campo.value);

                if (noFim && formatado !== campo.value) { campo.value = formatado; }

                avaliarCampo();
            });

            botao.addEventListener('click', confirmarDigitado);
            campo.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter') { ev.preventDefault(); confirmarDigitado(); }
            });
        }

        function ligarDesfazerIdentidade(no, quadro) {
            var botao = quadro.querySelector('[data-inv-desfazer-identidade]');

            if (!botao || !no.identificacao) { return; }

            var erro = quadro.querySelector('[data-inv-desfazer-erro]');

            botao.addEventListener('click', async function () {
                botao.disabled = true;
                erro.hidden = true;

                try {
                    // Inferência automática não tem declaração para apagar: a resposta é a recusa,
                    // guardada, que devolve o sócio ao incompleto e não volta a inferir.
                    await postJson('/app/investigacao/' + st.id + '/identificar', no.identificacao.origem === 'automatica'
                        ? { no_id: no.identificacao.no_id, documento: no.identificacao.documento, acao: 'recusar' }
                        : { no_id: no.identificacao.no_id, acao: 'desfazer' });
                    fecharQuadroInformacoes(no.id);
                    await recarregar();
                    status('identificação desfeita');
                } catch (e) {
                    erro.textContent = e.message;
                    erro.hidden = false;
                    botao.disabled = false;
                }
            });
        }

        // ── Dossiê já existente ──────────────────────────────────────────────

        async function carregarInformacoes(no, quadro) {
            var caixa = quadro.querySelector('[data-informacoes-remotas]');
            if (!caixa) { return; }
            var token = inspetorToken;
            var requisicao = String(Number(caixa.dataset.requisicao || 0) + 1);
            caixa.dataset.requisicao = requisicao;
            function atual() {
                return !sinal.aborted && token === inspetorToken && inspetorNo === no.id
                    && st.selecionado === no.id && caixa.isConnected && caixa.dataset.requisicao === requisicao;
            }

            try {
                var resposta = await fetch('/app/investigacao/' + st.id + '/informacoes?documento=' + encodeURIComponent(no.documento), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: sinal,
                });
                var dados = await resposta.json();

                if (!resposta.ok || dados.success === false) {
                    throw new Error(dados.error || 'Não foi possível carregar as informações.');
                }

                if (!atual() || !st.infos[no.id]) { return; }
                pintarInformacoes(dados, no.id, caixa);
                distribuirLeituraInspetor();
            } catch (e) {
                if (!atual()) { return; }
                caixa.innerHTML = '<div class="inv-secao-titulo">Dados no sistema</div>'
                    + '<p class="inv-erro">' + esc(e.message) + '</p>'
                    + '<button class="inv-btn" type="button" data-inv-reler-ficha>Tentar carregar a ficha novamente</button>';
                caixa.querySelector('[data-inv-reler-ficha]').addEventListener('click', function () {
                    carregarInformacoes(no, quadro);
                }, { signal: sinal });
                atualizarVinculoInformacoes(no.id);
            }
        }

        function origemPessoa(fonte) {
            return '<p class="inv-pessoa-origem">' + esc(fonte.origem || 'Origem não informada')
                + ' · ' + esc(fonte.consultado_em || 'Sem data de consulta') + '</p>';
        }

        function acoesEvidenciaPessoa(fonte) {
            return (fonte.detalhes_url && !fonte.comprovante_url
                ? '<p class="inv-dica">' + esc(fonte.comprovante_estado || 'Sem comprovante disponível no acervo.') + '</p>' : '')
                + '<div class="inv-resultado-acoes">'
                + (fonte.comprovante_url ? '<a class="inv-resultado-acao" href="' + esc(fonte.comprovante_url)
                    + '" target="_blank" rel="noopener">Ver comprovante</a>' : '')
                + (fonte.detalhes_url ? '<a class="inv-resultado-acao" href="' + esc(fonte.detalhes_url)
                    + '" target="_blank" rel="noopener">Abrir resultado completo</a>' : '') + '</div>';
        }

        function destaqueStatusPessoa(rotulo, contexto) {
            if (!rotulo) { return ''; }
            var normalizado = String(rotulo).toLocaleLowerCase('pt-BR');
            var tom = normalizado.indexOf('cancelado') !== -1 || normalizado.indexOf('nulo') !== -1
                || normalizado.indexOf('falecido') !== -1 ? 'red'
                : (/^(cpf )?regular$/.test(normalizado) ? 'green' : 'amber');
            return '<div class="inv-pessoa-status" style="background-color: var(--ui-tint-' + tom + '-bg);'
                + ' color: var(--ui-tint-' + tom + '-text); border-color: var(--ui-tint-' + tom + '-border)">'
                + '<strong>' + esc(rotulo) + '</strong>'
                + (contexto ? '<span>' + esc(contexto) + '</span>' : '') + '</div>';
        }

        function htmlFichaPessoa(no, ficha, dados) {
            var cpf = ficha.cpf || {}, privado = ficha.cpf_investigativo || {};
            var renda = ficha.renda || {}, resumo = ficha.resumo || {};
            var historia = ficha.historico || [];
            var localizacao = ficha.localizacao || [];
            var cadastroPessoa = dados.ficha_editavel || {};
            var registroNascimento = cadastroPessoa.uf_nascimento_registro || {};
            var notaNascimento = !cadastroPessoa.uf_nascimento ? (dados.ficha_editavel
                ? 'Escolha uma UF abaixo para registrar o nascimento.' : 'Guarde esta pessoa no cadastro para informar a UF de nascimento.')
                : (registroNascimento.origem === 'manual' ? 'Informada manualmente pelo usuário.'
                    : (registroNascimento.origem === 'endereco_confirmado'
                        ? 'Selecionada pelo usuário a partir de um endereço.' : 'Informada no cadastro; origem não registrada.'));
            if (registroNascimento.informado_em_formatado) { notaNascimento += ' ' + registroNascimento.informado_em_formatado; }
            var ufsEnderecos = localizacao.map(function (local) { return local.uf + ' · ' + local.uf_nome; })
                .filter(function (valor, indice, valores) { return valores.indexOf(valor) === indice; });
            var origensEnderecos = localizacao.map(function (local) { return local.origem; })
                .filter(function (valor, indice, valores) { return valores.indexOf(valor) === indice; });
            var identidade = (ficha.identidade || []).map(function (fonte) {
                var corpo = linhaDl('CPF consultado', fonte.estado === 'Não consultado' ? 'Não consultado' : fonte.cpf_consultado || ficha.documento, '')
                    + linhaDl('CPF retornado', fonte.cpf_retornado || 'Não informado pela fonte', '')
                    + (fonte.estado !== 'Consultado' ? linhaDl('Consulta', fonte.estado, '') : '')
                    + (fonte.itens || []).map(function (item) { return linhaDl(item.label, item.valor, ''); }).join('');
                corpo += localizacao.filter(function (local) { return local.origem === fonte.origem; }).map(function (local) {
                    return linhaDl('UF deduzida do endereço', local.uf + ' · ' + local.uf_nome,
                        (local.municipio ? local.municipio + ' · ' : '') + 'Deduzida do endereço informado por esta fonte. Pista para buscar bens; não confirma UF de nascimento.');
                }).join('');
                var contatos = fonte.estado === 'Consultado' ? fonte.dados || {} : {};
                ['enderecos', 'telefones', 'emails'].forEach(function (chave) {
                    var valores = contatos[chave] || [];
                    if (valores.length) {
                        corpo += linhaDl({ enderecos: 'Endereços associados', telefones: 'Telefones associados', emails: 'E-mails associados' }[chave],
                            valores.map(function (valor) { return typeof valor === 'string' ? valor : valor.numero || valor.telefone || ''; }).filter(Boolean).join(' · '),
                            'Indícios de base privada; não confirmam residência ou titularidade.');
                    }
                });
                return '<article class="inv-pessoa-fonte"><h3>'
                    + esc(fonte.chave === 'cadastro_pf' ? 'Receita Federal · fonte oficial' : 'Fonte privada')
                    + '</h3>' + origemPessoa(fonte)
                    + (fonte.chave === 'cadastro_pf' && fonte.resultado_rotulo
                        ? destaqueStatusPessoa(fonte.resultado_rotulo, 'Situação informada pela Receita Federal') : '')
                    + (corpo || '<p class="inv-dica">' + esc(fonte.estado === 'Consultado' ? 'Sem informação' : fonte.estado) + '</p>')
                    + acoesEvidenciaPessoa(fonte) + '</article>';
            }).join('');

            var fontesCpf = [cpf, privado];
            var camposCpf = [
                ['CPF consultado', function (fonte) { return fonte.estado === 'Não consultado' ? 'Não consultado' : fonte.cpf_consultado || ficha.documento; }],
                ['CPF retornado', function (fonte) { return fonte.cpf_retornado || 'Não informado pela fonte'; }],
                ['Situação publicada', function (fonte) { return fonte !== cpf ? '—' : fonte.situacao_publicada || fonte.situacao || (fonte.estado === 'Consultado' ? 'Sem informação' : fonte.estado); }],
                ['Resultado da consulta', function (fonte) { return fonte === cpf ? fonte.resultado_rotulo || fonte.estado : fonte.estado; }],
                ['Consulta salva', function (fonte) { return fonte.consultado_em || 'Sem data de consulta'; }],
                ['Data na resposta', function (fonte) { return fonte.data_resposta || 'Não informada'; }],
            ];
            var situacao = '<h3 class="inv-secao-titulo">Comparativo por fonte</h3>'
                + '<table class="inv-cpf-comparativo"><thead><tr><th scope="col">Campo</th>'
                + '<th scope="col">Receita Federal<span>Fonte oficial</span></th>'
                + '<th scope="col">Fonte privada</th></tr></thead><tbody>'
                + camposCpf.map(function (campo) {
                    return '<tr><th scope="row">' + esc(campo[0]) + '</th>'
                        + fontesCpf.map(function (fonte) {
                            var valor = campo[1](fonte);
                            return '<td' + (/^\d{3}\.\d{3}\.\d{3}-\d{2}$/.test(valor) ? ' class="is-documento"' : '')
                                + '>' + esc(valor) + '</td>';
                        }).join('') + '</tr>';
                }).join('')
                + '<tr><th scope="row">Evidências</th>' + fontesCpf.map(function (fonte) {
                    return '<td>' + acoesEvidenciaPessoa(fonte) + '</td>';
                }).join('') + '</tr></tbody></table>';
            var explicacoes = {
                'Regular': 'O CPF está regular no cadastro da Receita; isso não comprova regularidade fiscal.',
                'Cancelado': 'O CPF está cancelado no cadastro da Receita. Cancelado não confirma falecimento.',
                'Suspenso': 'O CPF está suspenso no cadastro da Receita; a situação deve ser conferida junto ao órgão.',
                'Pendente de regularização': 'A Receita informa pendência de regularização do CPF.',
                'Nulo': 'A Receita informa nulidade da inscrição no CPF.',
                'Titular falecido': 'A Receita informa óbito do titular neste cadastro.'
            };
            if (cpf.situacao) { situacao += '<p class="inv-dica">' + esc(explicacoes[cpf.situacao] || '') + '</p>'; }
            situacao += '<p class="inv-dica">Ausência de registro de óbito não confirma que a pessoa está viva.</p>';

            var rendaDados = renda.estado === 'Consultado' ? renda.dados || {} : {};
            var economia = origemPessoa(renda)
                + '<p class="inv-pessoa-renda"><span>Renda presumida · estimativa</span><strong>'
                + esc(rendaDados.renda_presumida || (renda.estado === 'Consultado' ? 'Sem informação' : renda.estado)) + '</strong></p>'
                + (renda.estado === 'Consultado'
                    ? linhaDl('Renda familiar estimada', rendaDados.renda_familiar || 'Sem informação', '')
                        + linhaDl('Classe econômica estimada', rendaDados.classe_economica || 'Sem informação', '')
                        + linhaDl('Fonte da renda informada', rendaDados.fonte_renda || 'Sem informação', '') : '')
                + '<p class="inv-dica">Estimativas da origem, sem comprovação de renda.</p>'
                + acoesEvidenciaPessoa(renda);

            var familiares = privado.estado === 'Consultado' ? (privado.dados || {}).parentes || [] : [];
            var bens = dados.bens || [];
            var sociedades = bens.filter(function (bem) { return bem.tipo_chave === 'empresa'; });
            var outrosBens = bens.filter(function (bem) { return bem.tipo_chave !== 'empresa'; });
            var relacoes = '<p class="inv-dica">Registro oficial descreve o fato publicado; indício orienta a diligência; hipótese depende de confirmação. Apontamento de bem não confirma propriedade.</p>'
                + grupoDetalhe('Possíveis familiares', familiares.length,
                    origemPessoa(privado) + (familiares.length ? familiares.map(function (parente) {
                        return linhaDl(parente.parentesco || 'Parentesco', parente.nome || 'Sem nome informado',
                            'Indício · ' + (parente.cpf ? formatarCpf(parente.cpf) : 'CPF sem informação'));
                    }).join('') : '<p class="inv-dica">' + esc(privado.estado === 'Consultado' ? 'Sem informação de familiares na resposta.' : privado.estado) + '</p>'))
                + grupoDetalhe('Participações societárias', sociedades.length,
                    sociedades.length ? blocoBens(sociedades, sociedades.length) : '<p class="inv-dica">Sem participações societárias no acervo salvo.</p>')
                + grupoDetalhe('Bens encontrados', outrosBens.length,
                    outrosBens.length ? blocoBens(outrosBens, outrosBens.length) : '<p class="inv-dica">Sem bens no acervo salvo; isso não comprova ausência de patrimônio.</p>');
            var vizinhos = (st.arestasPorNo[no.id] || []).map(function (aresta) {
                var outro = st.porId[aresta.de === no.id ? aresta.para : aresta.de];
                if (!outro || (outro.estado === 'informacao' && (st.arestasPorNo[outro.id] || []).length < 2)) { return ''; }
                return '<button type="button" class="inv-btn inv-pessoa-relacao" data-inv-ver-no="' + esc(outro.id) + '">'
                    + esc(aresta.rotulo || 'Relação') + ' · ' + esc(identificaVizinho(outro)) + '</button>'
                    + '<p class="inv-dica">' + esc(aresta.hipotese || aresta.manual ? 'Hipótese declarada'
                        : aresta.confianca_rotulo || aresta.confianca || 'Origem da relação disponível no mapa') + '</p>';
            }).filter(Boolean);
            if (vizinhos.length) { relacoes += grupoDetalhe('Relações no mapa', vizinhos.length, vizinhos.join('')); }

            var evidencias = historia.length ? historia.map(function (fonte) {
                return '<article class="inv-pessoa-fonte"><h3>' + esc(fonte.titulo) + '</h3>'
                    + origemPessoa(fonte) + destaqueStatusPessoa(fonte.resultado_rotulo,
                        'Resultado informado por esta fonte.')
                    + linhaDl('Consulta', fonte.estado, '')
                    + acoesEvidenciaPessoa(fonte) + '</article>';
            }).join('') : '<p class="inv-dica">Não consultado: não há consultas persistidas para este CPF na conta.</p>';
            if ((dados.certidoes || []).length || (dados.certidoes_pendentes || []).length) {
                evidencias += grupoDetalhe('Certidões e comprovantes', (dados.certidoes || []).length + (dados.certidoes_pendentes || []).length,
                    blocoCertidoes(dados.certidoes || [], dados.certidoes_pendentes || []));
            }
            var resumoHtml = '<div class="inv-pessoa-resumo">'
                + linhaDl('CPF', ficha.documento, '')
                + destaqueStatusPessoa(cpf.situacao ? 'CPF ' + cpf.situacao.toLocaleLowerCase('pt-BR')
                    : (cpf.estado === 'Consultado' ? cpf.resultado_rotulo || 'Situação do CPF sem informação' : cpf.estado),
                    cpf.situacao === 'Cancelado' ? 'Receita Federal · cancelamento não confirma falecimento.'
                        : (cpf.situacao ? 'Situação cadastral na Receita Federal' : 'Resultado da consulta · Receita Federal'))
                + (no.meta && no.meta.obito ? '<p class="inv-pessoa-obito">' + esc(no.meta.obito) + '</p>' : '')
                + (ficha.obitos || []).map(function (fonte) { return origemPessoa(fonte) + acoesEvidenciaPessoa(fonte); }).join('')
                + (ufsEnderecos.length ? linhaDl('UFs deduzidas dos endereços', ufsEnderecos.join(' · '),
                    origensEnderecos.join(' · ') + ' · pista para buscar bens; não confirma UF de nascimento.') : '')
                + linhaDl('UF de nascimento', cadastroPessoa.uf_nascimento || 'Não informada',
                    notaNascimento)
                + (dados.ficha_editavel ? grupoDetalhe(cadastroPessoa.uf_nascimento ? 'Editar UF de nascimento' : 'Informar UF de nascimento',
                    null, formularioUfNascimento(cadastroPessoa, no, localizacao)) : '')
                + (cadastroPessoa.uf ? linhaDl('UF no cadastro', cadastroPessoa.uf, 'Endereço informado no cadastro da pessoa.') : '')
                + (resumo.idade !== null && resumo.idade !== undefined ? linhaDl('Idade', resumo.idade + ' anos',
                    'Calculada pelo nascimento.' + (resumo.idade_origem && resumo.idade_origem !== resumo.origem
                        ? ' ' + resumo.idade_origem + ' · ' + (resumo.idade_consultado_em || 'Sem data') : '')) : '')
                + (resumo.origem ? origemPessoa(resumo) : '<p class="inv-dica">Identidade sem informação nas consultas salvas.</p>')
                + (cpf.situacao && (cpf.origem !== resumo.origem || cpf.consultado_em !== resumo.consultado_em) ? origemPessoa(cpf) : '')
                + '</div>';
            return resumoHtml + '<div class="inv-detalhes-grupo inv-pessoa-grupos">'
                + grupoDetalhe('Identidade', (ficha.identidade || []).length, identidade, true)
                + grupoDetalhe('Situação do CPF', null, situacao, !!cpf.situacao)
                + grupoDetalhe('Renda e perfil econômico', null, economia, true)
                + grupoDetalhe('Relações e patrimônio', familiares.length + bens.length, relacoes)
                + grupoDetalhe('Consultas e evidências', historia.length, evidencias)
                + '</div>';
        }

        function pintarInformacoes(dados, noId, caixa) {
            if (!caixa || !caixa.isConnected) { return; }

            var ficha = dados.ficha_cadastral || null;
            var identidade = dados.identidade || null;
            var relacoes = dados.relacoes || [];
            var certidoes = dados.certidoes || [];
            var pendentes = dados.certidoes_pendentes || [];
            var consultas = dados.consultas || [];
            var bens = dados.bens || [];
            var processos = dados.processos || [];
            var movimentacoes = dados.movimentacoes || [];
            var correlacoes = dados.correlacoes || [];
            var sinais = dados.sinais || {};
            var cruzamento = dados.cruzamento || { multi: [], identidade: [] };
            var totalCruzamento = (cruzamento.multi || []).length + (cruzamento.identidade || []).length;
            var totais = dados.totais || {};
            var grupos = [];

            pintarFichaEditavel(dados.ficha_editavel || null, noId);

            var noPessoa = st.porId[noId];
            var fichaPessoa = dados.ficha_pessoa;
            if (noPessoa && fichaPessoa) {
                if (drawerTitulo && fichaPessoa.resumo && fichaPessoa.resumo.nome) {
                    drawerTitulo.textContent = fichaPessoa.resumo.nome;
                }
                if (drawerSub) { drawerSub.textContent = ''; }
                var slotPessoa = drawerCorpo.querySelector('[data-inv-identidade]');
                if (slotPessoa) {
                    slotPessoa.innerHTML = htmlFichaPessoa(noPessoa, fichaPessoa, dados);
                    slotPessoa.querySelectorAll('[data-inv-ver-no]').forEach(function (botao) {
                        botao.addEventListener('click', function () {
                            var alvo = st.porId[botao.dataset.invVerNo];
                            if (alvo) { selecionar(alvo.id); focarNo(alvo); abrirQuadroInformacoes(alvo); }
                        });
                    });
                }
            }

            if (!fichaPessoa && !ficha && !identidade && !relacoes.length && !certidoes.length && !pendentes.length
                && !consultas.length && !bens.length && !processos.length && !correlacoes.length) {
                caixa.innerHTML = '<div class="inv-aviso">Ainda não há acervo salvo para este documento. '
                    + 'Use a lupa do nó para ampliar as relações.</div>';
                atualizarVinculoInformacoes(noId);
                return;
            }

            // A ficha pública NÃO abre bloco próprio: ela completa a tabela de identidade do topo
            // (CNAE, telefone, e-mail, endereço). Como bloco separado ela repetia razão social,
            // situação cadastral, natureza, porte, capital e início de atividade — seis linhas
            // idênticas às de cima, na mesma rolagem.
            var no = st.porId[noId];
            var alvoIdentidade = drawerCorpo ? drawerCorpo.querySelector('[data-inv-identidade]') : null;

            if (ficha && ficha.status === 'sucesso' && (ficha.itens || []).length) {
                if (no && alvoIdentidade) {
                    alvoIdentidade.innerHTML = htmlResumoDrawer(no, ficha.itens)
                        + '<p class="inv-resumo-fonte">Fonte: ' + esc(ficha.origem || 'Receita Federal') + '.</p>';
                }

                if (ficha.observacao) {
                    grupos.push('<div class="inv-aviso">' + esc(ficha.observacao) + '</div>');
                }
            } else if (ficha && ficha.status === 'indisponivel') {
                grupos.push('<div class="inv-aviso">Ficha cadastral temporariamente indisponível. '
                    + 'O vínculo societário continua visível como indício do snapshot mensal.</div>');
            } else if (!fichaPessoa && identidade && (identidade.itens || []).length && no && alvoIdentidade) {
                // O lado PF do mesmo tratamento: nascimento, UF e nome na Receita já pagos numa
                // consulta cadastral anterior. Sem isto o nó de PESSOA abria com a tabela do card
                // e nada mais, mesmo com a `cadastro_pf` arquivada no acervo.
                alvoIdentidade.innerHTML = htmlResumoDrawer(no, identidade.itens)
                    + '<p class="inv-resumo-fonte">Fonte: ' + esc(identidade.origem) + '.</p>';
            }

            // 🔴 As correlações vêm PRIMEIRO, e abertas. Elas são a única coisa nesta ficha que
            // nenhuma fonte entrega: nascem de cruzar o acervo inteiro. Enterradas embaixo de seis
            // grupos fechados, ninguém as encontraria.
            if (correlacoes.length) {
                grupos.push(grupoDetalhe('Correlações', correlacoes.length, blocoCorrelacoes(correlacoes), true));
            }

            // Cruzamento de fontes: o mesmo dado confirmado por N fontes (corroboração) e
            // divergências de identidade. Vem cedo e aberto — é leitura do acervo, não cobra.
            if (totalCruzamento) {
                grupos.push(grupoDetalhe('Cruzamento de fontes', totalCruzamento, blocoCruzamento(cruzamento), true));
            }

            var totalSinais = (sinais.alertas || []).length + (sinais.processos_monitorados || 0)
                + (sinais.vigilancia_ativa || 0) + (sinais.score ? 1 : 0);

            if (totalSinais) {
                grupos.push(grupoDetalhe('Vigilância e risco', totalSinais, blocoSinais(sinais)));
            }

            // Título distinto de "Relações no quadro": aqui são os registros do acervo do próprio
            // usuário que casam com este documento, não arestas do grafo.
            if (relacoes.length) {
                grupos.push(grupoDetalhe('No seu cadastro', relacoes.length,
                    blocoDossie(null, relacoes.map(function (relacao) {
                        return [relacao.tipo, relacao.nome];
                    }))));
            }

            if (!fichaPessoa && (certidoes.length || pendentes.length)) {
                grupos.push(grupoDetalhe('Certidões', certidoes.length + pendentes.length,
                    blocoCertidoes(certidoes, pendentes)));
            }

            if (!fichaPessoa && consultas.length) {
                grupos.push(grupoDetalhe('Consultas realizadas', totais.consultas || consultas.length,
                    blocoHistoricoConsultas(consultas)
                    + rodapeParcial(consultas.length, totais.consultas, 'consultas')
                    + blocoGastoNoAlvo(dados.gasto)));
            }

            if (!fichaPessoa && bens.length) {
                grupos.push(grupoDetalhe('Bens já localizados', totais.bens || bens.length, blocoBens(bens, totais.bens)));
            }

            if (processos.length) {
                grupos.push(grupoDetalhe('Processos e movimentações', totais.processos || processos.length,
                    blocoProcessos(processos, movimentacoes) + rodapeParcial(processos.length, totais.processos, 'processos')));
            }

            caixa.innerHTML = grupos.length
                ? '<div class="inv-detalhes-grupo">' + grupos.join('') + '</div>'
                : '';
            atualizarVinculoInformacoes(noId);
        }

        /**
         * O que só existe cruzando o acervo: sócio que se repete, empresas no mesmo endereço, bem
         * que também aponta para outro alvo, cadastro seu do outro lado do processo.
         *
         * 🔴 Cada bloco termina no que ele NÃO afirma. Coincidência de endereço ou de data lida
         * como conclusão é o que produz petição errada — e a origem nunca disse isso.
         */
        function rotuloFonteCruz(chave) {
            var mapa = {
                investigativa_cpf: 'Base própria', cadastro_quod: 'Quod', titular_telefone: 'Telefone reverso',
                cadastro_pf: 'Cadastral', serasa: 'Serasa', titular_email: 'E-mail',
            };
            return mapa[chave] || chave;
        }

        function blocoCruzamento(cruzamento) {
            var tipoRot = { endereco: 'Endereço', telefone: 'Telefone' };
            function selo(n) {
                return '<span class="inv-detalhe-contagem' + (n > 1 ? ' is-corrobora' : '') + '">'
                    + n + (n > 1 ? ' fontes' : ' fonte') + '</span>';
            }
            var out = (cruzamento.multi || []).map(function (item) {
                var fontes = (item.fontes || []).map(rotuloFonteCruz).join(' · ');
                return '<div class="inv-acao"><div class="inv-ficha-topo">'
                    + '<div class="inv-acao-titulo">' + esc((tipoRot[item.tipo] || item.tipo) + ': ' + item.valor) + '</div>'
                    + selo(Number(item.ocorrencias || 1)) + '</div>'
                    + '<p class="inv-dica">Confirmado por: ' + esc(fontes) + '</p></div>';
            }).join('');

            (cruzamento.identidade || []).forEach(function (campo) {
                var rot = { nome: 'Nome', nascimento: 'Nascimento', situacao: 'Situação' }[campo.campo] || campo.campo;
                if (campo.divergencia) {
                    var linhas = (campo.valores || []).map(function (v) {
                        return linhaDl(v.valor, '', (v.fontes || []).map(rotuloFonteCruz).join(' · '));
                    }).join('');
                    out += '<div class="inv-acao is-divergencia"><div class="inv-ficha-topo">'
                        + '<div class="inv-acao-titulo">' + esc(rot) + ' · fontes discordam</div>'
                        + '<span class="inv-detalhe-contagem is-divergente">divergência</span></div>'
                        + '<div class="inv-secao">' + linhas + '</div></div>';
                } else {
                    var valor = (campo.valores || [])[0] || {};
                    out += '<div class="inv-acao"><div class="inv-ficha-topo">'
                        + '<div class="inv-acao-titulo">' + esc(rot + ': ' + (valor.valor || '')) + '</div>'
                        + selo((valor.fontes || []).length || 1) + '</div></div>';
                }
            });

            return out || '<p class="inv-dica">Sem dados corroboráveis no acervo ainda.</p>';
        }

        function blocoCorrelacoes(correlacoes) {
            return correlacoes.map(function (correlacao) {
                var itens = (correlacao.itens || []).map(function (item) {
                    return linhaDl(item.texto, '', item.contexto);
                }).join('');

                return '<div class="inv-acao"><div class="inv-ficha-topo">'
                    + '<div class="inv-acao-titulo">' + esc(correlacao.titulo) + '</div>'
                    + '<span class="inv-detalhe-contagem">' + Number(correlacao.total || 0) + '</span></div>'
                    + '<p class="inv-acao-explica">' + esc(correlacao.explica) + '</p>'
                    + '<div class="inv-secao">' + itens + '</div>'
                    + '<p class="inv-dica is-limite">' + esc(correlacao.nao_afirma) + '</p></div>';
            }).join('');
        }

        function blocoSinais(sinais) {
            var linhas = (sinais.alertas || []).map(function (alerta) {
                return linhaDl(alerta.titulo || 'Alerta', alerta.severidade || '',
                    [alerta.categoria, alerta.vence_em ? 'vence em ' + alerta.vence_em : ''].filter(Boolean).join(' · '));
            }).join('');

            var acompanhamento = '';

            if (sinais.processos_monitorados) {
                acompanhamento += linhaDl('Processos monitorados', String(sinais.processos_monitorados));
            }

            if (sinais.vigilancia_ativa) {
                acompanhamento += linhaDl('Vigilância de parte', String(sinais.vigilancia_ativa) + ' ativa');
            }

            if (sinais.score) {
                acompanhamento += linhaDl('Score de risco',
                    String(sinais.score.total) + (sinais.score.classificacao ? ' · ' + sinais.score.classificacao : ''),
                    sinais.score.em ? 'calculado em ' + sinais.score.em : '');
            }

            return (linhas ? '<div class="inv-secao"><div class="inv-secao-titulo">Alertas abertos</div>' + linhas + '</div>' : '')
                + (acompanhamento ? '<div class="inv-secao">' + acompanhamento + '</div>' : '');
        }

        /**
         * A certidão passou a dizer se VALE HOJE, e o PDF abre daqui.
         *
         * ⚠️ "Sem validade declarada" não é vencimento: origem que não publica prazo existe, e
         * carimbar vencida uma certidão dessas é inventar fato contra o próprio acervo.
         */
        function blocoCertidoes(certidoes, pendentes) {
            var html = certidoes.map(function (certidao) {
                var estado = certidao.validade_estado || 'indefinida';
                var contexto = [certidao.status || 'Sem situação informada',
                    certidao.emitida_em ? 'emitida em ' + certidao.emitida_em : '',
                    certidao.codigo ? 'código ' + certidao.codigo : ''].filter(Boolean).join(' · ');
                var acoes = '';

                if (certidao.arquivo_url) {
                    acoes += '<a class="inv-resultado-acao is-primaria" href="' + esc(certidao.arquivo_url)
                        + '" target="_blank" rel="noopener noreferrer">Abrir o PDF</a>';
                }

                if (certidao.lote_url) {
                    acoes += '<a class="inv-resultado-acao" href="' + esc(certidao.lote_url) + '" data-link>Ver a consulta</a>';
                }

                return '<div class="inv-acao"><div class="inv-ficha-topo">'
                    + '<div class="inv-acao-titulo">' + esc(certidao.orgao || certidao.tipo || 'Certidão') + '</div>'
                    + '<span class="inv-validade is-' + esc(estado) + '">' + esc(certidao.validade_rotulo || '') + '</span></div>'
                    + '<p class="inv-acao-explica">' + esc(contexto) + '</p>'
                    + (acoes ? '<div class="inv-resultado-acoes">' + acoes + '</div>' : '')
                    + '</div>';
            }).join('');

            // Pedido em fila não é ausência de certidão. Sem esta lista, o alvo com pedido aberto
            // no tribunal aparecia como quem nunca pediu nada — e o usuário pedia (e pagava) de novo.
            if (pendentes.length) {
                html += '<div class="inv-secao"><div class="inv-secao-titulo">Pedidas, ainda não entregues</div>'
                    + pendentes.map(function (pedido) {
                        return linhaDl(pedido.tipo || 'Certidão', pedido.estado || '',
                            pedido.solicitado_em ? 'pedida em ' + pedido.solicitado_em : '');
                    }).join('')
                    + '<p class="inv-dica">O resultado entra sozinho quando a origem responder.</p></div>';
            }

            return html;
        }

        /**
         * O bem parou de ser uma linha de três palavras: o que a fonte publicou junto — cartório,
         * CNS, capital, CNAE, situação, data de entrada — e o quadro societário da empresa.
         */
        function blocoBens(bens, total) {
            var html = bens.map(function (bem) {
                var meta = [bem.tipo, bem.vinculo, bem.confianca, bem.onde, bem.medida,
                    bem.fonte_rotulo || tituloFonteFallback(bem.fonte)].filter(Boolean).join(' · ');
                var fatos = (bem.fatos || []).map(function (fato) {
                    return linhaDl(fato.label, fato.valor);
                }).join('');
                var socios = (bem.socios || []).map(function (socio) {
                    return linhaDl(socio.nome, socio.documento || '',
                        [socio.qualificacao, socio.desde ? 'desde ' + socio.desde : ''].filter(Boolean).join(' · '));
                }).join('');

                return '<div class="inv-acao"><div class="inv-acao-titulo">' + esc(bem.descricao) + '</div>'
                    + '<p class="inv-acao-explica">' + esc(meta) + '</p>'
                    + (fatos ? '<div class="inv-secao">' + fatos + '</div>' : '')
                    + (socios
                        ? '<div class="inv-secao"><div class="inv-secao-titulo">Quadro societário publicado</div>'
                            + socios
                            + '<p class="inv-dica is-limite">O CPF do sócio vem mascarado pela Receita; a máscara é o que '
                            + 'permite reconhecer a mesma pessoa em dois quadros.</p></div>'
                        : '')
                    + '</div>';
            }).join('');

            return html + rodapeParcial(bens.length, total, 'bens');
        }

        /**
         * De que LADO o alvo está, quanto vale a ação e o que andou nela.
         *
         * ⚠️ As movimentações são as últimas de CADA processo. O teto antigo era global, e um
         * processo movimentado engolia a cota inteira: dez andamentos de uma ação, nenhum das
         * outras onze.
         */
        function blocoProcessos(processos, movimentacoes) {
            var porProcesso = {};
            (movimentacoes || []).forEach(function (movimentacao) {
                (porProcesso[movimentacao.processo_id] = porProcesso[movimentacao.processo_id] || []).push(movimentacao);
            });

            return processos.map(function (processo) {
                var identificacao = [processo.tribunal, processo.grau ? processo.grau + 'º grau' : '', processo.area,
                    processo.classe].filter(Boolean).join(' · ');
                var situacao = [processo.ativo ? 'ativo' : 'baixado',
                    processo.monitorado ? 'monitorado' : 'não monitorado',
                    processo.valor ? 'valor da causa ' + processo.valor : '',
                    processo.distribuicao_em ? 'distribuído em ' + processo.distribuicao_em : ''].filter(Boolean).join(' · ');
                var partes = (processo.partes || []).map(function (parte) {
                    return linhaDl(parte.papel, parte.nomes);
                }).join('');
                var andamentos = (porProcesso[processo.id] || []).map(function (movimentacao) {
                    return linhaDl(movimentacao.data || '-', movimentacao.texto || movimentacao.tier || 'Movimentação');
                }).join('');

                return '<div class="inv-acao"><div class="inv-ficha-topo">'
                    + '<div class="inv-acao-titulo">' + esc(processo.numero || 'Processo') + '</div>'
                    + (processo.polo ? '<span class="inv-ficha-chip">' + esc(processo.polo) + '</span>' : '')
                    + '</div>'
                    + '<p class="inv-acao-explica">' + esc([identificacao, processo.assunto, processo.foro].filter(Boolean).join(' · ')) + '</p>'
                    + '<p class="inv-acao-explica">' + esc(situacao) + '</p>'
                    + (partes ? '<div class="inv-secao"><div class="inv-secao-titulo">Partes</div>' + partes + '</div>' : '')
                    + (andamentos ? '<div class="inv-secao"><div class="inv-secao-titulo">Últimas movimentações</div>' + andamentos + '</div>' : '')
                    + '</div>';
            }).join('');
        }

        /** Quanto este alvo já custou — o mesmo rateio do hub de consultas, nunca uma segunda conta. */
        function blocoGastoNoAlvo(gasto) {
            if (!gasto) { return ''; }

            return '<div class="inv-secao">'
                + linhaDl('Gasto neste alvo', gasto.rotulo + (gasto.rateado ? ' aprox.' : ''),
                    gasto.lotes + (gasto.lotes === 1 ? ' consulta paga' : ' consultas pagas'))
                + '</div>'
                + (gasto.rateado
                    ? '<p class="inv-dica">Aproximado: a cobrança é por LOTE, e algum destes lotes cobriu mais de um '
                        + 'participante, não existe custo por fonte no sistema.</p>'
                    : '');
        }

        /** "8 de 34": o teto do drawer é de leitura; a tela do assunto continua tendo a lista inteira. */
        function rodapeParcial(mostrados, total, nome) {
            if (!total || total <= mostrados) { return ''; }

            return '<p class="inv-dica">Mostrando ' + mostrados + ' de ' + total + ' ' + esc(nome)
                + ', os mais recentes.</p>';
        }

        function cartoesResultadosConsultas(resultados) {
            return resultados.map(function (resultado) {
                var badge = resultado.badge || {};
                var itens = (resultado.itens || []).map(function (item) {
                    return '<div class="inv-resultado-item"><span>' + esc(item.label) + '</span><strong>'
                        + esc(comDataBr(item.valor)) + '</strong></div>';
                }).join('');
                var listas = (resultado.listas || []).map(function (lista) {
                    var linhas = lista.linhas || [];
                    return '<div class="inv-resultado-lista"><span>' + esc(lista.titulo)
                        + (lista.total > linhas.length ? ' (' + lista.total + ')' : '') + '</span><ul>'
                        + linhas.map(function (linha) { return '<li>' + esc(linha) + '</li>'; }).join('')
                        + '</ul></div>';
                }).join('');
                var comprovante = '';

                if (resultado.comprovante_url) {
                    var atributosPreview = resultado.comprovante_local
                        ? ' data-preview-url="' + esc(resultado.comprovante_preview_url) + '"'
                            + ' data-download-url="' + esc(resultado.comprovante_url) + '"'
                            + ' data-preview-nome="' + esc(resultado.titulo) + '"'
                            + ' onclick="return window.abrirPreviewArquivo ? window.abrirPreviewArquivo(event, this) : true"'
                        : '';
                    comprovante = '<a class="inv-resultado-acao is-primaria" href="'
                        + esc(resultado.comprovante_preview_url || resultado.comprovante_url)
                        + '" target="_blank" rel="noopener noreferrer"' + atributosPreview + '>'
                        + esc(resultado.comprovante_rotulo || 'Ver comprovante') + '</a>';
                }

                return '<article class="inv-resultado" style="border-left-color: ' + esc(badge.hex || '#1e4679') + '">'
                    + '<div class="inv-resultado-topo"><strong>' + esc(resultado.titulo) + '</strong>'
                    + '<span style="background-color: ' + esc(badge.hex || '#1e4679') + '">'
                    + esc(badge.label || 'Resultado disponível') + '</span></div>'
                    + '<p class="inv-resultado-data">Consulta de ' + esc(formatarDataConsulta(resultado.consultado_em)) + '</p>'
                    + (itens ? '<div class="inv-resultado-itens">' + itens + '</div>' : '')
                    + listas
                    + (resultado.mensagem ? '<p class="inv-resultado-mensagem">' + esc(resultado.mensagem) + '</p>' : '')
                    + (resultado.comprovante_excluido ? '<p class="inv-resultado-arquivo-ausente">'
                        + esc(resultado.comprovante_excluido) + '</p>' : '')
                    + '<div class="inv-resultado-acoes">' + comprovante
                    + '<a class="inv-resultado-acao" href="' + esc(resultado.detalhes_url)
                    + '" data-link>Abrir consulta</a></div></article>';
            }).join('');
        }

        function blocoHistoricoConsultas(consultas) {
            return '<div class="inv-consultas">' + consultas.map(function (consulta) {
                    var estado = aparenciaStatusConsulta(consulta.status);
                    var fontes = (consulta.fontes_nomes || []).filter(Boolean);
                    var resultados = consulta.resultados || [];

                    // Compatibilidade com respostas anteriores ainda em cache: mesmo sem o nome
                    // resolvido pelo backend, nunca devolvemos o slug cru para a interface.
                    if (!fontes.length) {
                        fontes = (consulta.fontes || []).filter(Boolean).map(tituloFonteFallback);
                    }

                    if (!fontes.length) { fontes = ['Consulta cadastral']; }

                    return '<article class="inv-consulta">'
                        + '<span class="inv-consulta-ponto" style="background-color: ' + estado.cor + '" aria-hidden="true"></span>'
                        + '<div class="inv-consulta-topo">'
                        + '<span class="inv-consulta-status" style="background-color: ' + estado.fundo + '; color: '
                        + estado.texto + '; border-color: ' + estado.borda + '">' + esc(estado.rotulo) + '</span>'
                        + '<time class="inv-consulta-data">' + esc(formatarDataConsulta(consulta.consultado_em)) + '</time>'
                        + '</div>'
                        + (!resultados.length ? '<div class="inv-consulta-fontes">'
                            + fontes.map(function (fonte) {
                                return '<div class="inv-consulta-fonte">' + esc(fonte) + '</div>';
                            }).join('') + '</div>' : '')
                        + (resultados.length ? '<div class="inv-consulta-resultados">'
                            + cartoesResultadosConsultas(resultados) + '</div>' : '')
                        + '</article>';
                }).join('') + '</div>';
        }

        function aparenciaStatusConsulta(status) {
            var chave = String(status || '').toLowerCase();
            var estados = {
                sucesso: { rotulo: 'Concluída', cor: '#15803d', fundo: '#ecfdf5', texto: '#166534', borda: '#bbf7d0' },
                erro: { rotulo: 'Falhou', cor: '#dc2626', fundo: '#fef2f2', texto: '#b91c1c', borda: '#fecaca' },
                timeout: { rotulo: 'Tempo esgotado', cor: '#d97706', fundo: '#fffbeb', texto: '#92400e', borda: '#fde68a' },
                pendente: { rotulo: 'Em andamento', cor: '#2563eb', fundo: '#eff6ff', texto: '#1d4ed8', borda: '#bfdbfe' },
            };

            return estados[chave] || {
                rotulo: chave ? tituloFonteFallback(chave) : 'Sem status',
                cor: '#64748b', fundo: '#f8fafc', texto: '#475569', borda: '#cbd5e1',
            };
        }

        function formatarDataConsulta(valor) {
            var partes = String(valor || '').match(/^(\d{2})\/(\d{2})\/(\d{4})\s+(\d{2}:\d{2})$/);
            if (!partes) { return valor || 'Data não informada'; }

            var meses = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
            return Number(partes[1]) + ' ' + meses[Number(partes[2]) - 1] + ' ' + partes[3] + ' · ' + partes[4];
        }

        function formatarDataImovel(valor) {
            var texto = String(valor || '').trim();
            var iso = texto.match(/^(\d{4})-(\d{2})-(\d{2})/);
            if (iso) { return iso[3] + '/' + iso[2] + '/' + iso[1]; }

            return texto;
        }

        function tituloFonteFallback(chave) {
            return String(chave || '')
                .replace(/([a-z\d])([A-Z])/g, '$1 $2')
                .replace(/[_-]+/g, ' ')
                .replace(/\s+/g, ' ')
                .trim()
                .replace(/\b\w/g, function (letra) { return letra.toUpperCase(); });
        }

        /** @param {Array<[string, string, string?]>} linhas rótulo, valor e contexto opcional. */
        /**
         * Formulário da ficha no drawer. Cada campo guarda o valor de origem em `data-original` e o
         * envio leva só o que mudou: a rota grava exatamente as chaves recebidas, e um campo que o
         * usuário não tocou nunca deve sobrescrever o que a Receita preencheu.
         */
        function formularioUfNascimento(ficha, no, localizacao) {
            var sugeridas = localizacao.map(function (local) { return local.uf; })
                .filter(function (uf, indice, valores) { return valores.indexOf(uf) === indice; });
            var nomes = ficha.ufs_disponiveis || {};
            var opcoes = '<option value="">Selecione a UF</option>' + Object.keys(nomes).map(function (uf) {
                return '<option value="' + esc(uf) + '"' + (ficha.uf_nascimento === uf ? ' selected' : '') + '>'
                    + esc(uf + ' · ' + nomes[uf]) + '</option>';
            }).join('');
            return '<form class="inv-secao" data-inv-nascimento-form data-no-id="' + esc(no.id) + '"'
                + ' data-documento="' + esc(no.documento) + '" data-origem="manual" novalidate>'
                + (sugeridas.length ? '<p class="inv-dica">Escolha uma UF deduzida dos endereços:</p>'
                    + sugeridas.map(function (uf) {
                        return '<button type="button" class="inv-btn" data-inv-uf-sugestao="' + esc(uf) + '" style="margin:0 6px 6px 0">'
                            + esc(uf + ' · ' + (nomes[uf] || uf)) + '</button>';
                    }).join('') : '')
                + '<label class="inv-rotulo" for="inv-nascimento-uf">UF de nascimento · escolha manual</label>'
                + '<select class="inv-campo" id="inv-nascimento-uf" name="uf_nascimento" required>' + opcoes + '</select>'
                + '<p class="inv-dica" data-inv-nascimento-contexto>A UF só será registrada como nascimento quando você salvar.</p>'
                + '<p class="inv-erro" data-inv-ficha-erro role="alert" hidden></p>'
                + '<button type="submit" class="inv-btn inv-btn-primario" style="margin-top:10px">Salvar UF de nascimento</button>'
                + '</form>';
        }

        function blocoFichaEditavel(ficha, noId) {
            var no = st.porId[noId] || {};
            var campo = function (nome, rotulo, tipo, extra) {
                var id = 'inv-ficha-' + nome;
                var valor = ficha[nome] === null || ficha[nome] === undefined ? '' : String(ficha[nome]);

                return '<label class="inv-rotulo" for="' + id + '">' + esc(rotulo) + '</label>'
                    + '<input id="' + id + '" class="inv-campo" name="' + nome + '" type="' + (tipo || 'text') + '"'
                    + ' value="' + esc(valor) + '" data-original="' + esc(valor) + '"' + (extra || '') + '>';
            };

            return '<form class="inv-secao" data-inv-ficha-form data-no-id="' + esc(noId) + '"'
                + ' data-documento="' + esc(no.documento || '') + '" novalidate>'
                + campo('nome', ficha.pf ? 'Nome completo' : 'Razão social', 'text', ' maxlength="255"')
                + (ficha.pf ? '' : campo('nome_fantasia', 'Nome fantasia', 'text', ' maxlength="255"'))
                + (ficha.pf
                    ? campo('birthdate', 'Data de nascimento', 'date')
                        + campo('nome_mae', 'Nome da mãe', 'text', ' maxlength="200"')
                        + campo('uf_nascimento', 'UF de nascimento', 'text', ' maxlength="2" autocomplete="off"')
                    : '')
                + campo('telefone', 'Telefone', 'tel', ' maxlength="20"')
                + (ficha.tem_email ? campo('email', 'E-mail', 'email', ' maxlength="255"') : '')
                + campo('cep', 'CEP', 'text', ' maxlength="9" inputmode="numeric"')
                + campo('endereco', 'Endereço', 'text', ' maxlength="255"')
                + campo('numero', 'Número', 'text', ' maxlength="20"')
                + campo('complemento', 'Complemento', 'text', ' maxlength="100"')
                + campo('bairro', 'Bairro', 'text', ' maxlength="100"')
                + campo('municipio', 'Município', 'text', ' maxlength="100"')
                + campo('uf', ficha.pf ? 'UF do endereço' : 'UF', 'text', ' maxlength="2" autocomplete="off"')
                + '<p class="inv-dica">Vale para toda ficha deste documento na sua conta. Quando uma consulta '
                + 'da Receita trouxer o nome oficial, ele volta a valer.</p>'
                + '<p class="inv-erro" data-inv-ficha-erro hidden></p>'
                + '<button type="submit" class="inv-btn inv-btn-primario" style="margin-top:10px">Salvar ficha</button>'
                + '</form>';
        }

        /**
         * Pinta a ficha no espaço reservado acima de "Relações no quadro". Recolhida por padrão
         * (quem abre o drawer quer ler o alvo); aberta e com foco quando veio do atalho "Editar
         * ficha do cadastro" das reticências, ou aberta depois de salvar.
         */
        function pintarFichaEditavel(fichaEditavel, noId) {
            var slot = drawerCorpo ? drawerCorpo.querySelector('[data-inv-ficha-slot]') : null;
            var pedido = st.fichaAbrir && st.fichaAbrir.no === noId ? st.fichaAbrir : null;

            if (!slot) { return; }

            st.fichaAbrir = null;

            if (!fichaEditavel) {
                // Sem ficha só se avisa a quem PEDIU para editar: no drawer comum, um grupo vazio
                // seria ruído.
                slot.innerHTML = pedido
                    ? '<div class="inv-aviso">Este documento ainda não está no seu cadastro. '
                        + 'Guarde o nó para poder editar a ficha.</div>'
                    : '';
                slot.hidden = !pedido;
                return;
            }

            slot.innerHTML = grupoDetalhe('Ficha no seu cadastro', null, blocoFichaEditavel(fichaEditavel, noId), !!pedido);
            slot.hidden = false;

            if (pedido && pedido.focar) {
                var primeiro = slot.querySelector('input[name]');
                slot.scrollIntoView({ block: 'start', behavior: 'smooth' });
                if (primeiro) { primeiro.focus({ preventScroll: true }); }
            }
        }

        function ligarFichaEditavelDelegada() {
            if (!drawerCorpo || drawerCorpo.dataset.invFicha) { return; }

            drawerCorpo.dataset.invFicha = '1';
            drawerCorpo.addEventListener('click', function (ev) {
                var sugestao = ev.target.closest('[data-inv-uf-sugestao]');
                if (!sugestao) { return; }
                var form = sugestao.closest('[data-inv-nascimento-form]');
                form.querySelector('select').value = sugestao.getAttribute('data-inv-uf-sugestao');
                form.querySelector('select').classList.remove('is-erro');
                form.querySelector('[data-inv-ficha-erro]').hidden = true;
                form.dataset.origem = 'endereco_confirmado';
                form.querySelector('[data-inv-nascimento-contexto]').textContent = 'Você selecionou uma UF de endereço. Salve para registrá-la como UF de nascimento.';
            });
            drawerCorpo.addEventListener('change', function (ev) {
                var form = ev.target.closest('[data-inv-nascimento-form]');
                if (!form || ev.target.name !== 'uf_nascimento') { return; }
                ev.target.classList.remove('is-erro');
                form.querySelector('[data-inv-ficha-erro]').hidden = true;
                form.dataset.origem = 'manual';
                form.querySelector('[data-inv-nascimento-contexto]').textContent = 'A UF escolhida será registrada como informada manualmente por você.';
            });
            drawerCorpo.addEventListener('submit', async function (ev) {
                var form = ev.target && ev.target.closest ? ev.target.closest('[data-inv-ficha-form], [data-inv-nascimento-form]') : null;

                if (!form) { return; }

                ev.preventDefault();

                var erro = form.querySelector('[data-inv-ficha-erro]');
                var botao = form.querySelector('button[type="submit"]');
                var corpo = { documento: form.getAttribute('data-documento') };
                var mudou = false;
                var tokenFicha = inspetorToken;

                var nascimento = form.hasAttribute('data-inv-nascimento-form');
                form.querySelectorAll('input[name], select[name]').forEach(function (input) {
                    input.classList.remove('is-erro');
                    var valor = input.value.trim();

                    if (nascimento || valor !== (input.getAttribute('data-original') || '').trim()) {
                        corpo[input.name] = valor;
                        mudou = true;
                    }
                });

                erro.hidden = true;
                if (nascimento) {
                    if (!corpo.uf_nascimento) {
                        erro.textContent = 'Selecione uma UF de nascimento antes de salvar.';
                        erro.hidden = false;
                        return;
                    }
                    corpo.uf_nascimento_origem = form.dataset.origem;
                }

                if (!mudou) {
                    erro.textContent = 'Nada mudou na ficha.';
                    erro.hidden = false;
                    return;
                }

                // Apagar o nome deixaria a ficha sem identidade: o servidor ignora, a tela avisa.
                if (Object.prototype.hasOwnProperty.call(corpo, 'nome') && corpo.nome === '') {
                    erro.textContent = 'O nome não pode ficar vazio.';
                    erro.hidden = false;
                    return;
                }

                botao.disabled = true;

                try {
                    await postJson('/app/investigacao/' + st.id + '/ficha', corpo);
                    if (sinal.aborted || tokenFicha !== inspetorToken || !form.isConnected) { return; }
                    status(nascimento ? 'UF de nascimento salva' : 'ficha salva');

                    var noId = form.getAttribute('data-no-id');
                    // A ficha mora no espaço acima das relações, fora da caixa remota: procurar
                    // a caixa pelo drawer, não por `closest` do formulário.
                    var caixa = drawerCorpo ? drawerCorpo.querySelector('[data-informacoes-remotas]') : null;
                    // O card mostra o nome da ficha: redesenhar a rede é o que troca o rótulo.
                    await recarregar();

                    if (caixa && caixa.isConnected && drawerCorpo && st.porId[noId]) {
                        if (!nascimento) { st.fichaAbrir = { no: noId, focar: false }; }
                        carregarInformacoes(st.porId[noId], drawerCorpo);
                    }
                } catch (e) {
                    if (sinal.aborted || tokenFicha !== inspetorToken || !form.isConnected) { return; }
                    var campos = (e.dados && e.dados.errors) || {};

                    Object.keys(campos).forEach(function (nome) {
                        var input = form.querySelector('[name="' + nome + '"]');
                        if (input) { input.classList.add('is-erro'); }
                    });
                    erro.textContent = e.message;
                    erro.hidden = false;
                    botao.disabled = false;
                }
            });
        }

        function blocoDossie(titulo, linhas) {
            return '<div class="inv-secao">' + (titulo ? '<div class="inv-secao-titulo">' + esc(titulo) + '</div>' : '')
                + linhas.map(function (linha) {
                    return linhaDl(linha[0], linha[1], linha[2]);
                }).join('')
                + '</div>';
        }

        function iconeGrupoDetalhe(titulo) {
            var chave = String(titulo || '').toLocaleLowerCase('pt-BR');
            if (chave.indexOf('relaç') !== -1 || chave.indexOf('relacionad') !== -1) { return ICONES.empresa; }
            if (chave.indexOf('certid') !== -1 || chave.indexOf('anota') !== -1) { return ICONES.nota; }
            if (chave.indexOf('seu cadastro') !== -1) { return ICONES.detalhes; }
            if (chave.indexOf('consulta') !== -1 || chave.indexOf('cadastr') !== -1) { return ICONES.buscar; }
            if (chave.indexOf('bem') !== -1) { return ICONES.bem; }
            if (chave.indexOf('process') !== -1 || chave.indexOf('movimenta') !== -1) { return ICONES.ligar; }
            return ICONES.detalhes;
        }

        /**
         * Fantasma de carregamento.
         *
         * 🔴 O painel abria com UMA LINHA de texto cinza ("carregando o que dá para consultar…")
         * e, um segundo depois, saltava para três cartões de fonte. O salto de altura a cada
         * abertura do drawer é o que fazia a espera parecer engasgo. O fantasma tem a mesma
         * silhueta do que vem: quando o dado chega, nada muda de lugar.
         *
         * O bloco visual é `aria-hidden` (retângulo cinza não se lê) e a frase viva vai num
         * `role="status"` ao lado — quem usa leitor de tela ouve "carregando…", não 12 divs.
         *
         * @param {number} quantidade Quantos fantasmas — o número típico da resposta real.
         * @param {string} nota       O que está sendo esperado, em minúscula.
         * @param {string} [variante] 'grupo' para a silhueta das seções recolhíveis do dossiê.
         */
        function esqueletoCarregando(quantidade, nota, variante) {
            var larguras = ['72%', '58%', '66%', '80%'];
            var subLarguras = ['44%', '52%', '38%', '48%'];
            var classe = variante === 'grupo' ? ' is-grupo' : '';
            var html = '<div class="inv-esqueleto" aria-hidden="true">';

            for (var i = 0; i < quantidade; i++) {
                html += '<div class="inv-esqueleto-cartao' + classe + '">'
                    + '<span class="inv-esqueleto-marca"></span>'
                    + '<span class="inv-esqueleto-texto">'
                    + '<span class="inv-esqueleto-linha" style="width:' + larguras[i % larguras.length] + '"></span>'
                    + '<span class="inv-esqueleto-linha" style="width:' + subLarguras[i % subLarguras.length]
                    + ';height:7px"></span>'
                    + '</span></div>';
            }

            return html + '</div>'
                + '<p class="inv-esqueleto-nota" role="status">'
                + '<span class="inv-spinner" aria-hidden="true"></span>' + esc(nota) + '</p>';
        }

        function grupoDetalhe(titulo, total, corpo, aberto) {
            var contagem = total === null || total === undefined
                ? ''
                : '<span class="inv-detalhe-contagem">' + Number(total || 0) + '</span>';
            return '<details class="inv-detalhe"' + (aberto ? ' open' : '') + '>'
                + '<summary><span class="inv-detalhe-icone" aria-hidden="true">' + iconeGrupoDetalhe(titulo)
                + '</span><span class="inv-detalhe-nome">' + esc(titulo) + '</span>' + contagem + '</summary>'
                + '<div class="inv-detalhe-corpo">' + corpo + '</div></details>';
        }

        // Anatomia compartilhada por toda oferta de consulta no drawer: ações do documento e
        // aprofundamentos de um imóvel usam a mesma marca local, fallback e badge de cobertura.
        function monogramaAcao(acao) {
            var titulo = String(acao.titulo || '').trim();
            var sigla = titulo.match(/^([A-ZÀ-ÖØ-Þ]{2,})\b/);
            if (sigla) { return sigla[1].slice(0, 4); }

            var ignoradas = ['de', 'da', 'do', 'das', 'dos', 'e', 'em', 'a', 'o'];
            // Pontuação fora antes da inicial: sem isto "Protestos Nacionais (IEPTB)" virava
            // o monograma "PN(" — o parêntese é o primeiro caractere da terceira palavra.
            var iniciais = titulo.split(/[\s\-—/]+/).map(function (palavra) {
                return palavra.replace(/[^A-Za-zÀ-ÖØ-öø-ÿ]/g, '');
            }).filter(function (palavra) {
                return palavra && ignoradas.indexOf(palavra.toLowerCase()) === -1;
            }).slice(0, 3).map(function (palavra) { return palavra.charAt(0).toUpperCase(); }).join('');

            return iniciais || 'OD';
        }

        function marcaAcao(acao) {
            var monograma = monogramaAcao(acao);
            var logo = String(acao.orgao_logo || '').replace(/^\/+/, '');
            var nome = acao.orgao_nome || acao.titulo || 'Fonte da consulta';
            var fundo = /^#[0-9a-f]{6}$/i.test(String(acao.orgao_logo_fundo || ''))
                ? String(acao.orgao_logo_fundo)
                : '#ffffff';

            return '<span class="inv-acao-marca" title="' + esc(nome) + '" aria-label="' + esc(nome) + '">'
                + '<span class="inv-acao-monograma">' + esc(monograma) + '</span>'
                + (logo ? '<img class="inv-acao-logo" style="background-color:' + fundo + '" src="/' + esc(logo) + '" alt="" loading="lazy" decoding="async">' : '')
                + '</span>';
        }

        // Mesmos painéis pesquisáveis usados pelo catálogo de Consultas. A chave vem das
        // `especificidades[].modal` do catálogo; a allowlist impede executar nome de função vindo
        // do payload e explicita a diferença entre cobertura por UF e por município.
        var PAINEIS_COBERTURA = {
            onr_previa: { fn: 'abrirCoberturaPrevia' },
            onr_matricula: { fn: 'abrirCoberturaOnr', arg: 'matricula' },
            onr_certidao: { fn: 'abrirCoberturaOnr', arg: 'certidao' },
        };

        function badgesCobertura(acao) {
            var badges = (acao.coberturas || []).filter(function (cobertura) {
                return cobertura && PAINEIS_COBERTURA[cobertura.modal];
            });

            if (!badges.length) { return ''; }

            return '<div class="inv-coberturas">' + badges.map(function (cobertura) {
                return '<button type="button" class="inv-cobertura-btn" data-inv-cobertura="'
                    + esc(cobertura.modal) + '" aria-haspopup="dialog" title="' + esc(cobertura.texto || '') + '" '
                    + 'style="background-color:var(--ui-surface-muted);color:var(--ui-text-soft);border-color:var(--ui-border)">'
                    + '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">'
                    + '<circle cx="11" cy="11" r="6.5" stroke-width="1.8"></circle>'
                    + '<path d="m16 16 4 4" stroke-width="1.8" stroke-linecap="round"></path></svg>'
                    + esc(cobertura.rotulo || 'Ver cobertura') + '</button>';
            }).join('') + '</div>';
        }

        function ligarRecursosAcao(conteiner) {
            conteiner.querySelectorAll('.inv-acao-logo').forEach(function (imagem) {
                function usarFallback() { imagem.hidden = true; }
                imagem.addEventListener('error', usarFallback, { once: true });
                if (imagem.complete && imagem.naturalWidth === 0) { usarFallback(); }
            });

            conteiner.querySelectorAll('[data-inv-cobertura]').forEach(function (botao) {
                botao.addEventListener('click', function (evento) {
                    evento.preventDefault();
                    evento.stopPropagation();
                    var painel = PAINEIS_COBERTURA[botao.getAttribute('data-inv-cobertura')];
                    var abrir = painel && window[painel.fn];

                    if (typeof abrir !== 'function') { return; }
                    if (painel.arg) { abrir(painel.arg); } else { abrir(); }
                });
            });
        }

        // ── Ações do nó ──────────────────────────────────────────────────────

        async function carregarAcoes(no) {
            var caixa = document.getElementById('inv-acoes');
            if (!caixa) { return; }
            var token = inspetorToken;
            function atual() {
                return !sinal.aborted && token === inspetorToken && inspetorNo === no.id
                    && st.selecionado === no.id && caixa.isConnected && caixa.dataset.invNo === no.id;
            }

            try {
                var parametro = no.documento
                    ? 'documento=' + encodeURIComponent(no.documento)
                    : 'no_id=' + encodeURIComponent(no.id);
                var resposta = await fetch('/app/investigacao/' + st.id + '/acoes?' + parametro, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: sinal,
                });
                var dados = await resposta.json();

                if (!resposta.ok || dados.success === false) {
                    throw new Error(dados.error || 'Não foi possível carregar as ações.');
                }

                if (!atual()) { return; }

                pintarAcoes(no, dados);

                // Documento pago e ainda em fila NÃO depende de quem abriu o painel: quem pediu a
                // certidão ontem precisa reencontrar o horário prometido ao reabrir o nó hoje. Vai
                // sem `await` porque a lista de fontes não deve esperar por ele.
                carregarPedidos(no);
            } catch (e) {
                if (!atual()) { return; }
                caixa.innerHTML = '<p class="inv-erro" role="alert">' + esc(e.message) + '</p>'
                    + '<button type="button" class="inv-btn" data-inv-reler-acoes>Tentar novamente</button>';
                caixa.querySelector('[data-inv-reler-acoes]').addEventListener('click', function () {
                    carregarAcoes(no);
                }, { signal: sinal });
            }
        }

        // ── Fases do painel do nó ────────────────────────────────────────────
        //
        // O painel do nó deixou de ser uma lista de botões que cobram no clique. São TRÊS fases —
        // as mesmas de `/app/consultas`, encolhidas para os 380 px do drawer:
        //
        //   1. escolher   — os cards de fonte, com preço e estado;
        //   2. parâmetros — os campos que a fonte exige, digitados AQUI. Antes esta fase não
        //                   existia: a fonte que pedia matrícula, UF ou nome da mãe virava um link
        //                   para `/app/consultas`, e quem clicava perdia o nó selecionado e a rede
        //                   rolada. Metade do catálogo era inalcançável de dentro do quadro;
        //   3. confirmar  — o que vai ser pedido, com quais parâmetros e por quanto.
        //
        // Depois delas o painel vira ACOMPANHAMENTO: barra de progresso enquanto o lote roda e,
        // quando a fonte entrega documento assíncrono, o card de espera com contador.
        //
        // 🔴 A fase 3 não é cerimônia. O clique passou a poder gastar parâmetro digitado à mão
        // (matrícula, ordinal do cartório, UF), e parâmetro errado na origem volta 606/607
        // FATURADO — em cartório, emolumento que não é estornado. Ver campos e valor juntos, uma
        // vez, é o que separa o erro de digitação do débito.
        //
        // O registro dos campos (rótulo, tipo, máscara, janela das datas) é o MESMO de
        // `/app/consultas`: `window.CamposConsulta`, carregado pelo layout. Duas cópias
        // divergiriam numa máscara, e é a origem que cobra a diferença.

        var REGISTRO_CAMPOS = window.CamposConsulta || null;

        /** Fonte de cartório: o município do campo vem de lista, não de digitação livre. */
        var FONTES_CARTORIO_DRAWER = ['registradores_certidao', 'registradores_matricula'];

        /** Municípios já buscados nesta abertura: `UF|fonte` -> lista. A lista é pública e estática. */
        var municipiosDrawer = {};

        function faseDo(no) {
            return st.fases[no.id] || null;
        }

        function definirFase(no, fase) {
            if (fase) { st.fases[no.id] = fase; } else { delete st.fases[no.id]; }
            var dados = st.acoesDados[no.id];
            if (dados) { pintarAcoes(no, dados); }
        }

        /**
         * Preço e rótulo do botão, na forma única da tela: efetivo zero é sempre "Incluso".
         *
         * 🔴 Fonte já entregue para este documento vira "Consultar novamente". O botão dizia
         * "Consultar" para sempre, e o resultado é o histórico da conta: o MESMO CNPJ com as
         * MESMAS oito fontes pagas em três lotes dentro de uma hora, porque nada na tela separava
         * "ainda não fiz" de "já está pronto".
         */
        function custoDaAcao(acao) {
            var repetir = !!acao.ja_consultada;
            var rotulo = usaCota(acao) ? (acao.cota.cartorio ? 'Só emolumentos' : 'Usar cota') : precoPlanoTexto(acao);

            return {
                precoHtml: precoPlanoHtml(acao),
                botao: acao.botao || (repetir ? 'Consultar novamente · ' : 'Consultar · ') + rotulo,
            };
        }

        /**
         * O que a fase 2 precisa perguntar por esta ação.
         *
         * `requisitos_faltantes` já vem descontado do perfil PF da conta pelo servidor — a fonte
         * que só pedia nascimento e já tem nascimento não abre formulário nenhum.
         */
        function requisitosDaAcao(acao) {
            return acao.requisitos_faltantes || acao.requisitos_acao || acao.requisitos_pf || [];
        }

        function acaoExigeFase2(acao) {
            return requisitosDaAcao(acao).length > 0 || !!acao.exige_finalidade_sensivel;
        }

        // ── Fase 2: os parâmetros ────────────────────────────────────────────

        /**
         * Um campo do formulário, desenhado a partir da definição compartilhada.
         *
         * Sem definição o campo vira texto livre com o rótulo legível da chave: fonte nova que peça
         * parâmetro ainda não catalogado continua executável daqui, e o validador do servidor
         * segue sendo a guarda real.
         */
        function campoParametro(chave, valor) {
            var def = (REGISTRO_CAMPOS && REGISTRO_CAMPOS.definicaoDe(chave)) || null;
            var rotulo = def ? def.label : rotuloRequisito(chave);
            var idCampo = 'inv-par-' + String(chave).replace(/[^a-z0-9_-]/gi, '');
            var html = '<div class="inv-param">'
                + '<label class="inv-rotulo" for="' + idCampo + '">' + esc(rotulo) + '</label>';

            if (def && def.opcoes) {
                html += '<select id="' + idCampo + '" class="inv-campo" data-inv-param="' + esc(chave) + '">';
                def.opcoes.forEach(function (op) {
                    html += '<option value="' + esc(op.valor) + '"'
                        + (String(valor || '') === String(op.valor) ? ' selected' : '') + '>'
                        + esc(op.label) + '</option>';
                });
                html += '</select>';
            } else if (def && def.tipo === 'date') {
                // Janela civil no próprio input: `<input type="date">` dispara `change` com o ano
                // ainda pela metade (`0002-04-08`), e essa data parcial virava 608 FATURADO.
                html += '<input id="' + idCampo + '" type="date" class="inv-campo" '
                    + 'data-inv-param="' + esc(chave) + '" '
                    + 'min="' + esc((REGISTRO_CAMPOS && REGISTRO_CAMPOS.DATA_MINIMA) || '1900-01-01') + '" '
                    + 'max="' + esc(hojeIso()) + '" value="' + esc(valor || '') + '">';
            } else if (def && def.tipo === 'number') {
                html += '<input id="' + idCampo + '" type="number" class="inv-campo" '
                    + 'data-inv-param="' + esc(chave) + '" '
                    + (def.min ? 'min="' + esc(def.min) + '" ' : '')
                    + (def.max ? 'max="' + esc(typeof def.max === 'function' ? def.max() : def.max) + '" ' : '')
                    + 'value="' + esc(valor || '') + '">';
            } else {
                var lista = def && def.controle === 'uf' ? 'inv-ufs' : null;
                if (chave === 'imovel_municipio' || chave === 'municipio' || chave === 'municipio_sede') {
                    lista = 'inv-municipios-' + esc(chave);
                }
                // O cartório também tem lista: é o ordinal do RI do município escolhido, e
                // adivinhá-lo protocola no cartório errado — emolumento que não estorna. Prefixo
                // próprio para não colidir com o datalist de município do mesmo drawer.
                if (chave === 'imovel_cartorio') {
                    lista = 'inv-cartorios-' + esc(chave);
                }
                html += '<input id="' + idCampo + '" type="text" class="inv-campo" '
                    + 'data-inv-param="' + esc(chave) + '" '
                    + (def && def.mascara ? 'data-inv-mascara="' + esc(def.mascara) + '" ' : '')
                    + (def && def.maxLength ? 'maxlength="' + esc(def.maxLength) + '" ' : '')
                    + (def && def.inputMode ? 'inputmode="' + esc(def.inputMode) + '" ' : '')
                    + (def && def.placeholder ? 'placeholder="' + esc(def.placeholder) + '" ' : '')
                    + (lista ? 'list="' + lista + '" ' : '')
                    + 'autocomplete="off" value="' + esc(valor || '') + '">';
                if (lista) { html += '<datalist id="' + lista + '"></datalist>'; }
            }

            return html + '<p class="inv-erro" data-inv-param-erro="' + esc(chave) + '" hidden></p></div>';
        }

        function painelParametros(no, dados, fase) {
            var acao = fase.acao;
            var requisitos = requisitosDaAcao(acao);
            var html = '<div class="inv-fase-topo">'
                + '<button type="button" class="inv-fase-voltar" data-inv-fase-voltar>← Voltar</button>'
                + '<span class="inv-fase-passo">Passo 2 de 3</span>'
                + '</div>'
                + '<div class="inv-secao-titulo">' + esc(acao.titulo) + '</div>'
                + '<p class="inv-dica">Estes dados vão para a origem exatamente como forem digitados. '
                + 'Erro de digitação em fonte paga é chamada cobrada sem resposta útil.</p>';

            requisitos.forEach(function (chave) {
                html += campoParametro(chave, fase.valores[chave]);
            });

            // 🔴 Documento de identidade (RG × CIN): `requisitos_faltantes` achata os dois campos
            // como se fossem obrigatórios JUNTOS — sem esta nota, o formulário pediria RG e CIN
            // lado a lado com o mesmo peso, e o usuário preencheria os dois à toa (ou travaria
            // achando que falta o segundo). Espelha a mesma nota de `consulta-fontes.js`.
            var gruposDocTexto = [];
            (acao.requisitos_pf_alternativos || []).forEach(function (grupo) {
                var texto = grupo.map(function (chave) {
                    var def = (REGISTRO_CAMPOS && REGISTRO_CAMPOS.definicaoDe(chave)) || null;

                    return def ? def.label : rotuloRequisito(chave);
                }).join(' + ');
                if (gruposDocTexto.indexOf(texto) === -1) gruposDocTexto.push(texto);
            });
            if (gruposDocTexto.length) {
                html += '<p class="inv-dica">Documento de identidade: informe '
                    + esc(gruposDocTexto.join(' OU ')) + ', não precisa preencher os dois.</p>';
            }

            if (acao.exige_finalidade_sensivel) {
                // Dado sensível (LGPD art. 11): a base legal é do sistema, a finalidade é declarada
                // por quem consulta e fica na trilha de auditoria do lote. O campo morava só no
                // painel de consultas — por isso antecedentes e mandados eram inalcançáveis daqui.
                html += '<div class="inv-param">'
                    + '<label class="inv-rotulo" for="inv-par-finalidade">Motivo da consulta</label>'
                    + '<textarea id="inv-par-finalidade" class="inv-campo inv-campo-area" rows="3" '
                    + 'data-inv-finalidade placeholder="Escreva ou use um atalho abaixo">'
                    + esc(fase.finalidade || '') + '</textarea>'
                    + '<p class="inv-dica">Dado sensível: a lei exige finalidade declarada (LGPD art. 11). '
                    + 'Ela é guardada com o pedido.</p>'
                    + '<p class="inv-erro" data-inv-param-erro="finalidade" hidden></p>'
                    + '</div>';
            }

            html += '<button type="button" class="inv-btn inv-btn-primario inv-acao-btn" data-inv-fase-avancar>'
                + 'Revisar e confirmar</button>';

            return html;
        }

        /** Aplica máscara, valida e devolve `{ ok, valores, finalidade }` da fase 2. */
        function colherParametros(caixa, acao, fase) {
            var valores = {};
            var ok = true;
            var UFS = (REGISTRO_CAMPOS && REGISTRO_CAMPOS.UFS) || [];

            function reprovar(chave, mensagem) {
                var alvo = caixa.querySelector('[data-inv-param-erro="' + chave + '"]');
                if (alvo) { alvo.textContent = mensagem; alvo.hidden = false; }
                ok = false;
            }

            caixa.querySelectorAll('[data-inv-param]').forEach(function (campo) {
                var chave = campo.getAttribute('data-inv-param');
                var valor = String(campo.value || '').trim();
                var def = (REGISTRO_CAMPOS && REGISTRO_CAMPOS.definicaoDe(chave)) || null;
                var erro = caixa.querySelector('[data-inv-param-erro="' + chave + '"]');
                if (erro) { erro.hidden = true; }

                if (valor === '') {
                    reprovar(chave, 'Preencha ' + (def ? def.label.toLowerCase() : rotuloRequisito(chave)) + '.');
                    return;
                }

                // 🔴 As recusas locais existem porque cada uma delas, passando, vira chamada PAGA
                // na origem: data parcial volta 608, sigla inexistente volta 606/607, "1º RI" no
                // lugar de "1" protocola no cartório errado (emolumento não estornável) e placa
                // fora do padrão gasta a consulta do plano do bot para receber "não encontrado".
                if (def && def.tipo === 'date' && REGISTRO_CAMPOS && !REGISTRO_CAMPOS.dataCivilValida(valor)) {
                    reprovar(chave, 'Data inválida, use uma data real, entre 1900 e hoje.');
                    return;
                }

                // ⚠️ UF e cartório eram DUAS checagens escritas à mão aqui, e a vitrine tinha as
                // suas — divergir entre as telas é a mesma consulta sendo aceita numa e recusada
                // noutra. Quem valida agora é o registro compartilhado, o mesmo que desenha o
                // campo; regra nova entra lá e vale nos dois lugares.
                var problema = REGISTRO_CAMPOS && REGISTRO_CAMPOS.validarCampo
                    ? REGISTRO_CAMPOS.validarCampo(chave, valor)
                    : '';
                if (problema !== '') {
                    reprovar(chave, problema);
                    return;
                }

                valores[chave] = valor;
            });

            var finalidade = '';
            var campoFinalidade = caixa.querySelector('[data-inv-finalidade]');
            if (campoFinalidade) {
                finalidade = String(campoFinalidade.value || '').trim();
                var erroFin = caixa.querySelector('[data-inv-param-erro="finalidade"]');
                if (erroFin) { erroFin.hidden = true; }
                if (finalidade.length < FINALIDADE_MIN) {
                    reprovar('finalidade', 'Descreva a finalidade em pelo menos '
                        + FINALIDADE_MIN + ' caracteres.');
                }
            }

            return { ok: ok, valores: valores, finalidade: finalidade || fase.finalidade || '' };
        }

        /** Liga máscara de digitação e a cascata UF → município da fase 2. */
        function ligarCamposParametros(caixa, acao, fase) {
            var MASCARAS = (REGISTRO_CAMPOS && REGISTRO_CAMPOS.MASCARAS) || {};
            var UFS = (REGISTRO_CAMPOS && REGISTRO_CAMPOS.UFS) || [];

            var listaUf = caixa.querySelector('#inv-ufs');
            if (listaUf) {
                listaUf.innerHTML = UFS.map(function (sigla) {
                    return '<option value="' + sigla + '"></option>';
                }).join('');
            }

            // Máscara + aviso ao vivo. Antes daqui o drawer só mascarava, e o problema do valor só
            // aparecia ao clicar em Consultar — a mesma distância entre o erro e o input que a
            // vitrine tinha. Placa é o caso que motivou: `AT01C35` (zero no lugar de letra) era
            // recusado sem dizer QUAL caractere estava errado, e o usuário reescrevia igual.
            caixa.querySelectorAll('[data-inv-param]').forEach(function (campo) {
                var chave = campo.getAttribute('data-inv-param');
                var fn = MASCARAS[campo.getAttribute('data-inv-mascara')];
                var erro = caixa.querySelector('[data-inv-param-erro="' + chave + '"]');

                campo.addEventListener('input', function () {
                    if (fn) {
                        var antes = campo.value;
                        // Só reescreve quando a máscara REALMENTE mudou o texto: reatribuir `value`
                        // a cada tecla fecha a lista de sugestões do navegador (foi o que impedia o
                        // autocomplete de município de abrir na vitrine).
                        var depois = fn(antes);
                        if (antes !== depois) {
                            var pos = campo.selectionStart;
                            campo.value = depois;
                            if (pos !== null) {
                                var delta = depois.length - antes.length;
                                campo.setSelectionRange(pos + delta, pos + delta);
                            }
                        }
                    }

                    if (!erro) { return; }

                    var problema = REGISTRO_CAMPOS && REGISTRO_CAMPOS.validarCampo
                        ? REGISTRO_CAMPOS.validarCampo(chave, campo.value)
                        : '';
                    erro.textContent = problema;
                    erro.hidden = problema === '';
                    campo.style.borderColor = problema === '' ? '' : 'var(--ui-tint-amber-border)';
                });
            });

            // Cascata do cartório: o município vai como TEXTO para o portal do ONR. Digitado
            // errado, a cotação não acha nada e a fonte fica indisponível DEPOIS do checkout.
            // Escolher de uma lista mata a classe inteira de erro; sem lista o campo continua
            // livre e o gate de preço do servidor segue impedindo a venda sem cotação.
            var chaveFonte = (acao.chaves || [])[0] || '';
            if (FONTES_CARTORIO_DRAWER.indexOf(chaveFonte) === -1) { return; }

            var campoUf = caixa.querySelector('[data-inv-param="imovel_uf"]');
            var listaMunicipios = caixa.querySelector('#inv-municipios-imovel_municipio');
            if (!campoUf || !listaMunicipios) { return; }

            function carregar() {
                var uf = String(campoUf.value || '').toUpperCase();
                if (uf.length !== 2) { return; }
                var chave = uf + '|' + chaveFonte;

                if (municipiosDrawer[chave]) { pintar(municipiosDrawer[chave]); return; }

                fetch('/app/consulta/nova/fontes/municipios-cartorio?uf=' + encodeURIComponent(uf)
                    + '&fonte=' + encodeURIComponent(chaveFonte), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                }).then(function (r) { return r.json(); }).then(function (d) {
                    var lista = (d && d.municipios) || [];
                    // Só cacheia lista NÃO vazia: um 429 do throttle devolve `[]`, e array vazio é
                    // truthy — ficaria cacheado e a UF nunca mais abriria nesta sessão.
                    if (lista.length) { municipiosDrawer[chave] = lista; }
                    pintar(lista);
                }).catch(function () { pintar([]); });
            }

            function pintar(lista) {
                listaMunicipios.innerHTML = (lista || []).map(function (m) {
                    var nome = typeof m === 'string' ? m : (m.nome || m.municipio || '');
                    return nome ? '<option value="' + esc(nome) + '"></option>' : '';
                }).join('');
            }

            campoUf.addEventListener('change', carregar);
            campoUf.addEventListener('blur', carregar);
            if (String(campoUf.value || '').length === 2) { carregar(); }

            // Segundo degrau da mesma cascata: escolhido o município, listar os cartórios dele com
            // o ORDINAL que o pedido recebe. Sem isto o drawer repetia na íntegra o defeito que o
            // autocomplete de município resolveu no campo ao lado — só que num campo cujo erro é
            // mais caro, porque cartório errado ENTREGA um documento (o de outro imóvel).
            var campoMunicipio = caixa.querySelector('[data-inv-param="imovel_municipio"]');
            var listaCartorios = caixa.querySelector('#inv-cartorios-imovel_cartorio');
            var campoCartorio = caixa.querySelector('[data-inv-param="imovel_cartorio"]');
            if (!campoMunicipio || !listaCartorios || !campoCartorio) { return; }

            var cartoriosEmVoo = '';

            function carregarCartorios() {
                var uf = String(campoUf.value || '').toUpperCase();
                var municipio = String(campoMunicipio.value || '').trim();

                if (uf.length !== 2 || municipio === '') { pintarCartorios([]); return; }

                var pedido = uf + '|' + municipio + '|' + chaveFonte;
                if (pedido === cartoriosEmVoo) { return; }
                cartoriosEmVoo = pedido;

                fetch('/app/consulta/nova/fontes/cartorios-cartorio?uf=' + encodeURIComponent(uf)
                    + '&municipio=' + encodeURIComponent(municipio)
                    + '&fonte=' + encodeURIComponent(chaveFonte), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                }).then(function (r) { return r.json(); }).then(function (d) {
                    if (pedido !== cartoriosEmVoo) { return; }
                    pintarCartorios((d && d.cartorios) || []);
                // Falha volta ao texto livre: 429, portal mudo e município sem cobertura são todos
                // "não sei", e "não sei" não pode virar "você não pode comprar".
                }).catch(function () {
                    if (pedido !== cartoriosEmVoo) { return; }
                    pintarCartorios([]);
                });
            }

            function pintarCartorios(lista) {
                // `value` é o ordinal (o que o pedido recebe); o rótulo do dropdown do ONR vai no
                // texto da opção. Assim a validação de `imovel_cartorio` segue valendo intacta.
                listaCartorios.innerHTML = (lista || []).map(function (c) {
                    return '<option value="' + esc(String(c.numero)) + '">' + esc(c.rotulo || '') + '</option>';
                }).join('');
                campoCartorio.placeholder = (lista || []).length ? 'Escolha da lista' : '1 = 1º RI';
            }

            campoMunicipio.addEventListener('change', carregarCartorios);
            campoMunicipio.addEventListener('blur', carregarCartorios);
            campoUf.addEventListener('change', carregarCartorios);
            if (String(campoMunicipio.value || '').trim() !== '') { carregarCartorios(); }
        }

        // ── Fase 3: a confirmação ────────────────────────────────────────────

        function painelConfirmacao(no, dados, fase) {
            var acao = fase.acao;
            var custo = custoDaAcao(acao);
            var alvo = dados.alvo || {};
            // A fonte sai da lista de pares e vira CABEÇALHO com a marca do órgão: é o mesmo
            // cartão que a pessoa clicou na fase 1, e reconhecê-lo aqui é metade da conferência.
            var linhas = '<div class="inv-confirma-fonte">'
                + marcaAcao(acao)
                + '<div class="inv-confirma-fonte-texto">'
                + '<span class="inv-confirma-fonte-kicker">Fonte</span>'
                + '<strong>' + esc(acao.titulo) + '</strong>'
                + '</div></div>'
                + '<div class="inv-confirma-linha"><span>Alvo</span><strong>'
                + esc(alvo.nome || no.rotulo || dados.documento_formatado || no.documento || '-')
                + '</strong></div>';

            // O documento fica LOGO ABAIXO do nome: homônimo é o erro que esta tela precisa pegar,
            // e conferir nome sem número não pega homônimo nenhum.
            var documentoAlvo = dados.documento_formatado || no.documento || '';
            if (documentoAlvo && documentoAlvo !== (alvo.nome || no.rotulo)) {
                linhas += '<div class="inv-confirma-linha"><span>Documento</span>'
                    + '<strong class="inv-mono">' + esc(documentoAlvo) + '</strong></div>';
            }

            Object.keys(fase.valores || {}).forEach(function (chave) {
                linhas += '<div class="inv-confirma-linha"><span>'
                    + esc(REGISTRO_CAMPOS ? REGISTRO_CAMPOS.rotuloDe(chave) : rotuloRequisito(chave))
                    + '</span><strong>' + esc(fase.valores[chave]) + '</strong></div>';
            });

            if (fase.finalidade) {
                linhas += '<div class="inv-confirma-linha"><span>Finalidade</span><strong>'
                    + esc(fase.finalidade) + '</strong></div>';
            }

            linhas += '<div class="inv-confirma-linha is-total'
                + (acao.preco > 0 ? '' : ' is-gratis') + '"><span>' + (acao.cota ? 'Uso do plano' : 'Valor') + '</span><strong>'
                + custo.precoHtml + '</strong></div>';

            return '<div class="inv-fase-topo">'
                + '<button type="button" class="inv-fase-voltar" data-inv-fase-voltar>← Voltar</button>'
                + '<span class="inv-fase-passo">Passo 3 de 3</span>'
                + '</div>'
                + '<div class="inv-secao-titulo">Confirmar consulta</div>'
                + '<div class="inv-confirma">' + linhas + '</div>'
                + (acao.preco_a_partir_de
                    ? '<p class="inv-dica">Documento de cartório é repasse de emolumento: o valor final '
                        + 'depende da serventia escolhida e é cotado antes do débito.</p>'
                    : '')
                + (acao.assincrona
                    ? '<p class="inv-dica">Este documento não sai na hora: a origem confirma o pedido '
                        + 'agora e entrega depois. O quadro acompanha e avisa.</p>'
                    : '')
                + '<button type="button" class="inv-btn inv-btn-primario inv-acao-btn" data-inv-confirmar-execucao>'
                + esc(usaCota(acao) ? (acao.cota.cartorio ? 'Conferir emolumentos' : 'Confirmar e usar a cota')
                    : acao.preco > 0 ? 'Confirmar e pagar ' + dinheiro(acao.preco) : 'Confirmar e consultar · Incluso')
                + '</button>'
                + (usaCota(acao) && !acao.cota.cartorio
                    ? '<p class="inv-dica">A confirmação usa ' + esc(acao.cota.peso) + (acao.cota.peso === 1 ? ' unidade' : ' unidades') + ' da cota do plano.</p>'
                    : '<p class="inv-dica">A confirmação segue as mesmas regras de preço e estorno de Consultas.</p>');
        }

        // ── Acompanhamento: a consulta em curso ──────────────────────────────
        //
        // 🔴 O painel do nó dizia uma frase só ("Consulta em andamento neste nó") e ficava parado
        // até o fim, fosse a resposta de 2 s ou de 4 min. Nunca se sabe quanto uma origem demora —
        // e tela parada durante espera longa lê como travada: quem conclui isso pede de novo, e o
        // segundo pedido é outro débito.
        //
        // O dado já existia e era jogado fora: `GET /app/consulta/lote/{id}/status` publica
        // `progresso`, `etapa_label` e `mensagem` — o MESMO snapshot que a barra de
        // `/app/consultas` consome. Aqui ele vira o cartão de espera do design system em modo
        // denso, que é o formato que cabe no drawer de 320 px.

        /**
         * O painel de execução: título da seção + o cartão de espera do design system + a dica.
         *
         * Montava ~25 linhas de markup por concatenação e ~80 de CSS próprio na blade, para o
         * mesmo objeto que o design system resolve. Desde 2026-09-07 CLONA o molde — markup em
         * duas fontes divergiria, e o primeiro a divergir seria um id de que o módulo depende.
         *
         * Denso porque o drawer tem 320 px: os chips colapsam num `+N` e o contador perde o
         * `restam`. Spec: docs/plataforma/design-system/progresso-card.md
         */
        function montarPainelExecucao(no, caixa) {
            var exec = st.execucoes[no.id] || {};

            caixa.innerHTML = '<div class="inv-secao-titulo">'
                + esc(exec.titulo || 'Consulta em andamento') + '</div>';

            var cartao = window.ProgressoCard
                ? window.ProgressoCard.montar(caixa, { denso: true, prefixo: 'inv-progresso' })
                : null;

            caixa.insertAdjacentHTML('beforeend',
                '<p class="inv-dica">A rede se atualiza sozinha quando terminar.</p>');

            // Onde ESTE painel mora. O nó de pessoa pinta em `#inv-acoes`; a oferta em linha do bem
            // pinta dentro do drawer. Guardar o elemento e o handle é o que deixa
            // `aplicarProgresso` alimentar os dois sem saber de qual tela veio.
            exec.caixa = caixa;
            exec.cartao = cartao;

            return cartao;
        }

        /**
         * Aplica no painel o snapshot do `GET /lote/{id}/status` sem redesenhar o bloco.
         *
         * Redesenhar mataria o cronômetro e reiniciaria a transição da barra a cada 2 s — a barra
         * piscaria para trás e leria como defeito.
         */
        function aplicarProgresso(no, dados) {
            if (sinal.aborted) { return; }
            var exec = st.execucoes[no.id];
            if (!exec) { return; }

            var pct = Number(dados && dados.progresso);
            if (!isFinite(pct)) { pct = Number(exec.progresso && exec.progresso.percentual) || 0; }

            var anterior = exec.progresso || {};

            exec.progresso = {
                // Percentual nunca ANDA PARA TRÁS. O snapshot vem de cache e um tique atrasado
                // chegando depois de um adiantado faria a barra recuar — nada lê tão bem como
                // defeito quanto uma barra que volta.
                percentual: Math.max(Number(anterior.percentual) || 0, Math.max(0, Math.min(100, pct))),
                etapa: (dados && dados.etapa_label) || anterior.etapa || 'Consultando…',
                mensagem: (dados && dados.mensagem) || anterior.mensagem || '',
                etapaAtual: Number(dados && dados.etapa) || Number(anterior.etapaAtual) || 0,
                totalEtapas: Number(dados && dados.total_etapas) || Number(anterior.totalEtapas) || 0,
            };

            // O painel da oferta em linha vive no drawer e não passa pelo `#inv-acoes` nem pela
            // seleção do quadro: enquanto esta função só olhava para lá, a barra do veículo
            // nascia e ficava parada em "Iniciando…" até o fim.
            var caixa = (exec.caixa && exec.caixa.isConnected)
                ? exec.caixa
                : ((st.selecionado === no.id) ? document.getElementById('inv-acoes') : null);
            if (!caixa || !exec.cartao) { return; }

            // O aviso de lentidão é por TEMPO, não por percentual: uma fonte pode ficar em 20% por
            // quatro minutos e a barra sozinha não diz se aquilo é normal. Vira o DETALHE do
            // cartão — antes era um <p> próprio abaixo da barra.
            var lento = (Date.now() - (exec.iniciadoEm || Date.now())) >= 30000;

            exec.cartao.atualizar({
                frase: exec.progresso.etapa,
                detalhe: lento
                    ? 'A origem está demorando mais que o normal. Pode fechar o quadro, a consulta '
                        + 'continua e o resultado entra sozinho.'
                    : (exec.progresso.mensagem || 'Falando com a origem…'),
                // Piso de 4%: barra em 0% parece quebrada, e este painel existe justamente para
                // não parecer que travou. O percentual ao lado segue sendo o real.
                fracao: Math.max(4, exec.progresso.percentual) / 100,
                // A régua de etapas ("etapa 2 de 5") vira o CONTADOR. Sem o par publicado pela
                // origem não há régua — inventar total faria a barra mentir, que é o oposto do que
                // este painel serve. `undefined` preserva; `null` apagaria o que já foi escrito.
                contador: exec.progresso.totalEtapas > 1
                    ? {
                        feitos: exec.progresso.etapaAtual,
                        total: exec.progresso.totalEtapas,
                        unidade: 'etapas',
                        decorrido: Math.max(0, Math.floor((Date.now() - (exec.iniciadoEm || Date.now())) / 1000)),
                    }
                    : undefined,
            });
        }

        /**
         * O último quadro da consulta: tarja verde, barra cheia, spinner parado.
         *
         * Chamado no intervalo entre o lote fechar e a rede recarregar (~1,5 s). Sem ele o painel
         * simplesmente sumia no meio de uma barra pela metade — e barra que desaparece antes do
         * fim lê como consulta interrompida, não como consulta pronta.
         */
        function pintarConclusao(no) {
            var exec = st.execucoes[no.id];
            if (!exec || !exec.cartao) { return; }

            var caixa = (exec.caixa && exec.caixa.isConnected)
                ? exec.caixa
                : ((st.selecionado === no.id) ? document.getElementById('inv-acoes') : null);
            if (!caixa) { return; }

            exec.cartao.concluir({
                estado: 'Concluída',
                frase: 'Consulta concluída',
                detalhe: 'Atualizando a rede com o que chegou…',
            });
        }

        // ── Acompanhamento: o documento que só chega depois ──────────────────
        //
        // Fonte assíncrona (certidão de inteiro teor, matrícula) cobra agora e entrega horas
        // depois. Sem card nenhum, o nó voltava ao estado "nada aconteceu" logo após o pagamento —
        // e espera cega é exatamente o que faz o cliente pedir de novo e pagar um segundo
        // emolumento que o cartório não devolve.
        //
        // 🔴 O relógio é do SERVIDOR. `GET /app/investigacao/{id}/pedidos` devolve o mesmo payload
        // de acompanhamento do card de `/app/consultas` (montado com o expediente do cartório, os
        // feriados e a janela de devolução automática) mais o `agora` dele. Contar contra o relógio
        // do visitante faria uma máquina adiantada declarar entregue um documento ainda em fila.

        function formatarEspera(ms) {
            var s = Math.max(0, Math.floor(ms / 1000));
            var d = Math.floor(s / 86400); s -= d * 86400;
            var h = Math.floor(s / 3600); s -= h * 3600;
            var m = Math.floor(s / 60); s -= m * 60;
            var p = function (n) { return String(n).padStart(2, '0'); };

            // Dias só aparecem quando existem: "0d 00h" para uma espera de minutos é ruído.
            if (d > 0) { return d + 'd ' + p(h) + 'h ' + p(m) + 'm'; }
            if (h > 0) { return h + 'h ' + p(m) + 'm ' + p(s) + 's'; }

            return m + 'm ' + p(s) + 's';
        }

        function blocoEspera(pedido) {
            var a = pedido.acompanhamento;

            if (!a) {
                // Fonte assíncrona que ainda não publica expediente: sem relógio, mas com o aviso.
                // Dizer "aguarde" sem horário é pior que ter horário — e muito melhor que o
                // silêncio que faz o cliente pedir de novo.
                return '<div class="inv-espera">'
                    + '<div class="inv-espera-topo"><span class="inv-espera-pulso" aria-hidden="true"></span>'
                    + '<span class="inv-espera-rotulo">' + esc(pedido.titulo) + '</span></div>'
                    + '<p class="inv-espera-nota">Pedido aceito e pago na origem. O documento não sai na '
                    + 'hora, quando chegar, ele aparece aqui e você recebe e-mail.</p>'
                    + (pedido.url ? '<a class="inv-btn inv-btn-fraco" data-link href="' + esc(pedido.url)
                        + '">Ver o pedido</a>' : '')
                    + '</div>';
            }

            var eventos = a.eventos || [];
            var linha = '';

            (a.linha || []).forEach(function (etapa) {
                var estado = etapa.estado === 'feito' ? ' is-feito' : '';
                linha += '<li class="inv-espera-etapa' + estado + '">'
                    + '<span class="inv-espera-marca" aria-hidden="true"></span>'
                    + '<span class="inv-espera-etapa-label">' + esc(etapa.label) + '</span>'
                    + '<span class="inv-espera-etapa-quando tabular">' + esc(etapa.quando) + '</span>'
                    + '</li>';
            });

            return '<div class="inv-espera" data-inv-espera="' + esc(pedido.id) + '" '
                + 'data-eventos="' + esc(JSON.stringify(eventos)) + '">'
                + '<div class="inv-espera-topo">'
                + '<span class="inv-espera-pulso" aria-hidden="true"></span>'
                + '<span class="inv-espera-rotulo" data-inv-espera-rotulo>'
                + esc((eventos[0] && eventos[0].rotulo) || 'Aguardando a origem') + '</span>'
                + '</div>'
                + '<p class="inv-espera-contador tabular" data-inv-espera-contador>'
                + esc(a.contador_inicial || '-') + '</p>'
                + '<p class="inv-espera-nota" data-inv-espera-nota>'
                + esc((eventos[0] && eventos[0].nota) || '') + '</p>'
                + '<div class="inv-espera-trilho">'
                + '<div class="inv-espera-barra" data-inv-espera-barra '
                + 'style="width:' + Math.max(3, Number(a.barra_inicial || 3)) + '%"></div>'
                + '</div>'
                + '<p class="inv-espera-expediente">'
                + '<strong class="' + (a.aberto_agora ? 'is-aberto' : '') + '">'
                + (a.aberto_agora ? 'Origem aberta' : 'Origem fechada') + '</strong> · '
                + esc(a.expediente_label || '') + '</p>'
                + (linha ? '<ol class="inv-espera-linha">' + linha + '</ol>' : '')
                + (a.prazo_vencido
                    ? '<p class="inv-espera-atraso">A origem passou do prazo dela. Seguimos conferindo, '
                        + 'e no limite acima o valor volta ao seu saldo sem você pedir.</p>'
                    : '')
                + (pedido.url ? '<a class="inv-btn inv-btn-fraco" data-link href="' + esc(pedido.url)
                    + '">Ver o pedido</a>' : '')
                + '<p class="inv-dica">Atualiza sozinha. Você também recebe e-mail.</p>'
                + '</div>';
        }

        function blocoPedidos(no) {
            var estado = st.pedidos[no.id];
            if (!estado) { return ''; }

            var html = '';

            (estado.entregues || []).forEach(function (pedido) {
                html += '<div class="inv-espera is-pronto">'
                    + '<div class="inv-espera-topo"><span class="inv-espera-marca-ok" aria-hidden="true">✓</span>'
                    + '<span class="inv-espera-rotulo">' + esc(pedido.titulo) + ' · pronto</span></div>'
                    + '<p class="inv-espera-nota">O documento chegou e já está no resultado da consulta.</p>'
                    + (pedido.url ? '<a class="inv-btn inv-btn-primario" data-link href="' + esc(pedido.url)
                        + '">Abrir o documento</a>' : '')
                    + '</div>';
            });

            (estado.lista || []).forEach(function (pedido) { html += blocoEspera(pedido); });

            return html
                ? '<div class="inv-secao-titulo">Documentos a caminho</div>' + html
                : '';
        }

        /**
         * Lê os documentos em fila deste nó. Não consulta origem e não cobra: é leitura do que já
         * foi comprado.
         *
         * Um pedido que SAI da lista foi entregue — é o sinal que troca o card de espera pelo
         * documento e recarrega a rede. É por isso que o estado guarda os ids anteriores.
         */
        async function carregarPedidos(no, opcoes) {
            if (sinal.aborted) { return; }
            var tokenPedidos = inspetorToken;
            if (!no.documento) { return; }

            try {
                var resposta = await fetch('/app/investigacao/' + st.id + '/pedidos?documento='
                    + encodeURIComponent(no.documento), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                var dados = await resposta.json();
                if (sinal.aborted || !resposta.ok || dados.success === false) { return; }

                var anterior = st.pedidos[no.id] || { lista: [], entregues: [] };
                var lista = dados.pedidos || [];
                var idsAgora = lista.map(function (p) { return p.id; });
                var entregues = (anterior.entregues || []).slice();
                var chegou = false;

                (anterior.lista || []).forEach(function (pedido) {
                    if (idsAgora.indexOf(pedido.id) === -1) {
                        entregues.push(pedido);
                        chegou = true;
                    }
                });

                st.pedidos[no.id] = {
                    lista: lista,
                    entregues: entregues,
                    // Deslocamento entre o relógio do servidor e o do visitante, medido a cada
                    // leitura. Sem ele o contador local pode nascer no passado e o card se declara
                    // entregue sozinho.
                    deslocamento: dados.agora ? (Date.parse(dados.agora) - Date.now()) : 0,
                };

                if (lista.length === 0 && entregues.length === 0) {
                    delete st.pedidos[no.id];
                }

                if (chegou) {
                    status('documento entregue · atualizando a rede…');
                    await recarregar();
                }

                if (!opcoes || !opcoes.silencioso) {
                    var dadosAcoes = st.acoesDados[no.id];
                    if (dadosAcoes && st.selecionado === no.id && tokenPedidos === inspetorToken) { pintarAcoes(no, dadosAcoes); }
                }

                agendarPedidos(no);
            } catch (e) {
                // Falha de rede não apaga o card: o contador local continua andando e a próxima
                // leitura tenta de novo. Sumir com a espera é a pior resposta possível aqui.
                agendarPedidos(no);
            }
        }

        /**
         * Relê os pedidos de tempos em tempos.
         *
         * 30 s, não 2 s: a origem entrega em horas e a própria janela de conferência do servidor é
         * de minutos. O que precisa andar de segundo em segundo é o CONTADOR, e ele é local.
         */
        function agendarPedidos(no) {
            if (sinal.aborted) { return; }
            var estado = st.pedidos[no.id];
            if (estado && estado.timer) { window.clearTimeout(estado.timer); }
            if (!estado || !(estado.lista || []).length) { return; }

            estado.timer = window.setTimeout(function () {
                carregarPedidos(no, { silencioso: false });
            }, 30000);
        }

        /** Um só relógio para todos os cards de espera na tela. */
        function tiqueEspera() {
            var cards = document.querySelectorAll('[data-inv-espera]');
            if (!cards.length) { return; }

            var deslocamento = 0;
            var estadoSelecionado = st.selecionado ? st.pedidos[st.selecionado] : null;
            if (estadoSelecionado) { deslocamento = estadoSelecionado.deslocamento || 0; }
            var agora = Date.now() + deslocamento;

            cards.forEach(function (card) {
                var eventos;
                try { eventos = JSON.parse(card.getAttribute('data-eventos') || '[]'); } catch (e) { return; }

                var alvo = null;
                for (var i = 0; i < eventos.length; i++) {
                    if (new Date(eventos[i].em).getTime() > agora) { alvo = eventos[i]; break; }
                }

                var contador = card.querySelector('[data-inv-espera-contador]');
                var rotulo = card.querySelector('[data-inv-espera-rotulo]');
                var nota = card.querySelector('[data-inv-espera-nota]');
                var barra = card.querySelector('[data-inv-espera-barra]');

                if (!alvo) {
                    // Todos os marcos venceram: quem decide se chegou é o servidor, na próxima
                    // leitura. A tela diz o que está fazendo e não inventa entrega.
                    if (contador) { contador.textContent = 'Conferindo…'; }
                    if (rotulo) { rotulo.textContent = 'Atualizando'; }
                    if (nota) { nota.textContent = ''; }
                    if (barra) { barra.style.width = '100%'; }

                    return;
                }

                if (rotulo) { rotulo.textContent = alvo.rotulo || ''; }
                if (nota) { nota.textContent = alvo.nota || ''; }
                if (contador) { contador.textContent = formatarEspera(new Date(alvo.em).getTime() - agora); }

                if (barra) {
                    var fim = Date.parse(alvo.em);
                    var ini = Date.parse(alvo.desde);
                    if (isNaN(fim)) { return; }
                    if (isNaN(ini) || ini >= fim) { ini = Math.min(agora, fim - 1000); }

                    var pct = ((agora - ini) / (fim - ini)) * 100;
                    if (!isFinite(pct)) { pct = 100; }
                    var largura = Math.min(100, Math.max(3, pct)).toFixed(2) + '%';

                    // A troca de marco reinicia a barra. Sem cortar a transição ela ANIMA para
                    // trás por 1 s, e voltar enchendo lê como defeito.
                    if (parseFloat(largura) < parseFloat(barra.style.width || '0') - 5) {
                        barra.style.transitionDuration = '0s';
                        barra.style.width = largura;
                        void barra.offsetWidth;
                        barra.style.transitionDuration = '';
                    } else {
                        barra.style.width = largura;
                    }
                }
            });
        }

        var relogioEspera = window.setInterval(tiqueEspera, 1000);
        sinal.addEventListener('abort', function () { window.clearInterval(relogioEspera); }, { once: true });

        /**
         * Investigação completa (Raio-X): busca no servidor o plano do blast (bases + custo
         * estimado), confirma com o usuário e dispara TODAS as chaves de uma vez pelo `executar()`
         * canônico — a cobrança, a cota e o estorno continuam saindo de um lugar só. Confirmação de
         * custo é obrigatória: num plano sem cota, o blast custa dinheiro de verdade.
         */
        async function abrirCompleta(no, dados, caixa, botao) {
            botao.disabled = true;
            botao.textContent = 'Carregando…';

            var plano;
            try {
                var resposta = await fetch('/app/investigacao/' + st.id + '/completa', {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: sinal,
                });
                plano = await resposta.json();
                if (!resposta.ok || plano.success === false) {
                    throw new Error(plano.error || 'Não foi possível montar a investigação completa.');
                }
            } catch (e) {
                if (sinal.aborted) { return; }
                botao.disabled = false;
                botao.textContent = 'Investigação completa';
                var erro = document.createElement('p');
                erro.className = 'inv-erro';
                erro.setAttribute('role', 'alert');
                erro.textContent = e.message;
                caixa.appendChild(erro);
                return;
            }

            if (sinal.aborted || caixa.dataset.invNo !== no.id) { return; }

            var fontes = plano.fontes || [];
            if (!fontes.length) {
                botao.disabled = false;
                botao.textContent = 'Investigação completa';
                var vazio = document.createElement('p');
                vazio.className = 'inv-dica';
                vazio.textContent = 'Nenhuma base automática disponível para este alvo agora. '
                    + 'Use as consultas da lista abaixo.';
                caixa.appendChild(vazio);
                return;
            }

            var opcionais = plano.fontes_opcionais || [];
            var jaDeclarada = plano.finalidade_declarada === true;

            var ofertas = new Map(fontes.concat(opcionais).map(function (f) { return [f.chave, f]; }));
            var confirmado = null, valorBusca = null, revisao = 0, timerPreco;

            function linhaFonte(f, marcada) {
                var valor = f.cota ? precoPlanoHtml(f) : f.incluso_no_plano ? 'Incluso' : esc(dinheiro(f.preco));
                var preco = f.incluso_no_plano ? 0 : (Number(f.preco) || 0);
                var tag = f.sensivel ? '<span class="inv-completa-tag">sensível</span>' : '';
                return '<li><label class="inv-completa-item' + (marcada ? '' : ' is-off') + '">'
                    + '<input type="checkbox" data-inv-completa-fonte value="' + esc(f.chave) + '"'
                    + ' data-preco="' + preco + '" data-sensivel="' + (f.sensivel ? '1' : '0') + '"'
                    + (f.especial ? ' data-especial="1"' : '')
                    + (marcada ? ' checked' : '') + '>'
                    + '<span class="inv-completa-rotulo">' + esc(f.titulo) + tag + '</span>'
                    + '<span class="inv-acao-preco' + (f.incluso_no_plano || usaCota(f) ? ' is-gratis' : '') + '">'
                    + valor + '</span></label></li>';
            }

            var baseHtml = (opcionais.length ? '<div class="inv-completa-grupo-titulo">Recomendadas (raio-x)</div>' : '')
                + '<ul class="inv-completa-lista">' + fontes.map(function (f) { return linhaFonte(f, true); }).join('') + '</ul>';

            var extrasHtml = opcionais.length
                ? '<div class="inv-completa-grupo-titulo">Adicionar mais</div>'
                    + '<ul class="inv-completa-lista">' + opcionais.map(function (f) { return linhaFonte(f, false); }).join('') + '</ul>'
                : '';

            caixa.innerHTML = '<div class="inv-secao-titulo">Investigação completa</div>'
                + '<p class="inv-dica">Marque as bases. Cada uma é uma consulta, com preço e origem próprios. '
                + 'Parentes e vínculos que aparecerem NÃO são consultados sozinhos.</p>'
                + baseHtml + extrasHtml
                + '<div data-inv-completa-finalidade-bloco hidden>'
                + '<label class="inv-rotulo" for="inv-completa-finalidade">Motivo da investigação</label>'
                + '<textarea class="inv-campo" id="inv-completa-finalidade" data-inv-completa-finalidade'
                + ' rows="2" placeholder="Escreva ou use um atalho abaixo"></textarea>'
                + '<p class="inv-dica" data-inv-completa-finalidade-erro hidden role="alert"></p></div>'
                // `data-mp-rodape`: a pílula global "Role para ver mais" (x-modal-rolagem) sobe para
                // cima deste card. Hint próprio aqui dentro duplicava a pílula.
                + '<div class="inv-completa-rodape" data-mp-rodape>'
                + '<p class="inv-completa-barra-total"><span>Total estimado</span>'
                + '<span class="v" data-inv-completa-total>' + esc(dinheiro(plano.total_estimado)) + '</span></p>'
                + '<div class="inv-fase-acoes" style="display:flex;gap:8px">'
                + '<button type="button" class="inv-btn" data-inv-completa-voltar>Voltar</button>'
                + '<button type="button" class="inv-btn inv-btn-primario" data-inv-completa-confirmar>'
                + 'Confirmar e iniciar</button></div></div>';

            var totalEl = caixa.querySelector('[data-inv-completa-total]');
            var blocoFinalidade = caixa.querySelector('[data-inv-completa-finalidade-bloco]');
            var confirmBtn = caixa.querySelector('[data-inv-completa-confirmar]');

            function marcadas() {
                return Array.prototype.slice.call(caixa.querySelectorAll('[data-inv-completa-fonte]'))
                    .filter(function (c) { return c.checked; });
            }

            function recalcular() {
                var total = 0, sensivel = false;
                var seq = ++revisao;
                clearTimeout(timerPreco);
                confirmado = null;
                valorBusca = null;
                var sel = marcadas();
                Array.prototype.forEach.call(caixa.querySelectorAll('[data-inv-completa-fonte]'), function (c) {
                    var item = c.closest('.inv-completa-item');
                    if (item) {
                        item.classList.toggle('is-off', !c.checked);
                        var fonte = ofertas.get(c.value);
                        if (fonte.cota) {
                            var linha = item.querySelector('.inv-acao-preco');
                            linha.innerHTML = precoPlanoHtml(fonte);
                            linha.classList.toggle('is-gratis', usaCota(fonte));
                        }
                    }
                    if (c.checked) {
                        total += parseFloat(c.dataset.preco) || 0;
                        if (c.dataset.sensivel === '1') { sensivel = true; }
                    }
                });
                totalEl.textContent = dinheiro(total);
                var n = sel.length;
                confirmBtn.textContent = n
                    ? 'Confirmar e iniciar (' + n + (n === 1 ? ' base' : ' bases') + ')'
                    : 'Selecione ao menos uma base';
                confirmBtn.disabled = n === 0;
                if (blocoFinalidade) { blocoFinalidade.hidden = jaDeclarada || !sensivel; }
                if (!sel.some(function (c) { return !!ofertas.get(c.value).cota; })) return;

                // A última unidade é compartilhada. Confere com o mesmo orçamento de Consultas
                // inclusive para blocos de tribunais, limites do teste e combinações de fontes.
                confirmBtn.disabled = true;
                totalEl.textContent = 'Conferindo…';
                function atual() { return seq === revisao && !sinal.aborted && confirmBtn.isConnected; }
                timerPreco = setTimeout(async function () {
                    if (!atual()) return;
                    try {
                        var tipo = plano.alvo.tipo_pessoa;
                        var orcamento = await postJson('/app/consulta/nova/fontes/calcular-custo', {
                            fontes: sel.map(function (c) { return c.value; }), quantidade: 1, tipos_pessoa: [tipo],
                            dados_pf: [{ tipo: dados.alvo.tipo, id: dados.alvo.id, documento: no.documento, tipo_pessoa: tipo }],
                        });
                        if (!atual()) return;
                        if (orcamento.preco_estimado || orcamento.custo_total_reais == null) throw Error();
                        confirmado = Number(orcamento.total_lote_reais ?? orcamento.custo_total_reais);
                        valorBusca = orcamento.total_lote_reais == null ? confirmado
                            : Math.round((Number(orcamento.custo_total_reais) - confirmado) * 100) / 100;
                        totalEl.textContent = dinheiro(orcamento.custo_total_reais);
                        var cobertas = new Set((orcamento.franquia_por_fonte || []).filter(function (f) {
                            return f.alvos > 0;
                        }).map(function (f) { return f.chave; }));
                        sel.forEach(function (c) {
                            var fonte = ofertas.get(c.value);
                            if (!fonte.cota) return;
                            var linha = c.closest('.inv-completa-item').querySelector('.inv-acao-preco');
                            var coberta = cobertas.has(c.value);
                            linha.classList.toggle('is-gratis', coberta);
                            if (coberta) linha.innerHTML = precoPlanoHtml(fonte);
                            else linha.textContent = 'Excedente · ' + dinheiro(fonte.cota.valor);
                        });
                        confirmBtn.disabled = false;
                    } catch (e) {
                        if (!atual()) return;
                        totalEl.textContent = 'Valor indisponível';
                        confirmBtn.textContent = 'Tentar cotar de novo';
                        confirmBtn.disabled = false;
                    }
                }, 180);
            }

            caixa.addEventListener('change', function (ev) {
                if (ev.target && ev.target.matches('[data-inv-completa-fonte]')) { recalcular(); }
            }, { signal: sinal });

            recalcular();

            caixa.querySelector('[data-inv-completa-voltar]').addEventListener('click', function () {
                carregarAcoes(no);
            }, { signal: sinal });

            confirmBtn.addEventListener('click', async function (ev) {
                var confirmar = ev.currentTarget;
                var sel = marcadas();
                if (!sel.length) { return; }
                if (confirmado === null && sel.some(function (c) { return !!ofertas.get(c.value).cota; })) {
                    recalcular();
                    return;
                }

                // A chave ESPECIAL (busca processual nacional) é orquestração multi-tribunal com preço
                // único — NUNCA entra no `fontes[]` do executor (cobraria tribunal a tribunal). Vai por
                // endpoint próprio. As demais seguem o blast à la carte de sempre.
                var especiais = sel.filter(function (c) { return c.dataset.especial === '1'; });
                var chaves = sel.filter(function (c) { return c.dataset.especial !== '1'; })
                    .map(function (c) { return c.value; });
                var precisaFinalidade = !jaDeclarada && sel.some(function (c) { return c.dataset.sensivel === '1'; });
                var finalidade = '';

                if (precisaFinalidade) {
                    var campo = caixa.querySelector('[data-inv-completa-finalidade]');
                    finalidade = campo ? String(campo.value || '').trim() : '';
                    if (finalidade.length < FINALIDADE_MIN) {
                        var aviso = caixa.querySelector('[data-inv-completa-finalidade-erro]');
                        if (aviso) {
                            aviso.hidden = false;
                            aviso.textContent = 'Descreva a finalidade (mínimo ' + FINALIDADE_MIN
                                + ' caracteres) antes de iniciar.';
                        }
                        if (campo) { campo.focus(); }
                        return;
                    }
                }

                // O lote usa a cota antes da busca nacional, na mesma ordem da cotação.
                var nacional = especiais.some(function (c) { return c.value === 'busca_processual_nacional'; });
                var valorNacional = valorBusca;
                if (chaves.length) {
                    var iniciado = await executar(
                        no,
                        dados.alvo,
                        { chaves: chaves, total_confirmado: confirmado },
                        confirmar,
                        null,
                        finalidade ? { finalidade: finalidade } : {}
                    );
                    if (!iniciado) return;
                }
                if (!nacional) return;
                confirmar.disabled = true;
                try {
                    await postJson('/app/investigacao/' + st.id + '/busca-nacional', {
                        finalidade: finalidade || null, total_confirmado: valorNacional,
                    });
                    if (!chaves.length && !sinal.aborted) carregarAcoes(no);
                } catch (e) {
                    if (!sinal.aborted) status('Busca nacional não iniciada. ' + e.message);
                    if (!chaves.length) recalcular();
                }
            }, { signal: sinal });
        }

        function pintarAcoes(no, dados) {
            var caixa = document.getElementById('inv-acoes');
            if (!caixa || sinal.aborted || caixa.dataset.invNo !== no.id || st.selecionado !== no.id) { return; }

            // O payload do `/acoes` fica guardado: as fases, o tique do progresso e a chegada de um
            // documento repintam o painel sem uma segunda ida ao servidor.
            st.acoesDados[no.id] = dados;

            var emCurso = st.execucoes[no.id];

            if (emCurso) {
                montarPainelExecucao(no, caixa);
                aplicarProgresso(no, null);
                return;
            }

            if (dados.guardavel) {
                // O título muda porque o passo é outro: aqui ainda não há o que ampliar — o
                // documento ainda não está no destino correto (ou a raiz antiga será promovida).
                var tituloCadastro = dados.cadastro_destino === 'cliente'
                    ? 'Guardar alvo principal'
                    : 'Guardar entidade relacionada';
                caixa.innerHTML = '<div class="inv-secao-titulo">' + tituloCadastro + '</div>'
                    + formularioGuardar(no, dados);
                ligarGuardar(no, dados, caixa);
                return;
            }

            var expansoes = dados.expansoes || [];
            var fase = faseDo(no);

            // ── Fase 2 e fase 3 ocupam o painel inteiro ──────────────────────
            // Deliberadamente: com a lista de fontes ainda visível abaixo, o usuário preenchia a
            // matrícula de uma fonte e clicava no botão de outra. Uma decisão por vez.
            if (fase && (fase.nome === 'parametros' || fase.nome === 'confirmacao')) {
                // Reabrir o painel recarrega o `/acoes`: a ação da fase é re-resolvida pela chave,
                // para a confirmação nunca mostrar um preço ou um estado congelados na abertura
                // anterior. Some do catálogo enquanto a fase estava aberta = volta para a lista.
                var atual = null;
                expansoes.forEach(function (candidata) {
                    if ((candidata.chaves || [])[0] === (fase.acao.chaves || [])[0]) { atual = candidata; }
                });

                if (!atual) {
                    definirFase(no, null);
                    return;
                }

                fase.acao = atual;

                caixa.innerHTML = fase.nome === 'parametros'
                    ? painelParametros(no, dados, fase)
                    : painelConfirmacao(no, dados, fase);

                var voltar = caixa.querySelector('[data-inv-fase-voltar]');
                if (voltar) {
                    voltar.addEventListener('click', function () {
                        // Voltar da confirmação cai na fase 2 quando ela existe — os valores
                        // digitados continuam lá. Perder a matrícula já digitada por um clique em
                        // "voltar" seria motivo de sobra para o usuário desistir do quadro.
                        definirFase(no, fase.nome === 'confirmacao' && acaoExigeFase2(fase.acao)
                            ? { nome: 'parametros', acao: fase.acao, valores: fase.valores, finalidade: fase.finalidade }
                            : null);
                    });
                }

                if (fase.nome === 'parametros') {
                    ligarCamposParametros(caixa, fase.acao, fase);
                    var avancar = caixa.querySelector('[data-inv-fase-avancar]');
                    if (avancar) {
                        avancar.addEventListener('click', function () {
                            var colhido = colherParametros(caixa, fase.acao, fase);
                            if (!colhido.ok) { return; }
                            definirFase(no, {
                                nome: 'confirmacao',
                                acao: fase.acao,
                                valores: colhido.valores,
                                finalidade: colhido.finalidade,
                            });
                        });
                    }
                } else {
                    var confirmar = caixa.querySelector('[data-inv-confirmar-execucao]');
                    if (confirmar) {
                        confirmar.addEventListener('click', function () {
                            executar(no, dados.alvo, fase.acao, confirmar, fase.identidade || null, {
                                parametros: fase.valores,
                                finalidade: fase.finalidade,
                            });
                        });
                    }
                }

                ligarRecursosAcao(caixa);
                return;
            }

            // ── Fase 1: escolher ─────────────────────────────────────────────
            // Os documentos a caminho vêm ANTES das ofertas: o que já foi pago e está chegando é
            // mais urgente do que a próxima compra, e o card de espera fora da vista é a mesma
            // espera cega que ele existe para eliminar.
            // 🔴 Atalho "Investigação completa" (Raio-X): dispara de uma vez TODAS as fontes
            // blast-safe do alvo, em vez de clicar fonte por fonte. Só no nó com documento inteiro
            // (`dados.documento`), nunca na hipótese mascarada — e nunca em nó vizinho por conta
            // própria: roda SÓ neste alvo, sem fan-out. A lista de fontes e o custo vêm do servidor
            // (`/completa`); o POST de execução continua sendo o mesmo `executar()` à la carte.
            var htmlCompleta = (dados.documento && dados.alvo)
                ? '<div class="inv-completa-cta">'
                    + '<div class="inv-completa-cta-head">'
                    + '<span class="inv-completa-cta-icone" aria-hidden="true">'
                    + '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor"'
                    + ' stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">'
                    + '<circle cx="11" cy="11" r="7"></circle><path d="m21 21-4.3-4.3"></path></svg></span>'
                    + '<span class="inv-completa-cta-titulo">Investigação completa</span></div>'
                    + '<p class="inv-completa-cta-texto">Consulta de uma vez tudo que já dá para saber '
                    + 'sobre este alvo. Você confere as bases e o custo antes de iniciar.</p>'
                    + '<button type="button" class="inv-btn inv-btn-primario inv-completa-cta-btn"'
                    + ' data-inv-completa>Iniciar investigação completa</button></div>'
                : '';

            var html = blocoPedidos(no)
                + htmlCompleta
                + '<div class="inv-secao-titulo">Consultas e relações</div>';

            ordenarOfertas(expansoes).forEach(function ({ oferta: acao, indice }) {
                var custo = custoDaAcao(acao);
                var acaoHtml;

                if (!acao.disponivel) {
                    acaoHtml = '<p class="inv-erro">' + esc(acao.motivo || 'Indisponível agora.') + '</p>';
                } else {
                    // 🔴 Toda fonte disponível é executável AQUI. Antes, a que exigisse dado
                    // (nascimento, RG, UF, matrícula) ou finalidade sensível virava um link para
                    // `/app/consultas` — o usuário trocava de tela, perdia o nó selecionado e a
                    // rede rolada, e metade do catálogo era inalcançável de dentro do quadro. O
                    // formulário passou a caber no drawer (fase 2) e a declaração de finalidade
                    // também; o POST continua sendo o mesmo, com as mesmas validações.
                    var requisitosAcao = requisitosDaAcao(acao);

                    // 🔴 Um campo só não merece uma tela. A maioria das fontes de PF pede
                    // exatamente UM dado que a conta ainda não tem — o nascimento —, e mandar
                    // isso para a fase 2 custava dois cliques e uma troca de painel para digitar
                    // uma data. Quando é só ele, o campo nasce aqui, no próprio card.
                    var soNascimento = requisitosAcao.length === 1 && requisitosAcao[0] === 'birthdate'
                        && !acao.exige_finalidade_sensivel;

                    // O botão diz o que o próximo passo VAI PEDIR. "Informar dados" sobre uma
                    // fonte que só quer a declaração de finalidade faz o usuário procurar um
                    // formulário que não existe.
                    var rotuloAcao = custo.botao;
                    if (requisitosAcao.length && !soNascimento) {
                        rotuloAcao = acao.ja_consultada
                            ? 'Informar dados e consultar novamente'
                            : 'Informar dados e consultar';
                    } else if (acao.exige_finalidade_sensivel) {
                        rotuloAcao = acao.ja_consultada
                            ? 'Declarar finalidade e consultar novamente'
                            : 'Declarar finalidade e consultar';
                    }

                    acaoHtml = (soNascimento
                        ? '<label class="inv-rotulo" for="inv-nasc-' + indice + '">Data de nascimento</label>'
                            + '<input type="date" class="inv-campo" id="inv-nasc-' + indice + '"'
                            + ' data-inv-nascimento="' + indice + '" max="' + esc(hojeIso()) + '">'
                        : '')
                        + '<button type="button" class="inv-btn '
                        + (acao.preco > 0 ? '' : 'inv-btn-primario ') + 'inv-acao-btn" '
                        + 'data-acao="' + indice + '">'
                        + esc(rotuloAcao)
                        + '</button>';

                    // O que já foi entregue vem ANTES do resto da dica: é o dado que decide se
                    // vale a pena clicar. Fonte paga repetida é cobrança nova — o painel diz isso
                    // em vez de deixar o usuário descobrir no extrato.
                    if (acao.ja_no_quadro) {
                        acaoHtml += '<p class="inv-dica">A ficha e o QSA que estão no quadro vieram '
                            + 'desta mesma origem gratuita. Consultar busca a versão de hoje e '
                            + 'guarda o resultado nas consultas deste nó, com comprovante.</p>';
                    } else if (acao.ja_consultada) {
                        acaoHtml += '<p class="inv-dica">Já consultada'
                            + (acao.consultada_em ? ' em ' + esc(acao.consultada_em) : '')
                            + ', o resultado está no card de consultas deste nó. '
                            + (usaCota(acao) ? 'Consultar de novo também consome a cota do plano.'
                                : acao.preco > 0 ? 'Consultar de novo é uma nova cobrança.'
                                : 'Consultar de novo busca a versão de hoje.')
                            + '</p>';
                    }

                    if (soNascimento) {
                        acaoHtml += '<p class="inv-dica">A origem exige o nascimento e cobra a '
                            + 'tentativa mesmo quando ele vem errado. Fica guardado no perfil '
                            + 'deste CPF: não perguntamos de novo.</p>';
                    } else if (requisitosAcao.length) {
                        acaoHtml += '<p class="inv-dica">Esta fonte pede '
                            + esc(requisitosAcao.map(function (chave) {
                                return REGISTRO_CAMPOS ? REGISTRO_CAMPOS.rotuloDe(chave) : rotuloRequisito(chave);
                            }).join(', ').toLowerCase())
                            + ', o formulário abre no próximo passo.</p>';
                    } else if (acao.exige_finalidade_sensivel) {
                        acaoHtml += '<p class="inv-dica">Dado sensível: a consulta exige finalidade '
                            + 'declarada (LGPD art. 11), no próximo passo.</p>';
                    }
                }

                html += '<div class="inv-acao' + (acao.disponivel ? '' : ' is-indisponivel') + '">'
                    + '<div class="inv-acao-topo">'
                    + marcaAcao(acao)
                    + '<div class="inv-acao-conteudo">'
                    + '<div class="inv-acao-linha">'
                    + '<span class="inv-acao-titulo">' + esc(acao.titulo) + '</span>'
                    + '</div>'
                    + '<p class="inv-acao-explica">' + esc(acao.explica) + '</p>'
                    + '<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:8px">'
                    + '<span class="inv-acao-preco' + (acao.preco > 0 ? '' : ' is-gratis') + '">' + custo.precoHtml + '</span>'
                    + cotaGratuitaHtml(acao) + '</div>'
                    + (acao.contexto_territorial
                        ? '<p class="inv-acao-contexto">' + esc(acao.contexto_territorial) + '</p>'
                        : '')
                    + badgesCobertura(acao)
                    + '</div>'
                    + '</div>'
                    + acaoHtml
                    + '</div>';
            });

            // 🔴 O nó mascarado tem DOIS caminhos e a lupa só mostrava um.
            //
            // `/acoes` devolve, para máscara, uma expansão só (`participacao_societaria`). A busca
            // paga que descobre o CPF inteiro sempre existiu, mas só no painel de identificação —
            // o que abre clicando NO nó, não na lupa. Quem entrava por aqui via a rede como beco
            // sem saída. Este card é a PLACA para aquele painel: não cobra, não busca, não duplica
            // o formulário. Cobrar continua saindo de um lugar só (`data-inv-buscar-cpf`, em
            // `blocoIdentificar`), com o mesmo gate, o mesmo preço e a mesma finalidade LGPD.
            if ((dados.alvo || {}).tipo === 'cpf_mascarado') {
                var buscaCpf = st.buscaCpf || {};
                var precoLupa = precoPlanoHtml(buscaCpf);
                var precoLupaTexto = precoPlanoTexto(buscaCpf);

                // Sem `.inv-acao-topo`: aquele grid reserva 42px para a marca do órgão, e este
                // card não tem órgão para estampar — a busca sai da ponte, não de um cartório.
                // Com o wrapper e sem a marca, o título caía na coluna de 42px e quebrava letra
                // a letra.
                html += '<div class="inv-acao' + (buscaCpf.disponivel ? '' : ' is-indisponivel') + '">'
                    + '<div class="inv-acao-conteudo">'
                    + '<div class="inv-acao-linha">'
                    + '<span class="inv-acao-titulo">Buscar CPF pelo nome</span>'
                    + '<span class="inv-acao-preco">' + precoLupa + '</span>'
                    + '</div>'
                    + '<p class="inv-acao-explica">Pesquisa o nome completo, cruza cada resultado '
                    + 'com a máscara ' + esc(no.mascara || '') + ' e deixa você escolher quando '
                    + 'houver homônimos. Diferente do card acima: aqui o CPF sai inteiro, e o nó '
                    + 'deixa de ser hipótese.</p>'
                    + '</div>'
                    + (buscaCpf.disponivel
                        ? '<button type="button" class="inv-btn inv-acao-btn" data-inv-ir-identificar>'
                            + 'Abrir a busca · ' + esc(precoLupaTexto) + '</button>'
                            + '<p class="inv-dica">O botão leva ao painel de identificação deste nó. '
                            + 'Nada é cobrado até você confirmar a busca lá.</p>'
                        : '<p class="inv-erro">Busca de CPF por nome temporariamente indisponível.</p>')
                    + '</div>';
            }

            if (dados.documento) {
                // Trocar de tela para escolher fonte custava o quadro inteiro: quem voltava
                // perdia o nó selecionado e a rede rolada. O catálogo passa a ser um modal, e o
                // que o usuário marcar entra NESTE painel — as fixas continuam sempre aqui.
                html += '<div class="inv-acoes-rodape">'
                    + '<button type="button" class="inv-btn inv-catalogo-abrir" data-inv-abrir-catalogo>'
                    + 'Ver catálogo de consultas</button>'
                    + '<p class="inv-dica">Escolha quais fontes aparecem neste painel. '
                    + 'As fixas ficam sempre aqui; as demais entram e saem por este catálogo.</p>'
                    + '</div>';
            } else {
                html += '<p class="inv-dica">As demais fontes exigem o CPF completo e não são '
                    + 'executadas por dedução: enquanto o nó for hipótese, o que existe é o que '
                    + 'está acima.</p>';
            }

            caixa.innerHTML = html;

            ligarRecursosAcao(caixa);

            var botaoCompleta = caixa.querySelector('[data-inv-completa]');
            if (botaoCompleta) {
                botaoCompleta.addEventListener('click', function () {
                    abrirCompleta(no, dados, caixa, botaoCompleta);
                }, { signal: sinal });
            }

            var irIdentificar = caixa.querySelector('[data-inv-ir-identificar]');
            if (irIdentificar) {
                irIdentificar.addEventListener('click', function () {
                    // Mesmo painel do clique no nó — o drawer só troca de modo, o quadro e o nó
                    // selecionado ficam onde estão.
                    abrirQuadroInformacoes(no);

                    var alvoBusca = drawerCorpo && drawerCorpo.querySelector('[data-inv-buscar-cpf]');
                    if (alvoBusca) {
                        // O painel de identificação é longo (sugestões, aviso, campo de CPF
                        // inteiro): sem rolar até o botão, o clique parece não ter feito nada.
                        alvoBusca.scrollIntoView({ block: 'center' });
                        alvoBusca.focus();
                    }
                });
            }

            var abrirCatalogoBtn = caixa.querySelector('[data-inv-abrir-catalogo]');
            if (abrirCatalogoBtn) {
                abrirCatalogoBtn.addEventListener('click', function () { abrirCatalogo(no, dados); });
            }

            caixa.querySelectorAll('button.inv-acao-btn[data-acao]').forEach(function (botao) {
                botao.addEventListener('click', function () {
                    var acao = expansoes[Number(botao.getAttribute('data-acao'))];
                    if (!acao) { return; }

                    // Expansão local e confirmação de identidade têm CONFIRMAÇÃO PRÓPRIA — um modal
                    // com a evidência da hipótese e outro com o par nome+CPF. Empilhar a fase 3 em
                    // cima delas seria pedir a mesma confirmação duas vezes.
                    if (acao.execucao_local) {
                        confirmarExpansaoMascarada(no, acao, botao);
                        return;
                    }

                    if (acao.confirma_identidade) {
                        confirmarIdentidadeParticipacao(no, dados.alvo, acao, botao);
                        return;
                    }

                    // 🔴 Nascimento coletado no próprio card: a origem FATURA a tentativa que
                    // chega sem data ou com data impossível (606/607). A recusa é no navegador,
                    // antes do POST — devolver o dinheiro depois não é opção.
                    var campoNascimento = caixa.querySelector('[data-inv-nascimento="'
                        + botao.getAttribute('data-acao') + '"]');

                    if (campoNascimento) {
                        var nascimento = String(campoNascimento.value || '').trim();

                        if (!nascimento || nascimento > hojeIso()) {
                            campoNascimento.focus();
                            status(nascimento
                                ? 'data de nascimento no futuro: confira antes de consultar'
                                : 'informe a data de nascimento: esta fonte cobra a tentativa sem ela');
                            return;
                        }

                        executar(no, dados.alvo, acao, botao, { birthdate: nascimento },
                            { parametros: { birthdate: nascimento } });
                        return;
                    }

                    definirFase(no, {
                        nome: acaoExigeFase2(acao) ? 'parametros' : 'confirmacao',
                        acao: acao,
                        valores: {},
                        // A declaração pertence à investigação inteira. Reaproveitá-la aqui evita
                        // pedir pela segunda vez logo após a busca paga que identificou o CPF.
                        finalidade: acao.exige_finalidade_sensivel
                            ? (dados.finalidade_declarada || st.finalidadeDeclarada || '')
                            : '',
                    });
                });
            });
        }


        // ── Catálogo de consultas dentro do canvas ───────────────────────────
        //
        // O painel do nó nasce com as fontes FIXAS (as que ampliam a rede e fecham o fluxo do
        // imóvel). Aqui o usuário liga o resto do catálogo — o mesmo de `/app/consultas`, com o
        // preço, o estado e a marca de lá — para esta investigação inteira, sem trocar de tela.
        //
        // 🔴 Marcar uma fonte não consulta e não cobra: só faz o card aparecer no painel do nó.
        // Cobrar continua sendo o clique explícito no botão de cada card.
        var catalogo = { no: null, dados: null, marcadas: new Set(), limite: 40, filtro: '' };

        // O pino é o que diferencia "está no painel porque é fixa" de "está porque eu marquei":
        // sem ele, um checkbox desabilitado e marcado parece bug, não regra.
        var CATALOGO_PINO = '<svg class="inv-catalogo-pino" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
            + 'stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            + '<path d="M9.5 3.5h5"></path><path d="M10 3.5v7l-3 4h10l-3-4v-7"></path>'
            + '<path d="M12 14.5V21"></path></svg>';

        function catalogoCasa(fonte, grupo) {
            if (!catalogo.filtro) { return true; }

            var alvo = (fonte.nome + ' ' + fonte.descricao + ' ' + (fonte.orgao_nome || '')
                + ' ' + (fonte.esfera_label || '') + ' ' + grupo.label).toLowerCase();

            return alvo.indexOf(catalogo.filtro) !== -1;
        }

        function itemCatalogo(fonte) {
            var custo = precoPlanoHtml(fonte);
            var marcada = fonte.fixa || catalogo.marcadas.has(fonte.chave);
            var meta = [];

            if (fonte.orgao_nome) { meta.push(esc(fonte.orgao_nome)); }
            if (fonte.esfera_label) { meta.push(esc(fonte.esfera_label)); }
            if (fonte.sensivel) { meta.push('dado sensível · finalidade no painel'); }
            if (!fonte.disponivel) {
                meta.push('<span class="inv-catalogo-parada">'
                    + esc(fonte.motivo || fonte.estado_label || 'indisponível agora') + '</span>');
            }

            return '<label class="inv-catalogo-item' + (fonte.fixa ? ' is-fixa' : '')
                + (fonte.disponivel ? '' : ' is-indisponivel') + '">'
                + '<input type="checkbox" data-inv-catalogo-fonte="' + esc(fonte.chave) + '"'
                + (marcada ? ' checked' : '') + (fonte.fixa ? ' disabled' : '') + '>'
                // Mesma marca do card do painel: logo oficial do órgão sobre o monograma, que é o
                // fallback quando a fonte não tem marca confiável (21 das 94) ou a imagem falha.
                + marcaAcao({
                    titulo: fonte.nome,
                    orgao_nome: fonte.orgao_nome,
                    orgao_logo: fonte.orgao_logo,
                    orgao_logo_fundo: fonte.orgao_logo_fundo,
                })
                + '<span class="inv-catalogo-corpo">'
                + '<span class="inv-catalogo-linha">'
                + '<span class="inv-catalogo-nome">' + esc(fonte.nome) + '</span>'
                + (fonte.fixa
                    ? '<span class="inv-catalogo-fixada" title="Fixa: sempre presente no painel do nó">'
                        + CATALOGO_PINO + 'Fixa</span>'
                    : '')
                + '<span class="inv-catalogo-preco' + (fonte.preco > 0 ? '' : ' is-gratis') + '">'
                + custo + ' ' + cotaGratuitaHtml(fonte) + '</span>'
                + '</span>'
                + '<span class="inv-catalogo-explica">' + esc(fonte.descricao) + '</span>'
                + (meta.length ? '<span class="inv-catalogo-meta">' + meta.join(' · ') + '</span>' : '')
                + '</span>'
                + '</label>';
        }

        function atualizarTotalCatalogo() {
            var total = document.getElementById('inv-catalogo-total');

            if (total) {
                total.textContent = catalogo.marcadas.size + ' de ' + catalogo.limite
                    + ' fontes adicionais nesta investigação';
            }
        }

        function pintarCatalogo() {
            var lista = document.getElementById('inv-catalogo-lista');

            if (!lista || !catalogo.dados) { return; }

            var html = '';
            var achados = 0;

            (catalogo.dados.grupos || []).forEach(function (grupo) {
                var fontes = (grupo.fontes || []).filter(function (fonte) {
                    return catalogoCasa(fonte, grupo);
                });

                if (!fontes.length) { return; }

                achados += fontes.length;
                html += '<section class="inv-catalogo-grupo">'
                    + '<h3 class="inv-catalogo-grupo-titulo">' + esc(grupo.label)
                    + '<span class="inv-catalogo-grupo-total">' + fontes.length + '</span></h3>'
                    + ordenarOfertas(fontes).map(({ oferta }) => itemCatalogo(oferta)).join('')
                    + '</section>';
            });

            lista.innerHTML = achados ? html
                : '<p class="inv-dica">Nenhuma fonte do catálogo casa com esta busca.</p>';
            // Logo quebrada some e deixa o monograma à mostra — sem isto sobra o ícone de imagem
            // partida do browser em cima da marca do órgão.
            ligarRecursosAcao(lista);
            atualizarTotalCatalogo();
        }

        async function abrirCatalogo(no, dados) {
            var modal = document.getElementById('inv-catalogo');
            var lista = document.getElementById('inv-catalogo-lista');
            var busca = document.getElementById('inv-catalogo-busca');
            var erro = document.getElementById('inv-catalogo-erro');
            var salvar = document.getElementById('inv-catalogo-salvar');
            var alvoEl = document.getElementById('inv-catalogo-alvo');

            if (!modal || !lista || !salvar) {
                // Sem o modal na página o catálogo continua existindo: o painel de sempre.
                window.location.href = '/app/consultas?documento='
                    + encodeURIComponent(dados.documento || '');
                return;
            }

            catalogo.no = no;
            catalogo.dados = null;
            catalogo.marcadas = new Set();
            catalogo.filtro = '';

            if (busca) { busca.value = ''; }
            if (erro) { erro.hidden = true; erro.textContent = ''; }
            salvar.disabled = true;
            modal.hidden = false;
            // O catálogo é uma lista longa: o fantasma de 5 linhas segura a altura do modal e evita
            // que ele nasça de 40px e estique no rosto de quem acabou de clicar.
            lista.innerHTML = esqueletoCarregando(5, 'carregando o catálogo…', 'grupo');

            if (alvoEl) {
                alvoEl.textContent = (dados.tipo_pessoa === 'PF' ? 'Pessoa física' : 'Pessoa jurídica')
                    + (dados.documento_formatado ? ' · ' + dados.documento_formatado : '');
            }

            function fechar() {
                modal.hidden = true;
                document.removeEventListener('keydown', fecharComEscape);
            }

            function fecharComEscape(ev) {
                if (ev.key === 'Escape') { fechar(); }
            }

            document.addEventListener('keydown', fecharComEscape);
            modal.querySelectorAll('[data-inv-catalogo-fechar]').forEach(function (el) {
                el.onclick = fechar;
            });

            if (busca) {
                busca.oninput = function () {
                    catalogo.filtro = busca.value.trim().toLowerCase();
                    pintarCatalogo();
                };
            }

            // Delegação no container: a lista é repintada a cada busca, e religar 94 checkboxes
            // a cada tecla digitada é o caminho curto para vazar listener.
            lista.onchange = function (ev) {
                var campo = ev.target && ev.target.closest
                    ? ev.target.closest('[data-inv-catalogo-fonte]')
                    : null;

                if (!campo) { return; }

                var chave = campo.getAttribute('data-inv-catalogo-fonte');

                if (!campo.checked) {
                    catalogo.marcadas.delete(chave);
                } else if (catalogo.marcadas.size >= catalogo.limite) {
                    // Mesmo teto do servidor. Barrar aqui evita perder a seleção inteira num 422
                    // depois de marcar a quadragésima primeira.
                    campo.checked = false;
                    if (erro) {
                        erro.hidden = false;
                        erro.textContent = 'Máximo de ' + catalogo.limite
                            + ' fontes adicionais nesta investigação. Para comprar em lote, use o painel de consultas.';
                    }
                    return;
                } else {
                    catalogo.marcadas.add(chave);
                }

                if (erro) { erro.hidden = true; erro.textContent = ''; }
                atualizarTotalCatalogo();
            };

            salvar.onclick = async function () {
                salvar.disabled = true;
                salvar.textContent = 'Salvando…';

                try {
                    await postJson('/app/investigacao/' + st.id + '/catalogo', {
                        chaves: Array.from(catalogo.marcadas),
                    });
                    fechar();
                    status(catalogo.marcadas.size === 1
                        ? '1 fonte adicional no painel deste caso'
                        : catalogo.marcadas.size + ' fontes adicionais no painel deste caso');
                    carregarAcoes(no);
                } catch (e) {
                    if (erro) { erro.hidden = false; erro.textContent = e.message; }
                } finally {
                    salvar.disabled = false;
                    salvar.textContent = 'Salvar seleção';
                }
            };

            try {
                catalogo.dados = await getJson('/app/investigacao/' + st.id + '/catalogo?documento='
                    + encodeURIComponent(dados.documento || ''));
                catalogo.limite = Number(catalogo.dados.limite || catalogo.limite);
                // O que já estava ligado no caso, inclusive fonte do outro tipo de pessoa: ela
                // não aparece nesta lista, mas continua na seleção salva em vez de sumir.
                catalogo.marcadas = new Set(catalogo.dados.escolhidas || []);
                pintarCatalogo();
                salvar.disabled = false;
                if (busca) { busca.focus(); }
            } catch (e) {
                lista.innerHTML = '<p class="inv-erro">' + esc(e.message) + '</p>';
            }
        }

        /**
         * A RFB mascara o CPF do sócio PF. Confirmar o documento inteiro não transforma o
         * resultado em prova, mas impede consultar com CPF trocado ou nome abreviado — dois erros
         * que fariam o casamento `máscara + nome canônico` devolver vazio ou ligar um homônimo.
         */
        function confirmarIdentidadeParticipacao(no, alvo, acao, botaoAcao) {
            var modal = document.getElementById('inv-confirmar-participacao');
            var nome = document.getElementById('inv-confirmar-participacao-nome');
            var cpf = document.getElementById('inv-confirmar-participacao-cpf');
            var nomeOk = document.getElementById('inv-confirmar-participacao-nome-ok');
            var cpfOk = document.getElementById('inv-confirmar-participacao-cpf-ok');
            var confirmar = document.getElementById('inv-confirmar-participacao-enviar');
            var erro = document.getElementById('inv-confirmar-participacao-erro');

            if (!modal || !nome || !cpf || !nomeOk || !cpfOk || !confirmar || !erro || !alvo) {
                executar(no, alvo, acao, botaoAcao);
                return;
            }

            var documentoEsperado = digitos(no.documento || '');
            nome.value = alvo.nome || no.rotulo || '';
            cpf.value = formatarCpf(documentoEsperado);
            nomeOk.checked = false;
            cpfOk.checked = false;
            erro.hidden = true;
            erro.textContent = '';

            function validar() {
                confirmar.disabled = !nome.value.trim() || digitos(cpf.value).length !== 11
                    || !nomeOk.checked || !cpfOk.checked;
            }

            function fechar() {
                modal.hidden = true;
                document.removeEventListener('keydown', fecharComEscape);
            }

            function fecharComEscape(ev) {
                if (ev.key === 'Escape') { fechar(); }
            }

            modal.querySelectorAll('[data-inv-confirmar-participacao-fechar]').forEach(function (el) {
                el.onclick = fechar;
            });
            nome.oninput = validar;
            cpf.oninput = validar;
            nomeOk.onchange = validar;
            cpfOk.onchange = validar;

            confirmar.onclick = function () {
                var documentoInformado = digitos(cpf.value);

                if (documentoInformado !== documentoEsperado) {
                    erro.textContent = 'O CPF informado é diferente do nó aberto. Cancele e abra a investigação do CPF correto.';
                    erro.hidden = false;
                    return;
                }

                var nomeConfirmado = nome.value.trim();
                if (!nomeConfirmado) {
                    erro.textContent = 'Informe o nome completo conforme o documento oficial.';
                    erro.hidden = false;
                    return;
                }

                fechar();
                executar(no, alvo, acao, botaoAcao, { nome: nomeConfirmado });
            };

            modal.hidden = false;
            document.addEventListener('keydown', fecharComEscape);
            validar();
            nome.focus();
            nome.select();
        }

        function formatarCpf(documento) {
            var valor = digitos(documento).slice(0, 11);
            if (valor.length !== 11) { return valor; }

            return valor.slice(0, 3) + '.' + valor.slice(3, 6) + '.' + valor.slice(6, 9)
                + '-' + valor.slice(9);
        }

        // ── Guardar o alvo na base (a porta responde por si) ──────────────────

        /**
         * O canvas NÃO pergunta "própria · cliente · novo cliente": a posição responde. A raiz
         * vira Cliente; os relacionados viram Participantes `investigado` vinculados a ela.
         *
         * Quem decide guardar é o usuário, num clique explícito: nó derivado de graça não vira
         * cadastro sozinho, senão uma rede de laranja profissional (372 participações medidas no
         * dump) despejaria centenas de participantes na carteira de uma vez.
         *
         * Quem escreve continua sendo `ConsultaController::resolverAlvo` — o mesmo endpoint do
         * painel, com a mesma invariante de identidade. O canvas só declara de onde veio.
         */
        /**
         * A raiz do quadro, quando ela ainda pode virar Cliente pelo mesmo endpoint.
         *
         * Investigação aberta por CPF mascarado NÃO tem raiz promovível: `alvo_tipo` nasce
         * mascarado, nunca é reescrito, e no servidor `ehAlvoPrincipal` compara o documento do nó
         * com `alvo_documento` — nenhum nó casa. Devolver `null` aqui mantém o aviso honesto em
         * vez de oferecer um botão que o 422 recusaria.
         */
        function raizPromovivel() {
            var candidata = st.nos.find(function (no) {
                return !no.oculto && no.estado === 'raiz' && !no.raiz_provisoria;
            });

            return candidata && candidata.documento ? candidata : null;
        }

        function formularioGuardar(no, dados) {
            var nome = (dados.nome_sugerido || no.rotulo || '').trim();
            var precisaNome = !nome || nome === dados.documento_formatado;
            var tipo = dados.tipo_pessoa === 'PF' ? 'CPF' : 'CNPJ';
            var raiz = dados.cadastro_destino === 'cliente';
            var textoBotao = raiz ? 'Guardar como cliente' : 'Guardar como participante';
            var html = raiz
                ? '<p class="inv-guardar-intro">Este é o alvo principal da investigação. Ao guardá-lo, ele entra em <strong>Clientes</strong> e passa a organizar as entidades relacionadas.</p>'
                : '<p class="inv-guardar-intro">Esta entidade será salva como participante <strong>investigado</strong>'
                    + (dados.cliente_raiz ? ' de <strong>' + esc(dados.cliente_raiz.nome) + '</strong>.' : '.') + '</p>';

            if (precisaNome) {
                // 🔴 O campo pede o nome de quem, por definição, ainda não tem nome no quadro. Sem
                // esta oferta a única saída era sair da investigação e voltar pela abertura, onde
                // o mesmo botão sempre existiu. `comFinalidade` é `false` quando o formulário já
                // desenha o campo de finalidade logo abaixo — um campo, uma declaração.
                if (podeDescobrirNome(no)) {
                    html += blocoDescobrirNome(no, 'guardar', !dados.exige_finalidade);
                }

                html += '<label class="inv-rotulo">'
                    + (dados.tipo_pessoa === 'PF' ? 'Nome da pessoa' : 'Razão social') + '</label>'
                    + '<input data-inv-guardar-nome class="inv-campo" type="text" maxlength="200" value="">';
            } else if (dados.nome_sugerido) {
                html += '<div class="inv-guardar-entidade">'
                    + '<span class="inv-guardar-entidade-label">Razão social</span>'
                    + '<strong>' + esc(nome) + '</strong>'
                    + '<span class="inv-guardar-entidade-meta">' + esc(dados.documento_formatado)
                    + ' · '
                    + esc(dados.nome_origem || 'Receita Federal via Minha Receita') + '</span></div>';
            }

            if (dados.exige_finalidade) {
                html += '<label class="inv-rotulo">Motivo da investigação</label>'
                    + '<textarea data-inv-guardar-finalidade class="inv-campo" rows="2" maxlength="2000" placeholder="Escreva ou use um atalho abaixo"></textarea>'
                    + '<p class="inv-dica">Declarada uma vez, para a diligência inteira: toda pessoa física '
                    + 'guardada neste quadro herda esta finalidade na trilha de LGPD.</p>';
            }

            if (dados.requer_cliente_raiz) {
                // O aviso mandava guardar a raiz primeiro e não dava caminho nenhum para isso: a
                // única porta era fechar o painel, achar o card da raiz no canvas e reabrir por lá.
                // A instrução agora carrega o próprio botão.
                var raizPendente = raizPromovivel();

                html += '<div class="inv-aviso" style="margin-top:16px">'
                    + '<strong>Falta o alvo principal.</strong> '
                    + (raizPendente
                        ? esc(raizPendente.rotulo || 'O alvo principal') + ' ainda não está em '
                            + 'Clientes. Guarde-o primeiro; esta entidade continua aqui esperando o vínculo.'
                        : 'Guarde primeiro o alvo principal como Cliente. Depois, volte a esta '
                            + 'entidade para vinculá-la à investigação.')
                    + '</div>';

                if (raizPendente) {
                    html += '<div class="inv-guardar-acoes">'
                        + '<button type="button" class="inv-btn inv-btn-primario" data-inv-guardar-raiz="'
                        + esc(raizPendente.id) + '">Guardar alvo principal agora</button>'
                        + '<span class="inv-guardar-sem-custo">Sem cobrança · abre a ficha de '
                        + esc(raizPendente.rotulo || 'alvo principal') + '</span></div>';
                }
            } else {
                html += '<div class="inv-guardar-acoes">'
                    + '<button type="button" class="inv-btn inv-btn-primario" data-inv-guardar data-inv-guardar-rotulo="'
                    + esc(textoBotao) + '">' + esc(textoBotao) + '</button>'
                    + '<span class="inv-guardar-sem-custo">Sem cobrança · '
                    + (raiz ? 'origem registrada nesta investigação' : 'papel Investigado') + '</span>'
                    + '<p class="inv-erro" data-inv-guardar-erro hidden></p></div>';
            }

            return html;
        }

        /**
         * `escopo` é o elemento que contém o formulário — o painel de ações ou o quadro do nó sem
         * CPF. Os campos são procurados por data-attribute DENTRO dele: id global colidiria com o
         * segundo formulário aberto, e no canvas dois nós ficam abertos ao mesmo tempo de propósito.
         */
        function ligarGuardar(no, dados, escopo) {
            var raiz = escopo || document;

            // Atalho do aviso: leva o painel para a raiz e anota a volta. Não cadastra nada aqui —
            // quem grava continua sendo o formulário da própria raiz, com nome e finalidade.
            var botaoRaiz = raiz.querySelector('[data-inv-guardar-raiz]');
            if (botaoRaiz) {
                botaoRaiz.addEventListener('click', function () {
                    var alvoRaiz = st.porId[botaoRaiz.getAttribute('data-inv-guardar-raiz')];
                    if (!alvoRaiz) { return; }

                    st.guardarVoltarPara = { de: no.id, raiz: alvoRaiz.id };
                    abrirBusca(alvoRaiz);
                });
            }

            // 🔴 Ligado ANTES do guard abaixo: o painel que ainda exige a raiz não tem botão de
            // guardar e sairia daqui, deixando o botão de descoberta desenhado e morto.
            // A descoberta preenche o campo em vez de mandar o usuário copiar o nome de uma caixa
            // para a outra; guardar continua sendo o clique seguinte, dele.
            ligarDescobrirNome(no, raiz, function (achado) {
                var alvoNome = raiz.querySelector('[data-inv-guardar-nome]');

                if (alvoNome && String(achado.nome || '').trim()) {
                    alvoNome.value = String(achado.nome).trim();
                    alvoNome.focus();
                }
            });

            var botao = raiz.querySelector('[data-inv-guardar]');
            if (!botao) { return; }

            var campoNome = raiz.querySelector('[data-inv-guardar-nome]');
            var campoFinalidade = raiz.querySelector('[data-inv-guardar-finalidade]');
            var erro = raiz.querySelector('[data-inv-guardar-erro]');

            var falhar = function (mensagem) {
                erro.textContent = mensagem;
                erro.hidden = false;
                botao.disabled = false;
                botao.textContent = botao.getAttribute('data-inv-guardar-rotulo') || 'Guardar';
            };

            botao.addEventListener('click', async function () {
                var nome = campoNome
                    ? campoNome.value.trim()
                    : (dados.nome_sugerido || no.rotulo || '').trim();

                erro.hidden = true;
                botao.disabled = true;
                botao.textContent = 'Guardando…';

                if (!nome) {
                    falhar(dados.tipo_pessoa === 'PF'
                        ? 'Informe o nome da pessoa para guardar este CPF.'
                        : 'Informe a razão social para guardar este CNPJ.');
                    return;
                }

                try {
                    // A finalidade é da DILIGÊNCIA e é gravada na investigação antes do cadastro —
                    // o `resolverAlvo` a lê de lá, nunca do payload, para que a trilha carregue o
                    // texto que o usuário declarou e não o que um cliente resolveu mandar.
                    if (campoFinalidade) {
                        await postJson('/app/investigacao/' + st.id + '/finalidade', {
                            finalidade: campoFinalidade.value.trim(),
                        });
                    }

                    await postJson('/app/consulta/nova/alvo/resolver', {
                        documento: dados.documento,
                        nome: nome,
                        origem: 'investigacao',
                        investigacao_id: st.id,
                    });

                    // Guardar pode promover um sócio mascarado (a identidade passa a existir no
                    // cadastro). Só a derivação do servidor decide isso — o canvas recarrega.
                    status('guardado · atualizando a rede…');
                    await recarregar();

                    // Veio do atalho do aviso? A raiz acabou de virar Cliente: devolvemos o painel
                    // à entidade que estava bloqueada, já com `requer_cliente_raiz` resolvido. Só
                    // volta se quem salvou foi mesmo a raiz pedida — clique em outro nó no meio do
                    // caminho descarta a intenção em vez de teleportar o usuário.
                    var voltar = st.guardarVoltarPara;
                    st.guardarVoltarPara = null;

                    if (voltar && voltar.raiz === no.id && st.porId[voltar.de]) {
                        abrirBusca(st.porId[voltar.de]);
                    }
                } catch (e) {
                    falhar(e.message);
                }
            });
        }

        // ── Execução ─────────────────────────────────────────────────────────

        /**
         * Antes de desenhar uma empresa a partir de CPF mascarado, mostra exatamente a evidência
         * disponível. O clique aceita a HIPÓTESE de trabalho; não confirma CPF nem sociedade.
         */
        function formatarCompetenciaRfb(valor) {
            var partes = String(valor || '').match(/^(\d{4})-(\d{2})$/);
            if (!partes) { return valor ? String(valor) : 'Não informada'; }

            var meses = [
                'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
                'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro',
            ];
            var mes = Number(partes[2]);
            if (mes < 1 || mes > 12) { return String(valor); }

            return meses[mes - 1] + ' de ' + partes[1] + ' · Receita Federal';
        }

        function resumoEmpresasHipotese(evidencia) {
            var total = Number(evidencia.total_empresas || 0);
            var ativas = Number(evidencia.total_ativas || 0);
            var encerradas = Number(evidencia.total_encerradas || 0);
            var empresas = total + (total === 1 ? ' empresa' : ' empresas');
            var textoAtivas = ativas === 0 ? 'nenhuma ativa' : ativas + (ativas === 1 ? ' ativa' : ' ativas');
            var textoEncerradas = encerradas === 0 ? 'nenhuma encerrada' : encerradas + (encerradas === 1 ? ' encerrada' : ' encerradas');

            return empresas + ': ' + textoAtivas + ' e ' + textoEncerradas;
        }

        function confirmarExpansaoMascarada(no, acao, botaoAcao) {
            var modal = document.getElementById('inv-confirmar-expansao-mascarada');
            var nome = document.getElementById('inv-expansao-mascarada-nome');
            var mascara = document.getElementById('inv-expansao-mascarada-cpf');
            var competencia = document.getElementById('inv-expansao-mascarada-competencia');
            var total = document.getElementById('inv-expansao-mascarada-total');
            var criterio = document.getElementById('inv-expansao-mascarada-criterio');
            var aceite = document.getElementById('inv-expansao-mascarada-aceite');
            var confirmar = document.getElementById('inv-expansao-mascarada-enviar');
            var erro = document.getElementById('inv-expansao-mascarada-erro');
            var informarCpf = modal ? modal.querySelector('[data-inv-expansao-informar-cpf]') : null;
            var evidencia = acao.confirmacao_hipotese || {};

            if (!modal || !nome || !mascara || !competencia || !total || !criterio
                || !aceite || !confirmar || !erro) {
                var caixa = document.getElementById('inv-acoes');
                if (caixa) {
                    caixa.insertAdjacentHTML('beforeend', '<p class="inv-erro">Não foi possível abrir a revisão da hipótese. Recarregue a página.</p>');
                }
                return;
            }

            nome.textContent = evidencia.nome || no.rotulo || 'Nome não informado';
            mascara.textContent = evidencia.mascara || no.mascara || 'Máscara não informada';
            competencia.textContent = formatarCompetenciaRfb(evidencia.competencia);
            total.textContent = resumoEmpresasHipotese(evidencia);
            criterio.textContent = evidencia.criterio || 'Máscara pública + nome completo';
            aceite.checked = false;
            confirmar.disabled = true;
            confirmar.textContent = acao.ja_expandida ? 'Atualizar como hipótese' : 'Adicionar como hipótese';
            erro.hidden = true;
            erro.textContent = '';

            function fechar() {
                modal.hidden = true;
                document.removeEventListener('keydown', fecharComEscape);
            }

            function fecharComEscape(ev) {
                if (ev.key === 'Escape') { fechar(); }
            }

            modal.querySelectorAll('[data-inv-confirmar-expansao-fechar]').forEach(function (el) {
                el.onclick = fechar;
            });
            if (informarCpf) {
                informarCpf.onclick = function () {
                    fechar();
                    fecharPainel();
                    abrirQuadroInformacoes(no);

                    var seletor = CSS.escape(no.id);
                    var quadro = camadaNos.querySelector('[data-info-no="' + seletor + '"]');
                    var campoCpf = quadro ? quadro.querySelector('[data-inv-cpf]') : null;
                    if (campoCpf) {
                        campoCpf.focus();
                        status('informe o CPF completo para confirmar a identidade');
                    }
                };
            }
            aceite.onchange = function () { confirmar.disabled = !aceite.checked; };
            confirmar.onclick = function () {
                if (!aceite.checked) { return; }
                fechar();
                executarMascarado(no, acao, botaoAcao);
            };

            modal.hidden = false;
            document.addEventListener('keydown', fecharComEscape);
            aceite.focus();
        }

        /**
         * Expansão local de identidade provisória: não passa pelo checkout porque não há CPF para
         * cadastrar nem fonte externa paga. O servidor valida de novo se o nó pertence ao grafo,
         * exige o aceite acima e salva só a intenção; fatos são rederivados da RFB na recarga.
         */
        async function executarMascarado(no, acao, botao) {
            botao.disabled = true;
            botao.textContent = acao.ja_expandida ? 'Atualizando…' : 'Buscando…';
            var execucao = {
                chaves: acao.chaves || ['participacao_societaria'],
                vizinhosAntes: vizinhosDoNo(no.id),
            };

            try {
                await postJson('/app/investigacao/' + st.id + '/expandir-mascarado', {
                    no_id: no.id,
                    hipotese_confirmada: true,
                });
                fecharPainel();
                await recarregar();
                registrarResultadoBusca(no.id, execucao);
                status('vínculos societários atualizados · resultado é indício');
            } catch (e) {
                botao.disabled = false;
                botao.textContent = acao.botao || 'Tentar de novo';

                var caixa = document.getElementById('inv-acoes');
                if (caixa) {
                    var erro = document.createElement('p');
                    erro.className = 'inv-erro';
                    erro.textContent = e.message;
                    caixa.appendChild(erro);
                }
            }
        }

        /**
         * 🔴 Quem cobra é `POST /app/consulta/nova/fontes/executar` — o MESMO do painel à la carte,
         * com cotação, saldo, safeguard, throttle e estorno. O canvas só escolhe as chaves e
         * acompanha; nenhum débito nasce aqui.
         */
        async function executar(no, alvo, acao, botao, identidadeConfirmada, extras) {
            var tokenExecucao = inspetorToken;
            function contextoAtual() { return !sinal.aborted && tokenExecucao === inspetorToken && inspetorNo === no.id; }
            botao.disabled = true;
            botao.textContent = 'Iniciando…';
            extras = extras || {};

            var corpo = {
                fontes: acao.chaves,
                tab_id: st.tabId,
                participante_ids: alvo.tipo === 'participante' ? [alvo.id] : [],
                cliente_ids: alvo.tipo === 'cliente' ? [alvo.id] : [],
            };

            if (usaCota(acao) && !acao.cota.cartorio) corpo.total_confirmado = 0;
            if (acao.total_confirmado != null) corpo.total_confirmado = acao.total_confirmado;

            // Parâmetros da fase 2 viajam no `dados_pf` do alvo — o MESMO campo que a etapa 2 de
            // `/app/consultas` preenche, com o mesmo validador do outro lado. Campos de identidade
            // (nascimento, nome da mãe) o endpoint também guarda no perfil durável do CPF, e por
            // isso não são perguntados de novo na consulta seguinte.
            // Parâmetros que a tela preenche SOZINHA (`parametros_automaticos`) entram por baixo
            // dos digitados: é fato público do alvo — hoje a abertura da PJ, que o BCB Valores a
            // Receber exige e que o cadastro local só ganha depois de uma consulta cadastral.
            // Sem eles a fonte ficava indisponível para todo CNPJ nunca consultado.
            var parametros = Object.assign({}, acao.parametros_automaticos || {}, extras.parametros || {});
            var temParametros = Object.keys(parametros).length > 0;

            if (temParametros) {
                corpo.dados_pf = [Object.assign({ tipo: alvo.tipo, id: alvo.id }, parametros)];
            }

            // Finalidade da diligência (LGPD art. 11). Declarada na fase 2 e persistida com o lote
            // na trilha de auditoria; sem ela o próprio `executarFontes` recusa a fonte sensível.
            if (extras.finalidade) {
                corpo.finalidade_sensivel = extras.finalidade;
            }

            // O nome confirmado tem dois destinos diferentes: o perfil PF durável (entrada da
            // consulta) e a ficha Cliente/Participante (rótulo do card). `executarFontes` já
            // lembrava o primeiro, mas não atualizava o segundo — por isso Lucia continuava
            // aparecendo abreviada depois de preencher o nome civil completo. Usa o endpoint
            // canônico da ficha PF antes da consulta; ownership e CPF são revalidados no servidor.
            if (identidadeConfirmada) {
                // Duas entradas diferentes pela mesma porta: o NOME conferido (que também renomeia
                // a ficha) e o NASCIMENTO exigido por fonte de PF (que só entra no perfil). Sem o
                // nome, `atualizar_nome_ficha` fica desligado — senão o endpoint exige a ficha
                // alvo para gravar um nome que ninguém digitou.
                var temNome = String(identidadeConfirmada.nome || '').trim() !== '';
                try {
                    var perfilSalvo = await postJson('/app/consulta/nova/perfil-pf', {
                        documento: no.documento,
                        nome: temNome ? identidadeConfirmada.nome : null,
                        birthdate: identidadeConfirmada.birthdate || null,
                        alvo_tipo: alvo.tipo,
                        alvo_id: alvo.id,
                        atualizar_nome_ficha: temNome,
                    });
                    var nomeAtualizado = temNome
                        ? (perfilSalvo.nome_ficha || identidadeConfirmada.nome)
                        : null;
                    if (nomeAtualizado) {
                        no.rotulo = nomeAtualizado;
                        alvo.nome = nomeAtualizado;
                        if (st.elementos[no.id]) { redesenharNo(no); }
                    }
                    status(temNome ? 'nome atualizado · iniciando consulta…' : 'nascimento guardado · iniciando consulta…');
                } catch (e) {
                    botao.disabled = false;
                    botao.textContent = 'Tentar de novo';
                    var caixaNome = document.getElementById('inv-acoes');
                    if (caixaNome && contextoAtual()) {
                        var erroNome = document.createElement('p');
                        erroNome.className = 'inv-erro';
                        erroNome.textContent = e.message;
                        caixaNome.appendChild(erroNome);
                    }
                    return;
                }

                if (temNome) {
                    // Mescla, não sobrescreve: um alvo pode chegar aqui com o nome conferido no
                    // modal E com parâmetros da fase 2. Reatribuir o array descartava um dos dois
                    // silenciosamente — e o descartado seria cobrado como campo faltando na origem.
                    corpo.dados_pf = [Object.assign(
                        { tipo: alvo.tipo, id: alvo.id },
                        parametros,
                        { nome: identidadeConfirmada.nome },
                    )];
                }
            }

            try {
                var dados = await postJson('/app/consulta/nova/fontes/executar', corpo);

                if (sinal.aborted) { return; }

                marcarRodando(no, dados.consulta_lote_id, acao);
                status(
                    'consultando ' + (no.rotulo || no.documento)
                    + (dados.valor_cobrado_reais > 0
                        ? ' · ' + dinheiro(dados.valor_cobrado_reais)
                        : ' · Incluso')
                );
                pintarAcoes(no, { alvo: alvo, expansoes: [], documento: no.documento });
                acompanhar(no, dados.consulta_lote_id);
                return true;
            } catch (e) {
                botao.disabled = false;
                botao.textContent = 'Tentar de novo';

                var caixa = document.getElementById('inv-acoes');
                if (caixa && contextoAtual()) {
                    var erro = document.createElement('p');
                    erro.className = 'inv-erro';
                    erro.textContent = e.message;
                    caixa.appendChild(erro);
                }
            }
        }

        function marcarRodando(no, loteId, acao) {
            delete st.resultadosBusca[no.id];
            // A fase morre aqui: o pedido virou lote e o painel passa a ser acompanhamento. Deixar
            // a fase de confirmação viva faria o botão "Confirmar" reaparecer sobre a barra de
            // progresso e cobrar de novo a mesma consulta.
            delete st.fases[no.id];
            st.execucoes[no.id] = {
                loteId: loteId,
                chaves: (acao && acao.chaves) || [],
                titulo: (acao && acao.titulo) || 'Consulta em andamento',
                // Base do cronômetro. Local de propósito: mede a espera DESTA aba, que é o que o
                // usuário está olhando, e não depende de um campo de início vir no status.
                iniciadoEm: Date.now(),
                progresso: { percentual: 0, etapa: 'Iniciando…', mensagem: 'Enviando o pedido à origem…' },
                vizinhosAntes: vizinhosDoNo(no.id),
            };
            var el = st.elementos[no.id];
            if (el) { el.classList.add('is-rodando'); }
        }

        function pararRodando(no) {
            var execucao = st.execucoes[no.id];
            if (execucao && execucao.timer) { window.clearTimeout(execucao.timer); }
            // O cronômetro é um `setInterval`: sem destruí-lo ele continua escrevendo num elemento
            // que já saiu do DOM, uma vez por segundo, até a página ser recarregada.
            if (execucao && execucao.cronometro) { execucao.cronometro.destruir(); }
            if (execucao) { execucao.caixa = null; }
            delete st.execucoes[no.id];

            var el = st.elementos[no.id];
            if (el) { el.classList.remove('is-rodando'); }

            return execucao;
        }

        /**
         * Acompanha o lote por polling do endpoint de status.
         *
         * ⚠️ **A espera depois do estado terminal não é preciosismo.** O `FecharLoteService` marca
         * o lote como concluído DENTRO da transação e só então projeta os bens
         * (`persistirScores` → `PatrimonioService::persistir`). Recarregar no milissegundo em que o
         * status vira "concluído" pega a rede sem os nós que a consulta acabou de comprar. Por
         * isso: uma recarga curta depois, e outra alguns segundos adiante.
         */
        function acompanhar(no, loteId) {
            var tentativas = 0;
            var TETO = 150; // ~5 min a 2 s

            function tick() {
                if (sinal.aborted) { return; }
                tentativas++;

                fetch('/app/consulta/lote/' + loteId + '/status', {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: sinal,
                }).then(function (r) { return r.json(); }).then(function (dados) {
                    if (sinal.aborted) { return; }
                    var estado = (dados && dados.status) || '';
                    var terminou = estado !== 'pendente' && estado !== 'processando';

                    // O snapshot já vinha com `progresso`, `etapa_label` e `mensagem` — o mesmo que
                    // alimenta a barra de `/app/consultas` — e era descartado. Agora é ele que faz
                    // a barra do drawer andar, em vez de uma frase parada até o fim.
                    aplicarProgresso(no, dados);

                    if (!terminou && tentativas < TETO) {
                        var pendente = st.execucoes[no.id] || { loteId: loteId };
                        pendente.timer = window.setTimeout(tick, 2000);
                        st.execucoes[no.id] = pendente;
                        return;
                    }

                    var execucao = pararRodando(no);

                    if (estado === 'erro') {
                        status('a consulta falhou: ' + ((dados && dados.mensagem) || 'sem detalhe'));
                        var dadosErro = st.acoesDados[no.id];
                        if (dadosErro && st.selecionado === no.id) { pintarAcoes(no, dadosErro); }
                        return;
                    }

                    status('consulta concluída · atualizando a rede…');
                    pintarConclusao(no);
                    window.setTimeout(function () {
                        recarregar().then(function () {
                            registrarResultadoBusca(no.id, execucao);
                            // 🔴 A leitura dos pedidos vem DEPOIS da recarga e sempre, mesmo quando
                            // a rede não mudou. Fonte assíncrona fecha o lote com sucesso sem
                            // entregar documento nenhum: é aqui que o painel descobre que há algo
                            // pago e em fila, e troca o vazio pelo card de espera com horário.
                            carregarPedidos(no);
                            // Relê o catálogo do nó: é o que faz a fonte recém-entregue virar
                            // "Consultar novamente" sem o usuário precisar fechar e reabrir o
                            // painel. O payload guardado em `st.acoesDados` é o de ANTES da
                            // consulta e continuaria oferecendo tudo como primeira vez.
                            if (st.selecionado === no.id) { carregarAcoes(no); }
                            window.setTimeout(recarregar, 4000);
                        });
                    }, 1500);
                }).catch(function () {
                    if (sinal.aborted) { return; }
                    pararRodando(no);
                    status('não deu para acompanhar a consulta; recarregue o quadro');
                    var dadosFalha = st.acoesDados[no.id];
                    if (dadosFalha && st.selecionado === no.id) { pintarAcoes(no, dadosFalha); }
                });
            }

            var inicial = st.execucoes[no.id] || { loteId: loteId };
            inicial.timer = window.setTimeout(tick, 2000);
            st.execucoes[no.id] = inicial;
        }

        var ROTULO_REQUISITO = {
            birthdate: 'data de nascimento',
            nome: 'nome completo',
            nome_mae: 'nome da mãe',
            nome_pai: 'nome do pai',
            uf_nascimento: 'UF de nascimento',
            genero: 'gênero',
            uf: 'UF',
            municipio: 'município',
            titulo_eleitoral: 'título de eleitor',
            rg: 'RG',
            imovel_matricula: 'nº da matrícula (ou CNM)',
            imovel_cartorio: 'nº do cartório de Registro de Imóveis',
            imovel_municipio: 'município do cartório',
            imovel_uf: 'UF do cartório',
        };

        function rotuloRequisito(chave) {
            return ROTULO_REQUISITO[chave] || String(chave).replace(/_/g, ' ');
        }

        function dinheiro(valor) {
            return 'R$ ' + Number(valor || 0).toFixed(2).replace('.', ',');
        }

        /** Hoje em `AAAA-MM-DD` no fuso local — `toISOString()` devolve UTC e adianta o dia. */
        function hojeIso() {
            var agora = new Date();

            return agora.getFullYear()
                + '-' + String(agora.getMonth() + 1).padStart(2, '0')
                + '-' + String(agora.getDate()).padStart(2, '0');
        }

        /**
         * O atalho que fecha a cadeia: do bem localizado para o documento que o descreve.
         *
         * 🔴 São LINKS para `/app/consultas`, não execução inline, e por dois motivos concretos:
         * a matrícula é repasse de emolumento (preço varia por cartório e precisa ser cotado com o
         * cartório escolhido), e o formulário do imóvel é do painel. A URL já vai preenchida com
         * matrícula, cartório, município e UF — o serviço só manda o que EXISTE, porque chutar o
         * ordinal do cartório protocola no lugar errado e emolumento pago não volta.
         */
        function blocoOfertasDoBem(no) {
            var ofertas = (no.bem && no.bem.ofertas) || [];

            if (!ofertas.length) { return ''; }

            var sufixo = String(no.id).replace(/[^A-Za-z0-9_-]/g, '-');
            var temLink = false;
            // 🔴 O painel de PROCESSAMENTO é o mesmo das outras fontes (`montarPainelExecucao`), e nasce
            // aqui vazio. Enquanto a oferta em linha só trocava o texto do botão para
            // "Aguardando a origem…", a consulta do veículo era a única do produto que rodava sem
            // barra, spinner nem cronômetro — e tela parada em espera longa lê como travada:
            // quem conclui isso pede de novo, e o segundo pedido é outro débito.
            var html = '<div class="inv-secao" data-inv-ofertas-bem><div class="inv-secao-titulo">Aprofundar este bem</div>'
                + '<div data-inv-oferta-execucao hidden></div>'
                + '<div data-inv-ofertas-lista>';

            const ordem = ordenarOfertas(ofertas, oferta => !oferta.execucao_inline || oferta.disponivel !== false);
            ordem.forEach(function ({ oferta, indice, disponivel }) {
                var preco = oferta.cota ? precoPlanoHtml(oferta) : Number(oferta.preco) === 0 ? 'Incluso'
                    : (oferta.preco_variavel ? 'a partir de ' : '') + esc(dinheiro(oferta.preco));
                var inline = !!oferta.execucao_inline;
                var bloqueada = !disponivel;

                if (!inline) { temLink = true; }

                html += '<div class="inv-acao is-oferta">'
                    + '<div class="inv-acao-topo">'
                    + marcaAcao(oferta)
                    + '<div class="inv-acao-conteudo">'
                    + '<div class="inv-acao-linha">'
                    + '<span class="inv-acao-titulo">' + esc(oferta.rotulo || oferta.titulo) + '</span>'
                    + '<span class="inv-acao-preco">' + preco + '</span>'
                    + '</div>'
                    + '<p class="inv-acao-explica">' + esc(oferta.explicacao) + '</p>'
                    + badgesCobertura(oferta)
                    + '</div>'
                    + '</div>'
                    + (oferta.ressalva ? '<p class="inv-erro" style="margin-bottom:8px">' + esc(oferta.ressalva) + '</p>' : '');

                if (!inline) {
                    html += '<a class="inv-btn inv-acao-btn" '
                        + 'data-link href="' + esc(oferta.url) + '">'
                        + esc(oferta.botao || (usaCota(oferta) ? (oferta.cota.cartorio ? 'Cotar emolumentos' : 'Usar cota') : oferta.preco_variavel ? 'Cotar e pedir' : Number(oferta.preco) === 0 ? 'Pedir · Incluso' : 'Pedir por ' + dinheiro(oferta.preco)))
                        + '</a></div>';

                    return;
                }

                // Fonte sensível (LGPD art. 11) exige finalidade declarada. Ela vale para a
                // investigação INTEIRA: quando já foi declarada, o campo não reaparece — pedir a
                // mesma declaração a cada bem transformaria o safeguard em formalidade clicada.
                if (oferta.sensivel && !st.finalidadeDeclarada) {
                    html += '<label class="inv-rotulo" for="inv-oferta-fin-' + sufixo + '-' + indice + '">'
                        + 'Motivo da investigação</label>'
                        + '<textarea id="inv-oferta-fin-' + sufixo + '-' + indice + '" '
                        + 'data-oferta-finalidade="' + indice + '" class="inv-campo" rows="3" maxlength="2000" '
                        + 'placeholder="Escreva ou use um atalho abaixo"></textarea>';
                }

                html += '<button type="button" class="inv-btn inv-acao-btn" data-oferta-inline="' + indice + '"'
                    + (bloqueada ? ' disabled' : '') + '>'
                    + esc(oferta.botao || (usaCota(oferta) ? 'Consultar com a cota' : Number(oferta.preco) === 0 ? 'Consultar · Incluso' : 'Consultar por ' + dinheiro(oferta.preco)))
                    + '</button>'
                    + (bloqueada
                        ? '<p class="inv-dica">' + esc(oferta.motivo || 'Esta consulta ainda não está liberada.') + '</p>'
                        : '')
                    + '</div>';
            });

            // 🔴 A dica é por TIPO de oferta, não fixa. Enquanto ela era um parágrafo único sobre
            // imóvel e cartório, o card de veículo — que executa aqui mesmo e não tem emolumento —
            // dizia ao usuário para ir a outra tela pedir com "os dados do imóvel já preenchidos".
            return html + (temLink
                ? '<p class="inv-dica">O pedido de documento de cartório é feito no painel de '
                    + 'consultas, com os dados do imóvel já preenchidos. É repasse de emolumento: '
                    + 'o valor final depende da serventia escolhida.</p>'
                : '') + '</div></div>';
        }

        /**
         * O que cada restrição significa para quem vai penhorar.
         *
         * 🔴 Nome de restrição não é autoexplicativo e a diferença entre elas é a diferença entre
         * ter e não ter o que penhorar: "Alienação fiduciária" diz que o dono registral é o banco,
         * "Principal condutor" não é ônus nenhum. Sem a frase ao lado, a lista era um enum copiado
         * da origem — e o card já dizia "2 restrições" sem dizer quais.
         *
         * Chave normalizada (minúscula, sem acento) porque a origem escreve em caixa alta e o
         * dicionário da fonte já traduziu para texto acentuado.
         */
        var EXPLICACAO_RESTRICAO = {
            'alienacao fiduciaria': 'Financiado com garantia: o dono registral é o credor até a quitação. '
                + 'A penhora alcança os direitos do devedor sobre o veículo, não o veículo.',
            'arrendamento mercantil (leasing)': 'O veículo é do arrendador. O alvo tem posse e opção de '
                + 'compra, o bem em si não responde por dívida dele.',
            'reserva de dominio': 'A propriedade só passa ao comprador depois da última parcela.',
            'principal condutor': 'Registro de quem dirige habitualmente, para efeito de seguro. '
                + 'Não é ônus e não impede penhora.',
            'bloqueio judicial': 'Outro processo já alcançou o veículo: a transferência está bloqueada '
                + 'por ordem judicial.',
            'bloqueio judicial (renajud)': 'Outro juízo bloqueou o veículo pelo RENAJUD: há credor na '
                + 'frente, e a ordem aparece no prontuário do Detran.',
            'restricao judicial': 'Ordem judicial averbada no registro do veículo.',
            'roubo ou furto': 'O veículo consta com ocorrência de roubo ou furto no registro.',
            'comunicacao de venda': 'O vendedor comunicou a venda ao Detran. O cadastro pode não refletir '
                + 'quem é o dono hoje.',
            'restricao administrativa': 'Impedimento administrativo do órgão de trânsito.',
            'restricao tributaria': 'Débito tributário averbado contra o veículo.',
            'inspecao pendente': 'Inspeção obrigatória em atraso, impedimento administrativo, não ônus.',
        };

        function chaveRestricao(texto) {
            return String(texto || '')
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .toLowerCase()
                .trim();
        }

        /**
         * As restrições do veículo, uma a uma, na ficha que abre ao clicar no card.
         *
         * O card mostra QUANTAS (é o que cabe em 280px); aqui vão QUAIS, com o que cada uma
         * significa. Sem restrição confirmada o bloco não existe: dizer "nenhuma" duas vezes na
         * mesma ficha (a tabela acima já diz) é ruído.
         */

        /**
         * Zona e domínio do imóvel no drawer do nó.
         *
         * 🔴 O markup vem de `window.bemClassificacaoMarkup` (`public/js/bem-classificacao.js`), que é
         * também quem escuta o clique e grava. Reescrever o formulário aqui criaria um segundo
         * caminho para o mesmo POST — e a precedência entre a declaração do usuário e a inferência do
         * INCRA passaria a existir em dois lugares.
         *
         * Silencioso quando o nó não é imóvel, ou quando o servidor não mandou a URL (bem sem id
         * gravado): botão que não grava é pior que botão ausente.
         */
        function blocoClassificacaoImovel(no) {
            if (!ehNoImovel(no) || !no.bem || !no.bem.classificacao_url) { return ''; }
            if (typeof window.bemClassificacaoMarkup !== 'function') { return ''; }

            return '<div class="inv-secao">' + window.bemClassificacaoMarkup(no.bem) + '</div>';
        }
        function blocoRestricoesVeiculo(no) {
            var lista = (no.bem && no.bem.detalhes && no.bem.detalhes.restricoes) || [];

            if (!Array.isArray(lista)) { lista = lista ? [lista] : []; }
            if (!lista.length) { return ''; }

            return '<div class="inv-secao">'
                + '<div class="inv-secao-titulo">Restrições no registro · ' + lista.length + '</div>'
                + lista.map(function (restricao, indice) {
                    return linhaDl(
                        lista.length > 1 ? 'Restrição ' + (indice + 1) : 'Restrição',
                        String(restricao),
                        EXPLICACAO_RESTRICAO[chaveRestricao(restricao)] || '',
                    );
                }).join('')
                + '<p class="inv-dica">Restrição vem do registro do veículo consultado por placa. '
                + 'A prova para o processo é o prontuário do Detran.</p>'
                + '</div>';
        }

        /**
         * A oferta que consulta SEM SAIR do canvas.
         *
         * 🔴 Não reusa o `executar()` do nó de pessoa de propósito. Aquele caminho repinta ações,
         * lê pedidos e recarrega o catálogo do NÓ — tudo indexado por documento, que um bem não
         * tem. Aqui a entrega é outra e menor: cobra, espera o lote e recarrega o quadro, porque o
         * que muda depois da confirmação é o próprio bem (de `indício` para `proprietário` ou
         * `ex-proprietário`), e ele é derivado no servidor.
         */
        function ligarOfertasInline(no, quadro) {
            var ofertas = (no.bem && no.bem.ofertas) || [];

            quadro.querySelectorAll('button[data-oferta-inline]').forEach(function (botao) {
                botao.addEventListener('click', async function () {
                    var tokenOferta = inspetorToken;
                    function contextoAtual() {
                        return !sinal.aborted && tokenOferta === inspetorToken && inspetorNo === no.id && botao.isConnected;
                    }
                    var indice = Number(botao.getAttribute('data-oferta-inline'));
                    var oferta = ofertas[indice];
                    var alvo = no.bem && no.bem.alvo_consulta;

                    if (!oferta) { return; }

                    // Sem ficha não há a quem debitar. Acontece com bem de alvo removido do
                    // acervo: o quadro ainda o desenha, a cobrança não teria destino.
                    if (!alvo || !alvo.tipo || !alvo.id) {
                        status('este bem não está ligado a uma ficha: abra o alvo para consultar');
                        return;
                    }

                    var rotuloOriginal = botao.textContent;
                    botao.disabled = true;
                    botao.textContent = 'Consultando…';

                    try {
                        if (oferta.sensivel && !st.finalidadeDeclarada) {
                            var campo = quadro.querySelector('[data-oferta-finalidade="' + indice + '"]');
                            var finalidade = String(campo ? campo.value : '').trim();

                            // Recusa no navegador, com o mesmo teto do servidor: um POST que já se
                            // sabe que volta 422 é ruído, e o botão já está desabilitado.
                            if (finalidade.length < FINALIDADE_MIN) {
                                throw new Error('Descreva a finalidade em pelo menos ' + FINALIDADE_MIN
                                    + ' caracteres. Ela fica registrada na trilha da investigação.');
                            }

                            var declarada = await postJson('/app/investigacao/' + st.id + '/finalidade', {
                                finalidade: finalidade,
                            });
                            st.finalidadeDeclarada = declarada.finalidade;
                        }

                        var corpo = {
                            fontes: oferta.chaves,
                            tab_id: st.tabId,
                            participante_ids: alvo.tipo === 'participante' ? [alvo.id] : [],
                            cliente_ids: alvo.tipo === 'cliente' ? [alvo.id] : [],
                        };

                        if (usaCota(oferta) && !oferta.cota.cartorio) corpo.total_confirmado = 0;

                        // 🔴 O parâmetro viaja no `dados_pf`, o MESMO campo que a etapa 2 de
                        // `/app/consultas` preenche e o mesmo validador do outro lado. Aqui ele não
                        // é digitado: é o identificador do bem que o usuário clicou.
                        var parametros = oferta.parametros_automaticos || {};

                        if (Object.keys(parametros).length) {
                            corpo.dados_pf = [Object.assign({ tipo: alvo.tipo, id: alvo.id }, parametros)];
                        }

                        if (oferta.sensivel && st.finalidadeDeclarada) {
                            corpo.finalidade_sensivel = st.finalidadeDeclarada;
                        }

                        var dados = await postJson('/app/consulta/nova/fontes/executar', corpo);

                        if (sinal.aborted) { return; }

                        status('consultando ' + (oferta.titulo || 'o bem')
                            + (dados.valor_cobrado_reais > 0 ? ' · ' + dinheiro(dados.valor_cobrado_reais) : ' · Incluso'));

                        // Daqui para baixo quem fala é o painel padrão de processamento — o mesmo
                        // `montarPainelExecucao` do nó de pessoa, com barra, spinner, etapa, cronômetro e
                        // o aviso de origem lenta. A lista de ofertas sai do caminho enquanto roda:
                        // deixar o botão "Consultar por R$ 1,00" ao lado da barra convida ao
                        // segundo clique, que é o segundo débito.
                        marcarRodando(no, dados.consulta_lote_id, oferta);
                        if (contextoAtual()) { mostrarExecucaoDaOferta(no, quadro); }

                        await esperarLote(dados.consulta_lote_id, function (snapshot) {
                            aplicarProgresso(no, snapshot);
                        });

                        pararRodando(no);
                        status('consulta concluída · atualizando o quadro…');
                        await recarregar();

                        // Reabre o painel DEPOIS da recarga: o bem foi rederivado no servidor e o
                        // objeto `no` desta closure é o de antes — repintar com ele mostraria o
                        // indício que a consulta acabou de substituir.
                        var atualizado = st.nos && st.nos.filter(function (n) { return n.id === no.id; })[0];
                        if (atualizado && contextoAtual()) { abrirQuadroInformacoes(atualizado); }
                    } catch (e) {
                        pararRodando(no);
                        if (!contextoAtual()) { return; }
                        esconderExecucaoDaOferta(quadro);
                        botao.disabled = false;
                        botao.textContent = rotuloOriginal;
                        status(e.message || 'não deu para consultar agora');
                    }
                }, { signal: sinal });
            });
        }

        /** Troca a lista de ofertas pelo painel de processamento, dentro do próprio drawer. */
        function mostrarExecucaoDaOferta(no, quadro) {
            var caixa = quadro.querySelector('[data-inv-oferta-execucao]');
            var lista = quadro.querySelector('[data-inv-ofertas-lista]');

            if (lista) { lista.hidden = true; }
            if (!caixa) { return; }

            caixa.hidden = false;
            montarPainelExecucao(no, caixa);
        }

        function esconderExecucaoDaOferta(quadro) {
            var caixa = quadro.querySelector('[data-inv-oferta-execucao]');
            var lista = quadro.querySelector('[data-inv-ofertas-lista]');

            if (caixa) { caixa.hidden = true; caixa.textContent = ''; }
            if (lista) { lista.hidden = false; }
        }

        /**
         * Espera o lote fechar. ~5 min a 2 s, o mesmo teto do acompanhamento do nó de pessoa.
         *
         * `aoTique` recebe o snapshot de CADA leitura de status — é ele que alimenta a barra de
         * progresso da oferta em linha com o mesmo dado (`progresso`, `etapa_label`, `mensagem`)
         * que a barra de `/app/consultas` consome.
         */
        function esperarLote(loteId, aoTique) {
            return new Promise(function (resolve, reject) {
                var tentativas = 0;

                (function tick() {
                    if (sinal.aborted) { reject(new Error('Navegação encerrada.')); return; }
                    tentativas++;

                    fetch('/app/consulta/lote/' + loteId + '/status', {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                    }).then(function (r) { return r.json(); }).then(function (dados) {
                        var estado = (dados && dados.status) || '';

                        if (typeof aoTique === 'function') { aoTique(dados); }

                        if (estado === 'pendente' || estado === 'processando') {
                            if (tentativas >= 150) {
                                reject(new Error('a consulta demorou demais; recarregue o quadro'));

                                return;
                            }

                            window.setTimeout(tick, 2000);

                            return;
                        }

                        if (estado === 'erro') {
                            reject(new Error('a consulta falhou: ' + ((dados && dados.mensagem) || 'sem detalhe')));

                            return;
                        }

                        resolve(dados);
                    }).catch(function () {
                        reject(new Error('não deu para acompanhar a consulta; recarregue o quadro'));
                    });
                })();
            });
        }

        // ── Nó manual ────────────────────────────────────────────────────────

        /**
         * Anotação livre no quadro: a pessoa que ninguém consulta, o imóvel que veio da petição, o
         * lembrete de onde a linha se perdeu.
         *
         * 🔴 É o ÚNICO nó cujo conteúdo mora no jsonb — todo o resto é derivado. Por isso ele nasce
         * marcado `manual`, com borda tracejada e sem badge de confiança: nada aqui foi verificado
         * em base nenhuma, e um card igual aos outros afirmaria o contrário.
         */
        function blocoManual(no) {
            var sufixo = String(no.id).replace(/[^A-Za-z0-9_-]/g, '-');
            return '<div class="inv-secao">'
                + '<div class="inv-aviso">' + (no.tipo_manual === 'imagem'
                    ? 'Imagem enviada por você. Ela é evidência anexada ao caso, não fato confirmado por uma fonte.'
                    : 'Anotação sua. Nada aqui veio de base oficial, o quadro guarda o texto como você escreveu.') + '</div>'
                + '<label class="inv-rotulo" for="inv-man-rotulo-' + sufixo + '">Título</label>'
                + '<input id="inv-man-rotulo-' + sufixo + '" data-inv-man-rotulo class="inv-campo" maxlength="120" value="' + esc(no.rotulo || '') + '">'
                + '<label class="inv-rotulo" for="inv-man-sub-' + sufixo + '">Linha de apoio</label>'
                + '<input id="inv-man-sub-' + sufixo + '" data-inv-man-sub class="inv-campo" maxlength="120" value="' + esc(no.sub || '') + '">'
                + '</div>';
        }

        /**
         * Liga o painel de imagens: completa a prévia se ela ainda não chegou e troca a foto
         * parada pelo panorama arrastável sob clique.
         */
        function ligarPreviaLocalizacao(no, quadro) {
            if (no.estado !== 'informacao' || no.tipo_informacao !== 'localizacao') { return; }

            function ligarBotaoRua() {
                var botao = quadro.querySelector('[data-inv-abrir-rua]');
                var destino = quadro.querySelector('[data-inv-rua]');
                var previa = previaDoNo(no);

                if (!botao || !destino || !previa || !previa.fachada) { return; }

                botao.addEventListener('click', function () {
                    // O iframe do Google só entra sob clique: ele é gratuito e ilimitado, mas
                    // carregar um por card aberto encheria o canvas de players de mapa.
                    destino.innerHTML = '<iframe class="inv-previa-rua" src="' + esc(previa.fachada.incorporavel)
                        + '" allowfullscreen loading="lazy" referrerpolicy="no-referrer-when-downgrade"'
                        + ' title="Panorama da rua"></iframe>';
                    botao.remove();
                });
            }

            if (previaDoNo(no)) { ligarBotaoRua(); return; }

            if (!no.previa || !no.previa.token) { return; }

            carregarPrevia(no).then(function () {
                var painel = quadro.querySelector('[data-inv-previa-painel]');

                if (!painel) { return; }

                var html = blocoPreviaLocalizacao(no);

                if (!html) { painel.remove(); return; }

                painel.outerHTML = html;
                ligarBotaoRua();
            });
        }

        function ligarManual(no, quadro) {
            var campoRotulo = quadro.querySelector('[data-inv-man-rotulo]');
            var campoSub = quadro.querySelector('[data-inv-man-sub]');
            var excluir = quadro.querySelector('[data-inv-excluir-manual]');

            if (campoRotulo) {
                campoRotulo.addEventListener('input', function () {
                    no.rotulo = campoRotulo.value;
                    var titulo = quadro.querySelector('.inv-info-titulo');
                    if (titulo) { titulo.textContent = no.rotulo || 'Anotação'; }
                    if (inspetorNo === no.id && drawerTitulo) { drawerTitulo.textContent = no.rotulo || 'Anotação'; }
                    agendarSalvar();
                }, { signal: sinal });
                campoRotulo.addEventListener('blur', function () { redesenharNo(no); }, { signal: sinal });
            }

            if (campoSub) {
                campoSub.addEventListener('input', function () {
                    no.sub = campoSub.value;
                    if (inspetorNo === no.id && drawerSub) { drawerSub.textContent = no.sub || ''; }
                    agendarSalvar();
                }, { signal: sinal });
                campoSub.addEventListener('blur', function () { redesenharNo(no); }, { signal: sinal });
            }

            if (excluir) {
                excluir.addEventListener('click', function () {
                    removerNo(no);
                }, { signal: sinal });
            }
        }

        function adicionarNota(tipo) {
            var area = canvas.getBoundingClientRect();
            var id = 'man_' + ((window.crypto && window.crypto.randomUUID)
                ? window.crypto.randomUUID().slice(0, 12)
                : Math.random().toString(36).slice(2, 14));

            var no = {
                id: id,
                estado: 'manual',
                tipo_manual: 'nota',
                nivel: 1,
                documento: null,
                mascara: null,
                tipo_pessoa: null,
                rotulo: tipo === 'item' ? 'Item manual' : 'Anotação',
                sub: null,
                alvo: null,
                bem: null,
                meta: {},
                // Nasce no centro do que está à vista, não na origem do mundo: criado fora da
                // tela, o card parece não ter sido criado.
                x: Math.round(((area.width / 2) - st.view.x) / st.view.z / 8) * 8 - LARGURA_NO / 2,
                y: Math.round(((area.height / 2) - st.view.y) / st.view.z / 8) * 8,
                oculto: false,
                nota: null,
            };

            empilharDesfazer();
            st.nos.push(no);
            st.porId[no.id] = no;
            camadaNos.appendChild(criarNo(no));

            selecionar(no.id);
            abrirQuadroInformacoes(no);
            desenharMinimapa();
            agendarSalvar();

            trocarAbaInspetor(tipo === 'item' ? 'ficha' : 'notas', false);
            renderListaCaso();
            var campo = drawerCorpo.querySelector(tipo === 'item' ? '[data-inv-man-rotulo]' : '[data-inv-nota]');
            if (campo) { campo.focus(); campo.select(); }
        }

        async function adicionarImagem(arquivo) {
            if (!arquivo) { return; }

            var input = document.getElementById('inv-imagem-arquivo');
            var botao = document.getElementById('inv-add-imagem');
            var form = new FormData();
            form.append('imagem', arquivo);
            if (botao) { botao.disabled = true; }
            status('enviando imagem…');

            try {
                var enviada = await postForm('/app/investigacao/' + st.id + '/imagem', form);
                var area = canvas.getBoundingClientRect();
                var id = 'img_' + ((window.crypto && window.crypto.randomUUID)
                    ? window.crypto.randomUUID().slice(0, 12)
                    : Math.random().toString(36).slice(2, 14));
                var no = {
                    id: id,
                    estado: 'manual',
                    tipo_manual: 'imagem',
                    arquivo_id: enviada.arquivo_id,
                    imagem_url: enviada.url,
                    nivel: 1,
                    documento: null,
                    mascara: null,
                    tipo_pessoa: null,
                    rotulo: enviada.nome || 'Imagem',
                    sub: 'Imagem enviada por você',
                    alvo: null,
                    bem: null,
                    meta: {},
                    x: Math.round(((area.width / 2) - st.view.x) / st.view.z / 8) * 8 - LARGURA_NO / 2,
                    y: Math.round(((area.height / 2) - st.view.y) / st.view.z / 8) * 8,
                    oculto: false,
                    nota: null,
                };

                empilharDesfazer();
                st.nos.push(no);
                indexar();
                desenhar();
                selecionar(no.id);
                abrirQuadroInformacoes(no);
                agendarSalvar();
                status('imagem inserida');
            } catch (e) {
                status('erro: ' + e.message);
            } finally {
                if (botao) { botao.disabled = false; }
                if (input) { input.value = ''; }
            }
        }

        // ── Busca no quadro ──────────────────────────────────────────────────

        function normalizar(texto) {
            return String(texto || '')
                .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                .toLowerCase();
        }

        /**
         * Apaga o que não casa em vez de esconder.
         *
         * Numa rede, achar o nó sem ver a vizinhança dele não localiza nada — o que interessa é
         * ONDE ele está. Por isso o não-casado fica translúcido e continua no lugar.
         */
        function filtrar(termo) {
            var alvo = normalizar(termo).trim();
            var achados = [];

            st.nos.forEach(function (no) {
                var el = st.elementos[no.id];
                if (!el) { return; }

                if (alvo === '') {
                    el.classList.remove('is-apagado', 'is-achado');
                    return;
                }

                var texto = normalizar([no.rotulo, no.sub, no.documento, no.nota,
                    no.bem && no.bem.identificador].filter(Boolean).join(' '));
                var casa = texto.indexOf(alvo) !== -1;

                el.classList.toggle('is-apagado', !casa);
                el.classList.toggle('is-achado', casa);

                if (casa) { achados.push(no); }
            });

            svg.querySelectorAll('.inv-aresta-grupo').forEach(function (grupo) {
                grupo.classList.toggle('is-apagada', alvo !== '');
            });

            if (alvo !== '') {
                status(achados.length + (achados.length === 1 ? ' nó casa' : ' nós casam') + ' com "' + termo.trim() + '"');
            }

            renderListaCaso();
            return achados;
        }

        function focarNo(no) {
            var area = canvas.getBoundingClientRect();
            st.view.x = area.width / 2 - ((no.x || 0) + larguraNaLeitura(no) / 2) * st.view.z;
            st.view.y = area.height / 2 - ((no.y || 0) + alturaDe(no) / 2) * st.view.z;
            aplicarView();
        }

        // ── Ocultos ──────────────────────────────────────────────────────────

        function atualizarOcultos() {
            var botao = document.getElementById('inv-ocultos');
            if (!botao) { return; }

            var quantos = st.nos.filter(function (n) { return n.oculto; }).length;
            var contador = document.getElementById('inv-ocultos-total');
            var rotulo = 'Mostrar ' + quantos + (quantos === 1 ? ' nó oculto' : ' nós ocultos');

            botao.hidden = quantos === 0;
            botao.setAttribute('aria-label', rotulo);
            botao.setAttribute('data-label', rotulo);
            if (contador) { contador.textContent = String(quantos); }
        }

        function mostrarOcultos() {
            empilharDesfazer();
            st.nos.forEach(function (no) { no.oculto = false; });
            desenhar();
            atualizarOcultos();
            agendarSalvar();
        }

        // ── Removidos do quadro ─────────────────────────────────────────────

        function sincronizarDetalhesRemovidos() {
            st.nosRemovidosDetalhes = st.nosRemovidosDetalhes.filter(function (item) {
                return st.nosRemovidos.indexOf(item.id) !== -1;
            });
            st.arestasRemovidasDetalhes = st.arestasRemovidasDetalhes.filter(function (item) {
                return st.arestasRemovidas.indexOf(item.id) !== -1;
            });
        }

        function removidosRelacionados(noId) {
            var relacionados = [];

            st.nosRemovidosDetalhes.forEach(function (item) {
                var toca = (item.relacoes || []).some(function (relacao) {
                    return relacao.no_id === noId;
                });
                if (toca) { relacionados.push('no:' + item.id); }
            });
            st.arestasRemovidasDetalhes.forEach(function (item) {
                if (item.de === noId || item.para === noId) {
                    relacionados.push('aresta:' + item.id);
                }
            });

            return relacionados.filter(function (id, indice, todos) {
                return todos.indexOf(id) === indice;
            });
        }

        function atualizarRemovidos() {
            sincronizarDetalhesRemovidos();

            var botao = document.getElementById('inv-removidos');
            var contador = document.getElementById('inv-removidos-total');
            var painel = document.getElementById('inv-removidos-painel');
            var lista = document.getElementById('inv-removidos-lista');
            var total = st.nosRemovidos.length + st.arestasRemovidas.length;

            if (painel && total === 0) { painel.hidden = true; }
            if (botao) {
                botao.hidden = total === 0;
                botao.setAttribute('aria-label', total + (total === 1 ? ' item removido' : ' itens removidos'));
                botao.setAttribute('data-label', 'Itens removidos (' + total + ')');
                botao.setAttribute('aria-expanded', painel && !painel.hidden ? 'true' : 'false');
            }
            if (contador) { contador.textContent = String(total); }
            if (!lista) { return; }

            var itens = [];
            st.nosRemovidosDetalhes.forEach(function (item) {
                var relacoes = (item.relacoes || []).length;
                var apoio = item.sub || (relacoes > 0
                    ? relacoes + (relacoes === 1 ? ' relação preservada na fonte' : ' relações preservadas na fonte')
                    : (item.disponivel ? 'Elemento derivado da fonte' : 'Não consta na fonte atual'));
                itens.push('<div class="inv-removido-item">'
                    + '<div><strong>' + esc(item.rotulo) + '</strong><span>' + esc(apoio) + '</span></div>'
                    + '<button type="button" class="inv-restaurar" data-inv-restaurar-tipo="no" data-inv-restaurar-id="' + esc(item.id) + '">Restaurar</button>'
                    + '</div>');
            });
            st.arestasRemovidasDetalhes.forEach(function (item) {
                var extremos = [item.de_rotulo, item.para_rotulo].filter(Boolean).join(' ↔ ')
                    || (item.disponivel ? 'Relação derivada da fonte' : 'Não consta na fonte atual');
                itens.push('<div class="inv-removido-item">'
                    + '<div><strong>' + esc(item.rotulo) + '</strong><span>' + esc(extremos) + '</span></div>'
                    + '<button type="button" class="inv-restaurar" data-inv-restaurar-tipo="aresta" data-inv-restaurar-id="' + esc(item.id) + '">Restaurar</button>'
                    + '</div>');
            });

            lista.innerHTML = itens.join('');
            lista.querySelectorAll('[data-inv-restaurar-id]').forEach(function (restaurar) {
                restaurar.addEventListener('click', function () {
                    restaurarRemovido(
                        restaurar.getAttribute('data-inv-restaurar-tipo'),
                        restaurar.getAttribute('data-inv-restaurar-id'),
                        restaurar
                    );
                });
            });
        }

        async function restaurarRemovido(tipo, id, botao) {
            if (st.salvando) {
                status('aguarde o salvamento atual e tente restaurar novamente');
                return;
            }

            var nosAntes = st.nosRemovidos.slice();
            var arestasAntes = st.arestasRemovidas.slice();
            var detalhesNosAntes = st.nosRemovidosDetalhes.slice();
            var detalhesArestasAntes = st.arestasRemovidasDetalhes.slice();
            var revisaoAntes = st.revisaoLocal;

            empilharDesfazer();
            if (tipo === 'aresta') {
                st.arestasRemovidas = st.arestasRemovidas.filter(function (item) { return item !== id; });
            } else {
                st.nosRemovidos = st.nosRemovidos.filter(function (item) { return item !== id; });
            }
            sincronizarDetalhesRemovidos();
            atualizarRemovidos();
            st.revisaoLocal++;
            if (st.salvarTimer) { window.clearTimeout(st.salvarTimer); st.salvarTimer = null; }
            if (botao) { botao.disabled = true; }
            status('restaurando item…');

            var salvou = await salvar();
            if (!salvou) {
                st.nosRemovidos = nosAntes;
                st.arestasRemovidas = arestasAntes;
                st.nosRemovidosDetalhes = detalhesNosAntes;
                st.arestasRemovidasDetalhes = detalhesArestasAntes;
                st.revisaoLocal = revisaoAntes;
                st.pilhaDesfazer.pop();
                atualizarRemovidos();
                status('não foi possível restaurar o item');
                return;
            }

            var painel = document.getElementById('inv-removidos-painel');
            await recarregar();
            if (painel && st.nosRemovidos.length + st.arestasRemovidas.length === 0) { painel.hidden = true; }
            atualizarRemovidos();
            status('item restaurado no quadro');
        }

        // ── Exportar ─────────────────────────────────────────────────────────

        /**
         * Baixa o quadro como PNG.
         *
         * O desenho sai da MEDIÇÃO do card que está na tela: cada caixa vira `<rect>`, cada linha
         * visual de texto vira um `<text>` na coordenada que o navegador já calculou, cada ícone
         * é o próprio `<svg>` do card. Continua sem dependência nova (`html2canvas`) e sem
         * `foreignObject`, que rasteriza diferente em cada browser.
         *
         * 🔴 A versão anterior redesenhava o card à mão e conhecia três coisas: chip, título e as
         * linhas de meta. Ficavam de fora o kicker de origem, a nota, a miniatura do endereço, o
         * ícone do tipo e — por um `return` antecipado — TODO o corpo dos nós de dado cadastral,
         * que num quadro com telefone, e-mail e localização é a maior parte dos cards. Medir o DOM
         * é o que faz conteúdo novo no card aparecer na imagem sem ninguém lembrar de redesenhá-lo.
         *
         * O que se perde de propósito: sombra, gradiente e os controles que só existem no hover
         * (invisíveis na tela, portanto fora da imagem).
         *
         * ⚠️ O link de download é criado em JS e NÃO leva `data-link`: o interceptor do SPA
         * injetaria o binário no `#app` ([[feedback-spa-datalink-download]]).
         */
        async function exportarPng() {
            var cartoes = st.nos.filter(function (no) {
                return !no.oculto && st.elementos[no.id];
            }).map(function (no) { return st.elementos[no.id]; });

            if (cartoes.length === 0) {
                status('nada para exportar');
                return;
            }

            status('preparando imagem…');

            // Grupos primeiro: na tela eles são o fundo dos cards que envolvem.
            var raizes = Array.prototype.slice.call(camadaNos.querySelectorAll('.inv-grupo-layout'))
                .concat(cartoes);

            var ctx = {
                base: camadaNos.getBoundingClientRect(),
                escala: st.view.z || 1,
                partes: [],
                defs: [],
                caixa: { minX: Infinity, minY: Infinity, maxX: -Infinity, maxY: -Infinity },
                imagens: await imagensDoQuadro(raizes),
                seq: 0,
            };

            arestasEmSvg(ctx);
            raizes.forEach(function (el) { pintarElemento(el, ctx, null); });

            if (!isFinite(ctx.caixa.minX)) {
                status('nada para exportar');
                return;
            }

            var margem = 40;
            var largura = Math.ceil(ctx.caixa.maxX - ctx.caixa.minX + margem * 2);
            var altura = Math.ceil(ctx.caixa.maxY - ctx.caixa.minY + margem * 2);
            var dx = margem - ctx.caixa.minX;
            var dy = margem - ctx.caixa.minY;

            // O fundo pertence à área inteira do arquivo, não ao mundo deslocado. Se o `<rect>`
            // entrasse no grupo, a margem esquerda/superior ficaria transparente exatamente no
            // PNG que o usuário baixa.
            var svgTexto = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"'
                + ' width="' + largura + '" height="' + altura + '">'
                + '<defs>' + ctx.defs.join('') + '</defs>'
                + '<rect width="' + largura + '" height="' + altura + '" fill="#f8fafc"/>'
                + '<g transform="translate(' + arred(dx) + ',' + arred(dy) + ')">' + ctx.partes.join('') + '</g></svg>';

            // 2x é o dobro de nitidez do quadro; o teto de lado do canvas (16384px nos navegadores
            // atuais) vem antes disso num quadro grande, e estourá-lo faz `toBlob` devolver nulo —
            // ou seja, nenhuma imagem. Cair para menos de 2x entrega o arquivo.
            var escala = Math.min(2, 16384 / Math.max(largura, altura, 1));
            var tela = document.createElement('canvas');
            tela.width = Math.floor(largura * escala);
            tela.height = Math.floor(altura * escala);

            var contexto = tela.getContext('2d');
            var img = new Image();

            img.onload = function () {
                contexto.setTransform(escala, 0, 0, escala, 0, 0);
                contexto.drawImage(img, 0, 0);

                tela.toBlob(function (blob) {
                    if (!blob) { status('o navegador recusou gerar a imagem'); return; }

                    var url = URL.createObjectURL(blob);
                    var link = document.createElement('a');
                    var nome = document.getElementById('inv-nome');

                    link.href = url;
                    link.download = 'investigacao-' + normalizar(nome ? nome.value : 'quadro')
                        .replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 60) + '.png';
                    document.body.appendChild(link);
                    link.click();
                    link.remove();
                    URL.revokeObjectURL(url);

                    status('imagem baixada');
                }, 'image/png');
            };

            img.onerror = function () { status('não deu para gerar a imagem'); };
            img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svgTexto);
        }

        /**
         * As arestas já vivem em coordenadas de mundo: aqui é cópia, não medição.
         *
         * As pílulas vão TODAS depois das linhas, como na tela (as duas camadas do SVG): emitir
         * cada uma logo abaixo da sua linha faria o PNG baixado divergir do que a pessoa vê, com
         * o nome do vínculo riscado pela linha da aresta seguinte.
         */
        function arestasEmSvg(ctx) {
            var rotulos = [];

            st.arestas.forEach(function (aresta) {
                var grupo = svg.querySelector('[data-aresta="' + CSS.escape(aresta.id) + '"]');
                if (!grupo || grupo.getAttribute('display') === 'none') { return; }

                var d = grupo.firstChild.getAttribute('d');
                if (!d) { return; }

                var tracejada = grupo.firstChild.getAttribute('class').indexOf('is-tracejada') !== -1;

                try {
                    var limite = grupo.getBBox();
                    registrar(ctx, { x: limite.x, y: limite.y, w: limite.width, h: limite.height });
                } catch (e) { /* aresta sem geometria mensurável */ }

                ctx.partes.push('<path d="' + escXml(d) + '" fill="none" stroke="' + escXml(aresta.cor || '#94a3b8')
                    + '" stroke-width="1.6"' + (tracejada ? ' stroke-dasharray="5 4"' : '') + '/>');

                var grupoRotulo = rotuloDaAresta(aresta.id);
                var badge = grupoRotulo ? grupoRotulo.querySelector('.inv-aresta-badge') : null;
                if (badge) {
                    var badgeX = Number(badge.getAttribute('data-centro-x')) || 0;
                    var badgeY = Number(badge.getAttribute('data-centro-y')) || 0;
                    var badgeLargura = Number(badge.getAttribute('data-largura')) || 58;
                    var textoBadge = badge.querySelector('.inv-aresta-rotulo');
                    rotulos.push('<g transform="translate(' + badgeX + ' ' + badgeY + ')">'
                        + '<rect x="' + (-badgeLargura / 2) + '" y="-10" width="' + badgeLargura
                        + '" height="20" rx="10" fill="#ffffff" stroke="#d5dee8"/>'
                        + '<circle cx="' + (-badgeLargura / 2 + 11) + '" cy="0" r="3.8" fill="'
                        + escXml(aresta.cor || '#64748b') + '" stroke="#ffffff" stroke-width="1.2"/>'
                        + '<text x="' + (-badgeLargura / 2 + 20) + '" y="0" font-size="9" font-weight="bold"'
                        + ' fill="#334155" dominant-baseline="central" font-family="Helvetica, Arial, sans-serif">'
                        + escXml(textoBadge ? textoBadge.textContent : aresta.rotulo) + '</text></g>');
                }
            });

            rotulos.forEach(function (peca) { ctx.partes.push(peca); });
        }

        /**
         * Uma subárvore do DOM vira SVG.
         *
         * O que a tela não mostra não entra: `display: none`, `visibility: hidden`, opacidade zero
         * e caixa vazia saem com a subárvore inteira. É por isso que os botões de ação e os
         * conectores — que só aparecem no hover — não sujam a imagem sem precisar de lista de
         * exceção por classe.
         */
        function pintarElemento(el, ctx, recorte) {
            // Controle é cromo de interface, não conteúdo. O conector fica visível no card mesmo
            // sem hover (opacidade .72), e num dossiê impresso ele é ruído colado na borda.
            if (el.matches && el.matches('.inv-no-conector, .inv-no-acoes, .inv-no-menu')) { return; }

            var estilo = window.getComputedStyle(el);

            if (estilo.display === 'none' || estilo.visibility === 'hidden') { return; }

            var opacidade = Number(estilo.opacity);

            if (!(opacidade > 0.01)) { return; }

            var rTela = el.getBoundingClientRect();

            if (rTela.width <= 0 || rTela.height <= 0) { return; }

            var caixa = paraMundo(rTela, ctx);
            var transparente = opacidade < 1;

            if (transparente) { ctx.partes.push('<g opacity="' + opacidade.toFixed(3) + '">'); }

            registrar(ctx, caixa);
            pintarFundo(estilo, caixa, ctx);

            var etiqueta = el.tagName.toLowerCase();

            if (etiqueta === 'img') {
                pintarImagem(el, estilo, caixa, ctx);
            } else if (etiqueta === 'svg') {
                pintarVetor(el, estilo, caixa, ctx);
            } else {
                var recorteFilhos = recorteDe(el, estilo, rTela, recorte);

                Array.prototype.forEach.call(el.childNodes, function (filho) {
                    if (filho.nodeType === 3) { pintarTexto(filho, estilo, ctx, recorteFilhos); return; }
                    if (filho.nodeType === 1) { pintarElemento(filho, ctx, recorteFilhos); }
                });
            }

            if (transparente) { ctx.partes.push('</g>'); }
        }

        /**
         * O retângulo que corta o conteúdo daqui para baixo, em coordenadas de TELA.
         *
         * Sem ele o título com `-webkit-line-clamp: 2` exportaria as cinco linhas que o navegador
         * escondeu — os caracteres continuam existindo e continuam tendo posição, só não são
         * pintados. `elipse` guarda se o corte na tela mostra reticências ou corta seco.
         */
        function recorteDe(el, estilo, rTela, herdado) {
            var corta = estilo.overflow !== 'visible'
                || estilo.getPropertyValue('-webkit-line-clamp') !== 'none';

            if (!corta) { return herdado; }

            var proprio = {
                left: rTela.left,
                top: rTela.top,
                right: rTela.right,
                bottom: rTela.bottom,
                elipse: estilo.textOverflow === 'ellipsis'
                    || estilo.getPropertyValue('-webkit-line-clamp') !== 'none',
            };

            if (!herdado) { return proprio; }

            return {
                left: Math.max(herdado.left, proprio.left),
                top: Math.max(herdado.top, proprio.top),
                right: Math.min(herdado.right, proprio.right),
                bottom: Math.min(herdado.bottom, proprio.bottom),
                elipse: herdado.elipse || proprio.elipse,
            };
        }

        /** Fundo e bordas de uma caixa. Sombra e gradiente ficam de fora: aqui não informam nada. */
        function pintarFundo(estilo, caixa, ctx) {
            var raio = Math.min(parseFloat(estilo.borderTopLeftRadius) || 0, caixa.w / 2, caixa.h / 2);

            if (corVisivel(estilo.backgroundColor)) {
                ctx.partes.push('<rect x="' + arred(caixa.x) + '" y="' + arred(caixa.y)
                    + '" width="' + arred(caixa.w) + '" height="' + arred(caixa.h)
                    + '" rx="' + arred(raio) + '" fill="' + escXml(estilo.backgroundColor) + '"/>');
            }

            var lados = ['Top', 'Right', 'Bottom', 'Left'].map(function (lado) {
                return {
                    largura: parseFloat(estilo['border' + lado + 'Width']) || 0,
                    estilo: estilo['border' + lado + 'Style'],
                    cor: estilo['border' + lado + 'Color'],
                };
            }).filter(function (lado) {
                return lado.largura > 0 && lado.estilo !== 'none' && corVisivel(lado.cor);
            });

            if (lados.length === 0) { return; }

            var uniforme = lados.length === 4 && lados.every(function (lado) {
                return lado.largura === lados[0].largura && lado.cor === lados[0].cor
                    && lado.estilo === lados[0].estilo;
            });

            if (uniforme) {
                var l = lados[0].largura;

                ctx.partes.push('<rect x="' + arred(caixa.x + l / 2) + '" y="' + arred(caixa.y + l / 2)
                    + '" width="' + arred(Math.max(caixa.w - l, 0)) + '" height="' + arred(Math.max(caixa.h - l, 0))
                    + '" rx="' + arred(Math.max(raio - l / 2, 0)) + '" fill="none" stroke="' + escXml(lados[0].cor)
                    + '" stroke-width="' + arred(l) + '"' + tracejadoDe(lados[0]) + '/>');

                return;
            }

            // Borda de um lado só é separador (o traço acima da meta, o pontilhado acima da nota):
            // uma linha por lado, cada uma com a espessura que o CSS deu àquele lado.
            ['Top', 'Right', 'Bottom', 'Left'].forEach(function (lado) {
                var largura = parseFloat(estilo['border' + lado + 'Width']) || 0;

                if (largura <= 0 || estilo['border' + lado + 'Style'] === 'none'
                    || !corVisivel(estilo['border' + lado + 'Color'])) { return; }

                var meio = largura / 2;
                var pontos = {
                    Top: [caixa.x, caixa.y + meio, caixa.x + caixa.w, caixa.y + meio],
                    Bottom: [caixa.x, caixa.y + caixa.h - meio, caixa.x + caixa.w, caixa.y + caixa.h - meio],
                    Left: [caixa.x + meio, caixa.y, caixa.x + meio, caixa.y + caixa.h],
                    Right: [caixa.x + caixa.w - meio, caixa.y, caixa.x + caixa.w - meio, caixa.y + caixa.h],
                }[lado];

                ctx.partes.push('<line x1="' + arred(pontos[0]) + '" y1="' + arred(pontos[1])
                    + '" x2="' + arred(pontos[2]) + '" y2="' + arred(pontos[3])
                    + '" stroke="' + escXml(estilo['border' + lado + 'Color'])
                    + '" stroke-width="' + arred(largura) + '"'
                    + tracejadoDe({ largura: largura, estilo: estilo['border' + lado + 'Style'] }) + '/>');
            });
        }

        function tracejadoDe(lado) {
            if (lado.estilo === 'dashed') {
                return ' stroke-dasharray="' + arred(lado.largura * 3) + ' ' + arred(lado.largura * 2) + '"';
            }

            if (lado.estilo === 'dotted') {
                return ' stroke-dasharray="' + arred(lado.largura) + ' ' + arred(lado.largura * 1.8)
                    + '" stroke-linecap="round"';
            }

            return '';
        }

        /**
         * Texto: uma `<text>` por LINHA VISUAL, na coordenada medida caractere a caractere.
         *
         * Medir é o que faz quebra de linha, alinhamento e corte por `overflow` saírem iguais aos
         * da tela sem reimplementar nenhum dos três. E `textLength` prende cada linha à largura
         * que ela tem no navegador: o rasterizador de `data:image/svg+xml` não baixa webfont, e
         * sem essa trava a linha escorreria na substituição de fonte.
         */
        function pintarTexto(no, estilo, ctx, recorte) {
            if (!no.nodeValue || !no.nodeValue.trim()) { return; }

            var linhas = linhasMedidas(no, recorte);

            if (linhas.length === 0) { return; }

            var espacamento = parseFloat(estilo.letterSpacing) || 0;
            var fonte = ' font-family="' + escXml(estilo.fontFamily) + '" font-size="'
                + arred(parseFloat(estilo.fontSize)) + '" font-weight="' + escXml(estilo.fontWeight) + '"'
                + (espacamento ? ' letter-spacing="' + arred(espacamento) + '"' : '');

            linhas.forEach(function (linha) {
                var caixa = paraMundo(linha, ctx);
                var texto = transformarTexto(linha.texto.replace(/\s+$/, ''), estilo.textTransform);

                if (!texto) { return; }

                if (linha.cortada) { texto += '…'; }

                registrar(ctx, caixa);

                // Linha cortada ganhou reticências e não cabe mais na largura medida: prender o
                // comprimento aqui espremeria o texto para dentro do recorte.
                var comprimento = !linha.cortada && caixa.w > 1 && texto.length > 1
                    ? ' textLength="' + arred(caixa.w) + '" lengthAdjust="spacingAndGlyphs"' : '';

                ctx.partes.push('<text x="' + arred(caixa.x) + '" y="' + arred(caixa.y + caixa.h / 2)
                    + '" fill="' + escXml(estilo.color) + '" dominant-baseline="central" xml:space="preserve"'
                    + fonte + comprimento + '>' + escXml(texto) + '</text>');
            });
        }

        /**
         * Agrupa os caracteres de um nó de texto nas linhas em que o navegador os pôs, descartando
         * o que o recorte esconde. Caractere a caractere porque é a única medida que o DOM dá de
         * graça — e um card tem algumas centenas deles, não milhares.
         */
        function linhasMedidas(no, recorte) {
            var texto = no.nodeValue;
            var intervalo = document.createRange();
            var linhas = [];
            var atual = null;
            var cortou = false;

            for (var i = 0; i < texto.length; i++) {
                intervalo.setStart(no, i);
                intervalo.setEnd(no, i + 1);

                var r = intervalo.getBoundingClientRect();

                // Quebra de linha e espaço colapsado não ocupam área: não são caractere pintado.
                if (r.width === 0 && r.height === 0) { continue; }

                if (recorte && (r.bottom > recorte.bottom + 0.5 || r.right > recorte.right + 0.5
                    || r.top < recorte.top - 0.5 || r.left < recorte.left - 0.5)) {
                    cortou = true;
                    continue;
                }

                var novaLinha = !atual || Math.abs(r.top - atual.top) > 1;

                // Espaço no começo da linha o navegador não mostra; incluí-lo empurraria o `x`.
                if (novaLinha && !texto[i].trim()) { continue; }

                if (novaLinha) {
                    atual = { texto: '', left: r.left, top: r.top, right: r.right, bottom: r.bottom, cortada: false };
                    linhas.push(atual);
                }

                atual.texto += texto[i];
                atual.right = Math.max(atual.right, r.right);
                atual.bottom = Math.max(atual.bottom, r.bottom);
                atual.top = Math.min(atual.top, r.top);
            }

            if (cortou && atual && recorte && recorte.elipse) { atual.cortada = true; }

            return linhas.map(function (linha) {
                linha.width = linha.right - linha.left;
                linha.height = linha.bottom - linha.top;

                return linha;
            });
        }

        function transformarTexto(texto, transformacao) {
            if (transformacao === 'uppercase') { return texto.toUpperCase(); }
            if (transformacao === 'lowercase') { return texto.toLowerCase(); }
            if (transformacao === 'capitalize') {
                return texto.replace(/(^|\s)(\S)/g, function (todo, antes, letra) {
                    return antes + letra.toUpperCase();
                });
            }

            return texto;
        }

        /** Foto do card. Sem os dados em `data:` a tira sai da imagem — melhor que um vazio preto. */
        function pintarImagem(el, estilo, caixa, ctx) {
            var dados = ctx.imagens[el.currentSrc || el.src];

            if (!dados) { return; }

            var raio = Math.min(parseFloat(estilo.borderTopLeftRadius) || 0, caixa.w / 2, caixa.h / 2);
            var abre = '';
            var fecha = '';

            if (raio > 0) {
                var id = 'inv-corte-' + (++ctx.seq);

                ctx.defs.push('<clipPath id="' + id + '"><rect x="' + arred(caixa.x) + '" y="' + arred(caixa.y)
                    + '" width="' + arred(caixa.w) + '" height="' + arred(caixa.h)
                    + '" rx="' + arred(raio) + '"/></clipPath>');
                abre = '<g clip-path="url(#' + id + ')">';
                fecha = '</g>';
            }

            ctx.partes.push(abre + '<image href="' + escXml(dados) + '" x="' + arred(caixa.x) + '" y="' + arred(caixa.y)
                + '" width="' + arred(caixa.w) + '" height="' + arred(caixa.h) + '" preserveAspectRatio="'
                + (estilo.objectFit === 'cover' ? 'xMidYMid slice' : 'xMidYMid meet') + '"/>' + fecha);
        }

        /** Ícone: o próprio `<svg>` do card, com tamanho medido e o `currentColor` já resolvido. */
        function pintarVetor(el, estilo, caixa, ctx) {
            var copia = el.cloneNode(true);

            copia.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
            copia.setAttribute('x', arred(caixa.x));
            copia.setAttribute('y', arred(caixa.y));
            copia.setAttribute('width', arred(caixa.w));
            copia.setAttribute('height', arred(caixa.h));
            copia.setAttribute('style', 'color: ' + estilo.color);

            ctx.partes.push(new XMLSerializer().serializeToString(copia));
        }

        /**
         * Todas as imagens visíveis viram `data:` ANTES do desenho: o PNG nasce de um `<img>` com
         * `src` de SVG, e dentro dele o navegador não busca nada na rede.
         */
        async function imagensDoQuadro(raizes) {
            var fontes = {};

            raizes.forEach(function (raiz) {
                Array.prototype.forEach.call(raiz.querySelectorAll('img'), function (img) {
                    var url = img.currentSrc || img.src;

                    if (url) { fontes[url] = true; }
                });
            });

            var mapa = {};

            await Promise.all(Object.keys(fontes).map(async function (url) {
                // A prévia do endereço vem do Google: se o CORS recusar, o card sai sem a tira em
                // vez de derrubar a exportação inteira.
                try { mapa[url] = await imagemComoDataUrl(url); } catch (e) { /* card segue sem foto */ }
            }));

            return mapa;
        }

        function imagemComoDataUrl(url) {
            return fetch(url, { credentials: 'same-origin' }).then(function (resposta) {
                if (!resposta.ok) { throw new Error('Imagem indisponível'); }
                return resposta.blob();
            }).then(function (blob) {
                return new Promise(function (resolve, reject) {
                    var leitor = new FileReader();
                    leitor.onload = function () { resolve(leitor.result); };
                    leitor.onerror = reject;
                    leitor.readAsDataURL(blob);
                });
            });
        }

        /** Retângulo de tela para coordenada de mundo — `.inv-nodes` está na origem do mundo. */
        function paraMundo(r, ctx) {
            return {
                x: (r.left - ctx.base.left) / ctx.escala,
                y: (r.top - ctx.base.top) / ctx.escala,
                w: r.width / ctx.escala,
                h: r.height / ctx.escala,
            };
        }

        /**
         * A moldura do arquivo sai do que foi PINTADO, não de `limites()`.
         *
         * O kicker de origem mora acima do card (`bottom: calc(100% + 5px)`) e os grupos de layout
         * são maiores que os nós que envolvem: medir só os cards cortava os dois na borda.
         */
        function registrar(ctx, caixa) {
            ctx.caixa.minX = Math.min(ctx.caixa.minX, caixa.x);
            ctx.caixa.minY = Math.min(ctx.caixa.minY, caixa.y);
            ctx.caixa.maxX = Math.max(ctx.caixa.maxX, caixa.x + caixa.w);
            ctx.caixa.maxY = Math.max(ctx.caixa.maxY, caixa.y + caixa.h);
        }

        function corVisivel(cor) {
            return !!cor && cor !== 'transparent' && !/^rgba\(.*,\s*0\)$/.test(cor);
        }

        function arred(valor) {
            return Math.round(valor * 100) / 100;
        }

        function escXml(texto) {
            return String(texto === null || texto === undefined ? '' : texto)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function rotuloMeta(chave) {
            var mapa = {
                // A linha saía como "Sugestao mesma pessoa" (a chave crua, sem acento).
                sugestao_mesma_pessoa: 'Possível mesma pessoa',
                sugestao_motivo: 'Motivo da sugestão',
                parente_de: 'Parente de',
                origem_parente: 'Origem',
                qualificacao: 'Qualificação',
                situacao_cadastral: 'Situação',
                situacao_cpf: 'Status CPF',
                renda_presumida: 'Renda presumida',
                renda_familiar: 'Renda familiar estimada',
                classe_economica: 'Classe econômica',
                fonte_renda: 'Fonte da renda',
                capital_social: 'Capital social',
                natureza_juridica: 'Natureza jurídica',
                data_inicio_atividade: 'Início da atividade',
                cnae_principal: 'CNAE principal',
                data_entrada: 'Entrada',
                saida_detectada_em: 'Saída detectada',
                competencia: 'Competência',
                confianca: 'Confiança',
                situacao_busca: 'Busca societária',
                nome_fantasia: 'Nome fantasia',
                porte: 'Porte',
                municipio: 'Município',
                uf: 'UF',
                estrangeiro: 'Observação',
                identificado_no_cadastro: 'Identidade',
                identificado: 'Identidade',
                sugestao_identidade: 'Possível identidade',
                nome_origem: 'Nome na Receita',
                tambem_aparece_como: 'Também aparece como',
                obito: 'Óbito',
                conferencia_qsa: 'Conferência',
            };

            if (mapa[chave]) { return mapa[chave]; }

            // Chave sem rótulo cadastrado NUNCA sai como veio: `situacao_veiculo` na tela é lixo de
            // transporte, não rótulo. Mesmo tratamento do `DetalhesBem::rotulo()` no dossiê — as
            // duas telas descrevem o mesmo jsonb e não podem divergir na hora de nomeá-lo.
            var texto = String(chave || '').replace(/_/g, ' ').trim();

            return texto ? texto.charAt(0).toUpperCase() + texto.slice(1) : '';
        }

        function redesenharNo(no) {
            var antigo = st.elementos[no.id];
            if (!antigo) { return; }

            var novo = criarNo(no);
            observarAlturas.unobserve(antigo);
            antigo.replaceWith(novo);
            observarAlturas.observe(novo);
            atualizarLeituraZoom();
            atualizarArestas(no.id);
            aplicarFiltrosVinculo();
        }

        function removerNo(no) {
            empilharDesfazer();
            retirarNoDoQuadro(no);
            finalizarRemocao([no]);
        }

        /**
         * Remove N de uma vez: um desfazer, um redesenho, um POST. Chamar `removerNo` em laço daria
         * N entradas na pilha e N gravações imediatas para o que o usuário fez num gesto só.
         */
        function removerNos(lista) {
            if (!lista.length) { return; }
            if (lista.length === 1) { removerNo(lista[0]); return; }

            empilharDesfazer();
            lista.forEach(retirarNoDoQuadro);
            finalizarRemocao(lista);
        }

        /** Só a mutação do estado. Nada de desfazer, redesenho, gravação ou aviso. */
        function retirarNoDoQuadro(no) {
            var restauravel = no.estado !== 'manual';
            if (restauravel && st.nosRemovidos.indexOf(no.id) === -1) {
                st.nosRemovidos.push(no.id);
                st.nosRemovidosDetalhes.push({
                    id: no.id,
                    rotulo: no.rotulo || 'Elemento da fonte',
                    sub: no.sub || null,
                    disponivel: true,
                    relacoes: (st.arestasPorNo[no.id] || []).map(function (aresta) {
                        var outroId = aresta.de === no.id ? aresta.para : aresta.de;
                        return {
                            no_id: outroId,
                            rotulo: st.porId[outroId] && st.porId[outroId].rotulo,
                            vinculo: aresta.rotulo || 'Vínculo',
                            origem: aresta.origem || aresta.fonte || null,
                        };
                    }),
                });
            }

            st.nos = st.nos.filter(function (item) { return item.id !== no.id; });
            st.arestas = st.arestas.filter(function (aresta) {
                return aresta.de !== no.id && aresta.para !== no.id;
            });
            delete st.resultadosBusca[no.id];
            st.selecionados.delete(no.id);
            // O espelho tem de cair junto: `desenhar()` roda antes de `definirSelecao` reaplicar a
            // seleção, e o rastro não pode apontar para um nó que já saiu do quadro.
            if (st.selecionado === no.id) { st.selecionado = null; }
        }

        function finalizarRemocao(removidos) {
            var restauraveis = removidos.filter(function (no) { return no.estado !== 'manual'; }).length;

            indexar();
            desenhar();
            // Depois de `desenhar`: `st.elementos` é outro mapa, e a seleção precisa se reaplicar
            // sobre os cards recém-criados.
            definirSelecao(st.selecionados);
            if (vazioEl) { vazioEl.hidden = st.nos.length > 0; }
            fecharPainel();
            atualizarRemovidos();
            agendarSalvar(true);

            if (removidos.length > 1) {
                status(restauraveis
                    ? removidos.length + ' elementos removidos do quadro · restaure em Itens removidos'
                    : removidos.length + ' elementos apagados · Ctrl+Z para desfazer');
                return;
            }

            status(restauraveis
                ? 'elemento removido do quadro · restaure em Itens removidos'
                : 'elemento manual apagado · Ctrl+Z para desfazer');
        }

        // ── Desfazer ─────────────────────────────────────────────────────────

        function empilharDesfazer() {
            st.pilhaDesfazer.push(JSON.stringify({
                nos: st.nos,
                arestas: st.arestas,
                nosRemovidos: st.nosRemovidos,
                arestasRemovidas: st.arestasRemovidas,
            }));

            if (st.pilhaDesfazer.length > 30) { st.pilhaDesfazer.shift(); }
        }

        function desfazer() {
            var estado = st.pilhaDesfazer.pop();
            if (!estado) { return; }

            var salvo = JSON.parse(estado);
            st.nos = salvo.nos || [];
            st.arestas = salvo.arestas || [];
            st.nosRemovidos = salvo.nosRemovidos || [];
            st.arestasRemovidas = salvo.arestasRemovidas || [];

            indexar();
            desenhar();
            if (vazioEl) { vazioEl.hidden = st.nos.length > 0; }
            atualizarOcultos();
            atualizarRemovidos();
            agendarSalvar();
        }

        // ── Salvar ───────────────────────────────────────────────────────────

        function agendarSalvar(imediato) {
            if (!st.carregado) { return; }

            st.revisaoLocal++;
            status('alterações não salvas');

            if (st.salvarTimer) { window.clearTimeout(st.salvarTimer); }
            st.salvarTimer = null;

            // Remoção é uma intenção destrutiva e precisa iniciar a persistência no mesmo gesto.
            // As demais alterações continuam agrupadas para não fazer um POST por pixel arrastado.
            if (imediato) {
                salvar();
                return;
            }

            st.salvarTimer = window.setTimeout(function () {
                st.salvarTimer = null;
                salvar();
            }, 800);
        }

        async function salvar() {
            if (st.salvando) {
                st.salvarPendente = true;
                return false;
            }

            if (st.salvarTimer) {
                window.clearTimeout(st.salvarTimer);
                st.salvarTimer = null;
            }

            var revisaoEnviada = st.revisaoLocal;
            // Um save já agendado pode terminar após a troca de página do SPA. Lê o nome e a
            // câmera desta instância, mesmo desconectada, sem alcançar outro quadro no DOM novo.
            var campoNome = app.querySelector('#inv-nome');
            var viewportSalvo = (canvas.isConnected ? modoCompacto() : estavaCompacto) ? st.viewDesktop : st.view;
            var sucesso = false;
            st.salvando = true;
            st.salvarPendente = false;

            try {
                await postJson('/app/investigacao/' + st.id + '/salvar', {
                    nome: campoNome ? campoNome.value : undefined,
                    viewport: {
                        x: viewportSalvo.x,
                        y: viewportSalvo.y,
                        zoom: viewportSalvo.z,
                        layout_version: LAYOUT_VERSION,
                    },
                    nos: st.nos.map(function (no) {
                        return {
                            id: no.id,
                            x: no.x,
                            y: no.y,
                            fixado: !!no.fixado,
                            oculto: !!no.oculto,
                            nota: no.nota || null,
                            rotulo: no.estado === 'manual' ? no.rotulo : undefined,
                            sub: no.estado === 'manual' ? no.sub : undefined,
                            tipo_manual: no.estado === 'manual' ? (no.tipo_manual || 'nota') : undefined,
                            arquivo_id: no.tipo_manual === 'imagem' ? no.arquivo_id : undefined,
                        };
                    }),
                    nos_removidos: st.nosRemovidos,
                    arestas_manuais: st.arestas.filter(function (aresta) { return !!aresta.manual; }).map(function (aresta) {
                        return { id: aresta.id, de: aresta.de, para: aresta.para, rotulo: aresta.rotulo || null };
                    }),
                    arestas_removidas: st.arestasRemovidas,
                });
                sucesso = true;
                st.revisaoSalva = Math.max(st.revisaoSalva, revisaoEnviada);
                status(st.revisaoSalva === st.revisaoLocal ? 'salvo' : 'alterações não salvas');
            } catch (e) {
                status('erro ao salvar: ' + e.message);
            } finally {
                st.salvando = false;

                // Um único POST por vez: resposta antiga nunca pode chegar depois da nova e
                // restaurar um nó/aresta que o usuário acabou de apagar.
                var mudouDuranteEnvio = st.revisaoLocal > revisaoEnviada;
                if (st.salvarPendente || (sucesso && mudouDuranteEnvio)) {
                    st.salvarPendente = false;
                    salvar();
                }
            }

            return sucesso;
        }

        // ── Teclado e botões ─────────────────────────────────────────────────

        document.addEventListener('keydown', function (ev) {
            if (!document.getElementById('inv-app')) { return; }

            var alvo = ev.target;
            var digitando = alvo && (alvo.tagName === 'INPUT' || alvo.tagName === 'TEXTAREA' || alvo.tagName === 'SELECT' || alvo.isContentEditable);

            // Escape fecha o drawer mesmo quando o foco está num campo dele. Antes o guard de
            // digitação retornava primeiro, prendendo o painel justamente durante o formulário.
            if (ev.key === 'Escape') {
                if (conteudoApp.classList.contains('inv-fullscreen-fallback')) {
                    ev.preventDefault();
                    conteudoApp.classList.remove('inv-fullscreen-fallback');
                    refletirTelaInteira();
                    return;
                }
                if (st.ligacaoArraste) {
                    cancelarLigacaoArrastada();
                    return;
                }
                if (st.modoLigacao) {
                    cancelarModoLigacao();
                    status('ligação cancelada');
                    return;
                }
                selecionar(null);
                return;
            }

            if (digitando) { return; }

            if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'z') {
                ev.preventDefault();
                desfazer();
                return;
            }

            if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'a') {
                ev.preventDefault();
                definirSelecao(st.nos.filter(function (no) { return !no.oculto; })
                    .map(function (no) { return no.id; }));
                return;
            }

            if (ev.key === 'Delete' || ev.key === 'Backspace') {
                var aresta = st.arestas.find(function (item) { return item.id === st.arestaSelecionada; });
                if (aresta) {
                    ev.preventDefault();
                    removerAresta(aresta);
                } else if (st.selecionados.size) {
                    ev.preventDefault();
                    removerNos(nosSelecionados());
                }
                return;
            }

            if (ev.key === '0') { ev.preventDefault(); ajustarATela(); }
            if (ev.key.toLowerCase() === 'r') { ev.preventDefault(); reorganizar(); }
        }, { signal: sinal });

        function reorganizar() {
            empilharDesfazer();
            st.nos.forEach(function (no) { no.fixado = false; });
            arranjar(null);
            desenhar();
            ajustarATela();
            agendarSalvar();
        }

        var botaoReorganizar = document.getElementById('inv-reorganizar');
        if (botaoReorganizar) { botaoReorganizar.addEventListener('click', reorganizar, { signal: sinal }); }

        var botaoAjustar = document.getElementById('inv-ajustar');
        if (botaoAjustar) { botaoAjustar.addEventListener('click', ajustarATela, { signal: sinal }); }
        if (avisoFora) {
            avisoFora.addEventListener('click', function () {
                avisoFora.hidden = true;
                st.cameraAviso = null;
                ajustarATela();
            }, { signal: sinal });
        }

        var botaoFechar = document.getElementById('inv-drawer-fechar');
        if (botaoFechar) { botaoFechar.addEventListener('click', function () { selecionar(null); }, { signal: sinal }); }

        var zoomMais = document.getElementById('inv-zoom-mais');
        var zoomMenos = document.getElementById('inv-zoom-menos');

        function zoomPeloBotao(fator) {
            var area = canvas.getBoundingClientRect();
            zoomPara(st.view.z * fator, area.width / 2, area.height / 2);
        }

        if (zoomMais) { zoomMais.addEventListener('click', function () { zoomPeloBotao(1.3); }, { signal: sinal }); }
        if (zoomMenos) { zoomMenos.addEventListener('click', function () { zoomPeloBotao(1 / 1.3); }, { signal: sinal }); }

        var campoNome = document.getElementById('inv-nome');
        if (campoNome) { campoNome.addEventListener('input', agendarSalvar, { signal: sinal }); }

        var campoBusca = document.getElementById('inv-busca');
        if (campoBusca) {
            campoBusca.addEventListener('input', function () { filtrar(campoBusca.value); }, { signal: sinal });
            campoBusca.addEventListener('keydown', function (ev) {
                if (ev.key !== 'Enter') { return; }
                ev.preventDefault();

                // Enter leva ao primeiro achado: buscar sem ir até lá deixa o trabalho pela metade
                // num quadro que não cabe na tela.
                var achados = filtrar(campoBusca.value);
                if (achados.length) { focarNo(achados[0]); selecionar(achados[0].id); }
            }, { signal: sinal });
        }

        var botaoNota = document.getElementById('inv-add-nota');
        if (botaoNota) { botaoNota.addEventListener('click', adicionarNota, { signal: sinal }); }
        var botaoItem = document.getElementById('inv-add-item');
        if (botaoItem) { botaoItem.addEventListener('click', function () { adicionarNota('item'); }, { signal: sinal }); }

        function ligarRotulosFerramentas() {
            var barra = canvas.querySelector('.inv-toolbar');
            var tooltip = document.getElementById('inv-tool-tooltip');
            if (!barra || !tooltip) { return; }
            var atual = null, descricaoAnterior = null;
            function esconder() {
                if (atual) {
                    if (descricaoAnterior === null) { atual.removeAttribute('aria-describedby'); }
                    else { atual.setAttribute('aria-describedby', descricaoAnterior); }
                }
                atual = null;
                tooltip.hidden = true;
            }
            function mostrar(ev) {
                if (ev.pointerType === 'touch') { return; }
                var botao = ev.target.closest('.inv-tool');
                if (!botao || !barra.contains(botao) || botao.hidden) { return; }
                if (atual === botao && !tooltip.hidden) { return; }
                esconder();
                atual = botao;
                descricaoAnterior = botao.getAttribute('aria-describedby');
                botao.setAttribute('aria-describedby', [descricaoAnterior, tooltip.id].filter(Boolean).join(' '));
                tooltip.textContent = botao.dataset.label || botao.getAttribute('aria-label');
                tooltip.hidden = false;
                var caixa = botao.getBoundingClientRect(), dica = tooltip.getBoundingClientRect();
                var movel = window.matchMedia('(max-width: 760px)').matches;
                var esquerda = movel ? caixa.left : caixa.right + 10;
                var topo = movel ? caixa.bottom + 8 : caixa.top + (caixa.height - dica.height) / 2;
                tooltip.style.left = Math.max(10, Math.min(esquerda, window.innerWidth - dica.width - 10)) + 'px';
                tooltip.style.top = Math.max(10, Math.min(topo, window.innerHeight - dica.height - 10)) + 'px';
            }
            barra.addEventListener('pointerover', mostrar, { signal: sinal });
            barra.addEventListener('focusin', mostrar, { signal: sinal });
            barra.addEventListener('pointerout', function (ev) {
                if (atual && !atual.contains(ev.relatedTarget)) { esconder(); }
            }, { signal: sinal });
            barra.addEventListener('focusout', esconder, { signal: sinal });
            barra.addEventListener('click', esconder, { signal: sinal });
            barra.addEventListener('scroll', esconder, { signal: sinal });
            window.addEventListener('resize', esconder, { signal: sinal });
            document.addEventListener('keydown', function (ev) {
                if (ev.key === 'Escape' && !tooltip.hidden) {
                    esconder();
                    ev.preventDefault();
                    ev.stopImmediatePropagation();
                }
            }, { capture: true, signal: sinal });
            sinal.addEventListener('abort', esconder, { once: true });
        }
        ligarRotulosFerramentas();

        var botaoImagem = document.getElementById('inv-add-imagem');
        var inputImagem = document.getElementById('inv-imagem-arquivo');
        if (botaoImagem && inputImagem) {
            botaoImagem.addEventListener('click', function () { inputImagem.click(); }, { signal: sinal });
            inputImagem.addEventListener('change', function () {
                adicionarImagem(inputImagem.files && inputImagem.files[0]);
            }, { signal: sinal });
        }

        var botaoOcultos = document.getElementById('inv-ocultos');
        if (botaoOcultos) { botaoOcultos.addEventListener('click', mostrarOcultos, { signal: sinal }); }

        [
            ['inv-lote-alinhar-esquerda', function () { alinharLote('x'); }],
            ['inv-lote-alinhar-topo', function () { alinharLote('y'); }],
            ['inv-lote-distribuir', distribuirLote],
            ['inv-lote-fixar', alternarFixadoLote],
            ['inv-lote-ocultar', ocultarLote],
            ['inv-lote-remover', function () { removerNos(nosSelecionados()); }],
            ['inv-lote-limpar', function () { selecionar(null); }],
        ].forEach(function (par) {
            var botao = document.getElementById(par[0]);
            if (botao) { botao.addEventListener('click', par[1], { signal: sinal }); }
        });

        var botaoRemovidos = document.getElementById('inv-removidos');
        var painelRemovidos = document.getElementById('inv-removidos-painel');
        if (botaoRemovidos && painelRemovidos) {
            botaoRemovidos.addEventListener('click', function () {
                painelRemovidos.hidden = !painelRemovidos.hidden;
                botaoRemovidos.setAttribute('aria-expanded', painelRemovidos.hidden ? 'false' : 'true');
                if (!painelRemovidos.hidden) {
                    var primeiro = painelRemovidos.querySelector('[data-inv-restaurar-id]');
                    if (primeiro) { primeiro.focus(); }
                }
            }, { signal: sinal });
            var fecharRemovidos = painelRemovidos.querySelector('[data-inv-removidos-fechar]');
            if (fecharRemovidos) {
                fecharRemovidos.addEventListener('click', function () {
                    painelRemovidos.hidden = true;
                    botaoRemovidos.setAttribute('aria-expanded', 'false');
                    botaoRemovidos.focus();
                }, { signal: sinal });
            }
        }

        var botaoExportar = document.getElementById('inv-exportar');
        if (botaoExportar) { botaoExportar.addEventListener('click', exportarPng, { signal: sinal }); }

        // ── Dossiê do caso ───────────────────────────────────────────────────
        // 🔴 O PNG ao lado exporta o QUADRO; este exporta o CASO — 39 páginas, anexos originais e
        // manifesto SHA-256, montados na fila. Duas confirmações antes de qualquer coisa: a
        // primeira porque este é o único botão pago da barra, a segunda porque texto de IA num
        // documento que vai a juízo é escolha de quem assina, nunca default silencioso.
        var botaoDossie = document.getElementById('inv-dossie');

        if (botaoDossie) {
            var badgeDossie = document.getElementById('inv-dossie-badge');
            var pedidoDossie = null;
            var timerDossie = null;

            try {
                pedidoDossie = botaoDossie.dataset.pedido ? JSON.parse(botaoDossie.dataset.pedido) : null;
            } catch (e) { pedidoDossie = null; }

            function urlDoPedido(id) {
                return String(botaoDossie.dataset.statusUrl || '').replace(/\/0$/, '/' + id);
            }

            function refletirDossie(pedido) {
                pedidoDossie = pedido || null;

                if (!badgeDossie) { return; }

                if (pedidoDossie && pedidoDossie.pronto) {
                    badgeDossie.hidden = false;
                    badgeDossie.textContent = '✓';
                    botaoDossie.setAttribute('data-label', 'Baixar o dossiê (' + (pedidoDossie.paginas || '?') + ' páginas)');
                } else if (pedidoDossie && pedidoDossie.aberto) {
                    badgeDossie.hidden = false;
                    badgeDossie.textContent = '…';
                    botaoDossie.setAttribute('data-label', pedidoDossie.rotulo + '…');
                } else {
                    badgeDossie.hidden = true;
                }
            }

            function acompanharDossie(id) {
                if (timerDossie) { clearTimeout(timerDossie); }

                timerDossie = setTimeout(async function () {
                    try {
                        var dados = await getJson(urlDoPedido(id));
                        refletirDossie(dados.pedido);

                        if (dados.pedido && dados.pedido.aberto) {
                            acompanharDossie(id);
                            return;
                        }

                        if (dados.pedido && dados.pedido.pronto) {
                            status('dossiê pronto: clique para baixar');
                        } else if (dados.pedido) {
                            status('o dossiê falhou: ' + (dados.pedido.erro || 'motivo não informado'));
                        }
                    } catch (e) {
                        // Perder o polling não perde o pedido: ele continua na fila e o botão
                        // reencontra o estado no próximo carregamento da tela.
                        status('não foi possível acompanhar o dossiê');
                    }
                }, 3000);
            }

            botaoDossie.addEventListener('click', async function () {
                if (pedidoDossie && pedidoDossie.pronto) {
                    window.Downloads.download(urlDoPedido(pedidoDossie.id) + '/baixar', { button: botaoDossie });
                    return;
                }

                if (pedidoDossie && pedidoDossie.aberto) {
                    status('o dossiê já está sendo montado');
                    return;
                }

                var preco = parseFloat(botaoDossie.dataset.preco || '0');
                var aviso = preco > 0
                    ? 'Gerar o dossiê completo desta investigação custa R$ ' + preco.toFixed(2).replace('.', ',') + '. Continuar?'
                    : 'Gerar o dossiê completo desta investigação? Está incluso no seu plano.';

                if (!window.confirm(aviso)) { return; }

                var comLeitura = window.confirm(
                    'Incluir a leitura assistida por IA?\n\n'
                    + 'Ela redige sumário, leitura da rede, próximos passos e hipóteses SOBRE os fatos '
                    + 'já apurados, sem consultar origem e sem acrescentar dado. Vem carimbada como '
                    + '"não é fonte", e todo número citado é conferido contra o acervo.\n\n'
                    + 'OK inclui · Cancelar gera sem ela.'
                );

                status('pedindo o dossiê…');

                try {
                    var resposta = await postJson(botaoDossie.dataset.url, {
                        leitura: comLeitura,
                        zip: true,
                        imagens: false,
                    });

                    refletirDossie(resposta.pedido);
                    status('dossiê na fila: o botão avisa quando ficar pronto');
                    acompanharDossie(resposta.pedido.id);
                } catch (e) {
                    status(e.message || 'não foi possível pedir o dossiê');
                }
            }, { signal: sinal });

            refletirDossie(pedidoDossie);

            if (pedidoDossie && pedidoDossie.aberto) {
                acompanharDossie(pedidoDossie.id);
            }
        }

        var botaoTelaInteira = document.getElementById('inv-tela-inteira');

        function telaInteiraAtiva() {
            return document.fullscreenElement === conteudoApp
                || conteudoApp.classList.contains('inv-fullscreen-fallback');
        }

        function refletirTelaInteira() {
            if (!botaoTelaInteira) { return; }

            var ativa = telaInteiraAtiva();
            var abrir = botaoTelaInteira.querySelector('[data-inv-fullscreen-abrir]');
            var fechar = botaoTelaInteira.querySelector('[data-inv-fullscreen-fechar]');
            botaoTelaInteira.setAttribute('aria-pressed', ativa ? 'true' : 'false');
            botaoTelaInteira.setAttribute('aria-label', ativa
                ? 'Sair da tela inteira'
                : 'Abrir quadro em tela inteira');
            botaoTelaInteira.setAttribute('data-label', ativa ? 'Sair da tela inteira (Esc)' : 'Tela inteira');
            if (abrir) { abrir.hidden = ativa; }
            if (fechar) { fechar.hidden = !ativa; }
            ajustarAlturaView();
            desenharMinimapa();
        }

        async function alternarTelaInteira() {
            try {
                if (document.fullscreenElement === conteudoApp && document.exitFullscreen) {
                    await document.exitFullscreen();
                    return;
                }

                if (conteudoApp.classList.contains('inv-fullscreen-fallback')) {
                    conteudoApp.classList.remove('inv-fullscreen-fallback');
                    refletirTelaInteira();
                    return;
                }

                if (conteudoApp.requestFullscreen) {
                    await conteudoApp.requestFullscreen();
                    return;
                }

                conteudoApp.classList.add('inv-fullscreen-fallback');
                refletirTelaInteira();
            } catch (e) {
                status('não foi possível abrir em tela inteira');
            }
        }

        if (botaoTelaInteira) {
            botaoTelaInteira.addEventListener('click', alternarTelaInteira, { signal: sinal });
            document.addEventListener('fullscreenchange', refletirTelaInteira, { signal: sinal });
            refletirTelaInteira();
        }

        var estavaCompacto = modoCompacto();
        window.addEventListener('resize', function () {
            ajustarAlturaView();
            marcarFiltrosRolaveis();
            var compactoAgora = modoCompacto();
            if (compactoAgora !== estavaCompacto && st.carregado) {
                if (compactoAgora) {
                    st.viewDesktop = { x: st.view.x, y: st.view.y, z: st.view.z };
                    ajustarATela();
                } else {
                    st.view = { x: st.viewDesktop.x, y: st.viewDesktop.y, z: st.viewDesktop.z };
                    aplicarView();
                }
                estavaCompacto = compactoAgora;
                return;
            }
            desenharMinimapa();
        }, { signal: sinal });

        carregar();
    }

    // ═════════════════════════════════════════════════════════════════════════

    // Conteúdo do `#app` que já foi ligado. No F5 o próprio script inicia no `DOMContentLoaded`
    // e, 150 ms depois, o `carregarJavaScriptInicial` do spa.js chama este init DE NOVO sobre o
    // MESMO DOM: abortava tudo, redesenhava o esqueleto e buscava o `/grafo` outra vez — o
    // quadro piscava no carregamento. Navegação do SPA troca o conteúdo do `#app`, então o nó
    // é outro e o init roda normalmente.
    var conteudoLigado = null;

    window.initInvestigacao = function () {
        var conteudo = document.querySelector('#app > *');
        if (conteudo && conteudo === conteudoLigado && escopoAtual && !escopoAtual.signal.aborted) { return; }
        conteudoLigado = conteudo;

        if (escopoAtual) { escopoAtual.abort(); }
        escopoAtual = new AbortController();

        ligarLista(escopoAtual.signal);
        ligarCanvas(escopoAtual.signal);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', window.initInvestigacao);
    } else {
        window.initInvestigacao();
    }
})();
