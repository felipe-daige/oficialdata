{{-- Proposta comercial da API no design system de PDFs (padrão parecer, `reports.layout`):
     meia-capa navy, cabeçalho/rodapé corridos, seções com régua, tabela padrão. Dados de
     `App\Services\Api\PropostaApiPdf` — nenhum número digitado aqui. --}}
@extends('reports.layout')

@php
    $reais = fn ($valor) => 'R$ '.number_format((float) $valor, 2, ',', '.');
    $ufs = array_keys($documentos[0]['referencias'] ?? []);
    $planosPorCodigo = array_column($planos, null, 'codigo');
    $planosComparacao = array_values(array_filter($planos, fn ($plano) => ! in_array($plano['codigo'], ['free', 'empresarial'], true)));
    $beneficiosPlanos = [
        'consultas' => 'Consultas e certidões / mês',
        'processos' => 'Processos acompanhados',
        'oabs' => 'OABs para consulta',
        'buscas' => 'Buscas / semana',
        'extras' => 'Extraordinárias e excedentes',
        'relatorios' => 'Relatórios incluídos / mês',
    ];
    $descricoes = [
        'pesquisa_previa_bens' => 'Localize imóveis por CPF ou CNPJ.',
        'registradores_matricula' => 'Leia titularidade, ônus e atos.',
        'registradores_certidao' => 'Documento emitido com fé pública.',
    ];
    $metaCapa = array_filter([
        'Preparado para' => $para,
        'Data' => $hoje,
        'Documentação' => preg_replace('#^https?://#', '', $base).'/guia',
        'Contato' => $email,
        'Teste' => $testeAte ? 'até '.$testeAte : null,
    ]);
@endphp

@section('titulo', 'Proposta comercial da API'.($para ? ', '.$para : ''))
@section('rodape_emissor', 'Equipe comercial')
{{-- Mesmo cabeçalho e rodapé dos guias de API (27/11/2026): sem a hora de geração e com o contato
     em toda folha, porque a proposta também é repassada. --}}
@section('rodape_conteudo')
    @include('api_docs.partials.guia._rodape', ['base' => preg_replace('#^https?://#', '', $base)])
@endsection
@section('cabecalho')
    @include('api_docs.partials.guia._cabecalho', ['tituloGuia' => 'Proposta comercial da API'.($para ? ', '.$para : '')])
@endsection

@section('capa')
    @include('reports.partials._capa-parecer', [
        'eyebrow' => 'PROPOSTA COMERCIAL',
        'nome' => 'Dados oficiais por API',
        'documento' => null,
        'selo' => ['rotulo' => 'API OFICIALDATA', 'valor' => 'Integração'],
        'meta' => $metaCapa,
    ])
@endsection

