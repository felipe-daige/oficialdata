/*
 * Cadastro em fases (/cadastro).
 *
 * Duas fases desde 2026-09-28 (cadastro enxuto): conta (nome, contato, senha) e perfil (CPF,
 * CNPJ, OAB, área, origem, termos), numa tela sem header nem rodapé
 * (landing_page/layouts/auth.blade.php). O que este arquivo carrega de regra:
 *
 *   · Nenhum input tem `required` nativo — campo obrigatório dentro de fase escondida trava o
 *     submit num controle não-focável. A obrigatoriedade é daqui (por fase) e do servidor.
 *   · A fase 1 passa por /cadastro/validar-etapa ANTES de avançar. Sem isso, e-mail já
 *     cadastrado e senha vazada só apareciam no POST final.
 *   · Nenhum campo do formulário é guardado em localStorage/sessionStorage. O formulário tem
 *     CPF, CNPJ, telefone e senha; deixar isso em disco do navegador cria um alvo que não
 *     existia. Recarregar a página limpa tudo, e é por isso que existe o aviso de saída. A única
 *     leitura de storage é a origem de primeiro toque (`od_origem`, UTM/referrer, gravada pelo
 *     parcial partials/captura-origem), copiada para `origem_utm` no envio.
 *   · A leitura obrigatória dos documentos legais mora na última fase (antes era um modal depois
 *     da conta criada). O checkbox nasce desabilitado e só o leitor em modal libera.
 */
