/*
 * Cadastro em fases (/cadastro).
 *
 * Cinco fases, uma pergunta de cada vez, numa tela sem header nem rodapé
 * (landing_page/layouts/auth.blade.php). O que este arquivo carrega de regra:
 *
 *   · Nenhum input tem `required` nativo — campo obrigatório dentro de fase escondida trava o
 *     submit num controle não-focável. A obrigatoriedade é daqui (por fase) e do servidor.
 *   · Fases 2, 3 e 4 passam por /cadastro/validar-etapa ANTES de avançar. Sem isso, e-mail já
 *     cadastrado e senha vazada só apareciam no POST final, três fases depois.
 *   · Nada é guardado em localStorage/sessionStorage. O formulário tem CPF, CNPJ, telefone e
 *     senha; deixar isso em disco do navegador cria um alvo que não existia. Recarregar a
 *     página limpa tudo, e é por isso que existe o aviso de saída.
 *   · A leitura obrigatória dos documentos legais mora na fase 5 (antes era um modal depois da
 *     conta criada). O checkbox nasce desabilitado e só o leitor em modal libera.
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
    // leva o titular de volta ao lugar do erro em vez de deixá-lo na fase 5 lendo sobre um
    // campo que ele não vê.
    const FASE_DO_CAMPO = {
        perfil_conta: 1,
        persona_outro: 1,
        nome: 2,
        sobrenome: 2,
        email: 2,
        telefone: 2,
        senha: 3,
        senha_confirmation: 3,
        empresa: 4,
        cargo: 4,
        documento: 4,
        cpf: 4,
        volume_consultas_mes: 4,
        objetivo_inicial: 5,
        terms_aceitos: 5,
    };

    // Campos que cada fase manda para a checagem no servidor. Só o que é da fase: a senha não
    // viaja junto com o passo de contato, nem o contrário.
    const CAMPOS_DA_ETAPA = {
        dados: ['nome', 'sobrenome', 'email', 'telefone'],
        acesso: ['senha', 'senha_confirmation'],
        empresa: ['empresa', 'cargo', 'documento', 'cpf', 'volume_consultas_mes'],
    };

    const token = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const campo = (nome) => form.querySelector(`[name="${nome}"]`);
    const valor = (nome) => (campo(nome)?.value || '').trim();
    const personaAtual = () => form.querySelector('input[name="perfil_conta"]:checked')?.value || 'empresa';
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
        dados.append('perfil_conta', personaAtual());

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
        const persona = personaAtual();

        if (numero === 1) {
            if (!form.querySelector('input[name="perfil_conta"]:checked')) {
                erros.perfil_conta = 'Escolha uma opção para continuar.';
            }
            if (persona === 'outro' && valor('persona_outro') === '') {
                erros.persona_outro = 'Diga em qual área você atua.';
            }
        }

        if (numero === 2) {
            if (valor('nome') === '') erros.nome = 'Informe seu nome.';
            if (valor('sobrenome') === '') erros.sobrenome = 'Informe seu sobrenome.';
            if (!EMAIL_RE.test(valor('email'))) erros.email = 'Informe um e-mail válido.';
            if (soDigitos(valor('telefone')).length < 10) erros.telefone = 'Informe um telefone com DDD.';
        }

        if (numero === 3) {
            const senha = campo('senha')?.value || '';
            const confirmacao = campo('senha_confirmation')?.value || '';
            if (senha.length < 8) {
                erros.senha = 'A senha deve ter pelo menos 8 caracteres.';
            } else if (!/[A-Za-z]/.test(senha) || !/\d/.test(senha)) {
                erros.senha = 'A senha deve conter pelo menos uma letra e um número.';
            }
            if (confirmacao !== senha) {
                erros.senha_confirmation = 'A confirmação de senha não confere.';
            }
        }

        if (numero === 4) {
            if (valor('empresa') === '') erros.empresa = 'Informe o nome.';
            const documento = soDigitos(valor('documento'));
            if (documento.length !== 11 && documento.length !== 14) {
                erros.documento = 'Informe um CPF ou CNPJ válido.';
            }
            if (persona === 'advogado' && soDigitos(valor('cpf')).length !== 11) {
                erros.cpf = 'Informe o CPF do responsável — ele é o solicitante das certidões judiciais.';
            }
            if (valor('volume_consultas_mes') === '') {
                erros.volume_consultas_mes = 'Selecione quantas consultas você espera por mês.';
            }
        }

        if (numero === 5) {
            if (!form.querySelector('input[name="objetivo_inicial"]:checked')) {
                erros.objetivo_inicial = 'Escolha o que você quer fazer primeiro.';
            }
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
        dados.append('perfil_conta', personaAtual());
        CAMPOS_DA_ETAPA[etapa].forEach((nome) => {
            const el = campo(nome);
            if (el && !el.disabled) {
                dados.append(nome, el.value);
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
    // servidor, na checagem da fase 3.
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
        // jQuery e jquery.mask vêm de CDNs DIFERENTES: dá para ter `$` sem ter `$.fn.mask`, e aí
        // a guarda antiga passava e `.mask()` estourava.
        if (typeof $ === 'undefined' || typeof $.fn?.mask !== 'function') {
            return;
        }

        const documentoBehavior = function (val) {
            return val.replace(/\D/g, '').length <= 11 ? '000.000.000-009' : '00.000.000/0000-00';
        };

        const opcoesDocumento = {
            onKeyPress: function (val, e, field, options) {
                field.mask(documentoBehavior.apply({}, arguments), options);
            },
        };

        const $documento = $('#documento');
        const documentoEl = document.getElementById('documento');

        /*
         * `onKeyPress` é o ÚNICO lugar que troca a máscara de CPF pela de CNPJ, e nem colar nem
         * autofill passam por tecla. Um CNPJ que chegava de uma dessas vias caía na máscara de
         * CPF, que aceita 12 dígitos: o valor era CORTADO ("11.222.333/0001") e a fase 4 travava
         * com "Informe um CPF ou CNPJ válido" apontando para um número que a própria tela
         * mutilou. Quem digitava nunca via isso; quem copiava do cartão CNPJ ficava preso.
         *
         * Duas defesas, nesta ordem:
         *
         *   1. `paste`: o texto vem cru do clipboard, então a máscara certa entra ANTES do valor.
         *   2. rede de segurança no `input`: para o que não é tecla nem colar (autofill de
         *      gerenciador de senha, restauração do navegador, atribuição por script). Este
         *      listener é registrado ANTES de `.mask()`, então roda com o valor ainda cru —
         *      guarda os dígitos e devolve o que a máscara tiver cortado.
         */
        let restaurandoDocumento = false;

        if (documentoEl) {
            documentoEl.addEventListener('input', () => {
                if (restaurandoDocumento) {
                    return;
                }
                const crus = soDigitos(documentoEl.value).slice(0, 14);

                setTimeout(() => {
                    if (crus.length <= 11 || soDigitos(documentoEl.value).length >= crus.length) {
                        return;
                    }
                    restaurandoDocumento = true;
                    $documento.mask(documentoBehavior(crus), opcoesDocumento);
                    $documento.val(crus);
                    documentoEl.dispatchEvent(new Event('input', { bubbles: true }));
                    restaurandoDocumento = false;
                }, 0);
            });

            documentoEl.addEventListener('paste', (e) => {
                const bruto = (e.clipboardData || window.clipboardData)?.getData('text') || '';
                const colados = soDigitos(bruto);
                if (!colados) {
                    return;
                }
                e.preventDefault();

                // Colar SUBSTITUINDO o campo inteiro descartava o que já estava digitado e
                // ignorava o cursor: quem tinha "11.222.333/0001-8" e colava o "1" que faltava
                // ficava com o campo valendo "1". O trecho colado entra na posição do cursor
                // (ou no lugar da seleção), que é o que o colar nativo faria.
                const atual = documentoEl.value;
                const digitosAtuais = soDigitos(atual);
                const inicio = documentoEl.selectionStart ?? atual.length;
                const fim = documentoEl.selectionEnd ?? atual.length;
                // As posições do cursor são do texto COM máscara; o que interessa é quantos
                // dígitos ficam antes delas.
                const digitosAntes = soDigitos(atual.slice(0, inicio)).length;
                const digitosSelecionados = soDigitos(atual.slice(inicio, fim)).length;

                const novos = (
                    digitosAtuais.slice(0, digitosAntes)
                    + colados
                    + digitosAtuais.slice(digitosAntes + digitosSelecionados)
                ).slice(0, 14);

                $documento.mask(documentoBehavior(novos), opcoesDocumento);
                $documento.val(novos);

                // Cursor logo depois do que foi colado — no valor JÁ mascarado, então conta
                // dígitos em vez de caracteres.
                const alvo = Math.min(digitosAntes + colados.length, 14);
                const formatado = documentoEl.value;
                let posicao = formatado.length;
                for (let i = 0, vistos = 0; i < formatado.length; i++) {
                    if (/\d/.test(formatado[i])) {
                        vistos++;
                        if (vistos === alvo) {
                            posicao = i + 1;
                            break;
                        }
                    }
                }
                try {
                    documentoEl.setSelectionRange(posicao, posicao);
                } catch (err) {
                    /* campo pode não suportar seleção; o valor já está certo */
                }

                documentoEl.dispatchEvent(new Event('input', { bubbles: true }));
            });
        }

        $documento.mask(documentoBehavior, opcoesDocumento);
        $('#telefone').mask('(00) 00000-0000');
        $('#cpf').mask('000.000.000-00');
    }

    /*
     * Persona: relabela a fase 4, mostra/esconde os campos que só existem para alguns perfis e
     * troca a lista de objetivos da fase 5. O backend revalida tudo — aqui é empacotamento.
     */
    function aplicarPersona(persona) {
        const COPY = {
            empresa: {
                titulo: 'Dados da empresa',
                empresaLabel: 'Empresa',
                empresaPlaceholder: 'Nome da empresa',
                persona: 'Cadastre os dados da sua própria empresa — é ela que você vai monitorar.',
                documento: 'CPF ou CNPJ da sua empresa.',
            },
            contador: {
                titulo: 'Dados do escritório',
                empresaLabel: 'Escritório de contabilidade',
                empresaPlaceholder: 'Razão social do seu escritório',
                persona: 'Cadastre o SEU escritório. Cada empresa que você atende entra depois em Cadastros › Clientes — não use os dados do cliente aqui.',
                documento: 'CPF ou CNPJ do escritório — não o do cliente.',
            },
            advogado: {
                titulo: 'Dados do escritório',
                empresaLabel: 'Escritório de advocacia',
                empresaPlaceholder: 'Razão social do seu escritório',
                persona: 'Cadastre o SEU escritório. Clientes e partes que você consulta entram depois em Cadastros › Clientes — não use os dados deles aqui.',
                documento: 'CPF ou CNPJ do escritório — não o do cliente.',
            },
            imobiliaria: {
                titulo: 'Dados da imobiliária',
                empresaLabel: 'Imobiliária',
                empresaPlaceholder: 'Razão social da imobiliária',
                persona: 'Cadastre a imobiliária. Vendedores, compradores e locatários que você avalia entram depois em Cadastros › Clientes — não use os dados deles aqui.',
                documento: 'CPF ou CNPJ da imobiliária — não o da parte avaliada.',
            },
            outro: {
                titulo: 'Dados de quem vai usar',
                empresaLabel: 'Empresa ou escritório',
                empresaPlaceholder: 'Razão social ou seu nome',
                persona: 'Cadastre quem contrata o serviço. As pessoas e empresas que você consulta entram depois em Cadastros › Clientes.',
                documento: 'CPF ou CNPJ de quem contrata — não o da parte consultada.',
            },
        };

        const c = COPY[persona] || COPY.empresa;
        const tituloEmpresa = form.querySelector('[data-titulo-empresa]');
        const empresaLabel = form.querySelector('label[for="empresa"]');
        const empresaInput = form.querySelector('#empresa');
        const documentoAjuda = form.querySelector('#documento-ajuda');
        const personaAjuda = form.querySelector('#persona-ajuda');
        const cpfAjuda = form.querySelector('#cpf-ajuda');
        const cargoInput = form.querySelector('#cargo');

        if (tituloEmpresa) tituloEmpresa.textContent = c.titulo;
        if (empresaLabel) empresaLabel.textContent = c.empresaLabel;
        if (empresaInput) empresaInput.setAttribute('placeholder', c.empresaPlaceholder);
        if (personaAjuda) personaAjuda.textContent = c.persona;
        if (documentoAjuda) documentoAjuda.textContent = c.documento;
        if (cpfAjuda) {
            cpfAjuda.textContent = persona === 'advogado'
                ? 'Obrigatório: é o solicitante das certidões judiciais nos tribunais.'
                : 'Opcional. Solicitante das certidões judiciais, quando você pedir alguma.';
        }

        // Seleção pintada por data-attribute (CSS em layouts/auth.blade.php): o script diz o
        // estado, a folha de estilo diz a cor.
        form.querySelectorAll('.persona-opt').forEach((opt) => {
            const input = opt.querySelector('input[name="perfil_conta"]');
            opt.dataset.selecionado = input && input.checked ? '1' : '0';
        });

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

        // Objetivos: um bloco por persona. Os das outras ficam escondidos E desabilitados, para
        // que nenhum valor de outra vertical seja enviado.
        form.querySelectorAll('[data-objetivos-persona]').forEach((bloco) => {
            const desta = bloco.dataset.objetivosPersona === persona;
            bloco.classList.toggle('hidden', !desta);
            bloco.querySelectorAll('input[name="objetivo_inicial"]').forEach((radio) => {
                radio.disabled = !desta;
                if (!desta) {
                    radio.checked = false;
                    const cartao = radio.closest('.objetivo-opt');
                    if (cartao) cartao.dataset.selecionado = '0';
                }
            });
        });

        // Cargo é opcional, mas o óbvio da persona economiza digitação.
        const cargoPadrao = { contador: 'Contador', advogado: 'Advogado(a)', imobiliaria: 'Corretor(a)' }[persona];
        if (cargoPadrao && cargoInput && !cargoInput.value.trim()) {
            cargoInput.value = cargoPadrao;
        }
    }

    form.querySelectorAll('input[name="perfil_conta"]').forEach((radio) => {
        radio.addEventListener('change', () => aplicarPersona(radio.value));
    });

    // Realce do objetivo escolhido (mesmo tratamento visual das opções de persona).
    form.addEventListener('change', (e) => {
        if (e.target.name !== 'objetivo_inicial') {
            return;
        }
        form.querySelectorAll('.objetivo-opt').forEach((opt) => {
            const input = opt.querySelector('input[name="objetivo_inicial"]');
            opt.dataset.selecionado = input && input.checked ? '1' : '0';
        });
    });

    /* ─────────────────── documentos legais (fase 5) ─────────────────── */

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

        const erros = validarFaseLocal(5);
        if (Object.keys(erros).length) {
            mostrarErros(erros);
            return;
        }

        if (!token()) {
            erroGeral('Sessão expirada. Recarregue a página e tente novamente.');
            return;
        }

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
        const preencheu = ['nome', 'email', 'telefone', 'empresa', 'documento']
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
        const digitos = bruto.replace(/\D/g, '');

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
            const campoEmpresa = campo('empresa');
            const vazio = campoEmpresa && !campoEmpresa.value.trim();
            let preencheu = false;

            if (json.razao_social && vazio) {
                campoEmpresa.value = json.razao_social;
                limparErro('empresa');
                preencheu = true;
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

    const campoDocumento = campo('documento');
    if (campoDocumento) {
        campoDocumento.addEventListener('change', consultarDocumento);
        campoDocumento.addEventListener('blur', consultarDocumento);
    }

    /*
     * Ordem importa. Máscara é enfeite; persona e fase são o funcionamento da tela.
     *
     * Com `aplicarMascaras()` na frente, uma falha dela derrubava o init inteiro antes de
     * `aplicarPersona()`: os 18 radios de `objetivo_inicial` nascem `disabled` no markup e é a
     * persona que habilita os da vertical escolhida. Resultado observado com o CDN da
     * jquery.mask bloqueado (adblock, proxy corporativo, queda do cdnjs): as fases 1 a 4 andam
     * normalmente e a 5 fica impossível — nenhum objetivo visível, nenhum selecionável, e a
     * validação repetindo "Escolha o que você quer fazer primeiro" para sempre. Sem erro na
     * tela, porque a exceção morre no console.
     *
     * Agora a máscara vem por último e dentro de try/catch: quem perder o script digita o CPF
     * sem pontuação — o servidor normaliza — em vez de não conseguir criar conta.
     */
    aplicarPersona(personaAtual());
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