@push('estilos')
<style>
    .prop-lead { font-size:11pt; color:#334155; margin-bottom:12px; }
    .prop-comparacao-titulo { font-size:23pt; line-height:1.2; margin:4px 0 8px; }
    .prop-eyebrow { font-family:'InterSemi','Inter',sans-serif; font-size:9pt; letter-spacing:1px; color:#1e6b3a; }
    .prop-comparativo { width:100%; border-collapse:collapse; margin:12px 0 8px; line-height:1.25; }
    .prop-comparativo th { padding:10px; vertical-align:top; background:#f1f4f8; text-align:center; font-weight:normal; }
    .prop-comparativo th:first-child { background:#fff; text-align:left; vertical-align:bottom; padding-left:0; }
    .prop-comparativo .kicker { font-family:'InterSemi','Inter',sans-serif; font-size:9pt; color:#475569; line-height:1.3; }
    .prop-comparativo .plano { font-family:'InterSemi','Inter',sans-serif; font-size:13pt; margin:5px 0 8px; }
    .prop-comparativo .mensal { font-family:'InterXB','Inter',sans-serif; font-size:20pt; line-height:1.2; white-space:nowrap; }
    .prop-comparativo .periodo { font-size:9pt; margin-top:4px; color:#475569; }
    .prop-comparativo th.oferta { background:#165b3a; color:#fff; }
    .prop-comparativo th.oferta .kicker, .prop-comparativo th.oferta .periodo { color:#fff; }
    .prop-comparativo td { padding:9px 10px; border-bottom:0.5pt solid #dce3e9; text-align:center; vertical-align:middle; font-size:12pt; }
    .prop-comparativo td:first-child { padding-left:0; text-align:left; font-size:10pt; }
    .prop-comparativo .descricao { font-size:9pt; color:#475569; margin-top:3px; }
    .prop-comparativo td.oferta { background:#edf7f0; color:#165b3a; font-family:'InterSemi','Inter',sans-serif; font-size:17pt; }
    .prop-comparativo .desconto { font-size:9pt; margin-top:3px; }
    .prop-vantagens { width:100%; border-collapse:collapse; margin:10px 0; }
    .prop-vantagens td { width:50%; padding:10px; background:#f1f4f8; vertical-align:top; }
    .prop-vantagens .numero { font-family:'InterXB','Inter',sans-serif; font-size:22pt; color:#165b3a; line-height:1.2; margin:5px 0; }
    .prop-vantagens .nota { font-size:9pt; color:#334155; }
    .prop-condicoes { border-top:0.5pt solid #dce3e9; padding-top:9px; margin-top:12px; font-size:9pt; color:#475569; }
    .prop-equilibrio { font-size:10pt; color:#334155; }
    .prop-passo { padding:6px 0; border-bottom:0.5pt solid #e2e6ec; page-break-inside:avoid; }
    .prop-passo .n { font-family:'InterXB', 'Inter', sans-serif; color:#061122; }
    .prop-code { font-family:'DejaVu Sans Mono', monospace; font-size:9pt; color:#0f1a29; }
    /* 27 UFs numa folha: linha compacta, mesma tipografia da tabela padrão. */
    .prop-uf td { padding:1.5px 4px; line-height:1.25; }
    .prop-uf th { padding:4px; }
    .prop-planos { width:100%; border-collapse:collapse; margin:10px 0 8px; }
    .prop-planos th { padding:6px 5px; vertical-align:top; text-align:center; background:#f1f4f8; font-weight:normal; }
    .prop-planos th:first-child { text-align:left; vertical-align:bottom; background:#fff; font-size:10pt; color:#475569; }
    .prop-planos .plano-nota { font-size:9pt; color:#475569; line-height:1.3; }
    .prop-planos .plano-nome { font-family:'InterSemi','Inter',sans-serif; font-size:10.5pt; color:#0f1a29; margin:3px 0; }
    .prop-planos .plano-preco { font-family:'InterXB','Inter',sans-serif; font-size:14pt; line-height:1.2; color:#0f1a29; white-space:nowrap; }
    .prop-planos th.destaque { background:#e4ecf6; }
    .prop-planos td { font-size:10pt; line-height:1.3; padding:4px 6px; vertical-align:middle; text-align:center; border-bottom:0.5pt solid #dce3e9; }
    .prop-planos td:first-child { text-align:left; color:#334155; }
    .prop-planos td.destaque { background:#edf3fa; }
    .prop-planos .numero { font-family:'InterSemi','Inter',sans-serif; font-size:12pt; color:#123765; }
    .prop-plano-faixa { width:100%; border-collapse:collapse; background:#f3f5f8; margin-top:10px; }
    .prop-plano-faixa td { padding:6px 12px; vertical-align:middle; }
    .prop-plano-faixa .nome { font-family:'InterSemi','Inter',sans-serif; font-size:12pt; line-height:1.3; color:#0f1a29; }
    .prop-plano-faixa .descricao { font-size:9pt; color:#475569; margin-top:3px; line-height:1.4; }
    .prop-plano-faixa .preco { width:138px; text-align:right; font-family:'InterXB','Inter',sans-serif; font-size:17pt; line-height:1.2; color:#123765; white-space:nowrap; }
    .prop-plano-faixa .periodo { font-family:'Inter','DejaVu Sans',sans-serif; font-size:9pt; line-height:1.3; color:#475569; }
    .prop-integrador { border-left:3pt solid #165b3a; background:#edf7f0; padding:8px 12px; margin:0 0 8px; page-break-inside:avoid; }
    .prop-integrador table { width:100%; border-collapse:collapse; }
    .prop-integrador td { padding:0; vertical-align:middle; }
    .prop-integrador .titulo { font-family:'InterSemi','Inter',sans-serif; font-size:14pt; color:#165b3a; line-height:1.25; margin:3px 0; }
    .prop-integrador .texto { font-size:9pt; color:#254b39; line-height:1.35; }
    .prop-integrador .economia { width:190px; text-align:right; padding-left:12px; }
    .prop-integrador .economia .numero { font-family:'InterSemi','Inter',sans-serif; font-size:16pt; color:#165b3a; line-height:1.25; white-space:nowrap; }
    .prop-empresarial { border:0.5pt solid #ccd8e6; margin-top:10px; background:#f8fafc; page-break-inside:avoid; }
    .prop-empresarial .cabecalho { width:100%; border-collapse:collapse; background:#12304f; }
    .prop-empresarial .cabecalho td { padding:9px 12px; vertical-align:middle; }
    .prop-empresarial .nome { font-family:'InterSemi','Inter',sans-serif; font-size:14pt; color:#fff; line-height:1.2; }
    .prop-empresarial .descricao { font-size:9pt; color:#dce7f4; line-height:1.3; margin-top:3px; }
    .prop-empresarial .preco { text-align:right; font-family:'InterXB','Inter',sans-serif; font-size:17pt; line-height:1.2; color:#fff; white-space:nowrap; }
    .prop-empresarial .periodo { font-family:'Inter','DejaVu Sans',sans-serif; font-size:9pt; line-height:1.3; color:#dce7f4; margin-top:3px; }
    .prop-empresarial .corpo { padding:10px 12px; }
    .prop-empresarial .resumo { width:100%; border-collapse:collapse; table-layout:fixed; }
    .prop-empresarial .resumo td { width:25%; vertical-align:top; padding:0 8px 0 0; }
    .prop-empresarial .valor { font-family:'InterSemi','Inter',sans-serif; font-size:18pt; color:#123765; line-height:1.2; }
    .prop-empresarial .rotulo { font-size:9pt; color:#475569; line-height:1.25; margin-top:2px; }
    .prop-empresarial .condicoes { width:100%; border-collapse:collapse; margin-top:9px; border-top:0.5pt solid #d7e1ec; }
    .prop-empresarial .condicoes td { width:50%; padding:7px 8px 0 0; vertical-align:top; }
    .prop-empresarial .condicoes .valor { font-size:10pt; }
    .prop-planos-nota { font-size:9pt; line-height:1.45; color:#475569; margin-top:10px; }
</style>
@endpush

@section('conteudo')

    {{-- Página 2: comparação única de mensalidade e taxa, com a proposta Integrador em destaque. --}}
    <div class="prop-comparacao">
        <div class="prop-eyebrow">REGISTRO DE IMÓVEIS POR API</div>
        <h2 class="prop-comparacao-titulo">Integre pagando menos.</h2>
        <p class="prop-lead">O Integrador reúne taxas reduzidas por pedido e uma mensalidade menor que a do Escritório. Compare as três formas de usar a API:</p>

        <table class="prop-comparativo">
            <thead><tr>
                <th style="width:34%;"><span class="semi">Sua mensalidade</span><div class="descricao">Taxas por pedido abaixo</div></th>
                <th style="width:22%;">
                    <div class="kicker">SEM ASSINATURA</div><div class="plano">API avulsa</div>
                    <div class="mensal">{{ $reais(0) }}</div><div class="periodo">sem mensalidade</div>
                </th>
                <th style="width:22%;">
                    <div class="kicker">PLATAFORMA + API</div><div class="plano">Escritório</div>
                    <div class="mensal">{{ $reais($comparativo['escritorio_mensal']) }}</div><div class="periodo">por mês</div>
                </th>
                <th class="oferta" style="width:22%;">
                    <div class="kicker">NOSSA PROPOSTA</div><div class="plano">Integrador</div>
                    <div class="mensal">{{ $reais($comparativo['mensal']) }}</div><div class="periodo">por mês</div>
                </th>
            </tr></thead>
            <tbody>
                @foreach($comparativo['linhas'] as $l)
                    <tr>
                        <td><span class="semi">{{ $l['nome'] }}</span><div class="descricao">{{ $descricoes[$l['chave']] }}</div></td>
                        <td>{{ $reais($l['avulso']) }}</td>
                        <td>{{ $reais($l['escritorio']) }}</td>
                        <td class="oferta">{{ $reais($l['plano']) }}<div class="desconto">{{ $l['desconto_percentual'] }}% de desconto*</div></td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table class="prop-vantagens"><tr>
            <td style="border-right:8px solid #fff;">
                <div class="semi">Menos mensalidade que o Escritório</div>
                <div class="numero">{{ $reais($comparativo['economia_mensal_escritorio']) }}<span style="font-size:11pt;">/mês</span></div>
                <div class="nota">{{ $comparativo['desconto_mensal_escritorio'] }}% a menos na assinatura para acessar as mesmas taxas de cartório.</div>
            </td>
            <td>
                <div class="semi">Menos por pedido que no avulso</div>
                <div class="numero">{{ $comparativo['desconto_minimo'] }}% a {{ $comparativo['desconto_maximo'] }}%</div>
                <div class="nota">De desconto na taxa da API.</div>
            </td>
        </tr></table>

        <p class="prop-equilibrio"><span class="semi">Quando a mensalidade se paga?</span> Pela economia nas taxas:
            {{ $comparativo['linhas'][0]['equilibrio'] ?? '-' }} pesquisas prévias,
            {{ $comparativo['linhas'][1]['equilibrio'] ?? '-' }} visualizações ou
            {{ $comparativo['linhas'][2]['equilibrio'] ?? '-' }} certidões por mês.
            Pedidos dos três serviços também podem ser combinados.</p>

        <div class="prop-condicoes">
            <p>* Desconto sobre a taxa avulsa da API. <span class="semi">Emolumento oficial repassado à parte</span>, igual nas três opções. Taxas fixas; o emolumento é estimado e varia por cartório.</p>
            <p style="margin-top:6px;">O Integrador já libera a API; no avulso, a equipe libera a conta. Cartório não usa cota. Pedidos usam saldo pré-pago; a mensalidade não vira saldo. O orçamento gratuito informa o total antes de cobrar.</p>
            @if($testeAte)
                <p style="margin-top:6px;">Período de teste autorizado até {{ $testeAte }}; o orçamento informa a condição da conta.</p>
            @endif
        </div>
    </div>

    {{-- 3. Preços por estado. --}}
    <div class="secao" style="page-break-before:always;">
        <div class="secao-header">Preço por estado <span class="meta">valores estimados</span></div>
        <div class="secao-body">
            <table class="table prop-uf">
                <thead>
                    <tr>
                        <th style="width:16%;">UF</th>
                        <th class="right" style="width:28%;">Pesquisa Prévia</th>
                        <th class="right" style="width:28%;">Matrícula desde</th>
                        <th class="right" style="width:28%;">Inteiro teor desde</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($ufs as $uf)
                        <tr>
                            <td><span class="semi">{{ $uf }}</span></td>
                            <td class="right">{{ isset($previa[$uf]) ? $reais($previa[$uf]) : 'Indisponível' }}</td>
                            @foreach ($documentos as $documento)
                                <td class="right">{{ $documento['referencias'][$uf]['desde'] === null ? 'Indisponível' : $reais($documento['referencias'][$uf]['desde']) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="small muted" style="margin-top:6px;">Estimativa do uso avulso, sem assinatura, pelo cartório de menor emolumento do estado; outro cartório pode custar mais, e o orçamento mostra o valor exato. Com o Integrador, a taxa cai para {{ $reais($comparativo['linhas'][0]['plano']) }} / {{ $reais($comparativo['linhas'][1]['plano']) }} / {{ $reais($comparativo['linhas'][2]['plano']) }}; o emolumento é o mesmo. "Indisponível": o cartório não publica o valor antes do pedido, e não vendemos sem preço fechado.</p>
        </div>
    </div>

    {{-- 4. Integração e limites. Preços e economia ficam no comparativo da página 2. --}}
    <div class="secao" style="page-break-before:always;">
        <div class="secao-header">Do orçamento à entrega</div>
        <div class="secao-body">
            <div class="prop-passo"><span class="n">1.</span> <span class="semi">Crie o token</span> na conta liberada, com acesso só aos serviços que vai usar. <span class="small muted">Guarde-o no servidor da sua aplicação.</span></div>
            <div class="prop-passo"><span class="n">2.</span> <span class="semi">Peça o orçamento</span> - <span class="prop-code">POST /v1/orcamento/{serviço}</span>: preço e disponibilidade, sem cobrar.</div>
            <div class="prop-passo"><span class="n">3.</span> <span class="semi">Faça o pedido</span> - <span class="prop-code">POST /v1/consultas/{serviço}</span>: o token e os dados do alvo bastam.</div>
            <div class="prop-passo"><span class="n">4.</span> <span class="semi">Acompanhe o protocolo</span> - <span class="prop-code">GET /v1/consultas/{protocolo}</span>: e baixe o documento pelo nosso link, que não expira. Acompanhar não cobra.</div>
        </div>
    </div>

    <div class="secao">
        <div class="secao-header">Limites</div>
        <div class="secao-body">
            <table class="table">
                <tbody>
                    <tr><td style="width:76%;">Requisições por minuto, por token</td><td class="right">{{ $limites['por_token'] }}</td></tr>
                    <tr><td>Requisições por minuto, por conta</td><td class="right">{{ $limites['por_conta'] }}</td></tr>
                    <tr><td>Consultas em andamento por conta</td><td class="right">{{ $limites['em_voo_conta'] }}</td></tr>
                    <tr><td>Consultas em andamento no total da API</td><td class="right">{{ $limites['em_voo_total'] }}</td></tr>
                </tbody>
            </table>
            <p class="small muted" style="margin-top:6px;">Acima do limite a API responde HTTP 429 com Retry-After, sem cobrar; repita depois do tempo indicado. Guia completo: {{ preg_replace('#^https?://#', '', $base) }}/guia</p>
        </div>
    </div>

    {{-- Outras APIs abertas, por família (`PropostaApiPdf::familias`). A lista completa, com o preço
         de cada consulta, está no Guia das APIs (`api:guia-pdf`). --}}
    @if ($familias !== [])
    <div class="secao" style="page-break-before:always;">
        <div class="secao-header">Outras consultas por API</div>
        <div class="secao-body">
            <p class="prop-lead" style="margin-bottom:8px;">Além do registro de imóveis, {{ array_sum(array_column($familias, 'total')) }} consultas abertas, com o mesmo token e o mesmo formato de pedido e resposta.</p>
            <table class="table">
                <thead><tr>
                    <th style="width:46%;">Família</th>
                    <th class="right" style="width:14%;">Consultas</th>
                    <th class="right" style="width:20%;">Avulso, desde</th>
                    <th class="right" style="width:20%;">Integrador, desde</th>
                </tr></thead>
                <tbody>
                    @foreach ($familias as $f)
                        <tr>
                            <td><span class="semi">{{ $f['label'] }}</span></td>
                            <td class="right">{{ $f['total'] }}</td>
                            <td class="right">{{ $f['avulso'] === null ? '-' : $reais($f['avulso']) }}</td>
                            <td class="right">{{ $f['assinante'] === null ? '-' : $reais($f['assinante']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="small muted" style="margin-top:6px;">Lista completa, com o preço de cada consulta, no Guia das APIs OficialData e em {{ preg_replace('#^https?://#', '', $base) }}/docs.</p>
        </div>
    </div>
    @endif

    {{-- 5. Planos (lidos da matriz da plataforma). --}}
    <div class="secao" style="page-break-before:always;">
        <div class="secao-header">Planos da plataforma <span class="meta">{{ preg_replace('#^https?://#', '', $site) }}/precos</span></div>
        <div class="secao-body">
            <div class="prop-integrador">
                <table><tr>
                    <td>
                        <div class="prop-eyebrow">NOSSA PROPOSTA PARA SUA API</div>
                        <div class="titulo">Integrador · {{ $reais($comparativo['mensal']) }}/mês</div>
                        <div class="texto">Mesmas taxas de cartório do Escritório.</div>
                    </td>
                    <td class="economia">
                        <div class="numero">{{ $reais($comparativo['economia_mensal_escritorio']) }}/mês a menos</div>
                        <div class="texto">frente ao Escritório de<br>{{ $reais($comparativo['escritorio_mensal']) }}/mês</div>
                    </td>
                </tr></table>
            </div>
            <p class="prop-planos-nota" style="margin-top:0;">O Integrador libera a API e não inclui as cotas jurídicas dos planos abaixo. As consultas elegíveis da franquia também podem ser usadas na API quando houver integração disponível.</p>

            @if($gratuito = $planosPorCodigo['free'] ?? null)
                <table class="prop-plano-faixa"><tr>
                    <td><div class="nome">{{ $gratuito['nome'] }}</div><div class="descricao">Avulso com saldo pré-pago · {{ implode(' · ', $gratuito['resumo']) }}</div></td>
                    <td class="preco">{{ $reais($gratuito['preco_mes']) }}<div class="periodo">sem assinatura</div></td>
                </tr></table>
            @endif

            <table class="prop-planos">
                <thead><tr>
                    <th style="width:27%;">Benefícios incluídos</th>
                    @foreach($planosComparacao as $plano)
                        <th class="{{ $plano['destaque'] ? 'destaque' : '' }}">
                            <div class="plano-nome">{{ $plano['nome'] }}</div>
                            <div class="plano-preco">{{ $reais($plano['preco_mes']) }}</div>
                            <div class="plano-nota">por mês</div>
                        </th>
                    @endforeach
                </tr></thead>
                <tbody>
                    @foreach($beneficiosPlanos as $chave => $rotulo)
                        <tr><td>{{ $rotulo }}</td>
                            @foreach($planosComparacao as $plano)
                                <td class="{{ $plano['destaque'] ? 'destaque' : '' }}"><span class="{{ is_int($plano['beneficios'][$chave]) ? 'numero' : '' }}">{{ $plano['beneficios'][$chave] ?? '-' }}</span></td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="prop-planos-nota"><span class="semi">Consulta por OAB</span> localiza a carteira; <span class="semi">acompanhamento</span> atualiza processos conhecidos. <span class="semi">Busca semanal</span> descobre processos novos por CPF/CNPJ, em tribunal e grau elegíveis. Cartórios não usam cota: emolumento e taxa à parte.</p>

            @if($empresarial = $planosPorCodigo['empresarial'] ?? null)
                <div class="prop-empresarial">
                    <table class="cabecalho"><tr>
                        <td><div class="nome">{{ $empresarial['nome'] }}</div><div class="descricao">Mais capacidade para a operação do seu escritório.</div></td>
                        <td class="preco">{{ $reais($empresarial['preco_mes']) }}<div class="periodo">por mês · sob contratação</div></td>
                    </tr></table>
                    <div class="corpo">
                        <table class="resumo"><tr>
                            @foreach(['consultas', 'processos', 'oabs', 'buscas'] as $chave)
                                <td><div class="valor">{{ $empresarial['beneficios'][$chave] ?? '-' }}</div><div class="rotulo">{{ $beneficiosPlanos[$chave] }}</div></td>
                            @endforeach
                        </tr></table>
                        <table class="condicoes"><tr>
                            @foreach(['relatorios', 'extras'] as $chave)
                                <td><div class="valor">{{ $empresarial['beneficios'][$chave] ?? '-' }}</div><div class="rotulo">{{ $beneficiosPlanos[$chave] }}</div></td>
                            @endforeach
                        </tr></table>
                    </div>
                </div>
            @endif
        </div>
    </div>

@endsection
