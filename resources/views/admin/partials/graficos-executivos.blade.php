@php
    $reais = fn ($valor) => \App\Support\Dinheiro::brl($valor);
    $numero = fn ($valor) => number_format($valor, 0, ',', '.');
    $atual = $analytics['periodos'][0];
    $unidade = $analytics['agrupar'] === 'semana' ? 'semana' : 'dia';
    $baldes = $analytics['serie']['baldes'];
    $temParcial = collect($baldes)->contains('parcial', true);
    $pagamentosNoPeriodo = array_sum(array_column($baldes, 'pagamentos'));
@endphp
<div class="ax">
    <section class="ax-graficos" aria-label="Evolução no período">
        @include('admin.partials.grafico-colunas', [
            'id' => 'ax-receita',
            'titulo' => 'Receita Aprovada por '.ucfirst($unidade),
            'resumo' => $reais($atual['receita']).' em '.$numero($pagamentosNoPeriodo).' '.($pagamentosNoPeriodo === 1 ? 'pagamento' : 'pagamentos'),
            'baldes' => $baldes,
            'series' => [
                ['chave' => 'assinaturas', 'rotulo' => 'Assinaturas', 'cor' => 1],
                ['chave' => 'saldo', 'rotulo' => 'Saldo Pré-pago', 'cor' => 2],
            ],
            'formato' => 'reais',
            'unidade' => $unidade,
            'detalhe' => fn ($b) => $b['pagamentos'] > 0 ? $numero($b['pagamentos']).' '.($b['pagamentos'] === 1 ? 'pagamento' : 'pagamentos') : null,
            'vazio' => 'Nenhum pagamento aprovado no período.',
        ])
        @include('admin.partials.grafico-colunas', [
            'id' => 'ax-cadastros',
            'titulo' => 'Novos Titulares por '.ucfirst($unidade),
            'resumo' => $numero($atual['cadastros']).' '.($atual['cadastros'] === 1 ? 'conta criada' : 'contas criadas').', sem contas internas',
            'baldes' => $baldes,
            'series' => [['chave' => 'cadastros', 'rotulo' => 'Novos Titulares', 'cor' => 1]],
            'formato' => 'numero',
            'unidade' => $unidade,
            'vazio' => 'Nenhuma conta de cliente criada no período.',
        ])
    </section>
    @if($temParcial)
        <p class="ax-nota">Colunas esmaecidas são semanas parciais: entram só os dias do período. A dica e a tabela mostram quantos.</p>
    @endif
</div>
<script>
    // Dica das colunas: hover, toque e teclado (setas, Home/End, Esc). Os listeners moram nos
    // elementos do #app, que o SPA descarta na troca de página, então não há o que limpar.
    // Texto entra por textContent: rótulos e valores vêm de atributos, nunca viram HTML.
    (function () {
        document.querySelectorAll('[data-ax-grafico]').forEach(function (grafico) {
            if (grafico.dataset.ligado) return;
            grafico.dataset.ligado = '1';
            const area = grafico.querySelector('[data-ax-area]');
            const dica = grafico.querySelector('[data-ax-dica]');
            const colunas = Array.from(grafico.querySelectorAll('[data-ax-coluna]'));
            if (!area || !dica || colunas.length === 0) return;
            let ativa = -1;

            function el(tag, classe, texto) {
                const n = document.createElement(tag);
                if (classe) n.className = classe;
                if (texto !== undefined) n.textContent = texto;
                return n;
            }

            function mostrar(i) {
                if (i < 0 || i >= colunas.length) return;
                if (ativa >= 0) colunas[ativa].classList.remove('is-ativa');
                ativa = i;
                const c = colunas[i];
                c.classList.add('is-ativa');
                dica.replaceChildren(el('div', 'ax-dica-titulo', c.dataset.titulo), el('div', 'ax-dica-total', c.dataset.total));
                let linhas = [];
                try { linhas = JSON.parse(c.dataset.linhas || '[]'); } catch (e) { linhas = []; }
                linhas.forEach(function (l) {
                    const linha = el('div', 'ax-dica-linha');
                    const chave = el('i', 'ax-cor-' + Number(l[2]));
                    linha.append(chave, el('b', null, l[1]), el('span', null, l[0]));
                    dica.append(linha);
                });
                if (c.dataset.extra) dica.append(el('div', 'ax-dica-extra', c.dataset.extra));
                dica.hidden = false;
                const larguraArea = area.clientWidth;
                const centro = c.offsetLeft + c.offsetWidth / 2;
                const largura = dica.offsetWidth;
                const esquerda = Math.max(0, Math.min(larguraArea - largura, centro - largura / 2));
                dica.style.left = esquerda + 'px';
            }

            function esconder() {
                if (ativa >= 0) colunas[ativa].classList.remove('is-ativa');
                ativa = -1;
                dica.hidden = true;
            }

            area.addEventListener('pointermove', function (e) {
                const c = e.target.closest('[data-ax-coluna]');
                if (c) mostrar(colunas.indexOf(c));
            });
            area.addEventListener('pointerdown', function (e) {
                const c = e.target.closest('[data-ax-coluna]');
                if (c) mostrar(colunas.indexOf(c));
            });
            area.addEventListener('pointerleave', function (e) {
                if (e.pointerType === 'mouse' && document.activeElement !== area) esconder();
            });
            area.addEventListener('focus', function () { mostrar(ativa >= 0 ? ativa : colunas.length - 1); });
            area.addEventListener('blur', esconder);
            area.addEventListener('keydown', function (e) {
                const destino = { ArrowLeft: ativa - 1, ArrowRight: ativa + 1, Home: 0, End: colunas.length - 1 }[e.key];
                if (destino !== undefined) {
                    e.preventDefault();
                    mostrar(Math.max(0, Math.min(colunas.length - 1, destino)));
                } else if (e.key === 'Escape') {
                    esconder();
                }
            });
        });
    })();
</script>
