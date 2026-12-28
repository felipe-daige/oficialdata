@props([
    'id' => 'modal-exportar',
    'label' => 'Gerar relatório',
    'titulo' => 'Gerar relatório',
    'descricao' => null,
    // A tela oferece "Proteger com senha" (vale só para a opção que também declara `senha`).
    'senha' => false,
])

@php
    $label = preg_replace('/^Exportar(?: meus dados)?$/u', 'Gerar relatório', $label);
    // A faixa diz a ação no rótulo ("Gerar relatório") e o OBJETO no título ("Clientes").
    $titulo = \Illuminate\Support\Str::ucfirst((string) preg_replace('/^(?:Exportar|Gerar relatório(?: da| de|:)?)\s+/u', '', (string) $titulo));
    $senhaDocumento = $senha ? \App\Support\Reports\SenhaPdf::documento() : null;
@endphp

{{-- Botão único "Gerar relatório" + painel canônico (x-modal-painel). As opções vêm no slot como
     x-export-option: cada uma é um cartão de escolha, e quem baixa é o botão do rodapé. O estado do
     modal (escolha, gerando, fila, pronto, erro) mora em `window.ExportMenu`, no script inline abaixo:
     nada aqui depende de JS-file cacheado. --}}
<button type="button" @if(request()->is('app/admin*')) data-admin-button="secondary" @endif data-export-menu="{{ $id }}"
    onclick="window.ExportMenu ? window.ExportMenu.abrir('{{ $id }}') : window.modalPainel('{{ $id }}', true)"
    {{ $attributes->merge(['class' => 'auth-control inline-flex items-center justify-center gap-1.5 rounded border border-gray-300 bg-white text-gray-700 transition-colors hover:bg-gray-50']) }}>
    @isset($icone)
        {{ $icone }}
    @else
    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
    </svg>
    @endisset
    <span data-xm-rotulo>{{ $label }}</span>
</button>

