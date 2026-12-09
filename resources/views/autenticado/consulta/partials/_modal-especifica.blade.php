<link rel="stylesheet" href="{{ asset('css/placa-veiculo.css') }}?v={{ filemtime(public_path('css/placa-veiculo.css')) }}">
{{-- Cadeia dominial (BETA) entra como 3º serviço da matrícula, mas NÃO passa pela cotação do
     motor: o pedido é R$ 0 e o cartório orça depois (OrcamentoCadeiaDominial). Só aparece com o
     portão ligado e a rota no cache. docs/provedores/onr/cadeia-dominial.md --}}
{{-- Atalho do imóvel com TODAS as consultas (Felipe, 09/12/2026): o que se pede pela matrícula aqui mesmo (os rádios) e,
     abaixo, links para as telas próprias e para o catálogo com a fonte já marcada. Cada link usa a MESMA trava da sua tela
     (`habilitadaPara`): o que a conta não pode abrir não aparece. Some quando um rádio é escolhido (CSS). --}}
{{-- Um bloco PHP só: a forma de uma linha junto de um bloco no mesmo arquivo quebra a compilação do Blade. --}}
@php
    $cadeiaNoModal = \App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte::habilitada()
        && \Illuminate\Support\Facades\Route::has('app.consulta.cadeia-dominial.solicitar');
    $atorImovel = auth()->user();
    $empresaImovel = (string) ($empresaPropriaRef ?? '');
    // Consulta do imóvel pela prefeitura: vai direto às fontes, associada à empresa própria, como a matrícula avulsa.
    $comFonte = fn (string $fonte) => '/app/consultas?'.http_build_query(array_filter(['fluxo' => $empresaImovel !== '' ? 'alvos' : null,
        'alvo' => $empresaImovel !== '' ? $empresaImovel : null, 'fonte' => $fonte]));
    $certidoesAbertas = count(array_filter(array_keys(\App\Support\Onr\CertidoesRiTipo::PRODUTOS), fn ($c) => \App\Support\Onr\CertidoesRiTipo::aberta($c)));
    $atalhosImovel = array_filter(array_map(fn ($itens) => array_values(array_filter($itens)), [
        'Mais pela matrícula' => [
            \App\Services\Consultas\Cartorio\CertidaoRiTipoPedido::habilitadaPara($atorImovel) && $certidoesAbertas > 0
                ? ['Certidões do imóvel', $certidoesAbertas.' certidões do registro: ônus, vintenária, propriedade e outras. O cartório informa o valor antes do pedido.', '/app/consultas/certidoes-imovel'] : null,
            \App\Services\Consultas\Cartorio\MonitorRegistral::habilitadaPara($atorImovel)
                ? ['Monitor registral', 'Acompanha a matrícula e avisa quando entra ato novo, como penhora, hipoteca ou venda.', '/app/consultas/monitor-registral'] : null,
        ],
        'Encontrar imóveis de uma pessoa' => [
            ['Pesquisa prévia por estado', 'Em quais matrículas de um estado o CPF ou CNPJ aparece. Escolha a pessoa e siga: a pesquisa já vem marcada.', '/app/consultas?fonte=pesquisa_previa_bens'],
            \App\Services\Consultas\Cartorio\PesquisaNacional::habilitadaPara($atorImovel)
                ? ['Pesquisa prévia no Brasil inteiro', 'A mesma pesquisa em todos os estados, num pedido só.', '/app/consultas/pesquisa-nacional'] : null,
            \App\Services\Consultas\Cartorio\PesquisaQualificada::habilitadaPara($atorImovel)
                ? ['Pesquisa qualificada', 'Confirma, nos cartórios escolhidos, os imóveis em que a pessoa tem direito ativo e os ônus de cada um.', '/app/consultas/pesquisa-qualificada'] : null,
        ],
        'Registrar um título' => [
            \App\Services\Consultas\Cartorio\EProtocolo::habilitadaPara($atorImovel)
                ? ['Protocolo eletrônico', 'Envia a escritura ou o contrato para registro no cartório de imóveis e acompanha até o registro.', '/app/consultas/protocolo-eletronico'] : null,
        ],
        'Prefeitura e bombeiros' => [
            ['Certidão de débitos do imóvel (IPTU)', 'Emitida pela prefeitura pela inscrição imobiliária.', $comFonte('cnd_imovel_municipal')],
            ['Situação fiscal do imóvel', 'IPTU do ano em aberto e débitos em dívida ativa, pela inscrição imobiliária.', $comFonte('situacao_fiscal_imovel')],
            ['AVCB do imóvel (SP)', 'Auto de vistoria do Corpo de Bombeiros pelo endereço do imóvel.', $comFonte('avcb_imovel')],
        ],
    ]));
