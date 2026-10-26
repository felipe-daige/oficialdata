<link rel="stylesheet" href="{{ asset('css/placa-veiculo.css') }}?v={{ filemtime(public_path('css/placa-veiculo.css')) }}">
<dialog id="ca-especifica" class="ca-nome-modal ce-modal" aria-labelledby="ce-titulo">
    <div class="ca-nome-head"><h2 id="ce-titulo">Consulta específica</h2><button type="button" class="ca-btn ca-modal-fechar" data-ce-fechar aria-label="Fechar consulta"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button></div>
    <form id="ce-form">
        <div class="ca-nome-corpo ce-corpo">
            <p id="ce-alcance" class="ca-sub"></p>
            <fieldset id="ce-servicos" class="ce-servicos" hidden>
                <legend>Qual serviço você quer solicitar?</legend>
                <label class="ce-servico"><input type="radio" name="servico" value="registradores_matricula"><span><strong>Visualização da matrícula</strong><span class="ca-sub">Imagem para consulta e leitura, sem valor de certidão.</span></span></label>
                <label class="ce-servico"><input type="radio" name="servico" value="registradores_certidao"><span><strong>Certidão de inteiro teor</strong><span class="ca-sub">Documento com fé pública, emitido pelo cartório. A emissão pode levar horas úteis.</span></span></label>
            </fieldset>
            <div id="ce-dados" hidden>
                <label class="ca-f ce-identificador"><span id="ce-valor-label">Identificador</span>
                    <span class="ce-placa-campo">
                        <x-placa-veiculo-faixa />
                        <input id="ce-valor" name="valor" autocomplete="off" maxlength="40">
                    </span>
                    <small id="ce-matricula-ajuda" class="ca-sub" hidden>Informe também a UF, o município e o cartório abaixo.</small>
                </label>
                <details id="ce-acervo" aria-label="Matrículas da conta" hidden>
                    <summary>
                        <svg class="ce-acervo-icone" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/></svg>
                        <span class="ce-acervo-titulo"><strong>Matrículas da conta</strong><span>Já consultadas ou encontradas</span></span>
                        <span class="ce-acervo-acao"><span class="ce-acervo-ver">Ver lista</span><span class="ce-acervo-ocultar">Ocultar</span><svg class="ce-acervo-seta" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></span>
                    </summary>
                    <div class="ce-filtros" role="group" aria-label="Origem das matrículas">
                        <button type="button" data-ce-filtro="todas" aria-pressed="true">Todas</button>
                        <button type="button" data-ce-filtro="Já consultadas" aria-pressed="false">Já consultadas</button>
                        <button type="button" data-ce-filtro="Encontradas em consultas" aria-pressed="false">Encontradas</button>
                    </div>
                    <div id="ce-lista" aria-live="polite"></div>
                    <button type="button" class="ca-btn" id="ce-mais" hidden>Carregar mais</button>
                    <p class="ca-sub ce-origem-ajuda">Matrícula encontrada em consulta é uma referência; não comprova propriedade nem garante documento disponível.</p>
                </details>
                <div id="ce-preenchimento">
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
        <div class="ce-rodape"><button type="button" class="ca-btn" data-ce-fechar>Voltar</button><button type="submit" class="ca-btn-pri" id="ce-acao" disabled>Conferir valor</button></div>
    </form>
</dialog>
