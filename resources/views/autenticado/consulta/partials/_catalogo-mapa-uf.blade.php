{{-- Mapa do Brasil da DISPONIBILIDADE POR ESTADO, aberto pelo botão "N UFs" do card.

     Por que mapa e não lista: a pergunta é "o estado do meu cliente entra?", e ela se responde
     olhando, não lendo 27 linhas. A lista continua embaixo — quem sabe a sigla acha mais rápido
     procurando, e leitor de tela não enxerga contorno de SVG.

     Reaproveita os contornos IBGE de `relatorios/_mapa-ufs` SEM mexer naquele arquivo: o SVG é
     renderizado aqui e só as classes e a semântica são trocadas, como o radar e a vigilância já
     faziam. Um mapa só serve a TODOS os cards — quem troca as cores é o JS, a partir da tabela
     `#mapa-uf-cobertura`. Desenhar um SVG por fonte poria ~50 cópias do Brasil na mesma página.

     🔴 A cobertura sai de `CoberturaUf`, a MESMA fonte que o gate de execução consulta. Ver
     `App\Services\Consultas\Contracts\FonteCoberturaUf`. --}}
@php
    use App\Services\Consultas\Contracts\FonteCoberturaUf;
    use App\Support\Consultas\CoberturaUf;
    use App\Support\NomeFonte;
    use App\Support\Uf;

    // Só as fontes que a grade desenhou: a tabela acompanha o catálogo e não carrega cobertura de
    // fonte que o usuário não pode nem ver (a própria, para quem não é admin, entre elas).
    $mapaCobertura = [];
    foreach ((array) ($gruposFontes ?? []) as $grupoMapa) {
        foreach ((array) ($grupoMapa['fontes'] ?? []) as $fonteMapa) {
            $chaveMapa = $fonteMapa['chave'] ?? null;
            if ($chaveMapa === null || ($fonteMapa['cobertura_uf'] ?? null) === null) {
                continue;
            }
            $mapaCobertura[$chaveMapa] = [
                'nome' => NomeFonte::de($chaveMapa),
                // Compacto de propósito: 27 linhas × ~50 fontes na mesma página.
                'ufs' => collect(CoberturaUf::de($chaveMapa) ?? [])
                    ->map(fn ($linha) => array_filter([
                        'e' => substr($linha['estado'], 0, 1),
                        'n' => $linha['nota'],
                    ]))->all(),
            ];
        }
    }
@endphp
@if($mapaCobertura !== [])
{{-- O catálogo é partial compartilhado (consulta e monitoramento): a folha vem com ele, sob
     `@once`, para nenhuma tela incluir a grade e receber o mapa sem estilo. --}}
@once
<link rel="stylesheet" href="/css/consulta-mapa-uf.css?v={{ filemtime(public_path('css/consulta-mapa-uf.css')) }}">
@endonce
<script type="application/json" id="mapa-uf-cobertura">@json($mapaCobertura)</script>
<script type="application/json" id="mapa-uf-nomes">@json(Uf::NOMES)</script>

<x-modal-painel id="mapa-uf-modal" titulo="Disponibilidade por estado" largura="44rem" :z="80"
                :fundo="false" fechar="window.fecharMapaUf && window.fecharMapaUf()"
                onclick="event.stopPropagation(); if (event.target === event.currentTarget) { window.fecharMapaUf && window.fecharMapaUf() }">
    <x-slot:subtitulo><span id="mapa-uf-fonte" class="font-semibold"></span> · <span id="mapa-uf-contador"></span></x-slot:subtitulo>

    <x-slot:corpo>
        {{-- Legenda fora da área rolável: é a chave de leitura do mapa e não pode sair de vista. --}}
        <div class="mapa-uf__legenda" role="list">
            <span role="listitem"><i class="mapa-uf__amostra" data-estado="disponivel"></i>Atendido</span>
            <span role="listitem"><i class="mapa-uf__amostra" data-estado="homologacao"></i>Em homologação</span>
            <span role="listitem"><i class="mapa-uf__amostra" data-estado="indisponivel"></i>Sem cobertura</span>
        </div>
        <div class="mapa-uf__corpo">
            <div class="mapa-uf__desenho">
                @php
                    // Troca de classe/semântica só na saída; o arquivo de origem continua intacto.
                    $svgMapa = view('autenticado.relatorios._mapa-ufs')->render();
                    $svgMapa = str_replace(
                        ['class="rel-mapa"', 'role="group" aria-label="Selecione os estados do Brasil"'],
                        ['class="mapa-uf__svg" focusable="false"', 'role="img" aria-label="Mapa do Brasil com a disponibilidade por estado; a lista ao lado traz o mesmo dado em texto"'],
                        $svgMapa,
                    );
                    // Os estados saem do leitor de tela: quem navega por voz lê a LISTA, que diz
                    // o estado e o motivo — contorno de SVG não comunica disponibilidade.
                    $svgMapa = preg_replace(
                        '/<g class="rel-mapa__estado" data-mapa-uf="([A-Z]{2})"[^>]*>/',
                        '<g class="mapa-uf__estado" data-mapa-uf="$1" aria-hidden="true">',
                        $svgMapa,
                    );
                    $svgMapa = preg_replace('/<g class="rel-mapa__rotulo" data-mapa-rotulo="([A-Z]{2})"/', '<g class="mapa-uf__rotulo" data-mapa-rotulo="$1"', $svgMapa);
                    $svgMapa = str_replace(['rel-mapa__contorno', 'rel-mapa__linha'], ['mapa-uf__contorno', 'mapa-uf__linha'], $svgMapa);
                @endphp
                {!! $svgMapa !!}
            </div>
            <ul class="mapa-uf__lista" id="mapa-uf-lista"></ul>
        </div>
        <p class="mapa-uf__nota">Em homologação não se compra: o caminho existe e ainda não emite sozinho. A disponibilidade é conferida de novo antes de cobrar.</p>
    </x-slot:corpo>
