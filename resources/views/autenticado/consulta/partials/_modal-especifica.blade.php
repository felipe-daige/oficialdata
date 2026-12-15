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
    // Ícone por item (Felipe, 09/12/2026): traço de 24 px, decorativo (o nome do item já diz tudo ao leitor de tela).
    $iconesImovel = [
        'visualizacao' => '<path d="M2.04 12.32a1 1 0 0 1 0-.64C3.42 7.51 7.36 4.5 12 4.5s8.57 3.01 9.96 7.18a1 1 0 0 1 0 .64C20.58 16.49 16.64 19.5 12 19.5s-8.57-3.01-9.96-7.18Z"/><circle cx="12" cy="12" r="3"/>',
        'inteiro_teor' => '<path d="M14 2.25H6.75A1.5 1.5 0 0 0 5.25 3.75v16.5a1.5 1.5 0 0 0 1.5 1.5h10.5a1.5 1.5 0 0 0 1.5-1.5V7.5L14 2.25Z"/><path d="M14 2.25V7.5h4.75M9 14.25l2.25 2.25L15 12"/>',
        'cadeia' => '<path d="M13.19 8.69a4.5 4.5 0 0 1 1.24 7.24l-4.5 4.5a4.5 4.5 0 0 1-6.36-6.36l1.76-1.76m13.34-.62 1.76-1.76a4.5 4.5 0 0 0-6.36-6.36l-4.5 4.5a4.5 4.5 0 0 0 1.24 7.24"/>',
        'certidoes' => '<path d="M8.25 6.75V4.5a1.5 1.5 0 0 1 1.5-1.5h6.75l3.75 3.75v10.5a1.5 1.5 0 0 1-1.5 1.5h-2.25"/><path d="M14.25 21H5.25a1.5 1.5 0 0 1-1.5-1.5V9a1.5 1.5 0 0 1 1.5-1.5h5.25l5.25 5.25v6.75a1.5 1.5 0 0 1-1.5 1.5ZM7.5 15h5.25M7.5 18h3.75"/>',
        'monitor' => '<path d="M14.86 17.08a23.85 23.85 0 0 0 5.45-1.31A8.97 8.97 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.97 8.97 0 0 1-2.31 6.02 23.85 23.85 0 0 0 5.46 1.31m5.71 0a24.26 24.26 0 0 1-5.71 0m5.71 0a3 3 0 1 1-5.71 0"/>',
        'previa' => '<path d="M19.5 10.5c0 7.14-7.5 11.25-7.5 11.25S4.5 17.64 4.5 10.5a7.5 7.5 0 1 1 15 0Z"/><circle cx="12" cy="10.5" r="3"/>',
        'nacional' => '<circle cx="12" cy="12" r="9"/><path d="M3.6 9h16.8M3.6 15h16.8M12 3c2.5 2.5 3.75 5.5 3.75 9S14.5 18.5 12 21M12 3C9.5 5.5 8.25 8.5 8.25 12S9.5 18.5 12 21"/>',
        'qualificada' => '<path d="M12 2.71A11.96 11.96 0 0 1 3.6 6 11.99 11.99 0 0 0 3 9.75c0 5.59 3.82 10.29 9 11.62 5.18-1.33 9-6.03 9-11.62 0-1.31-.21-2.57-.6-3.75h-.15c-3.2 0-6.1-1.25-8.25-3.29Z"/><path d="m9 12.75 2.25 2.25L15 9.75"/>',
        'protocolo' => '<path d="M6 12 3.27 3.13A59.77 59.77 0 0 1 21.49 12 59.77 59.77 0 0 1 3.27 20.88L6 12Zm0 0h7.5"/>',
        'iptu' => '<path d="M19.5 4.76V21.75l-3.75-1.5-3.75 1.5-3.75-1.5-3.75 1.5V4.76c0-1.11.81-2.06 1.91-2.19a48.5 48.5 0 0 1 11.18 0c1.1.13 1.91 1.08 1.91 2.19Z"/><path d="m9 14.25 6-6M9.75 9h.01M14.25 13.5h.01"/>',
        'situacao' => '<path d="M3 21h18M5.25 21V10.5M9.75 21V10.5M14.25 21V10.5M18.75 21V10.5M12 3l8.25 4.5H3.75L12 3Z"/>',
        'avcb' => '<path d="M15.36 5.21A8.25 8.25 0 0 1 12 21a8.25 8.25 0 0 1-5.96-13.95A8.29 8.29 0 0 0 9 9.6a8.98 8.98 0 0 1 3.36-6.87 8.21 8.21 0 0 0 3 2.48Z"/><path d="M12 18a3.75 3.75 0 0 0 .5-7.47 5.99 5.99 0 0 0-1.93 3.55 5.98 5.98 0 0 1-2.13-1A3.75 3.75 0 0 0 12 18Z"/>',
    ];
    $iconeImovel = fn (string $chave) => '<span class="ce-icone" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">'
        .($iconesImovel[$chave] ?? '').'</svg></span>';
    $empresaImovel = (string) ($empresaPropriaRef ?? '');
    // Consulta do imóvel pela prefeitura: vai direto às fontes, associada à empresa própria, como a matrícula avulsa.
    $comFonte = fn (string $fonte) => '/app/consultas?'.http_build_query(array_filter(['fluxo' => $empresaImovel !== '' ? 'alvos' : null,
        'alvo' => $empresaImovel !== '' ? $empresaImovel : null, 'fonte' => $fonte]));
    $certidoesAbertas = count(array_filter(array_keys(\App\Support\Onr\CertidoesRiTipo::PRODUTOS), fn ($c) => \App\Support\Onr\CertidoesRiTipo::aberta($c)));
    $atalhosImovel = array_filter(array_map(fn ($itens) => array_values(array_filter($itens)), [
        'Mais pela matrícula' => [
            \App\Services\Consultas\Cartorio\CertidaoRiTipoPedido::habilitadaPara($atorImovel) && $certidoesAbertas > 0
                ? ['Certidões do imóvel', $certidoesAbertas.' certidões do registro: ônus, vintenária, propriedade e outras. O cartório informa o valor antes do pedido.', '/app/consultas/certidoes-imovel', 'certidoes'] : null,
            \App\Services\Consultas\Cartorio\MonitorRegistral::habilitadaPara($atorImovel)
                ? ['Monitor registral', 'Acompanha a matrícula e avisa quando entra ato novo, como penhora, hipoteca ou venda.', '/app/consultas/monitor-registral', 'monitor'] : null,
        ],
        'Encontrar imóveis de uma pessoa' => [
            ['Pesquisa prévia por estado', 'Em quais matrículas de um estado o CPF ou CNPJ aparece. Escolha a pessoa e siga: a pesquisa já vem marcada.', '/app/consultas?fonte=pesquisa_previa_bens', 'previa'],
            \App\Services\Consultas\Cartorio\PesquisaNacional::habilitadaPara($atorImovel)
                ? ['Pesquisa prévia no Brasil inteiro', 'A mesma pesquisa em todos os estados, num pedido só.', '/app/consultas/pesquisa-nacional', 'nacional'] : null,
            \App\Services\Consultas\Cartorio\PesquisaQualificada::habilitadaPara($atorImovel)
                ? ['Pesquisa qualificada', 'Confirma, nos cartórios escolhidos, os imóveis em que a pessoa tem direito ativo e os ônus de cada um.', '/app/consultas/pesquisa-qualificada', 'qualificada'] : null,
        ],
        'Registrar um título' => [
            \App\Services\Consultas\Cartorio\EProtocolo::habilitadaPara($atorImovel)
                ? ['Protocolo eletrônico', 'Envia a escritura ou o contrato para registro no cartório de imóveis e acompanha até o registro.', '/app/consultas/protocolo-eletronico', 'protocolo'] : null,
        ],
        'Prefeitura e bombeiros' => [
            ['Certidão de débitos do imóvel (IPTU)', 'Emitida pela prefeitura pela inscrição imobiliária.', $comFonte('cnd_imovel_municipal'), 'iptu'],
            ['Situação fiscal do imóvel', 'IPTU do ano em aberto e débitos em dívida ativa, pela inscrição imobiliária.', $comFonte('situacao_fiscal_imovel'), 'situacao'],
            ['AVCB do imóvel (SP)', 'Auto de vistoria do Corpo de Bombeiros pelo endereço do imóvel.', $comFonte('avcb_imovel'), 'avcb'],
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
                <label class="ce-servico"><input type="radio" name="servico" value="registradores_matricula">{!! $iconeImovel('visualizacao') !!}<span><strong>Visualização da matrícula</strong><span class="ca-sub">Imagem para consulta e leitura, sem valor de certidão. {{ \App\Support\RegistroImoveisApresentacao::PRAZO_VISUALIZACAO }}</span></span></label>
                <label class="ce-servico"><input type="radio" name="servico" value="registradores_certidao">{!! $iconeImovel('inteiro_teor') !!}<span><strong>Certidão de inteiro teor</strong><span class="ca-sub">Documento com fé pública. {{ \App\Support\RegistroImoveisApresentacao::PRAZO_CERTIDAO }}</span></span></label>
                @if($cadeiaNoModal)
                    <label class="ce-servico"><input type="radio" name="servico" value="registradores_cadeia_dominial">{!! $iconeImovel('cadeia') !!}<span><strong>Certidão de cadeia dominial <small class="ce-beta">Beta</small></strong><span class="ca-sub">Sequência de proprietários do imóvel, certificada pelo cartório. O cartório informa o valor e você aprova antes de qualquer cobrança.</span></span></label>
                @endif
                @foreach($atalhosImovel as $grupoAtalho => $itensAtalho)
                    <div class="ce-outros">
                        <p class="ce-grupo-titulo">{{ $grupoAtalho }}</p>
                        @foreach($itensAtalho as [$nomeAtalho, $textoAtalho, $urlAtalho, $iconeAtalho])
                            <a class="ce-atalho" href="{{ $urlAtalho }}" data-link data-ce-sair>
                                {!! $iconeImovel($iconeAtalho) !!}
                                <span class="ce-atalho-texto"><strong>{{ $nomeAtalho }}</strong><span class="ca-sub">{{ $textoAtalho }}</span></span>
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
                    <label class="ca-f" id="ce-finalidade-campo">Motivo da consulta<textarea id="ce-finalidade" maxlength="2000" minlength="{{ (int) config('advocacia.sensivel.finalidade_min', 10) }}" placeholder="Escreva ou use um atalho abaixo"></textarea></label>
                    <div id="ce-revisao" class="ce-revisao" hidden></div>
                </div>
            </div>
            <p id="ce-status" class="ca-sub" role="status" aria-live="polite"></p>
        </div>
        <div class="ce-rodape"><button type="button" class="ca-btn" data-ce-fechar>Voltar</button><button type="submit" class="ca-btn-pri" id="ce-acao" disabled>Conferir valor</button></div>
    </form>
</dialog>
