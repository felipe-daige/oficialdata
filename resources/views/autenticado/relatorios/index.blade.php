<x-abas-pagina familia="relatorios" atual="novo" :cabecalho="false" class="px-4 pt-4 sm:px-6" />
{{-- /app/relatorios — R1, relatório de pessoa ou empresa. Controller: RelatoriosController.
     Spec: docs/produtos/relatorios/r1-pessoa-empresa.md §8. Cores de badge sempre inline (#hex). --}}
<link rel="stylesheet" href="/css/relatorios.css?v={{ filemtime(public_path('css/relatorios.css')) }}">

@php
    $brl = fn (float $v) => 'R$ '.number_format($v, 2, ',', '.');
    $breve = ['bg' => '#e5e7eb', 'fg' => '#374151'];
    $atorRelatorios = app()->bound(\App\Support\AccountContext::class) ? app(\App\Support\AccountContext::class)->actor() : auth()->user();
@endphp

<div id="relatorios-container"
     data-spa-init="initRelatorios"
     data-passo-atual="1"
     data-estado-escopo="{{ auth()->id() }}:{{ $atorRelatorios?->id }}"
     data-precos-bens='@json($bensPrecosUf ?? [])'
     data-liberado="{{ $liberado ? '1' : '0' }}"
     data-tipo-inicial="{{ $tipoInicial ?? '' }}"
     data-cobertura='@json($cobertura)'
     data-observacoes-cobertura='@json($observacoesCobertura ?? [])'
     data-descoberta='@json($descoberta ?? [])'
     data-finalidade-min="{{ $finalidadeMin }}"
     data-inquilino-finalidade="{{ $inquilinoFinalidade ?? '' }}">
    @if($liberado && request()->query('estudio') === '1' && $atorRelatorios?->podeAcessarEstudio() && $atorRelatorios->id === auth()->id()
        && (!isset($accountContext) || ($accountContext->isOwner() && $accountContext->permits('consultas'))))
        <link rel="stylesheet" href="/css/estudio-gaveta.css?v={{ filemtime(public_path('css/estudio-gaveta.css')) }}">
        <link rel="stylesheet" data-estudio-alvos
              data-estudio-saldo="{{ app(\App\Services\SaldoService::class)->getBalance($atorRelatorios) }}"
              data-relogio-cota="{{ json_encode(\App\Support\Consultas\ContadorCota::relogioEstudio(auth()->user())) }}"
              href="/css/estudio-adicionar-alvo.css?v={{ filemtime(public_path('css/estudio-adicionar-alvo.css')) }}">
        <script src="/js/estudio-titulos.js?v={{ filemtime(public_path('js/estudio-titulos.js')) }}" defer></script>
        <script src="/js/estudio-identidade.js?v={{ filemtime(public_path('js/estudio-identidade.js')) }}" defer></script>
        <script src="/js/estudio-navegacao.js?v={{ filemtime(public_path('js/estudio-navegacao.js')) }}" defer></script>
        <script src="/js/estudio-relogio-cota.js?v={{ filemtime(public_path('js/estudio-relogio-cota.js')) }}"></script>
        <script src="/js/estudio-rodape-preco.js?v={{ filemtime(public_path('js/estudio-rodape-preco.js')) }}"></script>
        <script src="/js/estudio-pedido.js?v={{ filemtime(public_path('js/estudio-pedido.js')) }}"></script>
        <script src="/js/estudio-consumo.js?v={{ filemtime(public_path('js/estudio-consumo.js')) }}" defer></script>
        <script src="/js/estudio-gaveta.js?v={{ filemtime(public_path('js/estudio-gaveta.js')) }}" defer></script>
        <script type="module" src="/js/estudio-adicionar-alvo.js?v={{ filemtime(public_path('js/estudio-adicionar-alvo.js')) }}"></script>
    @endif
    <script type="application/json" data-relatorios-iniciais>@json(['historico' => $historico, 'pedidoSelecionado' => $pedidoSelecionado ?? null])</script>
    <div class="rel-wrap">
        <header class="rel-hero" data-rel-inicial>
            <div class="rel-hero__conteudo">
                <h1 class="rel-titulo" id="rel-modelos-titulo">Qual relatório você precisa?</h1>
            </div>
            @if($liberado)<a class="rel-historico-link" href="{{ route('app.relatorios.historico') }}" data-link>Seus relatórios <span aria-hidden="true">→</span></a>@endif
        </header>

        @if($liberado)
        <nav class="rel-navegacao" aria-label="Etapas do relatório">
            <span class="rel-navegacao__contagem" id="rel-etapa-contagem">Etapa 1 de 5</span>
            <ol>
                <li><button type="button" data-rel-passo="1" aria-current="step"><span>1</span>Relatório</button></li>
                <li><button type="button" data-rel-passo="2" disabled><span>2</span>Alvo</button></li>
                <li><button type="button" data-rel-passo="3" disabled><span>3</span>Cobertura</button></li>
                <li><button type="button" data-rel-passo="4" disabled><span>4</span>Processamento</button></li>
                <li><button type="button" data-rel-passo="5" disabled><span>5</span>PDF pronto</button></li>
            </ol>
            <p id="rel-resumo-escolhas" class="rel-ajuda" aria-live="polite">Escolha o relatório para começar.</p>
        </nav>
        @endif
        <section aria-labelledby="rel-modelos-titulo" class="rel-modelos" id="rel-modelos">
            <div class="rel-cards">
                <section class="rel-card rel-produto rel-card--essencial" aria-labelledby="rel-essencial-titulo">

                    <div class="rel-produto__identidade"><span class="rel-produto-icone" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 3 4 6v6c0 5 8 9 8 9s8-4 8-9V6l-8-3Z"/><path d="m8 12 3 3 5-6"/></svg></span><div><h3 class="rel-card__nome" id="rel-essencial-titulo">Essencial</h3><p class="rel-card__descricao">Confira cadastro, certidões, processos e restrições antes de negociar.</p><div class="rel-produto__inclui"><span class="rel-produto__rotulo">Inclui</span><span class="rel-produto__item">1 CPF ou CNPJ</span><span class="rel-produto__item">1 estado</span></div>@unless($liberado)<span class="rel-selo" style="background-color: {{ $breve['bg'] }}; color: {{ $breve['fg'] }}">Em breve</span>@endunless</div></div>
                    <div class="rel-produto__oferta">
<div class="rel-card__preco">@include('autenticado.relatorios._preco', ['precoOriginal' => $precoBase])<span>por relatório</span></div>
<dl class="rel-produto__adicionais"><div><dt>Estado adicional</dt><dd>+ {{ $brl($precoUfExtra) }}</dd></div></dl>
</div>
<div class="rel-card__rodape">

                        @if($liberado)<button type="button" class="rel-btn rel-btn--primario" id="rel-novo">Escolher Essencial <span aria-hidden="true">→</span></button>
                        @else<button type="button" class="rel-btn rel-btn--secundario" disabled>Disponível em breve</button>@endif
                    </div>
@include('autenticado.relatorios._conteudo-card', ['tipoConteudo' => 'essencial'])
</section>
                <section class="rel-card rel-produto" aria-labelledby="rel-completo-titulo">

                    <div class="rel-produto__identidade"><span class="rel-produto-icone" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 17h7m-3.5-3.5v7"/></svg></span><div><h3 class="rel-card__nome" id="rel-completo-titulo">Completo</h3><p class="rel-card__descricao">Essencial + score, negativações e renda estimada para CPF.</p><div class="rel-produto__inclui"><span class="rel-produto__rotulo">Inclui</span><span class="rel-produto__item">1 CPF ou CNPJ</span><span class="rel-produto__item">1 estado</span></div>@unless($completoLiberado ?? false)<span class="rel-selo" style="background-color: {{ $breve['bg'] }}; color: {{ $breve['fg'] }}">Em breve</span>@endunless</div></div>
                    <div class="rel-produto__oferta">
<div class="rel-card__preco">@include('autenticado.relatorios._preco', ['precoOriginal' => $precoCompleto ?? (float) config('relatorios.precos.completo')])<span>por relatório</span></div>
<dl class="rel-produto__adicionais"><div><dt>Estado adicional</dt><dd>+ {{ $brl($precoUfExtra) }}</dd></div></dl>
</div>
<div class="rel-card__rodape">
                    @if($completoLiberado ?? false)<button type="button" class="rel-btn rel-btn--primario" id="rel-novo-completo">Escolher Completo <span aria-hidden="true">→</span></button>@else<button type="button" class="rel-btn rel-btn--secundario" disabled>Disponível em breve</button>@endif</div>
@include('autenticado.relatorios._conteudo-card', ['tipoConteudo' => 'completo'])
</section>
                <section class="rel-card rel-produto" aria-labelledby="rel-bens-titulo">

                    <div class="rel-produto__identidade"><span class="rel-produto-icone" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="m3 10 9-7 9 7M5 9v12h14V9M9 21v-7h6v7"/><path d="M9 10h6"/></svg></span><div><h3 class="rel-card__nome" id="rel-bens-titulo">Busca de bens</h3><p class="rel-card__descricao">Encontre indícios de patrimônio e empresas vinculadas.</p><div class="rel-produto__inclui"><span class="rel-produto__rotulo">Inclui</span><span class="rel-produto__item">1 CPF ou CNPJ</span><span class="rel-produto__item">Até 5 empresas vinculadas</span></div>@unless($bensLiberado ?? false)<span class="rel-selo" style="background-color: {{ $breve['bg'] }}; color: {{ $breve['fg'] }}">Em breve</span>@endunless</div></div>
                    <div class="rel-produto__oferta">
<div class="rel-card__preco">@include('autenticado.relatorios._preco', ['precoOriginal' => (float) config('relatorios.bens.precos.base', 49)])<span>pelo relatório base</span></div>
<dl class="rel-produto__adicionais"><div><dt>Pesquisa em cartórios</dt><dd>Emolumento + {{ $brl((float) config('planos.onr.taxas.pesquisa_previa_bens')) }} por estado</dd></div></dl>
</div>
<div class="rel-card__rodape">

                        @if($bensLiberado ?? false)<button type="button" class="rel-btn rel-btn--primario" id="rel-novo-bens">Escolher Busca de bens <span aria-hidden="true">→</span></button>
                        @else<button type="button" class="rel-btn rel-btn--secundario" disabled>Disponível em breve</button>@endif
                    </div>
@include('autenticado.relatorios._conteudo-card', ['tipoConteudo' => 'bens'])
</section>
                <section class="rel-card rel-produto" aria-labelledby="rel-inquilino-titulo">

                    <div class="rel-produto__identidade"><span class="rel-produto-icone" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="8" cy="9" r="5"/><path d="m12 12 9 9m-5-5 3-3m-6 0 3-3"/><circle cx="7" cy="8" r="1"/></svg></span><div><h3 class="rel-card__nome" id="rel-inquilino-titulo">Inquilino</h3><p class="rel-card__descricao">Crédito, processos de locação e parecer de risco do pretendente.</p><div class="rel-produto__inclui"><span class="rel-produto__rotulo">Inclui</span><span class="rel-produto__item">1 inquilino (CPF ou CNPJ)</span><span class="rel-produto__item">1 estado</span></div>@unless($inquilinoLiberado ?? false)<span class="rel-selo" style="background-color: {{ $breve['bg'] }}; color: {{ $breve['fg'] }}">Em breve</span>@endunless</div></div>
                    <div class="rel-produto__oferta">
<div class="rel-produto__precos-duplos">
<div class="rel-card__preco"><span>Pessoa física, CPF</span>@include('autenticado.relatorios._preco', ['precoOriginal' => (float) ($inquilinoPrecos['PF'] ?? 29)])</div>
<div class="rel-card__preco"><span>Empresa, CNPJ</span>@include('autenticado.relatorios._preco', ['precoOriginal' => (float) ($inquilinoPrecos['PJ'] ?? 39)])</div>
</div>
<dl class="rel-produto__adicionais"><div><dt>Estado adicional</dt><dd>+ {{ $brl((float) ($inquilinoPrecos['uf_extra'] ?? 9.90)) }}</dd></div></dl>
</div>
<div class="rel-card__rodape">

                        @if($inquilinoLiberado ?? false)<button type="button" class="rel-btn rel-btn--primario" id="rel-novo-inquilino">Escolher Inquilino <span aria-hidden="true">→</span></button>
                        @else<button type="button" class="rel-btn rel-btn--secundario" disabled>Disponível em breve</button>@endif
                    </div>
@include('autenticado.relatorios._conteudo-card', ['tipoConteudo' => 'inquilino'])
</section>

                @include('autenticado.relatorios._imovel', ['parte' => 'card'])
            </div>

        </section>

        @include('autenticado.relatorios._conteudo-modal')

        <details class="rel-como"><summary>Como funciona</summary>
            <div><h2 id="rel-como-titulo">Do documento ao relatório</h2><p class="rel-ajuda">Você define o alvo. Nós organizamos os resultados.</p></div>
            <ol class="rel-como__passos">
                <li><span aria-hidden="true">1</span><div><strong>Busque ou adicione o alvo</strong><p>Identifique a pessoa ou empresa.</p></div></li>
                <li><span aria-hidden="true">2</span><div><strong>Escolha os estados</strong><p>Confira a cobertura e o preço final.</p></div></li>
                <li><span aria-hidden="true">3</span><div><strong>Receba o PDF</strong><p>Acompanhe e baixe nesta tela.</p></div></li>
            </ol>
        </details>

        @if($liberado)
        <section class="rel-card rel-pedido" id="rel-pedido" hidden aria-labelledby="rel-pedido-titulo">
            <div class="rel-secao-topo"><div><h2 id="rel-pedido-titulo">Novo relatório Essencial</h2><p>Configure sua análise e confirme o valor antes de gerar.</p></div><span class="rel-selo" style="background-color:#1e4679;color:#fff">CPF ou CNPJ</span></div>
                <form id="rel-form" novalidate aria-labelledby="rel-pedido-titulo">
                    <div class="rel-col">
                        <div class="rel-campo" hidden><label for="rel-tipo">Relatório</label><select id="rel-tipo"><option value="essencial">Essencial</option>@if($completoLiberado ?? false)<option value="completo">Completo</option>@endif @if($bensLiberado ?? false)<option value="bens">Busca de bens</option>@endif @if($inquilinoLiberado ?? false)<option value="inquilino">Inquilino</option>@endif</select></div>
                        <div id="rel-alvo-etapa" class="rel-col">
                            <div class="rel-passo rel-busca-titulo"><div><h3>Quem você quer consultar?</h3></div></div>
                        <div class="rel-campo">
                            <label for="rel-documento">Nome, CPF ou CNPJ</label>
                            <div class="rel-busca-campo">
                                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="10.5" cy="10.5" r="6.5"/><path stroke-linecap="round" d="m16 16 4 4"/></svg>
                                <input id="rel-documento" name="documento" inputmode="text" autocomplete="off" spellcheck="false" maxlength="100" placeholder="Digite para buscar" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="rel-sugestoes-lista" aria-describedby="rel-documento-ajuda" required>
                            </div>
                        </div>
                        <div id="rel-sugestoes" hidden>
                            <div id="rel-sugestoes-conteudo"></div>
                            <div id="rel-busca-acoes" class="rel-busca-acoes" hidden>
                                <button type="button" class="rel-sug-novo" id="rel-adicionar-novo" hidden></button>
                                <button type="button" class="rel-sug-novo" id="rel-abrir-descoberta" hidden><strong>Buscar um novo alvo pelo nome</strong><span>Encontrar CPF ou CNPJ para adicionar ao acervo</span></button>
                            </div>
                            <section id="rel-novo-documento" class="rel-descoberta" aria-labelledby="rel-novo-titulo" hidden>
                                <h3 id="rel-novo-titulo">Adicionar ao acervo</h3>
                                <p class="rel-ajuda">Guardar é gratuito. O relatório será cobrado somente na confirmação final.</p>
                                <div class="rel-campo"><label for="rel-novo-nome">Nome completo</label><input id="rel-novo-nome" maxlength="200" autocomplete="off"></div>
                                <div id="rel-novo-finalidade-campo" class="rel-campo"><label for="rel-novo-finalidade">Motivo da consulta</label><textarea id="rel-novo-finalidade" rows="3" maxlength="2000" placeholder="Escreva ou use um atalho abaixo"></textarea></div>
                                <button type="button" class="rel-btn rel-btn--primario" id="rel-guardar-novo">Guardar no acervo e usar no relatório</button>
                                <p id="rel-novo-status" class="rel-ajuda" role="status" aria-live="polite"></p>
                            </section>
                        <div id="rel-busca-status" class="rel-ajuda" role="status" aria-live="polite" hidden></div>
                        <p class="rel-ajuda" id="rel-documento-ajuda">Digite para pesquisar o acervo. Se o documento ainda não existir, adicione pelo mesmo campo. Você também pode começar pelo nome ou pela razão social.</p>
                        <section id="rel-descoberta" class="rel-descoberta" aria-labelledby="rel-descoberta-titulo" hidden>
                            <h3 id="rel-descoberta-titulo">Encontre o documento pelo nome</h3>
                            <p class="rel-ajuda">A busca de identificação é uma etapa separada do relatório. Confira o valor antes de buscar.</p>
                            <div class="rel-campo">
                                <label for="rel-descoberta-tipo">Quem você procura?</label>
                                <select id="rel-descoberta-tipo"><option value="PF">Pessoa física (CPF)</option><option value="PJ">Empresa (CNPJ)</option></select>
                            </div>
                            <p id="rel-descoberta-info" class="rel-ajuda"></p>
                            <div id="rel-descoberta-finalidade-campo" class="rel-campo">
                                <label for="rel-descoberta-finalidade">Motivo da consulta</label>
                                <textarea id="rel-descoberta-finalidade" rows="3" maxlength="2000" placeholder="Escreva ou use um atalho abaixo"></textarea>
                            </div>
                            <button type="button" class="rel-btn rel-btn--primario" id="rel-descobrir">Buscar documento</button>
                            <p id="rel-descoberta-status" class="rel-ajuda" role="status" aria-live="polite"></p>
                            <div id="rel-descoberta-resultados" class="rel-descoberta-resultados"></div>
                        </section>
                        </div>
                        </div>
                        <div id="rel-alvo-selecionado" class="rel-ident" hidden></div>
                        <input id="rel-nome" name="nome" type="hidden">
                        <button type="button" id="rel-identificar" hidden>Identificar e calcular preço</button>

                        <div id="rel-alvo-acoes" class="rel-navegacao-acoes">
                            <button type="button" class="rel-btn rel-btn--secundario" data-rel-voltar="1">Voltar aos relatórios</button>
                            <button type="button" class="rel-btn rel-btn--primario" id="rel-continuar" disabled>Continuar para cobertura →</button>
                        </div>
                        <div id="rel-etapa2" class="rel-col" hidden>
                            <div class="rel-configuracao">
                            <div class="rel-configuracao__busca">
                            <div class="rel-passo"><div><h3>Configure a busca</h3></div></div>
                            <div class="rel-campo">
                                <span class="rel-rotulo" id="rel-ufs-rotulo">UFs do Tribunal de Justiça</span>
                                <span class="rel-ajuda" id="rel-ufs-ajuda">Selecione os estados no mapa ou nos cards. A primeira UF está inclusa no preço. Pelo teclado, use Tab e Espaço ou Enter.</span>
                                <div class="rel-mapa-painel" id="rel-ufs" aria-labelledby="rel-ufs-rotulo" aria-describedby="rel-ufs-ajuda rel-mapa-instrucao">
                                    <div class="rel-mapa-legenda" aria-label="Cobertura por estado">
                                        <div data-legenda-cobertura="completo"><strong><i aria-hidden="true"></i>Certidões e processos</strong><span>Conforme o recorte de cada tribunal</span><span data-legenda-ufs></span></div>
                                        <div data-legenda-cobertura="certidoes"><strong><i aria-hidden="true"></i>Só certidões</strong><span data-legenda-ufs></span></div>
                                        <div data-legenda-cobertura="processos"><strong><i aria-hidden="true"></i>Só processos</strong><span data-legenda-ufs></span></div>
                                        <div data-legenda-cobertura="sem"><strong><i aria-hidden="true"></i>Sem cobertura online</strong><span data-legenda-ufs></span></div>
                                    </div>
                                    <div class="rel-mapa-legenda rel-mapa-legenda-bens" id="rel-legenda-bens" aria-label="Pesquisa de imóveis por estado" hidden>
                                        <div data-legenda-cobertura="completo"><strong><i aria-hidden="true"></i>Disponível</strong><span data-bens-legenda="disponivel"></span></div>
                                        <div data-legenda-cobertura="sem"><strong><i aria-hidden="true"></i>Indisponível</strong><span data-bens-legenda="indisponivel"></span></div>
                                    </div>
                                    @include('autenticado.relatorios._mapa-ufs')
                                    <p class="rel-ajuda rel-mapa-instrucao" id="rel-mapa-instrucao">As cores mostram as fontes disponíveis neste relatório. A cobertura se atualiza automaticamente. Certidões por solicitação dependem do prazo da origem.</p>
                                    <div class="rel-ufs rel-ufs-mobile" role="group" aria-label="Selecione os estados e confira a cobertura">
                                    @foreach($ufs as $uf)
                                        <label class="rel-uf" data-uf="{{ $uf }}">
                                            <input type="checkbox" name="ufs[]" value="{{ $uf }}">
                                            <span>{{ $uf }}<small data-cobertura-uf></small></span>
                                        </label>
                                    @endforeach
                                    </div>
                                    <div id="rel-ufs-selecionadas" class="rel-mapa-selecao" aria-live="polite"></div>
                                    <p id="rel-cobertura-detalhes" class="rel-ajuda" aria-live="polite" hidden></p>
                                </div>
                                <div id="rel-toolbar-bens" class="rel-toolbar-bens" hidden>
                                    <div class="rel-acoes-estados">
                                        <button type="button" class="rel-btn rel-btn--secundario" id="rel-todas-bens">Todos os estados</button>
                                        <button type="button" class="rel-btn rel-btn--secundario" id="rel-limpar-bens">Desmarcar todos os estados</button>
                                    </div>
                                    <details id="rel-opcoes-pesquisa" class="rel-opcoes-pesquisa">
                                        <summary>Opções da pesquisa</summary>
                                        <label for="rel-incluir-cartorios"><input id="rel-incluir-cartorios" type="checkbox" checked> Incluir pesquisa em cartório</label>
                                    </details>
                                    <p id="rel-cartorios-status" class="rel-ajuda" aria-live="polite"></p>
                                </div>
                            </div>
                            <section id="rel-dados-tjms" class="rel-col" hidden aria-labelledby="rel-dados-tjms-titulo">
                                <h3 id="rel-dados-tjms-titulo">Dados para as certidões TJMS</h3>
                                <p class="rel-ajuda">Informe os dados reais do documento. A emissão depende do prazo do tribunal; documentos posteriores ficam disponíveis no lote, sem nova cobrança. A certidão SAJ não cobre eproc.</p>
                                <div class="rel-campo" data-tjms-campo="nome"><label for="rel-tjms-nome">Nome completo</label><input id="rel-tjms-nome" type="text" autocomplete="off" maxlength="200"></div>
                                <div class="rel-campo" data-tjms-campo="rg"><label for="rel-tjms-rg">RG (somente números)</label><input id="rel-tjms-rg" type="text" autocomplete="off" maxlength="200"></div>
                                <div class="rel-campo" data-tjms-campo="rg_digito"><label for="rel-tjms-rg_digito">Dígito do RG (se houver)</label><input id="rel-tjms-rg_digito" type="text" autocomplete="off" maxlength="200"></div>
                                <div class="rel-campo" data-tjms-campo="cin_expedicao"><label for="rel-tjms-cin_expedicao">Data de expedição da CIN (alternativa ao RG)</label><input id="rel-tjms-cin_expedicao" type="date" autocomplete="off" maxlength="200"></div>
                                <div class="rel-campo" data-tjms-campo="genero"><label for="rel-tjms-genero">Gênero no cadastro do tribunal</label><select id="rel-tjms-genero"><option value="">Selecione</option><option value="M">Masculino</option><option value="F">Feminino</option></select></div>
                                <div class="rel-campo" data-tjms-campo="nome_mae"><label for="rel-tjms-nome_mae">Nome completo da mãe</label><input id="rel-tjms-nome_mae" type="text" autocomplete="off" maxlength="200"></div>
                                <div class="rel-campo" data-tjms-campo="nome_pai"><label for="rel-tjms-nome_pai">Nome completo do pai</label><input id="rel-tjms-nome_pai" type="text" autocomplete="off" maxlength="200"></div>
                                <div class="rel-campo" data-tjms-campo="nascimento_iso"><label for="rel-tjms-nascimento_iso">Data de nascimento</label><input id="rel-tjms-nascimento_iso" type="date" autocomplete="off" maxlength="200"></div>
                            </section>
                            <div id="rel-opcoes-bens" hidden>
                                @php
                                    $empresasInclusasBens = (int) config('relatorios.bens.empresas_inclusas', 5);
                                    $empresasMaxBens = (int) config('relatorios.bens.empresas_max', 20);
                                @endphp
                                <section class="rel-empresas-bens" aria-labelledby="rel-empresas-bens-titulo">
                                    <h4 id="rel-empresas-bens-titulo">O que vamos pesquisar</h4>
                                    <div class="rel-escopo-fluxo">
                                        <div class="rel-escopo-no">
                                            <svg width="32" height="32" class="rel-escopo-icone" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M5 21v-3a7 7 0 0 1 14 0v3"/></svg>
                                            <strong>Alvo pesquisado</strong>
                                            <span>CPF/CNPJ informado</span>
                                            <small id="rel-escopo-cartorios">Cartórios nos estados escolhidos</small>
                                        </div>
                                        <svg width="24" height="24" class="rel-escopo-seta" viewBox="0 0 32 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M2 12h26m-7-7 7 7-7 7"/></svg>
                                        <div class="rel-escopo-no">
                                            <svg width="32" height="32" class="rel-escopo-icone" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 7h2m2 0h2M9 11h2m2 0h2M10 21v-5h4v5"/></svg>
                                            <strong id="rel-empresas-quantidade">Até {{ $empresasInclusasBens }} empresas</strong>
                                            <span>Participações do alvo</span>
                                            <small id="rel-empresas-inclusao">Incluídas automaticamente</small>
                                        </div>
                                    </div>
                                    <details id="rel-ampliar-empresas" class="rel-ampliar-empresas">
                                        <summary id="rel-ampliar-empresas-rotulo">Pesquisar mais empresas</summary>
                                        <div class="rel-campo">
                                            <label for="rel-empresas-extras">Limite total de empresas</label>
                                            <select id="rel-empresas-extras" aria-describedby="rel-empresas-ajuda rel-empresas-preco-ajuda">
                                                @for($extras = 0; $extras <= $empresasMaxBens - $empresasInclusasBens; $extras++)
                                                    <option value="{{ $extras }}">Até {{ $empresasInclusasBens + $extras }} empresas{{ $extras === 0 ? ', incluídas' : '' }}</option>
                                                @endfor
                                            </select>
                                            <p class="rel-ajuda" id="rel-empresas-preco-ajuda">Acima de {{ $empresasInclusasBens }}: R$ {{ number_format((float) config('relatorios.bens.precos.empresa_extra', 9.90), 2, ',', '.') }} por empresa, antes do desconto do plano. O total é recalculado no orçamento.</p>
                                            <p class="rel-ajuda" id="rel-empresas-ajuda">Selecionamos automaticamente as empresas ativas de maior capital social, conforme os vínculos encontrados. Nas empresas, a busca cobre imóveis da União, imóveis rurais e marcas.</p>
                                        </div>
                                    </details>
                                </section>
                            </div>
                            <div id="rel-aprofundamento" hidden>
                                <div class="rel-campo"><label for="rel-aprofundar-empresas">Aprofundar nas empresas vinculadas (opcional)</label>
                                    <select id="rel-aprofundar-empresas" aria-describedby="rel-aprofundamento-ajuda">
                                        <option value="0">Somente o alvo</option>
                                        @for($n = 1; $n <= (int) config('relatorios.aprofundamento.max_empresas', 5); $n++)
                                            <option value="{{ $n }}">Até {{ $n }} {{ $n === 1 ? 'empresa ativa' : 'empresas ativas' }}</option>
                                        @endfor
                                    </select>
                                    <p class="rel-ajuda" id="rel-aprofundamento-ajuda">Selecione ao menos uma UF. Certidões, processos, dívidas e sanções nas UFs escolhidas, conforme as fontes disponíveis. R$ {{ number_format((float) config('relatorios.aprofundamento.preco_empresa', 9.90), 2, ',', '.') }} por empresa, com desconto do plano e piso no custo estimado. Selecionamos as empresas ativas de maior capital social. Empresas não encontradas têm o adicional devolvido. Crédito das empresas fica fora.</p>
                                    <p class="rel-ajuda">Inclui vínculos como sócio, administrador ou diretor informados pela base RFB; para CPF, o vínculo é um indício pelo nome e documento mascarado. Resultados e classificação ficam separados do alvo. Não pesquisamos as empresas dessas empresas.</p>
                                </div>
                            </div>
                            <div id="rel-opcoes-inquilino" class="rel-col" hidden>
                                <div class="rel-campo"><label for="rel-aluguel">Valor do aluguel (R$)</label><input id="rel-aluguel" inputmode="decimal" autocomplete="off" maxlength="15" placeholder="Ex.: 2.500,00" aria-describedby="rel-aluguel-ajuda"><span class="rel-ajuda" id="rel-aluguel-ajuda">Comparamos com a renda presumida: o mercado pede renda de pelo menos 3 aluguéis.</span></div>
                                <label class="rel-aceite" for="rel-aceite"><input type="checkbox" id="rel-aceite"> <span>Declaro que o pretendente autorizou esta análise para fins de locação.</span></label>
                                @if($fiadorLiberado ?? false)
                                {{-- Fiador opcional (r4-inquilino.md, "Fiador"): imóvel conferido pela matrícula. --}}
                                <details id="rel-fiador" class="rel-fiador">
                                    <summary>Fiador (opcional), + {{ $brl((float) ($inquilinoPrecos['fiador'] ?? 39)) }} + cartório</summary>
                                    <p class="rel-ajuda">Conferimos na matrícula se o fiador é dono do imóvel e se há ônus, e consultamos crédito e processos dele. O valor do cartório é o da matrícula do imóvel do fiador.</p>
                                    <div class="rel-fiador__grade">
                                        <div class="rel-campo"><label for="rel-fiador-documento">CPF ou CNPJ do fiador</label><input id="rel-fiador-documento" inputmode="numeric" autocomplete="off" maxlength="20"></div>
                                        <div class="rel-campo"><label for="rel-fiador-nome">Nome do fiador</label><input id="rel-fiador-nome" autocomplete="off" maxlength="200"></div>
                                        <div class="rel-campo"><label for="rel-fiador-nascimento">Data de nascimento (opcional)</label><input id="rel-fiador-nascimento" type="date" autocomplete="off"></div>
                                        <div class="rel-campo"><label for="rel-fiador-matricula">Matrícula do imóvel</label><input id="rel-fiador-matricula" inputmode="numeric" autocomplete="off" maxlength="40" placeholder="Ex.: 12345"></div>
                                        <div class="rel-campo"><label for="rel-fiador-cartorio">Cartório (número do ofício)</label><input id="rel-fiador-cartorio" inputmode="numeric" autocomplete="off" maxlength="10" placeholder="Ex.: 1"></div>
                                        <div class="rel-campo"><label for="rel-fiador-municipio">Município do imóvel</label><input id="rel-fiador-municipio" autocomplete="off" maxlength="120"></div>
                                        <div class="rel-campo"><label for="rel-fiador-uf">UF do imóvel</label><select id="rel-fiador-uf"><option value="">Selecione</option>@foreach(\App\Services\Relatorios\ComposicaoEssencial::UFS as $ufFiador)<option value="{{ $ufFiador }}">{{ $ufFiador }}</option>@endforeach</select></div>
                                    </div>
                                    <p id="rel-fiador-status" class="rel-ajuda" aria-live="polite"></p>
                                </details>
                                @endif
                            </div>
                            <div id="rel-sem-cobertura" class="rel-aviso" hidden></div>

                            </div>
                            <aside class="rel-confirmacao" aria-labelledby="rel-confirmacao-titulo">
                                <h3 id="rel-confirmacao-titulo">Gerar relatório</h3>
                                <div class="rel-campo">
                                    <label for="rel-finalidade">Motivo da consulta</label>
                                    <span class="rel-ajuda" id="rel-finalidade-ajuda">Descreva para que você precisa destes dados.</span>
                                    <textarea id="rel-finalidade" name="finalidade" rows="2" maxlength="2000" aria-describedby="rel-finalidade-ajuda" placeholder="Escreva ou use um atalho abaixo"></textarea>
                                </div>
                            @if(! \App\Support\FonteSensivel::restrita(\App\Support\FonteSensivel::CREDITO_COMPLETO))
                                <label class="rel-credito-opcao" id="rel-credito-opcao" hidden>
                                    <span><strong>Incluir Crédito Completo</strong><span>Boa Vista, Serasa e Quod, sem Repetir</span></span>
                                    <input id="rel-credito-completo" type="checkbox" role="switch">
                                </label>
                            @else
                                <div class="rel-credito-opcao odLinhaRestrita" id="rel-credito-opcao" hidden>
                                    <strong>Incluir Crédito Completo</strong><x-acesso-restrito nome="Crédito Completo" />
                                </div>
                            @endif
                            <div class="rel-preco">
                                <div>
                                    <span class="rel-ajuda">Total do relatório</span>
                                    <div class="rel-preco__valor" id="rel-preco" aria-live="polite">-</div>
                                    <div class="rel-preco__det" id="rel-preco-det"></div>
                                    <dl id="rel-preco-credito" class="rel-preco-bens" hidden>
                                        <div><dt>Relatório</dt><dd id="rel-preco-sem-credito"></dd></div>
                                        <div><dt>Crédito Completo</dt><dd id="rel-preco-adicional-credito"></dd></div>
                                    </dl>
                                    <dl id="rel-preco-bens" class="rel-preco-bens" hidden>
                                        <div><dt>Relatório e empresas</dt><dd id="rel-preco-base-bens"></dd></div>
                                        <div><dt>Emolumentos dos cartórios</dt><dd id="rel-preco-emolumentos"></dd></div>
                                        <div><dt>Taxas das pesquisas</dt><dd id="rel-preco-taxas"></dd></div>
                                    </dl>
                                    <dl id="rel-preco-fiador" class="rel-preco-bens" hidden>
                                        <div><dt>Relatório com fiador</dt><dd id="rel-preco-fiador-nosso"></dd></div>
                                        <div><dt>Cartório do fiador</dt><dd id="rel-preco-fiador-cartorio"></dd></div>
                                    </dl>
                                </div>
                                <button type="submit" class="rel-btn rel-btn--primario" id="rel-pagar">Pagar e gerar relatório</button>
                            </div>
                                <details id="rel-condicoes" class="rel-condicoes">
                                    <summary>Fontes, cobertura e condições</summary>
                                    <div class="rel-condicoes__conteudo">
                                <div class="rel-detalhes-grupo" id="rel-detalhes-bens" hidden>
                                    <h4>Pesquisa de imóveis</h4>
                                    <p id="rel-nacional-preco" class="rel-ajuda"></p>
                                    <p id="rel-acervo-bens" class="rel-ajuda"></p>
                                    <p class="rel-ajuda">Só a certidão do cartório tem fé pública. Base própria e pesquisa prévia indicam onde aprofundar. UF não paga na origem tem seu preço devolvido; pagamento com resposta pendente exige reconciliação.</p>
                                </div>
                            <p class="rel-ajuda">Cada bloco prometido precisa de ao menos uma resposta útil. Se faltar um bloco inteiro, a entrega será parcial, com compensação proporcional do serviço em saldo após a conciliação dos custos pagos. Os blocos têm peso igual; custos externos comprovados são preservados. Pesquisas de cartório e empresas adicionais seguem suas regras próprias. Ausência de apontamentos não garante ausência de riscos.</p>
                            <p class="rel-ajuda" id="rel-cobertura-prometida"></p>
                            <p class="rel-ajuda">Guarda do PDF: 6 meses no Gratuito; sem prazo fixo com assinatura paga ativa, dentro da quota. Após cancelamento ou mudança para Gratuito, você terá pelo menos 90 dias para baixar antes da aplicação do prazo do Gratuito. Baixe uma cópia para seu arquivo.</p>
                                        <p class="rel-ajuda">A finalidade fica registrada na trilha da conta para proteção dos dados pessoais.</p>
                                    </div>
                                </details>
                                <button type="button" class="rel-btn rel-btn--secundario rel-voltar-alvo" data-rel-voltar="2">← Voltar ao alvo</button>
                            </aside>
                            </div>
                        </div>
                        <div id="rel-erro" class="rel-erro" role="alert" hidden></div>
                    </div>
                </form>

        </section>
        @endif

        @include('autenticado.relatorios._imovel', ['parte' => 'form'])

        @if($liberado)
        <section class="rel-card" id="rel-andamento" hidden aria-live="polite">
            <div class="rel-card__topo">
                <h2 class="rel-card__nome" id="rel-andamento-titulo">Relatório em andamento</h2>
                <span class="rel-badge" id="rel-andamento-status" style="background-color:#1e4679">Na fila</span>
            </div>
            <div class="rel-etapas" id="rel-etapas"></div>
            <div class="rel-trilha" id="rel-trilha" hidden></div>
            <div id="rel-andamento-msg" class="rel-ajuda">O relatório aguarda as consultas e os documentos solicitados. Você pode sair desta tela e acompanhar pelo histórico.</div>
            <form id="rel-form-dados" class="rel-col" hidden>
                <div class="rel-aviso" id="rel-dados-msg"></div>
                <div class="rel-campo" style="max-width:280px;">
                    <label for="rel-nascimento">Data de nascimento</label>
                    <input type="date" id="rel-nascimento" required>
                </div>
                <div><button type="submit" class="rel-btn rel-btn--primario">Continuar o relatório</button></div>
            </form>
            <div class="rel-navegacao-acoes"><div id="rel-andamento-acoes"></div><button type="button" id="rel-gerar-outro" class="rel-btn rel-btn--secundario">Gerar outro relatório</button></div>
            <dialog id="rel-preview" class="rel-pdf-modal" aria-labelledby="rel-preview-titulo">
                <div class="rel-pdf-modal__topo">
                    <h3 id="rel-preview-titulo" tabindex="-1">Prévia do PDF</h3>
                    <button id="rel-preview-fechar" type="button" class="rel-btn rel-btn--secundario rel-pdf-modal__fechar" aria-label="Fechar prévia" autofocus><span aria-hidden="true">×</span></button>
                </div>
                <div class="rel-pdf-modal__acoes">
                    <a id="rel-preview-abrir" class="rel-btn rel-btn--secundario" target="_blank" rel="noopener" aria-label="Abrir PDF em nova aba">Abrir em nova aba ↗</a>
                    <a id="rel-preview-baixar" class="rel-btn rel-btn--secundario" download>Baixar PDF ↓</a>
                </div>
                <iframe id="rel-preview-pdf" title="PDF do relatório"></iframe>
                <p class="rel-ajuda">PDF não apareceu? Abra em nova aba ou baixe o arquivo.</p>
            </dialog>
        </section>

        @include('autenticado.relatorios._metodologia')
        @include('autenticado.relatorios._socios')

        <section class="rel-card" aria-labelledby="rel-historico-titulo" data-rel-inicial>
            <div class="rel-secao-topo"><div><h2 id="rel-historico-titulo">Seus relatórios</h2><p>Acompanhe os pedidos e acesse os PDFs da sua conta.</p></div><a class="rel-btn rel-btn--secundario" href="{{ route('app.relatorios.historico') }}" data-link>Ver histórico completo <span aria-hidden="true">→</span></a></div>
            @include('autenticado.relatorios._historico-tabela')
        </section>
        @endif
    </div>
</div>

@if($liberado)
<x-progresso-card-molde />
<script src="{{ asset('js/relatorio-trilha.js') }}?v={{ filemtime(public_path('js/relatorio-trilha.js')) }}"></script>
<script src="{{ asset('js/relatorios.js') }}?v={{ filemtime(public_path('js/relatorios.js')) }}" data-spa-init="initRelatorios"></script>
@endif
