{{-- Guia das APIs OficialData: o PDF CANÔNICO da API (28/11/2026; substituiu a proposta e o guia de
     cartório). Todas as APIs abertas, por área e por órgão, com a logo oficial de cada órgão. Com
     `$comPrecos = false` sai a cópia sem valores, para o parceiro que revende. Dados de
     `App\Services\Api\GuiaApisPdf`: nenhum número digitado aqui. Texto lido por cliente: sem
     travessão. A execução do cartório não é citada. --}}
@extends('reports.layout')

@php
    $reais = fn ($valor) => 'R$ '.number_format((float) $valor, 2, ',', '.');
    $reaisCurto = fn ($valor) => fmod((float) $valor, 1.0) === 0.0 ? 'R$ '.number_format((float) $valor, 0, ',', '.') : $reais($valor);
    $temCadeia = isset($servicos['registradores_cadeia_dominial']);
    $ufsAtendidas = count(array_filter($cobertura, fn ($c) => $c['previa'] !== null || $c['matricula'] !== null || $c['certidao'] !== null));
    $tituloGuia = 'Guia das APIs OficialData';
    $metaCapa = array_filter([
        'Data' => $hoje,
        'Catálogo' => $totalApis.' consultas por API',
        'Origens' => count($orgaos).' órgãos e tribunais',
        'Documentação' => $base.'/docs',
        'Contato' => $email,
    ]);
    // Placa do órgão sem logo (multi-origem: Fazendas estaduais, prefeituras): iniciais do nome.
    $iniciais = fn (string $nome) => mb_strtoupper(implode('', array_map(
        fn ($p) => mb_substr($p, 0, 1),
        array_slice(array_values(array_filter(preg_split('/\s+/u', $nome), fn ($p) => mb_strlen($p) > 2)), 0, 3),
    )));
    $plural = fn (int $n, string $um, string $varios) => $n === 1 ? $um : $varios;
@endphp

@section('titulo', $tituloGuia)
@section('rodape_emissor', 'OficialData')
@section('rodape_conteudo')
    @include('api_docs.partials.guia._rodape')
@endsection
@section('cabecalho')
    @include('api_docs.partials.guia._cabecalho', ['tituloGuia' => $tituloGuia])
@endsection

@section('capa')
    @include('reports.partials._capa-parecer', [
        'eyebrow' => 'GUIA DE INTEGRAÇÃO',
        'nome' => 'APIs OficialData',
        'documento' => null,
        'selo' => ['rotulo' => 'CONSULTAS OFICIAIS', 'valor' => $totalApis.' APIs'],
        'meta' => $metaCapa,
    ])
@endsection

