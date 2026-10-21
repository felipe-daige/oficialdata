@php
    use App\Support\Dinheiro;
    use App\Support\Documento;
    use App\Support\HoraBr;

    // Tom pelo DESFECHO, não pela família do código: sucesso verde, recusa da origem sobre o alvo
    // âmbar (não é defeito nosso), falha nossa/transitória vermelha.
    $_tom = function (?string $status): array {
        return match ($status) {
            'sucesso' => ['#047857', '#ecfdf5'],
            'nao_encontrado', 'indeterminado', 'sem_emissao' => ['#1d4ed8', '#eff6ff'],
            // A chamada deu certo, mas nem todas as partes (TRFs) emitiram — ver `partes` na linha.
            'parcial' => ['#b45309', '#fffbeb'],
            'em_emissao' => ['var(--ui-tint-amber-text)', 'var(--ui-tint-amber-bg)'],
            'erro_participante' => ['#b45309', '#fffbeb'],
            'retry' => ['#b45309', '#fffbeb'],
            'fatal' => ['#dc2626', '#fef2f2'],
            default => ['#6b7280', '#f9fafb'],
        };
    };
    $_rotulo = [
        'em_emissao' => 'Aguardando emissão',
        'sucesso' => 'sucesso',
        'nao_encontrado' => 'nada consta',
        'indeterminado' => 'indeterminado',
        // A origem respondeu, não havia o que emitir, e o valor voltou ao cliente.
        'sem_emissao' => 'sem emissão · estornado',
        'parcial' => 'parcial',
        // Fonte que não vale para o tipo do alvo (ex.: mandado de prisão para CNPJ). Sem rótulo, o
        // selo saía com a chave crua "nao_aplicavel".
        'nao_aplicavel' => 'não se aplica',
        'erro_participante' => 'recusa da origem',
        'retry' => 'falha temporária',
        'fatal' => 'falha permanente',
    ];

    // A listagem mantém um grupo fechado por consulta em qualquer tamanho de tela.
    // Só o acesso direto a um lote abre seus detalhes automaticamente.
    $_expandir = filled($filtros['lote'] ?? null);

    // Selo do bloco de monitoramento. Tokens de tema, não hex: precisa ler no claro e no escuro.
    // Fica neste bloco do topo: um bloco PHP aberto depois das diretivas inline compila errado.
    $_tomMonitor = fn (string $desfecho): array => match ($desfecho) {
        'novidade' => ['var(--ui-tint-green-text)', 'var(--ui-tint-green-bg)'],
        'indisponivel', 'nao_executada' => ['var(--ui-tint-amber-text)', 'var(--ui-tint-amber-bg)'],
        'sem_resposta' => ['var(--ui-tint-red-text)', 'var(--ui-tint-red-bg)'],
        default => ['var(--ui-tint-action-text)', 'var(--ui-tint-action-bg)'],
    };
    // Selo da situação do monitoramento (bloco "Monitoramentos"), mesmos tokens de tema.
    $_tomSituacao = fn (string $situacao): array => match ($situacao) {
        'ativo' => ['var(--ui-tint-green-text)', 'var(--ui-tint-green-bg)', 'em monitoramento'],
        'pausado' => ['var(--ui-tint-amber-text)', 'var(--ui-tint-amber-bg)', 'pausado'],
        default => ['var(--ui-text-muted)', 'var(--ui-surface-muted)', 'encerrado'],
    };
    // Datas gravadas em UTC (convenção do Laravel), exibidas na hora de São Paulo.
    $_fmt = fn ($d, string $formato = 'd/m/Y H:i'): ?string => HoraBr::de($d, $formato);
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page trilha-pagina w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6" data-admin-intro>
            <h1 class="sr-only" data-admin-title>Admin — Trilha de consultas</h1>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'trilha-consultas'])

        {{-- Uma aba por unidade (20/10/2026): pedido, certidão monitorada, processo/parte/OAB
             monitorado e chamada fora de pedido. Trocar de aba leva pessoa, período e busca. --}}
        @php
            $_comum = array_filter(array_intersect_key($filtros, array_flip(['user', 'de', 'ate', 'q'])))
                + (($filtros['escopo'] ?? null) === \App\Services\Admin\TrilhaConsultasService::ESCOPO_PESSOA ? ['escopo' => $filtros['escopo']] : []);
            $_abas = [
                'trilha-pedidos' => ['Pedidos', route('app.admin.consultas', $_comum)],
                'trilha-certidoes' => ['Certidões monitoradas', route('app.admin.consultas', ['aba' => 'certidoes'] + $_comum)],
                'trilha-processos' => ['Processos e OAB monitorados', route('app.admin.consultas', ['aba' => 'processos'] + $_comum)],
                'trilha-fora' => ['Fora de pedido', route('app.admin.consultas', ['aba' => 'fora'] + $_comum)],
            ];
        @endphp
        <x-admin.abas :abas="$_abas" :ativa="'trilha-'.$aba" rotulo="Abas da trilha de consultas" class="mb-4"
            :contagens="['trilha-pedidos' => $emAndamento->count(), 'trilha-fora' => $semCliente]"
            :tons="['trilha-pedidos' => '#047857']" />

        <p class="text-sm text-gray-500 mb-4">Horários de Brasília.</p>

        @if(filled($filtros['lote'] ?? null))
            <div class="mb-3 flex items-center gap-2">
                <span class="px-2 py-0.5 rounded text-sm font-mono" style="color:var(--ui-tint-action-text);background-color:var(--ui-tint-action-bg)">lote #{{ $filtros['lote'] }}</span>
                <a href="{{ route('app.admin.consultas', array_filter(array_merge($filtros, ['lote' => null]))) }}" class="text-sm text-gray-500 hover:text-gray-900">soltar o lote</a>
            </div>
        @endif

        @include('autenticado.admin.consultas._filtros')

        {{-- Seletor de situação das duas abas de monitoramento: os encerrados ficam na mesma lista,
             atrás de um clique, em vez de virar uma quarta lista. --}}
        @php
            $_situacoes = function (object $contagem) use ($filtros, $aba): array {
                $base = array_filter(array_merge($filtros, ['monitoramento_situacao' => null, 'aba' => $aba, 'escopo' => ($filtros['escopo'] ?? null) === 'pessoa' ? 'pessoa' : null]));

                return [
                    [null, 'Todos', $contagem->ativos + $contagem->pausados + $contagem->encerrados, route('app.admin.consultas', $base)],
                    ['ativo', 'Em monitoramento', $contagem->ativos, route('app.admin.consultas', $base + ['monitoramento_situacao' => 'ativo'])],
                    ['pausado', 'Pausados', $contagem->pausados, route('app.admin.consultas', $base + ['monitoramento_situacao' => 'pausado'])],
                    ['encerrado', 'Encerrados', $contagem->encerrados, route('app.admin.consultas', $base + ['monitoramento_situacao' => 'encerrado'])],
                ];
            };
        @endphp

        @include('autenticado.admin.consultas.abas._'.$aba)
    </div>
