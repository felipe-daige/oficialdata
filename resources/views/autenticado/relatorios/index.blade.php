{{-- /app/relatorios — R1, relatório de pessoa ou empresa. Controller: RelatoriosController.
     Spec: docs/produtos/relatorios/r1-pessoa-empresa.md §8. Cores de badge sempre inline (#hex). --}}
<link rel="stylesheet" href="/css/relatorios.css?v={{ filemtime(public_path('css/relatorios.css')) }}">
@if($liberado)<x-abas-produto familia="relatorios" atual="novo" />@endif

@php
    $brl = fn (float $v) => 'R$ '.number_format($v, 2, ',', '.');
    $breve = ['bg' => '#e5e7eb', 'fg' => '#374151'];
    $atorRelatorios = app()->bound(\App\Support\AccountContext::class) ? app(\App\Support\AccountContext::class)->actor() : auth()->user();
@endphp

<div id="relatorios-container"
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
<div class="rel-card__preco"><span>Pessoa física · CPF</span>@include('autenticado.relatorios._preco', ['precoOriginal' => (float) ($inquilinoPrecos['PF'] ?? 29)])</div>
<div class="rel-card__preco"><span>Empresa · CNPJ</span>@include('autenticado.relatorios._preco', ['precoOriginal' => (float) ($inquilinoPrecos['PJ'] ?? 39)])</div>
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
                                <div id="rel-novo-finalidade-campo" class="rel-campo"><label for="rel-novo-finalidade">Finalidade da consulta</label><textarea id="rel-novo-finalidade" rows="3" maxlength="2000"></textarea></div>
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
                                <label for="rel-descoberta-finalidade">Finalidade desta busca</label>
                                <textarea id="rel-descoberta-finalidade" rows="3" maxlength="2000" placeholder="Ex.: análise cadastral para contratação de serviço"></textarea>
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
                                            <svg class="rel-escopo-icone" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M5 21v-3a7 7 0 0 1 14 0v3"/></svg>
                                            <strong>Alvo pesquisado</strong>
                                            <span>CPF/CNPJ informado</span>
                                            <small id="rel-escopo-cartorios">Cartórios nos estados escolhidos</small>
                                        </div>
                                        <svg class="rel-escopo-seta" viewBox="0 0 32 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M2 12h26m-7-7 7 7-7 7"/></svg>
                                        <div class="rel-escopo-no">
                                            <svg class="rel-escopo-icone" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 7h2m2 0h2M9 11h2m2 0h2M10 21v-5h4v5"/></svg>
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
                                                    <option value="{{ $extras }}">Até {{ $empresasInclusasBens + $extras }} empresas{{ $extras === 0 ? ' · incluídas' : '' }}</option>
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
                            </div>
                            <div id="rel-sem-cobertura" class="rel-aviso" hidden></div>

                            </div>
                            <aside class="rel-confirmacao" aria-labelledby="rel-confirmacao-titulo">
                                <h3 id="rel-confirmacao-titulo">Gerar relatório</h3>
                                <div class="rel-campo">
                                    <label for="rel-finalidade">Finalidade da consulta</label>
                                    <textarea id="rel-finalidade" name="finalidade" rows="2" maxlength="2000" aria-describedby="rel-finalidade-ajuda" placeholder="Ex.: apuração patrimonial para execução judicial."></textarea>
                                    <span class="rel-ajuda" id="rel-finalidade-ajuda">Obrigatória · mínimo {{ $finalidadeMin }} caracteres.</span>
                                </div>
                            <div class="rel-preco">
                                <div>
                                    <span class="rel-ajuda">Total do relatório</span>
                                    <div class="rel-preco__valor" id="rel-preco" aria-live="polite">—</div>
                                    <div class="rel-preco__det" id="rel-preco-det"></div>
                                    <dl id="rel-preco-bens" class="rel-preco-bens" hidden>
                                        <div><dt>Relatório e empresas</dt><dd id="rel-preco-base-bens"></dd></div>
                                        <div><dt>Emolumentos dos cartórios</dt><dd id="rel-preco-emolumentos"></dd></div>
                                        <div><dt>Taxas das pesquisas</dt><dd id="rel-preco-taxas"></dd></div>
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
            <div id="rel-andamento-msg" class="rel-ajuda">Leva alguns minutos. Você pode sair desta tela; o relatório fica no histórico abaixo e em Meus Arquivos.</div>
            <form id="rel-form-dados" class="rel-col" hidden>
                <div class="rel-aviso" id="rel-dados-msg"></div>
                <div class="rel-campo" style="max-width:280px;">
                    <label for="rel-nascimento">Data de nascimento</label>
                    <input type="date" id="rel-nascimento" required>
                </div>
                <div><button type="submit" class="rel-btn rel-btn--primario">Continuar o relatório</button></div>
            </form>
            <div class="rel-navegacao-acoes"><div id="rel-andamento-acoes"></div><button type="button" id="rel-gerar-outro" class="rel-btn rel-btn--secundario">Gerar outro relatório</button></div>
        </section>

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
<script>
(function () {
    var raiz = document.getElementById('relatorios-container');
    if (!raiz || raiz._relatoriosLigado) return;
    raiz._relatoriosLigado = true;
    var porId = function (id) { return id ? raiz.querySelector('#' + CSS.escape(id)) : null; };
    var transporte = new AbortController();
    var entradaRelatorios = (history.state || {}).__oficialdataSpa?.key || null;
    var restaurando = false;
    var modoRelatorio = 'novo';
    var ultimoOrcamento = null;

    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var cobertura = JSON.parse(raiz.dataset.cobertura || '{}');
    var observacoesCobertura = JSON.parse(raiz.dataset.observacoesCobertura || '{}');
    var minFinalidade = parseInt(raiz.dataset.finalidadeMin || '10', 10);
    var form = porId('rel-form');
    var doc = porId('rel-documento');
    var nome = porId('rel-nome');
    var etapa2 = porId('rel-etapa2');
    var erro = porId('rel-erro');
    var pagar = porId('rel-pagar');
    var relTipo = porId('rel-tipo');
    var precosBens = JSON.parse(raiz.dataset.precosBens || '{}');
    var extrasBens = porId('rel-empresas-extras');
    var incluirCartorios = porId('rel-incluir-cartorios');
    var ufSugestaoBens = null;
    function bensAtivo() { return relTipo.value === 'bens'; }
    function inquilinoAtivo() { return relTipo.value === 'inquilino'; }
    var finalidadeInquilino = raiz.dataset.inquilinoFinalidade || '';
    /** "2.500,00" / "2500.5" → 2500.5; vazio ou inválido → null. */
    function valorAluguel() {
        var t = (porId('rel-aluguel').value || '').replace(/[^\d,.]/g, '');
        if (t.indexOf(',') !== -1) t = t.replace(/\./g, '').replace(',', '.');
        var n = parseFloat(t);
        return isFinite(n) && n > 0 ? n : null;
    }
    function dinheiro(valor) { return Number(valor).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }); }
    var tipoAtual = null;
    var timerOrcamento = null;
    var timerStatus = null;
    var pedidoAtual = null;
    var pedidos = {};
    var encerrado = false;
    @json($historico).forEach(function (p) { pedidos[p.id] = p; });

    function mostrar(el, on) { if (el) el.hidden = !on; }
    var passoAtual = 1;
    var relatorioEscolhido = false;
    var continuar = porId('rel-continuar');
    function atualizarNavegacao() {
        raiz.dataset.passoAtual = String(passoAtual);
        porId('rel-etapa-contagem').textContent = 'Etapa ' + passoAtual + ' de 5';
        raiz.querySelectorAll('[data-rel-inicial]').forEach(function (el) { mostrar(el, passoAtual === 1); });
        var alvoPronto = !!documentoOrcado && documentoOrcado === digitos(doc.value);
        continuar.disabled = !alvoPronto;
        raiz.querySelectorAll('[data-rel-passo]').forEach(function (b) {
            var passo = Number(b.dataset.relPasso);
            b.disabled = passoAtual >= 4
                ? (passo < 4 || !pedidoAtual || (passo === 5 && !pedidoAtual.pronto) || (passo === 4 && pedidoAtual.pronto))
                : (passo > 3 || (passo === 2 && !relatorioEscolhido) || (passo === 3 && !alvoPronto));
            if (passo === passoAtual) b.setAttribute('aria-current', 'step');
            else b.removeAttribute('aria-current');
        });
        var titulo = relTipo.options[relTipo.selectedIndex].text;
        porId('rel-resumo-escolhas').textContent = passoAtual >= 4 && pedidoAtual
            ? pedidoAtual.tipo_rotulo + ' · ' + (pedidoAtual.nome || pedidoAtual.documento)
            : relatorioEscolhido
            ? titulo + (nome.value ? ' · ' + nome.value : '')
            : 'Escolha o relatório para começar.';
        salvarEstado();
    }
    function irParaPasso(passo, focar) {
        if (passo === 3 && (!documentoOrcado || documentoOrcado !== digitos(doc.value))) return;
        modoRelatorio = passo >= 4 ? 'pedido' : 'novo';
        mostrar(porId('rel-imovel-pedido'), false);
        passoAtual = passo;
        mostrar(raiz.querySelector('.rel-navegacao'), true);
        mostrar(porId('rel-modelos'), passo === 1);
        mostrar(raiz.querySelector('.rel-como'), passo === 1);
        mostrar(porId('rel-pedido'), passo === 2 || passo === 3);
        mostrar(porId('rel-andamento'), passo >= 4);
        mostrar(porId('rel-alvo-etapa'), passo === 2);
        mostrar(porId('rel-alvo-acoes'), passo === 2);
        mostrar(etapa2, passo === 3);
        setErro(''); atualizarNavegacao();
        if (focar === false) return;
        if (passo === 3) atualizarCobertura();
        var buscaComTeclado = passo === 2 && !window.matchMedia('(max-width: 640px), (pointer: coarse)').matches;
        var destino = passo === 1 ? porId('rel-modelos-titulo') : passo === 2 ? (buscaComTeclado ? doc : porId('rel-alvo-etapa').querySelector('h3')) : passo === 3 ? etapa2.querySelector('h3') : porId('rel-andamento-titulo');
        destino.setAttribute('tabindex', buscaComTeclado ? '0' : '-1');
        destino.focus({ preventScroll: true });
        var topoVisivel = 0;
        document.querySelectorAll('.topbar, .mobile-auth-topbar').forEach(function (el) {
            if (el.getClientRects().length) topoVisivel = Math.max(topoVisivel, el.getBoundingClientRect().bottom);
        });
        var ancora = passo === 1 ? porId('rel-modelos-titulo') : raiz.querySelector('.rel-navegacao');
        ancora.style.scrollMarginTop = Math.max(0, topoVisivel) + 12 + 'px';
        ancora.scrollIntoView({ behavior: 'instant', block: 'start' });
    }
    continuar.addEventListener('click', function () { irParaPasso(3); });
    raiz.querySelectorAll('[data-rel-voltar], [data-rel-passo]').forEach(function (b) {
        b.addEventListener('click', function () { irParaPasso(Number(b.dataset.relVoltar || b.dataset.relPasso)); });
    });
    function setErro(msg) { erro.textContent = msg || ''; mostrar(erro, !!msg); }
    var camposInvalidos = {};
    function limparErroCampo(id) {
        var campo = porId(id), registro = camposInvalidos[id];
        if (!campo || !registro) return;
        campo.removeAttribute('aria-invalid');
        var descricoes = (campo.getAttribute('aria-describedby') || '').split(' ').filter(function (v) { return v && v !== registro.mensagem.id; });
        if (descricoes.length) campo.setAttribute('aria-describedby', descricoes.join(' '));
        else campo.removeAttribute('aria-describedby');
        registro.bloco.classList.remove('rel-campo--invalido');
        registro.mensagem.remove(); delete camposInvalidos[id];
        if (!Object.keys(camposInvalidos).length) setErro('');
    }
    function destacarCampo(id, mensagem) {
        var campo = porId(id);
        if (!campo || campo.closest('[hidden]')) return;
        limparErroCampo(id);
        var bloco = campo.closest('.rel-campo, .rel-aceite') || campo;
        var aviso = document.createElement('p');
        aviso.id = id + '-erro'; aviso.className = 'rel-erro-campo'; aviso.textContent = mensagem;
        bloco.appendChild(aviso); bloco.classList.add('rel-campo--invalido');
        campo.setAttribute('aria-invalid', 'true');
        campo.setAttribute('aria-describedby', ((campo.getAttribute('aria-describedby') || '') + ' ' + aviso.id).trim());
        camposInvalidos[id] = { bloco: bloco, mensagem: aviso };
    }
    function focarPrimeiroErro() {
        var id = Object.keys(camposInvalidos)[0], campo = porId(id);
        if (!campo) return false;
        if (id === 'rel-ufs') campo.setAttribute('tabindex', '-1');
        campo.focus({ preventScroll: true });
        campo.scrollIntoView({ block: 'center', behavior: 'instant' });
        return true;
    }
    form.addEventListener('input', function (e) { if (e.target.id) limparErroCampo(e.target.id); });
    form.addEventListener('change', function (e) {
        if (e.target.id) limparErroCampo(e.target.id);
        if (e.target.name === 'ufs[]' && ufsMarcadas().length) limparErroCampo('rel-ufs');
    });
    form.addEventListener('reset', function () { Object.keys(camposInvalidos).forEach(limparErroCampo); });
    function digitos(v) { return (v || '').replace(/\D/g, ''); }
    function ufsMarcadas() {
        return Array.prototype.map.call(raiz.querySelectorAll('#rel-ufs input:checked'), function (i) { return i.value; });
    }
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }

    function http(metodo, url, corpo) {
        return fetch(url, {
            method: metodo,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: corpo ? JSON.stringify(corpo) : undefined,
            credentials: 'same-origin',
            signal: transporte.signal
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) {
                if (encerrado || !raiz.isConnected) throw new DOMException('Tela encerrada', 'AbortError');
                if (!r.ok) {
                    var msg = j.error || (j.errors ? Object.values(j.errors)[0][0] : null) || j.message || 'Não foi possível concluir. Tente de novo.';
                    var e = new Error(msg); e.dados = j; throw e;
                }
                return j;
            });
        });
    }

    function pintarCobertura(tipo) {
        var legendaBens = porId('rel-legenda-bens');
        legendaBens.hidden = !bensAtivo();
        porId('rel-mapa-instrucao').textContent = bensAtivo()
            ? 'Verde indica disponibilidade para pesquisar imóveis, antes de executar a busca. Cada estado selecionado tem seu próprio preço. O contorno destacado e a sigla sublinhada mostram sua seleção; clique novamente para remover.'
            : 'As cores mostram as fontes disponíveis neste relatório. A cobertura se atualiza automaticamente. Certidões por solicitação dependem do prazo da origem. Estados selecionados têm contorno destacado e sigla sublinhada; clique novamente para remover.';
        if (bensAtivo()) {
            raiz.querySelector('.rel-mapa-legenda').hidden = true;
            var disponiveis = [], indisponiveis = [];
            raiz.querySelectorAll('.rel-uf').forEach(function (el) {
                var preco = precosBens[el.dataset.uf];
                var texto = preco == null ? 'Pesquisa indisponível' : 'Pesquisa disponível · ' + dinheiro(preco);
                (preco == null ? indisponiveis : disponiveis).push(el.dataset.uf);
                el.querySelector('input').disabled = preco == null;
                if (preco == null) el.querySelector('input').checked = false;
                el.querySelector('[data-cobertura-uf]').textContent = texto;
                var estado = raiz.querySelector('[data-mapa-uf="' + el.dataset.uf + '"]');
                estado.dataset.cobertura = texto; estado.dataset.categoria = preco == null ? 'sem' : 'completo';
                estado.setAttribute('aria-label', el.dataset.uf + ' · ' + texto);
                estado.querySelector('title').textContent = el.dataset.uf + ' · ' + texto;
                raiz.querySelector('[data-mapa-rotulo="' + el.dataset.uf + '"]').dataset.categoria = estado.dataset.categoria;
            });
            legendaBens.querySelector('[data-bens-legenda="disponivel"]').textContent = disponiveis.join(' · ') || 'Nenhum estado';
            legendaBens.querySelector('[data-bens-legenda="indisponivel"]').textContent = indisponiveis.join(' · ') || 'Nenhum estado';
            return;
        }
        raiz.querySelector('.rel-mapa-legenda').hidden = false;
        raiz.querySelectorAll('#rel-ufs input').forEach(function (i) { i.disabled = false; });
        var grupos = { completo: [], certidoes: [], processos: [], sem: [] };
        raiz.querySelectorAll('.rel-uf').forEach(function (el) {
            var c = (cobertura[el.dataset.uf] || {})[tipo] || {};
            var categoria = c.certidoes && c.processos ? 'completo' : (c.certidoes ? 'certidoes' : (c.processos ? 'processos' : 'sem'));
            var texto = { completo: 'certidões e processos', certidoes: 'só certidões', processos: 'só processos', sem: 'sem cobertura online' }[categoria];
            grupos[categoria].push(el.dataset.uf);
            el.querySelector('[data-cobertura-uf]').textContent = texto;
            el.classList.toggle('rel-uf--sem', !c.certidoes && !c.processos);
            var estado = raiz.querySelector('[data-mapa-uf="' + el.dataset.uf + '"]');
            estado.dataset.cobertura = texto;
            estado.dataset.categoria = categoria;
            var rotulo = raiz.querySelector('[data-mapa-rotulo="' + el.dataset.uf + '"]');
            rotulo.dataset.categoria = categoria;
            estado.setAttribute('aria-label', el.dataset.uf + ' · ' + texto);
            estado.querySelector('title').textContent = el.dataset.uf + ' · ' + texto;
            estado.classList.toggle('rel-mapa__estado--sem', !c.certidoes && !c.processos);
        });
        Object.keys(grupos).forEach(function (categoria) {
            raiz.querySelector('[data-legenda-cobertura="' + categoria + '"] [data-legenda-ufs]').textContent = grupos[categoria].join(' · ') || 'Nenhum estado';
        });
    }

    function atualizarMapa() {
        var escolhidas = ufsMarcadas();
        raiz.querySelectorAll('[data-mapa-uf]').forEach(function (estado) {
            var on = escolhidas.indexOf(estado.dataset.mapaUf) !== -1;
            estado.setAttribute('aria-checked', String(on));
            raiz.querySelector('[data-mapa-rotulo="' + estado.dataset.mapaUf + '"]').classList.toggle('rel-mapa__rotulo--selecionado', on);
        });
        porId('rel-ufs-selecionadas').innerHTML = escolhidas.length ? escolhidas.map(function (uf) {
            var estado = raiz.querySelector('[data-mapa-uf="' + uf + '"]');
            return '<button type="button" class="rel-mapa-chip" data-remover-uf="' + uf + '" aria-label="Remover ' + uf + '"><strong>' + uf + '</strong><span>' + esc(estado.dataset.cobertura || '') + '</span><span aria-hidden="true">×</span></button>';
        }).join('') : '<p class="rel-ajuda">Nenhum estado selecionado.</p>';
        var detalhes = porId('rel-cobertura-detalhes');
        var observacoes = bensAtivo() ? [] : escolhidas.filter(function (uf) {
            return ((cobertura[uf] || {})[tipoAtual] || {}).processos && observacoesCobertura[uf];
        }).map(function (uf) { return observacoesCobertura[uf]; });
        detalhes.textContent = observacoes.join(' ');
        detalhes.hidden = observacoes.length === 0;
    }

    function quantidadeEmpresas() {
        return ['essencial', 'completo'].indexOf(relTipo.value) !== -1 ? Number(porId('rel-aprofundar-empresas').value || 0) : 0;
    }
    function mostrarAprofundamento() {
        mostrar(porId('rel-aprofundamento'), ['essencial', 'completo'].indexOf(relTipo.value) !== -1);
    }
    function aplicarOrcamento(r, marcarUfs) {
        ultimoOrcamento = r;
        var camposTjms = r.campos_tjms || [];
        mostrar(porId('rel-dados-tjms'), camposTjms.length > 0);
        raiz.querySelectorAll('[data-tjms-campo]').forEach(function (el) { el.hidden = camposTjms.indexOf(el.dataset.tjmsCampo) === -1; });
        if (camposTjms.length && !porId('rel-tjms-nome').value) porId('rel-tjms-nome').value = nome.value;

        if (r.cobertura) cobertura = r.cobertura;
        porId('rel-cobertura-prometida').textContent = 'Blocos previstos: ' + ((r.cobertura_prometida || {}).blocos || []).map(function (b) { return b.rotulo; }).join(' · ');
        mostrarAprofundamento();
        tipoAtual = r.tipo_pessoa;
        etapa2.classList.toggle('rel-configuracao--bens', bensAtivo());
        mostrar(porId('rel-toolbar-bens'), bensAtivo());
        mostrar(porId('rel-detalhes-bens'), bensAtivo());
        if (bensAtivo() && r.preco && r.preco.precos_por_uf) precosBens = r.preco.precos_por_uf;
        pintarCobertura(tipoAtual);
        mostrar(porId('rel-opcoes-bens'), bensAtivo());
        porId('rel-ufs-rotulo').textContent = bensAtivo() ? 'Pesquisa em cartório (opcional)' : (inquilinoAtivo() ? 'UF do imóvel' : 'UFs do Tribunal de Justiça');
        if (inquilinoAtivo()) porId('rel-ufs-ajuda').textContent = 'Marque a UF do imóvel; ela está inclusa no preço. Outras UFs, onde o pretendente morou ou trabalhou, custam à parte. Tab e Espaço ou Enter para selecionar.';
        else porId('rel-ufs-ajuda').textContent = bensAtivo() ? 'Escolha onde pesquisar imóveis do alvo.' : 'Selecione os estados. A primeira UF está inclusa no preço.';
        if (bensAtivo()) {
            porId('rel-nacional-preco').textContent = 'Pesquisa nacional: ' + Object.keys(precosBens).length + ' UFs · ' + dinheiro(r.preco.nacional_total) + ' de pesquisa, além do valor do relatório. MA sem preço disponível.';
            var vistos = {}; (r.base_propria || []).forEach(function (b) { if (b.uf) vistos[b.uf] = b.consultado_em; });
            porId('rel-acervo-bens').textContent = Object.keys(vistos).length ? 'Base própria: ' + Object.keys(vistos).map(function (uf) { return uf + ' · já visto aqui em ' + (vistos[uf] ? new Date(vistos[uf]).toLocaleDateString('pt-BR') : 'data não informada'); }).join('; ') : 'A base própria não tem imóvel anterior para este documento.';
        }
        var id = r.identificacao || {};
        if (bensAtivo() && id.uf) ufSugestaoBens = id.uf;
        var nomeAlvo = id.nome || nome.value;
        var linhas = nomeAlvo ? ['<strong>' + esc(nomeAlvo) + '</strong>'] : [];
        linhas.push(esc(r.documento) + ' · ' + (tipoAtual === 'PF' ? 'Pessoa física' : 'Empresa') + (id.situacao ? ' · ' + esc(id.situacao) : ''));
        if (origemAlvo) linhas.push(esc(origemAlvo));
        if (id.uf) linhas.push('Sede: ' + esc(id.municipio || '') + '/' + esc(id.uf));
        if (tipoAtual === 'PF' && inquilinoAtivo()) linhas.push('Nome e data de nascimento vêm do cadastro em bureau de crédito e são conferidos na Receita Federal.');
        else if (tipoAtual === 'PF' && !bensAtivo()) linhas.push('O nome e a data de nascimento são localizados na base privada e conferidos na Receita Federal. Sem UF marcada, usamos a do endereço encontrado.');
        selecionado.innerHTML = linhas.join('<br>');
        mostrar(selecionado, true);
        if (marcarUfs) {
            raiz.querySelectorAll('#rel-ufs input').forEach(function (i) { i.checked = (r.ufs || []).indexOf(i.value) !== -1; });
        }
        atualizarMapa();
        var sem = r.ufs_sem_cobertura || [];
        var avisoSem = porId('rel-sem-cobertura');
        avisoSem.textContent = sem.length ? 'Sem certidão nem processo online do Tribunal de Justiça em: ' + sem.join(', ') + '. Essas UFs aparecem no relatório como não cobertas.' : '';
        mostrar(avisoSem, sem.length > 0);
        porId('rel-preco').textContent = r.preco_label;
        var p = r.preco || {};
        var det = (bensAtivo() ? p.ufs : (p.ufs || 1)) + (p.ufs > 1 ? ' UFs' : ' UF');
        if (p.desconto_pct) det += ' · ' + r.bruto_label + ' com ' + String(p.desconto_pct).replace('.', ',') + '% de desconto do plano';
        else if (p.regra === 'custo') det += ' · preço de custo do seu plano';
        mostrar(porId('rel-preco-bens'), bensAtivo());
        if (bensAtivo()) {
            det = 'Até ' + p.empresas + ' empresas' + (p.desconto_pct ? ' · ' + p.desconto_pct + '% de desconto aplicado' : '');
            porId('rel-empresas-quantidade').textContent = 'Até ' + p.empresas + ' empresas';
            porId('rel-empresas-inclusao').textContent = Number(extrasBens.value) > 0
                ? (p.empresas - Number(extrasBens.value)) + ' incluídas + ' + Number(extrasBens.value) + ' adicionais'
                : 'Incluídas automaticamente';
            porId('rel-escopo-cartorios').textContent = !incluirCartorios.checked ? 'Sem pesquisa em cartório' : 'Cartórios nos estados escolhidos';
            porId('rel-ampliar-empresas-rotulo').textContent = 'Pesquisar mais empresas' + (Number(extrasBens.value) > 0 ? ' · até ' + p.empresas + ' empresas' : '');
            porId('rel-preco-base-bens').textContent = dinheiro(p.base_total);
            porId('rel-preco-emolumentos').textContent = dinheiro(p.emolumentos);
            porId('rel-preco-taxas').textContent = dinheiro(p.taxas_pesquisa);
            porId('rel-cartorios-status').textContent = p.ufs
                ? 'Cartórios: ' + p.ufs + (p.ufs === 1 ? ' estado' : ' estados') + ' · ' + dinheiro(p.imoveis_total)
                : (incluirCartorios.checked ? 'Escolha os estados para incluir cartórios.' : 'Sem cartórios · R$ 0,00');
        }
        if (p.aprofundamento) det += ' · até ' + p.aprofundamento.quantidade + ' empresas: ' + dinheiro(p.aprofundamento.total) + ' (incluído no total)';
        porId('rel-preco-det').textContent = det;
        mostrar(etapa2, passoAtual === 3);
    }

    function orcar(marcarUfs) {
        setErro('');
        var documento = digitos(doc.value);
        var seq = ++orcamentoSeq;
        documentoOrcado = null; pagar.disabled = true; identificar.disabled = true; atualizarNavegacao();
        identificar.textContent = 'Calculando preço…';
        var corpo = { documento: documento, tipo: relTipo.value, aprofundar_empresas: quantidadeEmpresas(), empresas_extras: bensAtivo() ? Number(extrasBens.value || 0) : 0 };
        if (bensAtivo()) {
            if (!incluirCartorios.checked) corpo.ufs = [];
            else if (!marcarUfs) corpo.ufs = ufsMarcadas();
            else if (ufSugestaoBens && precosBens[ufSugestaoBens] != null) corpo.ufs = [ufSugestaoBens];
        } else if (!marcarUfs) corpo.ufs = ufsMarcadas();
        return http('POST', '/app/relatorios/orcamento', corpo).then(function (r) {
            if (seq !== orcamentoSeq || !document.body.contains(raiz)) return;
            aplicarOrcamento(r, marcarUfs); documentoOrcado = documento; pagar.disabled = false; atualizarNavegacao();
        }).catch(function (e) { if (seq === orcamentoSeq) setErro(e.message); })
            .finally(function () {
                if (seq === orcamentoSeq) { identificar.disabled = false; atualizarEntradaExterna();
        identificar.textContent = temNome(doc.value) ? 'Buscar CPF/CNPJ fora do acervo' : 'Identificar e calcular preço'; }
            });
    }

    var sugestoes = porId('rel-sugestoes');
    var conteudoSugestoes = porId('rel-sugestoes-conteudo');
    var acoesBusca = porId('rel-busca-acoes');
    var novoDocumento = porId('rel-novo-documento');
    var adicionarNovo = porId('rel-adicionar-novo');
    var nomeNovo = porId('rel-novo-nome');
    var finNovo = porId('rel-novo-finalidade');
    var guardarNovo = porId('rel-guardar-novo');
    var novoStatus = porId('rel-novo-status');
    var documentoNovo = null, guardandoNovo = false;
    var buscaStatus = porId('rel-busca-status');
    var selecionado = porId('rel-alvo-selecionado');
    var identificar = porId('rel-identificar');
    var buscaTimer = null;
    var buscaSeq = 0;
    var hits = [];
    var ativo = -1;
    var nomeAutomatico = null;
    var origemAlvo = null;
    var orcamentoSeq = 0;
    var documentoOrcado = null;

    var opcoesDescoberta = JSON.parse(raiz.dataset.descoberta || '{}');
    var abrirDescoberta = porId('rel-abrir-descoberta');
    var painelDescoberta = porId('rel-descoberta');
    var tipoDescoberta = porId('rel-descoberta-tipo');
    var finalidadeDescoberta = porId('rel-descoberta-finalidade');
    var btnDescobrir = porId('rel-descobrir');
    var statusDescoberta = porId('rel-descoberta-status');
    var resultadosDescoberta = porId('rel-descoberta-resultados');
    var candidatosExternos = [], chaveDescoberta = null, payloadDescoberta = null, descobrindo = false;
    function pintarCandidatos() {
        resultadosDescoberta.innerHTML = candidatosExternos.map(function (c, i) {
            return '<button type="button" class="rel-candidato" data-candidato="' + i + '"><strong>' + esc(c.nome) + '</strong><span>' + esc(c.documento_formatado) + '</span>'
                + (c.nascimento || c.sexo ? '<span>' + esc([c.nascimento ? 'Nascimento: ' + c.nascimento : '', c.sexo ? 'Sexo: ' + c.sexo : ''].filter(Boolean).join(' · ')) + '</span>' : '')
                + '<small>' + esc(c.origem) + '</small><b>Selecionar para o relatório →</b></button>';
        }).join('');
    }
    function limparDescoberta() {
        chaveDescoberta = null; payloadDescoberta = null; candidatosExternos = [];
        resultadosDescoberta.innerHTML = ''; statusDescoberta.textContent = '';
    }
    function atualizarEntradaExterna() {
        limparDescoberta(); mostrar(painelDescoberta, false);
        mostrar(abrirDescoberta, false); mostrar(identificar, false); mostrar(novoDocumento, false); documentoNovo = null;
    }
    function pintarDescoberta() {
        var tipo = tipoDescoberta.value, opcao = opcoesDescoberta[tipo] || {};
        var valor = Number(opcao.preco || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
        mostrar(porId('rel-descoberta-finalidade-campo'), tipo === 'PF');
        porId('rel-descoberta-info').textContent = tipo === 'PF'
            ? 'Busca por nome completo: ' + valor + '. O valor é cobrado mesmo sem correspondências; falhas são estornadas. Confira nascimento e sexo para distinguir homônimos.'
            : 'Busca gratuita por razão social exata na base RFB. A cobertura inclui empresas que são sócias de outras empresas; não encontrar um CNPJ não significa que a empresa não existe.';
        btnDescobrir.textContent = (tipo === 'PF' ? 'Buscar CPF · ' : 'Buscar CNPJ · ') + valor;
        btnDescobrir.disabled = !opcao.disponivel;
        if (!opcao.disponivel) statusDescoberta.textContent = 'Busca indisponível agora. Informe o CPF/CNPJ diretamente ou tente mais tarde.';
    }
    function abrirBuscaExterna() {
        if (!temNome(doc.value)) return;
        buscaSeq++; clearTimeout(buscaTimer); fecharSugestoes(); statusBusca('');
        mostrar(sugestoes, true); mostrar(painelDescoberta, true); mostrar(acoesBusca, false); conteudoSugestoes.innerHTML = ''; mostrar(novoDocumento, false);
        pintarDescoberta(); tipoDescoberta.focus({ preventScroll: true });
    }
    // Manter o campo focado até o clique: fechar sugestões no blur deslocava o botão.
    [abrirDescoberta, identificar].forEach(function (botao) {
        botao.addEventListener('pointerdown', function (e) { e.preventDefault(); });
    });
    abrirDescoberta.addEventListener('click', abrirBuscaExterna);
    tipoDescoberta.addEventListener('change', function () { limparDescoberta(); pintarDescoberta(); });
    finalidadeDescoberta.addEventListener('input', function () { limparDescoberta(); });
    btnDescobrir.addEventListener('click', function () {
        if (descobrindo) return;
        var termo = doc.value.trim(), finalidade = finalidadeDescoberta.value.trim(), tipo = tipoDescoberta.value;
        if (termo.split(/\s+/).filter(Boolean).length < 2) { statusDescoberta.textContent = 'Informe o nome completo ou a razão social com pelo menos duas palavras.'; doc.focus(); return; }
        if (tipo === 'PF' && finalidade.length < minFinalidade) { statusDescoberta.textContent = 'Descreva a finalidade com pelo menos ' + minFinalidade + ' caracteres.'; finalidadeDescoberta.focus(); return; }
        var opcao = opcoesDescoberta[tipo] || {};
        if (!opcao.disponivel) return;
        var payload = { nome: termo, tipo_pessoa: tipo, finalidade: tipo === 'PF' ? finalidade : null, preco_confirmado: Number(opcao.preco || 0) };
        var serializado = JSON.stringify(payload);
        if (payloadDescoberta !== serializado || !chaveDescoberta) {
            chaveDescoberta = window.crypto.randomUUID ? window.crypto.randomUUID() : Date.now().toString(36) + '-' + Math.random().toString(36).slice(2) + '-relatorios';
            payloadDescoberta = serializado;
        }
        payload.idempotencia = chaveDescoberta;
        descobrindo = true; btnDescobrir.disabled = true; tipoDescoberta.disabled = true; doc.readOnly = true; finalidadeDescoberta.readOnly = true; identificar.disabled = true;
        statusDescoberta.textContent = 'Buscando na origem… Aguarde a resposta.'; resultadosDescoberta.innerHTML = '';
        http('POST', '/app/relatorios/descobrir-alvo', payload).then(function (r) {
            if (!document.body.contains(raiz)) return;
            candidatosExternos = r.candidatos || [];
            var total = Number(r.total_origem || candidatosExternos.length);
            statusDescoberta.textContent = candidatosExternos.length
                ? (candidatosExternos.length === 1 ? 'Uma correspondência encontrada.' : candidatosExternos.length + ' correspondências encontradas.') + ' Confira os dados e escolha para continuar.' + (total > candidatosExternos.length ? ' A origem informou ' + total + ' correspondências e retornou apenas parte delas.' : '')
                : (tipo === 'PJ' ? 'Nenhum CNPJ encontrado nesta base parcial. Confira a razão social exata ou informe o CNPJ diretamente.' : 'A origem não retornou CPF para este nome. A busca foi concluída e cobrada conforme o valor informado.');
            pintarCandidatos();
        }).catch(function (e) {
            if (!document.body.contains(raiz)) return;
            if (e.dados && e.dados.tentativa_finalizada) { chaveDescoberta = null; payloadDescoberta = null; }
            statusDescoberta.textContent = e.message + (e.dados ? '' : ' Clique novamente para recuperar a mesma solicitação, sem repetir a cobrança.');
        }).finally(function () {
            descobrindo = false; tipoDescoberta.disabled = false; doc.readOnly = false; finalidadeDescoberta.readOnly = false; identificar.disabled = false;
            btnDescobrir.disabled = !opcao.disponivel;
            salvarEstado();
        });
    });
    resultadosDescoberta.addEventListener('click', function (e) {
        var botao = e.target.closest('[data-candidato]'); if (!botao) return;
        var c = candidatosExternos[Number(botao.dataset.candidato)]; if (!c) return;
        var finalidadeEscolhida = finalidadeDescoberta.value;
        doc.value = c.documento_formatado; doc.dispatchEvent(new Event('input', { bubbles: true }));
        abrirNovoDocumento();
        if (c.documento.length === 11) { nomeNovo.value = c.nome; finNovo.value = finalidadeEscolhida; }

    });

    function temNome(v) { return /[a-zÀ-ÿ]/i.test(v || ''); }
    function normalizarTexto(v) { return String(v || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); }
    function statusBusca(msg) { buscaStatus.textContent = msg || ''; mostrar(buscaStatus, !!msg); }
    function fecharSugestoes() {
        mostrar(sugestoes, false);
        doc.setAttribute('aria-expanded', 'false');
        doc.removeAttribute('aria-activedescendant');
        hits = []; ativo = -1;
    }
    function destacar(texto, termo, numero) {
        texto = String(texto || '');
        var alvo = numero ? digitos(termo) : normalizarTexto(termo.trim());
        if (!alvo) return esc(texto);
        var chars = '', mapa = [];
        for (var i = 0; i < texto.length; i++) {
            var n = numero ? (/\d/.test(texto[i]) ? texto[i] : '') : normalizarTexto(texto[i]);
            for (var j = 0; j < n.length; j++) { chars += n[j]; mapa.push(i); }
        }
        var pos = chars.indexOf(alvo);
        if (pos === -1) return esc(texto);
        var inicio = mapa[pos], fim = mapa[pos + alvo.length - 1] + 1;
        return esc(texto.slice(0, inicio)) + '<mark>' + esc(texto.slice(inicio, fim)) + '</mark>' + esc(texto.slice(fim));
    }
    function marcarAtivo(indice) {
        if (!hits.length) return;
        ativo = (indice + hits.length) % hits.length;
        sugestoes.querySelectorAll('[role="option"]').forEach(function (el, i) {
            el.setAttribute('aria-selected', String(i === ativo));
            if (i === ativo) { doc.setAttribute('aria-activedescendant', el.id); el.scrollIntoView({ block: 'nearest' }); }
        });
    }
    function buscarAlvos() {
        clearTimeout(buscaTimer);
        var termo = doc.value.trim();
        var letras = (termo.match(/[a-zÀ-ÿ]/gi) || []).length;
        var numero = !temNome(termo);
        if ((numero && digitos(termo).length < 4) || (!numero && letras < 2)) {
            fecharSugestoes(); statusBusca(''); return Promise.resolve();
        }
        var seq = ++buscaSeq;
        fecharSugestoes(); statusBusca('Buscando no seu acervo…');
        doc.setAttribute('aria-busy', 'true');
        return http('GET', '/app/relatorios/alvos?busca=' + encodeURIComponent(termo)).then(function (r) {
            if (seq !== buscaSeq || !document.body.contains(raiz)) return;
            hits = r.data || []; ativo = -1;
            statusBusca(hits.length ? '' : 'Nenhum alvo encontrado no seu acervo.');
            conteudoSugestoes.innerHTML = '<div class="rel-sug-cab">' + (hits.length ? (r.aproximada ? 'Nomes parecidos no seu acervo' : 'No seu acervo') : 'Buscar ou adicionar') + '</div>'
                + '<div role="listbox" id="rel-sugestoes-lista" aria-label="Pessoas e empresas do seu acervo">'
                + hits.map(function (h, i) {
                    var iniciais = (h.nome || '').split(/\s+/).filter(Boolean).slice(0, 2).map(function (v) { return v[0]; }).join('');
                    return '<div class="rel-sug-item" role="option" id="rel-sug-' + i + '" aria-selected="false" data-indice="' + i + '">'
                        + '<span class="rel-sug-avatar" aria-hidden="true">' + esc(iniciais.toUpperCase()) + '</span>'
                        + '<div class="rel-sug-id"><strong>' + destacar(h.nome, termo, false) + '</strong><span>' + destacar(h.documento_formatado, numero ? termo : '', numero)
                        + (h.municipio || h.uf ? ' · ' + esc([h.municipio, h.uf].filter(Boolean).join('/')) : '') + '</span>'
                        + '<span class="rel-sug-origem">' + esc(h.origem) + ' · ' + (h.tipo_pessoa === 'PF' ? 'Pessoa física' : 'Empresa') + '</span></div>'
                        + '<span class="rel-sug-acao" aria-hidden="true">Selecionar</span></div>';
                }).join('') + '</div><div class="rel-sug-rod">↑ ↓ para escolher · Enter para selecionar · Esc para fechar</div>';
            pintarAcaoNova(termo);
            mostrar(sugestoes, true); doc.setAttribute('aria-expanded', 'true');
            if (hits.length === 1) marcarAtivo(0);
        }).catch(function (e) {
            if (seq === buscaSeq) { fecharSugestoes(); conteudoSugestoes.innerHTML = ''; pintarAcaoNova(termo); mostrar(sugestoes, !acoesBusca.hidden); statusBusca('Não foi possível buscar no acervo. ' + e.message); }
        }).finally(function () { if (seq === buscaSeq) doc.removeAttribute('aria-busy'); });
    }
    function escolherAlvo(indice) {
        var h = hits[indice]; if (!h) return;
        ufSugestaoBens = h.uf || null;
        buscaSeq++; clearTimeout(buscaTimer); doc.removeAttribute('aria-busy');
        doc.value = h.documento_formatado;
        nome.value = h.nome; nomeAutomatico = h.nome;
        origemAlvo = h.origem + ' do seu acervo';
        selecionado.innerHTML = '<strong>' + esc(h.nome) + '</strong><br>' + esc(h.documento_formatado) + ' · ' + esc(h.origem) + ' do seu acervo';
        mostrar(selecionado, true); fecharSugestoes(); statusBusca(''); mostrar(painelDescoberta, false); mostrar(abrirDescoberta, false);
        mostrar(identificar, false); identificar.textContent = 'Identificar e calcular preço';
        doc.focus({ preventScroll: true });
        mostrar(etapa2, false); tipoAtual = null; documentoOrcado = null;
        orcar(true);
    }
    sugestoes.addEventListener('pointerdown', function (e) { if (e.target.closest('[role="option"]')) e.preventDefault(); });
    sugestoes.addEventListener('click', function (e) { var item = e.target.closest('[data-indice]'); if (item) escolherAlvo(Number(item.dataset.indice)); });
    sugestoes.addEventListener('mousemove', function (e) {
        var item = e.target.closest('[data-indice]'); if (item && ativo !== Number(item.dataset.indice)) marcarAtivo(Number(item.dataset.indice));
    });
    function pintarAcaoNova(termo) {
        var numero = digitos(termo), porNome = temNome(termo);
        var completo = !porNome && (numero.length === 11 || numero.length === 14);
        var existe = hits.some(function (h) { return h.documento === numero; });
        mostrar(abrirDescoberta, porNome);
        mostrar(adicionarNovo, completo && !existe);
        mostrar(acoesBusca, porNome || (completo && !existe));
        adicionarNovo.innerHTML = '<strong>+ Adicionar ' + esc(termo) + ' ao acervo</strong><span>Documento novo · guardar e usar no relatório</span>';
    }
    function selecionarGuardado(h) {
        ufSugestaoBens = h.uf || null;
        nome.value = h.nome; nomeAutomatico = h.nome;
        origemAlvo = h.origem || 'No seu acervo';
        selecionado.innerHTML = '<strong>' + esc(h.nome) + '</strong><br>' + esc(doc.value) + ' · ' + esc(h.origem || 'No seu acervo');
        mostrar(selecionado, true); fecharSugestoes(); mostrar(novoDocumento, false); statusBusca('');
        if (finNovo.value.trim()) porId('rel-finalidade').value = finNovo.value.trim();
        orcar(true);
    }
    function abrirNovoDocumento() {
        var numero = digitos(doc.value);
        if (![11, 14].includes(numero.length) || guardandoNovo) return;
        var atual = doc.value, seq = ++buscaSeq;
        clearTimeout(buscaTimer); doc.removeAttribute('aria-busy');
        documentoNovo = numero; nomeNovo.value = ''; novoStatus.textContent = ''; finNovo.value = '';
        mostrar(novoDocumento, true); mostrar(nomeNovo.parentElement, numero.length === 11); mostrar(guardarNovo, numero.length === 11);
        mostrar(porId('rel-novo-finalidade-campo'), numero.length === 11);
        porId('rel-novo-titulo').textContent = 'Adicionar ' + atual + ' ao acervo';
        mostrar(sugestoes, true); mostrar(acoesBusca, false); conteudoSugestoes.innerHTML = ''; mostrar(painelDescoberta, false);
        if (numero.length === 14) {
            novoStatus.textContent = 'Conferindo a ficha pública…'; adicionarNovo.disabled = true; guardandoNovo = true; doc.readOnly = true;
            http('POST', '/app/consultas/alvos/carteira', { documentos: [numero] }).then(function (r) {
                if (seq !== buscaSeq || doc.value !== atual || !document.body.contains(raiz)) return;
                var h = (r.resultados || [])[0];
                if (!h || !['criado', 'existente'].includes(h.status)) throw new Error(h && h.motivo || r.error || 'Não foi possível guardar este CNPJ.');
                selecionarGuardado(h);
            }).catch(function (e) { if (seq === buscaSeq) { mostrar(novoDocumento, true); mostrar(guardarNovo, false); mostrar(porId('rel-novo-finalidade-campo'), false); novoStatus.textContent = e.message; } })
                .finally(function () { adicionarNovo.disabled = false; guardandoNovo = false; doc.readOnly = false; });
            return;
        }
        mostrar(novoDocumento, true); mostrar(guardarNovo, true); mostrar(porId('rel-novo-finalidade-campo'), true);
        porId('rel-novo-titulo').textContent = 'Adicionar ' + atual + ' ao acervo';
        nomeNovo.focus({ preventScroll: true });
    }
    adicionarNovo.addEventListener('click', abrirNovoDocumento);
    guardarNovo.addEventListener('click', function () {
        if (guardandoNovo || documentoNovo !== digitos(doc.value)) return;
        var nomeInformado = nomeNovo.value.trim(), finalidade = finNovo.value.trim(), numero = documentoNovo, seq = buscaSeq;
        if (!nomeInformado || finalidade.length < minFinalidade) { novoStatus.textContent = 'Informe o nome completo e a finalidade com pelo menos ' + minFinalidade + ' caracteres.'; return; }
        guardandoNovo = true; guardarNovo.disabled = true; doc.readOnly = true;
        http('POST', '/app/consulta/nova/alvo/resolver', { documento: numero }).then(function (r) {
            if (!r.success) throw new Error(r.error || 'Não foi possível conferir o documento.');
            if (r.status === 'existente') return r;
            return http('POST', '/app/consulta/nova/alvo/resolver', { documento: numero, nome: nomeInformado, finalidade: finalidade, associacao: 'novo_cliente' });
        }).then(function (r) {
            if (!r.success) throw new Error(r.error || 'Não foi possível guardar o documento.');
            if (seq === buscaSeq && numero === digitos(doc.value) && document.body.contains(raiz)) selecionarGuardado(r);
        }).catch(function (e) { if (seq === buscaSeq) novoStatus.textContent = e.message; })
            .finally(function () { guardandoNovo = false; guardarNovo.disabled = false; doc.readOnly = false; });
    });

    function identificarAlvo() {
        if (temNome(doc.value)) { abrirBuscaExterna(); return; }
        var d = digitos(doc.value);
        if (d.length !== 11 && d.length !== 14) { setErro('Informe um CPF/CNPJ completo ou selecione um alvo encontrado no acervo.'); doc.focus(); return; }
        buscaSeq++; clearTimeout(buscaTimer); doc.removeAttribute('aria-busy'); fecharSugestoes(); statusBusca('');
        var h = hits.find(function (h) { return h.documento === d; });
        if (h) { escolherAlvo(hits.indexOf(h)); return; }
        abrirNovoDocumento();
    }
    identificar.addEventListener('click', identificarAlvo);
    doc.addEventListener('input', function (e) {
        if (!e.isComposing && window.CamposConsulta) window.CamposConsulta.aplicarMascaraEntrada(doc, 'documento');
        orcamentoSeq++; documentoOrcado = null; tipoAtual = null;
        buscaSeq++; clearTimeout(buscaTimer); clearTimeout(timerOrcamento);
        identificar.disabled = false; doc.removeAttribute('aria-busy');
        mostrar(etapa2, false); mostrar(selecionado, false); fecharSugestoes(); statusBusca(''); setErro('');
        if (nomeAutomatico !== null && nome.value === nomeAutomatico) nome.value = '';
        raiz.querySelectorAll('[data-tjms-campo] input, [data-tjms-campo] select').forEach(function (el) { el.value = ''; });
        nomeAutomatico = null; ufSugestaoBens = null;
        origemAlvo = null;
        atualizarEntradaExterna(); atualizarNavegacao();
        identificar.textContent = temNome(doc.value) ? 'Buscar CPF/CNPJ fora do acervo' : 'Identificar e calcular preço';
        if (!e.isComposing) buscaTimer = setTimeout(buscarAlvos, 250);
    });
    doc.addEventListener('compositionend', function () { doc.dispatchEvent(new Event('input', { bubbles: true })); });
    doc.addEventListener('focus', function () {
        if (hits.length) { mostrar(sugestoes, true); doc.setAttribute('aria-expanded', 'true'); }
        else if (doc.value.trim().length >= 2 && !documentoOrcado) { clearTimeout(buscaTimer); buscaTimer = setTimeout(buscarAlvos, 250); }
    });
    doc.addEventListener('blur', function () {
        buscaSeq++; clearTimeout(buscaTimer); doc.removeAttribute('aria-busy');
        // Como em Consultas, a prévia continua aberta para escolher ou guardar um alvo.
        doc.removeAttribute('aria-activedescendant');
    });
    doc.addEventListener('keydown', function (e) {
        if (e.isComposing) return;
        var aberto = !sugestoes.hidden && hits.length;
        if (e.key === 'ArrowDown' && aberto) { e.preventDefault(); marcarAtivo(ativo + 1); return; }
        if (e.key === 'ArrowUp' && aberto) { e.preventDefault(); marcarAtivo(ativo < 0 ? hits.length - 1 : ativo - 1); return; }
        if (e.key === 'Escape') { e.preventDefault(); buscaSeq++; clearTimeout(buscaTimer); fecharSugestoes(); statusBusca(''); doc.removeAttribute('aria-busy'); return; }
        if (e.key === 'Enter') {
            e.preventDefault();
            if (aberto && ativo >= 0) escolherAlvo(ativo);
            else if (aberto) marcarAtivo(0);
            else identificarAlvo();
        }
    });
    function alternarUf(uf) {
        var input = raiz.querySelector('#rel-ufs input[value="' + uf + '"]');
        if (!input || input.disabled || !tipoAtual) return;
        input.checked = !input.checked;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }
    porId('rel-ufs').addEventListener('click', function (e) {
        var estado = e.target.closest('[data-mapa-uf], [data-mapa-rotulo], [data-remover-uf]');
        if (estado) alternarUf(estado.dataset.mapaUf || estado.dataset.mapaRotulo || estado.dataset.removerUf);
    });
    porId('rel-ufs').addEventListener('keydown', function (e) {
        var estado = e.target.closest('[data-mapa-uf]');
        if (estado && (e.key === ' ' || e.key === 'Enter')) { e.preventDefault(); alternarUf(estado.dataset.mapaUf); }
    });
    ['focusin', 'focusout'].forEach(function (evento) {
        porId('rel-ufs').addEventListener(evento, function (e) {
            var estado = e.target.closest('[data-mapa-uf]');
            if (estado) raiz.querySelector('[data-mapa-rotulo="' + estado.dataset.mapaUf + '"]').classList.toggle('rel-mapa__rotulo--foco', evento === 'focusin');
        });
    });
    porId('rel-ufs').addEventListener('change', function () {
        if (bensAtivo() && ufsMarcadas().length) incluirCartorios.checked = true;
        atualizarMapa();
        orcamentoSeq++; documentoOrcado = null; pagar.disabled = true;
        clearTimeout(timerOrcamento);
        timerOrcamento = setTimeout(function () { orcar(false); }, 250);
    });

    function trocarRelatorio() {
        orcamentoSeq++; documentoOrcado = null; pagar.disabled = true;
        porId('rel-pedido-titulo').textContent = bensAtivo() ? 'Nova busca de bens' : (inquilinoAtivo() ? 'Novo relatório do inquilino' : (relTipo.value === 'completo' ? 'Novo relatório Completo' : 'Novo relatório Essencial'));
        mostrar(porId('rel-opcoes-bens'), bensAtivo());
        mostrarAprofundamento();
        mostrar(porId('rel-opcoes-inquilino'), inquilinoAtivo());
        var fin = porId('rel-finalidade');
        if (inquilinoAtivo() && !fin.value.trim()) fin.value = finalidadeInquilino;
        else if (!inquilinoAtivo() && fin.value.trim() === finalidadeInquilino) fin.value = '';
        if (tipoAtual) { pintarCobertura(tipoAtual); orcar(true); }
    }
    relTipo.addEventListener('change', trocarRelatorio);
    function escolherRelatorio(tipo) {
        if (pedidoAtual && passoAtual >= 4) pedidoAtual = null;
        var mudou = relTipo.value !== tipo;
        if (tipo === 'bens') {
            incluirCartorios.checked = true;
            porId('rel-opcoes-pesquisa').open = false;
            porId('rel-ampliar-empresas').open = Number(extrasBens.value) > 0;
        }
        relTipo.value = tipo; relatorioEscolhido = true;
        if (mudou) trocarRelatorio();
        else if (tipo === 'bens' && tipoAtual) orcar(true);
        irParaPasso(2);
    }
    porId('rel-novo').addEventListener('click', function () { escolherRelatorio('essencial'); });
    var novoCompleto = porId('rel-novo-completo');
    if (novoCompleto) novoCompleto.addEventListener('click', function () { escolherRelatorio('completo'); });
    var novoInquilino = porId('rel-novo-inquilino');
    if (novoInquilino) novoInquilino.addEventListener('click', function () { escolherRelatorio('inquilino'); });
    var novoBens = porId('rel-novo-bens');
    if (novoBens) novoBens.addEventListener('click', function () { escolherRelatorio('bens'); });
    porId('rel-aprofundar-empresas').addEventListener('change', function () { if (digitos(doc.value).length >= 11) orcar(false); });
    extrasBens.addEventListener('input', function () { orcamentoSeq++; documentoOrcado = null; pagar.disabled = true; clearTimeout(timerOrcamento); timerOrcamento = setTimeout(function () { if (tipoAtual) orcar(false); }, 250); });
    function selecionarBens(todas) {
        limparErroCampo('rel-ufs');
        incluirCartorios.checked = todas;
        raiz.querySelectorAll('#rel-ufs input').forEach(function (i) { i.checked = todas && precosBens[i.value] != null; });
        atualizarMapa(); orcar(false);
    }
    porId('rel-todas-bens').addEventListener('click', function () { selecionarBens(true); });
    porId('rel-limpar-bens').addEventListener('click', function () { selecionarBens(false); });
    incluirCartorios.addEventListener('change', function () {
        limparErroCampo('rel-ufs');
        if (incluirCartorios.checked) orcar(true);
        else selecionarBens(false);
    });

    form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        if (passoAtual !== 3) { if (!continuar.disabled) irParaPasso(3); else identificarAlvo(); return; }
        if (!sugestoes.hidden && !novoDocumento.hidden) { guardarNovo.click(); return; }
        if (etapa2.hidden || !documentoOrcado || documentoOrcado !== digitos(doc.value)) { identificarAlvo(); return; }
        var fin = porId('rel-finalidade').value.trim();
        Object.keys(camposInvalidos).forEach(limparErroCampo);
        if (fin.length < minFinalidade) destacarCampo('rel-finalidade', 'Descreva a finalidade com pelo menos ' + minFinalidade + ' caracteres.');
        if (ufsMarcadas().length === 0 && ((bensAtivo() && incluirCartorios.checked) || (!bensAtivo() && tipoAtual === 'PJ') || quantidadeEmpresas() > 0 || inquilinoAtivo())) {
            destacarCampo('rel-ufs', inquilinoAtivo() ? 'Marque a UF do imóvel.' : 'Selecione ao menos um estado para a pesquisa.');
        }
        if (inquilinoAtivo()) {
            if (valorAluguel() === null) destacarCampo('rel-aluguel', 'Informe o valor do aluguel.');
            if (!porId('rel-aceite').checked) destacarCampo('rel-aceite', 'Confirme que o pretendente autorizou a análise.');
        }
        if (focarPrimeiroErro()) {
            setErro('Preencha os campos destacados para gerar o relatório.');
            return;
        }
        pagar.disabled = true; pagar.textContent = 'Gerando…';
        http('POST', '/app/relatorios', { tipo: relTipo.value, aprofundar_empresas: quantidadeEmpresas(), empresas_extras: bensAtivo() ? Number(extrasBens.value || 0) : 0, documento: digitos(doc.value), nome: nome.value.trim() || null, dados_tjms: Object.fromEntries(((ultimoOrcamento || {}).campos_tjms || []).map(function (campo) { return [campo, porId('rel-tjms-' + campo).value.trim() || null]; })), ufs: ufsMarcadas(), finalidade: fin, aluguel: inquilinoAtivo() ? valorAluguel() : null, aceite: inquilinoAtivo() && porId('rel-aceite').checked })
            .then(function (r) {
                form.reset(); mostrar(porId('rel-opcoes-inquilino'), inquilinoAtivo()); atualizarEntradaExterna(); mostrar(etapa2, false); mostrar(selecionado, false); fecharSugestoes(); statusBusca('');
                buscaSeq++; clearTimeout(buscaTimer); orcamentoSeq++; documentoOrcado = null; tipoAtual = null; nomeAutomatico = null; origemAlvo = null;
                relatorioEscolhido = false;
                acompanhar(r.pedido);
            })
            .catch(function (e) {
                var msg = e.message;
                Object.entries((e.dados || {}).errors || {}).forEach(function (entrada) {
                    var chave = entrada[0].replace(/^dados_tjms\./, '');
                    var id = ((ultimoOrcamento || {}).campos_tjms || []).includes(chave)
                        ? 'rel-tjms-' + chave : ({ finalidade: 'rel-finalidade', ufs: 'rel-ufs', aluguel: 'rel-aluguel', aceite: 'rel-aceite' })[chave];
                    if (id) destacarCampo(id, Array.isArray(entrada[1]) ? entrada[1][0] : entrada[1]);
                });
                focarPrimeiroErro();
                if (e.dados && e.dados.recarregar_url) msg += ' ';
                setErro(msg);
                if (e.dados && e.dados.recarregar_url) {
                    var a = document.createElement('a'); a.href = e.dados.recarregar_url; a.textContent = 'Recarregar saldo'; a.setAttribute('data-link', ''); a.style.fontWeight = '600'; a.style.color = 'inherit';
                    erro.appendChild(a);
                }
            })
            .finally(function () { pagar.disabled = false; pagar.textContent = 'Pagar e gerar relatório'; });
    });

    var painel = porId('rel-andamento');
    var formDados = porId('rel-form-dados');
    var trilhaUi = null;

    function pintarPedido(p) {
        pedidoAtual = p;
        passoAtual = p.pronto ? 5 : 4;
        atualizarNavegacao();
        porId('rel-andamento-titulo').textContent = (p.socio_anexo_origem_id ? 'Anexo de sócio · ' : (p.tipo === 'bens' ? 'Busca de bens · ' : (p.tipo === 'inquilino' ? 'Inquilino · ' : (p.tipo === 'completo' ? 'Completo · ' : 'Relatório de ')))) + (p.nome || p.documento);
        var st = porId('rel-andamento-status');
        st.textContent = p.pronto ? (p.cobertura_parcial ? 'Entrega parcial' : p.semaforo_rotulo) : p.rotulo;
        st.style.backgroundColor = p.pronto ? (p.cobertura_parcial ? '#b45309' : p.semaforo_hex) : (p.status === 'falhou' ? '#b91c1c' : (p.aguardando_dados ? '#b45309' : '#1e4679'));
        porId('rel-etapas').innerHTML = (p.etapas || []).map(function (e) {
            return '<div class="rel-etapa rel-etapa--' + e.estado + '">' + esc(e.rotulo) + '</div>';
        }).join('');
        pintarTrilha(p);
        var msg = porId('rel-andamento-msg');
        msg.textContent = p.mensagem_andamento || (p.status === 'falhou' ? (p.erro || 'O relatório não pôde ser concluído.') :
            (p.pronto ? 'Pronto. ' + (p.paginas ? p.paginas + ' páginas.' : '') : 'Leva alguns minutos. Você pode sair desta tela e acompanhar pelo Histórico ou por Meus Arquivos.'));
        mostrar(formDados, !!p.aguardando_dados);
        if (p.pronto && p.cobertura_parcial) msg.textContent = 'Entrega parcial: confira os blocos ausentes no PDF. ' + (p.compensacao_cobertura > 0 ? 'Compensação em saldo: ' + dinheiro(p.compensacao_cobertura) + '.' : 'Compensação sujeita à conciliação dos custos pagos.');
        if (p.arquivo_expirado) {
            st.textContent = 'PDF expirado';
            st.style.backgroundColor = '#b45309';
            msg.textContent = 'O prazo de guarda do PDF terminou. O arquivo consolidado foi excluído; o histórico do pedido e os registros financeiros permanecem disponíveis.';
        } else if (p.pronto && p.retencao_expira_em) {
            msg.textContent += ' Baixe sua cópia até ' + new Date(p.retencao_expira_em).toLocaleDateString('pt-BR') + '.';
        }
        if (p.aguardando_dados) porId('rel-dados-msg').textContent = p.erro || 'Informe a data de nascimento para continuar.';
        porId('rel-andamento-acoes').innerHTML = p.download_url
            ? '<a class="rel-btn rel-btn--primario" href="' + esc(p.download_url) + '" target="_blank" rel="noopener">Baixar PDF</a>' : '';
        (p.certidoes_posteriores || []).forEach(function (c) {
            porId('rel-andamento-acoes').innerHTML += '<a class="rel-btn rel-btn--secundario" href="' + esc(c.url) + '" data-link>Certidão TJMS ' + esc(c.modelo) + ' · ' + esc(c.estado) + '</a>';
        });
        if ((p.certidoes_posteriores || []).length) msg.textContent += ' Certidões TJMS: acompanhe e baixe os documentos no lote vinculado, sem nova cobrança. O PDF do relatório retrata o momento da montagem; SAJ não cobre eproc.';
        if (p.matricula_url) porId('rel-andamento-acoes').innerHTML += '<a class="rel-btn rel-btn--secundario" href="' + esc(p.matricula_url) + '" target="_blank" rel="noopener">Baixar matrícula do cartório</a>';
        if (p.socios_url) porId('rel-andamento-acoes').innerHTML += '<button type="button" class="rel-btn rel-btn--secundario" data-rel-socios="' + esc(p.socios_url) + '">Aprofundar sócios</button>';
        if (p.socio_anexo_origem_id) porId('rel-andamento-acoes').innerHTML += '<a class="rel-btn rel-btn--secundario" href="/app/relatorios?pedido=' + Number(p.socio_anexo_origem_id) + '" data-link>Ver relatório da empresa</a>';
    }

    // Trilha do passo 4 (docs/produtos/relatorios/trilha-processamento.md). Sem `trilha` no payload
    // — histórico, resposta da compra, cache antigo — as quatro barras continuam valendo; a trilha
    // já pintada do MESMO pedido fica, porque a leitura seguinte a traz de novo.
    function pintarTrilha(p) {
        var raizTrilha = porId('rel-trilha');
        if (trilhaUi && trilhaUi.pedidoId !== p.id) { trilhaUi.destruir(); trilhaUi = null; }
        if (p.trilha && window.RelatorioTrilha) {
            mostrar(raizTrilha, true);
            if (!trilhaUi) { trilhaUi = window.RelatorioTrilha.criar(raizTrilha); trilhaUi.pedidoId = p.id; }
            trilhaUi.pintar(p.trilha, p);
        }
        mostrar(raizTrilha, !!trilhaUi);
        mostrar(porId('rel-etapas'), !trilhaUi);
    }

    // Uma leitura já com a trilha, sem esperar os 4 s do polling — e a única que um pedido pronto
    // recebe, porque pedido fechado não entra na rodada.
    function carregarTrilha(id) {
        http('GET', '/app/relatorios/' + id + '?trilha=1').then(function (r) {
            if (encerrado || !pedidoAtual || pedidoAtual.id !== r.pedido.id) return;
            atualizarHistorico(r.pedido);
            pintarPedido(r.pedido);
        }).catch(function () { /* Fica nas barras; o polling tenta de novo se o pedido estiver aberto. */ });
    }

    function atualizarHistorico(p) {
        pedidos[p.id] = p;
        var tabela = porId('rel-historico');
        var linha = tabela.querySelector('[data-pedido="' + p.id + '"]');
        if (!linha) {
            linha = document.createElement('tr');
            linha.dataset.pedido = p.id;
            tabela.querySelector('tbody').prepend(linha);
        }
        var resultado = p.cobertura_parcial ? '<span class="rel-badge" style="background-color:#b45309">Entrega parcial</span>' : p.semaforo || (p.tipo === 'bens' && p.pronto)
            ? '<span class="rel-badge" style="background-color:' + esc(p.tipo === 'bens' ? '#1e4679' : p.semaforo_hex) + '">' + esc(p.semaforo_rotulo) + '</span>' : '—';
        var acao = '<button type="button" class="rel-btn rel-btn--secundario" data-acompanhar="' + p.id + '">' + (p.aberto ? 'Acompanhar' : 'Ver pedido') + '</button>' + (p.download_url
            ? '<a class="rel-btn rel-btn--secundario" href="' + esc(p.download_url) + '" target="_blank" rel="noopener">Baixar PDF</a>'
            : '');
        var html = '<td class="rel-tabela__alvo"><div><strong>' + esc(p.nome || p.documento) + '</strong><br><span class="rel-ajuda">' + esc(p.documento) + ' · ' + esc(p.tipo_rotulo) + (p.ufs.length ? ' · ' + esc(p.ufs.join(', ')) : '') + '</span></div></td>'
            + '<td data-rotulo="Pedido em">' + esc(p.pedido_em) + '</td>'
            + '<td data-rotulo="Situação">' + esc(p.arquivo_expirado ? 'PDF expirado' : p.rotulo) + (p.estornado ? ' · valor devolvido' : '') + '</td>'
            + '<td data-rotulo="Resultado">' + resultado + '</td>'
            + '<td data-rotulo="Valor">' + esc(p.preco_label) + '</td><td data-rotulo=""><div class="rel-historico-acoes">' + acao + '</div></td>';
        if (linha.dataset.conteudo !== html) { linha.innerHTML = html; linha.dataset.conteudo = html; }
        mostrar(tabela, true);
        mostrar(porId('rel-historico-vazio'), false);
        atualizarContagem();
    }

    function atualizarContagem() {
        var total = Object.values(pedidos).filter(function (p) { return p.aberto; }).length;
        porId('rel-historico-titulo').textContent = 'Seus relatórios' + (total ? ' · ' + total + ' em andamento' : '');
    }

    function acompanhar(p) {
        if (pedidoAtual && pedidoAtual.id !== p.id) formDados.reset();
        atualizarHistorico(p);
        pintarPedido(p);
        irParaPasso(p.pronto ? 5 : 4);
        if (!p.trilha) carregarTrilha(p.id);
        agendar();
    }

    // Uma rodada acompanha todos os pedidos abertos; só o selecionado altera o painel.
    function agendar() {
        clearTimeout(timerStatus);
        if (encerrado || !Object.values(pedidos).some(function (p) { return p.aberto; })) return;
        timerStatus = setTimeout(function () {
            if (encerrado || !document.body.contains(raiz)) return;
            var abertos = Object.values(pedidos).filter(function (p) { return p.aberto; });
            Promise.all(abertos.map(function (p) {
                var comTrilha = pedidoAtual && pedidoAtual.id === p.id && passoAtual >= 4;
                return http('GET', '/app/relatorios/' + p.id + (comTrilha ? '?trilha=1' : '')).then(function (r) {
                    if (encerrado) return;
                    atualizarHistorico(r.pedido);
                    if (pedidoAtual && pedidoAtual.id === r.pedido.id && passoAtual >= 4) pintarPedido(r.pedido);
                }).catch(function () { /* Mantém o pedido e tenta novamente na próxima rodada. */ });
            })).then(agendar);
        }, 4000);
    }

    porId('rel-gerar-outro').addEventListener('click', function () {
        pedidoAtual = null;
        form.reset(); formDados.reset(); documentoOrcado = null; ultimoOrcamento = null; tipoAtual = null;
        nomeAutomatico = null; origemAlvo = null; relatorioEscolhido = false;
        mostrar(selecionado, false); atualizarEntradaExterna(); fecharSugestoes();
        trocarRelatorio();
        irParaPasso(1);
    });

    formDados.addEventListener('submit', function (ev) {
        ev.preventDefault();
        if (!pedidoAtual) return;
        http('POST', '/app/relatorios/' + pedidoAtual.id + '/dados', { nascimento: porId('rel-nascimento').value })
            .then(function (r) { acompanhar(r.pedido); })
            .catch(function (e) { porId('rel-dados-msg').textContent = e.message; });
    });

    porId('rel-historico').addEventListener('click', function (ev) {
        var botao = ev.target.closest('[data-acompanhar]');
        if (!botao) return;
        var p = pedidos[botao.dataset.acompanhar];
        if (p) acompanhar(p);
    });

    function camposDoFormulario(formulario) {
        if (!formulario) return {};
        var campos = {};
        formulario.querySelectorAll('input[id], select[id], textarea[id]').forEach(function (el) {
            if (el.type !== 'file') campos[el.id] = { valor: el.value, marcado: el.checked };
        });
        return campos;
    }
    function aplicarCampos(formulario, campos) {
        if (!formulario || !campos) return;
        formulario.querySelectorAll('input[id], select[id], textarea[id]').forEach(function (el) {
            var campo = campos[el.id];
            if (!campo || el.type === 'file') return;
            if (el.tagName === 'SELECT' && !Array.from(el.options).some(function (o) { return o.value === campo.valor; })) return;
            el.value = campo.valor;
            if (typeof campo.marcado === 'boolean') el.checked = campo.marcado;
        });
    }
    function salvarEstado() {
        if (restaurando || encerrado || !raiz.isConnected || location.pathname !== '/app/relatorios') return;
        var atual = history.state || {};
        var entradaAtual = atual.__oficialdataSpa?.key || null;
        if (entradaRelatorios && entradaRelatorios !== entradaAtual) return;
        entradaRelatorios = entradaAtual;
        var imovel = porId('rel-imovel-form');
        var estado = {
            versao: 1, escopo: raiz.dataset.estadoEscopo, entrada: entradaAtual,
            url: location.pathname + location.search, modo: modoRelatorio, passo: passoAtual,
            escolhido: relatorioEscolhido, campos: camposDoFormulario(form),
            ufs: ufsMarcadas(),
            documentoOrcado: documentoOrcado, orcamento: ultimoOrcamento,
            ufSugestaoBens: ufSugestaoBens, nomeAutomatico: nomeAutomatico, origemAlvo: origemAlvo,
            pedidoId: pedidoAtual?.id || null,
            dadosPedido: camposDoFormulario(formDados),
            busca: { novoDocumento: documentoNovo, novoAberto: !novoDocumento.hidden, descobertaAberta: !painelDescoberta.hidden,
                chave: chaveDescoberta, payload: payloadDescoberta, candidatos: candidatosExternos, mensagem: statusDescoberta.textContent },
            imovel: imovel?._relatorioImovel?.capturar() || null,
        };
        // Apresentação da entrada do navegador; orçamento e cobrança continuam validados no servidor.
        try { history.replaceState(Object.assign({}, atual, { oficialdataRelatorios: estado }), '', location.href); }
        catch (_) { /* Navegação continua se o navegador recusar armazenar o rascunho. */ }
    }
    function lerEstado() {
        var estado = (history.state || {}).oficialdataRelatorios;
        if (!estado || estado.versao !== 1 || estado.escopo !== raiz.dataset.estadoEscopo
            || estado.entrada !== entradaRelatorios || estado.url !== location.pathname + location.search) return null;
        return estado;
    }
    function restaurarEstado() {
        var estado = lerEstado();
        if (!estado) return false;
        if (estado.modo === 'pedido' && estado.pedidoId) {
            aplicarCampos(formDados, estado.dadosPedido);
            if (pedidos[estado.pedidoId]) acompanhar(pedidos[estado.pedidoId]);
            else http('GET', '/app/relatorios/' + Number(estado.pedidoId)).then(function (r) { acompanhar(r.pedido); }).catch(function (e) { if (!encerrado) setErro(e.message); });
            return true;
        }
        var tipoSalvo = estado.campos?.['rel-tipo']?.valor;
        if (tipoSalvo && !Array.from(relTipo.options).some(function (o) { return o.value === tipoSalvo; })) return false;
        restaurando = true;
        aplicarCampos(form, estado.campos);
        porId('rel-ampliar-empresas').open = Number(extrasBens.value) > 0;
        doc.readOnly = false; identificar.disabled = false; guardarNovo.disabled = false;
        pagar.textContent = 'Pagar e gerar relatório';
        raiz.querySelectorAll('#rel-ufs input').forEach(function (el) { el.checked = (estado.ufs || []).includes(el.value); });
        relatorioEscolhido = !!estado.escolhido;
        ufSugestaoBens = estado.ufSugestaoBens || null;
        nomeAutomatico = estado.nomeAutomatico || null;
        origemAlvo = estado.origemAlvo || null;
        trocarRelatorio();
        if (estado.orcamento && estado.documentoOrcado === digitos(doc.value)) {
            aplicarOrcamento(estado.orcamento, false);
            documentoOrcado = estado.documentoOrcado;
            pagar.disabled = false;
        }
        if (origemAlvo && nome.value) {
            selecionado.innerHTML = '<strong>' + esc(nome.value) + '</strong><br>' + esc(doc.value) + ' · ' + esc(origemAlvo);
            mostrar(selecionado, true);
        }
        var imovel = porId('rel-imovel-form');
        if (estado.modo === 'imovel' && imovel?._relatorioImovel) {
            imovel._relatorioImovel.restaurar(estado.imovel);
            modoRelatorio = 'imovel';
        } else {
            var passo = relatorioEscolhido ? Math.min(3, Math.max(1, Number(estado.passo) || 1)) : 1;
            if (passo === 3 && !documentoOrcado) passo = 2;
            irParaPasso(passo, false);
            var busca = estado.busca || {};
            chaveDescoberta = busca.chave || null; payloadDescoberta = busca.payload || null;
            candidatosExternos = busca.candidatos || [];
            if (busca.descobertaAberta) {
                mostrar(sugestoes, true); mostrar(painelDescoberta, true); mostrar(acoesBusca, false); conteudoSugestoes.innerHTML = '';
                tipoDescoberta.disabled = false; finalidadeDescoberta.readOnly = false;
                pintarDescoberta(); pintarCandidatos(); statusDescoberta.textContent = busca.mensagem || '';
            } else if (busca.novoAberto && busca.novoDocumento === digitos(doc.value)) {
                documentoNovo = busca.novoDocumento;
                mostrar(sugestoes, true); mostrar(novoDocumento, true); mostrar(acoesBusca, false); conteudoSugestoes.innerHTML = '';
                var pf = documentoNovo.length === 11;
                mostrar(nomeNovo.parentElement, pf); mostrar(guardarNovo, pf); mostrar(porId('rel-novo-finalidade-campo'), pf);
                porId('rel-novo-titulo').textContent = 'Adicionar ' + doc.value + ' ao acervo';
            }
        }
        atualizarNavegacao();
        if (modoRelatorio === 'imovel') raiz.querySelectorAll('[data-rel-inicial]').forEach(function (el) { mostrar(el, false); });
        restaurando = false;
        salvarEstado();
        return true;
    }
    raiz.addEventListener('input', salvarEstado);
    raiz.addEventListener('change', salvarEstado);
    raiz.addEventListener('relatorios:estado', salvarEstado);
    raiz.addEventListener('click', function () { queueMicrotask(salvarEstado); });
    raiz.addEventListener('relatorios:imovel', function (ev) {
        modoRelatorio = ev.detail.aberto ? 'imovel' : 'novo';
        mostrar(raiz.querySelector('.rel-navegacao'), !ev.detail.aberto);
        if (!ev.detail.aberto) irParaPasso(1);
        salvarEstado();
    });
    window.addEventListener('pagehide', salvarEstado);
    atualizarContagem();
    agendar();
    var timerCobertura = null, buscandoCobertura = false;
    function atualizarCobertura() {
        if (encerrado || !document.body.contains(raiz) || document.hidden || buscandoCobertura) return;
        buscandoCobertura = true;
        var tipoPedido = relTipo.value;
        var versaoOrcamento = orcamentoSeq;
        fetch('/app/relatorios/cobertura?tipo=' + encodeURIComponent(tipoPedido), {
            cache: 'no-store', credentials: 'same-origin', signal: transporte.signal,
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) { if (!r.ok) throw new Error(); return r.json(); }).then(function (r) {
            if (encerrado || !document.body.contains(raiz) || tipoPedido !== relTipo.value || versaoOrcamento !== orcamentoSeq || !r.cobertura) return;
            var mudou = JSON.stringify(cobertura) !== JSON.stringify(r.cobertura)
                || (bensAtivo() && JSON.stringify(precosBens) !== JSON.stringify(r.precos_bens));
            cobertura = r.cobertura;
            observacoesCobertura = r.observacoes || {};
            if (r.precos_bens) precosBens = r.precos_bens;
            if (tipoAtual) { pintarCobertura(tipoAtual); atualizarMapa(); }
            if (mudou && documentoOrcado && passoAtual <= 3) orcar(false);
        }).catch(function () { /* Mantém a última leitura; orçamento e contratação revalidam no servidor. */ })
        .finally(function () { buscandoCobertura = false; });
    }
    function aoRetomarCobertura() { atualizarCobertura(); }
    timerCobertura = setInterval(atualizarCobertura, 30000);
    document.addEventListener('visibilitychange', aoRetomarCobertura);
    window.addEventListener('focus', aoRetomarCobertura);
    atualizarCobertura();
    var pedidoSelecionado = @json($pedidoSelecionado ?? null);
    if (pedidoSelecionado) {
        var estadoPedido = lerEstado();
        if (estadoPedido?.pedidoId === pedidoSelecionado.id) aplicarCampos(formDados, estadoPedido.dadosPedido);
        acompanhar(pedidoSelecionado);
    }
    else if (!restaurarEstado()) {
        irParaPasso(1, false);
        var atalhosRelatorio = { essencial: 'rel-novo', completo: 'rel-novo-completo', bens: 'rel-novo-bens', inquilino: 'rel-novo-inquilino', imovel: 'rel-novo-imovel' };
        var botaoInicial = porId(atalhosRelatorio[raiz.dataset.tipoInicial] || '');
        if (botaoInicial && !botaoInicial.disabled) botaoInicial.click();
    }
    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.relatorios = function () {
        encerrado = true; transporte.abort();
        if (trilhaUi) { trilhaUi.destruir(); trilhaUi = null; }
        clearTimeout(timerStatus); clearTimeout(timerOrcamento); clearTimeout(buscaTimer); clearInterval(timerCobertura);
        document.removeEventListener('visibilitychange', aoRetomarCobertura); window.removeEventListener('focus', aoRetomarCobertura);
        window.removeEventListener('pagehide', salvarEstado);
        buscaSeq++; orcamentoSeq++;
        var imovel = porId('rel-imovel-form');
        imovel?._relatorioImovel?.encerrar();
    };
})();
</script>
@endif
