{{-- Cobertura da BUSCA PROCESSUAL NACIONAL no card do catálogo (19/11/2026, pedido do Felipe).

     O mesmo mapa + tabela da página da documentação da API (`apis/partials/cobertura-tribunais`),
     dentro de um modal: "nacional" no nome não diz QUAIS tribunais entram, e quem compra procura o
     estado do cliente antes de pagar. Fonte única `CoberturaBuscaNacional` — a mesma composição
     que a busca roda —, então card e documentação nunca anunciam coberturas diferentes.

     Carregado sob demanda por `/app/consultas/cobertura/nacional` (`consulta-coberturas.js`): a
     composição custa ~0,5 s sem cache e não tem por que pesar a abertura do catálogo.

     Refeito no mesmo dia como "Modal A — estado primeiro" (escolha do Felipe entre 3 propostas): com
     os 27 estados no TJ, o mapa verde + tabela de 82 linhas da documentação não respondia mais nada
     — a pergunta que sobra é QUAIS tribunais entram no estado do cliente. Mapa em quadrados (um por
     UF, clicável no toque), select como alternativa acessível e um painel por estado com
     Estadual · Federal · Trabalho. Tudo sai pintado do servidor; o JS só troca qual painel aparece.
     Desde 20/11/2026 o miolo (mapa + painel) é `partials/cobertura-busca-nacional-mapa`, o MESMO
     da documentação da API, que só acrescenta a tabela completa embaixo. --}}
<x-modal-painel id="cobertura-nacional-modal" titulo="Onde a busca processual pesquisa" largura="46rem" :z="80"
                :fundo="false" fechar="window.fecharCoberturaNacional && window.fecharCoberturaNacional()"
                onclick="event.stopPropagation(); if (event.target === event.currentTarget) { window.fecharCoberturaNacional && window.fecharCoberturaNacional() }">
    <x-slot:subtitulo>Escolha o estado do seu cliente para ver os tribunais incluídos</x-slot:subtitulo>

    <x-slot:corpo>
        @include('autenticado.partials.cobertura-busca-nacional-mapa')
    </x-slot:corpo>

    <x-slot:rodape>
        <x-acoes-modal fechar="event.stopPropagation(); window.fecharCoberturaNacional && window.fecharCoberturaNacional()"
                       rotulo-cancelar="Fechar" class="justify-end" />
    </x-slot:rodape>
</x-modal-painel>
<script>
    // Handlers globais (onclick inline no botão do card), no mesmo padrão dos outros painéis de
    // cobertura: sobrevivem à re-navegação SPA sem religar listener.
    window.abrirCoberturaNacional = function () {
        if (!document.getElementById('cobertura-nacional-modal')) return;
        window.modalPainel('cobertura-nacional-modal', true);
    };
    window.fecharCoberturaNacional = function () {
        if (!document.getElementById('cobertura-nacional-modal')) return;
        window.modalPainel('cobertura-nacional-modal', false);
    };
    if (!window.__coberturaNacionalEsc) {
        window.__coberturaNacionalEsc = true;
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            var m = document.getElementById('cobertura-nacional-modal');
            if (m && !m.classList.contains('hidden')) window.fecharCoberturaNacional();
        });
    }
</script>
