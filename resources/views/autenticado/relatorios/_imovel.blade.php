{{-- R2 — compra de imóvel (docs/produtos/relatorios/r2-compra-imovel.md §3). Duas partes:
     `$parte = 'card'` na vitrine e `$parte = 'form'` no painel do pedido. Gate e acervo calculados
     aqui para o index não precisar de dado novo do controller (que outra frente edita). --}}
@php
    $atorImovel = app()->bound(\App\Support\AccountContext::class) ? app(\App\Support\AccountContext::class)->actor() : auth()->user();
    $imovelLiberado = \App\Services\Relatorios\PedidoRelatorioImovel::liberadoPara($atorImovel);
    $brlImovel = fn (float $v) => 'R$ '.number_format($v, 2, ',', '.');
    $precoImovel = (float) config('relatorios.imovel.precos.base', 129);
    $extraImovel = (float) config('relatorios.imovel.precos.vendedor_extra', 29);
@endphp
@if(($parte ?? 'card') === 'card')
<section class="rel-card rel-produto" aria-labelledby="rel-imovel-titulo">

    <div class="rel-produto__identidade"><span class="rel-produto-icone" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 11 12 4l9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-5h4v5"/></svg></span><div><h3 class="rel-card__nome" id="rel-imovel-titulo">Compra de imóvel</h3><p class="rel-card__descricao">Analise a matrícula, o vendedor e os riscos da compra.</p><div class="rel-produto__inclui"><span class="rel-produto__rotulo">Inclui</span><span class="rel-produto__item">1 imóvel</span><span class="rel-produto__item">1 vendedor</span><span class="rel-produto__item">Leitura da matrícula por IA</span></div>@unless($imovelLiberado)<span class="rel-selo" style="background-color:#e5e7eb;color:#374151">Em breve</span>@endunless</div></div>
    <div class="rel-produto__oferta">
<div class="rel-card__preco">@include('autenticado.relatorios._preco', ['precoOriginal' => $precoImovel])<span>por relatório + taxa do cartório</span></div>
<dl class="rel-produto__adicionais"><div><dt>Vendedor adicional</dt><dd>+ {{ $brlImovel($extraImovel) }}</dd></div></dl>
</div>
<div class="rel-card__rodape">

        @if($imovelLiberado)<button type="button" class="rel-btn rel-btn--primario" id="rel-novo-imovel">Escolher Compra de imóvel <span aria-hidden="true">→</span></button>
        @else<button type="button" class="rel-btn rel-btn--secundario" disabled>Disponível em breve</button>@endif
    </div>
