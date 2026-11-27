{{-- Guia das APIs OficialData (27/11/2026): todas as APIs abertas, por família, com preço. Material
     para o integrador ler e repassar. Mesmo desenho do guia de cartório (parciais em
     `api_docs/partials/guia`). Dados de `App\Services\Api\GuiaApisPdf`: nenhum número digitado
     aqui. Texto lido por cliente: sem travessão. A execução do cartório não é citada. --}}
@extends('reports.layout')

@php
    $reais = fn ($valor) => 'R$ '.number_format((float) $valor, 2, ',', '.');
    $reaisCurto = fn ($valor) => fmod((float) $valor, 1.0) === 0.0 ? 'R$ '.number_format((float) $valor, 0, ',', '.') : $reais($valor);
    $temCadeia = isset($servicos['registradores_cadeia_dominial']);
    $ufsAtendidas = count(array_filter($cobertura, fn ($c) => $c['previa'] !== null || $c['matricula'] !== null || $c['certidao'] !== null));
    $comPrecos = true;
    $metaCapa = array_filter([
        'Data' => $hoje,
        'Catálogo' => $totalApis.' consultas por API',
        'Famílias' => count($secoes).' áreas',
        'Documentação' => $base.'/docs',
        'Contato' => $email,
    ]);
@endphp

@section('titulo', 'Guia das APIs OficialData')
@section('rodape_emissor', 'OficialData')
@section('rodape_conteudo')
    @include('api_docs.partials.guia._rodape')
