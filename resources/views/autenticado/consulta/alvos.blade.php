{{-- Consulta pelo alvo · etapa 1 "Quem você vai consultar?" (piloto, só admin — ConsultaPorAlvo).
     A tela só MONTA a relação: quem cria alvo, casa lista colada e cobra continua sendo o
     ConsultaController de sempre, e o que sai daqui é só `/app/consultas?alvo=cliente:1,…`.
     Cadastro sem custo. A busca por nome confirma o preço no modal. — a prévia do CNPJ é a ficha pública gratuita.
     CSS/JS próprios (consulta-alvos.*) porque classe Tailwind inédita exigiria rebuild.
     docs/produtos/consulta-cnpj/fluxo-por-alvo.md --}}
<link rel="stylesheet" href="{{ asset('css/consulta-alvos.css') }}?v={{ filemtime(public_path('css/consulta-alvos.css')) }}">
<link rel="stylesheet" href="{{ asset('css/consulta-especifica.css') }}?v={{ filemtime(public_path('css/consulta-especifica.css')) }}">
<div id="consulta-alvos" class="ca ca-categorias" data-limite-relacao="{{ $limiteRelacao }}"
     data-rascunho-chave="consulta-alvos:{{ auth()->id() }}:{{ app()->bound(\App\Support\AccountContext::class) ? app(\App\Support\AccountContext::class)->actor()->id : auth()->id() }}"
     data-url-atalhos="{{ route('app.consulta.alvos.atalhos') }}"
     data-url-ja-consultados="{{ route('app.consulta.alvos.ja-consultados') }}"
     data-url-matriculas="{{ route('app.consulta.alvos.matriculas') }}"
     data-url-cotar="{{ route('app.consulta.alvos.cotar') }}"
     data-url-executar="{{ route('app.consulta.alvos.executar') }}"
     data-url-previa="{{ route('app.consulta.alvos.previa') }}"
     data-url-resolver="{{ route('app.consulta.nova.alvo.resolver') }}"
     data-url-resolver-lote="{{ route('app.consulta.nova.alvo.resolver-lote') }}"
     data-url-carteira="{{ route('app.consulta.alvos.carteira') }}"
     data-url-filiais-contagem="{{ route('app.consulta.filiais.contagem') }}"
     data-carteira-lote="{{ \App\Actions\Consultas\GuardarCnpjsNaCarteira::MAX_POR_CHAMADA }}"
     data-url-descobrir-nome="{{ route('app.consulta.alvos.descobrir-nome') }}"
     data-url-guardar-cpf="{{ route('app.consulta.alvos.guardar-cpf') }}"
     data-busca-nome='@json($buscaNome ?? [])'
     data-url-prefill="{{ route('app.consulta.nova.alvo.prefill') }}"
     data-url-descobrir-cpf="{{ route('app.consulta.nova.alvo.descobrir-cpf') }}"
     data-vinculos='@json(\App\Support\VinculoParticipante::opcoes())'
     data-vinculo-padrao="{{ \App\Support\VinculoParticipante::padrao() }}"
     data-finalidade-min="{{ (int) config('advocacia.sensivel.finalidade_min', 10) }}"
     data-grupos='@json($grupos)'
     data-empresa-propria="{{ $empresaPropriaRef ?? '' }}"
     data-documento-inicial="{{ $documentoInicial ?? '' }}"
     data-filiais-inicial="{{ $filiaisInicial ?? '' }}"
     data-matricula-inicial="{{ $matriculaInicial ?? '' }}"
     data-entrada-inicial="{{ $entradaInicial ?? '' }}"
     data-placa-inicial="{{ $placaInicial ?? '' }}"
     data-busca-inicial="{{ $buscaInicial ?? '' }}"
     data-repasse="{{ $repasse ?? '' }}">
    <header class="ca-head">
        <div>
            {{-- Trilha + Suas consultas: mesma peça da etapa de fontes. --}}
            @include('autenticado.consulta.partials._topo-consulta-alvo', ['etapaAtual' => 1])
        </div>
    </header>

    <section class="ca-console" aria-label="Adicionar alvo">
        <div class="ca-busca-intro"><p class="ca-sobretitulo">Seleção de alvos</p><h1>Quem você vai consultar?</h1><p>Adicione pessoas e empresas ou escolha na sua carteira.</p>
            @if($kycLiberado ?? false)
                <p><a href="{{ route('app.relatorios.historico', ['estudio' => 1]) }}#checagem" class="ca-link">Checagem de empresa: cole uma lista de CNPJ</a></p>
            @endif
        </div>
        <div class="ca-entradas">
            <div class="ca-entradas-cabecalho">
                <p class="ca-rotulo">Outras formas de consultar</p>
                <span class="ca-entradas-deslize">Deslize para ver mais <span aria-hidden="true">→</span></span>
            </div>
            <div class="ca-entradas-opcoes" role="group" aria-label="Tipo de busca">
                <button type="button" class="ca-btn" data-entrada="pessoa" aria-pressed="true">Pessoa ou empresa</button>
                <button type="button" class="ca-btn" data-entrada="imovel" aria-pressed="false">Imóvel · matrícula</button>
                {{-- Telefone e placa aparecem para TODOS, mas só a conta habilitada usa
                     (`entradasBloqueadas`, do FonteSensivel): o chip trancado explica o
                     caminho em vez de sumir. --}}
                @foreach(['nome' => 'CPF pelo nome', 'telefone' => 'Telefone ou celular', 'placa' => 'Veículo · placa'] as $entradaChave => $entradaRotulo)
                    @php($entradaTrancada = in_array($entradaChave, $entradasBloqueadas ?? [], true))
                    <button type="button" class="ca-btn" data-entrada="{{ $entradaChave }}" aria-pressed="false"
                            @if($entradaTrancada) data-bloqueada="1" aria-disabled="true" aria-describedby="ca-entrada-bloqueio" @endif>
                        @if($entradaTrancada)
                            <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path stroke-linecap="round" d="M8 11V8a4 4 0 118 0v3"/></svg>
                        @endif
                        {{ $entradaRotulo }}
                    </button>
                @endforeach
            </div>
            <p class="ca-aviso ca-entrada-bloqueio" id="ca-entrada-bloqueio" role="status" hidden></p>

        </div>


        {{-- Abas logo abaixo do título: trocam o painel de baixo, então ficam ACIMA dele. --}}
        <div class="ca-modos" role="tablist" aria-label="Como adicionar">
            <button type="button" class="ca-modo" role="tab" aria-selected="true" aria-controls="ca-painel-digitar" data-modo="digitar">
                <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M4 12h10M4 17h7"/></svg>Buscar ou adicionar
            </button>
            <button type="button" class="ca-modo" role="tab" aria-selected="false" aria-controls="ca-painel-colar" data-modo="colar" tabindex="-1">
                <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5h6m-6 0a2 2 0 002 2h2a2 2 0 002-2m-6 0a2 2 0 012-2h2a2 2 0 012 2m-9 1h-1a1 1 0 00-1 1v12a1 1 0 001 1h12a1 1 0 001-1V7a1 1 0 00-1-1h-1"/></svg>Colar lista
            </button>
        </div>

        <div class="ca-painel" id="ca-painel-digitar" role="tabpanel" data-painel="digitar">
            <div id="ca-busca-principal">
                <div id="ca-pessoa-busca">
            <div class="ca-campo">
                <label for="ca-campo">CNPJ, CPF ou nome completo</label>
                <div class="ca-campo-linha">
                    <svg width="24" height="24" class="ca-busca-icone" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><circle cx="10.5" cy="10.5" r="6.5"/><path stroke-linecap="round" d="m16 16 4 4"/></svg>
                    <input id="ca-campo" autocomplete="off" spellcheck="false" placeholder="Digite CPF, CNPJ ou nome" inputmode="text" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="ca-sug">
                    <span class="ca-kbd" aria-hidden="true">Enter</span>
                </div>
            </div>
            {{-- Some ao digitar: quem já começou não precisa mais da dica. docs/produtos/consulta-cnpj/filiais.md --}}
            <p class="ca-sub ca-dica-filiais" id="ca-dica-filiais">Para ver a matriz e as filiais de uma empresa, digite só os 8 primeiros números do CNPJ.</p>
            <div class="ca-sr" id="ca-tipos" aria-live="polite"></div>
            <div id="ca-ja" aria-live="polite"></div>
            <div id="ca-previa" aria-live="polite"></div>
            <div class="ca-previa" id="ca-atalho-nome" hidden>
                <div class="ca-previa-rod">
                    <span class="ca-sub">Busque CPF e data de nascimento pelo nome completo. Confira os homônimos antes de continuar. Preço e motivo da consulta no modal desta tela.</span>
                    <button type="button" class="ca-btn-pri" id="ca-buscar-cpf-nome">Buscar CPF pelo nome</button>
                </div>
            </div>
                </div>
            <div id="ca-entrada-dados" hidden>
                <div class="ca-campo">
                    <label for="ca-entrada-valor" id="ca-entrada-label"></label>
                    <div class="ca-campo-linha"><input id="ca-entrada-valor" autocomplete="off" aria-describedby="ca-entrada-ajuda"></div>
                </div>
                <p class="ca-sub" id="ca-entrada-ajuda"></p>
                <p class="ca-sub" id="ca-entrada-associacao">Digite e siga direto: sem ninguém selecionado, a consulta fica associada à sua própria empresa. Para associá-la a outra pessoa ou empresa, selecione abaixo. Isso não confirma quem é o proprietário ou titular.</p>
                <p class="ca-aviso" id="ca-entrada-erro" role="alert" hidden></p>
            </div>
            </div>
            <details id="ca-associacao-busca" class="ca-associacao-busca" hidden>
                <summary>Associar a uma pessoa ou empresa</summary>
                <p class="ca-sub">Busque ou cadastre abaixo, ou selecione alguém da carteira.</p>
            </details>
        </div>

        <div class="ca-painel" id="ca-painel-colar" role="tabpanel" data-painel="colar" hidden>
            <label for="ca-lista" class="ca-rotulo">Um documento por linha. Pode vir com ponto, traço, barra e nome do lado.</label>
            <textarea id="ca-lista" spellcheck="false" placeholder="12.345.678/0001-90&#10;98.765.432/0001-10  Agro Vale&#10;123.456.789-09"></textarea>
            <div class="ca-contagem" id="ca-contagem" aria-live="polite"></div>
        </div>

        <div class="ca-busca-apoio">
            <p class="ca-limite" id="ca-limite" title="Máximo de {{ $limiteRelacao }} alvos por consulta">0 de {{ $limiteRelacao }} selecionados</p>
        </div>


    </section>

    <div class="ca-layout">
        <div class="ca-col">
            <section class="ca-carteira" aria-label="Carteira">
                <h2 class="ca-carteira-titulo">Sua carteira</h2>
                <div class="ca-cart-bar">
                    <div class="ca-seg" id="ca-seg" role="group" aria-label="Parte da carteira">
                        <button type="button" aria-pressed="false" data-seg="atencao" title="Certidão vencendo em 15 dias, certidão positiva ou cliente nunca consultado">Pedem atenção<span class="ca-seg-c" data-seg-c="atencao"></span></button>
                        <button type="button" aria-pressed="true" data-seg="clientes">Clientes<span class="ca-seg-c" data-seg-c="clientes"></span></button>
                        <button type="button" aria-pressed="false" data-seg="participantes">Participantes<span class="ca-seg-c" data-seg-c="participantes"></span></button>
                        <button type="button" aria-pressed="false" data-seg="grupos">Grupos<span class="ca-seg-c" data-seg-c="grupos"></span></button>
                    </div>
                    <input id="ca-filtro" class="ca-filtro" type="search" placeholder="Filtrar por nome, documento ou cidade" aria-label="Filtrar carteira">
                </div>
                <div class="ca-atencao-filtros" id="ca-atencao-filtros" hidden aria-label="Motivo da atenção">
                    <button type="button" data-atencao="todos" aria-pressed="true">Todos</button>
                    <button type="button" data-atencao="apontamento" aria-pressed="false">Com apontamentos</button>
                    <button type="button" data-atencao="vencendo" aria-pressed="false">Vencendo</button>
                    <button type="button" data-atencao="nunca" aria-pressed="false">Nunca consultados</button>
                </div>
                <div class="ca-tabela-wrap">
                    <table class="ca-tabela">
                        <thead><tr><th class="ca-col-cx"><span class="ca-sr">Na relação</span></th><th>Nome</th><th class="ca-col-doc">Documento</th><th>Situação</th></tr></thead>
                        <tbody id="ca-tbody"><tr><td colspan="4" class="ca-vazio">Carregando a carteira…</td></tr></tbody>
                    </table>
                </div>
                <div class="ca-cart-rod"><span class="ca-sub" id="ca-cart-info" aria-live="polite"></span></div>
            </section>
        </div>

        <aside class="ca-relacao" id="ca-relacao" aria-label="Selecionados">
            <div class="ca-rel-head">
                <div class="ca-rel-t"><h2>Selecionados <span id="ca-rel-total">· 0</span></h2><button type="button" class="ca-link" id="ca-limpar" hidden>Limpar</button></div>
                <p class="ca-sub" id="ca-rel-sub" aria-live="polite">Nenhum alvo ainda</p>
            </div>
            <div class="ca-picote" aria-hidden="true"></div>
            <ol class="ca-rel-lista" id="ca-rel-lista"></ol>
            <div class="ca-rel-vazio" id="ca-rel-vazio">
                <p class="ca-sub">Busque um CPF/CNPJ ou marque alguém da carteira para começar.</p>
            </div>
            <div class="ca-rel-resumo" id="ca-rel-resumo" hidden>
                <p class="ca-sub" id="ca-resumo-tipos"></p>
            </div>
            <div class="ca-desfazer" id="ca-desfazer" hidden role="status">
                <span>Seleção removida.</span> <button type="button" class="ca-link" id="ca-desfazer-btn">Desfazer</button>
            </div>
            <div class="ca-rel-rodape">
                <p class="ca-aviso" id="ca-aviso-limite" role="alert" hidden></p>
                <button type="button" class="ca-btn-pri ca-btn-grande" id="ca-continuar" disabled>Escolher fontes</button>
                <span class="ca-sub ca-centro">Cadastro sem custo. A busca por nome confirma o preço no modal.</span>
            </div>
        </aside>
    </div>

    <div class="ca-barra-mob" id="ca-barra-mob" hidden>
        <button type="button" class="ca-mob-info" id="ca-mob-ver" aria-controls="ca-relacao" aria-expanded="false">
            <b id="ca-mob-qtd">Nenhum alvo</b>
            <span id="ca-mob-det">Adicione pelo campo ou pela carteira</span>
            <span class="ca-mob-ver-lista">Ver selecionados</span>
        </button>
        <button type="button" class="ca-mob-btn" id="ca-mob-continuar" disabled>Escolher fontes</button>
    </div>
    @include('autenticado.consulta.partials._modal-especifica')
    {{-- Matriz e filiais pelo radical do CNPJ. consulta-filiais.js. docs/produtos/consulta-cnpj/filiais.md --}}
    <dialog id="ca-filiais-modal" class="ca-nome-modal" aria-labelledby="ca-fil-titulo"
            data-url="{{ route('app.consulta.filiais') }}" data-url-guardar="{{ route('app.consulta.filiais.guardar') }}"
            data-lote="{{ \App\Actions\Consultas\GuardarFiliais::MAX_POR_CHAMADA }}">
        <div class="ca-nome-head"><h2 id="ca-fil-titulo">Matriz e filiais</h2><button type="button" class="ca-btn ca-modal-fechar" data-fil-fechar aria-label="Fechar matriz e filiais"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button></div>
        <div class="ca-nome-corpo">
            <p class="ca-fil-resumo" id="ca-fil-resumo"></p>
            <p class="ca-aviso" id="ca-fil-aviso" hidden>A Receita não confirmou todos os estabelecimentos agora. Pode haver filial fora da lista.</p>
            <div class="ca-fil-marcar" role="group" aria-label="Marcar">
                <span class="ca-sub">Marcar:</span>
                <button type="button" class="ca-btn" data-fil-marcar="todas">Todas</button>
                <button type="button" class="ca-btn" data-fil-marcar="ativas">Só ativas</button>
                <button type="button" class="ca-btn" data-fil-marcar="matriz">Só a matriz</button>
            </div>
            <ul class="ca-fil-lista" id="ca-fil-lista"></ul>
            <button type="button" class="ca-btn" id="ca-fil-mais" hidden>Carregar mais</button>
            <p class="ca-sub ca-fil-status" id="ca-fil-status" role="status" aria-live="polite"></p>
        </div>
        <div class="ca-fil-rodape">
            <p class="ca-sub">Ver a lista não custa nada. Cada CNPJ marcado é consultado e cobrado como um CNPJ.</p>
            <p class="ca-aviso" id="ca-fil-limite" role="alert" hidden></p>
            <button type="button" class="ca-btn-pri" id="ca-fil-adicionar" disabled>Marque quem consultar</button>
        </div>
    </dialog>
    <dialog id="ca-imovel-modal" class="ca-nome-modal" aria-labelledby="ca-imovel-titulo" aria-describedby="ca-imovel-ajuda">
        <div class="ca-nome-head"><h2 id="ca-imovel-titulo">Qual documento você quer cotar?</h2><button type="button" class="ca-btn ca-modal-fechar" data-imovel-fechar aria-label="Fechar escolha de documento" autofocus><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button></div>
        <div class="ca-nome-corpo">
            <p class="ca-sub" id="ca-imovel-numero"></p>
            <p class="ca-sub" id="ca-imovel-ajuda">Escolha o serviço. O preço será apresentado após informar o estado, município e cartório, antes de confirmar a consulta.</p>
            <button type="button" class="ca-btn ca-imovel-opcao" data-imovel-fonte="registradores_matricula"><strong>Cotar visualização</strong><span class="ca-sub">Consultar a imagem da matrícula do imóvel.</span></button>
            <button type="button" class="ca-btn ca-imovel-opcao" data-imovel-fonte="registradores_certidao"><strong>Cotar inteiro teor</strong><span class="ca-sub">Solicitar a certidão de inteiro teor da matrícula.</span></button>
        </div>
    </dialog>
    <dialog id="ca-nome-modal" class="ca-nome-modal" aria-labelledby="ca-nome-titulo">
        <div class="ca-nome-head"><h2 id="ca-nome-titulo">Encontrar CPF e dados</h2><button type="button" class="ca-btn ca-modal-fechar" data-nome-fechar aria-label="Fechar busca"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button></div>
        <form id="ca-nome-form" class="ca-nome-corpo">
            <p class="ca-sub">Busque pelo nome e confira a pessoa encontrada antes de salvar como cliente. Você continua nesta tela.</p>
            <label class="ca-f">Nome completo<input name="nome" autocomplete="off" required maxlength="120"></label>
            <label class="ca-f">Motivo da consulta<textarea name="finalidade" required minlength="{{ (int) config('advocacia.sensivel.finalidade_min', 10) }}" maxlength="2000" placeholder="Escreva ou use um atalho abaixo"></textarea></label>
            <p class="ca-sub">Base privada de descoberta, sem fé pública. Nomes iguais podem corresponder a pessoas diferentes.</p>
            <div class="ca-nome-acoes"><button type="submit" class="ca-btn-pri" id="ca-nome-buscar">Buscar CPF e dados</button><span class="ca-sub" id="ca-nome-preco"></span></div>
        </form>
        <div class="ca-nome-corpo" id="ca-nome-resposta" hidden>
            <p class="ca-sub" id="ca-nome-resumo"></p>
            <fieldset class="ca-nome-candidatos" id="ca-nome-candidatos"><legend>Confira o CPF e o nascimento e escolha a pessoa</legend></fieldset>
            <div class="ca-nome-acoes"><button type="button" class="ca-btn-pri" id="ca-nome-guardar" disabled>Salvar como cliente e adicionar</button></div>
        </div>
        <p class="ca-nome-status ca-sub" id="ca-nome-status" role="status" aria-live="polite"></p>
    </dialog>
</div>
<script src="{{ asset('js/consulta-barra.js') }}?v={{ filemtime(public_path('js/consulta-barra.js')) }}" data-spa-init="initConsultaBarra"></script>
<script src="{{ asset('js/pix-primeira-consulta.js') }}?v={{ filemtime(public_path('js/pix-primeira-consulta.js')) }}"></script>
<script src="{{ asset('js/consulta-especifica.js') }}?v={{ filemtime(public_path('js/consulta-especifica.js')) }}"></script>
<script src="{{ asset('js/consulta-filiais.js') }}?v={{ filemtime(public_path('js/consulta-filiais.js')) }}"></script>
<script src="{{ asset('js/consulta-alvos.js') }}?v={{ filemtime(public_path('js/consulta-alvos.js')) }}" data-spa-init="initConsultaAlvos"></script>