</div>

<style>
    /* A linha escolhida ganha faixa navy à esquerda em vez de fundo forte: a coluna de números é
       o conteúdo, e um bloco colorido atrás dela atrapalharia a leitura. */
    .trilha-pessoa--ativa {
        background-color: var(--ui-tint-action-bg);
        box-shadow: inset 3px 0 0 var(--ui-tint-action-text);
    }

    /* No celular o painel usa a largura toda da barra: 320px fixos num viewport de 390 sobram
       margem à direita e ainda apertam e-mail e número na mesma linha. */
    @media (max-width: 767px) {
        .trilha-pessoa-painel {
            width: 100%;
        }
    }

    /* Em 320px "#603 concluido" não cabe ao lado da data e o navegador quebrava DENTRO da
       palavra ("conclui/do"). Cada pedaço fica inteiro e desce junto quando falta largura. */
    @media (max-width: 767px) {
        .trilha-lotes .trilha-cel--pedido {
            flex-wrap: wrap;
        }
        .trilha-lotes .trilha-cel--pedido > * {
            white-space: nowrap;
        }
    }

    /* Celular (2026-09-24): um card por pedido, sem a moldura da caixa em volta — antes era card
       dentro de card, com borda e respiro dobrados. Escopo `.trilha-pagina` para ganhar do
       `.tabela-cards` genérico do app.css sem mexer nele (lá o `tr` vira card branco). */
    @media (max-width: 767px) {
        .trilha-pagina .trilha-caixa { background: transparent; border: 0; border-radius: 0; overflow: visible; }
        .trilha-pagina .trilha-resumo {
            display: block; padding: .75rem; margin-bottom: .75rem;
            background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: .5rem;
        }
        .trilha-pagina .trilha-resumo__titulo { display: block; font-size: .9375rem; margin-bottom: .5rem; }
        .trilha-pagina .trilha-resumo__dinheiro { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .5rem; }
        .trilha-pagina .trilha-sep { display: none; }
        .trilha-pagina .trilha-kpi { display: flex; flex-direction: column; font-size: .75rem; line-height: 1.3; }
        .trilha-pagina .trilha-kpi strong { font-size: .9375rem; }
        .trilha-pagina .trilha-resumo__alerta { grid-column: 1 / -1; margin: 0 !important; justify-self: start; }

        .trilha-pagina .trilha-lotes > tbody {
            display: block; margin-bottom: .5rem; overflow: hidden;
            background: var(--ui-surface); border: 1px solid var(--ui-border) !important; border-radius: .5rem;
        }
        .trilha-pagina .trilha-lotes > tbody[data-aberto="1"] { border-color: var(--ui-action) !important; }
        .trilha-pagina .trilha-lotes .trilha-lote-cab {
            margin: 0; border: 0; border-radius: 0; background: transparent; padding: .5rem 0;
            grid-template-areas:
                "pedido   data"
                "usuario  usuario"
                "alvo     alvo"
                "fontes   fontes"
                "dinheiro dinheiro";
            gap: .125rem .5rem;
        }
        .trilha-pagina .trilha-lotes .trilha-lote-cab > td { padding: .125rem .75rem !important; }
        .trilha-pagina .trilha-lotes .trilha-cel--pedido { justify-content: flex-start; align-items: center; }
        .trilha-pagina .trilha-status {
            font-size: .75rem; padding: .0625rem .375rem; border-radius: .25rem;
            background: var(--ui-surface-strong); color: var(--ui-text-soft);
        }
        .trilha-pagina .trilha-lotes .trilha-cel--data { font-size: .8125rem; }
        .trilha-pagina .trilha-lotes .trilha-lote-cab--assincrona {
            grid-template-areas: "pedido pedido" "usuario usuario" "alvo alvo" "fontes fontes" "data data" "dinheiro dinheiro";
        }
        .trilha-pagina .trilha-lotes .trilha-lote-cab--assincrona .trilha-cel--data {
            display: block; text-align: left; white-space: normal;
        }
        .trilha-pagina [data-tempos-pedido] {
            display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .375rem; font-size: .875rem;
        }
        .trilha-pagina [data-tempos-pedido] > div:not([data-tempo-etapa]) { grid-column: 1 / -1; }
        .trilha-pagina [data-tempo-etapa] > .font-semibold { display: block; }
        .trilha-pagina .trilha-rotulo-mobile { display: block; font-size: .6875rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--ui-text-faint); }
        .trilha-pagina .trilha-lotes .trilha-cel--alvo { padding: .25rem .75rem .375rem !important; }
        .trilha-pagina .trilha-alvo {
            padding: .5rem .625rem; border-radius: .375rem;
            background: var(--ui-tint-action-bg); border-left: 3px solid var(--ui-action);
        }
        .trilha-pagina .trilha-lotes .trilha-cel--alvo .text-gray-900 { font-size: 1.0625rem; font-weight: 700; line-height: 1.3; }
        .trilha-pagina .trilha-lotes .trilha-cel--alvo .font-mono { font-size: .875rem; color: var(--ui-text-soft); }
        .trilha-pagina .trilha-alvo-fonte .text-gray-900 { font-weight: 700; }
        .trilha-pagina .trilha-lotes .trilha-cel--alvo .trilha-alvo__doc-principal { font-size: 1rem; color: var(--ui-text); }
        .trilha-pagina .trilha-quem { display: block; font-size: .9375rem; line-height: 1.35; }
        .trilha-pagina .trilha-quem-desktop { display: none; }
        .trilha-pagina .trilha-quem__rotulo { font-size: .8125rem; color: var(--ui-text-muted); }
        .trilha-pagina .trilha-quem__nome { font-weight: 700; color: var(--ui-text); }
        .trilha-pagina .trilha-quem__conta { font-size: .8125rem; color: var(--ui-text-muted); }
        .trilha-pagina .trilha-lotes .trilha-cel--fontes { padding-top: .375rem !important; }
        .trilha-pagina .trilha-lotes .trilha-cel--fontes > div:first-child { display: none; }
        .trilha-pagina .trilha-lotes .trilha-cel--dinheiro,
        .trilha-pagina .trilha-lotes .trilha-cel--dinheiro > * { text-align: left; white-space: normal; }
        .trilha-pagina .trilha-lotes .trilha-cel--dinheiro { margin-top: .375rem; padding-top: .5rem !important; border-top: 1px dashed var(--ui-border-soft) !important; }
        .trilha-pagina .trilha-dinheiro { display: flex; flex-wrap: wrap; gap: .125rem .875rem; font-size: .8125rem; }

        .trilha-pagina .trilha-lotes .trilha-fontes { border-top: 1px solid var(--ui-border-soft) !important; background: var(--ui-surface-muted) !important; padding-top: .5rem !important; }
        /* Data e custo dividiam a mesma linha com rótulos em caixa-alta de 14px e se sobrepunham
           ("16:59" por baixo de "CUSTO PROVEDOR"). Rótulo pequeno e sem caixa-alta, colado ao
           valor, e data sozinha na linha dela. */
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela tr {
            background: var(--ui-surface); border: 1px solid var(--ui-border-soft); border-radius: .375rem;
            grid-template-areas:
                "alvo       alvo"
                "fonte      fonte"
                "resultado  resultado"
                "codigo     custo"
                "codigo     cobrado"
                "data       data";
            gap: .125rem .75rem;
        }
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela td[data-label] {
            display: flex; justify-content: flex-start; align-items: baseline; gap: .375rem; font-size: .8125rem;
        }
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela td[data-label]::before {
            font-size: .75rem; font-weight: 600; text-transform: none; letter-spacing: 0; margin: 0;
        }
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela .trilha-fcel--custo,
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela .trilha-fcel--cobrado { justify-content: flex-end; }
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela .trilha-fcel--cobrado { grid-area: cobrado; }
        /* Resultado EMPILHA: selo, motivo e tentativas. Em linha (flex da regra acima) o selo caía
           por cima do motivo, que virava uma coluna de 200px, e "4 tentativa(s)" quebrava letra a
           letra ao lado — foi o card do CENPROT-SP no lote 747. */
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela .trilha-fcel--resultado {
            flex-direction: column; align-items: flex-start; gap: .25rem;
        }
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela .trilha-fcel--resultado > * { margin-top: 0 !important; max-width: 100%; }
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela .trilha-fcel--resultado > div { font-size: .8125rem; line-height: 1.4; }
        /* O `min-width: 0` genérico espremia o código até "20 / 0" ao lado de "não faturada". */
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela .trilha-fcel--codigo { flex-wrap: wrap; }
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela .trilha-fcel--codigo > * { white-space: nowrap; flex-shrink: 0; }
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela .trilha-fcel--fonte > div > div:first-child { font-weight: 600; }
    }

    @media (max-width: 359px) {
        .trilha-pagina [data-tempos-pedido] { grid-template-columns: 1fr; }
        .trilha-pagina [data-tempo-etapa] { display: grid; grid-template-columns: 6rem minmax(0, 1fr); gap: 0 .375rem; }
        .trilha-pagina [data-tempo-etapa] > .font-semibold { white-space: nowrap; }
        .trilha-pagina [data-tempo-etapa] > div { grid-column: 2; }
    }

    .trilha-rotulo-mobile { display: none; }
    .trilha-quem { display: none; }
    .trilha-cel--alvo .text-gray-900, .trilha-alvo-fonte .text-gray-900 { font-weight: 600; }

    /* Dedo não é ponteiro fino: a linha volta ao alvo de 44px que o design system pede, sem
       inflar o desktop, onde a lista precisa caber sem virar rolagem infinita. */
    @media (pointer: coarse) {
        .trilha-pessoa-painel [data-pessoa-opcao] {
            min-height: 44px;
        }
    }