</x-modal-painel>

@once
<script>
/**
 * Abre o mapa de um card. Um SVG só, repintado por fonte.
 *
 * O estado de cada UF vira atributo `data-estado` no `<g>` do desenho — a cor mora no CSS, que é
 * quem sabe responder ao tema claro/escuro. Pintar `fill` por JS daria um mapa certo no claro e
 * ilegível no escuro.
 */
(function () {
    var cobertura = null, nomes = null;
    var ROTULO = { disponivel: 'Atendido', homologacao: 'Em homologação', indisponivel: 'Sem cobertura' };
    var DE_LETRA = { d: 'disponivel', h: 'homologacao', i: 'indisponivel' };

    function tabela(id) {
        try { return JSON.parse(document.getElementById(id).textContent); } catch (e) { return {}; }
    }

    window.abrirMapaUf = function (chave) {
        cobertura = cobertura || tabela('mapa-uf-cobertura');
        nomes = nomes || tabela('mapa-uf-nomes');
        var dados = cobertura[chave];
        var caixa = document.getElementById('mapa-uf-modal');
        if (!dados || !caixa) return;

        var contagem = { disponivel: 0, homologacao: 0, indisponivel: 0 };
        var lista = document.getElementById('mapa-uf-lista');
        lista.textContent = '';

        Object.keys(dados.ufs).forEach(function (uf) {
            var linha = dados.ufs[uf] || {};
            var estado = DE_LETRA[linha.e] || 'indisponivel';
            contagem[estado]++;

            var alvo = caixa.querySelector('[data-mapa-uf="' + uf + '"]');
            if (alvo) alvo.setAttribute('data-estado', estado);
            var rotulo = caixa.querySelector('[data-mapa-rotulo="' + uf + '"]');
            if (rotulo) rotulo.setAttribute('data-estado', estado);

            var item = document.createElement('li');
            item.className = 'mapa-uf__item';
            item.setAttribute('data-estado', estado);
            var sigla = document.createElement('strong');
            sigla.textContent = uf;
            var nome = document.createElement('span');
            nome.textContent = nomes[uf] || uf;
            var selo = document.createElement('em');
            selo.textContent = ROTULO[estado];
            item.append(sigla, nome, selo);
            // O motivo só existe onde há algo a explicar; linha atendida não ganha texto vazio.
            if (linha.n) {
                var nota = document.createElement('small');
                nota.textContent = linha.n;
                item.appendChild(nota);
            }
            lista.appendChild(item);
        });

        document.getElementById('mapa-uf-fonte').textContent = dados.nome;
        document.getElementById('mapa-uf-contador').textContent =
            contagem.disponivel + (contagem.disponivel === 1 ? ' estado atendido' : ' estados atendidos')
            + (contagem.homologacao ? ' · ' + contagem.homologacao + ' em homologação' : '');

        alternar(true);
    };

    window.fecharMapaUf = function () { alternar(false); };

    /**
     * Quem abre é o controlador do PRÓPRIO componente (`modalPainel`, de `x-modal-painel`): é ele
     * que centraliza sobre a área de conteúdo — não sobre a janela, que a sidebar de 256px
     * desloca —, trava a rolagem do corpo e devolve o foco. O fallback de `classList` sozinho
     * abria a caixa encostada no canto superior esquerdo.
     */
    function alternar(abrir) {
        var caixa = document.getElementById('mapa-uf-modal');
        if (!caixa) return;
        if (window.modalPainel) return window.modalPainel('mapa-uf-modal', abrir);
        if (window.coberturaModal) return window.coberturaModal('mapa-uf-modal', abrir);
        caixa.classList.toggle('hidden', !abrir);
    }
})();
</script>
@endonce
@endif
