{{-- Painel de COBERTURA da CND Municipal — os DOIS caminhos de execução numa lista só.

     Partial autossuficiente (quem inclui não prepara variável nenhuma), como o do ONR: a mesma
     resposta serve a vitrine e qualquer tela que precise dizer "a sua cidade entra?" antes do
     pagamento.

     Fonte única: `CoberturaCndMunicipal`, que funde `CndMunicipalFonte::coberturaPorUf()` (provedor,
     72 municípios) com `CndMunicipalDiretaFonte::coberturaPorUf()` (integração própria na
     prefeitura, hoje Piumhi/MG) — as MESMAS funções que os `aplicavelPara()` consultam para decidir
     se rodam. Painel e motor não podem divergir: é o que impede a tela de vender o que o worker
     pula.

     🔴 As ABAS não são enfeite, são o mesmo motivo das do ONR (visualização × certidão): a cobertura
     de CPF é OUTRA e muito menor — 4 municípios contra 73 —, porque só 3 dos 77 endpoints do
     provedor têm `cpf` no contrato colado. Sem a aba, pessoa física via uma lista de 73 cidades que
     `aplicavelPara()` recusa em quase todas.

     🔴 A lista vai como JSON e o DOM nasce no clique: são 73 chips hoje, mas o mapa cresce por
     config e o painel não pode passar a pesar em TODA carga da página por causa de quem não o abre.

     z-index e max-height INLINE: `z-[80]`/`max-h-*` são classes arbitrárias que o Tailwind v4 não
     emite se não existiam no source no build. Cor em hex pelo mesmo motivo (v4 compila oklch). --}}
@php
    $cndResumo = \App\Services\Consultas\Cobertura\CoberturaCndMunicipal::resumo();
    $cndPayload = ['ufs' => []];

    foreach (\App\Services\Consultas\Cobertura\CoberturaCndMunicipal::porUf() as $uf => $cidades) {
        $cndPayload['ufs'][$uf] = [
            // Nome por extenso viaja junto porque quem procura pensa "Minas Gerais", não "MG" —
            // mesmo padrão do painel do ONR. Custa ~300 bytes no payload inteiro.
            'n' => \App\Support\Uf::nome($uf),
            'm' => array_map(fn ($c) => [
                'c' => $c['cidade'],
                'e' => $c['estado'],
                'o' => $c['origem'],
                'pf' => $c['pf'],
            ], $cidades),
        ];
    }
@endphp
{{-- Chrome canônico (`x-modal-painel`): faixa navy, folha no celular, corpo rolável, rodapé fixo.

     🔴 `:fundo="false"` + `onclick` PRÓPRIO: este painel abre POR CIMA de outro modal (a vitrine e
     o card da fonte), e sem `stopPropagation` no nó raiz um clique aqui dentro fecharia os dois —
     no card da fonte ele ainda MARCARIA a consulta, porque o clique nasce dentro do `<label>`. --}}