@once
    <style>
        .xm { display: flex; flex-direction: column; gap: 12px; }
        .xm [hidden], [data-xm-rodape] [hidden] { display: none !important; }
        .xm-ilustra, .xm-estado { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 10px; min-height: 172px; padding: 18px 16px; border-radius: 12px; background: var(--ui-surface-muted); color: var(--ui-text); text-align: center; }
        .xm-arte { position: relative; width: 112px; height: 104px; animation: xm-flutua 3s ease-in-out infinite; }
        .xm-arte svg { display: block; width: 112px; height: 104px; }
        .xm-selo { position: absolute; right: 4px; bottom: -2px; width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: #f5b83d; color: #102642; border: 3px solid var(--ui-surface-muted); animation: xm-pop .45s cubic-bezier(.2, .9, .3, 1.35); }
        .xm-chip { font-size: 13px; font-weight: 600; color: var(--ui-text); background: var(--ui-surface); border: 1px solid var(--ui-border-soft); border-radius: 999px; padding: 3px 12px; }
        .xm-opcoes { display: flex; flex-direction: column; gap: 8px; }
        .xm-opcao { display: flex; align-items: center; gap: 12px; min-height: 52px; padding: 8px 12px; border: 1px solid var(--ui-border); border-radius: 10px; cursor: pointer; transition: border-color .15s, background-color .15s; }
        .xm-opcao:hover { background: var(--ui-surface-muted); }
        .xm-opcao:has(input:checked) { border-color: var(--ui-action-solido); background: var(--ui-tint-action-bg); box-shadow: inset 0 0 0 1px var(--ui-action-solido); }
        .xm-opcao input { width: 18px; height: 18px; margin: 0; flex-shrink: 0; accent-color: var(--ui-action-solido); }
        .xm-opcao__rotulo { display: block; font-size: 15px; font-weight: 600; color: var(--ui-text); }
        .xm-opcao__desc { display: block; font-size: 13px; line-height: 1.4; color: var(--ui-text-muted); }
        .xm-opcao--bloqueada { border-style: dashed; color: var(--ui-text-muted); text-decoration: none; }
        .xm-opcao--bloqueada .xm-opcao__rotulo { color: var(--ui-text-muted); }
        .xm-linha { display: flex; align-items: center; gap: 12px; padding: 6px 6px 6px 12px; border: 1px solid var(--ui-border); border-radius: 12px; }
        .xm-linha label { flex: 1; font-size: 15px; font-weight: 600; color: var(--ui-text); cursor: pointer; }
        .xm-icone { width: 40px; height: 40px; flex-shrink: 0; border-radius: 10px; display: flex; align-items: center; justify-content: center; background: var(--ui-tint-action-bg); color: var(--ui-tint-action-text); }
        .xm-switch { width: 56px; height: 44px; padding: 0; border: 0; background: transparent; cursor: pointer; display: flex; align-items: center; justify-content: center; }
        .xm-switch:disabled { cursor: not-allowed; opacity: .45; }
        .xm-switch:focus-visible { outline: 2px solid var(--ui-focus); outline-offset: 2px; border-radius: 14px; }
        .xm-switch__trilho { position: relative; width: 46px; height: 26px; border-radius: 13px; background: var(--ui-border-strong); transition: background-color .2s; }
        .xm-switch__trilho::after { content: ""; position: absolute; top: 3px; left: 3px; width: 20px; height: 20px; border-radius: 50%; background: #fff; box-shadow: 0 1px 3px rgba(0, 0, 0, .3); transition: transform .22s cubic-bezier(.3, 1.3, .5, 1); }
        .xm-switch[aria-checked="true"] .xm-switch__trilho { background: var(--ui-action-solido); }
        .xm-switch[aria-checked="true"] .xm-switch__trilho::after { transform: translateX(20px); }
        .xm-ok, .xm-aviso { display: flex; align-items: center; gap: 12px; margin: 0; padding: 6px 6px 6px 14px; border-radius: 12px; animation: xm-desce .3s ease-out; }
        .xm-ok { background: var(--ui-tint-green-bg); border: 1px solid var(--ui-tint-green-border); color: var(--ui-tint-green-text); }
        .xm-aviso { background: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text); font-size: 14px; }
        .xm-aviso a { min-height: 44px; display: inline-flex; align-items: center; padding: 0 8px; color: inherit; font-weight: 600; text-decoration: underline; }
        .xm-senha { display: block; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 17px; font-weight: 600; letter-spacing: .04em; }
        .xm-mini { min-height: 44px; padding: 0 12px; flex-shrink: 0; display: inline-flex; align-items: center; gap: 6px; border-radius: 8px; border: 1px solid var(--ui-tint-green-border); background: var(--ui-surface); color: var(--ui-tint-green-text); font-size: 14px; font-weight: 600; cursor: pointer; }
        .xm-estado--ok { background: var(--ui-tint-green-bg); color: var(--ui-tint-green-text); }
        .xm-estado--erro { background: var(--ui-tint-red-bg); color: var(--ui-tint-red-text); }
        .xm-estado .arquivo-andamento { color: var(--ui-action); --aa-cor: var(--ui-action); }
        .xm-titulo { margin: 0; font-size: 16px; font-weight: 700; }
        .xm-nota { margin: 0; font-size: 13px; color: var(--ui-text-muted); }
        .xm-nota a { color: var(--ui-action); font-weight: 600; text-decoration: underline; }
        .xm-barra { width: 100%; max-width: 280px; height: 8px; border-radius: 4px; background: var(--ui-border-soft); overflow: hidden; }
        .xm-barra span { display: block; width: var(--xm-progresso, 100%); height: 100%; border-radius: 4px; background: var(--ui-action-solido); transition: width .4s ease-out; }
        .xm-barra--solta span { width: 40%; animation: xm-desliza 1.3s ease-in-out infinite; }
        .xm-check { animation: xm-pop .45s cubic-bezier(.2, .9, .3, 1.35); }
        .xm-check path { stroke-dasharray: 48; animation: xm-traco .55s ease-out .15s backwards; }
        .xm-gira { display: inline-flex; animation: xm-gira .8s linear infinite; }
        @keyframes xm-flutua { 50% { transform: translateY(-4px); } }
        @keyframes xm-pop { from { transform: scale(.2) rotate(-20deg); opacity: 0; } }
        @keyframes xm-desce { from { transform: translateY(-8px); opacity: 0; } }
        @keyframes xm-traco { from { stroke-dashoffset: 48; } }
        @keyframes xm-desliza { from { transform: translateX(-100%); } to { transform: translateX(250%); } }
        @keyframes xm-gira { to { transform: rotate(360deg); } }
        @media (prefers-reduced-motion: reduce) { .xm, .xm *, .xm-gira { animation: none !important; transition: none !important; } }
    </style>
    <script>
        /**
         * Estado do modal "Gerar relatório" (x-export-menu). Uma instância por id; o SPA reinjeta a view,
         * por isso a guarda global e a releitura do DOM a cada chamada.
         *   escolha → gerando (download direto) → pronto, que fecha sozinho
         *   escolha → fila (resposta 202: arquivo grande) → pronto em Meus Arquivos, com o andamento real
         *   qualquer → erro (o motivo vem do downloads.js)
         */
        if (!window.ExportMenu) {
            window.ExportMenu = (function () {
                const CHAVE_SENHA = 'od-export-senha';
                const vigias = {};
                const $ = (id) => document.getElementById(id);
                const corpo = (id) => $(id)?.querySelector('[data-xm]');
                const opcoes = (id) => Array.from($(id)?.querySelectorAll('[data-xm-opcao]') || []);
                const escolhida = (id) => opcoes(id).find((o) => o.querySelector('input')?.checked) || opcoes(id)[0];
                const gatilho = (id) => document.querySelector('[data-export-menu="' + id + '"]');
                // O grupo de rádios é por modal: com o mesmo `name`, marcar num modal desmarcaria o outro.
                const nomear = (id) => opcoes(id).forEach((o) => { const r = o.querySelector('input'); if (r) r.name = 'xm-' + id; });
                const lembrada = () => { try { return localStorage.getItem(CHAVE_SENHA) === '1'; } catch (e) { return false; } };
                const json = (url) => fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                    .then((r) => (r.ok ? r.json() : null));

                function rotuloGatilho(id, texto) {
                    const span = gatilho(id)?.querySelector('[data-xm-rotulo]');
                    if (!span) return;
                    span.dataset.original ??= span.textContent;
                    span.textContent = texto ?? span.dataset.original;
                }

                function estado(id, nome) {
                    const m = corpo(id);
                    if (!m) return;
                    m.dataset.estado = nome;
                    m.querySelectorAll('[data-xm-estado]').forEach((s) => { s.hidden = s.dataset.xmEstado !== nome; });
                    const caixa = $(id);
                    const principal = caixa.querySelector('[data-xm-principal]');
                    const ocupado = nome === 'gerando' || nome === 'fila';
                    principal.hidden = nome === 'pronto' && m.dataset.viaFila !== '1';
                    principal.disabled = ocupado;
                    principal.querySelector('[data-xm-acao]').textContent = ocupado ? 'Gerando'
                        : nome === 'erro' ? 'Tentar de novo'
                        : nome === 'pronto' ? (escolhida(id)?.dataset.acaoPronta || 'Baixar')
                        : (escolhida(id)?.dataset.acao || 'Baixar');
                    principal.querySelector('[data-xm-gira]').hidden = !ocupado;
                    principal.querySelector('[data-xm-baixa]').hidden = ocupado || nome === 'erro';
                    caixa.querySelector('[data-xm-saida]').textContent = nome === 'escolha' ? 'Cancelar' : 'Fechar';
                }

                const senhaLigada = (id) => $(id + '-senha')?.getAttribute('aria-checked') === 'true';

                function pintarSenha(id) {
                    const m = corpo(id);
                    const oferece = !!m?.querySelector('[data-xm-senha-linha]') && escolhida(id)?.dataset.senha === '1';
                    const ligada = oferece && senhaLigada(id);
                    m?.querySelectorAll('[data-xm-senha-linha], [data-xm-sem-documento]').forEach((el) => { el.hidden = !oferece; });
                    m?.querySelectorAll('[data-xm-senha-valor], [data-xm-selo]').forEach((el) => { el.hidden = !ligada; });
                }

                function escolher(id) {
                    const m = corpo(id);
                    const opcao = escolhida(id);
                    if (!m || !opcao) return;
                    m.querySelector('[data-xm-chip]').textContent = opcao.dataset.chip;
                    m.querySelectorAll('[data-xm-arte]').forEach((a) => { a.hidden = a.dataset.xmArte !== opcao.dataset.arte; });
                    pintarSenha(id);
                    estado(id, 'escolha');
                }

                function abrir(id) {
                    const m = corpo(id);
                    if (!m) return window.modalPainel?.(id, true);
                    const emCurso = m.dataset.estado === 'fila' || m.dataset.estado === 'gerando' || (m.dataset.estado === 'pronto' && m.dataset.viaFila === '1');
                    nomear(id);
                    if (!emCurso) {
                        const lista = opcoes(id);
                        m.querySelector('[data-xm-opcoes]').hidden = lista.length + m.querySelectorAll('[data-xm-bloqueada]').length < 2;
                        if (!lista.some((o) => o.querySelector('input')?.checked)) { const r = lista[0]?.querySelector('input'); if (r) r.checked = true; }
                        const sw = $(id + '-senha');
                        if (sw && !sw.disabled) sw.setAttribute('aria-checked', lembrada() ? 'true' : 'false');
                        m.dataset.viaFila = '';
                        escolher(id);
                    }
                    window.modalPainel(id, true);
                }

                const fechar = (id) => window.modalPainel(id, false);

                function alternarSenha(id) {
                    const sw = $(id + '-senha');
                    if (!sw || sw.disabled) return;
                    const ligar = sw.getAttribute('aria-checked') !== 'true';
                    sw.setAttribute('aria-checked', ligar ? 'true' : 'false');
                    try { localStorage.setItem(CHAVE_SENHA, ligar ? '1' : '0'); } catch (e) {}
                    pintarSenha(id);
                }

                function copiar(id, botao) {
                    const rotulo = botao.querySelector('[data-xm-copiar]');
                    navigator.clipboard?.writeText(corpo(id)?.dataset.senhaDocumento || '').then(() => {
                        rotulo.textContent = 'Copiado';
                        setTimeout(() => { rotulo.textContent = 'Copiar'; }, 1600);
                    }, () => {});
                }

                function pronto(id, viaFila) {
                    const m = corpo(id);
                    if (!m) return;
                    m.dataset.viaFila = viaFila ? '1' : '';
                    m.querySelector('[data-xm-pronto-titulo]').textContent = viaFila ? 'Pronto em Meus Arquivos' : 'Arquivo baixado';
                    m.querySelector('[data-xm-meus-arquivos]').hidden = !viaFila;
                    m.querySelectorAll('[data-xm-pronto-senha]').forEach((el) => { el.hidden = !(senhaLigada(id) && escolhida(id)?.dataset.senha === '1'); });
                    estado(id, 'pronto');
                    rotuloGatilho(id, viaFila ? (escolhida(id)?.dataset.acaoPronta || null) : null);
                    if (!viaFila) {
                        setTimeout(() => {
                            const atual = corpo(id);
                            if (atual?.dataset.estado === 'pronto' && !atual.dataset.viaFila) { fechar(id); estado(id, 'escolha'); }
                        }, 1800);
                    }
                }

                function erro(id, texto) {
                    const m = corpo(id);
                    if (!m) return;
                    m.querySelector('[data-xm-erro]').textContent = texto || 'Não foi possível gerar o arquivo.';
                    rotuloGatilho(id, null);
                    estado(id, 'erro');
                }

                function andamento(id, feitos, total) {
                    const fila = corpo(id)?.querySelector('[data-xm-estado="fila"]');
                    if (!fila) return;
                    const fracao = total > 1 ? Math.min(1, feitos / total) : 0;
                    fila.querySelector('[data-xm-fila-titulo]').textContent = total > 1 ? 'Montando ' + feitos + ' de ' + total + ' PDFs' : 'Montando o arquivo';
                    fila.querySelector('.xm-barra').classList.toggle('xm-barra--solta', total <= 1);
                    fila.style.setProperty('--xm-progresso', Math.max(4, Math.round(fracao * 100)) + '%');
                    fila.style.setProperty('--aa-progresso', String(fracao));
                    rotuloGatilho(id, total > 1 ? 'Gerando ' + feitos + ' de ' + total : 'Gerando');
                }

                function vigiar(id, url) {
                    clearInterval(vigias[id]);
                    if (!url) return;
                    const ler = () => {
                        if (!$(id)) return clearInterval(vigias[id]);
                        json(url).then((s) => {
                            if (!s) return;
                            if (s.status === 'gerando') {
                                if (corpo(id)?.dataset.estado !== 'fila') estado(id, 'fila');
                                andamento(id, s.feitos || 0, s.total || 0);
                            } else if (s.status === 'pronto') {
                                clearInterval(vigias[id]);
                                const sw = $(id + '-senha');
                                if (sw && !sw.disabled) sw.setAttribute('aria-checked', s.senha ? 'true' : 'false');
                                pronto(id, true);
                            } else if (s.status === 'erro') {
                                clearInterval(vigias[id]);
                                erro(id, 'Não foi possível montar o arquivo. Tente de novo.');
                            }
                        }).catch(() => {});
                    };
                    vigias[id] = setInterval(ler, 2500);
                    ler();
                }

                function disparar(id, pedido) {
                    const caixa = $(id);
                    const opcao = escolhida(id);
                    if (!caixa || !opcao) return;
                    const config = {
                        button: caixa.querySelector('[data-xm-principal]'),
                        janela: false,
                        onDone: () => pronto(id, false),
                        onAviso: () => { estado(id, 'fila'); andamento(id, 0, 0); vigiar(id, opcao.dataset.situacao); },
                        onErro: (texto) => erro(id, texto),
                    };
                    estado(id, 'gerando');
                    const iniciou = pedido.form ? window.Downloads.form(pedido.form, config) : window.Downloads.download(pedido.url, config);
                    if (!iniciou) estado(id, 'escolha');
                }

                function baixar(id) {
                    if (corpo(id)?.dataset.estado === 'erro') return escolher(id);
                    escolhida(id)?.querySelector('[data-export-run]')?.click();
                }

                function iniciar(id) {
                    const opcao = opcoes(id).find((o) => o.dataset.situacao);
                    if (!opcao) return;
                    json(opcao.dataset.situacao).then((s) => {
                        if (s?.status !== 'gerando') return;
                        nomear(id);
                        opcao.querySelector('input').checked = true;
                        escolher(id);
                        vigiar(id, opcao.dataset.situacao);
                    }).catch(() => {});
                }

                return { abrir, fechar, escolher, alternarSenha, copiar, disparar, baixar, iniciar };
            })();
        }
    </script>
@endonce

<x-modal-painel :id="$id" rotulo="Gerar relatório" :titulo="$titulo" :subtitulo="$descricao" tamanho="pequena">
    <div class="xm" data-xm data-xm-id="{{ $id }}" data-estado="escolha" @if($senhaDocumento) data-senha-documento="{{ $senhaDocumento }}" @endif>
        <section data-xm-estado="escolha" class="xm">
            <div class="xm-ilustra" aria-hidden="true">
                <div class="xm-arte">
                    {{-- Miniatura da capa do relatório: o papel é branco nos dois temas, como o PDF. --}}
                    <svg data-xm-arte="documento" viewBox="0 0 150 140" fill="none">
                        <rect x="34" y="8" width="84" height="116" rx="7" fill="#fff" stroke="#102642" stroke-width="2" transform="rotate(-7 76 66)"/>
                        <rect x="40" y="6" width="84" height="116" rx="7" fill="#fff" stroke="#102642" stroke-width="2" transform="rotate(5 82 64)"/>
                        <rect x="36" y="10" width="84" height="116" rx="7" fill="#fff" stroke="#102642" stroke-width="2"/>
                        <rect x="45" y="20" width="40" height="6" rx="2" fill="#0e1a2b"/>
                        <rect x="45" y="30" width="24" height="3" rx="1.5" fill="#9aa8ba"/>
                        <rect x="100" y="19" width="12" height="12" rx="3" fill="#0e1a2b"/><circle cx="108" cy="22.5" r="1.8" fill="#f5b83d"/>
                        <rect x="45" y="42" width="66" height="20" rx="4" stroke="#d9e0e8" stroke-width="1.5"/>
                        <rect x="45" y="70" width="66" height="5" rx="1.5" fill="#2e8b57"/>
                        <path d="M45 85h66M45 94h66M45 103h44" stroke="#d9e0e8" stroke-width="3" stroke-linecap="round"/>
                    </svg>
                    <svg data-xm-arte="planilha" viewBox="0 0 150 140" fill="none" hidden>
                        <rect x="34" y="10" width="84" height="116" rx="7" fill="#fff" stroke="#102642" stroke-width="2" transform="rotate(-6 76 68)"/>
                        <rect x="36" y="12" width="84" height="116" rx="7" fill="#fff" stroke="#102642" stroke-width="2"/>
                        <rect x="44" y="22" width="68" height="12" rx="2" fill="#e2ebfa"/>
                        <path d="M44 34h68M44 48h68M44 62h68M44 76h68M44 90h68M44 104h68M66 22v94M89 22v94" stroke="#c8d2de" stroke-width="1.5"/>
                        <rect x="44" y="22" width="68" height="94" rx="2" stroke="#9aa8ba" stroke-width="1.5"/>
                        <rect x="68" y="50" width="19" height="10" rx="1.5" fill="#f5b83d"/>
                    </svg>
                    <span class="xm-selo" data-xm-selo hidden>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                    </span>
                </div>
                <span class="xm-chip" data-xm-chip></span>
            </div>

            <div class="xm-opcoes" data-xm-opcoes role="radiogroup" aria-label="Formato">
                {{ $slot }}
            </div>

            @if ($senha)
                <div class="xm-linha" data-xm-senha-linha hidden>
                    <span class="xm-icone" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg></span>
                    <label for="{{ $id }}-senha">Proteger com senha</label>
                    <button type="button" id="{{ $id }}-senha" class="xm-switch" role="switch" aria-checked="false"
                            @disabled(! $senhaDocumento) onclick="window.ExportMenu.alternarSenha('{{ $id }}')">
                        <span class="xm-switch__trilho"></span>
                    </button>
                </div>
                @if ($senhaDocumento)
                    <div class="xm-ok" data-xm-senha-valor hidden>
                        <div style="flex: 1; min-width: 0">
                            <span class="xm-senha">{{ $senhaDocumento }}</span>
                            <span style="display: block; font-size: 13px">{{ strlen($senhaDocumento) === 11 ? 'CPF' : 'CNPJ' }} da sua empresa</span>
                        </div>
                        <button type="button" class="xm-mini" onclick="window.ExportMenu.copiar('{{ $id }}', this)">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg>
                            <span data-xm-copiar>Copiar</span>
                        </button>
                    </div>
                @else
                    <p class="xm-aviso" data-xm-sem-documento hidden>
                        <span style="flex: 1">Sem CNPJ da empresa, sai sem senha.</span>
                        <a href="/app/minha-empresa" data-link onclick="window.modalPainel('{{ $id }}', false)">Cadastrar</a>
                    </p>
                @endif
            @endif
        </section>

        <section data-xm-estado="gerando" class="xm-estado" hidden role="status">
            <x-arquivo-andamento modo="baixar" :tamanho="56" />
            <p class="xm-titulo">Gerando o arquivo</p>
            <div class="xm-barra xm-barra--solta" aria-hidden="true"><span></span></div>
        </section>

        <section data-xm-estado="fila" class="xm-estado" hidden role="status">
            <x-arquivo-andamento modo="enviar" :tamanho="56" />
            <p class="xm-titulo" data-xm-fila-titulo>Montando o arquivo</p>
            <div class="xm-barra" aria-hidden="true"><span></span></div>
            <p class="xm-nota">Pode fechar. Fica em Meus Arquivos.</p>
        </section>

        <section data-xm-estado="pronto" class="xm" hidden role="status">
            <div class="xm-estado xm-estado--ok">
                <svg class="xm-check" width="60" height="60" viewBox="0 0 64 64" fill="none" aria-hidden="true"><circle cx="32" cy="32" r="29" fill="var(--ui-surface)" stroke="currentColor" stroke-width="3"/><path d="M20 33l8 8 16-17" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <p class="xm-titulo" data-xm-pronto-titulo>Arquivo baixado</p>
                <p class="xm-nota" data-xm-meus-arquivos hidden><a href="/app/arquivos" data-link onclick="window.modalPainel('{{ $id }}', false)">Abrir Meus Arquivos</a></p>
            </div>
            @if ($senhaDocumento)
                <p class="xm-nota" data-xm-pronto-senha hidden style="display: flex; align-items: center; justify-content: center; gap: 8px">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                    <span>Abre com <strong class="xm-senha" style="display: inline; font-size: 14px; color: var(--ui-text)">{{ $senhaDocumento }}</strong></span>
                </p>
            @endif
        </section>

        <section data-xm-estado="erro" class="xm-estado xm-estado--erro" hidden role="alert">
            <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 7v6M12 17h.01"/></svg>
            <p class="xm-titulo" data-xm-erro>Não foi possível gerar o arquivo.</p>
        </section>
    </div>

    <x-slot:rodape>
        <div class="flex items-center gap-2" data-xm-rodape>
            <x-botao-modal variante="saida" data-xm-saida onclick="window.ExportMenu.fechar('{{ $id }}')">Cancelar</x-botao-modal>
            <x-botao-modal data-xm-principal onclick="window.ExportMenu.baixar('{{ $id }}')" style="gap: 8px">
                <span data-xm-baixa style="display: inline-flex"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v11M7 10l5 5 5-5M5 20h14"/></svg></span>
                <span data-xm-gira class="xm-gira" hidden><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9"/></svg></span>
                <span data-xm-acao>Baixar</span>
            </x-botao-modal>
        </div>
    </x-slot:rodape>
</x-modal-painel>
<script>window.ExportMenu && window.ExportMenu.iniciar('{{ $id }}');</script>
