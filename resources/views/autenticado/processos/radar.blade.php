<x-abas-produto familia="processos" atual="radar" />
<link rel="stylesheet" href="{{ asset('css/radar-distribuicao.css') }}?v={{ filemtime(public_path('css/radar-distribuicao.css')) }}">
{{-- Radar de distribuição: processo NOVO por tema e região, sem parte conhecida. Lê o índice da
     Lista de Distribuição do eproc do TJSP (RadarDistribuicaoService). Só admin no teste.

     Uma tela para índice, ficha, cadastro e edição: lista "Meus radares" à esquerda e o painel do
     radar à direita. `data-etapa` diz o que o CELULAR mostra (lista OU painel); no desktop as duas
     colunas aparecem sempre. Trocar de radar, de aba ou de página troca só o painel
     (public/js/radar-distribuicao.js, navegação local do SPA). Doc: docs/produtos/radar-distribuicao/README.md --}}
@php
    $radares = $radares ?? collect();
    $painel = $painel ?? ['modo' => 'vazio'];
    $etapa = $etapa ?? 'lista';
    $selecionado = $selecionado ?? null;
@endphp

<div class="rd" data-rd-raiz data-spa-init="initRadarDistribuicao" data-etapa="{{ $etapa }}" data-selecionado="{{ $selecionado }}"
     data-rd-contagens="{{ route('app.processos.radar.contagens') }}">
    <div class="rd-barra">
        <div class="rd-busca rd-busca-radar">
            <svg width="16" height="16" class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" id="rd-busca-radar" class="rd-campo-texto" placeholder="Buscar radar"
                   aria-label="Buscar radar pelo nome ou pelos filtros" aria-controls="rd-itens" autocomplete="off" @disabled($radares->isEmpty())>
        </div>
        <a href="{{ route('app.processos.radar.create') }}" class="rd-botao rd-botao-primario" data-link data-no-active data-rd-chave="novo">
            <svg width="16" height="16" class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            Novo radar
        </a>
    </div>

    <div class="rd-grade">
        <aside class="rd-col-lista rd-cartao" aria-labelledby="rd-titulo-lista">
            <div class="rd-lista-topo">
                <h2 id="rd-titulo-lista" class="rd-titulo-secao" tabindex="-1" data-rd-foco-lista>Meus radares</h2>
                <label class="rd-sr" for="rd-ordem">Ordenar radares</label>
                <select id="rd-ordem" class="rd-select" @disabled($radares->count() < 2)>
                    <option value="recentes">Mais recentes</option>
                    <option value="nome">Nome (A–Z)</option>
                    <option value="achados">Mais achados</option>
                </select>
            </div>
            <div data-rd-lista>
                @include('autenticado.processos._radar-lista', ['radares' => $radares, 'selecionado' => $selecionado])
            </div>
            <p class="rd-lista-sem-resultado" data-rd-sem-resultado role="status" hidden></p>
        </aside>

        <section class="rd-col-painel rd-cartao" data-rd-painel data-modo="{{ $painel['modo'] }}" aria-label="Radar selecionado">
            @include('autenticado.processos._radar-painel', ['painel' => $painel])
        </section>
    </div>

    @include('autenticado.processos._radar-cobertura')
</div>

<script src="{{ asset('js/radar-distribuicao.js') }}?v={{ filemtime(public_path('js/radar-distribuicao.js')) }}" data-spa-init="initRadarDistribuicao"></script>