</style>

<script>
(function () {
    if (window._cleanupFunctions && window._cleanupFunctions.trilhaPessoa) {
        window._cleanupFunctions.trilhaPessoa();
    }

    // Conta a partir da duração calculada pelo servidor: o relógio/fuso do navegador não interfere.
    var inicioContadores = performance.now();
    var contadores = Array.from(document.querySelectorAll('[data-trilha-decorrido-ms]'));
    function atualizarContadores() {
        contadores.forEach(function (contador) {
            var segundos = Math.floor((Number(contador.dataset.trilhaDecorridoMs) + performance.now() - inicioContadores) / 1000);
            var horas = Math.floor(segundos / 3600), minutos = Math.floor((segundos % 3600) / 60);
            contador.textContent = horas ? horas + ' h ' + minutos + ' min'
                : minutos ? minutos + ' min ' + (segundos % 60) + ' s' : segundos + ' s';
        });
    }
    var intervaloContadores = contadores.length ? setInterval(atualizarContadores, 1000) : null;

    function fecharPops(exceto) {
        document.querySelectorAll('[data-pop-panel]').forEach(function (p) {
            if (p === exceto) return;
            p.classList.add('hidden');
            var ch = p.parentElement.querySelector('[data-pop-chevron]');
            if (ch) ch.style.transform = '';
        });
    }

    function onClick(e) {
        var toggle = e.target.closest('[data-pop-toggle]');
        if (toggle) {
            e.preventDefault();
            var panel = toggle.parentElement.querySelector('[data-pop-panel]');
            var aberto = !panel.classList.contains('hidden');
            fecharPops();
            if (!aberto) {
                panel.classList.remove('hidden');
                var ch = toggle.querySelector('[data-pop-chevron]');
                if (ch) ch.style.transform = 'rotate(180deg)';
                var busca = panel.querySelector('[data-pessoa-busca]');
                if (busca) busca.focus();
            }
            return;
        }

        // Escolher a linha JÁ aplica o filtro: o operador veio trocar de pessoa, não preencher um
        // formulário. O submit leva junto fonte, período e busca que já estavam na tela.
        var opcao = e.target.closest('[data-pessoa-opcao]');
        if (opcao) {
            e.preventDefault();
            var form = opcao.closest('form');
            form.querySelector('[data-pessoa-user]').value = opcao.dataset.user || '';
            form.querySelector('[data-pessoa-escopo]').value = opcao.dataset.escopo || 'conta';
            form.requestSubmit ? form.requestSubmit() : form.submit();
            return;
        }

        if (!e.target.closest('[data-pop-panel]')) fecharPops();
    }

    function onBusca(e) {
        var campo = e.target.closest('[data-pessoa-busca]');
        if (!campo) return;
        var termo = campo.value.trim().toLowerCase();
        var lista = campo.closest('[data-pop-panel]').querySelector('[data-pessoa-lista]');
        var achou = 0;

        lista.querySelectorAll('[data-pessoa-opcao]').forEach(function (linha) {
            var bate = !termo || (linha.dataset.busca || '').indexOf(termo) !== -1;
            linha.hidden = !bate;
            if (bate) achou++;
        });

        // Bloco de conta sem nenhuma linha visível some inteiro, senão sobram separadores órfãos.
        lista.querySelectorAll(':scope > div').forEach(function (bloco) {
            var visiveis = bloco.querySelectorAll('[data-pessoa-opcao]:not([hidden])').length;
            bloco.hidden = visiveis === 0;
        });

        var vazio = lista.querySelector('[data-pessoa-vazio]');
        if (vazio) vazio.classList.toggle('hidden', achou > 0);
    }

    function onKey(e) {
        if (e.key === 'Escape') fecharPops();
    }

    document.addEventListener('click', onClick);
    document.addEventListener('input', onBusca);
    document.addEventListener('keydown', onKey);

    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.trilhaPessoa = function () {
        if (intervaloContadores !== null) clearInterval(intervaloContadores);
        document.removeEventListener('click', onClick);
        document.removeEventListener('input', onBusca);
        document.removeEventListener('keydown', onKey);
    };
})();
</script>