@include('autenticado.relatorios._conteudo-card', ['tipoConteudo' => 'imovel'])
</section>
@elseif($imovelLiberado)
@php $acervoImovel = \App\Services\Relatorios\PedidoRelatorioImovel::acervo($atorImovel->accountOwner()); @endphp
<section class="rel-card rel-pedido" id="rel-imovel-pedido" hidden aria-labelledby="rel-imovel-pedido-titulo">
    <div class="rel-secao-topo"><div><h2 id="rel-imovel-pedido-titulo">Novo relatório Compra de imóvel</h2><p>Informe a matrícula e quem está vendendo. O preço aparece antes de pagar.</p></div></div>
    <form id="rel-imovel-form" class="rel-col" novalidate data-orcamento-url="{{ route('app.relatorios.imovel.orcamento') }}" data-store-url="{{ route('app.relatorios.imovel.store') }}">
        <div class="rel-passo"><div><h3>Matrícula</h3><p>Município e UF são os do <strong>cartório</strong>, que pode não ser o do imóvel.</p></div></div>
        @if($acervoImovel !== [])
            <div class="rel-campo">
                <label for="rel-imovel-acervo">Usar matrícula que já comprei</label>
                <select id="rel-imovel-acervo" name="acervo_resultado_id">
                    <option value="">Não, pedir a matrícula agora</option>
                    @foreach($acervoImovel as $a)<option value="{{ $a['resultado_id'] }}" data-uf="{{ $a['uf'] }}">{{ $a['rotulo'] }}</option>@endforeach
                </select>
                <span class="rel-ajuda">Matrícula do acervo não paga emolumento de novo.</span>
            </div>
        @endif
        <div id="rel-imovel-campos-matricula" class="rel-col">
            <div class="rel-linha">
                <div class="rel-campo"><label for="rel-imovel-matricula">Número da matrícula</label><input id="rel-imovel-matricula" inputmode="numeric" maxlength="30" autocomplete="off"></div>
                <div class="rel-campo"><label for="rel-imovel-cartorio">Ofício do cartório (nº)</label><input id="rel-imovel-cartorio" inputmode="numeric" maxlength="10" placeholder="Ex.: 1 para o 1º RI" autocomplete="off"></div>
            </div>
            <div class="rel-linha">
                <div class="rel-campo"><label for="rel-imovel-municipio">Município do cartório</label><input id="rel-imovel-municipio" maxlength="100" autocomplete="off"></div>
                <div class="rel-campo"><label for="rel-imovel-uf">UF</label><select id="rel-imovel-uf"><option value="">Selecione</option>@foreach(\App\Services\Relatorios\ComposicaoEssencial::UFS as $uf)<option value="{{ $uf }}">{{ $uf }}</option>@endforeach</select></div>
            </div>
        </div>
        <div class="rel-campo" id="rel-imovel-sql-campo" hidden>
            <label for="rel-imovel-sql">Imóvel em São Paulo capital? SQL do IPTU (opcional)</label>
            <input id="rel-imovel-sql" inputmode="numeric" maxlength="20" placeholder="11 dígitos do contribuinte" autocomplete="off">
            <span class="rel-ajuda">Com o SQL incluímos tombamento, desapropriação, melhoramento viário, área contaminada, valor de referência e multas, sem mudar o preço.</span>
        </div>

        <div class="rel-passo"><div><h3>Vendedores</h3><p>Quem assina a venda. Cônjuge, condômino ou sócio que assina também entra ({{ $brlImovel($extraImovel) }} cada).</p></div></div>
        <div id="rel-imovel-vendedores" class="rel-col"></div>
        <div><button type="button" class="rel-btn rel-btn--secundario" id="rel-imovel-add">+ vendedor</button></div>

        <p class="rel-ajuda">PDF consolidado: 6 meses no Gratuito; sem prazo fixo com assinatura paga ativa, dentro da quota. Após cancelamento ou mudança para Gratuito, pelo menos 90 dias para baixar antes da aplicação do prazo do Gratuito. Os originais do cartório seguem a guarda do acervo de documentos.</p>
        <p class="rel-ajuda">O prazo de emissão da matrícula depende do cartório. Acompanhamos o mesmo pedido, sem repetir a compra. Se a entrega falhar, o pagamento na origem precisa ser conferido antes do estorno. Cada bloco de análise dos vendedores precisa de ao menos uma resposta útil; bloco inteiro ausente gera entrega parcial e compensação proporcional do serviço, com peso igual por bloco e preservação dos custos externos comprovadamente pagos.</p>
        <label class="rel-aceite" for="rel-imovel-aceite"><input type="checkbox" id="rel-imovel-aceite"> <span>Declaro ter legítimo interesse na compra deste imóvel.</span></label>

        <div class="rel-preco">
            <div>
                <span class="rel-ajuda">Total do relatório</span>
                <div class="rel-preco__valor" id="rel-imovel-preco" aria-live="polite">—</div>
                <div class="rel-preco__det" id="rel-imovel-preco-det"></div>
            </div>
            <div class="rel-navegacao-acoes">
                <button type="button" class="rel-btn rel-btn--secundario" id="rel-imovel-cotar">Calcular preço</button>
                <button type="submit" class="rel-btn rel-btn--primario" id="rel-imovel-pagar" disabled>Pagar e gerar relatório</button>
            </div>
        </div>
        <div id="rel-imovel-erro" class="rel-erro" role="alert" hidden></div>
        <div id="rel-imovel-ok" class="rel-aviso" role="status" hidden></div>
        <div><button type="button" class="rel-btn rel-btn--secundario" id="rel-imovel-fechar">← Voltar aos relatórios</button></div>
    </form>
</section>
<template id="rel-imovel-vendedor-tpl">
    <fieldset class="rel-col rel-imovel-vendedor" style="border:1px solid var(--ui-border);border-radius:6px;padding:14px;">
        <legend class="rel-rotulo" style="padding:0 6px;">Vendedor</legend>
        <div class="rel-linha">
            <div class="rel-campo"><label>CPF ou CNPJ</label><input data-v="documento" inputmode="numeric" maxlength="20" autocomplete="off"></div>
            <div class="rel-campo"><label>Nome completo (como na matrícula)</label><input data-v="nome" maxlength="200" autocomplete="off"></div>
        </div>
        <div class="rel-linha">
            <div class="rel-campo"><label>Nascimento (CPF, opcional)</label><input data-v="nascimento" type="date"></div>
            <div class="rel-campo"><label>UF do domicílio (opcional)</label><select data-v="uf"><option value="">Mesma do imóvel</option>@foreach(\App\Services\Relatorios\ComposicaoEssencial::UFS as $uf)<option value="{{ $uf }}">{{ $uf }}</option>@endforeach</select></div>
        </div>
        <div><button type="button" class="rel-btn rel-btn--secundario" data-remover>Remover vendedor</button></div>
    </fieldset>
