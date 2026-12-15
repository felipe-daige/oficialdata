<div id="judicial-configurar">
    <ol class="judicial-passos" aria-label="Etapas do dossiê"><li>1 · Escolha o dossiê</li><li>2 · Defina a cobertura</li><li>3 · Revise e confirme</li></ol>
    <form id="judicial-form">
        <fieldset class="judicial-formatos"><legend>Qual profundidade você precisa?</legend>
            @foreach($dossieClasses as $chave => $classe)
                <label class="judicial-formato"><input type="radio" name="classe" value="{{ $chave }}" @checked($chave === 'varredura')>
                    <span><strong>{{ $classe['nome'] }}</strong><span>{{ $classe['descricao'] }}</span>@php($servicoClasse = \App\Services\Relatorios\DossieJudicial::servico($chave))<b>@if($servicoClasse > 0)R$ {{ number_format($servicoClasse, 2, ',', '.') }} <small>+ fontes selecionadas</small>@else<small>Preço do catálogo, com a cota do plano</small>@endif</b></span>
                </label>
            @endforeach
        </fieldset>
        <div class="judicial-config-grid">
            <section class="judicial-painel" aria-labelledby="judicial-alvo-titulo"><h2 id="judicial-alvo-titulo">Quem será consultado?</h2>
                <div class="judicial-campos">
                    <label>CPF ou CNPJ<input name="documento" required maxlength="24" autocomplete="off" placeholder="Informe o documento"></label>
                    <label>Nome ou razão social<input name="nome" required minlength="3" maxlength="200" autocomplete="off"></label>
                    <label>Motivo da consulta<textarea name="finalidade" required minlength="{{ (int) config('advocacia.sensivel.finalidade_min', 10) }}" maxlength="1000" rows="2" placeholder="Escreva ou use um atalho abaixo"></textarea></label>
                </div>
                <details class="judicial-dados-adicionais"><summary>Dados adicionais para certidões de pessoa física</summary><p>Preencha apenas os dados do alvo autorizado. Fontes sem os requisitos aparecem fora do orçamento, com o motivo.</p>
                    <div class="judicial-campos judicial-campos--duplos">
                        <label>Data de nascimento<input type="date" name="nascimento_iso"></label>
                        <label>Gênero exigido pela origem<select name="genero"><option value="">Não informado</option><option value="M">Masculino</option><option value="F">Feminino</option></select></label>
                        <label>Nome da mãe<input name="nome_mae" maxlength="200"></label><label>Nome do pai<input name="nome_pai" maxlength="200"></label>
                        <label>RG, somente números<input name="rg" maxlength="20" inputmode="numeric"></label><label>Dígito do RG<input name="rg_digito" maxlength="2" inputmode="numeric"></label>
                        <label>Expedição da CIN<input name="cin_expedicao" type="date"></label><label>Município, quando exigido<input name="municipio" maxlength="100"></label>
                    </div>
                </details>
                <fieldset class="judicial-esferas"><legend>Esferas da consulta</legend>@foreach($dossieEsferas as $chave => $nome)<label><input type="checkbox" name="esferas" value="{{ $chave }}" checked> {{ $nome }}</label>@endforeach</fieldset>
                <p class="judicial-apoio">Eleitoral, militar e acervos sem integração não são acrescentados automaticamente. O detalhamento usa os dados já disponíveis; novas leituras por número e monitoramento são serviços separados.</p>
            </section>
            <section class="judicial-painel judicial-mapa-painel" aria-labelledby="judicial-mapa-titulo"><h2 id="judicial-mapa-titulo">Onde pesquisar?</h2><p>Toque no mapa para selecionar estados. A cor indica alguma fonte estadual ou regional disponível para o formato e para a natureza do documento; não garante cobertura integral.</p>
                <div class="judicial-abas" role="group" aria-label="Natureza do documento mostrada no mapa">
                    <button type="button" data-judicial-aba="ambos" aria-pressed="true">Ambos</button>
                    <button type="button" data-judicial-aba="PF" aria-pressed="false">PF</button>
                    <button type="button" data-judicial-aba="PJ" aria-pressed="false">PJ</button>
                </div>
                <p id="judicial-aba-nota" class="judicial-apoio" role="status"></p>
                <div class="judicial-mapa-acoes"><button type="button" data-judicial-todas>Selecionar todas as UFs</button><button type="button" data-judicial-limpar>Limpar seleção</button></div>
                <div class="judicial-mapa-legenda"><span><i style="background-color:var(--ui-tint-action-bg)"></i><span id="judicial-legenda-tem">Com fonte para CPF ou CNPJ</span></span><span><i style="background-color:var(--ui-surface-strong)"></i>Sem fonte regional</span><span>Contorno forte: selecionado</span></div>
                <div data-judicial-mapa>@include('autenticado.relatorios._mapa-ufs')</div>
                <div class="judicial-uf-lista" aria-label="Estados do Brasil">@foreach($dossieUfs as $uf)<button type="button" data-judicial-uf="{{ $uf }}" aria-pressed="false">{{ $uf }}</button>@endforeach</div>
                <p id="judicial-selecao-resumo" role="status"></p>
                <details class="judicial-fontes-previa"><summary>Ver fontes e limites da seleção</summary><div id="judicial-fontes-previa"></div></details>
                <p class="judicial-apoio">Fontes de escopo próprio, como STJ e CNDT, aparecem separadamente e são cobradas uma vez. A certidão CJF informa as regiões efetivamente emitidas, sem incluir automaticamente o TRF6.</p>
            </section>
        </div>
        <div class="judicial-revisar"><p id="judicial-feedback" role="status" aria-live="polite"></p><button type="submit" class="judicial-botao judicial-botao--principal">Revisar cobertura e preço →</button><p class="judicial-apoio">Nenhuma consulta é executada nesta etapa. O serviço e as fontes serão discriminados antes do pagamento.</p></div>
    </form>
    <section id="judicial-revisao" class="judicial-painel" hidden aria-labelledby="judicial-revisao-titulo"><h2 id="judicial-revisao-titulo">Confira seu dossiê</h2><div id="judicial-orcamento"></div>
        <label class="judicial-aceite"><input type="checkbox" id="judicial-aceite"> Conferi as fontes, as lacunas e o valor total. Autorizo a contratação desta seleção.</label>
        <div class="judicial-mapa-acoes"><button type="button" id="judicial-editar">Editar seleção</button><button type="button" id="judicial-contratar" class="judicial-botao judicial-botao--principal" disabled>Confirmar e gerar dossiê</button></div>
        <p id="judicial-compra-feedback" role="status"></p>
    </section>
    <section id="judicial-resultado" class="judicial-painel" hidden aria-labelledby="judicial-resultado-titulo"><h2 id="judicial-resultado-titulo">Seu dossiê judicial</h2><div id="judicial-andamento" role="status"></div><div id="judicial-resultado-mapa" data-judicial-mapa>@include('autenticado.relatorios._mapa-ufs')</div><p class="judicial-apoio">Mapa do escopo contratado. Consulte as respostas de cada fonte para verificar a cobertura efetivamente entregue.</p><div id="judicial-resultado-fontes"></div></section>
    <div class="judicial-limites"><h2>Como ler o resultado</h2><p>Certidões são complementos independentes: uma negativa não interrompe a busca. Processo criminal não equivale a condenação, valor da causa não equivale a dívida e ausência de registros não comprova ausência em outros acervos.</p></div>
</div>
<script type="application/json" id="judicial-catalogo">{!! json_encode(['fontes' => $dossieCatalogo, 'classes' => $dossieClasses, 'ufs' => $dossieUfs, 'esferas' => $dossieEsferas], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
