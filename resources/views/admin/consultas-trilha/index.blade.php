@component('admin.partials.gaveta', ['id' => 'trilha', 'parametros' => ['aba', 'page', 'lote', 'execucao'], 'titulo' => 'Trilha de consultas e monitoramento', 'icone' => 'lista', 'larga' => true])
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
            'em_emissao', 'em_orcamento' => ['var(--ui-tint-amber-text)', 'var(--ui-tint-amber-bg)'],
            'cancelado' => ['#1d4ed8', '#eff6ff'],
            'erro_participante' => ['#b45309', '#fffbeb'],
            'retry' => ['#b45309', '#fffbeb'],
            'fatal' => ['#dc2626', '#fef2f2'],
            default => ['#6b7280', '#f9fafb'],
        };
    };
    $_rotulo = [
        'em_emissao' => 'Aguardando emissão',
        // Cadeia dominial antes da emissão: orçamento do cartório, aprovação ou pagamento (detalhe na linha).
        'em_orcamento' => 'Em orçamento',
        'cancelado' => 'cancelado',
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
<div class="min-h-screen ">
    <div class="admin-page trilha-pagina w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6" data-admin-intro>

        </div>


        {{-- Uma aba por unidade (20/10/2026): pedido, certidão monitorada, processo/parte/OAB
             monitorado e chamada fora de pedido. Trocar de aba leva pessoa, período e busca. --}}
        @php
            $_comum = array_filter(array_intersect_key($filtros, array_flip(['user', 'de', 'ate', 'q'])))
                + (($filtros['escopo'] ?? null) === \App\Services\Admin\TrilhaConsultasService::ESCOPO_PESSOA ? ['escopo' => $filtros['escopo']] : []);
            $_abas = [
                'trilha-pedidos' => ['Pedidos', route('app.admin.consultas', ['gaveta' => 'trilha'] + $_comum)],
                'trilha-certidoes' => ['Certidões monitoradas', route('app.admin.consultas', ['gaveta' => 'trilha'] + ['aba' => 'certidoes'] + $_comum)],
                'trilha-processos' => ['Processos e OAB monitorados', route('app.admin.consultas', ['gaveta' => 'trilha'] + ['aba' => 'processos'] + $_comum)],
                'trilha-fora' => ['Fora de pedido', route('app.admin.consultas', ['gaveta' => 'trilha'] + ['aba' => 'fora'] + $_comum)],
            ];
        @endphp
        <x-admin.abas :abas="$_abas" :ativa="'trilha-'.$aba" rotulo="Abas da trilha de consultas" class="mb-4"
            :contagens="['trilha-pedidos' => $emAndamento->count(), 'trilha-fora' => $semCliente]"
            :tons="['trilha-pedidos' => '#047857']" />

        <p class="text-sm adm-secundario mb-4">Horários de Brasília.</p>

        @if(filled($filtros['lote'] ?? null))
            <div class="mb-3 flex items-center gap-2">
                <span class="px-2 py-0.5 rounded text-sm font-mono" style="color:var(--ui-tint-action-text);background-color:var(--ui-tint-action-bg)">lote #{{ $filtros['lote'] }}</span>
                <a href="{{ route('app.admin.consultas', ['gaveta' => 'trilha'] + array_filter(array_merge($filtros, ['lote' => null]))) }}" class="text-sm adm-secundario hover:adm-tinta">soltar o lote</a>
            </div>
        @endif

        @include('admin.consultas-trilha._cartoes', ['cartoes' => $cartoes])

        @include('admin.consultas-trilha._filtros')


        @include('admin.consultas-trilha.abas._'.$aba)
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

    /* Celular: a caixa da lista some e cada linha vira cartão (grid em `admin-console.css`, redesenho
       de 21/10/2026). O status do pedido vira um selo pequeno ao lado do número. */
    @media (max-width: 767px) {
        .trilha-pagina .trilha-caixa { background: transparent; border: 0; border-radius: 0; overflow: visible; }
        .trilha-pagina .trilha-status {
            font-size: .75rem; padding: .0625rem .375rem; border-radius: .25rem;
            background: var(--ui-surface-strong); color: var(--ui-text-soft);
        }
    }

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

@endcomponent