@push('estilos')
@include('api_docs.partials.guia._estilos')
<style>
    /* Mosaico de origens: as marcas oficiais são o elemento forte da abertura. */
    .a-origens { width:100%; border-collapse:collapse; margin:6px 0 4px; }
    .a-origens td { width:10%; text-align:center; vertical-align:top; padding:6px 1px 5px; border-bottom:0.5pt solid #e7ebf0; }
    .a-origens img { width:28px; height:28px; }
    .a-origens .s { font-family:'InterSemi','Inter',sans-serif; font-size:7.5pt; color:#334155; margin-top:3px; line-height:1.15; }

    /* O que você ganha: grade de três colunas, título e frase. */
    .a-ganhos { width:100%; border-collapse:collapse; margin-top:2px; }
    .a-ganhos td { width:33.3%; vertical-align:top; padding:6px 12px 7px 0; border-bottom:0.5pt solid #e2e8f0; font-size:9pt; line-height:1.4; color:#334155; }
    .a-ganhos td.fim { padding-right:0; }
    .a-ganhos .t { font-family:'InterSemi','Inter',sans-serif; font-size:10pt; color:#0f1a29; margin-bottom:1px; }

    /* Áreas: número grande e rótulo, em uma faixa (índice do catálogo). */
    .a-mapa { width:100%; border-collapse:collapse; margin:4px 0 2px; }
    .a-mapa td { width:25%; vertical-align:top; padding:8px 10px 9px 0; border-top:2pt solid #12304f; }
    .a-mapa td.cart { border-top-color:#165b3a; }
    .a-mapa .n { font-family:'InterXB','Inter',sans-serif; font-size:20pt; line-height:1; color:#12304f; }
    .a-mapa td.cart .n { color:#165b3a; }
    .a-mapa .l { font-size:9pt; color:#334155; line-height:1.35; margin-top:4px; }

    /* Catálogo: uma linha por órgão (logo, nome, consultas em duas colunas). */
    .a-cat { width:100%; border-collapse:collapse; }
    .a-area-cab { width:100%; border-collapse:collapse; border-bottom:1.6pt solid #12304f; }
    .a-area-cab.cart { border-bottom-color:#165b3a; }
    .a-area-cab td { padding:6px 0 4px; vertical-align:baseline; }
    .a-area-cab .t { font-family:'InterXB','Inter',sans-serif; font-size:14pt; color:#0f1a29; }
    .a-area-cab .c { text-align:right; font-size:9pt; color:#5b6676; white-space:nowrap; }
    .a-area-preco { font-size:9pt; color:#5b6676; padding:4px 0 2px; }
    .a-area-preco .v { font-family:'InterSemi','Inter',sans-serif; color:#0f1a29; }
    .a-area-preco .i { font-family:'InterSemi','Inter',sans-serif; color:#165b3a; }
    .a-cat tr.org-linha { page-break-inside:avoid; }
    .a-cat tr.org-linha > td { vertical-align:top; padding:8px 0 6px; border-bottom:0.5pt solid #dfe5ec; }
    .a-cat td.lg { width:34px; padding-right:8px; }
    .a-cat td.lg img { width:30px; height:30px; }
    .a-placa { width:30px; height:30px; line-height:30px; text-align:center; background-color:#e7edf4; color:#12304f; font-family:'InterXB','Inter',sans-serif; font-size:8pt; }
    .a-cat td.org { width:22%; padding-right:14px; }
    .a-cat td.org .s { font-family:'InterXB','Inter',sans-serif; font-size:10.5pt; color:#0f1a29; line-height:1.15; }
    .a-cat td.org .n { font-size:8pt; color:#5b6676; line-height:1.3; margin-top:2px; }
    .a-sub { width:100%; border-collapse:collapse; }
    .a-sub td { width:50%; vertical-align:top; padding:0 8px 5px 0; font-size:9pt; line-height:1.3; color:#0f1a29; }
    .a-sub .slug { font-family:'DejaVu Sans Mono', monospace; font-size:7pt; color:#7a8595; }
    .a-sub .pr { font-size:8.5pt; margin-top:1px; }
    .a-sub .av { color:#0f1a29; font-family:'InterSemi','Inter',sans-serif; }
    .a-sub .in { color:#165b3a; font-family:'InterSemi','Inter',sans-serif; padding-left:6px; }
    .a-sub .em { font-size:8pt; color:#9a5b00; padding-left:4px; }

    .a-faixas td.qt { color:#5b6676; font-size:10pt; }
</style>
@endpush

@section('conteudo')

    {{-- Abertura: o que é e de onde os dados vêm. --}}
    <h1 class="g-h1">Consultas oficiais no seu sistema, com uma integração só.</h1>
    <p class="g-lead">A OficialData consulta cartórios, tribunais, Receita, Fazendas estaduais e outros órgãos públicos e devolve o resultado por API, no mesmo formato para todas as fontes. Você envia os dados; nós fazemos a consulta na origem e guardamos o documento para você baixar quando quiser.</p>

    <h2 class="g-h2">De onde vêm os dados</h2>
    <div class="g-regua"></div>
    <p class="g-p">Cada consulta vai direto ao órgão responsável. Estes são os {{ count($orgaos) }} órgãos e tribunais atendidos hoje pela API.</p>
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
    <div class="g-secao" style="margin-top:14px; page-break-inside:avoid;">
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
    {{-- Preço e contratação. --}}
    <div class="g-secao" style="page-break-before:always;">
        <h2 class="g-h2">Quanto custa</h2>
        <div class="g-regua"></div>
        <p class="g-p">Cada consulta tem um preço fixo por pedido. No registro de imóveis, o preço é a taxa do serviço mais o emolumento do cartório.</p>

        <table class="g-taxas a-faixas">
            <thead><tr>
                <th style="width:46%;"><div class="p" style="font-size:10.5pt;">Preço por consulta</div><div class="m">a maioria das APIs está na primeira linha</div></th>
                <th style="width:18%;"><div class="p">Avulso</div><div class="m">sem mensalidade</div></th>
                <th class="ofer" style="width:18%;"><div class="p">Integrador</div><div class="m">{{ $reaisCurto($integrador['mensal']) }} por mês</div></th>
                <th style="width:18%;"><div class="p" style="font-size:10.5pt;">APIs</div><div class="m">neste preço</div></th>
            </tr></thead>
            <tbody>
                @foreach($faixas as $faixa)
                    <tr>
                        <td><span class="semi">{{ $loop->first ? 'Preço padrão' : 'Preço próprio' }}</span>@if(! $loop->first)<div class="d">{{ implode(', ', array_slice($faixa['nomes'], 0, 2)) }}{{ count($faixa['nomes']) > 2 ? ' e mais '.(count($faixa['nomes']) - 2) : '' }}</div>@endif</td>
                        <td>{{ $reais($faixa['avulso']) }}</td>
                        <td class="ofer">{{ $reais($faixa['assinante']) }}</td>
                        <td class="qt">{{ $faixa['total'] }}</td>
                    </tr>
                @endforeach
                @php $cart = $secoes['imoveis_registro']['apis'] ?? []; @endphp
                @if($cart !== [])
                    <tr>
                        <td><span class="semi">Registro de imóveis</span><div class="d">taxa do serviço, mais o emolumento do cartório</div></td>
                        <td>desde {{ $reais(min(array_column($cart, 'avulso'))) }}</td>
                        <td class="ofer">desde {{ $reais(min(array_filter(array_column($cart, 'assinante'), 'is_numeric'))) }}</td>
                        <td class="qt">{{ count($cart) }}</td>
                    </tr>
                @endif
            </tbody>
        </table>

        <table class="g-fixo" style="margin-top:10px;"><tr>
            <td style="background-color:#eef6f1; border-right:8px solid #ffffff;">
                <div class="t" style="color:#165b3a;">O que é fixo</div>
                O preço de cada consulta, a taxa de cartório e a mensalidade do Integrador. Os valores deste guia são exatos.
            </td>
            <td style="background-color:#fdf5e6;">
                <div class="t" style="color:#9a5b00;">O que varia</div>
                Só o emolumento do registro de imóveis: cada cartório cobra o seu, pela tabela do estado. O orçamento mostra o valor exato.
            </td>
        </tr></table>
        <p class="g-nota">Os pedidos usam saldo pré-pago; a mensalidade do Integrador não vira saldo. Contas com plano da plataforma ou acordo próprio veem a sua condição no orçamento.</p>

        <div style="page-break-inside:avoid;">
        <h2 class="g-h2" style="margin-top:14px;">Como contratar</h2>
        <div class="g-regua"></div>
        <table class="g-opcoes"><tr>
            <td style="border-right:8px solid #ffffff;">
                <div class="t">Avulso</div>
                <div class="v">Sem mensalidade</div>
                <div class="x">Paga o preço avulso de cada consulta. A equipe libera a API na sua conta e você recarrega o saldo quando precisar.</div>
            </td>
            <td class="dest">
                <div class="t">Integrador</div>
                <div class="v">{{ $reaisCurto($integrador['mensal']) }} por mês</div>
                <div class="x">Preço reduzido em todas as consultas e taxa de cartório até {{ $integrador['desconto_minimo'] }}% menor. Compensa para quem consulta todo dia.</div>
            </td>
        </tr></table>
        </div>
    </div>
    @endif

    {{-- Catálogo completo: área, órgão, consulta. --}}
    <div class="g-secao" style="page-break-before:always;">
        <h2 class="g-h2">Todas as consultas</h2>
        <div class="g-regua"></div>
        <p class="g-p">Por área e por órgão. Embaixo de cada consulta, o endereço dela na API: <span class="g-code">POST /v1/consultas/</span> seguido do código cinza.@if($comPrecos) O preço comum da área vem no topo; a consulta só mostra preço quando é diferente: primeiro o avulso e, em verde, o do Integrador.@endif</p>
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
                    <div class="a-area-preco">Preço de cada consulta: <span class="v">{{ $reais($secao['padrao']['avulso']) }}</span> avulso, <span class="i">{{ $reais($secao['padrao']['assinante']) }}</span> no Integrador{{ $foraDoPadrao ? '; a consulta com preço próprio mostra o dela' : '' }}.</div>
                @elseif($comPrecos && $cart)
                    <div class="a-area-preco">Taxa do serviço, <span class="v">avulso</span> e <span class="i">no Integrador</span>, mais o emolumento do cartório, que varia por cartório e estado.</div>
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
        <h2 class="g-h2">Registro de imóveis em detalhe</h2>
        <div class="g-regua"></div>
        <p class="g-p">As consultas de cartório encadeiam: a Pesquisa Prévia acha o imóvel pelo CPF ou CNPJ e devolve exatamente os dados que a visualização e a certidão pedem.</p>
        @include('api_docs.partials.guia._cadeia')
    </div>
    @include('api_docs.partials.guia._cobertura-uf')

    {{-- Integração. --}}
    <div class="g-secao" style="page-break-before:always;">
        <h2 class="g-h2">Como integrar</h2>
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
        <p class="g-nota">Limites: {{ $limites['por_token'] }} requisições por minuto por token e {{ $limites['em_voo_conta'] }} consultas em andamento ao mesmo tempo por conta. Acima disso a API responde HTTP 429, sem cobrar; repita depois do tempo indicado.</p>
    </div>

    {{-- Cobrança e dúvidas: a regra é a da tabela de códigos do guia web (/guia). --}}
    <div class="g-secao" style="margin-top:8px; page-break-inside:avoid;">
        <h2 class="g-h2">Quando cobra e quando não cobra</h2>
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

    <div class="g-secao g-faq" style="page-break-inside:avoid;">
        <h2 class="g-h2">Perguntas frequentes</h2>
        <div class="g-regua"></div>
        <div class="q">Preciso de um token para cada consulta?</div>
        <div class="a">Não. Um token pode acessar todas as consultas abertas, ou só as que você escolher.</div>
        <div class="q">Quanto tempo leva uma consulta?</div>
        <div class="a">A maioria responde em segundos ou minutos. Algumas certidões saem em duas etapas ou dependem do prazo do órgão; a resposta avisa e o protocolo acompanha até o fim.</div>
        <div class="q">"Nada consta" é cobrado?</div>
        <div class="a">Sim. A origem foi consultada e respondeu; para certidões, o documento negativo é justamente o que se precisa.</div>
        <div class="q">Posso testar antes de contratar?</div>
        <div class="a">Sim. Peça o período de teste pelo contato abaixo; o orçamento da API funciona desde o primeiro token, sem cobrar.</div>
    </div>

    <div class="g-secao" style="page-break-inside:avoid;">
        @include('api_docs.partials.guia._contato')
    </div>

@endsection
