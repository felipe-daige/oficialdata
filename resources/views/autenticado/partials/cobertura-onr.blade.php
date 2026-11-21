{{-- Painel de COBERTURA do ONR/RI Digital (visualização de matrícula × certidão de inteiro teor).
     Partial porque duas telas precisam da mesma resposta: a vitrine (`/app/consultas`, antes de
     pagar) e o `/app/status` (quando o pedido não sai). Autossuficiente — quem inclui não prepara
     variável nenhuma.

     Fonte: `CoberturaOnr`, snapshot medido na cascata pública do portal (`onr:medir-cobertura`).
     A data da medição fica À VISTA no rodapé: cobertura sem data é promessa sem lastro, e mapa
     hardcoded apodrece em silêncio — foi assim que a CND Municipal perdeu 7 municípios.

     🔴 A lista vai como JSON e o DOM é montado no clique. Em chips prontos seriam 3.347 elementos
     (~670 KB) somados a TODA carga de duas páginas, para um painel que a maioria não abre; o JSON
     equivalente tem 47 KB e só vira DOM quando alguém pergunta. Os municípios só da certidão
     viajam separados (`c`), sem repetir os que as duas cobrem.

     z-index e max-height INLINE: `z-[80]`/`max-h-*` são classes arbitrárias que o Tailwind v4 não
     emite se não existiam no source no build. Cor em hex pelo mesmo motivo (v4 compila oklch). --}}
@php
    $onrResumo = \App\Services\Consultas\Cartorio\CoberturaOnr::resumo();
    $onrMatricula = \App\Services\Consultas\Cartorio\CoberturaOnr::municipiosPorUf('matricula');
    $onrCertidao = \App\Services\Consultas\Cartorio\CoberturaOnr::municipiosPorUf('certidao');
    $onrPayload = ['ufs' => []];

    // UNIÃO das duas medições, não só a da certidão: medição parcial (`--servico=matricula`, ou uma
    // UF cuja certidão falhou e manteve a medição anterior) deixa UF presente num serviço e ausente
    // no outro. Iterando só um deles, o painel abria vazio enquanto o chip do card ainda anunciava
    // os municípios do snapshot.
    foreach (array_unique(array_merge(array_keys($onrMatricula), array_keys($onrCertidao))) as $uf) {
        $daMatricula = $onrMatricula[$uf] ?? [];
        $onrPayload['ufs'][$uf] = [
            'm' => array_values($daMatricula),
            'c' => array_values(array_diff($onrCertidao[$uf] ?? [], $daMatricula)),
            // Nome por extenso viaja junto porque a linha da UF passou a exibi-lo (padrão do painel
            // da prévia): quem procura pensa "Bahia", não "BA". Custa ~200 bytes no payload inteiro.
            'n' => \App\Support\Uf::nome($uf),
        ];
    }

    // Quantos cartórios cada município tem — SÓ onde há mais de um.
    //
    // Por que só ali: medido em 2026-08-20, 94,7% dos 3.369 municípios têm UM cartório, e o nome
    // dele é "01º RI - <MUNICÍPIO> - <UF>". Anunciar isso em toda linha triplicaria a lista para
    // repetir o nome que já está no chip. Os 178 municípios com 2+ são outra história: o pedido
    // EXIGE o número do cartório (`RegistradoresCertidaoFonte` bloqueia sem ele) e o emolumento é
    // fixado por lei, não estornável depois de protocolado — em São Paulo são 18 RIs, no Rio 12.
    // É exatamente onde o painel calava sobre o que o usuário precisa preencher.
    //
    // Só a CONTAGEM viaja no HTML (~1 KB para 178 entradas). O rol nominal vem por UF em
    // `app/bens/cartorios/{uf}`, a mesma rota sob demanda que o painel da prévia já consome.
    $onrMultiplos = [];
    foreach (\App\Services\Consultas\Cartorio\CoberturaOnr::cartoriosDados()['ufs'] as $uf => $bloco) {
        foreach ((array) ($bloco['municipios'] ?? []) as $municipio => $cartorios) {
            if (count((array) $cartorios) > 1) {
                $onrMultiplos[$uf][mb_strtoupper((string) $municipio)] = count((array) $cartorios);
            }
        }
    }

    // UF que a matrícula não alcança em nenhum município aparece primeiro: é a diferença que muda
    // a escolha do documento (no Amapá, 14 dos 15 municípios só existem na certidão).
    uasort($onrPayload['ufs'], fn ($a, $b) => count($b['c']) <=> count($a['c']));
