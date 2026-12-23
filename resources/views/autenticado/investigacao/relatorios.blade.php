@extends('autenticado.investigacao._painel-estudio', ['titulo' => 'Relatórios', 'descricao' => 'Escolha um relatório e confira o valor final antes de confirmar a compra.'])

@section('acao')
    <a href="#pedidos" class="secondary" aria-label="Meus Pedidos ({{ $paginacao->total() }})">Pedidos ({{ $paginacao->total() }})</a>
@endsection

@section('painel')
    @php
        $descricoes = [
            'essencial' => 'Cadastro, certidões, processos e restrições de um CPF ou CNPJ em um estado.',
            'completo' => 'Tudo do Essencial, mais score, negativações e renda estimada para CPF.',
            'bens' => 'Indícios de patrimônio e vínculos com até cinco empresas. Cartórios são cobrados à parte.',
            'imovel' => 'Matrícula, vendedor e riscos da compra de um imóvel. A taxa do cartório é cobrada à parte.',
            'inquilino' => 'Crédito, processos de locação e parecer de risco para alugar a uma pessoa ou empresa.',
        ];
    @endphp
    <section class="reportOffers" aria-label="Comprar relatório">
        @foreach($ofertas as $tipo => $preco)
            <article>
                <h2 data-titulo-estudio>{{ $tipos[$tipo] }}</h2>
                <p>{{ $descricoes[$tipo] }}</p>
                <div class="offerPrice">
                    A partir de
                    @include('autenticado.relatorios._preco', ['precoOriginal' => $preco])
                </div>
                <a class="primary" data-titulo-estudio href="{{ route('app.relatorios.index', ['tipo' => $tipo, 'estudio' => 1]) }}">
                    Escolher {{ $tipos[$tipo] }}
                </a>
            </article>
        @endforeach
        @if($precoJudicial !== null)
            <article>
                <h2>Judicial</h2>
                <p>Certidões e processos de um CPF ou CNPJ. As fontes são cobradas conforme o orçamento.</p>
                <div class="offerPrice">
                    Serviço a partir de
                    <strong>R$ {{ number_format($precoJudicial, 2, ',', '.') }}</strong>
                </div>
                <a class="primary" href="{{ route('app.relatorios.judicial') }}">Escolher Judicial</a>
            </article>
        @endif
    </section>
    <h2 id="pedidos">Meus Pedidos</h2>
    <form class="reportFilters" method="get" action="{{ route('app.relatorios.historico') }}#pedidos">
        <input type="hidden" name="estudio" value="1">
        <label class="search">
            <span data-icon="busca"></span>
            <input type="search" name="busca" aria-label="Nome, CPF ou CNPJ" placeholder="Nome, CPF ou CNPJ" maxlength="100" value="{{ $filtros['busca'] ?? '' }}">
        </label>
        <select name="tipo" aria-label="Tipo de Relatório">
            <option value="">Todos os relatórios</option>
            @foreach($tipos as $tipo => $nome)
                <option data-titulo-estudio value="{{ $tipo }}" @selected(($filtros['tipo'] ?? '') === $tipo)>{{ $nome }}</option>
            @endforeach
        </select>
        <select name="status" aria-label="Situação">
            <option value="">Todas as situações</option>
            @foreach(['fila' => 'Na fila', 'processando' => 'Processando', 'aguardando_dados' => 'Aguardando dados', 'vigiando' => 'Em acompanhamento', 'pronto' => 'Pronto', 'falhou' => 'Falhou'] as $status => $nome)
                <option value="{{ $status }}" @selected(($filtros['status'] ?? '') === $status)>{{ $nome }}</option>
            @endforeach
        </select>
        <label>De <input type="date" name="data_inicio" value="{{ $filtros['data_inicio'] ?? '' }}"></label>
        <label>Até <input type="date" name="data_fim" value="{{ $filtros['data_fim'] ?? '' }}"></label>
        <div class="flex">
            <button class="primary">Filtrar</button>
            @if(array_filter($filtros))
                <a href="{{ route('app.relatorios.historico', ['estudio' => 1]) }}#pedidos">Limpar</a>
            @endif
        </div>
    </form>
    <div class="reportList">
        @forelse($historico as $pedido)
            <article>
                <div class="reportTarget">
                    <span class="ico" data-icon="doc"></span>
                    <div>
                        <h2 data-titulo-estudio>{{ $pedido['nome'] ?: $pedido['documento'] }}</h2>
                        <small><span data-titulo-estudio>{{ $pedido['tipo_rotulo'] }}</span> @if($pedido['nome']) · {{ $pedido['documento'] }} @endif</small>
                    </div>
                </div>
                <div>
                    <b>{{ $pedido['arquivo_expirado'] ? 'PDF expirado' : $pedido['rotulo'] }}</b>
                    <small>{{ $pedido['pedido_em'] }} · {{ $pedido['preco_label'] }}</small>
                    @if($pedido['estornado'])<small>Valor devolvido</small>@endif
                    @if($pedido['cobertura_parcial'])<small>Entrega parcial</small>@endif
                </div>
                <div class="reportActions">
                    <a href="{{ route('app.relatorios.index', ['pedido' => $pedido['id'], 'estudio' => 1]) }}">{{ $pedido['aberto'] ? 'Acompanhar' : 'Ver pedido' }}</a>
                    @if($pedido['download_url'])
                        <a class="secondary" href="{{ $pedido['download_url'] }}" target="_blank" rel="noopener"><span data-icon="download"></span>Baixar PDF</a>
                    @endif
                </div>
            </article>
        @empty
            <div class="empty">
                <h2>{{ array_filter($filtros) ? 'Nenhum relatório encontrado' : 'Você ainda não pediu relatórios' }}</h2>
            </div>
        @endforelse
    </div>
    <x-estudio.paginacao :lista="$paginacao" />
@endsection