@endphp
<dialog id="ca-especifica" class="ca-nome-modal ce-modal" aria-labelledby="ce-titulo"@if($cadeiaNoModal) data-url-cadeia="{{ route('app.consulta.cadeia-dominial.solicitar') }}"@endif>
    <div class="ca-nome-head"><h2 id="ce-titulo">Consulta específica</h2><button type="button" class="ca-btn ca-modal-fechar" data-ce-fechar aria-label="Fechar consulta"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button></div>
    <form id="ce-form">
        <div class="ca-nome-corpo ce-corpo">
            <p id="ce-alcance" class="ca-sub"></p>
            <fieldset id="ce-servicos" class="ce-servicos" hidden>
                <legend>Qual serviço você quer solicitar?</legend>
                <label class="ce-servico"><input type="radio" name="servico" value="registradores_matricula"><span><strong>Visualização da matrícula</strong><span class="ca-sub">Imagem para consulta e leitura, sem valor de certidão.</span></span></label>
                <label class="ce-servico"><input type="radio" name="servico" value="registradores_certidao"><span><strong>Certidão de inteiro teor</strong><span class="ca-sub">Documento com fé pública, emitido pelo cartório. A emissão pode levar horas úteis.</span></span></label>
                @if($cadeiaNoModal)
                    <label class="ce-servico"><input type="radio" name="servico" value="registradores_cadeia_dominial"><span><strong>Certidão de cadeia dominial <small class="ce-beta">Beta</small></strong><span class="ca-sub">Sequência de proprietários do imóvel, certificada pelo cartório. O cartório informa o valor e você aprova antes de qualquer cobrança.</span></span></label>
                @endif
                @foreach($atalhosImovel as $grupoAtalho => $itensAtalho)
                    <div class="ce-outros">
                        <p class="ce-grupo-titulo">{{ $grupoAtalho }}</p>
                        @foreach($itensAtalho as [$nomeAtalho, $textoAtalho, $urlAtalho])
                            <a class="ce-atalho" href="{{ $urlAtalho }}" data-link data-ce-sair>
                                <span><strong>{{ $nomeAtalho }}</strong><span class="ca-sub">{{ $textoAtalho }}</span></span>
                                <span class="ce-atalho-seta" aria-hidden="true">→</span>
                            </a>
                        @endforeach
                    </div>
                @endforeach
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
                    @if($cadeiaNoModal)
                        <div id="ce-cadeia" hidden>
                            <label class="ca-f">Finalidade declarada ao cartório<select id="ce-cadeia-finalidade">
                                <option value="2">Investigação jurídica sobre o imóvel</option>
                                <option value="1">Avaliação de crédito ou solvência</option>
                                <option value="3">Sou titular de direito real sobre o imóvel</option>
                            </select></label>
                            <p class="ca-sub">Pedir não custa nada. O cartório informa o valor, em geral em até 3 dias úteis, e você aprova antes de qualquer cobrança. Se ele não oferecer este tipo de certidão, o pedido é encerrado sem custo. O pedido fica registrado na sua empresa própria.</p>
                        </div>
                    @endif
                    <label class="ca-f" id="ce-finalidade-campo">Motivo da consulta<textarea id="ce-finalidade" maxlength="2000" minlength="{{ (int) config('advocacia.sensivel.finalidade_min', 10) }}"></textarea></label>
                    <div id="ce-revisao" class="ce-revisao" hidden></div>
                </div>
            </div>
            <p id="ce-status" class="ca-sub" role="status" aria-live="polite"></p>
        </div>
        <div class="ce-rodape"><button type="button" class="ca-btn" data-ce-fechar>Voltar</button><button type="submit" class="ca-btn-pri" id="ce-acao" disabled>Conferir valor</button></div>
    </form>
</dialog>
