{{-- R2 — compra de imóvel (docs/produtos/relatorios/r2-compra-imovel.md §3). Duas partes:
     `$parte = 'card'` na vitrine e `$parte = 'form'` no painel do pedido. Gate e acervo calculados
     aqui para o index não precisar de dado novo do controller (que outra frente edita). --}}
@php
    $atorImovel = app()->bound(\App\Support\AccountContext::class) ? app(\App\Support\AccountContext::class)->actor() : auth()->user();
    $imovelLiberado = \App\Services\Relatorios\PedidoRelatorioImovel::liberadoPara($atorImovel);
    $brlImovel = fn (float $v) => 'R$ '.number_format($v, 2, ',', '.');
    $precoImovel = (float) config('relatorios.imovel.precos.base', 129);
@endphp
@if(($parte ?? 'card') === 'card')
<section class="rel-card rel-produto" aria-labelledby="rel-imovel-titulo">

    <div class="rel-produto__identidade"><span class="rel-produto-icone" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 11 12 4l9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-5h4v5"/></svg></span><div><h3 class="rel-card__nome" id="rel-imovel-titulo">Compra de imóvel</h3><p class="rel-card__descricao">Analise a matrícula, o vendedor e os riscos da compra.</p><div class="rel-produto__inclui"><span class="rel-produto__rotulo">Inclui</span><span class="rel-produto__item">1 imóvel</span><span class="rel-produto__item">1 vendedor</span><span class="rel-produto__item">Leitura da matrícula por IA</span></div>@unless($imovelLiberado)<span class="rel-selo" style="background-color:#e5e7eb;color:#374151">Em breve</span>@endunless</div></div>
    <div class="rel-produto__oferta">
<div class="rel-card__preco">@include('autenticado.relatorios._preco', ['precoOriginal' => $precoImovel])<span>por relatório + taxa do cartório</span></div>
<dl class="rel-produto__adicionais"><div><dt>Pessoas a mais</dt><dd>Até 3, sem custo</dd></div></dl>
</div>
<div class="rel-card__rodape">

        @if($imovelLiberado)<button type="button" class="rel-btn rel-btn--primario" id="rel-novo-imovel">Escolher Compra de imóvel <span aria-hidden="true">→</span></button>
        @else<button type="button" class="rel-btn rel-btn--secundario" disabled>Disponível em breve</button>@endif
    </div>