@endphp
{{-- Chrome canônico (`x-modal-painel`): faixa navy, folha no celular, corpo rolável, rodapé fixo.

     🔴 `:fundo="false"` + `onclick` PRÓPRIO: este painel abre POR CIMA de outro modal (a vitrine e
     o card da fonte), e sem `stopPropagation` no nó raiz um clique aqui dentro fecharia os dois —
     no card da fonte ele ainda MARCARIA a consulta, porque o clique nasce dentro do `<label>`. --}}
<x-modal-painel id="cobertura-registro-imoveis-modal" titulo="Cobertura dos cartórios" largura="42rem" :z="80"
                :fundo="false" fechar="window.fecharCoberturaOnr && window.fecharCoberturaOnr()"
                onclick="event.stopPropagation(); if (event.target === event.currentTarget) { window.fecharCoberturaOnr && window.fecharCoberturaOnr() }">
    <x-slot:subtitulo><span id="cobertura-registro-imoveis-contador" class="font-semibold">{{ number_format($onrResumo['certidao']['municipios'], 0, ',', '.') }}</span>
        <span id="cobertura-registro-imoveis-contador-rotulo">municípios</span> · <span id="cobertura-registro-imoveis-ufs">{{ $onrResumo['certidao']['ufs'] }}</span> UFs</x-slot:subtitulo>

    <x-slot:corpo>

            {{-- A pergunta que traz o usuário até aqui é "e o MEU município?" — e a resposta tem uma
                 pegadinha: o município é o do cartório, não o do imóvel. Isso vinha em cinza no
                 rodapé, onde ninguém lia antes de procurar e não achar. Sobe para cá, em âmbar,
                 como no painel da prévia. --}}
            <div class="border-b border-gray-200 px-4 py-2.5">
                <p class="text-sm leading-relaxed" style="color: var(--ui-tint-amber-text)">
                    <strong>O município é o do cartório, não o do imóvel.</strong> Procure pela
                    serventia onde a matrícula está registrada — imóvel de distrito ou de município
                    novo costuma estar no cartório da comarca vizinha.
                </p>
                {{-- Sem repetir os números de `so_certidao`/`ufs_divergentes`: a legenda logo abaixo
                     das abas já os dá, e ali eles aparecem junto do ponto roxo que explicam. --}}
                <p class="mt-1.5 text-sm leading-relaxed text-gray-600">
                    Abra um estado para ver os <strong class="text-gray-800">municípios atendidos</strong>.
                    <strong class="text-gray-800">Visualização</strong> e
                    <strong class="text-gray-800">certidão de inteiro teor</strong> têm coberturas
                    diferentes — troque a aba antes de concluir que o município está fora.
                </p>
            </div>

            {{-- Seletor de documento + busca. O seletor não é enfeite: as duas coberturas são
                 DIFERENTES (257 municípios em 17 UFs só emitem certidão), e sem ele o painel
                 responderia pela metade. --}}
            <div class="border-b border-gray-200 px-4 py-2.5">
                <div class="mb-2 flex gap-1.5">
                    <button type="button" data-servico="matricula"
                            onclick="event.stopPropagation();window.trocarCoberturaOnr&&window.trocarCoberturaOnr('matricula')"
                            class="cobertura-registro-imoveis-aba flex-1 rounded border px-3 py-2 text-left text-sm leading-tight">
                        <span class="block font-semibold">Visualização da matrícula</span>
                        <span class="block text-sm opacity-75">{{ number_format($onrResumo['matricula']['municipios'], 0, ',', '.') }} municípios</span>
                    </button>
                    <button type="button" data-servico="certidao"
                            onclick="event.stopPropagation();window.trocarCoberturaOnr&&window.trocarCoberturaOnr('certidao')"
                            class="cobertura-registro-imoveis-aba flex-1 rounded border px-3 py-2 text-left text-sm leading-tight">
                        <span class="block font-semibold">Certidão de inteiro teor</span>
                        <span class="block text-sm opacity-75">{{ number_format($onrResumo['certidao']['municipios'], 0, ',', '.') }} municípios</span>
                    </button>
                </div>
                <div class="relative">
                    <svg class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M11 18a7 7 0 110-14 7 7 0 010 14z"/>
                    </svg>
                    <input type="search" id="cobertura-registro-imoveis-busca" autocomplete="off"
                           placeholder="Buscar município ou UF (ex.: Macapá, Taquaritinga, BA)…"
                           oninput="window.filtrarCoberturaOnr&&window.filtrarCoberturaOnr(this.value)"
                           class="w-full rounded border border-gray-300 py-1.5 pl-8 pr-3 text-sm text-gray-800 placeholder-gray-400"
                           style="outline:none">
                </div>
                <p id="cobertura-registro-imoveis-legenda" class="mt-2 hidden items-center gap-1.5 text-sm text-gray-500">
                    <span class="inline-block h-2 w-2 flex-shrink-0 rounded-full" style="background-color:#7c3aed"></span>
                    <span>{{ $onrResumo['so_certidao'] }} municípios (em {{ $onrResumo['ufs_divergentes'] }} UFs) emitem certidão mas não oferecem visualização</span>
                </p>
            </div>

            {{-- Lista montada pelo JS: UF fechada mostra só a contagem; a busca abre direto no que
                 casou. Rolar 3.347 chips abertos não é navegar, é procurar. --}}
            <div id="cobertura-registro-imoveis-lista" class="flex-1 overflow-y-auto px-4 py-3" style="min-height:0"></div>

            {{-- Rodapé --}}
    </x-slot:corpo>

    <x-slot:rodape>
        <p class="text-sm leading-relaxed text-gray-500">
            O município é o do <strong class="font-semibold text-gray-700">cartório</strong> onde a matrícula está registrada, que pode não ser o do imóvel.
            Medido no portal do serviço de registro de imóveis em {{ $onrResumo['medido_em'] !== '' ? \Illuminate\Support\Carbon::parse($onrResumo['medido_em'])->format('d/m/Y') : '—' }}.
        </p>
        <x-acoes-modal fechar="event.stopPropagation(); window.fecharCoberturaOnr && window.fecharCoberturaOnr()"
                       rotulo-cancelar="Fechar" class="justify-end mt-2" />
    </x-slot:rodape>