@endsection
@section('cabecalho')
    @include('api_docs.partials.guia._cabecalho', ['tituloGuia' => 'Guia das APIs OficialData'])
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
    /* Mapa do catálogo: o número de cada família é o elemento forte da abertura. */
    .a-mapa { width:100%; border-collapse:collapse; margin:4px 0 6px; }
    .a-mapa td { width:25%; vertical-align:top; padding:9px 10px 10px 0; border-top:2pt solid #12304f; }
    .a-mapa td.cart { border-top-color:#165b3a; }
    .a-mapa .n { font-family:'InterXB','Inter',sans-serif; font-size:24pt; line-height:1; color:#12304f; }
    .a-mapa td.cart .n { color:#165b3a; }
    .a-mapa .l { font-size:9.5pt; color:#334155; line-height:1.35; margin-top:5px; }

    /* Catálogo completo: uma tabela por família. */
    .a-fam { margin:0 0 16px; }
    .a-fam.a-junta { page-break-inside:avoid; }
    .a-fam-cab { page-break-after:avoid; }
    .a-fam-cab { width:100%; border-collapse:collapse; border-bottom:1.2pt solid #0f1a29; margin-bottom:2px; }
    .a-fam-cab td { padding:0 0 4px; vertical-align:baseline; }
    .a-fam-cab .t { font-family:'InterXB','Inter',sans-serif; font-size:13pt; color:#0f1a29; }
    .a-fam-cab .c { text-align:right; font-size:9pt; color:#5b6676; white-space:nowrap; }
    .a-lista { width:100%; border-collapse:collapse; }
    .a-lista th { font-family:'InterSemi','Inter',sans-serif; font-weight:normal; font-size:8.5pt; color:#5b6676; text-align:right; padding:3px 0 3px 8px; }
    .a-lista th:first-child { text-align:left; padding-left:0; }
    .a-lista td { padding:3px 0 3px 8px; border-bottom:0.5pt solid #e7ebf0; vertical-align:top; font-size:9.5pt; color:#0f1a29; text-align:right; white-space:nowrap; }
    .a-lista td:first-child { text-align:left; padding-left:0; white-space:normal; }
    .a-lista tr { page-break-inside:avoid; }
    .a-slug { font-family:'DejaVu Sans Mono', monospace; font-size:7.5pt; color:#7a8595; }
    .a-lista td.int { color:#165b3a; font-family:'InterSemi','Inter',sans-serif; }
    .a-lista .em { font-size:8pt; color:#9a5b00; }
    .a-beta { font-family:'InterSemi','Inter',sans-serif; font-size:8pt; color:#9a5b00; }

    .a-faixas td.qt { color:#5b6676; font-size:10pt; }
</style>
@endpush

@section('conteudo')

    {{-- Abertura: o que é e o tamanho do catálogo. --}}
    <h1 class="g-h1">Consultas oficiais no seu sistema, com uma integração só.</h1>
    <p class="g-lead">A OficialData consulta cartórios, tribunais, Receita, Fazendas estaduais e outros órgãos públicos e devolve o resultado por API, no mesmo formato para todas as fontes. Você envia os dados; nós fazemos a consulta na origem, cobramos uma vez e guardamos o documento para você baixar quando quiser.</p>

    @php
        $familias = array_map(fn ($s) => ['label' => $s['label'], 'n' => count($s['apis'])], $secoes);
        $linhasMapa = array_chunk($familias, 4, true);
    @endphp
    <table class="a-mapa">
        @foreach($linhasMapa as $linha)
            <tr>
                @foreach($linha as $chave => $f)
                    <td class="{{ $chave === 'imoveis_registro' ? 'cart' : '' }}"><div class="n">{{ $f['n'] }}</div><div class="l">{{ $f['label'] }}</div></td>
                @endforeach
                @for($i = count($linha); $i < 4; $i++)
                    <td style="border-top:none;"></td>
                @endfor
            </tr>
        @endforeach
    </table>
    <p class="g-nota">{{ $totalApis }} consultas abertas hoje. A lista completa, com o preço de cada uma, começa na página 4.</p>

    <div class="g-secao" style="margin-top:18px;">
        <h2 class="g-h2">O que você ganha</h2>
        <div class="g-regua"></div>
        <table class="g-ganhos">
            <tr><td class="q">Um contrato, todas as fontes</td><td>O mesmo token, o mesmo formato de pedido e de resposta em todas as consultas, sem cadastro em cada portal.</td></tr>
            <tr><td class="q">Preço antes de pedir</td><td>O orçamento da API é gratuito e mostra o valor exato antes de qualquer cobrança.</td></tr>
            <tr><td class="q">Documento guardado</td><td>Certidões e comprovantes ficam arquivados conosco e são baixados pelo nosso link, que não expira.</td></tr>
            <tr><td class="q">Cobrança clara</td><td>Toda resposta diz se foi cobrada e quanto. Origem fora do ar não é cobrada.</td></tr>
            <tr><td class="q">Aviso quando termina</td><td>Acompanhe pelo protocolo ou receba um webhook quando a consulta estiver pronta.</td></tr>
        </table>
    </div>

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

    {{-- Catálogo completo, por família. --}}
    <div class="g-secao" style="page-break-before:always;">
        <h2 class="g-h2">Todas as consultas</h2>
        <div class="g-regua"></div>
        <p class="g-p">Em cada linha, o nome da consulta e o endereço dela na API (<span class="g-code">POST /v1/consultas/</span> seguido do código cinza).</p>
        <p class="g-nota" style="margin-top:-4px;">Na documentação, as consultas abertas mais recentemente aparecem como beta: funcionam em produção, com cobrança normal, e podem ganhar campos novos na resposta.</p>

        @foreach($secoes as $chave => $secao)
            <div class="a-fam{{ count($secao['apis']) <= 10 ? ' a-junta' : '' }}">
                <table class="a-fam-cab"><tr>
                    <td class="t">{{ $secao['label'] }}</td>
                    <td class="c">{{ count($secao['apis']) }} {{ count($secao['apis']) === 1 ? 'consulta' : 'consultas' }}</td>
                </tr></table>
                <table class="a-lista">
                    <thead><tr>
                        <th style="width:68%;">Consulta</th>
                        <th style="width:16%;">Avulso</th>
                        <th style="width:16%;">Integrador</th>
                    </tr></thead>
                    <tbody>
                        @foreach($secao['apis'] as $api)
                            <tr>
                                <td>{{ $api['nome'] }}<br><span class="a-slug">{{ $api['slug'] }}</span></td>
                                <td>
                                    @if($api['avulso'] === null)-
                                    @else{{ $api['a_partir'] ? 'desde ' : '' }}{{ $reais($api['avulso']) }}@endif
                                    @if($api['emolumento'])<br><span class="em">+ emolumento</span>@endif
                                </td>
                                <td class="int">
                                    @if($api['assinante'] === null)-
                                    @else{{ $reais($api['assinante']) }}@endif
                                    @if($api['emolumento'])<br><span class="em">+ emolumento</span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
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
    <div class="g-secao" style="page-break-before:always;">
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

    <div class="g-secao g-faq">
        <h2 class="g-h2">Perguntas frequentes</h2>
        <div class="g-regua"></div>
        <div class="q">Preciso de um token para cada consulta?</div>
        <div class="a">Não. Um token pode acessar todas as consultas abertas, ou só as que você escolher.</div>
        <div class="q">Quanto tempo leva uma consulta?</div>
        <div class="a">A maioria responde em segundos ou minutos. Algumas certidões saem em duas etapas ou dependem do prazo do órgão; a resposta avisa e o protocolo acompanha até o fim.</div>
        <div class="q">"Nada consta" é cobrado?</div>
        <div class="a">Sim. A origem foi consultada e respondeu; para certidões, o documento negativo é justamente o que se precisa.</div>
        <div class="q">Consultas novas entram na mesma integração?</div>
        <div class="a">Sim. Uma consulta aberta depois usa o mesmo token e o mesmo formato; basta chamar o novo endereço.</div>
    </div>

    <div class="g-secao" style="page-break-inside:avoid;">
        @include('api_docs.partials.guia._contato')
    </div>

@endsection
