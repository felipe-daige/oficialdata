{{--
    Vocabulário visual das telas de auth (cadastro, login, convite, recuperação de senha).

    Vive num parcial, e não no <head> do layout, porque a MESMA tela também é devolvida como
    fragmento AJAX (sessão expirada durante navegação): ali não há <head> nenhum, e sem isto o
    formulário chegava sem `.campo`/`.btn-principal`. O @once evita a segunda cópia quando o
    layout já emitiu o bloco no carregamento normal.
--}}
@once
    <style>
        /*
         * Vocabulário visual da tela de auth. Fica em CSS (e não em utilitário repetido no
         * blade) porque são ~8 formas usadas dezenas de vezes: mudar o raio do campo em um
         * lugar em vez de em 14 inputs é a diferença entre ajustar e caçar.
         */
        :root {
            --auth-tinta: #0b1f3a;      /* azul da marca */
            --auth-borda: #e2e8f0;
            --auth-texto: #0f172a;
            --auth-suave: #64748b;
        }

        /* Painel lateral CLARO, com a marca e a promessa. No mobile ele não existe. */
        .auth-aside {
            position: relative;
            background: linear-gradient(160deg, #f5f7ff 0%, #eef2ff 45%, #e8edfb 100%);
            overflow: hidden;
        }
        .auth-aside::before {
            content: "";
            position: absolute;
            inset: 0;
            pointer-events: none;
            background-image:
                linear-gradient(to right, rgba(11, 31, 58, 0.04) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(11, 31, 58, 0.04) 1px, transparent 1px);
            background-size: 44px 44px;
            -webkit-mask-image: radial-gradient(120% 120% at 50% 40%, #000 25%, transparent 80%);
            mask-image: radial-gradient(120% 120% at 50% 40%, #000 25%, transparent 80%);
        }
        .auth-aside-inner { position: relative; z-index: 1; }

        /* Campos: altura de toque confortável e 16px de fonte — abaixo disso o iOS dá zoom
           ao focar, e a tela inteira salta no meio do preenchimento. */
        .rotulo {
            display: flex;
            align-items: center;
            gap: .375rem;
            font-size: .875rem;
            font-weight: 500;
            color: #334155;
            margin-bottom: .375rem;
        }
        .campo {
            width: 100%;
            border: 1px solid var(--auth-borda);
            border-radius: .625rem;
            padding: .875rem 1rem;
            font-size: 1rem;
            line-height: 1.4;
            color: var(--auth-texto);
            background-color: #fff;
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        .campo::placeholder { color: #94a3b8; }
        .campo:focus {
            outline: none;
            border-color: var(--auth-tinta);
            box-shadow: 0 0 0 3px rgba(11, 31, 58, .08);
        }
        .campo[data-invalid] { border-color: #dc2626; }
        select.campo { appearance: none; background-image: url("data:image/svg+xml;charset=utf-8,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' stroke='%2364748b' stroke-width='2' viewBox='0 0 24 24'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' d='M6 9l6 6 6-6'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right .875rem center; background-size: 1.15rem; padding-right: 2.75rem; }
        .ajuda { margin-top: .375rem; font-size: 0.875rem; color: var(--auth-suave); }
        .erro { margin-top: .375rem; font-size: 0.875rem; color: #dc2626; }

        /* Retorno da ficha pública do CNPJ no cadastro. NÃO é erro: nada aqui barra o envio.
           O âmbar é o token de atenção do produto (#b45309) — o mesmo do resto da plataforma;
           vermelho aqui faria "empresa baixada" parecer "formulário inválido". */
        .ajuda-doc { margin-top: .375rem; font-size: 0.875rem; line-height: 1.35; color: var(--auth-suave); }
        .ajuda-doc[data-tom="ok"] { color: #047857; }
        .ajuda-doc[data-tom="aviso"] { color: #b45309; }

        .btn-principal {
            display: inline-flex;
            width: 100%;
            align-items: center;
            justify-content: center;
            gap: .5rem;
            min-height: 52px;
            border-radius: .625rem;
            padding: .875rem 1.5rem;
            font-size: 1rem;
            font-weight: 600;
            color: #fff;
            background-color: var(--auth-tinta);
            transition: background-color .15s ease, transform .15s ease;
        }
        .btn-principal:hover { background-color: #142f57; }
        .btn-principal:active { transform: translateY(1px); }
        .btn-principal:disabled { opacity: .55; cursor: not-allowed; }
        /* 44px é o alvo mínimo de toque: com `padding: .5rem 0` o Voltar media 39x37 no
           celular — o único caminho de volta do wizard era o menor botão da tela. */
        .btn-voltar {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: .375rem;
            min-height: 44px;
            font-size: .875rem;
            color: var(--auth-suave);
            padding: .5rem .875rem;
        }
        .btn-voltar:hover { color: var(--auth-texto); }

        /* Cartão de escolha (persona, objetivo). Seleção por data-attribute: o JS marca o
           estado e o CSS pinta — sem lista de classes utilitárias duplicada no script. */
        .opt-card {
            display: block;
            width: 100%;
            border: 1px solid var(--auth-borda);
            border-radius: .625rem;
            padding: .875rem 1rem;
            cursor: pointer;
            background-color: #fff;
            transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease;
        }
        .opt-card:hover { border-color: #cbd5e1; }
        .opt-card[data-selecionado="1"] {
            border-color: var(--auth-tinta);
            background-color: rgba(11, 31, 58, .03);
            box-shadow: 0 0 0 1px var(--auth-tinta);
        }
        /* Chip: a mesma escolha em formato compacto, várias numa linha que quebra no celular. */
        .opt-card--chip { display: inline-block; width: auto; padding: .5rem .75rem; }
        /* Número da OAB + UF lado a lado; a UF cabe em 6rem. */
        .oab-linha { display: grid; grid-template-columns: minmax(0, 1fr) 6rem; gap: .75rem; }
        .opt-titulo { font-size: .9375rem; font-weight: 600; color: var(--auth-texto); }
        .opt-ajuda { display: block; font-size: 0.875rem; color: var(--auth-suave); margin-top: .125rem; }

        /* ───── Etapa 2: cartões de intenção + chips do subtipo (2026-11-05) ─────
           Duas colunas a partir de 480px e uma só no celular estreito, para o rótulo do cartão
           nunca quebrar no meio. O radio é escondido por posicionamento, não por `display:none`
           — este último tira o controle da ordem de tabulação e o teclado perde o grupo. */
        .intencao-grid { display: grid; grid-template-columns: 1fr; gap: .625rem; }
        @media (min-width: 480px) { .intencao-grid { grid-template-columns: 1fr 1fr; } }
        .intencao-card { display: flex; align-items: flex-start; gap: .625rem; text-align: left; }
        .intencao-card input { position: absolute; width: 1px; height: 1px; opacity: 0; }
        .intencao-card:has(input:focus-visible) { outline: 2px solid var(--auth-tinta); outline-offset: 2px; }
        .intencao-icone { flex: none; margin-top: .0625rem; color: var(--auth-tinta); }
        .subtipo-opt input, .escape-opt input { position: absolute; width: 1px; height: 1px; opacity: 0; }
        .subtipo-opt:has(input:focus-visible),
        .escape-opt:has(input:focus-visible) { outline: 2px solid var(--auth-tinta); outline-offset: 2px; }
        /* A barra à esquerda amarra os chips ao cartão que os abriu. */
        .subtipos {
            margin-top: .75rem;
            padding-left: .75rem;
            border-left: 2px solid var(--auth-tinta);
            animation: subtipos-entra .18s ease-out both;
        }
        .subtipos[hidden] { display: none; }
        .subtipos__pergunta { font-size: .8125rem; font-weight: 600; color: var(--auth-texto); margin-bottom: .5rem; }
        .escape-linha { margin-top: .75rem; }
        .escape-opt {
            display: inline-flex; align-items: center; min-height: 32px;
            font-size: .875rem; color: var(--auth-suave);
            text-decoration: underline; text-underline-offset: 2px; cursor: pointer;
        }
        .escape-opt[data-selecionado="1"] { color: var(--auth-tinta); font-weight: 600; }
        @keyframes subtipos-entra {
            from { opacity: 0; transform: translateY(-3px); }
            to { opacity: 1; transform: none; }
        }

        /* Fase visível x escondida: `hidden` puro cortaria a animação de entrada. */
        .fase[hidden] { display: none; }
        .fase { animation: fase-entra .18s ease-out both; }
        @keyframes fase-entra {
            from { opacity: 0; transform: translateY(6px); }
            to { opacity: 1; transform: none; }
        }
        @media (prefers-reduced-motion: reduce) {
            .fase, .btn-principal, .campo, .opt-card, .subtipos { animation: none; transition: none; }
        }
    </style>
@endonce