<x-modal-painel id="cobertura-cnd-municipal-modal" titulo="Cobertura da CND Municipal" largura="42rem" :z="80"
                :fundo="false" fechar="window.fecharCoberturaCndMunicipal && window.fecharCoberturaCndMunicipal()"
                onclick="event.stopPropagation(); if (event.target === event.currentTarget) { window.fecharCoberturaCndMunicipal && window.fecharCoberturaCndMunicipal() }">
    <x-slot:subtitulo><span id="cobertura-cnd-municipal-contador" class="font-semibold">{{ $cndResumo['municipios'] }}</span>
        <span id="cobertura-cnd-municipal-rotulo">municípios</span> · <span id="cobertura-cnd-municipal-ufs">{{ $cndResumo['ufs'] }}</span> UFs</x-slot:subtitulo>

    <x-slot:corpo>

            {{-- A pegadinha que decide a compra, em âmbar e ACIMA da lista (no rodapé cinza ninguém
                 lê antes de procurar e não achar): a cidade é a da SEDE do consultado, que vem do
                 cadastro, e a cobertura de CPF é uma fração da de CNPJ. --}}
            <div class="border-b border-gray-200 px-4 py-2.5">
                <p class="text-sm leading-relaxed" style="color: var(--ui-tint-amber-text)">
                    <strong>O município é o da sede do consultado</strong>, lido do cadastro dele — não
                    é escolhido no pedido. Fora desta lista a consulta devolve indisponível e <strong>não
                    cobra</strong>. Para CPF a cobertura é outra: troque a aba antes de concluir que a
                    cidade está fora.
                </p>
            </div>

            {{-- Abas por tipo de pessoa + busca. A aba existe porque as duas coberturas divergem em
                 quase uma ordem de grandeza; sem ela o painel responderia pela metade. --}}
            <div class="border-b border-gray-200 px-4 py-2.5">
                <div class="mb-2 flex gap-1.5">
                    <button type="button" data-tipo="PJ"
                            onclick="event.stopPropagation();window.trocarCoberturaCndMunicipal&&window.trocarCoberturaCndMunicipal('PJ')"
                            class="cobertura-cnd-aba flex-1 rounded border px-3 py-2 text-left text-sm leading-tight">
                        <span class="block font-semibold">CNPJ</span>
                        <span class="block text-sm opacity-75">{{ $cndResumo['municipios'] }} municípios</span>
                    </button>
                    <button type="button" data-tipo="PF"
                            onclick="event.stopPropagation();window.trocarCoberturaCndMunicipal&&window.trocarCoberturaCndMunicipal('PF')"
                            class="cobertura-cnd-aba flex-1 rounded border px-3 py-2 text-left text-sm leading-tight">
                        <span class="block font-semibold">CPF</span>
                        <span class="block text-sm opacity-75">{{ $cndResumo['pf'] }} municípios</span>
                    </button>
                </div>
                <div class="relative">
                    <svg class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M11 18a7 7 0 110-14 7 7 0 010 14z"/>
                    </svg>
                    <input type="search" id="cobertura-cnd-municipal-busca" autocomplete="off"
                           placeholder="Buscar município ou UF (ex.: Piumhi, Uberlândia, BA)…"
                           oninput="window.filtrarCoberturaCndMunicipal&&window.filtrarCoberturaCndMunicipal(this.value)"
                           class="w-full rounded border border-gray-300 py-1.5 pl-8 pr-3 text-sm text-gray-800 placeholder-gray-400"
                           style="outline:none">
                </div>

                {{-- Legenda em UMA linha, e só com os pontos que EXISTEM na cobertura de hoje.
                     Como três parágrafos ela ocupava quatro linhas em 390px e empurrava a lista —
                     o produto do painel — para duas UFs visíveis. A frase inteira de cada estado
                     continua no `title` daqui e no `title` de cada chip da lista. --}}
                <p class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-gray-500">
                    @if($cndResumo['fora_do_ar'] > 0)
                        <span class="inline-flex items-center gap-1.5" title="A origem destes municípios está fora do ar. A consulta fica indisponível e nada é cobrado.">
                            <span class="inline-block h-2 w-2 flex-shrink-0 rounded-full" style="background-color:#f59e0b"></span>
                            {{ $cndResumo['fora_do_ar'] }} fora do ar
                        </span>
                    @endif
                    @if($cndResumo['requer_im'] > 0)
                        <span class="inline-flex items-center gap-1.5" title="Estas prefeituras exigem a inscrição municipal cadastrada na ficha do consultado. Sem ela, nada é cobrado.">
                            <span class="inline-block h-2 w-2 flex-shrink-0 rounded-full" style="background-color:#2563eb"></span>
                            {{ $cndResumo['requer_im'] }} exige inscrição municipal
                        </span>
                    @endif
                    @if($cndResumo['direta'] > 0)
                        {{-- Por que o comprador vê isto, se o fornecedor é assunto nosso: nestes
                             municípios a certidão sai do sistema da PRÓPRIA prefeitura, então o PDF
                             é o documento oficial dela — é isso que ele leva ao cartório ou à
                             licitação. --}}
                        <span class="inline-flex items-center gap-1.5" title="Emitida direto no sistema da prefeitura, fora da cobertura do provedor: o PDF é o documento oficial dela, com chave de autenticidade e QR de validação.">
                            <span class="inline-block h-2 w-2 flex-shrink-0 rounded-full" style="background-color:#059669"></span>
                            {{ $cndResumo['direta'] }} direto na prefeitura
                        </span>
                    @endif
                </p>
            </div>

            {{-- Lista montada pelo JS a partir do payload. --}}
            <div id="cobertura-cnd-municipal-lista" class="flex-1 overflow-y-auto px-4 py-3" style="min-height:0"></div>

            {{-- Rodapé --}}
    </x-slot:corpo>

    <x-slot:rodape>
        <p class="text-sm leading-relaxed text-gray-500">
            A cobertura é parcial e muda sem aviso na origem. Fora desta lista, nada é cobrado.
        </p>
        <x-acoes-modal fechar="event.stopPropagation(); window.fecharCoberturaCndMunicipal && window.fecharCoberturaCndMunicipal()"
                       rotulo-cancelar="Fechar" class="justify-end mt-2" />
    </x-slot:rodape>
