{{-- Corpo do Guia das APIs: abertura com as logos, preço, catálogo por órgão, registro de imóveis,
     integração, cobrança e FAQ. Usado pelo guia (`api_docs.guia-apis-pdf`) e como Parte 2 da proposta
     comercial (`reports.proposta-comercial`, com `$parte`). Dados de `GuiaApisPdf::dados()`. --}}
@php
    // Mesmas funções nas duas casas do corpo: o guia sozinho e a Parte 2 da proposta comercial.
    // Espaço inseparável: o dompdf quebrava "desde R$" numa linha e "4,90" na outra (08/12/2026).
    $reais = fn ($valor) => "R\$\u{00A0}".number_format((float) $valor, 2, ',', '.');
    $desde = fn ($valor) => "desde\u{00A0}".$reais($valor);
    $reaisCurto = fn ($valor) => fmod((float) $valor, 1.0) === 0.0 ? "R\$\u{00A0}".number_format((float) $valor, 0, ',', '.') : $reais($valor);
    $temCadeia = isset($servicos['registradores_cadeia_dominial']);
    $ufsAtendidas = count(array_filter($cobertura, fn ($c) => $c['previa'] !== null || $c['matricula'] !== null || $c['certidao'] !== null));
    // Placa do órgão sem logo (multi-origem: Fazendas estaduais, prefeituras): iniciais do nome.
    $iniciais = fn (string $nome) => mb_strtoupper(implode('', array_map(
        fn ($p) => mb_substr($p, 0, 1),
        array_slice(array_values(array_filter(preg_split('/\s+/u', $nome), fn ($p) => mb_strlen($p) > 2)), 0, 3),
    )));
    $plural = fn (int $n, string $um, string $varios) => $n === 1 ? $um : $varios;
    $parte = $parte ?? null;