@include('autenticado.relatorios._conteudo-card', ['tipoConteudo' => 'imovel'])
</section>
@elseif($imovelLiberado)
@php $acervoImovel = \App\Services\Relatorios\PedidoRelatorioImovel::acervo($atorImovel->accountOwner()); @endphp
<section class="rel-card rel-pedido" id="rel-imovel-pedido" hidden aria-labelledby="rel-imovel-pedido-titulo">
    <div class="rel-secao-topo"><div><h2 id="rel-imovel-pedido-titulo">Novo relatório Compra de imóvel</h2><p>Informe a matrícula e quem está vendendo. O preço aparece antes de pagar.</p></div></div>
    <form id="rel-imovel-form" class="rel-col" novalidate data-max-vendedores="{{ 1 + (int) config('relatorios.imovel.vendedores_extra_max', 3) }}" data-orcamento-url="{{ route('app.relatorios.imovel.orcamento') }}" data-store-url="{{ route('app.relatorios.imovel.store') }}">
        <div class="rel-passo"><div><h3>Matrícula</h3><p>Município e UF são os do <strong>cartório</strong>, que pode não ser o do imóvel.</p></div></div>
        <div id="rel-imovel-alvo" hidden>
            <button type="button" class="rel-btn rel-btn--secundario" id="rel-imovel-adicionar" aria-haspopup="dialog"><span aria-hidden="true">+</span> Adicionar Alvo</button>
        </div>
        @if($acervoImovel !== [])
            <div class="rel-campo">
                <label for="rel-imovel-acervo">Usar matrícula que já comprei</label>
                <select id="rel-imovel-acervo" name="acervo_resultado_id">
                    <option value="">Não, pedir a matrícula agora</option>
                    @foreach($acervoImovel as $a)<option value="{{ $a['resultado_id'] }}" data-uf="{{ $a['uf'] }}">{{ $a['rotulo'] }}</option>@endforeach
                </select>
                <span class="rel-ajuda">Matrícula do acervo não paga emolumento de novo.</span>
            </div>
        @endif
        <div id="rel-imovel-campos-matricula" class="rel-col">
            <div class="rel-linha">
                <div class="rel-campo"><label for="rel-imovel-matricula">Número da matrícula</label><input id="rel-imovel-matricula" inputmode="numeric" maxlength="30" autocomplete="off"></div>
                <div class="rel-campo"><label for="rel-imovel-cartorio">Ofício do cartório (nº)</label><input id="rel-imovel-cartorio" inputmode="numeric" maxlength="10" placeholder="Ex.: 1 para o 1º RI" autocomplete="off"></div>
            </div>
            <div class="rel-linha">
                <div class="rel-campo"><label for="rel-imovel-municipio">Município do cartório</label><input id="rel-imovel-municipio" maxlength="100" autocomplete="off"></div>
                <div class="rel-campo"><label for="rel-imovel-uf">UF</label><select id="rel-imovel-uf"><option value="">Selecione</option>@foreach(\App\Services\Relatorios\ComposicaoEssencial::UFS as $uf)<option value="{{ $uf }}">{{ $uf }}</option>@endforeach</select></div>
            </div>
        </div>
        <div class="rel-campo" id="rel-imovel-sql-campo" hidden>
            <label for="rel-imovel-sql">Imóvel em São Paulo capital? SQL do IPTU (opcional)</label>
            <input id="rel-imovel-sql" inputmode="numeric" maxlength="20" placeholder="11 dígitos do contribuinte" autocomplete="off">
            <span class="rel-ajuda">Com o SQL incluímos tombamento, desapropriação, melhoramento viário, área contaminada, valor de referência e multas, sem mudar o preço.</span>
        </div>
        @php
            // Certidão de IPTU do imóvel (28/11/2026): só as cidades abertas; o valor é a chave do mapa.
            $iptuCidades = \App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte::opcoesPrefeitura();
        @endphp
        @if ($iptuCidades !== [])
            <div class="rel-col" id="rel-imovel-iptu">
                <div class="rel-linha">
                    <div class="rel-campo"><label for="rel-imovel-iptu-cidade">Cidade do imóvel, para a certidão de IPTU (opcional)</label><select id="rel-imovel-iptu-cidade"><option value="">Outra cidade</option>@foreach ($iptuCidades as $cidadeIptu)<option value="{{ $cidadeIptu['valor'] }}">{{ $cidadeIptu['label'] }}</option>@endforeach</select></div>
                    <div class="rel-campo" id="rel-imovel-iptu-inscricao-campo" hidden><label for="rel-imovel-iptu-inscricao">Inscrição imobiliária (carnê do IPTU)</label><input id="rel-imovel-iptu-inscricao" maxlength="40" placeholder="Como no carnê do IPTU" autocomplete="off"></div>
                </div>
                <span class="rel-ajuda">Com a cidade e a inscrição incluímos a certidão de débitos de IPTU emitida pela prefeitura, sem mudar o preço.</span>
            </div>
        @endif

        <div class="rel-passo"><div><h3>Vendedores</h3><p>Quem assina a venda. Cônjuge, condômino ou sócio que assina também entra. Até 3 pessoas a mais, informadas por você ou achadas na matrícula, sem custo a mais.</p></div></div>
        <div id="rel-imovel-vendedores" class="rel-col"></div>
        <div><button type="button" class="rel-btn rel-btn--secundario" id="rel-imovel-add">+ vendedor</button></div>

        <p class="rel-ajuda">PDF consolidado: 6 meses no Gratuito; sem prazo fixo com assinatura paga ativa, dentro da quota. Após cancelamento ou mudança para Gratuito, pelo menos 90 dias para baixar antes da aplicação do prazo do Gratuito. Os originais do cartório seguem a guarda do acervo de documentos.</p>
        <p class="rel-ajuda">O prazo de emissão da matrícula depende do cartório. Acompanhamos o mesmo pedido, sem repetir a compra. Se a entrega falhar, o pagamento na origem precisa ser conferido antes do estorno. Cada bloco de análise dos vendedores precisa de ao menos uma resposta útil; bloco inteiro ausente gera entrega parcial e compensação proporcional do serviço, com peso igual por bloco e preservação dos custos externos comprovadamente pagos.</p>
        <label class="rel-aceite" for="rel-imovel-aceite"><input type="checkbox" id="rel-imovel-aceite"> <span>Declaro ter legítimo interesse na compra deste imóvel.</span></label>

        @if(! \App\Support\FonteSensivel::restrita(\App\Support\FonteSensivel::CREDITO_COMPLETO))
            <label class="rel-credito-opcao">
                <span><strong>Incluir Crédito Completo</strong><span>Boa Vista, Serasa e Quod, sem Repetir, para os Vendedores Informados</span></span>
                <input id="rel-imovel-credito-completo" type="checkbox" role="switch">
            </label>
        @else
            <div class="rel-credito-opcao odLinhaRestrita"><strong>Incluir Crédito Completo</strong><x-acesso-restrito nome="Crédito Completo" /></div>
        @endif
        <div class="rel-preco">
            <div>
                <span class="rel-ajuda">Total do relatório</span>
                <div class="rel-preco__valor" id="rel-imovel-preco" aria-live="polite">-</div>
                <div class="rel-preco__det" id="rel-imovel-preco-det"></div>
                <dl id="rel-imovel-preco-credito" class="rel-preco-bens" hidden>
                    <div><dt>Crédito Completo</dt><dd id="rel-imovel-adicional-credito"></dd></div>
                </dl>
            </div>
            <div class="rel-navegacao-acoes">
                <button type="button" class="rel-btn rel-btn--secundario" id="rel-imovel-cotar">Calcular preço</button>
                <button type="submit" class="rel-btn rel-btn--primario" id="rel-imovel-pagar" disabled>Pagar e gerar relatório</button>
            </div>
        </div>
        <div id="rel-imovel-erro" class="rel-erro" role="alert" hidden></div>
        <div id="rel-imovel-ok" class="rel-aviso" role="status" hidden></div>
        <div><button type="button" class="rel-btn rel-btn--secundario" id="rel-imovel-fechar">← Voltar aos relatórios</button></div>
    </form>
