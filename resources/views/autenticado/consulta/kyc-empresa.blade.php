{{-- KYC de empresa: lista de CNPJ, um KYC por CNPJ. Preço e cobrança são do servidor
     (ConsultaKycEmpresaController). CSS próprio pelos tokens do tema, sem classe Tailwind nova. --}}
<style>
    #kyc-empresa { max-width: 48rem; margin: 0 auto; padding: 1.5rem 1rem 3rem; color: var(--ui-text); font-size: 16px; }
    #kyc-empresa h1 { font-size: 24px; font-weight: 700; line-height: 1.25; }
    #kyc-empresa .kyc-sub { color: var(--ui-text-muted); font-size: 14px; line-height: 1.5; }
    #kyc-empresa .kyc-cartao { margin-top: 1rem; padding: 1rem; border: 1px solid var(--ui-border); border-radius: 8px; background-color: var(--ui-surface); }
    #kyc-empresa h2 { font-size: 16px; font-weight: 700; margin-bottom: .5rem; }
    #kyc-empresa textarea { width: 100%; min-height: 10rem; margin-top: .5rem; padding: .75rem; border: 1px solid var(--ui-border); border-radius: 6px; background-color: var(--ui-surface); color: var(--ui-text); font-size: 16px; font-family: inherit; }
    #kyc-empresa textarea:focus-visible, #kyc-empresa input:focus-visible, #kyc-empresa button:focus-visible { outline: 2px solid var(--ui-focus); outline-offset: 2px; }
    #kyc-empresa .kyc-parte { display: flex; align-items: center; gap: .75rem; min-height: 44px; padding: .25rem 0; border-top: 1px solid var(--ui-border-soft); cursor: pointer; }
    #kyc-empresa .kyc-parte input { width: 20px; height: 20px; flex-shrink: 0; }
    #kyc-empresa .kyc-parte span:first-of-type { flex: 1; min-width: 0; }
    #kyc-empresa .kyc-parte span:last-of-type { white-space: nowrap; font-weight: 600; }
    #kyc-empresa .kyc-total { font-size: 20px; font-weight: 700; }
    #kyc-empresa .kyc-erro { margin-top: .75rem; color: var(--ui-tint-red-text); font-size: 14px; font-weight: 600; }
    #kyc-empresa .kyc-botao { width: 100%; min-height: 48px; margin-top: 1rem; border: 0; border-radius: 6px; background-color: var(--ui-action-solido); color: #fff; font-size: 16px; font-weight: 700; cursor: pointer; }
    #kyc-empresa .kyc-botao:disabled { opacity: .5; cursor: not-allowed; }
</style>
<div id="kyc-empresa">
    <h1>{{ $kit['nome'] }}</h1>
    <p class="kyc-sub">{{ $kit['descricao'] }}. O cadastro da Receita vem junto.</p>

    <form id="kyc-form" novalidate data-cotar="{{ route('app.consulta.kyc.cotar') }}" data-executar="{{ route('app.consulta.kyc.executar') }}">
        <div class="kyc-cartao">
            <label for="kyc-cnpjs"><h2>CNPJs</h2></label>
            <p class="kyc-sub">Um por linha, até {{ $maximo }}. Pode vir com ponto, barra, traço e o nome ao lado.</p>
            <textarea id="kyc-cnpjs" name="cnpjs" spellcheck="false" placeholder="12.345.678/0001-90"></textarea>
        </div>

        <fieldset class="kyc-cartao">
            <h2>O que consultar</h2>
            @foreach($partes as $parte => $rotulo)
                <label class="kyc-parte">
                    <input type="checkbox" name="partes[]" value="{{ $parte }}" checked>
                    <span>{{ $rotulo }}</span>
                    <span>{{ \App\Support\Dinheiro::brl($precos[$parte]) }}</span>
                </label>
            @endforeach
            <p class="kyc-sub">O preço ao lado é o da parte sozinha. As quatro juntas saem por {{ \App\Support\Dinheiro::brl($precoPacote) }} por CNPJ.</p>
        </fieldset>

        <div class="kyc-cartao" aria-live="polite">
            <p class="kyc-total" id="kyc-por-cnpj">{{ \App\Support\Dinheiro::brl($precoPacote) }} por CNPJ</p>
            <p id="kyc-total" class="kyc-sub">Cole a lista para ver o total.</p>
            <p class="kyc-sub">Saldo: {{ \App\Support\Dinheiro::brl($saldoReais) }}. Cada CNPJ tem 5 minutos a partir do início do processamento dele; o que não for consultado nesse prazo volta para o saldo.</p>
            <p class="kyc-erro" id="kyc-erro" role="alert" hidden></p>
            <button type="submit" class="kyc-botao" id="kyc-executar" disabled>Consultar</button>
        </div>
    </form>