</x-modal-painel>
<script type="application/json" id="cobertura-cnd-municipal-dados">@json($cndPayload)</script>
<script>
    // Handlers globais (onclick inline no card): padrão cache-robusto do DS — funcionam mesmo se o
    // JS da página falhar e sobrevivem à re-navegação SPA sem religar listener.
    (function () {
        var dados = null;
        var tipo = 'PJ';
        var termo = '';

        function carregar() {
            if (dados) return dados;
            try { dados = JSON.parse(document.getElementById('cobertura-cnd-municipal-dados').textContent); }
            catch (e) { dados = { ufs: {} }; }
            return dados;
        }

        function semAcento(texto) {
            return String(texto || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
        }

        // 3 estados, cada um com cor inline por token `--ui-*` (Tailwind v4 compila cor em oklch —
        // regra do design system). Token, não hex: o tema escuro troca o valor.
        var ESTILOS = {
            fora_do_ar: { bg: 'var(--ui-tint-amber-bg)', fg: 'var(--ui-tint-amber-text)', br: 'var(--ui-tint-amber-border)', ponto: '#f59e0b',
                dica: 'A origem deste município está fora do ar. A consulta fica indisponível e nada é cobrado.' },
            requer_im: { bg: 'var(--ui-tint-action-bg)', fg: 'var(--ui-tint-action-text)', br: 'var(--ui-tint-action-border)', ponto: '#2563eb',
                dica: 'Esta prefeitura exige a inscrição municipal. Cadastre a IM na ficha do consultado — sem ela, nada é cobrado.' },
            disponivel: { bg: 'var(--ui-surface-muted)', fg: 'var(--ui-text-soft)', br: 'var(--ui-border-soft)', ponto: null, dica: null },
        };
        var VERDE = { bg: 'var(--ui-tint-green-bg)', fg: 'var(--ui-tint-green-text)', br: 'var(--ui-tint-green-border)', ponto: '#059669',
            dica: 'Emitida direto no sistema da prefeitura: o PDF é o documento oficial dela, com chave de autenticidade e QR de validação.' };

        function chip(item) {
            // A origem DIRETA vence o estilo do estado: ela só existe em município disponível, e é a
            // informação que o comprador não tem de nenhuma outra forma.
            var estilo = item.o === 'direta' ? VERDE : (ESTILOS[item.e] || ESTILOS.disponivel);
            var el = document.createElement('span');
            el.className = 'cobertura-cidade inline-flex items-center gap-1 rounded border px-2.5 py-1.5 text-sm leading-tight';
            el.style.backgroundColor = estilo.bg;
            el.style.color = estilo.fg;
            el.style.borderColor = estilo.br;
            if (estilo.dica) el.title = estilo.dica;
            if (estilo.ponto) {
                var p = document.createElement('span');
                p.className = 'inline-block h-1.5 w-1.5 flex-shrink-0 rounded-full';
                p.style.backgroundColor = estilo.ponto;
                el.appendChild(p);
            }
            el.appendChild(document.createTextNode(item.c));
            return el;
        }

        function desenhar() {
            var lista = document.getElementById('cobertura-cnd-municipal-lista');
            if (!lista) return;
            lista.textContent = '';

            var ufs = carregar().ufs;
            var alvo = semAcento(termo);
            var visiveis = 0, ufsVisiveis = 0;

            Object.keys(ufs).sort().forEach(function (uf) {
                var bloco = ufs[uf];
                var itens = bloco.m.filter(function (m) {
                    if (tipo === 'PF' && !m.pf) return false;
                    if (alvo === '') return true;
                    return semAcento(m.c).indexOf(alvo) !== -1
                        || semAcento(uf).indexOf(alvo) !== -1
                        || semAcento(bloco.n).indexOf(alvo) !== -1;
                });
                if (itens.length === 0) return;

                var grupo = document.createElement('div');
                grupo.className = 'cobertura-uf mb-3';
                grupo.setAttribute('data-uf', uf);

                var titulo = document.createElement('p');
                titulo.className = 'mb-1.5 flex items-baseline gap-1.5';
                titulo.innerHTML = '<span class="text-sm font-bold text-gray-700"></span>'
                    + '<span class="text-sm text-gray-500"></span>'
                    + '<span class="cobertura-uf-contagem text-sm tabular-nums text-gray-500"></span>';
                titulo.children[0].textContent = uf;
                titulo.children[1].textContent = bloco.n;
                titulo.children[2].textContent = itens.length;
                grupo.appendChild(titulo);

                var chips = document.createElement('div');
                chips.className = 'flex flex-wrap gap-1.5';
                itens.forEach(function (m) { chips.appendChild(chip(m)); });
                grupo.appendChild(chips);

                lista.appendChild(grupo);
                visiveis += itens.length;
                ufsVisiveis++;
            });

            if (visiveis === 0) {
                var vazio = document.createElement('p');
                vazio.className = 'py-6 text-center text-sm text-gray-500';
                vazio.innerHTML = 'Nenhum município encontrado.<br><span class="text-sm">'
                    + 'Consultado fora da lista devolve indisponível, sem cobrança.</span>';
                lista.appendChild(vazio);
            }

            var contador = document.getElementById('cobertura-cnd-municipal-contador');
            if (contador) contador.textContent = visiveis;
            var ufsEl = document.getElementById('cobertura-cnd-municipal-ufs');
            if (ufsEl) ufsEl.textContent = ufsVisiveis;
            var rotulo = document.getElementById('cobertura-cnd-municipal-rotulo');
            if (rotulo) rotulo.textContent = termo === '' ? 'municípios' : 'municípios listados';

            document.querySelectorAll('.cobertura-cnd-aba').forEach(function (aba) {
                var ativa = aba.getAttribute('data-tipo') === tipo;
                aba.style.backgroundColor = ativa ? 'var(--ui-action-solido)' : 'var(--ui-surface)';
                aba.style.color = ativa ? '#ffffff' : 'var(--ui-text-soft)';
                aba.style.borderColor = ativa ? 'var(--ui-action-solido)' : 'var(--ui-border)';
                aba.setAttribute('aria-pressed', ativa ? 'true' : 'false');
            });
        }

        window.abrirCoberturaCndMunicipal = function (tipoInicial) {
            var m = document.getElementById('cobertura-cnd-municipal-modal');
            if (!m) return;
            // O card já sabe se o alvo é PF: abrir na aba errada faria pessoa física ver 73
            // municípios e concluir que a cidade dela entra.
            tipo = String(tipoInicial || '').toUpperCase() === 'PF' ? 'PF' : 'PJ';
            termo = '';
            window.modalPainel('cobertura-cnd-municipal-modal', true);
            desenhar();
            var busca = document.getElementById('cobertura-cnd-municipal-busca');
            if (busca) { busca.value = ''; busca.focus(); }
        };
        window.fecharCoberturaCndMunicipal = function () {
            var m = document.getElementById('cobertura-cnd-municipal-modal');
            if (!m) return;
            window.modalPainel('cobertura-cnd-municipal-modal', false);
        };
        window.trocarCoberturaCndMunicipal = function (novo) {
            tipo = String(novo || '').toUpperCase() === 'PF' ? 'PF' : 'PJ';
            desenhar();
        };
        window.filtrarCoberturaCndMunicipal = function (valor) {
            termo = String(valor || '');
            desenhar();
        };

        if (!window.__coberturaCndMunicipalEsc) {
            window.__coberturaCndMunicipalEsc = true;
            document.addEventListener('keydown', function (e) {
                if (e.key !== 'Escape') return;
                var m = document.getElementById('cobertura-cnd-municipal-modal');
                if (m && !m.classList.contains('hidden')) window.fecharCoberturaCndMunicipal();
            });
        }
    })();
</script>