</section>
<template id="rel-imovel-vendedor-tpl">
    <fieldset class="rel-col rel-imovel-vendedor" style="border:1px solid var(--ui-border);border-radius:6px;padding:14px;">
        <legend class="rel-rotulo" style="padding:0 6px;">Vendedor</legend>
        <div class="rel-linha">
            <div class="rel-campo"><label>CPF ou CNPJ</label><input data-v="documento" inputmode="numeric" maxlength="20" autocomplete="off"></div>
            <div class="rel-campo"><label>Nome completo (como na matrícula)</label><input data-v="nome" maxlength="200" autocomplete="off"></div>
        </div>
        <div class="rel-linha">
            <div class="rel-campo"><label>Nascimento (CPF, opcional)</label><input data-v="nascimento" type="date"></div>
            <div class="rel-campo"><label>UF do domicílio (opcional)</label><select data-v="uf"><option value="">Mesma do imóvel</option>@foreach(\App\Services\Relatorios\ComposicaoEssencial::UFS as $uf)<option value="{{ $uf }}">{{ $uf }}</option>@endforeach</select></div>
        </div>
        <div><button type="button" class="rel-btn rel-btn--secundario" data-remover>Remover vendedor</button></div>
    </fieldset>
</template>
<script src="{{ asset('js/relatorio-imovel.js') }}?v={{ filemtime(public_path('js/relatorio-imovel.js')) }}"></script>
@endif