function initCriarConta() {
    const form = document.getElementById('signup-form');

    if (!form || form.dataset.wizardPronto === '1') {
        return;
    }
    form.dataset.wizardPronto = '1';

    const submitBtn = document.getElementById('signup-submit-btn');
    const alertBox = document.getElementById('signup-alert');
    const barra = document.getElementById('wizard-barra');
    const indicadorFase = document.querySelector('[data-fase-atual]');
    // (a trilha de passos `#wizard-passos` nunca chegou a existir no blade — o progresso é a
    //  barra `#wizard-barra` mais o contador `[data-fase-atual]`)
    const fases = Array.from(form.querySelectorAll('.fase'));
    const totalFases = parseInt(form.dataset.totalFases || fases.length, 10);
    const urlValidar = form.dataset.urlValidar || '/cadastro/validar-etapa';
    const urlEtapa = form.dataset.urlEtapa || '';
    const etapasReportadas = new Set();

    if (!submitBtn || !fases.length) {
        return;
    }

    const originalButtonHTML = submitBtn.innerHTML;
    let faseAtual = 1;
    let enviando = false;
    let avancando = false;

    // Em que fase mora cada campo — o POST final valida tudo de uma vez, e é este mapa que
    // leva o titular de volta ao lugar do erro em vez de deixá-lo na última fase lendo sobre um
    // campo que ele não vê.
    const FASE_DO_CAMPO = {
        nome: 1,
        email: 1,
        telefone: 1,
        senha: 1,
        senha_confirmation: 1,
        cpf: 2,
        documento: 2,
        empresa: 2,
        oab_numero: 2,
        oab_uf: 2,
        perfil_conta: 2,
        persona_outro: 2,
        origem_cadastro: 2,
        terms_aceitos: 2,
    };

    // Campos que cada fase manda para a checagem no servidor. Só o que é da fase.
    const CAMPOS_DA_ETAPA = {
        conta: ['nome', 'email', 'telefone', 'senha', 'senha_confirmation'],
        perfil: ['cpf', 'documento', 'sem_cnpj', 'oab_numero', 'oab_uf', 'origem_cadastro'],
    };

    const token = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const campo = (nome) => form.querySelector(`[name="${nome}"]`);
    const valor = (nome) => (campo(nome)?.value || '').trim();
    const personaAtual = () => form.querySelector('input[name="perfil_conta"]:checked')?.value || '';
    const secaoDaFase = (n) => form.querySelector(`.fase[data-fase="${n}"]`);

    // Para levar o foco a um erro: o marcado, senão o primeiro que esteja realmente na tela.
    // Grupos de radio têm um controle por persona e só os da persona escolhida estão vivos.
    const campoFocavel = (nome) => {
        const todos = Array.from(form.querySelectorAll(`[name="${nome}"]`));
        return todos.find((el) => el.checked)
            || todos.find((el) => !el.disabled && el.offsetParent !== null)
            || todos[0]
            || null;
    };

    /* ───────────────────────────── erros ───────────────────────────── */

    function limparErro(nome) {
        if (!nome) {
            return;
        }
        const slot = form.querySelector(`.field-error[data-error="${nome}"]`);
        if (slot) {
            slot.textContent = '';
        }
        form.querySelectorAll(`[name="${nome}"]`).forEach((el) => {
            el.classList.remove('border-red-500');
            el.removeAttribute('data-invalid');
        });
    }

    function limparErros() {
        if (alertBox) {
            alertBox.classList.add('hidden');
            alertBox.textContent = '';
        }
        form.querySelectorAll('.field-error').forEach((el) => { el.textContent = ''; });
        form.querySelectorAll('[data-invalid]').forEach((el) => {
            el.classList.remove('border-red-500');
            el.removeAttribute('data-invalid');
        });
    }

    function marcarErro(nome, mensagem) {
        const slot = form.querySelector(`.field-error[data-error="${nome}"]`);
        const input = campo(nome);

        if (slot) {
            slot.textContent = mensagem;
        } else if (alertBox) {
            alertBox.textContent = mensagem;
            alertBox.classList.remove('hidden');
        }

        if (input && input.type !== 'radio' && input.type !== 'checkbox') {
            input.classList.add('border-red-500');
            input.setAttribute('data-invalid', '');
        }
    }

    // Erros vindos do servidor: pinta todos e leva o foco para a PRIMEIRA fase que tem erro.
    function mostrarErros(erros) {
        let menorFase = null;
        let primeiroCampo = null;

        Object.keys(erros).forEach((nome) => {
            const bruto = erros[nome];
            const mensagem = Array.isArray(bruto) ? bruto[0] : bruto;
            marcarErro(nome, mensagem);

            const fase = FASE_DO_CAMPO[nome];
            if (fase && (menorFase === null || fase < menorFase)) {
                menorFase = fase;
                primeiroCampo = nome;
            }
        });

        if (menorFase) {
            mostrarFase(menorFase, { foco: false });
            // `campo()` devolve o PRIMEIRO controle com aquele name — num grupo de radio isso é
            // o radio de outra persona, escondido e desabilitado: `scrollIntoView` não faz nada
            // em `display:none` e o `focus` também não, então a página nem rolava até o erro.
            const alvo = campoFocavel(primeiroCampo)
                || form.querySelector(`.field-error[data-error="${primeiroCampo}"]`);
            if (alvo?.scrollIntoView) {
                alvo.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            try {
                alvo?.focus({ preventScroll: true });
            } catch (e) {
                /* campo pode não ser focável (radio escondido); o scroll já resolveu */
            }
        }
    }

    function erroGeral(mensagem) {
        const texto = mensagem || 'Erro ao criar a conta. Tente novamente.';
        if (alertBox) {
            alertBox.textContent = texto;
            alertBox.classList.remove('hidden');
            alertBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } else if (typeof showToast === 'function') {
            showToast(texto, 'error');
        }
    }

    /* ────────────────────────── navegação de fase ────────────────────────── */

    /*
     * Telemetria do funil: avisa que ESTA etapa foi alcançada.
     *
     * Uma batida por etapa por carga de página (`etapasReportadas`) — voltar e avançar de novo
     * não infla o número. `keepalive` porque a pessoa pode fechar a aba no mesmo instante, e
     * falha é engolida: contador de produto não pode atrapalhar cadastro.
     */
    function reportarEtapa(numero) {
        if (!urlEtapa || etapasReportadas.has(numero)) {
            return;
        }
        etapasReportadas.add(numero);

        const dados = new FormData();
        dados.append('etapa', String(numero));
        if (personaAtual()) {
            dados.append('perfil_conta', personaAtual());
        }

        try {
            fetch(urlEtapa, {
                method: 'POST',
                body: dados,
                keepalive: true,
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token() },
            }).catch(() => {});
        } catch (e) {
            /* noop */
        }
    }

    function mostrarFase(numero, opcoes = {}) {
        faseAtual = Math.min(Math.max(numero, 1), totalFases);
        reportarEtapa(faseAtual);

        fases.forEach((secao) => {
            const desta = parseInt(secao.dataset.fase, 10) === faseAtual;
            secao.hidden = !desta;
        });

        if (barra) {
            barra.style.width = `${Math.round((faseAtual / totalFases) * 100)}%`;
        }
        if (indicadorFase) {
            indicadorFase.textContent = String(faseAtual);
        }

        if (opcoes.foco !== false) {
            const secao = secaoDaFase(faseAtual);
            const primeiro = secao?.querySelector('input:not([type=hidden]):not([disabled]), select, textarea');
            try {
                primeiro?.focus({ preventScroll: true });
            } catch (e) {
                /* noop */
            }
        }

        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    /* ──────────────────────── validação local por fase ──────────────────────── */

    const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
    const soDigitos = (texto) => (texto || '').replace(/\D/g, '');

    function validarFaseLocal(numero) {
        const erros = {};

        if (numero === 1) {
            if (!/^\S+\s+\S+/.test(valor('nome'))) erros.nome = 'Informe nome e sobrenome.';
            if (!EMAIL_RE.test(valor('email'))) erros.email = 'Informe um e-mail válido.';
            const erroTelefone = window.MascarasFormulario.erroTelefone(valor('telefone'));
            if (!valor('telefone') || erroTelefone) erros.telefone = erroTelefone || 'Informe um WhatsApp com DDD.';
            const senha = campo('senha')?.value || '';
            const confirmacao = campo('senha_confirmation')?.value || '';
            if (senha.length < 8) {
                erros.senha = 'A senha deve ter pelo menos 8 caracteres.';
            } else if (!/[A-Za-z]/.test(senha) || !/\d/.test(senha)) {
                erros.senha = 'A senha deve conter pelo menos uma letra e um número.';
            }
            if (confirmacao !== senha) erros.senha_confirmation = 'A confirmação de senha não confere.';
        }

        if (numero === 2) {
            if (soDigitos(valor('cpf')).length !== 11) erros.cpf = 'Informe seu CPF.';
            const semCnpj = document.getElementById('sem_cnpj')?.checked;
            if (!semCnpj && valor('documento').replace(/[^a-z0-9]/gi, '').length !== 14) {
                erros.documento = 'Informe o CNPJ ou marque que não tem CNPJ.';
            }
            const oab = valor('oab_numero');
            const oabUf = valor('oab_uf');
            if (oab && !oabUf) erros.oab_uf = 'Informe a UF da OAB.';
            if (oabUf && !oab) erros.oab_numero = 'Informe o número da OAB.';
            if (!personaAtual()) erros.perfil_conta = 'Escolha sua área de atuação.';
            if (personaAtual() === 'outro' && valor('persona_outro') === '') {
                erros.persona_outro = 'Diga em qual área você atua.';
            }
            if (valor('origem_cadastro') === '') erros.origem_cadastro = 'Conte como nos conheceu.';
            // `disabled` entra na condição porque controle desabilitado NÃO vai no `FormData`:
            // uma caixa marcada e travada (o `old('terms_aceitos')` do blade repõe a marca, e o
            // gate a desabilita de novo) passava aqui e o POST saía sem `terms_aceitos` — o
            // servidor recusava apontando uma caixa que a pessoa está vendo marcada.
            const termos = document.getElementById('terms_aceitos');
            if (!termos?.checked || termos.disabled) {
                erros.terms_aceitos = termos?.disabled
                    ? 'Abra e leia os dois documentos para liberar a confirmação.'
                    : 'Você precisa aceitar os Termos de Uso e a Política de Privacidade.';
            }
        }

        return erros;
    }

    /*
     * Checagem no servidor da fase que está saindo. Só devolve {ok, errors} — nenhum dado do
     * banco. Falha de rede NÃO bloqueia o avanço: o POST final valida tudo de novo, e travar o
     * wizard por causa de um 500 numa checagem opcional seria pior que deixar seguir.
     */
    async function validarFaseServidor(numero) {
        const secao = secaoDaFase(numero);
        const etapa = secao?.dataset.etapaServidor;

        if (!etapa || !CAMPOS_DA_ETAPA[etapa]) {
            return {};
        }

        const dados = new FormData();
        dados.append('etapa', etapa);
        if (personaAtual()) {
            dados.append('perfil_conta', personaAtual());
        }
        CAMPOS_DA_ETAPA[etapa].forEach((nome) => {
            const el = campo(nome);
            if (el && !el.disabled) {
                dados.append(nome, el.type === 'checkbox' ? (el.checked ? '1' : '') : el.value);
            }
        });

        try {
            const resposta = await fetch(urlValidar, {
                method: 'POST',
                body: dados,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': token(),
                    Accept: 'application/json',
                },
            });

            if (resposta.status === 429) {
                return {};
            }

            const json = await resposta.json();

            return json?.ok ? {} : (json?.errors || {});
        } catch (e) {
            return {};
        }
    }

    async function avancar() {
        // Guarda de re-entrância: desabilitar o botão não cobre o caminho do teclado, e dois
        // Enter enquanto a checagem estava em voo avançavam DUAS fases — a etapa da senha era
        // pulada inteira, sem validação local nem do servidor.
        if (avancando) {
            return;
        }

        limparErros();

        const errosLocais = validarFaseLocal(faseAtual);
        if (Object.keys(errosLocais).length) {
            mostrarErros(errosLocais);
            return;
        }

        avancando = true;
        // A fase que está sendo validada, congelada: `faseAtual` é mutável e a resposta chega
        // depois. Sem isto, quem clicava Voltar com a checagem em voo era arrastado de volta
        // pra frente por um `mostrarFase(faseAtual + 1)` que já falava de outra fase.
        const faseValidada = faseAtual;
        const botao = secaoDaFase(faseValidada)?.querySelector('[data-fase-avancar]');
        if (botao) {
            botao.disabled = true;
        }

        const errosServidor = await validarFaseServidor(faseValidada);

        avancando = false;
        if (botao) {
            botao.disabled = false;
        }

        // Saiu da fase enquanto a resposta vinha: a navegação da pessoa vale mais que o
        // resultado de uma checagem que ela já abandonou.
        if (faseAtual !== faseValidada) {
            return;
        }

        if (Object.keys(errosServidor).length) {
            mostrarErros(errosServidor);
            return;
        }

        mostrarFase(faseValidada + 1);
    }

    form.addEventListener('click', (e) => {
        if (e.target.closest('[data-fase-avancar]')) {
            e.preventDefault();
            avancar();
        }
        if (e.target.closest('[data-fase-voltar]')) {
            e.preventDefault();
            // Voltar continua valendo mesmo com uma checagem em voo — é navegação local e
            // instantânea, e engolir o clique só faz o botão parecer quebrado. Quem neutraliza
            // a resposta atrasada é a guarda de `faseValidada` dentro de `avancar()`.
            limparErros();
            mostrarFase(faseAtual - 1);
        }
    });

    // Enter avança a fase em vez de submeter o formulário inteiro na fase 1.
    //
    // Botão fica de FORA: em `<button>`, o clique é a ação padrão do Enter, e prevenir aqui
    // matava o handler do próprio botão — quem navegava por teclado apertava Enter em "Voltar"
    // e avançava, deixando o voltar inalcançável sem mouse.
    form.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter' || e.target.tagName === 'TEXTAREA' || e.target.closest('button')) {
            return;
        }
        if (faseAtual < totalFases) {
            e.preventDefault();
            avancar();
        }
    });

    // Erro some assim que o titular começa a corrigir o campo.
    const limparAoEditar = (e) => limparErro(e.target && e.target.name);
    form.addEventListener('input', limparAoEditar);
    form.addEventListener('change', limparAoEditar);

    /* ─────────────────────────────── senha ─────────────────────────────── */

    form.querySelectorAll('.senha-toggle').forEach((btn) => {
        btn.addEventListener('click', () => {
            const input = document.getElementById(btn.dataset.target);
            if (!input) {
                return;
            }
            const revelar = input.type === 'password';
            input.type = revelar ? 'text' : 'password';
            btn.setAttribute('aria-label', revelar ? 'Ocultar senha' : 'Mostrar senha');

            const eye = btn.querySelector('.icon-eye');
            const eyeOff = btn.querySelector('.icon-eye-off');
            if (eye && eyeOff) {
                eye.classList.toggle('hidden', revelar);
                eyeOff.classList.toggle('hidden', !revelar);
            }
        });
    });

    // Medidor local: comprimento e variedade. Não é o veredito — quem recusa senha vazada é o
    // servidor, na checagem da fase 1.
    (function medidorDeSenha() {
        const input = document.getElementById('senha');
        const barraForca = document.getElementById('senha-forca-barra');
        const textoForca = document.getElementById('senha-forca-texto');

        if (!input || !barraForca || !textoForca) {
            return;
        }

        input.addEventListener('input', () => {
            const senha = input.value;
            let pontos = 0;
            if (senha.length >= 8) pontos++;
            if (senha.length >= 12) pontos++;
            if (/[A-Za-z]/.test(senha) && /\d/.test(senha)) pontos++;
            if (/[^A-Za-z0-9]/.test(senha)) pontos++;

            const escala = [
                { largura: '0%', cor: '#9ca3af', rotulo: '' },
                { largura: '25%', cor: '#dc2626', rotulo: 'fraca' },
                { largura: '50%', cor: '#d97706', rotulo: 'média' },
                { largura: '75%', cor: '#047857', rotulo: 'boa' },
                { largura: '100%', cor: '#047857', rotulo: 'forte' },
            // Índice 0 é o estado VAZIO. Senha curta e sem número pontua 0 e caía nele: a barra
            // ficava igual à de um campo intocado, escondendo justamente a senha que mais
            // precisava do aviso. Qualquer coisa digitada vale ao menos "fraca".
            ][senha === '' ? 0 : Math.max(pontos, 1)];

            barraForca.style.width = escala.largura;
            barraForca.style.backgroundColor = escala.cor;
            textoForca.textContent = escala.rotulo;
        });
    })();

    /* ─────────────────────────────── máscaras ─────────────────────────────── */

    function aplicarMascaras() {
        const documento = document.getElementById('documento');
        if (documento) documento.dataset.mascara = 'cnpj';
        ['telefone', 'cpf', 'documento', 'oab_numero'].forEach(id => {
            window.MascarasFormulario.aplicar(document.getElementById(id));
        });
    }

    /*
     * Persona: pinta o chip escolhido e mostra/esconde o campo livre de 'outro'. O backend
     * revalida tudo — aqui é empacotamento.
     */
    // Atribuída pelo bloco de intenção mais abaixo. Fica declarada aqui porque trocar de área
    // tem de repintar os chips do subtipo: eles são filtrados pela persona.
    let repintarSubtipos = () => {};

    function aplicarPersona(persona) {
        // Seleção pintada por data-attribute (CSS em layouts/auth.blade.php): o script diz o
        // estado, a folha de estilo diz a cor.
        form.querySelectorAll('.persona-opt').forEach((opt) => {
            const input = opt.querySelector('input[name="perfil_conta"]');
            opt.dataset.selecionado = input && input.checked ? '1' : '0';
        });

        repintarSubtipos();

        // Campo livre da área: só existe em 'outro' e é limpo ao sair, para não mandar resto
        // de digitação de uma escolha abandonada.
        const blocoOutro = form.querySelector('[data-campo="persona_outro"]');
        if (blocoOutro) {
            const ehOutro = persona === 'outro';
            blocoOutro.classList.toggle('hidden', !ehOutro);
            const inputOutro = blocoOutro.querySelector('input');
            if (inputOutro) {
                inputOutro.disabled = !ehOutro;
                if (!ehOutro) inputOutro.value = '';
            }
        }
    }

    form.querySelectorAll('input[name="perfil_conta"]').forEach((radio) => {
        radio.addEventListener('change', () => aplicarPersona(radio.value));
    });

    /*
     * Pré-marca a área pela OAB ou pelo CNAE, SÓ enquanto a pessoa não clicou num chip. Clique
     * é decisão; sugestão nunca a desfaz. OAB vence CNAE: advogado em empresa comum existe.
     */
    let personaEscolhidaPelaPessoa = !!form.querySelector('input[name="perfil_conta"]:checked');
    let personaDoCnae = null;

    function sugerirPersona() {
        if (personaEscolhidaPelaPessoa) return;
        const temOab = valor('oab_numero') !== '';
        const sugerida = temOab ? 'advogado' : personaDoCnae;
        const motivo = form.querySelector('[data-persona-motivo]');
        const radio = sugerida && form.querySelector(`input[name="perfil_conta"][value="${sugerida}"]`);
        if (!radio) {
            if (motivo) motivo.textContent = '';
            return;
        }
        radio.checked = true;
        aplicarPersona(sugerida);
        if (motivo) {
            motivo.textContent = temOab ? 'Marcamos pela OAB. Pode trocar.' : 'Marcamos pela atividade do CNPJ. Pode trocar.';
        }
    }

    form.querySelectorAll('input[name="perfil_conta"]').forEach((radio) => {
        radio.addEventListener('change', (e) => {
            if (e.isTrusted) {
                personaEscolhidaPelaPessoa = true;
                const motivo = form.querySelector('[data-persona-motivo]');
                if (motivo) motivo.textContent = '';
            }
        });
    });
    campo('oab_numero')?.addEventListener('input', sugerirPersona);

    /* ──────────────────── intenção + subtipo (etapa 2, 2026-11-05) ────────────────────
     *
     * Dois níveis na mesma pergunta: o cartão de INTENÇÃO e, dentro dele, o SUBTIPO. Só os
     * chips do cartão escolhido ficam visíveis — é isso que mantém o peso de uma pergunta.
     *
     * Os dois radios compartilham o grupo `objetivo_inicial` (chips + "ainda estou
     * explorando"), então marcar um desmarca o outro de graça: não existe estado em que dois
     * subtipos viajem no POST.
     *
     * O que o servidor faz com isso: subtipo vence intenção; só intenção cai no primeiro
     * subtipo dela; nenhum dos dois cai no primeiro objetivo da persona. Nada aqui é
     * obrigatório, de propósito.
     */
    const blocoIntencao = form.querySelector('[data-bloco-intencao]');
    if (blocoIntencao) {
        // Persona genérica: é a lista que faz sentido antes de a área estar marcada, e é a que
        // o servidor usa para montar a tela no primeiro render.
        const PERSONA_GENERICA = 'outro';

        let mapaObjetivos = {};
        try {
            mapaObjetivos = JSON.parse(blocoIntencao.dataset.objetivos || '{}');
        } catch (_) {
            // Mapa ilegível não pode derrubar a etapa: sem ele os chips do primeiro render
            // continuam valendo e o servidor segue decidindo o destino.
            mapaObjetivos = {};
        }

        const cartoes = () => Array.from(blocoIntencao.querySelectorAll('[data-intencao]'));
        const intencaoMarcada = () => blocoIntencao.querySelector('input[name="intencao"]:checked')?.value || '';
        const objetivoMarcado = () => blocoIntencao.querySelector('input[name="objetivo_inicial"]:checked')?.value || '';

        function listaDaIntencao(intencao) {
            const persona = personaAtual() || PERSONA_GENERICA;
            return mapaObjetivos[persona]?.intencoes?.[intencao]
                || mapaObjetivos[PERSONA_GENERICA]?.intencoes?.[intencao]
                || [];
        }

        function marcarEscolhas() {
            blocoIntencao.querySelectorAll('.subtipo-opt, .escape-opt').forEach((opt) => {
                const input = opt.querySelector('input');
                opt.dataset.selecionado = input && input.checked ? '1' : '0';
            });
        }

        // Repinta os chips de uma intenção com o vocabulário da persona atual. O primeiro nasce
        // marcado: é ele que vale quando a pessoa escolhe o cartão e não toca no segundo nível.
        function pintarSubtipos(intencao, manterEscolha) {
            const caixa = blocoIntencao.querySelector(`[data-subtipos="${intencao}"] [role="radiogroup"]`);
            if (!caixa) {
                return;
            }

            const lista = listaDaIntencao(intencao);
            const anterior = manterEscolha ? objetivoMarcado() : '';
            const mantem = lista.some((item) => item.slug === anterior);

            caixa.textContent = '';
            lista.forEach((item, i) => {
                const label = document.createElement('label');
                label.className = 'opt-card opt-card--chip subtipo-opt';
                label.dataset.selecionado = '0';

                const radio = document.createElement('input');
                radio.type = 'radio';
                radio.name = 'objetivo_inicial';
                radio.value = item.slug;
                radio.checked = mantem ? item.slug === anterior : i === 0;

                const texto = document.createElement('span');
                texto.className = 'opt-titulo';
                texto.textContent = item.label;

                label.append(radio, texto);
                caixa.appendChild(label);
            });

            marcarEscolhas();
        }

        function abrirIntencao(intencao, manterEscolha) {
            cartoes().forEach((cartao) => {
                const aberta = cartao.dataset.intencao === intencao;
                cartao.dataset.selecionado = aberta ? '1' : '0';
                const chips = blocoIntencao.querySelector(`[data-subtipos="${cartao.dataset.intencao}"]`);
                if (chips) {
                    chips.hidden = !aberta;
                }
            });

            if (intencao) {
                pintarSubtipos(intencao, manterEscolha);
            } else {
                marcarEscolhas();
            }
        }

        blocoIntencao.querySelectorAll('input[name="intencao"]').forEach((radio) => {
            radio.addEventListener('change', () => {
                limparErro('intencao');
                abrirIntencao(radio.value, false);
            });
        });

        blocoIntencao.addEventListener('change', (e) => {
            if (e.target?.name !== 'objetivo_inicial') {
                return;
            }
            limparErro('objetivo_inicial');

            // "Ainda estou explorando" é saída de escape: fecha os cartões em vez de conviver
            // com um cartão marcado cujo chip ninguém escolheu.
            if (e.target.closest('.escape-opt')) {
                blocoIntencao.querySelectorAll('input[name="intencao"]').forEach((r) => {
                    r.checked = false;
                });
                abrirIntencao('', false);
                return;
            }

            marcarEscolhas();
        });

        // Trocar de área (no chip ou pela sugestão do CNAE/OAB) repinta o cartão aberto.
        repintarSubtipos = () => {
            const aberta = intencaoMarcada();
            if (aberta) {
                pintarSubtipos(aberta, true);
            }
        };

        // Volta de um 422: o cartão que a pessoa tinha escolhido reabre com o chip dela.
        abrirIntencao(intencaoMarcada(), true);
    }

    /* ─────────────────────────── não tenho CNPJ ─────────────────────────── */

    const caixaSemCnpj = document.getElementById('sem_cnpj');
    function aplicarSemCnpj() {
        const sem = !!caixaSemCnpj?.checked;
        const bloco = form.querySelector('[data-bloco-cnpj]');
        if (bloco) bloco.classList.toggle('hidden', sem);
        const doc = campo('documento');
        if (doc) doc.disabled = sem;
        const empresa = campo('empresa');
        if (empresa) empresa.disabled = sem;
        if (sem) limparErro('documento');
    }
    caixaSemCnpj?.addEventListener('change', aplicarSemCnpj);

    /* ─────────────────── documentos legais (fase 2) ─────────────────── */

    // O leitor em modal (x-legal-leitor) marca o checkbox rastreador de cada documento depois
    // que o texto foi rolado até o fim. Enquanto faltar um, a confirmação segue travada — é
    // esta a evidência de que o documento foi APRESENTADO, não apenas linkado.
    (function gateDosDocumentos() {
        const docs = Array.from(form.querySelectorAll('[data-signup-doc]'));
        const termos = document.getElementById('terms_aceitos');

        if (!docs.length || !termos) {
            return;
        }

        const revisar = () => {
            docs.forEach((doc) => {
                const ok = document.getElementById(doc.id + '-ok');
                if (ok) ok.classList.toggle('hidden', !doc.checked);
            });
            const todosLidos = docs.every((doc) => doc.checked);
            termos.disabled = !todosLidos;

            // A caixa é LIBERADA pela leitura, nunca marcada por ela. Marcar sozinho fazia o
            // servidor gravar `terms_accepted_at`, as colunas de versão e um `ConsentLog` com IP
            // e user-agent afirmando um aceite que ninguém deu — rolar um texto até o fim não é
            // concordar com ele. O registro só vale se o ato for da pessoa.
            if (todosLidos) {
                limparErro('terms_aceitos');
            } else {
                termos.checked = false;
            }
        };

        docs.forEach((doc) => doc.addEventListener('change', revisar));
        revisar();
    })();

    /* ─────────────────────────────── envio ─────────────────────────────── */

    function resetarBotao() {
        enviando = false;
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalButtonHTML;
    }

    /*
     * Reconfirmação dos termos logo após o signup: carimba a versão vigente nas colunas do
     * titular (AceiteDocumentoService). Best-effort — a conta já existe e o aceite já foi
     * registrado no POST do cadastro; falhar aqui não pode prender ninguém na tela.
     */
    function confirmarTermosERedirecionar(destino) {
        fetch('/app/onboarding/confirmar-termos', {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': token(),
                Accept: 'application/json',
            },
        })
            .then(() => { window.location.href = destino; })
            .catch(() => { window.location.href = destino; });
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();

        if (enviando) {
            return;
        }

        limparErros();

        const erros = validarFaseLocal(2);
        if (Object.keys(erros).length) {
            mostrarErros(erros);
            return;
        }

        if (!token()) {
            erroGeral('Sessão expirada. Recarregue a página e tente novamente.');
            return;
        }

        try {
            const origem = document.getElementById('origem_utm');
            if (origem) origem.value = sessionStorage.getItem('od_origem') || '';
        } catch (err) { /* sem storage: segue sem origem */ }

        enviando = true;
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span>Criando conta...</span>';

        fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': token(),
                Accept: 'application/json',
            },
        })
            .then((resposta) => resposta.json())
            .then((data) => {
                if (data.success) {
                    form.dataset.enviado = '1';
                    confirmarTermosERedirecionar(data.redirect || '/app/dashboard');
                    return;
                }

                if (data.errors && Object.keys(data.errors).length) {
                    mostrarErros(data.errors);
                } else {
                    erroGeral(data.message);
                }

                resetarBotao();
            })
            .catch(() => {
                erroGeral('Erro ao criar a conta. Tente novamente.');
                resetarBotao();
            });
    });

    // Nada é persistido no navegador (o formulário tem CPF, CNPJ e senha), então sair da página
    // perde o preenchimento. O aviso do navegador é o que sobra para evitar o clique acidental.
    window.addEventListener('beforeunload', (e) => {
        if (form.dataset.enviado === '1' || enviando) {
            return;
        }
        const preencheu = ['nome', 'email', 'telefone', 'cpf', 'documento']
            .some((nome) => valor(nome) !== '');
        if (!preencheu) {
            return;
        }
        e.preventDefault();
        e.returnValue = '';
    });

    /*
     * ─────────────────── Ficha pública do documento (grátis, nunca barra) ───────────────────
     *
     * Ao sair do campo CPF/CNPJ, busca a razão social na Receita (mesma origem aberta do
     * /consulta, cache de 12h, custo zero) e devolve três coisas: preenche `empresa`, avisa
     * sobre situação cadastral e confirma se o CPF do responsável consta no quadro societário.
     *
     * 🔴 Três invariantes, todas já pagas em outro lugar do produto:
     *   1. NUNCA sobrescreve o que a pessoa digitou — só preenche `empresa` vazio.
     *   2. NUNCA bloqueia. Falha, timeout, 429 e origem fora do ar saem em silêncio; o
     *      formulário segue como se o campo nunca tivesse sido consultado. Quem barra é o
     *      dígito verificador, no servidor.
     *   3. NUNCA repete a mesma chamada — `ultimoConsultado` guarda o que já foi perguntado,
     *      senão sair e voltar do campo consulta a origem de terceiro de novo.
     */
    const urlDocumento = form.dataset.urlDocumento || '';
    const slotDoc = form.querySelector('[data-doc-info]');
    let ultimoConsultado = '';

    function mostrarInfoDoc(texto, tom) {
        if (!slotDoc) return;
        slotDoc.textContent = texto || '';
        if (tom) {
            slotDoc.setAttribute('data-tom', tom);
        } else {
            slotDoc.removeAttribute('data-tom');
        }
    }

    async function consultarDocumento() {
        if (!urlDocumento) return;

        const bruto = valor('documento');
        const digitos = bruto.replace(/[^a-z0-9]/gi, '').toUpperCase();

        // Só CPF e CNPJ completos. Documento pela metade não é erro ainda — é alguém digitando.
        if (digitos.length !== 11 && digitos.length !== 14) {
            ultimoConsultado = '';
            mostrarInfoDoc('');
            return;
        }

        if (digitos === ultimoConsultado) return;
        ultimoConsultado = digitos;

        if (digitos.length === 11) {
            mostrarInfoDoc('');
            return;
        }

        const dados = new FormData();
        dados.append('documento', bruto);
        const cpfResponsavel = valor('cpf');
        if (cpfResponsavel) dados.append('cpf', cpfResponsavel);

        mostrarInfoDoc('Consultando a Receita Federal…');

        try {
            const resposta = await fetch(urlDocumento, {
                method: 'POST',
                body: dados,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': token(),
                    Accept: 'application/json',
                },
            });

            // 422 aqui é DV quebrado, e quem diz isso é a validação do campo no submit da
            // etapa — repetir a bronca em dois lugares dá duas mensagens para um erro só.
            if (!resposta.ok) {
                mostrarInfoDoc('');
                return;
            }

            const json = await resposta.json();
            personaDoCnae = json.persona_sugerida || null;
            sugerirPersona();
            const campoEmpresa = campo('empresa');
            // `data-auto` marca o valor que a RECEITA escreveu. Enquanto ninguém o editou, trocar
            // de CNPJ troca a razão social junto — senão a do CNPJ anterior grudava no campo e
            // ia para o cadastro como se fosse da empresa nova.
            const automatico = !!campoEmpresa && campoEmpresa.dataset.auto === '1';
            const vazio = campoEmpresa && !campoEmpresa.value.trim();
            let preencheu = false;

            if (json.razao_social && (vazio || automatico)) {
                campoEmpresa.value = json.razao_social;
                campoEmpresa.dataset.auto = '1';
                limparErro('empresa');
                preencheu = true;
            } else if (!json.razao_social && automatico) {
                // CNPJ novo sem ficha: a razão social antiga não é dele. Vazio, o servidor usa a
                // da Receita (se já consultada) ou o nome completo.
                campoEmpresa.value = '';
                delete campoEmpresa.dataset.auto;
            }
            // A razão social só aparece quando há o que mostrar — preenchida agora pela Receita
            // ou já digitada antes (a pessoa vê o nome dela ao lado do oficial).
            if (json.razao_social) {
                form.querySelector('[data-campo="empresa"]')?.classList.remove('hidden');
            }

            if (json.aviso) {
                mostrarInfoDoc(json.aviso, 'aviso');
                return;
            }

            if (json.razao_social) {
                // Quando o campo Empresa acabou de ser preenchido, repetir a razão social aqui
                // seria imprimir duas vezes o mesmo texto em duas linhas coladas. O que a pessoa
                // não sabe é DE ONDE veio — e que dá para trocar. Quando ela já tinha digitado
                // um nome, aí sim o que interessa é ver o nome oficial ao lado do dela.
                const partes = [preencheu ? 'Preenchido pela Receita Federal' : 'Na Receita: ' + json.razao_social];
                if (json.local) partes.push(json.local);
                if (json.socio_confere) partes.push('CPF do responsável consta no quadro societário');
                mostrarInfoDoc(partes.join(' · '), 'ok');
                return;
            }

            mostrarInfoDoc('');
        } catch (e) {
            // Origem de terceiro caiu, rede do visitante oscilou, adblock comeu o fetch: o
            // cadastro não depende disto para funcionar.
            mostrarInfoDoc('');
        }
    }

    // Editou a empresa à mão: o valor passa a ser da pessoa e nenhuma consulta o sobrescreve.
    campo('empresa')?.addEventListener('input', (evento) => {
        delete evento.currentTarget.dataset.auto;
    });

    const campoDocumento = campo('documento');
    if (campoDocumento) {
        campoDocumento.addEventListener('change', consultarDocumento);
        campoDocumento.addEventListener('blur', consultarDocumento);
        // Consulta no 14º dígito, com a pessoa ainda no campo: a razão social e a linha da
        // Receita aparecem ANTES do próximo toque. Só no blur, o bloco surgia no instante em que
        // ela tocava num chip de área, a página descia e o toque caía no chip vizinho.
        // `ultimoConsultado` evita repetir a chamada quando o blur vier depois.
        campoDocumento.addEventListener('input', () => {
            if (valor('documento').replace(/[^a-z0-9]/gi, '').length === 14) {
                consultarDocumento();
            }
        });
    }

    /*
     * Ordem importa. Máscara é enfeite; persona e fase são o funcionamento da tela.
     *
     * Com `aplicarMascaras()` na frente, uma falha dela derrubava o init inteiro antes de
     * `aplicarPersona()` — foi observado com o CDN da jquery.mask bloqueado (adblock, proxy
     * corporativo, queda do cdnjs), quando a última etapa ficava impossível de concluir sem erro
     * na tela, porque a exceção morre no console. Hoje `aplicarSemCnpj()` também precisa rodar:
     * é ele que desabilita o CNPJ quando a caixa "não tenho CNPJ" volta marcada pelo `old()`.
     *
     * Agora a máscara vem por último e dentro de try/catch: quem perder o script digita o CPF
     * sem pontuação — o servidor normaliza — em vez de não conseguir criar conta.
     */
    aplicarPersona(personaAtual());
    aplicarSemCnpj();
    mostrarFase(1, { foco: false });

    try {
        aplicarMascaras();
    } catch (e) {
        /* formulário inteiro funciona sem máscara; a validação é por dígitos, não por formato */
    }
}

// A tela do cadastro tem layout próprio e não carrega o roteador SPA (ele só intercepta /app/*),
// então o init roda por conta própria. A guarda em `dataset.wizardPronto` mantém a chamada
// idempotente caso algum layout também invoque initCriarConta.
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initCriarConta);
} else {
    initCriarConta();
}