@endphp

    {{-- Abertura: o que é e de onde os dados vêm. --}}
    @if($parte)<div class="port-kicker" style="margin:-8px 0 2px;">{{ $parte }}</div>@endif
    <h1 class="g-h1" id="guia">Consultas oficiais no seu sistema, com uma integração só.</h1>
    <p class="g-lead">A OficialData consulta cartórios, tribunais, Receita, Fazendas estaduais e outros órgãos públicos e devolve o resultado por API, no mesmo formato para todas as fontes. Você envia os dados; nós fazemos a consulta na origem e guardamos o documento para você baixar quando quiser.</p>

    <h2 class="g-h2">De onde vêm os dados</h2>
    <div class="g-regua"></div>
    <p class="g-p">Cada consulta vai direto ao órgão responsável: {{ count($orgaos) }} órgãos e tribunais, além de {{ $prefeituras }} prefeituras.</p>
    <table class="a-origens">
        @foreach(array_chunk($orgaos, 10) as $linha)
            <tr>
                @foreach($linha as $o)
                    <td><img src="{{ $o['logo'] }}" alt=""><div class="s">{{ $o['sigla'] }}</div></td>
                @endforeach
                @for($i = count($linha); $i < 10; $i++)<td style="border-bottom:none;"></td>@endfor
            </tr>
        @endforeach
    </table>

    @php
        $ganhos = [
            ['Um contrato, todas as fontes', 'O mesmo token e o mesmo formato de pedido e de resposta em todas as consultas, sem cadastro em cada portal.'],
            ['Preço antes de pedir', 'O orçamento da API é gratuito e mostra o valor exato antes de qualquer cobrança.'],
            ['Documento guardado', 'Certidões e comprovantes ficam arquivados conosco e são baixados pelo nosso link, que não expira.'],
            ['Cobrança clara', 'Toda resposta diz se foi cobrada e quanto. Origem fora do ar não é cobrada.'],
            ['Aviso quando termina', 'Acompanhe pelo protocolo ou receba um webhook quando a consulta estiver pronta.'],
            ['Consultas novas sem obra', 'Uma consulta aberta depois usa o mesmo token e o mesmo formato; basta chamar o novo endereço.'],
        ];
    @endphp
    <div class="g-secao" style="margin-top:14px;">
        <h2 class="g-h2">O que você ganha</h2>
        <div class="g-regua" style="margin-bottom:2px;"></div>
        <table class="a-ganhos">
            @foreach(array_chunk($ganhos, 3) as $trio)
                <tr>
                    @foreach($trio as [$titulo, $texto])
                        <td class="{{ $loop->last ? 'fim' : '' }}"><div class="t">{{ $titulo }}</div>{{ $texto }}</td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    </div>

    @if($comPrecos)
    {{-- Preço por uso: página própria da tabela regressiva (Felipe, 08/12/2026). Sem mensalidade;
         a seção "Como contratar" saiu: repetia a regra e sobrava sozinha numa página. --}}
    <div class="g-secao" style="page-break-before:always;">
        <h2 class="g-h2" id="guia-volume">Desconto por volume</h2>
        <div class="g-regua"></div>
        <p class="g-p">Preço por uso, sem mensalidade: a equipe libera a API na sua conta e você paga só o que usar, com saldo pré-pago. Quanto mais a conta usa no mês, menor o preço do que passa de cada faixa. A contagem soma toda a conta, recomeça no dia 1º e o que já foi cobrado não muda de preço.</p>

        @php
            $dc = $volumeConsultas['divisas'];
            $escalonadas = array_values(array_filter($faixas, fn ($f) => $f['atacado'] < $f['avulso'] - 0.004));
            $fixas = array_values(array_filter($faixas, fn ($f) => $f['atacado'] >= $f['avulso'] - 0.004));
        @endphp
        <table class="g-taxas a-faixas">
            <thead><tr>
                <th style="width:34%;"><div class="p" style="font-size:10.5pt;">Consultas pela API</div><div class="m">chamadas no mês</div></th>
                <th style="width:16%;"><div class="p">Padrão</div><div class="m">1 a {{ number_format($dc['padrao'], 0, ',', '.') }}</div></th>
                <th style="width:16%;"><div class="p">Volume</div><div class="m">{{ number_format($dc['padrao'] + 1, 0, ',', '.') }} a {{ number_format($dc['volume'], 0, ',', '.') }}</div></th>
                <th class="ofer" style="width:16%;"><div class="p">Atacado</div><div class="m">a partir de {{ number_format($dc['volume'] + 1, 0, ',', '.') }}</div></th>
                <th style="width:18%;"><div class="p" style="font-size:10.5pt;">APIs</div><div class="m">neste preço</div></th>
            </tr></thead>
            <tbody>
                @foreach($escalonadas as $faixa)
                    <tr>
                        <td><span class="semi">Consultas de {{ $reais($faixa['avulso']) }}</span></td>
                        <td>{{ $reais($faixa['avulso']) }}</td>
                        <td>{{ $reais($faixa['volume']) }}</td>
                        <td class="ofer">{{ $reais($faixa['atacado']) }}</td>
                        <td class="qt">{{ $faixa['total'] }}</td>
                    </tr>
                @endforeach
                {{-- Só o que paga emolumento: a área do imóvel também tem a certidão de IPTU (preço fixo,
                     já contada na faixa acima), e com ela o "desde" saía R$ 0,33 para o cartório (30/11/2026). --}}
                @php $cart = array_filter($secoes['imoveis_registro']['apis'] ?? [], fn ($a) => $a['emolumento']); @endphp
                @if($cart !== [])
                    <tr>
                        <td><span class="semi">Registro de imóveis</span><div class="d">taxa do serviço, mais o emolumento do cartório</div></td>
                        <td>{{ $desde(min(array_column($cart, 'avulso'))) }}</td>
                        <td>{{ $desde(min(array_filter(array_column($cart, 'volume'), 'is_numeric'))) }}</td>
                        <td class="ofer">{{ $desde(min(array_filter(array_column($cart, 'atacado'), 'is_numeric'))) }}</td>
                        <td class="qt">{{ count($cart) }}</td>
                    </tr>
                @endif
            </tbody>
        </table>

        @php $dv = $volume['divisas']; @endphp
        <table class="g-taxas a-faixas" style="margin-top:10px;">
            <thead><tr>
                <th style="width:34%;"><div class="p" style="font-size:10.5pt;">Taxa de cartório</div><div class="m">atos no mês, plataforma e API somadas</div></th>
                <th style="width:16%;"><div class="p">Padrão</div><div class="m">1 a {{ $dv['padrao'] }}</div></th>
                <th style="width:16%;"><div class="p">Volume</div><div class="m">{{ $dv['padrao'] + 1 }} a {{ $dv['volume'] }}</div></th>
                <th class="ofer" style="width:16%;"><div class="p">Atacado</div><div class="m">a partir de {{ $dv['volume'] + 1 }}</div></th>
                <th style="width:18%;"><div class="p" style="font-size:10.5pt;">Mais</div><div class="m">por pedido</div></th>
            </tr></thead>
            <tbody>
                @foreach($volume['linhas'] as $linha)
                    <tr>
                        <td><span class="semi">{{ $linha['nome'] }}</span></td>
                        <td>{{ $reais($linha['padrao']) }}</td>
                        <td>{{ $reais($linha['volume']) }}</td>
                        <td class="ofer">{{ $reais($linha['atacado']) }}</td>
                        <td class="qt">emolumento</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{-- Exemplos lado a lado e "fixo / varia" numa linha: a página inteira cabe numa folha. --}}
        <table class="g-taxas a-exemplos" style="margin-top:10px;">
            <thead><tr>
                <th style="width:22%;"><div class="p" style="font-size:10.5pt;">Quanto sai no mês</div><div class="m">matrículas, só a taxa</div></th>
                <th style="width:14%;"><div class="p">Total</div></th>
                <th style="width:13%; border-right:8px solid #ffffff;"><div class="p">Média</div></th>
                <th style="width:24%;"><div class="p" style="font-size:10.5pt;">&nbsp;</div><div class="m">consultas de {{ $reais($volumeConsultas['base_033']['padrao']) }}</div></th>
                <th style="width:14%;"><div class="p">Total</div></th>
                <th style="width:13%;"><div class="p">Média</div></th>
            </tr></thead>
            <tbody>
                @foreach($exemplosVolume['cartorio'] as $k => $cart)
                    @php $cons = $exemplosVolume['consultas'][$k]; @endphp
                    <tr>
                        <td>{{ $cart['rotulo'] }}</td>
                        <td>{{ $reais($cart['total']) }}</td>
                        <td style="border-right:8px solid #ffffff;">{{ $reais($cart['media']) }}</td>
                        <td>{{ $cons['rotulo'] }}</td>
                        <td>{{ $reais($cons['total']) }}</td>
                        <td>{{ $reais($cons['media']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <p class="g-nota" style="margin-top:10px;"><b style="color:#165b3a;">O que é fixo:</b> o preço de cada consulta e a taxa de cartório em cada faixa; os valores deste guia são exatos. <b style="color:#9a5b00;">O que varia:</b> só o emolumento do registro de imóveis, que cada cartório cobra pela tabela do estado; o orçamento mostra o valor exato.</p>
        @if($fixas !== [])
            <p class="g-nota"><b>Fora das faixas, com preço fixo:</b> @foreach($fixas as $f){{ implode(', ', $f['nomes']) }}, {{ $reais($f['avulso']) }} por consulta{{ $loop->last ? '.' : '; ' }}@endforeach</p>
        @endif
        <p class="g-nota">Contas com plano da plataforma ou acordo próprio veem a sua condição no orçamento, que também diz em que faixa a conta está.</p>
    </div>
    @endif

    {{-- Catálogo completo: área, órgão, consulta. --}}
    <div class="g-secao" style="page-break-before:always;">
        <h2 class="g-h2" id="guia-catalogo">Todas as consultas</h2>
        <div class="g-regua"></div>
        <p class="g-p">Por área e por órgão. Embaixo de cada consulta, o endereço dela na API: <span class="g-code">POST /v1/consultas/</span> seguido do código cinza.@if($comPrecos) O preço comum da área vem no topo; a consulta só mostra preço quando é diferente: primeiro o da faixa Padrão e, em verde, o do Atacado.@endif</p>
        <p class="g-nota" style="margin:-2px 0 10px;">Na documentação, as consultas abertas mais recentemente aparecem como beta: funcionam em produção, com cobrança normal, e podem ganhar campos novos na resposta.</p>

        <table class="a-mapa" style="margin-bottom:18px;">
            @foreach(array_chunk($secoes, 4, true) as $linha)
                <tr>
                    @foreach($linha as $chave => $s)
                        <td class="{{ $chave === 'imoveis_registro' ? 'cart' : '' }}"><div class="n">{{ count($s['apis']) }}</div><div class="l">{{ $s['label'] }}</div></td>
                    @endforeach
                    @for($i = count($linha); $i < 4; $i++)<td style="border-top:none;"></td>@endfor
                </tr>
            @endforeach
        </table>

        @foreach($secoes as $chave => $secao)
            @php
                $cart = $chave === 'imoveis_registro';
                $foraDoPadrao = collect($secao['grupos'])->flatMap(fn ($g) => $g['apis'])->contains(fn ($a) => ! $a['no_padrao']);
                // Área curta vai inteira para a página seguinte, em vez de deixar o título no pé.
                $inteira = count($secao['grupos']) <= 4 && count($secao['apis']) <= 8;
            @endphp
            {{-- Título da área e o primeiro órgão num bloco só: o título nunca fica sozinho no pé
                 da página. Área curta vai inteira. --}}
            <div style="page-break-inside:avoid;">
                <table class="a-area-cab{{ $cart ? ' cart' : '' }}"><tr>
                    <td class="t">{{ $secao['label'] }}</td>
                    <td class="c">{{ count($secao['apis']) }} {{ $plural(count($secao['apis']), 'consulta', 'consultas') }}, {{ count($secao['grupos']) }} {{ $plural(count($secao['grupos']), 'origem', 'origens') }}</td>
                </tr></table>
                @if($comPrecos && $secao['padrao'])
                    <div class="a-area-preco">Preço de cada consulta: <span class="v">{{ $reais($secao['padrao']['avulso']) }}</span> na faixa Padrão, <span class="i">{{ $reais($secao['padrao']['atacado']) }}</span> no Atacado{{ $foraDoPadrao ? '; a consulta com preço próprio mostra o dela' : '' }}.</div>
                @elseif($comPrecos && $cart)
                    <div class="a-area-preco">Taxa do serviço, da faixa <span class="v">Padrão</span> ao <span class="i">Atacado</span>, mais o emolumento do cartório, que varia por cartório e estado.</div>
                @endif
                <table class="a-cat">
                    @foreach($inteira ? $secao['grupos'] : array_slice($secao['grupos'], 0, 1) as $g)
                        @include('api_docs.partials.guia._orgao-linha')
                    @endforeach
                </table>
            </div>
            @if(! $inteira)
                <table class="a-cat">
                    @foreach(array_slice($secao['grupos'], 1) as $g)
                        @include('api_docs.partials.guia._orgao-linha')
                    @endforeach
                </table>
            @endif
            <div style="height:16px;"></div>
        @endforeach
    </div>

    {{-- Registro de imóveis em detalhe: a cadeia e a cobertura por estado. --}}
    <div class="g-secao" style="page-break-before:always;">
        <h2 class="g-h2" id="guia-imoveis">Registro de imóveis em detalhe</h2>
        <div class="g-regua"></div>
        <p class="g-p">As consultas de cartório encadeiam: a Pesquisa Prévia acha o imóvel pelo CPF ou CNPJ e devolve exatamente os dados que a visualização e a certidão pedem.</p>
        @include('api_docs.partials.guia._cadeia')
    </div>
    @include('api_docs.partials.guia._cobertura-uf')

    {{-- Integração. --}}
    <div class="g-secao" style="page-break-before:always;">
        <h2 class="g-h2" id="guia-integrar">Como integrar</h2>
        <div class="g-regua"></div>
        <table class="g-passo">
            <tr><td class="n">1</td><td><span class="semi">Crie o token</span> na sua conta, em API: com acesso a todas as consultas ou só às que vai usar. Guarde-o no servidor da sua aplicação; ele vai no cabeçalho <span class="g-code">Authorization: Bearer</span>.</td></tr>
            <tr><td class="n">2</td><td><span class="semi">Peça o orçamento</span>: <span class="g-code">POST /v1/orcamento/{consulta}</span>. Mostra disponibilidade e preço exato, sem cobrar.</td></tr>
            <tr><td class="n">3</td><td><span class="semi">Faça o pedido</span>: <span class="g-code">POST /v1/consultas/{consulta}</span>. A resposta traz o protocolo.</td></tr>
            <tr><td class="n">4</td><td><span class="semi">Acompanhe</span>: <span class="g-code">GET /v1/consultas/{protocolo}</span> no intervalo indicado na resposta, ou receba o webhook. Acompanhar não cobra.</td></tr>
            <tr><td class="n">5</td><td><span class="semi">Baixe o documento</span>, quando houver: <span class="g-code">GET /v1/consultas/{protocolo}/documento</span>, pelo nosso link, que não expira.</td></tr>
        </table>

        <p class="g-p" style="margin-top:12px;"><span class="semi">Exemplo de pedido</span>, Certidão Negativa de Débitos Trabalhistas:</p>
<div class="g-bloco-code">curl -X POST https://{{ $base }}/v1/consultas/cndt \
  -H "Authorization: Bearer SEU_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"cpf_cnpj": "CPF ou CNPJ consultado"}'</div>
        <p class="g-nota">Todas as consultas seguem esse padrão; muda o endereço e os campos de cada uma. Campos, respostas e códigos de cada consulta estão em {{ $base }}/docs.</p>
        <p class="g-nota">Limites: {{ $limites['por_token'] }} requisições por minuto por token e {{ $limites['em_voo_conta'] }} consultas em execução ao mesmo tempo por conta. Acima das requisições por minuto a API responde HTTP 429; acima das consultas em execução, a consulta é aceita e espera a vez, sem erro.</p>
    </div>

    {{-- Cobrança e dúvidas: a regra é a da tabela de códigos do guia web (/guia). --}}
    <div class="g-secao" style="margin-top:8px; page-break-inside:avoid;">
        <h2 class="g-h2" id="guia-cobranca">Quando cobra e quando não cobra</h2>
        <div class="g-regua"></div>
        <table class="g-regra">
            <tr><td class="q">Orçamento e acompanhamento</td><td>Nunca cobram.</td></tr>
            <tr><td class="q">Pedido recusado na entrada</td><td>Token inválido, consulta fora do token, dados inválidos, falta de saldo ou limite atingido: a API recusa na hora, sem cobrança.</td></tr>
            <tr><td class="q">A origem respondeu</td><td>Cobra, com ou sem ocorrência. "Nada consta" é resultado: a origem foi consultada e respondeu.</td></tr>
            <tr><td class="q">Origem fora do ar ou falha nossa</td><td>Não cobra: o valor volta ao saldo automaticamente.</td></tr>
            <tr><td class="q">Ato feito no cartório</td><td>É definitivo: o cartório não devolve emolumento de ato emitido. Pedido igual da mesma matrícula em menos de {{ $limites['janela_matricula_dias'] }} dias é barrado.</td></tr>
        </table>
        <p class="g-nota">Toda resposta traz se foi cobrada e o valor cobrado. Concilie por esses dois campos.</p>
    </div>

    <div class="g-final" id="guia-faq">
        <h2 class="g-h2">Antes da primeira consulta</h2>
        <div class="g-regua"></div>
        <p class="g-final-intro">Escolha a certidão ou consulta que pretende integrar e confira se o órgão atende a localidade do seu cliente.</p>

        <div class="g-final-doc">
            <div class="semi">Documentação dos endpoints</div>
            <p>Veja a cobertura, os campos obrigatórios e exemplos de requisição e resposta.</p>
            <a href="https://{{ $base }}/docs">{{ $base }}/docs</a>
        </div>

        <h3>Perguntas frequentes</h3>
        <dl>
            <dt>Posso testar antes de contratar?</dt>
            <dd>Consulte a equipe sobre o período de teste. Com o acesso liberado, você já pode verificar o token e pedir um orçamento sem custo.</dd>
            <dt>Preciso de um token para cada consulta?</dt>
            <dd>Um mesmo token pode autorizar várias consultas. Na criação, selecione as que sua aplicação precisa usar.</dd>
            <dt>Quando o resultado fica pronto?</dt>
            <dd>Muitas consultas retornam em segundos ou minutos. Quando a emissão depende do órgão, use o protocolo para acompanhar o pedido.</dd>
            <dt>Uma resposta “nada consta” é cobrada?</dt>
            <dd>Sim. A cobrança ocorre quando a origem responde, inclusive quando confirma a ausência de registros.</dd>
        </dl>
        @include('api_docs.partials.guia._contato')
    </div>
