<dialog id="ca-especifica" class="ca-nome-modal ce-modal" aria-labelledby="ce-titulo">
    <div class="ca-nome-head"><h2 id="ce-titulo">Consulta específica</h2><button type="button" class="ca-btn" data-ce-fechar>Fechar</button></div>
    <form id="ce-form">
        <div class="ca-nome-corpo ce-corpo">
            <p id="ce-alcance" class="ca-sub"></p>
            <fieldset id="ce-servicos" class="ce-servicos" hidden>
                <legend>Qual serviço você quer solicitar?</legend>
                <label class="ce-servico"><input type="radio" name="servico" value="registradores_matricula"><span><strong>Visualização da matrícula</strong><span class="ca-sub">Imagem para consulta e leitura, sem valor de certidão.</span></span></label>
                <label class="ce-servico"><input type="radio" name="servico" value="registradores_certidao"><span><strong>Certidão de inteiro teor</strong><span class="ca-sub">Documento com fé pública, emitido pelo cartório. A emissão pode levar horas úteis.</span></span></label>
            </fieldset>
            <div id="ce-dados" hidden>
                <div id="ce-modos" class="ce-modos" role="group" aria-label="Como informar a matrícula" hidden>
                    <button type="button" class="ce-modo ce-modo-nova" id="ce-manual" aria-pressed="false" aria-controls="ce-preenchimento"><span aria-hidden="true">＋</span><span><strong>Informar nova matrícula</strong><small>Digite o número ou CNM</small></span></button>
                    <button type="button" class="ce-modo" id="ce-conta" aria-pressed="true" aria-controls="ce-acervo"><span aria-hidden="true">▤</span><span><strong>Usar matrícula da conta</strong><small>Consultadas ou encontradas</small></span></button>
                </div>
                <section id="ce-acervo" aria-label="Matrículas da conta" hidden>
                    <label class="ca-f ce-busca"><span>Buscar nas matrículas da conta</span><input type="search" id="ce-busca" autocomplete="off" maxlength="40" placeholder="Buscar pelo número ou CNM"><small class="ca-sub">Busca pelo início do número ou CNM.</small></label>
                    <div class="ce-filtros" role="group" aria-label="Origem das matrículas">
                        <button type="button" data-ce-filtro="todas" aria-pressed="true">Todas</button>
                        <button type="button" data-ce-filtro="Já consultadas" aria-pressed="false">Já consultadas</button>
                        <button type="button" data-ce-filtro="Encontradas em consultas" aria-pressed="false">Encontradas</button>
                    </div>
                    <div id="ce-lista" aria-live="polite"></div>
                    <button type="button" class="ca-btn" id="ce-mais" hidden>Carregar mais</button>
                    <p class="ca-sub ce-origem-ajuda">Matrícula encontrada em consulta é uma referência; não comprova propriedade nem garante documento disponível.</p>
                </section>
                <div id="ce-preenchimento">
                    <div id="ce-imovel-resumo" class="ce-imovel-resumo" hidden><strong id="ce-imovel-selecionado"></strong><button type="button" class="ca-link" id="ce-trocar">Voltar à lista</button></div>
                    <label class="ca-f"><span id="ce-valor-label">Identificador</span><input id="ce-valor" name="valor" autocomplete="off" maxlength="40"></label>
                    <div id="ce-cartorio" class="ce-grade" hidden>
                        <label class="ca-f">UF do cartório<select id="ce-uf"><option value="">Escolha a UF</option>@foreach(\App\Support\Uf::TODAS as $uf)<option value="{{ $uf }}">{{ $uf }}</option>@endforeach</select></label>
                        <label class="ca-f">Município do cartório<select id="ce-municipio"><option value="">Escolha a UF primeiro</option></select></label>
                        <label class="ca-f ce-largura">Cartório<select id="ce-cartorio-numero"><option value="">Escolha o município primeiro</option></select></label>
                    </div>
                    <label class="ca-f" id="ce-associacao-campo">Associar esta consulta a<select id="ce-associacao" required></select></label>
                    <p class="ca-sub" id="ce-associacao-ajuda">Esta associação organiza a consulta. Não confirma quem é proprietário do imóvel ou do veículo. Sem seleção na carteira, usamos sua empresa própria.</p>
                    <p class="ca-sub" id="ce-telefone-cliente" hidden>O titular encontrado será cadastrado automaticamente como cliente pelo CPF/CNPJ, com os dados retornados. Se ele já for cliente, usaremos a mesma ficha. Sem documento válido, o resultado permanece disponível para conferência.</p>
                    <label class="ca-f" id="ce-finalidade-campo">Motivo da consulta<textarea id="ce-finalidade" maxlength="2000" minlength="{{ (int) config('advocacia.sensivel.finalidade_min', 10) }}"></textarea></label>
                    <div id="ce-revisao" class="ce-revisao" hidden></div>
                </div>
            </div>
            <p id="ce-status" class="ca-sub" role="status" aria-live="polite"></p>
        </div>
        <div class="ce-rodape"><button type="button" class="ca-btn" data-ce-fechar>Voltar</button><div class="ce-proximo"><span id="ce-proximo-ajuda" class="ca-sub" hidden>Valor confirmado na próxima etapa</span><button type="submit" class="ca-btn-pri" id="ce-acao" disabled>Conferir valor</button></div></div>
    </form>
</dialog>
