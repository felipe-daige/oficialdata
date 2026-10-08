{{-- /app/relatorios — R1, relatório de pessoa ou empresa. Controller: RelatoriosController.
     Spec: docs/produtos/relatorios/r1-pessoa-empresa.md §8. Cores de badge sempre inline (#hex). --}}
<link rel="stylesheet" href="/css/relatorios.css?v={{ filemtime(public_path('css/relatorios.css')) }}">

@php
    $brl = fn (float $v) => 'R$ '.number_format($v, 2, ',', '.');
    $breve = ['bg' => '#e5e7eb', 'fg' => '#374151'];
@endphp

<div id="relatorios-container"
     data-precos-bens='@json($bensPrecosUf ?? [])'
     data-liberado="{{ $liberado ? '1' : '0' }}"
     data-cobertura='@json($cobertura)'
     data-finalidade-min="{{ $finalidadeMin }}"
     data-inquilino-finalidade="{{ $inquilinoFinalidade ?? '' }}">
    <div class="rel-wrap">
        <div>
            <h1 class="rel-titulo">Relatórios</h1>
            <p class="rel-sub">Responda “posso fazer negócio com este CPF ou CNPJ?” num PDF único: semáforo de risco, principais achados, leitura escrita e a origem de cada dado.</p>
        </div>

        <div class="rel-cards">
            {{-- Essencial --}}
            <section class="rel-card" aria-labelledby="rel-essencial-titulo">
                <div class="rel-card__topo">
                    <div>
                        <h2 class="rel-card__nome" id="rel-essencial-titulo">Essencial</h2>
                        <div class="rel-card__preco">{{ $brl($precoBase) }} com 1 UF · {{ $brl($precoUfExtra) }} por UF extra · desconto do seu plano</div>
                    </div>
                    @unless($liberado)
                        <span class="rel-selo" style="background-color: {{ $breve['bg'] }}; color: {{ $breve['fg'] }}">Em breve</span>
                    @endunless
                </div>
                <ul class="rel-card__lista">
                    <li>Identificação e vínculos societários</li>
                    <li>Certidões federais, trabalhistas e do Tribunal de Justiça das UFs escolhidas</li>
                    <li>Processos onde a certidão não saiu negativa, até 20 páginas por tribunal</li>
                    <li>Dívida ativa, protestos e listas de sanções</li>
                    <li>Base privada como indício, em seção separada</li>
                </ul>

                @if($liberado)
                <form id="rel-form" novalidate>
                    <h3 id="rel-pedido-titulo">Novo relatório Essencial</h3>
                    <div class="rel-campo"><label for="rel-tipo">Relatório</label><select id="rel-tipo"><option value="essencial">Essencial</option>@if($bensLiberado ?? false)<option value="bens">Busca de bens</option>@endif @if($inquilinoLiberado ?? false)<option value="inquilino">Inquilino</option>@endif</select></div>
                    <div class="rel-col">
                        <div class="rel-linha">
                            <div class="rel-campo">
                                <label for="rel-documento">CPF ou CNPJ</label>
                                <input id="rel-documento" name="documento" inputmode="numeric" autocomplete="off" placeholder="00.000.000/0001-00" required>
                            </div>
                            <div class="rel-campo">
                                <label for="rel-nome">Nome (opcional)</label>
                                <input id="rel-nome" name="nome" autocomplete="off" placeholder="Ajuda a localizar um CPF">
                            </div>
                        </div>
                        <div>
                            <button type="button" class="rel-btn rel-btn--secundario" id="rel-identificar">Identificar e calcular preço</button>
                        </div>

                        <div id="rel-etapa2" class="rel-col" hidden>
                            <div class="rel-ident" id="rel-ident"></div>

                            <div class="rel-campo">
                                <span class="rel-rotulo" id="rel-ufs-rotulo">UFs do Tribunal de Justiça</span>
                                <span class="rel-ajuda" id="rel-ufs-ajuda">A primeira UF está inclusa no preço. Abaixo de cada UF, o que o Tribunal de Justiça tem online: completo (certidões e processos), só certidões, só processos ou nada.</span>
                                <div class="rel-ufs" role="group" aria-labelledby="rel-ufs-rotulo" id="rel-ufs">
                                    @foreach($ufs as $uf)
                                        <label class="rel-uf" data-uf="{{ $uf }}">
                                            <input type="checkbox" name="ufs[]" value="{{ $uf }}">
                                            <span>{{ $uf }}<small data-cobertura-uf></small></span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                            <div id="rel-opcoes-bens" hidden>
                                <div class="rel-campo"><label for="rel-empresas-extras">Empresas extras (além das 5 inclusas)</label><input id="rel-empresas-extras" type="number" min="0" max="15" step="1" value="0"><span class="rel-ajuda">Até 20 empresas no total. O desconto do plano vale para base e extras; cada UF segue o preço de cartório.</span></div>
                                <button type="button" class="rel-btn rel-btn--secundario" id="rel-todas-bens">Todos os estados</button>
                                <button type="button" class="rel-btn rel-btn--secundario" id="rel-zero-bens">Sem pesquisa por UF</button>
                                <p id="rel-nacional-preco" class="rel-ajuda"></p>
                                <div id="rel-acervo-bens" class="rel-aviso"></div>
                                <p class="rel-ajuda">Só a certidão do cartório tem fé pública. Base própria e pesquisa prévia indicam onde aprofundar. UF não paga na origem tem seu preço devolvido; pagamento com resposta pendente exige reconciliação.</p>
                            </div>
                            <div id="rel-opcoes-inquilino" class="rel-col" hidden>
                                <div class="rel-campo"><label for="rel-aluguel">Valor do aluguel (R$)</label><input id="rel-aluguel" inputmode="decimal" autocomplete="off" maxlength="15" placeholder="Ex.: 2.500,00" aria-describedby="rel-aluguel-ajuda"><span class="rel-ajuda" id="rel-aluguel-ajuda">Comparamos com a renda presumida: o mercado pede renda de pelo menos 3 aluguéis.</span></div>
                                <label class="rel-aceite" for="rel-aceite"><input type="checkbox" id="rel-aceite"> <span>Declaro que o pretendente autorizou esta análise para fins de locação.</span></label>
                            </div>
                            <div id="rel-sem-cobertura" class="rel-aviso" hidden></div>

                            <div class="rel-campo">
                                <label for="rel-finalidade">Finalidade da consulta</label>
                                <textarea id="rel-finalidade" name="finalidade" maxlength="2000" placeholder="Ex.: análise de risco antes de contrato de locação com o inquilino."></textarea>
                                <span class="rel-ajuda">Obrigatória (mínimo {{ $finalidadeMin }} caracteres). Fica registrada na trilha da conta, como exige a LGPD.</span>
                            </div>

                            <div class="rel-preco">
                                <div>
                                    <div class="rel-preco__valor" id="rel-preco">—</div>
                                    <div class="rel-preco__det" id="rel-preco-det"></div>
                                </div>
                                <button type="submit" class="rel-btn rel-btn--primario" id="rel-pagar">Pagar e gerar relatório</button>
                            </div>
                        </div>
                        <div id="rel-erro" class="rel-erro" role="alert" hidden></div>
                    </div>
                </form>
                @endif
            </section>

                <section class="rel-card" aria-labelledby="rel-bens-titulo">
                    <div class="rel-card__topo"><h3 class="rel-card__nome" id="rel-bens-titulo">Busca de bens</h3>
                    @unless($bensLiberado ?? false)<span class="rel-selo" style="background-color:#e5e7eb;color:#374151">Em breve</span>@endunless</div>
                    <p class="rel-card__descricao">Localize patrimônio para aprofundar uma execução ou cobrança.</p>
                    <div class="rel-card__preco"><strong>{{ $brl((float) config('relatorios.bens.precos.base', 99)) }}</strong><span>alvo + até 5 empresas</span></div>
                    <p class="rel-ajuda">Imóveis por UF à parte · empresas extras {{ $brl(9.90) }} cada · desconto conforme seu plano</p>
                    <ul class="rel-card__lista"><li>Imóveis, parcelas rurais, marcas e valores a receber</li><li>Base própria OficialData inclusa, com data e origem</li><li>Busca nacional em 26 UFs, com total antes de pagar</li></ul>
                    <p class="rel-ajuda">Só a certidão do cartório tem fé pública. Pesquisa indica onde procurar.</p>
                    @if($bensLiberado ?? false)<button type="button" class="rel-btn rel-btn--primario" id="rel-novo-bens">Gerar busca de bens →</button>
                    @else<button type="button" class="rel-btn rel-btn--secundario" disabled>Disponível em breve</button>@endif
                </section>
                <section class="rel-card" aria-labelledby="rel-inquilino-titulo">
                    <div class="rel-card__topo"><h3 class="rel-card__nome" id="rel-inquilino-titulo">Inquilino</h3>
                    @unless($inquilinoLiberado ?? false)<span class="rel-selo" style="background-color:#e5e7eb;color:#374151">Em breve</span>@endunless</div>
                    <p class="rel-card__descricao">Saiba se pode alugar para este CPF ou CNPJ, e com que garantia.</p>
                    <div class="rel-card__preco"><strong>{{ $brl((float) ($inquilinoPrecos['PF'] ?? 29)) }}</strong><span>CPF · CNPJ {{ $brl((float) ($inquilinoPrecos['PJ'] ?? 39)) }}</span></div>
                    <p class="rel-ajuda">UF do imóvel inclusa · outra UF {{ $brl((float) ($inquilinoPrecos['uf_extra'] ?? 9.90)) }} · desconto conforme seu plano</p>
                    <ul class="rel-card__lista"><li>Parecer de locação: aprovar, aprovar com garantia ou alto risco</li><li>Score, negativações e renda presumida contra o aluguel</li><li>Despejos e cobranças de aluguel na Justiça</li></ul>
                    <p class="rel-ajuda">Exige autorização do pretendente e o primeiro depósito de saldo da conta.</p>
                    @if($inquilinoLiberado ?? false)<button type="button" class="rel-btn rel-btn--primario" id="rel-novo-inquilino">Escolher Inquilino →</button>
                    @else<button type="button" class="rel-btn rel-btn--secundario" disabled>Disponível em breve</button>@endif
                </section>

            {{-- Completo --}}
            <section class="rel-card rel-card--breve" aria-labelledby="rel-completo-titulo">
                <div class="rel-card__topo">
                    <div>
                        <h2 class="rel-card__nome" id="rel-completo-titulo">Completo</h2>
                        <div class="rel-card__preco">Tudo do Essencial, com crédito e veículos</div>
                    </div>
                    <span class="rel-selo" style="background-color: {{ $breve['bg'] }}; color: {{ $breve['fg'] }}">Em breve</span>
                </div>
                <ul class="rel-card__lista">
                    <li>Score de crédito e renda ou faturamento presumidos</li>
                    <li>Cheques sem fundo e restrições em bureaus</li>
                    <li>Pessoa politicamente exposta</li>
                    <li>Veículos em nome do CPF ou CNPJ</li>
                </ul>
            </section>
        </div>

        @if($liberado)
        <section class="rel-card" id="rel-andamento" hidden aria-live="polite">
            <div class="rel-card__topo">
                <h2 class="rel-card__nome" id="rel-andamento-titulo">Relatório em andamento</h2>
                <span class="rel-badge" id="rel-andamento-status" style="background-color:#1e4679">Na fila</span>
            </div>
            <div class="rel-etapas" id="rel-etapas"></div>
            <div id="rel-andamento-msg" class="rel-ajuda">Leva alguns minutos. Você pode sair desta tela; o relatório fica no histórico abaixo e em Meus Arquivos.</div>
            <form id="rel-form-dados" class="rel-col" hidden>
                <div class="rel-aviso" id="rel-dados-msg"></div>
                <div class="rel-campo" style="max-width:280px;">
                    <label for="rel-nascimento">Data de nascimento</label>
                    <input type="date" id="rel-nascimento" required>
                </div>
                <div><button type="submit" class="rel-btn rel-btn--primario">Continuar o relatório</button></div>
            </form>
            <div id="rel-andamento-acoes"></div>
        </section>

        <section class="rel-card" aria-labelledby="rel-historico-titulo">
            <h2 class="rel-card__nome" id="rel-historico-titulo">Histórico</h2>
            @if(empty($historico))
                <p class="rel-vazio" id="rel-historico-vazio">Nenhum relatório pedido ainda.</p>
            @endif
            <div class="rel-tabela-wrap">
                <table class="rel-tabela" id="rel-historico" @if(empty($historico)) hidden @endif>
                    <thead><tr><th>Alvo</th><th>Pedido em</th><th>Situação</th><th>Resultado</th><th>Valor</th><th></th></tr></thead>
                    <tbody>
                    @foreach($historico as $h)
                        <tr data-pedido="{{ $h['id'] }}">
                            <td data-rotulo="Alvo"><strong>{{ $h['nome'] ?: $h['documento'] }}</strong><br><span class="rel-ajuda">{{ $h['documento'] }}@if(!empty($h['ufs'])) · {{ implode(', ', $h['ufs']) }}@endif</span></td>
                            <td data-rotulo="Pedido em">{{ $h['pedido_em'] }}</td>
                            <td data-rotulo="Situação">{{ $h['rotulo'] }}@if($h['estornado']) · valor devolvido @endif</td>
                            <td data-rotulo="Resultado">@if(($h['tipo'] ?? 'essencial') === 'bens' && $h['pronto'])<span class="rel-badge" style="background-color:#1e4679">{{ $h['semaforo_rotulo'] }}</span>@elseif($h['semaforo'])<span class="rel-badge" style="background-color: {{ $h['semaforo_hex'] }}">{{ $h['semaforo_rotulo'] }}</span>@else — @endif</td>
                            <td data-rotulo="Valor">{{ $h['preco_label'] }}</td>
                            <td data-rotulo="">
                                @if($h['download_url'])
                                    <a class="rel-btn rel-btn--secundario" href="{{ $h['download_url'] }}" target="_blank" rel="noopener">Baixar PDF</a>
                                @elseif($h['aberto'])
                                    <button type="button" class="rel-btn rel-btn--secundario" data-acompanhar="{{ $h['id'] }}">Acompanhar</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        @endif
    </div>
</div>

@if($liberado)
<script>
(function () {
    var raiz = document.getElementById('relatorios-container');
    if (!raiz) return;

    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var cobertura = JSON.parse(raiz.dataset.cobertura || '{}');
    var minFinalidade = parseInt(raiz.dataset.finalidadeMin || '10', 10);
    var form = document.getElementById('rel-form');
    var doc = document.getElementById('rel-documento');
    var nome = document.getElementById('rel-nome');
    var etapa2 = document.getElementById('rel-etapa2');
    var erro = document.getElementById('rel-erro');
    var pagar = document.getElementById('rel-pagar');
    var relTipo = document.getElementById('rel-tipo');
    var precosBens = JSON.parse(raiz.dataset.precosBens || '{}');
    var extrasBens = document.getElementById('rel-empresas-extras');
    function bensAtivo() { return relTipo.value === 'bens'; }
    function inquilinoAtivo() { return relTipo.value === 'inquilino'; }
    var finalidadeInquilino = raiz.dataset.inquilinoFinalidade || '';
    /** "2.500,00" / "2500.5" → 2500.5; vazio ou inválido → null. */
    function valorAluguel() {
        var t = (document.getElementById('rel-aluguel').value || '').replace(/[^\d,.]/g, '');
        if (t.indexOf(',') !== -1) t = t.replace(/\./g, '').replace(',', '.');
        var n = parseFloat(t);
        return isFinite(n) && n > 0 ? n : null;
    }
    function dinheiro(valor) { return Number(valor).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }); }
    var tipoAtual = null;
    var timerOrcamento = null;
    var timerStatus = null;
    var pedidoAtual = null;

    function mostrar(el, on) { if (el) el.hidden = !on; }
    function setErro(msg) { erro.textContent = msg || ''; mostrar(erro, !!msg); }
    function digitos(v) { return (v || '').replace(/\D/g, ''); }
    function ufsMarcadas() {
        return Array.prototype.map.call(raiz.querySelectorAll('#rel-ufs input:checked'), function (i) { return i.value; });
    }
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }

    function http(metodo, url, corpo) {
        return fetch(url, {
            method: metodo,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: corpo ? JSON.stringify(corpo) : undefined,
            credentials: 'same-origin'
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) {
                if (!r.ok) {
                    var msg = j.error || (j.errors ? Object.values(j.errors)[0][0] : null) || j.message || 'Não foi possível concluir. Tente de novo.';
                    var e = new Error(msg); e.dados = j; throw e;
                }
                return j;
            });
        });
    }

    function pintarCobertura(tipo) {
        raiz.querySelectorAll('#rel-ufs input').forEach(function(i) { i.disabled = bensAtivo() && precosBens[i.value] == null; if(i.disabled) i.checked = false; });
        document.getElementById('rel-ufs-rotulo').textContent = bensAtivo() ? 'UFs da pesquisa de imóveis' : (inquilinoAtivo() ? 'UF do imóvel' : 'UFs do Tribunal de Justiça');
        document.getElementById('rel-ufs-ajuda').textContent = bensAtivo() ? 'Cada UF tem seu próprio preço. Você pode selecionar 26 UFs ou seguir sem pesquisa por UF.' : 'A primeira UF está inclusa. Confira a cobertura judicial por UF.';

        raiz.querySelectorAll('.rel-uf').forEach(function (el) {
            var c = (cobertura[el.dataset.uf] || {})[tipo] || {};
            var texto = c.certidoes && c.processos ? 'completo' : (c.certidoes ? 'certidões' : (c.processos ? 'processos' : 'sem online'));
            if (bensAtivo()) texto = precosBens[el.dataset.uf] == null ? 'Sem preço disponível' : dinheiro(precosBens[el.dataset.uf]);
            el.querySelector('[data-cobertura-uf]').textContent = texto;
            el.classList.toggle('rel-uf--sem', !c.certidoes && !c.processos);
        });
    }

    function aplicarOrcamento(r, marcarUfs) {
        tipoAtual = r.tipo_pessoa;
        if (bensAtivo() && r.preco && r.preco.precos_por_uf) precosBens = r.preco.precos_por_uf;
        pintarCobertura(tipoAtual);
        mostrar(document.getElementById('rel-opcoes-bens'), bensAtivo());
        document.getElementById('rel-ufs-rotulo').textContent = bensAtivo() ? 'UFs da pesquisa de imóveis' : (inquilinoAtivo() ? 'UF do imóvel' : 'UFs do Tribunal de Justiça');
        document.getElementById('rel-ufs-ajuda').textContent = bensAtivo() ? 'Cada UF tem seu próprio preço. É possível pesquisar 26 UFs ou seguir sem pesquisa por UF. Tab e Espaço ou Enter para selecionar.' : 'Selecione os estados no mapa ou nos cards. A primeira UF está inclusa no preço. Pelo teclado, use Tab e Espaço ou Enter.';
        if (bensAtivo()) {
            document.getElementById('rel-nacional-preco').textContent = 'Pesquisa nacional: ' + Object.keys(precosBens).length + ' UFs · ' + dinheiro(r.preco.nacional_total) + ' de pesquisa, além da base e empresas extras. MA sem preço disponível.';
            var vistos = {}; (r.base_propria || []).forEach(function (b) { if (b.uf) vistos[b.uf] = b.consultado_em; });
            document.getElementById('rel-acervo-bens').textContent = Object.keys(vistos).length ? 'Base própria: ' + Object.keys(vistos).map(function (uf) { return uf + ' · já visto aqui em ' + (vistos[uf] ? new Date(vistos[uf]).toLocaleDateString('pt-BR') : 'data não informada'); }).join('; ') : 'A base própria não tem imóvel anterior para este documento.';
        }

        var id = r.identificacao || {};
        var linhas = ['<strong>' + esc(r.documento) + '</strong> · ' + (tipoAtual === 'PF' ? 'Pessoa física' : 'Empresa')];
        if (id.nome) linhas.push(esc(id.nome) + (id.situacao ? ' · ' + esc(id.situacao) : ''));
        if (id.uf) linhas.push('Sede: ' + esc(id.municipio || '') + '/' + esc(id.uf));
        if (tipoAtual === 'PF' && inquilinoAtivo()) linhas.push('Nome e data de nascimento vêm do cadastro em bureau de crédito e são conferidos na Receita Federal.');
        else if (tipoAtual === 'PF' && !bensAtivo()) linhas.push('O nome e a data de nascimento são localizados na base privada e conferidos na Receita Federal. Sem UF marcada, usamos a do endereço encontrado.');
        document.getElementById('rel-ident').innerHTML = linhas.join('<br>');
        if (marcarUfs) {
            raiz.querySelectorAll('#rel-ufs input').forEach(function (i) { i.checked = (r.ufs || []).indexOf(i.value) !== -1; });
        }
        var sem = r.ufs_sem_cobertura || [];
        var avisoSem = document.getElementById('rel-sem-cobertura');
        avisoSem.textContent = sem.length ? 'Sem certidão nem processo online do Tribunal de Justiça em: ' + sem.join(', ') + '. Essas UFs aparecem no relatório como não cobertas.' : '';
        mostrar(avisoSem, sem.length > 0);
        document.getElementById('rel-preco').textContent = r.preco_label;
        var p = r.preco || {};
        var det = (bensAtivo() ? p.ufs : (p.ufs || 1)) + (p.ufs > 1 ? ' UFs' : ' UF');
        if (p.desconto_pct) det += ' · ' + r.bruto_label + ' com ' + String(p.desconto_pct).replace('.', ',') + '% de desconto do plano';
        else if (p.regra === 'custo') det += ' · preço de custo do seu plano';
        if (bensAtivo()) det = 'Base + ' + p.empresas + ' empresas: ' + dinheiro(p.base_total) + ' · imóveis por UF: ' + dinheiro(p.imoveis_total);
        document.getElementById('rel-preco-det').textContent = det;
        mostrar(etapa2, true);
    }

    function orcar(marcarUfs) {
        setErro('');
        var corpo = { documento: digitos(doc.value), tipo: relTipo.value, empresas_extras: bensAtivo() ? Number(extrasBens.value || 0) : 0 };
        pagar.disabled = true;
        if (!marcarUfs) corpo.ufs = ufsMarcadas();
        return http('POST', '/app/relatorios/orcamento', corpo).then(function (r) { aplicarOrcamento(r, marcarUfs); pagar.disabled = false; })
            .catch(function (e) { setErro(e.message); });
    }

    document.getElementById('rel-identificar').addEventListener('click', function () {
        var d = digitos(doc.value);
        if (d.length !== 11 && d.length !== 14) { setErro('Informe um CPF (11 dígitos) ou CNPJ (14 dígitos).'); doc.focus(); return; }
        orcar(true);
    });
    doc.addEventListener('input', function () { mostrar(etapa2, false); });
    document.getElementById('rel-ufs').addEventListener('change', function () {
        clearTimeout(timerOrcamento);
        timerOrcamento = setTimeout(function () { orcar(false); }, 250);
    });

    function trocarRelatorio() {
        pagar.disabled = true;
        document.getElementById('rel-pedido-titulo').textContent = bensAtivo() ? 'Nova busca de bens' : (inquilinoAtivo() ? 'Novo relatório do inquilino' : 'Novo relatório Essencial');
        mostrar(document.getElementById('rel-opcoes-bens'), bensAtivo());
        mostrar(document.getElementById('rel-opcoes-inquilino'), inquilinoAtivo());
        var fin = document.getElementById('rel-finalidade');
        if (inquilinoAtivo() && !fin.value.trim()) fin.value = finalidadeInquilino;
        else if (!inquilinoAtivo() && fin.value.trim() === finalidadeInquilino) fin.value = '';
        if (tipoAtual) { pintarCobertura(tipoAtual); orcar(true); }
    }
    relTipo.addEventListener('change', trocarRelatorio);
    var novoInquilino = document.getElementById('rel-novo-inquilino');
    if (novoInquilino) novoInquilino.addEventListener('click', function () {
        relTipo.value = 'inquilino'; trocarRelatorio();
        form.scrollIntoView({ behavior: 'smooth', block: 'start' }); doc.focus({ preventScroll: true });
    });
    var novoBens = document.getElementById('rel-novo-bens');
    if (novoBens) novoBens.addEventListener('click', function () {
        relTipo.value = 'bens'; trocarRelatorio();
        form.scrollIntoView({ behavior: 'smooth', block: 'start' }); doc.focus({ preventScroll: true });
    });
    extrasBens.addEventListener('input', function () { pagar.disabled = true; clearTimeout(timerOrcamento); timerOrcamento = setTimeout(function () { if (tipoAtual) orcar(false); }, 250); });
    function selecionarBens(todas) {
        raiz.querySelectorAll('#rel-ufs input').forEach(function (i) { i.checked = todas && precosBens[i.value] != null; });
        orcar(false);
    }
    document.getElementById('rel-todas-bens').addEventListener('click', function () { selecionarBens(true); });
    document.getElementById('rel-zero-bens').addEventListener('click', function () { selecionarBens(false); });

    form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var fin = document.getElementById('rel-finalidade').value.trim();
        if (fin.length < minFinalidade) { setErro('Descreva a finalidade com pelo menos ' + minFinalidade + ' caracteres.'); return; }
        if (!bensAtivo() && tipoAtual === 'PJ' && ufsMarcadas().length === 0) { setErro('Marque pelo menos uma UF.'); return; }
        if (inquilinoAtivo()) {
            if (ufsMarcadas().length === 0) { setErro('Marque a UF do imóvel.'); return; }
            if (valorAluguel() === null) { setErro('Informe o valor do aluguel.'); document.getElementById('rel-aluguel').focus(); return; }
            if (!document.getElementById('rel-aceite').checked) { setErro('Confirme que o pretendente autorizou a análise.'); document.getElementById('rel-aceite').focus(); return; }
        }
        pagar.disabled = true; pagar.textContent = 'Gerando…';
        http('POST', '/app/relatorios', { tipo: relTipo.value, empresas_extras: bensAtivo() ? Number(extrasBens.value || 0) : 0, documento: digitos(doc.value), nome: nome.value.trim() || null, ufs: ufsMarcadas(), finalidade: fin, aluguel: inquilinoAtivo() ? valorAluguel() : null, aceite: inquilinoAtivo() && document.getElementById('rel-aceite').checked })
            .then(function (r) {
                form.reset(); mostrar(document.getElementById('rel-opcoes-inquilino'), inquilinoAtivo()); mostrar(etapa2, false);
                acompanhar(r.pedido);
            })
            .catch(function (e) {
                var msg = e.message;
                if (e.dados && e.dados.recarregar_url) msg += ' ';
                setErro(msg);
                if (e.dados && e.dados.recarregar_url) {
                    var a = document.createElement('a'); a.href = e.dados.recarregar_url; a.textContent = 'Recarregar saldo'; a.setAttribute('data-link', ''); a.style.fontWeight = '600'; a.style.color = 'inherit';
                    erro.appendChild(a);
                }
            })
            .finally(function () { pagar.disabled = false; pagar.textContent = 'Pagar e gerar relatório'; });
    });

    var painel = document.getElementById('rel-andamento');
    var formDados = document.getElementById('rel-form-dados');

    function pintarPedido(p) {
        pedidoAtual = p;
        mostrar(painel, true);
        document.getElementById('rel-andamento-titulo').textContent = (p.tipo === 'bens' ? 'Busca de bens · ' : (p.tipo === 'inquilino' ? 'Inquilino · ' : 'Relatório de ')) + (p.nome || p.documento);
        var st = document.getElementById('rel-andamento-status');
        st.textContent = p.pronto ? p.semaforo_rotulo : p.rotulo;
        st.style.backgroundColor = p.pronto ? p.semaforo_hex : (p.status === 'falhou' ? '#b91c1c' : (p.aguardando_dados ? '#b45309' : '#1e4679'));
        document.getElementById('rel-etapas').innerHTML = (p.etapas || []).map(function (e) {
            return '<div class="rel-etapa rel-etapa--' + e.estado + '">' + esc(e.rotulo) + '</div>';
        }).join('');
        var msg = document.getElementById('rel-andamento-msg');
        msg.textContent = p.status === 'falhou' ? (p.erro || 'O relatório não pôde ser concluído.') :
            (p.pronto ? 'Pronto. ' + (p.paginas ? p.paginas + ' páginas.' : '') : 'Leva alguns minutos. Você pode sair desta tela; o relatório fica no histórico abaixo e em Meus Arquivos.');
        mostrar(formDados, !!p.aguardando_dados);
        if (p.aguardando_dados) document.getElementById('rel-dados-msg').textContent = p.erro || 'Informe a data de nascimento para continuar.';
        document.getElementById('rel-andamento-acoes').innerHTML = p.download_url
            ? '<a class="rel-btn rel-btn--primario" href="' + esc(p.download_url) + '" target="_blank" rel="noopener">Baixar PDF</a>' : '';
    }

    function acompanhar(p) {
        clearTimeout(timerStatus);
        pintarPedido(p);
        painel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        if (p.aberto && !p.aguardando_dados) agendar(p.id);
    }

    function agendar(id) {
        clearTimeout(timerStatus);
        timerStatus = setTimeout(function () {
            if (!document.body.contains(raiz)) return;
            http('GET', '/app/relatorios/' + id).then(function (r) {
                pintarPedido(r.pedido);
                if (r.pedido.aberto && !r.pedido.aguardando_dados) agendar(id);
            }).catch(function () { agendar(id); });
        }, 4000);
    }

    formDados.addEventListener('submit', function (ev) {
        ev.preventDefault();
        if (!pedidoAtual) return;
        http('POST', '/app/relatorios/' + pedidoAtual.id + '/dados', { nascimento: document.getElementById('rel-nascimento').value })
            .then(function (r) { acompanhar(r.pedido); })
            .catch(function (e) { document.getElementById('rel-dados-msg').textContent = e.message; });
    });

    raiz.querySelectorAll('[data-acompanhar]').forEach(function (b) {
        b.addEventListener('click', function () {
            http('GET', '/app/relatorios/' + b.dataset.acompanhar).then(function (r) { acompanhar(r.pedido); });
        });
    });

    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.relatorios = function () { clearTimeout(timerStatus); clearTimeout(timerOrcamento); };
})();
</script>
@endif