</x-modal-painel>
<script type="application/json" id="cobertura-registro-imoveis-dados">@json($onrPayload)</script>
{{-- Separado do payload principal: municípios com mais de um cartório (chave = UF → MUNICÍPIO →
     quantidade). Fica fora de `$onrPayload` porque este mapa é por MUNICÍPIO e aquele é por UF —
     misturar faria a estrutura carregar duas semânticas. --}}
<script type="application/json" id="cobertura-registro-imoveis-multiplos">@json($onrMultiplos)</script>
<script type="application/json" id="cobertura-registro-imoveis-rota-cartorios">@json(url('/app/bens/cartorios'))</script>
<script>
    // Handlers globais (onclick inline no chip): mesmo padrão cache-robusto dos outros painéis —
    // funcionam sem o JS da página e sobrevivem à re-navegação SPA sem religar listener.
    (function () {
        var dados = null;
        var servico = 'certidao';
        var termo = '';

        function carregar() {
            if (dados) return dados;
            var tag = document.getElementById('cobertura-registro-imoveis-dados');
            try { dados = JSON.parse(tag.textContent); } catch (e) { dados = { ufs: {} }; }
            return dados;
        }

        function semAcento(texto) {
            return String(texto || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
        }

        // Municípios da UF no serviço escolhido. `c` (só certidão) entra marcado — é a informação
        // que faz o usuário trocar de documento em vez de desistir da consulta.
        function municipiosDa(uf) {
            var bloco = carregar().ufs[uf] || { m: [], c: [] };
            var lista = bloco.m.map(function (nome) { return { nome: nome, soCertidao: false }; });

            if (servico === 'certidao') {
                lista = lista.concat(bloco.c.map(function (nome) { return { nome: nome, soCertidao: true }; }));
                lista.sort(function (a, b) { return a.nome.localeCompare(b.nome, 'pt-BR'); });
            }

            return lista;
        }

        // Municípios com MAIS DE UM cartório (UF → MUNICÍPIO → quantidade). Só eles: em 94,7% dos
        // municípios existe um só, e o nome dele repete o do município.
        var multiplos = null;
        function carregarMultiplos() {
            if (multiplos) return multiplos;
            var tag = document.getElementById('cobertura-registro-imoveis-multiplos');
            try { multiplos = JSON.parse(tag.textContent); } catch (e) { multiplos = {}; }
            return multiplos;
        }

        function quantosCartorios(uf, municipio) {
            var daUf = carregarMultiplos()[uf];
            return (daUf && daUf[String(municipio).toUpperCase()]) || 1;
        }

        // Rol nominal por UF, buscado só quando alguém abre um município com 2+ cartórios.
        // Guardado em memória: reabrir não repete a requisição, e o objeto morre com a view (o
        // snapshot muda quando a varredura roda).
        var rolPorUf = {};
        function buscarRol(uf) {
            if (rolPorUf[uf]) return Promise.resolve(rolPorUf[uf]);
            var base = '';
            try { base = JSON.parse(document.getElementById('cobertura-registro-imoveis-rota-cartorios').textContent); } catch (e) { base = ''; }
            if (!base) return Promise.resolve(null);
            return fetch(base + '/' + uf, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (d) {
                    if (!d || !d.municipios) return null;
                    var mapa = {};
                    d.municipios.forEach(function (m) { mapa[String(m.municipio).toUpperCase()] = m.cartorios || []; });
                    rolPorUf[uf] = mapa;
                    return mapa;
                })
                // Falha de rede não pode derrubar o painel: a contagem no chip continua de pé e é
                // ela que resolve o essencial ("aqui você precisa escolher").
                .catch(function () { return null; });
        }

        function chip(item, uf) {
            var quantos = quantosCartorios(uf, item.nome);

            var el = document.createElement('span');
            el.className = 'inline-flex items-center gap-1 rounded border px-2.5 py-1.5 text-sm leading-tight';
            // Hex inline: Tailwind v4 compila cor em oklch e classes arbitrárias não existem no
            // CSS buildado — regra do design system.
            el.style.cssText = item.soCertidao
                ? 'background-color:var(--ui-tint-purple-bg);color:var(--ui-tint-purple-text);border-color:var(--ui-tint-purple-border)'
                : 'background-color:var(--ui-surface-muted);color:var(--ui-text-soft);border-color:var(--ui-border-soft)';
            if (item.soCertidao) {
                var ponto = document.createElement('span');
                ponto.className = 'inline-block h-1.5 w-1.5 flex-shrink-0 rounded-full';
                ponto.style.backgroundColor = '#7c3aed';
                ponto.title = 'Só na certidão de inteiro teor';
                el.appendChild(ponto);
            }
            el.appendChild(document.createTextNode(item.nome));

            if (quantos <= 1) return el;

            // 2+ cartórios: o chip vira botão e anuncia quantos. É aqui que o pedido trava — o
            // número do cartório é obrigatório e o emolumento não é estornável.
            el.style.cursor = 'pointer';
            el.setAttribute('role', 'button');
            el.setAttribute('tabindex', '0');
            el.title = quantos + ' cartórios neste município — clique para ver quais';

            var contador = document.createElement('span');
            contador.className = 'ml-0.5 rounded px-1 font-semibold';
            contador.style.cssText = 'background-color:var(--ui-action-solido);color:#ffffff';
            contador.textContent = quantos;
            el.appendChild(contador);

            var caixaRol = document.createElement('span');
            caixaRol.className = 'hidden w-full';

            var aberto = false;
            var alternar = function (e) {
                e.preventDefault();
                e.stopPropagation();
                aberto = !aberto;
                if (!aberto) { caixaRol.className = 'hidden w-full'; return; }
                caixaRol.className = 'mt-1 block w-full rounded border border-gray-200 bg-white px-3 py-2 text-sm leading-relaxed text-gray-600';
                caixaRol.textContent = 'Carregando…';
                buscarRol(uf).then(function (mapa) {
                    var lista = mapa && mapa[String(item.nome).toUpperCase()];
                    if (!lista || !lista.length) {
                        caixaRol.textContent = 'Rol desta UF ainda não medido. São ' + quantos
                            + ' cartórios — confirme o número no portal do serviço de registro de imóveis antes de pedir.';
                        return;
                    }
                    caixaRol.textContent = '';
                    var titulo = document.createElement('span');
                    titulo.className = 'mb-1 block font-semibold text-gray-700';
                    titulo.textContent = lista.length + ' cartórios em ' + item.nome + ':';
                    caixaRol.appendChild(titulo);
                    lista.forEach(function (nome) {
                        var li = document.createElement('span');
                        li.className = 'block';
                        li.textContent = '· ' + nome;
                        caixaRol.appendChild(li);
                    });
                    // 🔴 Nem todo RI emite inteiro teor (a tabela marca `INATIVO P/ ESSE CARTÓRIO`).
                    // Sem esta ressalva, trocaríamos "não sei qual" por "escolhi um que não emite".
                    var nota = document.createElement('span');
                    nota.className = 'mt-1 block';
                    nota.style.color = 'var(--ui-tint-amber-text)';
                    nota.textContent = 'Nem todos emitem inteiro teor — o valor é confirmado ao pedir.';
                    caixaRol.appendChild(nota);
                });
            };
            el.addEventListener('click', alternar);
            el.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') { alternar(e); }
            });

            // Envelope para o rol nascer abaixo do chip sem quebrar o `flex-wrap` dos irmãos.
            // `items-start` é obrigatório: sem ele o `flex-col` estica os filhos à largura da
            // coluna e o chip — que deve medir o próprio texto — vira uma faixa cinza atravessada.
            var envelope = document.createElement('span');
            envelope.className = 'inline-flex flex-col items-start';
            envelope.appendChild(el);
            envelope.appendChild(caixaRol);
            return envelope;
        }

        function desenhar() {
            var lista = document.getElementById('cobertura-registro-imoveis-lista');
            if (!lista) return;
            lista.textContent = '';

            var alvo = semAcento(termo);
            var totalMunicipios = 0;
            var totalUfs = 0;
            var ufsComResultado = [];

            Object.keys(carregar().ufs).forEach(function (uf) {
                var itens = municipiosDa(uf);
                var casaUf = alvo !== '' && semAcento(uf).indexOf(alvo) === 0;
                var filtrados = (alvo === '' || casaUf)
                    ? itens
                    : itens.filter(function (i) { return semAcento(i.nome).indexOf(alvo) !== -1; });

                if (filtrados.length === 0) return;
                totalMunicipios += filtrados.length;
                totalUfs++;
                ufsComResultado.push({ uf: uf, nome: (carregar().ufs[uf] || {}).n, itens: filtrados, todos: itens.length });
            });

            // Linha de UF no MESMO padrão do painel da prévia (`cobertura-previa-imoveis`): chip da
            // sigla + nome por extenso + sub-linha de contagem, separadas por divisória, com a
            // linha inteira clicável. Antes eram sigla e número em corpo 10px, sem nome de estado
            // e sem divisória — a lista lia como despejo de dados, não como algo navegável.
            //
            // As classes são exatamente as do painel da prévia, de propósito: o Tailwind v4 só
            // emite no CSS o que existe no SOURCE, e classe que só aparece dentro de string JS não
            // é vista pelo scanner. Reusar as da prévia (que estão em HTML Blade) garante que
            // saíram no build.
            var ul = document.createElement('ul');
            ul.className = 'divide-y divide-gray-200';

            ufsComResultado.forEach(function (grupo) {
                var li = document.createElement('li');
                li.className = 'py-1';

                var soCertidao = grupo.itens.filter(function (i) { return i.soCertidao; }).length;
                var caixa = document.createElement('div');
                caixa.className = 'flex flex-wrap gap-1 px-1 pb-2 pl-10';

                // Busca aberta, UF fechada por padrão: com 27 estados a lista inteira aberta é uma
                // rolagem de 3 mil chips, e quem procura já digitou o nome.
                var aberto = alvo !== '';

                var cabecalho = document.createElement('button');
                cabecalho.type = 'button';
                cabecalho.className = 'flex w-full items-center justify-between gap-3 py-1 text-left cursor-pointer';
                cabecalho.setAttribute('aria-expanded', aberto ? 'true' : 'false');

                var esquerda = document.createElement('span');
                esquerda.className = 'flex min-w-0 items-center gap-2';

                var sigla = document.createElement('span');
                sigla.className = 'inline-flex h-7 w-10 flex-shrink-0 items-center justify-center rounded text-sm font-semibold';
                sigla.style.cssText = 'background-color:var(--ui-tint-action-bg);border:1px solid var(--ui-tint-action-border);color:var(--ui-tint-action-text)';
                sigla.textContent = grupo.uf;

                var texto = document.createElement('span');
                texto.className = 'min-w-0';
                var nome = document.createElement('span');
                nome.className = 'block break-words text-base font-semibold text-gray-900';
                nome.textContent = grupo.nome || grupo.uf;
                var sub = document.createElement('span');
                sub.className = 'block text-sm text-gray-500';
                sub.innerHTML = grupo.itens.length.toLocaleString('pt-BR')
                    + (grupo.itens.length === 1 ? ' município' : ' municípios')
                    + (soCertidao > 0
                        ? ' · <span style="color:var(--ui-tint-action-text)">' + soCertidao.toLocaleString('pt-BR') + ' só na certidão</span>'
                        : '');
                texto.appendChild(nome);
                texto.appendChild(sub);
                esquerda.appendChild(sigla);
                esquerda.appendChild(texto);

                var direita = document.createElement('span');
                direita.className = 'flex flex-shrink-0 items-center gap-1.5';
                direita.innerHTML = '<svg class="h-3.5 w-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">'
                    + '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>';

                cabecalho.appendChild(esquerda);
                cabecalho.appendChild(direita);

                var pintar = function () {
                    caixa.textContent = '';
                    cabecalho.setAttribute('aria-expanded', aberto ? 'true' : 'false');
                    if (!aberto) { caixa.classList.add('hidden'); return; }
                    caixa.classList.remove('hidden');
                    grupo.itens.forEach(function (item) { caixa.appendChild(chip(item, grupo.uf)); });
                };
                cabecalho.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    aberto = !aberto;
                    pintar();
                });
                pintar();

                li.appendChild(cabecalho);
                li.appendChild(caixa);
                ul.appendChild(li);
            });

            lista.appendChild(ul);

            if (ufsComResultado.length === 0) {
                var vazio = document.createElement('p');
                vazio.className = 'py-6 text-center text-sm text-gray-500';
                vazio.innerHTML = 'Nenhum município com esse nome no serviço de registro de imóveis.<br>'
                    + '<span class="text-sm">Lembre que o município é o do CARTÓRIO onde a matrícula está registrada, que pode não ser o do imóvel.'
                    + (servico === 'matricula' ? ' Parte dos municípios só emite a certidão de inteiro teor — experimente a outra aba.' : '')
                    + '</span>';
                lista.appendChild(vazio);
            }

            // Separador de milhar como no resto da tela ("3.347"): sem ele o cabeçalho dizia "3347"
            // ao lado das abas que já formatam, e os dois números pareciam grandezas diferentes.
            document.getElementById('cobertura-registro-imoveis-contador').textContent = totalMunicipios.toLocaleString('pt-BR');
            document.getElementById('cobertura-registro-imoveis-contador-rotulo').textContent = totalMunicipios === 1 ? 'município' : 'municípios';
            document.getElementById('cobertura-registro-imoveis-ufs').textContent = totalUfs;
        }

        function pintarAbas() {
            document.querySelectorAll('#cobertura-registro-imoveis-modal .cobertura-registro-imoveis-aba').forEach(function (aba) {
                var ativa = aba.getAttribute('data-servico') === servico;
                aba.style.cssText = ativa
                    ? 'background-color:var(--ui-action-solido);color:#ffffff;border-color:var(--ui-action-solido)'
                    : 'background-color:var(--ui-surface);color:var(--ui-text-soft);border-color:var(--ui-border)';
            });
            var legenda = document.getElementById('cobertura-registro-imoveis-legenda');
            if (legenda) legenda.style.display = servico === 'certidao' ? 'flex' : 'none';
        }

        window.trocarCoberturaOnr = function (novo) {
            servico = novo === 'matricula' ? 'matricula' : 'certidao';
            pintarAbas();
            desenhar();
        };
        window.filtrarCoberturaOnr = function (valor) {
            termo = valor || '';
            desenhar();
        };
        window.abrirCoberturaOnr = function (servicoInicial) {
            var m = document.getElementById('cobertura-registro-imoveis-modal');
            if (! m) return;
            servico = servicoInicial === 'matricula' ? 'matricula' : 'certidao';
            termo = '';
            var busca = document.getElementById('cobertura-registro-imoveis-busca');
            if (busca) busca.value = '';
            pintarAbas();
            desenhar();
            window.modalPainel('cobertura-registro-imoveis-modal', true);
            if (busca) busca.focus();
        };
        window.fecharCoberturaOnr = function () {
            var m = document.getElementById('cobertura-registro-imoveis-modal');
            if (! m) return;
            // O componente devolve o scroll do corpo só quando nenhum outro painel segue aberto.
            window.modalPainel('cobertura-registro-imoveis-modal', false);
        };
        if (! window.__coberturaOnrEsc) {
            window.__coberturaOnrEsc = true;
            document.addEventListener('keydown', function (e) {
                if (e.key !== 'Escape') return;
                var m = document.getElementById('cobertura-registro-imoveis-modal');
                if (m && ! m.classList.contains('hidden')) window.fecharCoberturaOnr();
            });
        }
    })();
</script>
