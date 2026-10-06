<x-abas-produto familia="consultas" atual="nova" />
{{-- Consulta pelo alvo · etapa 1 "Quem você vai consultar?" (piloto, só admin — ConsultaPorAlvo).
     A tela só MONTA a relação: quem cria alvo, casa lista colada e cobra continua sendo o
     ConsultaController de sempre, e o que sai daqui é só `/app/consultas?alvo=cliente:1,…`.
     Nada é cobrado nesta etapa — a prévia do CNPJ é a ficha pública gratuita.
     CSS/JS próprios (consulta-alvos.*) porque classe Tailwind inédita exigiria rebuild.
     docs/produtos/consulta-cnpj/fluxo-por-alvo.md --}}
<link rel="stylesheet" href="{{ asset('css/consulta-alvos.css') }}?v={{ filemtime(public_path('css/consulta-alvos.css')) }}">
<div id="consulta-alvos" class="ca" data-limite-relacao="{{ $limiteRelacao }}"
     data-url-atalhos="{{ route('app.consulta.alvos.atalhos') }}"
     data-url-ja-consultados="{{ route('app.consulta.alvos.ja-consultados') }}"
     data-url-previa="{{ route('app.consulta.alvos.previa') }}"
     data-url-resolver="{{ route('app.consulta.nova.alvo.resolver') }}"
     data-url-resolver-lote="{{ route('app.consulta.nova.alvo.resolver-lote') }}"
     data-url-carteira="{{ route('app.consulta.alvos.carteira') }}"
     data-carteira-lote="{{ \App\Actions\Consultas\GuardarCnpjsNaCarteira::MAX_POR_CHAMADA }}"
     data-vinculos='@json(\App\Support\VinculoParticipante::opcoes())'
     data-vinculo-padrao="{{ \App\Support\VinculoParticipante::padrao() }}"
     data-finalidade-min="{{ (int) config('advocacia.sensivel.finalidade_min', 10) }}"
     data-grupos='@json($grupos)'
     data-documento-inicial="{{ $documentoInicial ?? '' }}"
     data-repasse="{{ $repasse ?? '' }}">
    <header class="ca-head">
        <div>
            {{-- Título só para leitor de tela: o texto visível ocupava o topo do celular dizendo o que a trilha já diz. --}}
            <h1 class="ca-sr">Quem você vai consultar?</h1>
            {{-- Mesmos destinos da consulta atual (Histórico) e da sidebar (Monitoramento), com o mesmo nome. --}}
            <nav class="ca-acoes-topo" aria-label="Atalhos da consulta">
                <a href="/app/consulta/historico" class="ca-btn" data-link>
                    <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>Histórico
                </a>
                <a href="/app/monitoramento" class="ca-btn" data-link>
                    <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>Monitoramento
                </a>
            </nav>
        </div>
        <ol class="ca-trilha" aria-label="Etapas">
            <li aria-current="step"><span class="ca-trilha-n">1</span><span class="ca-trilha-l">Alvos</span></li>
            <li><span class="ca-trilha-n">2</span><span class="ca-trilha-l">Consultas</span></li>
            <li><span class="ca-trilha-n">3</span><span class="ca-trilha-l">Revisão</span></li>
        </ol>
    </header>

    <div class="ca-layout">
        <div class="ca-col">
            <section class="ca-console" aria-label="Adicionar alvo">
                <div class="ca-modos" role="tablist" aria-label="Como adicionar">
                    <button type="button" class="ca-modo" role="tab" aria-selected="true" aria-controls="ca-painel-digitar" data-modo="digitar">
                        <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M4 12h10M4 17h7"/></svg>Digitar
                    </button>
                    <button type="button" class="ca-modo" role="tab" aria-selected="false" aria-controls="ca-painel-colar" data-modo="colar" tabindex="-1">
                        <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5h6m-6 0a2 2 0 002 2h2a2 2 0 002-2m-6 0a2 2 0 012-2h2a2 2 0 012 2m-9 1h-1a1 1 0 00-1 1v12a1 1 0 001 1h12a1 1 0 001-1V7a1 1 0 00-1-1h-1"/></svg>Colar lista
                    </button>
                    <button type="button" class="ca-modo" role="tab" aria-selected="false" aria-controls="ca-painel-planilha" data-modo="planilha" tabindex="-1">
                        <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 5h16v14H4zM4 10h16M10 5v14"/></svg>Planilha
                        <span class="ca-badge" data-tom="mute" style="background-color:#eef0f4;color:#5b6678">Em breve</span>
                    </button>
                </div>

                <div class="ca-painel" id="ca-painel-digitar" role="tabpanel" data-painel="digitar">
                    <div class="ca-campo">
                        <label for="ca-campo">CNPJ, CPF ou nome de alguém da carteira</label>
                        <div class="ca-campo-linha">
                            <input id="ca-campo" autocomplete="off" spellcheck="false" placeholder="Comece a digitar" inputmode="text" aria-describedby="ca-tipos" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="ca-sug">
                            <span class="ca-kbd" aria-hidden="true">Enter</span>
                        </div>
                    </div>
                    <div class="ca-tipos" id="ca-tipos" aria-live="polite"></div>
                    <div id="ca-previa" aria-live="polite"></div>
                </div>

                <div class="ca-painel" id="ca-painel-colar" role="tabpanel" data-painel="colar" hidden>
                    <label for="ca-lista" class="ca-rotulo">Um documento por linha. Pode vir com ponto, traço, barra e nome do lado.</label>
                    <textarea id="ca-lista" spellcheck="false" placeholder="12.345.678/0001-90&#10;98.765.432/0001-10  Agro Vale&#10;123.456.789-09"></textarea>
                    <div class="ca-contagem" id="ca-contagem" aria-live="polite"></div>
                </div>

                <div class="ca-painel" id="ca-painel-planilha" role="tabpanel" data-painel="planilha" hidden>
                    <div class="ca-drop">
                        <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0l-4 4m4-4l4 4M4 16v3a1 1 0 001 1h14a1 1 0 001-1v-3"/></svg>
                        <b>Importar planilha chega na próxima versão</b>
                        <p class="ca-sub">Por enquanto, copie a coluna de documentos e use “Colar lista”.</p>
                        <button type="button" class="ca-btn" data-modo="colar">Ir para Colar lista</button>
                    </div>
                </div>
            </section>

            <section class="ca-carteira" aria-label="Carteira">
                <div class="ca-cart-bar">
                    <div class="ca-seg" id="ca-seg" role="group" aria-label="Parte da carteira">
                        <button type="button" aria-pressed="false" data-seg="atencao" title="Certidão vencendo em 15 dias, certidão positiva ou cliente nunca consultado">Pedem atenção<span class="ca-seg-c" data-seg-c="atencao"></span></button>
                        <button type="button" aria-pressed="true" data-seg="clientes">Clientes<span class="ca-seg-c" data-seg-c="clientes"></span></button>
                        <button type="button" aria-pressed="false" data-seg="participantes">Participantes<span class="ca-seg-c" data-seg-c="participantes"></span></button>
                        <button type="button" aria-pressed="false" data-seg="grupos">Grupos<span class="ca-seg-c" data-seg-c="grupos"></span></button>
                    </div>
                    <input id="ca-filtro" class="ca-filtro" type="search" placeholder="Filtrar por nome, documento ou cidade" aria-label="Filtrar carteira">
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

        <aside class="ca-relacao" id="ca-relacao" aria-label="Relação de alvos">
            <div class="ca-rel-head">
                <div class="ca-rel-t"><h2>Relação de alvos</h2><button type="button" class="ca-link" id="ca-limpar" hidden>Limpar</button></div>
                <p class="ca-sub" id="ca-rel-sub" aria-live="polite">Nenhum alvo ainda</p>
            </div>
            <div class="ca-picote" aria-hidden="true"></div>
            <ol class="ca-rel-lista" id="ca-rel-lista"></ol>
            <div class="ca-rel-vazio" id="ca-rel-vazio">
                <span class="ca-sub">Três jeitos rápidos de começar:</span>
                <ol>
                    <li>Digite ou cole um CNPJ ou CPF no campo ao lado.</li>
                    <li>Marque clientes e grupos na carteira.</li>
                    <li>Abra <b>Pedem atenção</b> na carteira: certidões vencendo e positivas.</li>
                </ol>
            </div>
            <div class="ca-rel-resumo" id="ca-rel-resumo" hidden>
                <div class="ca-resumo-grid">
                    <div><div class="ca-k">Empresas</div><div class="ca-v" id="ca-res-pj">0</div></div>
                    <div><div class="ca-k">Pessoas</div><div class="ca-v" id="ca-res-pf">0</div></div>
                </div>
                <p class="ca-ponte">
                    <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 18h6m-5 3h4M12 3a6 6 0 00-3.5 10.9V15h7v-1.1A6 6 0 0012 3z"/></svg>
                    <span id="ca-ponte-txt">Na próxima etapa você escolhe as consultas para esses alvos.</span>
                </p>
            </div>
            <div class="ca-rel-rodape">
                <p class="ca-aviso" id="ca-aviso-limite" role="alert" hidden></p>
                <button type="button" class="ca-btn-pri ca-btn-grande" id="ca-continuar" disabled>Escolher consultas</button>
                <span class="ca-sub ca-centro">Nada é cobrado nesta etapa</span>
            </div>
        </aside>
    </div>

    <div class="ca-barra-mob" id="ca-barra-mob">
        <button type="button" class="ca-mob-info" id="ca-mob-ver" aria-controls="ca-relacao">
            <b id="ca-mob-qtd">Nenhum alvo</b>
            <span id="ca-mob-det">Adicione pelo campo ou pela carteira</span>
        </button>
        <button type="button" class="ca-mob-btn" id="ca-mob-continuar" disabled>Escolher consultas</button>
    </div>
</div>
<script src="{{ asset('js/consulta-alvos.js') }}?v={{ filemtime(public_path('js/consulta-alvos.js')) }}" data-spa-init="initConsultaAlvos"></script>