</template>
<script>
(function () {
    var form = document.getElementById('rel-imovel-form');
    // O histórico restaura HTML sem listeners; a marca não pode ser serializada nele.
    if (!form || form._relatorioImovelLigado) return;
    form._relatorioImovelLigado = true;
    var raiz = form.closest('#relatorios-container');
    var transporte = new AbortController();
    var encerrado = false;
    var orcamentoImovel = null;
    var painel = document.getElementById('rel-imovel-pedido');
    var lista = document.getElementById('rel-imovel-vendedores');
    var tpl = document.getElementById('rel-imovel-vendedor-tpl');
    var maxVend = {{ 1 + (int) config('relatorios.imovel.vendedores_extra_max', 3) }};
    var $ = function (id) { return raiz.querySelector('#' + CSS.escape(id)); };
    var acervo = $('rel-imovel-acervo');

    function csrf() { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.getAttribute('content') : ''; }
    function invalidar() { orcamentoImovel = null; $('rel-imovel-pagar').disabled = true; $('rel-imovel-preco').textContent = '—'; $('rel-imovel-preco-det').textContent = ''; }
    function addVendedor() {
        if (lista.children.length >= maxVend) return;
        var no = tpl.content.firstElementChild.cloneNode(true);
        no.querySelector('[data-remover]').hidden = lista.children.length === 0;
        lista.appendChild(no);
        $('rel-imovel-add').disabled = lista.children.length >= maxVend;
        invalidar();
    }
    function uf() { var o = acervo && acervo.value ? acervo.selectedOptions[0] : null; return o ? o.getAttribute('data-uf') : $('rel-imovel-uf').value; }
    function payload() {
        var vend = Array.prototype.map.call(lista.children, function (f) {
            var v = {}; f.querySelectorAll('[data-v]').forEach(function (i) { if (i.value) v[i.getAttribute('data-v')] = i.value.trim(); }); return v;
        });
        var d = { vendedores: vend, sql: $('rel-imovel-sql').value || null, aceite: $('rel-imovel-aceite').checked ? 1 : 0 };
        if (acervo && acervo.value) { d.acervo_resultado_id = Number(acervo.value); }
        else { d.imovel = { matricula: $('rel-imovel-matricula').value.trim(), cartorio: $('rel-imovel-cartorio').value.trim(), municipio: $('rel-imovel-municipio').value.trim(), uf: $('rel-imovel-uf').value }; }
        return d;
    }
    function enviar(url, corpo) {
        return fetch(url, { method: 'POST', credentials: 'same-origin', signal: transporte.signal, headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify(corpo) })
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) {
                if (encerrado || !raiz.isConnected) throw new DOMException('Tela encerrada', 'AbortError');
                return { ok: r.ok, j: j };
            }); });
    }
    function erro(texto) { var e = $('rel-imovel-erro'); e.textContent = texto || ''; e.hidden = !texto; }
    function mensagemDe(j) { if (j.error) return j.error; if (j.errors) { var k = Object.keys(j.errors)[0]; return j.errors[k][0]; } return j.message || 'Não foi possível concluir agora.'; }
    function sincronizar() {
        var doAcervo = !!(acervo && acervo.value);
        $('rel-imovel-campos-matricula').hidden = doAcervo;
        $('rel-imovel-sql-campo').hidden = uf() !== 'SP';
        invalidar();
    }

    $('rel-imovel-add').addEventListener('click', addVendedor);
    lista.addEventListener('click', function (e) { var b = e.target.closest('[data-remover]'); if (b) { b.closest('fieldset').remove(); $('rel-imovel-add').disabled = false; invalidar(); } });
    form.addEventListener('input', function (e) { if (e.target.id !== 'rel-imovel-aceite') invalidar(); });
    if (acervo) acervo.addEventListener('change', sincronizar);
    $('rel-imovel-uf').addEventListener('change', sincronizar);

    $('rel-imovel-cotar').addEventListener('click', function () {
        erro(''); var b = this; b.disabled = true; b.textContent = 'Cotando…';
        enviar(form.dataset.orcamentoUrl, payload()).then(function (r) {
            b.disabled = false; b.textContent = 'Calcular preço';
            if (!r.ok) { erro(mensagemDe(r.j)); return; }
            $('rel-imovel-preco').textContent = r.j.preco_label;
            $('rel-imovel-preco-det').textContent = 'Relatório ' + r.j.nosso_label + (r.j.emolumento_label ? ' + emolumento do cartório ' + r.j.emolumento_label + ' (repasse)' : ' · matrícula do acervo, sem emolumento') + (r.j.prefeitura ? ' · prefeitura de São Paulo inclusa' : '');
            $('rel-imovel-preco-det').textContent += ' · Blocos previstos: ' + ((r.j.cobertura_prometida || {}).blocos || []).map(function (bloco) { return bloco.rotulo; }).join(' · ');
            $('rel-imovel-pagar').disabled = false;
            orcamentoImovel = { preco: $('rel-imovel-preco').textContent, detalhes: $('rel-imovel-preco-det').textContent };
            raiz.dispatchEvent(new Event('relatorios:estado'));
        }).catch(function () { if (!encerrado) { b.disabled = false; b.textContent = 'Calcular preço'; erro('Falha de conexão. Tente de novo.'); } });
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault(); erro('');
        if (!$('rel-imovel-aceite').checked) { erro('Confirme o legítimo interesse na compra deste imóvel.'); return; }
        var b = $('rel-imovel-pagar'); b.disabled = true; b.textContent = 'Gerando…';
        enviar(form.dataset.storeUrl, payload()).then(function (r) {
            b.textContent = 'Pagar e gerar relatório';
            if (!r.ok) { b.disabled = false; erro(mensagemDe(r.j)); return; }
            var ok = $('rel-imovel-ok'); ok.hidden = false;
            ok.textContent = 'Pedido #' + r.j.pedido.id + ' recebido. A matrícula costuma chegar em minutos; o relatório aparece em "Seus relatórios" e em Meus Arquivos.';
            var url = '/app/relatorios?pedido=' + Number(r.j.pedido.id);
            if (window.navigateTo) window.navigateTo(url);
            else window.location.assign(url);
        }).catch(function () { if (!encerrado) { b.disabled = false; b.textContent = 'Pagar e gerar relatório'; erro('Falha de conexão. Tente de novo.'); } });
    });

    function abrir(restaurar) {
        var modelos = $('rel-modelos'); if (modelos) modelos.hidden = true;
        raiz.querySelectorAll('[data-rel-inicial], .rel-como, #rel-pedido, #rel-andamento').forEach(function (el) { el.hidden = true; });
        painel.hidden = false;
        if (!lista.children.length) addVendedor();
        sincronizar();
        raiz.dispatchEvent(new CustomEvent('relatorios:imovel', { detail: { aberto: true } }));
        if (restaurar !== true) {
            var topoVisivel = 0;
            document.querySelectorAll('.topbar, .mobile-auth-topbar').forEach(function (el) {
                if (el.getClientRects().length) topoVisivel = Math.max(topoVisivel, el.getBoundingClientRect().bottom);
            });
            painel.style.scrollMarginTop = Math.max(0, topoVisivel) + 12 + 'px';
            painel.scrollIntoView({ behavior: 'instant', block: 'start' });
        }
    }
    var botao = $('rel-novo-imovel'); if (botao) botao.addEventListener('click', abrir);
    $('rel-imovel-fechar').addEventListener('click', function () {
        painel.hidden = true;
        var m = $('rel-modelos'); if (m) m.hidden = false;
        raiz.querySelectorAll('[data-rel-inicial]').forEach(function (el) { el.hidden = false; });
        raiz.dispatchEvent(new CustomEvent('relatorios:imovel', { detail: { aberto: false } }));
    });
    form._relatorioImovel = {
        capturar: function () {
            var campos = {};
            form.querySelectorAll('input[id], select[id], textarea[id]').forEach(function (el) { campos[el.id] = { valor: el.value, marcado: el.checked }; });
            var vendedores = Array.from(lista.children).map(function (f) {
                var v = {}; f.querySelectorAll('[data-v]').forEach(function (el) { v[el.dataset.v] = el.value; }); return v;
            });
            return { campos: campos, vendedores: vendedores, orcamento: orcamentoImovel };
        },
        restaurar: function (estado) {
            estado = estado || {};
            lista.replaceChildren();
            (estado.vendedores || []).slice(0, maxVend).forEach(function (v) {
                addVendedor(); lista.lastElementChild.querySelectorAll('[data-v]').forEach(function (el) { el.value = v[el.dataset.v] || ''; });
            });
            form.querySelectorAll('input[id], select[id], textarea[id]').forEach(function (el) {
                var c = (estado.campos || {})[el.id]; if (!c) return;
                if (el.tagName === 'SELECT' && !Array.from(el.options).some(function (o) { return o.value === c.valor; })) return;
                el.value = c.valor; if (typeof c.marcado === 'boolean') el.checked = c.marcado;
            });
            abrir(true);
            if (estado.orcamento) {
                orcamentoImovel = estado.orcamento;
                $('rel-imovel-preco').textContent = orcamentoImovel.preco;
                $('rel-imovel-preco-det').textContent = orcamentoImovel.detalhes;
                $('rel-imovel-pagar').disabled = false;
            }
        },
        encerrar: function () { encerrado = true; transporte.abort(); },
    };
})();
</script>
@endif