</div>
<script>
(function () {
    var form = document.getElementById('kyc-form');
    // Propriedade do nó, não data-*: o snapshot do SPA copia atributos, mas não os listeners.
    if (!form || form._kyc) return;
    form._kyc = true;

    var porCnpj = document.getElementById('kyc-por-cnpj');
    var total = document.getElementById('kyc-total');
    var erro = document.getElementById('kyc-erro');
    var botao = document.getElementById('kyc-executar');
    var cotacao = null, pedido = null, espera = null, versao = 0;

    function brl(v) { return 'R$ ' + Number(v).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function corpo() {
        return {
            cnpjs: form.elements.cnpjs.value,
            partes: Array.prototype.slice.call(form.querySelectorAll('input[name="partes[]"]:checked')).map(function (c) { return c.value; })
        };
    }
    function enviar(url, dados) {
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
            },
            body: JSON.stringify(dados)
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; });
        }).catch(function () { return { ok: false, j: { error: 'Sem conexão. Confira o histórico antes de tentar de novo.' } }; });
    }
    function mensagem(j) {
        if (j.errors) { for (var k in j.errors) return j.errors[k][0]; }
        return j.error || j.message || 'Não foi possível continuar.';
    }
    function falhar(texto) { erro.textContent = texto || ''; erro.hidden = !texto; }
    function limpar(texto) {
        cotacao = null; botao.disabled = true; botao.textContent = 'Consultar';
        porCnpj.textContent = 'Preço por CNPJ'; total.textContent = texto;
    }

    function cotar() {
        var dados = corpo(), minha = ++versao;
        falhar('');
        if (!dados.partes.length) { limpar(''); falhar('Marque ao menos uma parte.'); return; }
        if (!dados.cnpjs.trim()) { limpar('Cole a lista para ver o total.'); return; }
        limpar('Calculando o total...');
        enviar(form.dataset.cotar, dados).then(function (res) {
            if (minha !== versao) return;
            if (!res.ok) { limpar(''); falhar(mensagem(res.j)); return; }
            cotacao = res.j;
            // Id do pedido: nasce com a cotação, então repetir o envio não cobra duas vezes.
            pedido = dados;
            pedido.total_confirmado = res.j.total;
            pedido.tab_id = crypto.randomUUID();
            porCnpj.textContent = brl(res.j.por_cnpj) + ' por CNPJ';
            total.textContent = res.j.quantidade + ' CNPJ' + (res.j.quantidade > 1 ? 's' : '') + ': total de ' + brl(res.j.total)
                + (res.j.menor_por_cnpj < res.j.por_cnpj ? '. Pelo volume do mês, parte do lote sai a ' + brl(res.j.menor_por_cnpj) + '.' : '.')
                + (res.j.indisponiveis.length ? ' Fora do ar agora e sem cobrança: ' + res.j.indisponiveis.join(', ') + '.' : '')
                + res.j.parciais.map(function (p) { return ' ' + p + ', sem cobrança do que está fora.'; }).join('');
            botao.disabled = false;
            botao.textContent = 'Consultar por ' + brl(res.j.total);
        });
    }
    function agendar(ms) {
        versao++; botao.disabled = true;
        clearTimeout(espera);
        espera = setTimeout(cotar, ms);
    }

    form.elements.cnpjs.addEventListener('input', function () { agendar(600); });
    form.addEventListener('change', function (e) { if (e.target.type === 'checkbox') agendar(0); });
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!cotacao || botao.disabled) return;
        botao.disabled = true; botao.textContent = 'Iniciando...';
        enviar(form.dataset.executar, pedido).then(function (res) {
            if (res.ok && res.j.redirect_url) {
                if (window.navigateTo) window.navigateTo(res.j.redirect_url); else window.location.href = res.j.redirect_url;
                return;
            }
            botao.disabled = false; botao.textContent = 'Consultar por ' + brl(cotacao.total);
            falhar(mensagem(res.j));
        });
    });
    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.consultaKyc = function () { clearTimeout(espera); versao++; };
    // Volta pelo histórico com a lista preenchida.
    if (form.elements.cnpjs.value.trim()) agendar(0);
})();
</script>
