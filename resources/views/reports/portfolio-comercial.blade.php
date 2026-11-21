@extends('reports.layout')

@php
    $reais = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $topo = $empresarial;
    $indice = [
        'visao' => 'Uma plataforma, três formas de trabalhar',
        'juridicos' => 'Planos jurídicos e empresariais',
        'investigativos' => 'Planos investigativos',
        'relatorios' => 'Relatórios e trabalho em equipe',
        'armazenamento' => 'Usuários e armazenamento',
        'api' => 'API · acesso e integração',
        'api-precos' => 'API · imóveis e preços de referência',
        'cartorios' => 'Cartórios · serviços e taxas por canal',
    ];
    if ($comBrasilSalomao) $indice = ['parceria-resumo' => 'Sua economia e as vantagens da parceria'] + $indice;
    if ($comBrasilSalomao) $indice['parceria'] = 'Condições exclusivas · Brasil Salomão';
    foreach ($secoesFontes as $id => $secao) $indice['fontes-'.$id] = $secao['titulo'];
    $indice['contato'] = 'Fale com a OficialData';
@endphp

@section('titulo', 'Portfólio de soluções')
@section('meta')
    <div>{{ $comBrasilSalomao ? 'Edição Brasil Salomão · uso reservado' : 'Edição geral' }}</div>
    @if($comCards)<div>Prévia com cards · {{ $comFontesPrivadas ? 'com fontes privadas' : 'sem fontes privadas' }}</div>@endif
    <div>{{ $hoje }}</div>
@endsection
@section('rodape_emissor', 'oficialdata.com.br')

@section('capa')
    @include('reports.partials._capa-parecer', [
        'eyebrow' => 'PORTFÓLIO DE SOLUÇÕES',
        'nome' => 'Informação para decidir com segurança',
        'documento' => 'Consultas · Monitoramento · Investigação · API',
        'selo' => $comBrasilSalomao
            ? ['rotulo' => 'BRASIL SALOMÃO · PARCERIA', 'valor' => $reais($economiaParceria['mensal']).'/mês a menos', 'resumo' => 'Plano Parceiro de '.$reais($parceiro['mensalidade']).' frente ao Empresarial de '.$reais($empresarial['mensalidade']).'.']
            : ['rotulo' => 'OFICIALDATA', 'valor' => 'Da pesquisa à decisão', 'resumo' => 'Fontes, planos e integrações em um só lugar'],
        'meta' => [
            'Edição' => $hoje,
            'Versão' => ($comBrasilSalomao ? 'Brasil Salomão' : 'Geral').($comCards ? ' · prévia com cards' : ' · planos e soluções'),
            'Para quem' => 'Advocacia, contabilidade e imobiliárias',
            'Inclui' => 'Planos jurídicos e investigativos',
            'Integração' => 'API de registro de imóveis',
            'Catálogo' => $comFontesPrivadas ? 'Fontes ordinárias e extraordinárias' : 'Sem fontes privadas',
        ],
        'conferenciaUrl' => null,
    ])
@endsection

@push('estilos')
<style>
    .port-page { page-break-before:always; }
    .port-kicker { font-family:'InterSemi'; font-size:9pt; color:#8b691b; margin-bottom:7px; letter-spacing:1px; }
    .port-title { font-size:25pt; line-height:1.13; margin-bottom:13px; }
    .port-lead { font-size:11pt; color:#526175; margin-bottom:18px; line-height:1.5; }
    .port-h { font-size:14pt; margin:18px 0 7px; page-break-after:avoid; }
    .port-p { margin:8px 0 12px; font-size:11pt; }
    .port-note { font-size:9pt; color:#526175; line-height:1.45; margin:9px 0; }
    .port-box { background-color:#f3f5f8; border-left:2.5pt solid #061122; padding:13px 15px; margin:14px 0; page-break-inside:avoid; }
    .port-gold { background-color:#fcf7e8; border-color:#c49724; }
    .port-box h3 { font-size:13pt; margin-bottom:6px; }
    .port-table { table-layout:fixed; }
    .port-table td { font-size:10pt; padding:8px 6px; vertical-align:top; line-height:1.35; }
    .port-table th { font-size:9pt; padding:7px 6px; line-height:1.3; }
    .port-table .port-money { white-space:nowrap; font-family:'InterSemi'; }
    .port-stat { table-layout:fixed; border-top:1pt solid #061122; border-bottom:.5pt solid #dce2e8; margin:16px 0; }
    .port-stat td { padding:12px 10px; vertical-align:top; width:33.3%; }
    .port-stat .n { font-family:'InterXB'; font-size:25pt; color:#061122; }
    .port-stat .l { font-size:9pt; color:#526175; }
    .port-index td { padding:6px 0; border-bottom:.5pt solid #e2e6ec; font-size:10pt; }
    .port-index a { color:#0f1a29; text-decoration:none; }
    .port-index .page { width:10%; text-align:right; font-family:'InterSemi'; color:#8b691b; }
    /* 9pt (piso de apoio em PDF): com 32+ páginas o sumário de 10pt transbordava e a trava de paginação parava a geração (2026-10-21). */
    .port-index-pages td { padding:0; font-size:9pt; line-height:1.12; }
    .port-index-pages .page { width:8%; }
    .port-group { font-family:'InterXB'; font-size:12pt; padding:13px 0 5px; border-bottom:1pt solid #061122; margin-bottom:5px; page-break-after:avoid; }
    .port-sources td { padding:5px 5px; vertical-align:middle; }
    .port-sources thead { page-break-after:avoid; }
    .port-sources .port-group-cell { padding:0; background-color:#ffffff; }
    .port-sources .port-group { margin:0 0 5px; }
    .port-sources .sigla { font-family:'InterSemi'; color:#526175; font-size:9pt; line-height:1.2; }
    .port-sources .alvo { font-size:9pt; color:#526175; }
    .port-sources .status { font-size:9pt; color:#526175; }
    .port-private { font-size:9pt; color:#7b5d21; }
    .port-code { font-family:'DejaVu Sans Mono'; font-size:9pt; }
    .port-uf td { padding:2px 6px; line-height:1.12; }
    .port-compact td { padding:5px 6px; }
    .port-sources img { width:22px; height:22px; }
    .port-steps p { padding:8px 0; border-bottom:.5pt solid #e2e6ec; font-size:10pt; }
    .pc-grid { width:100%; table-layout:fixed; border-collapse:separate; border-spacing:0; margin:3px -6px 6px; }
    .pc-slot { width:50%; padding:0 7px 14px; vertical-align:top; border:0; }
    .pc-card { padding:13px; border:0.8pt solid #d8dfe7; border-radius:9px; background-color:#ffffff; page-break-inside:avoid; line-height:1.25; }
    .pc-featured { border:1.2pt solid #c49724; background-color:#fcf8ec; }
    .pc-eyebrow { font-family:'InterSemi'; font-size:9pt; color:#785a17; letter-spacing:.6px; margin-bottom:5px; }
    .pc-name { font-size:17pt; line-height:1.15; margin-bottom:6px; }
    .pc-price { font-family:'InterXB'; font-size:26pt; color:#061122; line-height:1.1; }
    .pc-price span { font-family:'Inter'; font-size:10pt; color:#526175; }
    .pc-quota { border-top:.5pt solid #d8dfe7; margin-top:8px; padding-top:7px; margin-bottom:7px; }
    .pc-quota strong { font-family:'InterXB'; font-size:22pt; line-height:1.1; }
    .pc-quota div { display:inline; font-size:10pt; color:#526175; padding-left:5px; }
    .pc-benefits { list-style:none; margin:0; padding:0; }
    .pc-benefits li { font-size:11pt; line-height:1.2; margin-bottom:3px; padding-left:7px; border-left:1.3pt solid #c49724; }
    .pc-foot { font-size:9pt; line-height:1.3; color:#526175; border-top:.5pt solid #d8dfe7; margin-top:7px; padding-top:5px; }
    .pc-wide { height:auto; min-height:0; }
    .pc-wide-table { width:100%; table-layout:fixed; }
    .pc-wide-table td { border:0; padding:0; vertical-align:top; }
    .pc-wide-table .pc-wide-info { width:49%; padding-right:18px; }
    .pc-wide-table .pc-wide-benefits { width:51%; padding-top:6px; }
    .pc-saving { background-color:#eaf1f8; color:#17385e; padding:8px; margin:9px 0; font-size:10pt; line-height:1.35; }
    .pc-saving strong { font-family:'InterXB'; font-size:15pt; }
    .pc-discounts { width:100%; table-layout:fixed; margin:9px 0; border-collapse:collapse; }
    .pc-discounts td { border:0; vertical-align:top; padding:5px 5px 5px 0; }
    .pc-discount-number { font-family:'InterXB'; font-size:27pt; line-height:1.1; color:#17385e; }
    .pc-discount-label { font-size:10pt; line-height:1.25; color:#33475d; }
    .partner-price { font-family:'InterXB'; font-size:29pt; line-height:1.1; color:#061122; }
    .partner-price span { font-family:'Inter'; font-size:10pt; color:#526175; }
    .partner-caption { font-size:10pt; line-height:1.35; color:#526175; margin-top:5px; }
    .partner-economy { background-color:#17385e; color:#ffffff; padding:13px 15px; margin:12px 0; }
    .partner-economy .partner-caption { color:#e2edf8; }
    .partner-economy-value { font-family:'InterXB'; font-size:29pt; line-height:1.15; }
    .partner-summary { width:100%; table-layout:fixed; border-collapse:separate; border-spacing:10px 0; margin:14px -10px; }
    .partner-summary > tbody > tr > td { width:50%; padding:12px; vertical-align:top; border:.8pt solid #d8dfe7; background-color:#f8fafc; }
    .partner-summary h2 { font-size:17pt; line-height:1.2; margin:3px 0 8px; }
    .partner-summary p { font-size:11pt; line-height:1.35; margin:8px 0; }
    .partner-summary .partner-major { font-family:'InterXB'; font-size:26pt; color:#17385e; line-height:1.15; }
</style>
@endpush

@section('conteudo')
    <div class="port-kicker">GUIA DE LEITURA</div>
    <h1 class="port-title">Sumário</h1>
    <p class="port-lead">O que você encontra em cada página.</p>
    <table class="port-index port-index-pages">
        @if(isset($sumarioPaginas))
            @foreach($sumarioPaginas as $pagina => $nome)
                <tr><td><a href="#pagina-{{ $pagina }}">{{ $nome }}</a></td><td class="page">{{ $pagina }}</td></tr>
            @endforeach
        @else
            @foreach($indice as $id => $nome)
                <tr><td>{{ $nome }}</td><td class="page">—</td></tr>
            @endforeach
        @endif
    </table>
    <p class="port-note">Clique no conteúdo para abrir a página. Mensalidades e condições aparecem nos planos; o catálogo de fontes não publica preços individuais. Valores e disponibilidade devem ser conferidos antes de confirmar o pedido.</p>

    @if($comBrasilSalomao)
        <div class="port-page"></div>
        @include('reports.portfolio-comercial._parceria-resumo')
    @endif

    <div class="port-page"></div>
    <div class="port-kicker">01 · SOLUÇÕES</div>
    <h1 class="port-title" id="visao">Uma plataforma.<br>Três formas de trabalhar.</h1>
    <p class="port-lead">Conecte informações cadastrais, fiscais, judiciais e patrimoniais à sua rotina.</p>
    <div class="port-box"><h3>Advocacia</h3><p>Consulte processos e certidões, acompanhe publicações por OAB, monitore partes nos destinos elegíveis e organize relações entre pessoas, empresas e bens.</p></div>
    <div class="port-box"><h3>Contabilidade</h3><p>Importe SPED e XML, organize documentos fiscais, consulte cadastros e regularidade e use os painéis para analisar clientes e participantes.</p></div>
    <div class="port-box"><h3>Imobiliárias</h3><p>Pesquise as partes de uma negociação, localize registros de imóveis, consulte matrículas e solicite certidões conforme a cobertura de cada cartório.</p></div>
    <h2 class="port-h">Você escolhe como acessar</h2>
    <p class="port-p"><b>Plataforma web:</b> operação pela tela, com saldo em reais, consultas avulsas e benefícios de assinatura.</p>
    <p class="port-p"><b>API:</b> integração com o seu sistema, com o mesmo saldo e a mesma cota da assinatura. Uma consulta ordinária pela API gasta a cota como na tela; fora dela, é cobrada no saldo.</p>

    <div class="port-page"></div>
    <div class="port-kicker">02 · ASSINATURAS</div>
    <h1 class="port-title" id="juridicos">@if($comCards)Planos jurídicos.@else Planos jurídicos<br>e empresariais.@endif</h1>
    <p class="port-lead">Uma cota para consultas e certidões ordinárias. Mais capacidade conforme sua operação cresce.</p>
    @if($comCards)
        @include('reports.portfolio-comercial._cards', ['familia'=>'juridico'])
        <div class="port-page"></div>
        <div class="port-kicker">02 · ASSINATURAS · EMPRESARIAL</div>
        <h1 class="port-title" id="empresarial">Empresarial.</h1>
        <p class="port-lead">Capacidade para uma operação maior, com equipe e arquivos ilimitados.</p>
        @include('reports.portfolio-comercial._cards', ['familia'=>'empresarial'])
        <div class="port-box"><h3>Consultas e acompanhamento</h3><p>Uma cota de {{ $empresarial['consultas'] }} consultas ordinárias por mês, compartilhada entre consultas e certidões. Acompanhamento de {{ $empresarial['oabs'] }} OABs e {{ $empresarial['partes'] }} combinações de partes por semana, nos destinos elegíveis.</p></div>
        <div class="port-box"><h3>Equipe, arquivos e relatórios</h3><p>Usuários e armazenamento ilimitados. Inclui {{ $empresarial['essencial'] }} relatório Essencial e {{ $empresarial['completo'] }} Completo por ciclo; demais relatórios elegíveis com {{ $empresarial['desconto_relatorios'] }}% de desconto, respeitados os pisos.</p></div>
        <div class="port-page"></div>
        <div class="port-kicker">PLANOS JURÍDICOS · COMPARATIVO</div>
        <h1 class="port-title">Compare os limites.</h1>
        <p class="port-lead">Dos primeiros passos à operação empresarial, com as condições de cada plano.</p>
    @endif
    <table class="table port-table"><thead><tr>
        <th style="width:25%;">Plano / mês</th><th style="width:15%;">Ordinárias</th><th style="width:11%;">OABs</th><th style="width:14%;">Partes¹</th><th style="width:19%;">Relatórios²</th><th style="width:16%;">Desconto³</th>
    </tr></thead><tbody>
        @foreach($juridicos as $p)
            <tr><td><span class="semi">{{ $p['nome'] }}</span><br><span class="port-money">{{ $reais($p['mensal']) }}</span></td>
                <td>{{ $p['caps']['consultas_inclusas_mes'] ?? '—' }}</td>
                <td>{{ $p['caps']['oabs_monitoradas'] ?? '—' }}@if($p['codigo']==='free')<br><span class="port-note">alertas</span>@endif</td>
                <td>{{ $p['caps']['partes_inclusas'] ?? '—' }}</td>
                <td>{{ ($p['caps']['relatorios_essencial_inclusos_mes'] ?? 0) > 0 ? $p['caps']['relatorios_essencial_inclusos_mes'].' Essencial' : '—' }}</td>
                <td>{{ isset($p['caps']['desconto_relatorios_pct']) ? $p['caps']['desconto_relatorios_pct'].'%' : 'Tabela' }}</td></tr>
        @endforeach
        <tr><td><span class="semi">Empresarial</span><br><span class="port-money">{{ $reais($topo['mensalidade']) }}</span><br><span class="port-note">Sob consulta</span></td>
            <td>{{ $topo['consultas'] }}</td><td>{{ $topo['oabs'] }}</td><td>{{ $topo['partes'] }}</td><td>{{ $topo['essencial'] }} Essencial<br>{{ $topo['completo'] }} Completo</td><td>Condição própria⁴</td></tr>
    </tbody></table>
    <p class="port-note">¹ Combinação = cliente × tribunal × grau; verificação semanal, apenas nos destinos elegíveis.<br>² Por ciclo, uma UF e sem adicionais. Não cobre emolumentos nem extras.<br>³ Extras elegíveis, excedentes e relatórios adicionais, respeitados os pisos e regras da fonte.<br>⁴ Empresarial: extras a custo + {{ $reais(($topo['extraordinarias_margem_centavos'] ?? 10)/100) }} + impostos; demais relatórios com {{ $topo['desconto_relatorios'] }}% de desconto.</p>
    <div class="port-box port-gold"><h3>Uma fonte × um alvo = uma consulta</h3><p>Três fontes ordinárias para um comprador e as mesmas três para o vendedor usam seis unidades. Fontes públicas gratuitas permanecem gratuitas; pedidos de cartório são extraordinários e não gastam a cota, pagando o emolumento mais a taxa do plano.</p></div>

    <div class="port-page"></div>
    <div class="port-kicker">03 · INVESTIGAÇÃO</div>
    <h1 class="port-title" id="investigativos">Encontre pessoas.<br>Conecte informações.</h1>
    <p class="port-lead">Planos próprios para localização e consultas de crédito, com a ferramenta de investigação para organizar a pesquisa.</p>
    @if($comCards)
        @include('reports.portfolio-comercial._cards', ['familia'=>'investigativo'])
        <div class="port-page"></div>
        <div class="port-kicker">INVESTIGAÇÃO · CONDIÇÕES</div>
        <h1 class="port-title">As condições de cada plano.</h1>
        <p class="port-lead">Localização, crédito e equipe em um comparativo direto.</p>
    @endif
    <table class="table port-table"><thead><tr><th style="width:25%;">Plano</th><th style="width:18%;">Mensal</th><th style="width:23%;">Localizações</th><th style="width:16%;">Crédito / mês</th><th style="width:18%;">Desconto</th></tr></thead><tbody>
        @foreach($investigativos as $p)
            <tr><td class="semi">{{ $p['nome'] }}</td><td class="port-money">{{ $reais($p['mensal']) }}</td><td>{{ ($p['caps']['localizacao_ilimitada'] ?? false) ? 'Ilimitadas¹' : ($p['caps']['localizacao_inclusas_mes'] ?? 0).'/mês' }}</td><td>{{ $p['caps']['credito_inclusas_mes'] ?? 0 }}</td><td>{{ $p['caps']['desconto_relatorios_pct'] ?? 0 }}%</td></tr>
        @endforeach
    </tbody></table>
    <p class="port-note">¹ Uso justo de {{ collect($investigativos)->firstWhere('codigo','investigacao_ilimitado')['caps']['localizacao_teto_dia'] ?? '—' }} localizações por dia, compartilhadas pela conta; a janela renova à meia-noite de São Paulo.</p>
    <h2 class="port-h">O que entra na localização</h2>
    <p class="port-p">@if($comFontesPrivadas)Pesquisa por CPF, busca de CPF pelo nome, titular de telefone, titular de e-mail e confirmação veicular, conforme os dados e requisitos de cada fonte.@else Localizações nos serviços elegíveis e habilitados na conta, conforme os dados e requisitos de cada pesquisa.@endif As cotas são compartilhadas entre a tela de consultas e a investigação.</p>
    <div class="port-box"><h3>Equipe e contratação anual</h3>
        @foreach($investigativos as $p)<p style="margin-bottom:5px;"><b>{{ $p['nome'] }}:</b> {{ $p['assentos'] }} {{ (string)$p['assentos']==='1' ? 'usuário' : 'usuários' }} · {{ $reais($p['anual']) }}/ano.</p>@endforeach
    </div>
    <p class="port-p">O percentual de cada plano vale para extras elegíveis e relatórios adicionais, com os pisos e repasses aplicáveis. As consultas de crédito incluídas são uma cota de consultas; não representam saldo em reais.</p>
    <p class="port-note">Base do Gratuito: sem cota jurídica de ordinárias e sem saldo mensal incluído. @if($comFontesPrivadas)Bases privadas são identificadas no inventário.@endif A pesquisa e o uso dos dados devem respeitar a finalidade declarada.</p>

    <div class="port-page"></div>
    <div class="port-kicker">04 · ENTREGAS E EQUIPE</div>
    <h1 class="port-title" id="relatorios">Da consulta ao relatório.</h1>
    <p class="port-lead">Reúna achados, documentos e lacunas da pesquisa em um material para análise.</p>
    <table class="table port-table port-compact"><thead><tr><th style="width:32%;">Relatório</th><th style="width:18%;">Base avulsa</th><th style="width:50%;">Aplicação</th></tr></thead><tbody>
        @foreach($relatorios as $r)<tr><td class="semi">{{ $r['nome'] }}</td><td class="port-money">{{ $reais($r['preco']) }}</td><td>{{ $r['texto'] }}</td></tr>@endforeach
    </tbody></table>
    <p class="port-note">Preços-base sem desconto. UFs, pessoas e empresas adicionais, pesquisas registrais e emolumentos podem alterar o total. Liberação dos relatórios conforme o produto e a conta; novos formatos podem exigir atendimento assistido.</p>
    <div class="port-page"></div>
    <div class="port-kicker">EQUIPE E ARQUIVOS</div>
    <h1 class="port-title" id="armazenamento">Usuários e armazenamento.</h1>
    <p class="port-lead">Os limites de todos os planos, em um só lugar. Os membros compartilham os benefícios e o espaço da conta responsável.</p>
    <table class="table port-table port-compact"><thead><tr><th style="width:54%;">Plano</th><th style="width:22%;">Usuários</th><th style="width:24%;">Arquivos</th></tr></thead><tbody>
        @foreach($limitesArquivos as $p)<tr><td>{{ $p['nome'] }}</td><td>{{ $p['usuarios'] }}</td><td>{{ $p['arquivos'] }}</td></tr>@endforeach
    </tbody></table>
    <div class="port-box"><h3>Empresarial · {{ $reais($empresarial['mensalidade']) }}/mês</h3><p>Usuários e armazenamento de arquivos ilimitados.@if($comBrasilSalomao) O Plano Parceiro mantém esses mesmos benefícios, na condição exclusiva do Brasil Salomão.@endif</p></div>
    <p class="port-note">Cálculos judiciais ilimitados nos planos jurídicos pagos; cálculos tributários a partir do Profissional. O acesso à API depende só da liberação da conta pela nossa equipe, com ou sem plano.</p>

    <div class="port-page"></div>
    <div class="port-kicker">05 · INTEGRAÇÃO</div>
    <h1 class="port-title" id="api">Sua operação.<br>Dentro do seu sistema.</h1>
    <p class="port-lead">As consultas que já respondem por API, com o mesmo saldo e a mesma cota da plataforma.</p>
    <div class="port-box port-gold"><h3>Acesso</h3><p>A nossa equipe libera a API conta a conta, com ou sem plano. Depois disso, um token chama todas as APIs abertas.</p></div>
    <table class="table port-table port-compact"><thead><tr><th style="width:46%;">API aberta</th><th style="width:30%;">Identificador</th><th class="right" style="width:24%;">Por consulta</th></tr></thead><tbody>
        @foreach($apisAbertas as $a)<tr><td>{{ $a['nome'] }}</td><td><span class="port-code">{{ $a['slug'] }}</span></td><td class="port-money right">
            @if ($a['minimo'] === null) Sob orçamento
            @elseif ($a['repasse'] || $a['minimo'] !== $a['maximo']) A partir de {{ $reais($a['minimo']) }}
            @else {{ $reais($a['minimo']) }}
            @endif
        </td></tr>@endforeach
    </tbody></table>
    <p class="port-note">Preços de tabela do canal API. Assinantes: consulta ordinária gasta 1 da cota, também pela API. Cartórios somam emolumento, que varia por UF e cartório. Preço padrão de {{ $reais($precoApiPadrao) }} por consulta, com valor próprio onde a operação é maior. Acordos da conta prevalecem.</p>
    <div class="port-steps">
        <p><b>1 · Emita seu token</b> na conta liberada. Ele vale para todas as APIs abertas.</p>
        <p><b>2 · Consulte o orçamento</b><br><span class="port-code">POST /v1/orcamento/{serviço}</span><br>Preço e disponibilidade para os dados do pedido, sem executar nem cobrar a consulta.</p>
        <p><b>3 · Faça o pedido</b><br><span class="port-code">POST /v1/consultas/{serviço}</span><br>Envie token e dados; cada POST inicia uma nova consulta. Guarde o protocolo e acompanhe por GET.</p>
        <p><b>4 · Acompanhe a entrega</b><br><span class="port-code">GET /v1/consultas/{protocolo}</span><br>O acompanhamento não gera uma nova cobrança. Inteiro teor depende da emissão pelo cartório.</p>
    </div>
    <p class="port-note">Limites atuais: {{ $limites['por_token'] }} requisições/min por token, {{ $limites['por_conta'] }} por conta e {{ $limites['em_voo_conta'] }} consultas em andamento por conta. São limites de uso; a vazão e o prazo dependem da origem. </p>
    <p class="port-p"><b>Documentação:</b> <a href="{{ $base }}/docs">{{ $base }}/docs</a></p>
    <p class="port-note">Outras integrações em preparação, inclusive fontes judiciais, seguem contratação e validação específicas. A presença de uma fonte no catálogo web não garante um endpoint de execução por API.</p>

    <div class="port-page"></div>
    <div class="port-kicker">06 · API DE IMÓVEIS</div>
    <h1 class="port-title" id="api-precos">Preços por estado.</h1>
    <p class="port-lead">Valores padrão do canal API. Matrícula e inteiro teor indicam o menor valor medido na UF; o preço varia por município e cartório.</p>
    <table class="table port-table port-uf"><thead><tr><th style="width:10%;">UF</th><th class="right" style="width:30%;">Pesquisa Prévia</th><th class="right" style="width:30%;">Matrícula desde</th><th class="right" style="width:30%;">Inteiro teor desde</th></tr></thead><tbody>
        @foreach(array_keys($documentos[0]['referencias']) as $uf)<tr><td class="semi">{{ $uf }}</td><td class="right">{{ isset($previa[$uf]) ? $reais($previa[$uf]) : 'Indisponível' }}</td>@foreach($documentos as $d)<td class="right">{{ $d['referencias'][$uf]['desde'] === null ? 'Sob orçamento' : $reais($d['referencias'][$uf]['desde']) }}</td>@endforeach</tr>@endforeach
    </tbody></table>
    <p class="port-note">Referências locais de emolumentos medidas até {{ $documentos[0]['medidoAte'] ?? '—' }}. Incluem taxa padrão da API e execução aplicável. “Sob orçamento” significa ausência de medição de referência; não comprova disponibilidade. O orçamento da conta prevalece.</p>

    <div class="port-page"></div>
    <div class="port-kicker">07 · REGISTRO DE IMÓVEIS</div>
    <h1 class="port-title" id="cartorios">Cartórios têm<br>uma trilha própria.</h1>
    <p class="port-lead">Emolumento do cartório + taxa do serviço + execução aplicável. Pedidos de cartório são extraordinários — não consomem a cota do plano. Com assinatura, a taxa cai para {{ \App\Support\Consultas\PrecoOnr::textoTaxasNaCota() }} (pesquisa prévia, visualização e inteiro teor), sem execução.</p>
    <table class="table port-table"><thead><tr><th style="width:48%;">Taxa por pedido</th><th style="width:26%;">API padrão</th><th style="width:26%;">Plataforma web</th></tr></thead><tbody>
        @foreach(['pesquisa_previa_bens'=>'Pesquisa Prévia','registradores_matricula'=>'Visualização de Matrícula','registradores_certidao'=>'Certidão de Inteiro Teor'] as $chave=>$nome)<tr><td>{{ $nome }}</td><td class="port-money">{{ $reais($taxasApi[$chave] ?? 0) }}</td><td class="port-money">{{ $reais($taxasTela[$chave] ?? 0) }}</td></tr>@endforeach
    </tbody></table>
    <p class="port-note">As taxas acima não são o total do pedido. Somam-se emolumentos e {{ $reais($execucao) }} de execução na matrícula e no inteiro teor, quando aplicável. Condições negociadas expressas da conta prevalecem.</p>
    <div class="port-box"><h3>Pesquisa Prévia de Bens</h3><p>Localiza registros vinculados a CPF ou CNPJ em uma UF, conforme a cobertura da base. Não substitui a leitura da matrícula nem comprova, isoladamente, a titularidade atual.</p></div>
    <div class="port-box"><h3>Visualização de Matrícula</h3><p>Permite ler o conteúdo disponibilizado pelo registro de imóveis. É uma visualização para análise, sem a fé pública da certidão.</p></div>
    <div class="port-box"><h3>Certidão de Inteiro Teor</h3><p>Documento emitido pelo cartório, com fé pública e prazo próprio. A entrega é assíncrona e depende da origem.</p></div>
    <p class="port-note">A mesma matrícula só pode ser solicitada novamente após {{ $limites['janela_matricula_dias'] }} dias. Serviços, UF e cartório devem ser conferidos antes da confirmação.</p>

    @if($comBrasilSalomao)
        <div class="port-page"></div>
        <div class="port-kicker">CONDIÇÕES RESERVADAS · BRASIL SALOMÃO</div>
        <h1 class="port-title" id="parceria">Uma parceria.<br>Duas opções exclusivas.</h1>
        <p class="port-lead">Condições apresentadas ao Brasil Salomão, reunidas para comparação. A escolha e a ativação seguem o acordo da conta.</p>
        @if($comCards)
            @include('reports.portfolio-comercial._cards', ['familia'=>'parceria'])
            <div class="port-page"></div>
            <div class="port-kicker">BRASIL SALOMÃO · COMPARATIVO</div>
            <h1 class="port-title">Condições em detalhe.</h1>
            <p class="port-lead">Duas propostas para o escritório, com benefícios e limites lado a lado.</p>
        @endif
        <table class="table port-table"><thead><tr><th style="width:40%;">Benefício</th><th style="width:30%;">Escritório Especial</th><th style="width:30%;">Plano Parceiro</th></tr></thead><tbody>
            <tr><td>Mensalidade</td><td class="port-money">{{ $reais($especial['mensalidade']) }}</td><td class="port-money">{{ $reais($parceiro['mensalidade']) }}</td></tr>
            <tr><td>Ordinárias / mês</td><td>{{ $especial['consultas'] }}</td><td>{{ $parceiro['consultas'] }}</td></tr>
            <tr><td>OABs</td><td>{{ $especial['oabs'] }}</td><td>{{ $parceiro['oabs'] }}</td></tr>
            <tr><td>Partes · semanal</td><td>{{ $especial['partes'] }} combinações</td><td>{{ $parceiro['partes'] }} combinações</td></tr>
            <tr><td>Relatórios / mês</td><td>À parte</td><td>{{ $parceiro['essencial'] }} Essencial + {{ $parceiro['completo'] }} Completo</td></tr>
            <tr><td>Extras e excedentes</td><td>{{ $especial['desconto_extras'] }}% de desconto</td><td>Custo + {{ $reais($parceiro['extraordinarias_margem_centavos']/100) }} + impostos</td></tr>
            <tr><td>Relatórios adicionais</td><td>{{ $especial['desconto_relatorios'] }}% de desconto</td><td>{{ $parceiro['desconto_relatorios'] }}% de desconto</td></tr>
            <tr><td>Usuários</td><td>Ilimitados</td><td>Ilimitados</td></tr>
            <tr><td>Cálculos judiciais e tributários</td><td>Ilimitados</td><td>Ilimitados</td></tr>
            <tr><td>Emolumentos</td><td>Repasse a preço de custo</td><td>Repasse a preço de custo</td></tr>
        </tbody></table>
        <div class="port-box port-gold"><h3>O Empresarial, em uma condição de parceria</h3><p>O Parceiro reúne as mesmas cotas do Empresarial de {{ $reais($empresarial['mensalidade']) }}/mês, por {{ $reais($parceiro['mensalidade']) }}/mês. Diferença de {{ $reais($empresarial['mensalidade']-$parceiro['mensalidade']) }} por mês.</p></div>
        <p class="port-note">Escritório Especial: alternativa comercial apresentada, sem contratação automática. Descontos respeitam os pisos; relatórios incluídos cobrem uma UF, sem adicionais. API e condições por fonte dependem da liberação e do acordo vigente. Esta edição não altera assinatura, prazo ou cobrança.</p>
    @endif

    @foreach($secoesFontes as $id=>$secao)
        <div class="port-page"></div>
        <div class="port-kicker">INVENTÁRIO DE FONTES · SEM PREÇOS INDIVIDUAIS</div>
        <h1 class="port-title" id="fontes-{{ $id }}">{{ $secao['titulo'] }}.</h1>
        @if($id==='ordinarias')
            <p class="port-lead">{{ $secao['total'] }} fontes selecionáveis no momento da geração e elegíveis à cota ordinária dos planos jurídicos.</p>
            <p class="port-note">Consultas e certidões compartilham a franquia. A disponibilidade pode depender do alvo, dados obrigatórios, sistema, UF, município, horário e grau.</p>
        @elseif($id==='extraordinarias')
            <p class="port-lead">{{ $secao['total'] }} fontes selecionáveis fora da cota ordinária. Cada pedido segue o orçamento e a condição do plano ou da conta.</p>
            <p class="port-note">Os planos investigativos têm cotas próprias para localização e crédito. Pesquisa prévia, visualização de matrícula e inteiro teor são extraordinárias: não entram em cota nenhuma e pagam o emolumento mais a taxa do plano. Demais cartórios e serviços com repasses têm regras específicas.</p>
        @else
            <p class="port-lead">{{ $secao['total'] }} fontes com atendimento sob consulta, em manutenção ou em preparação. Confira o estado de cada serviço na lista.</p>
            <p class="port-note">Serviços sob consulta exigem alinhamento comercial e operacional. Fontes em preparação ou manutenção não têm promessa de liberação.</p>
        @endif
        @foreach($secao['grupos'] as $grupo)
            <table class="table port-table port-sources"><thead><tr><th style="width:10%;" class="port-group-cell"></th><th style="width:{{ $id==='pausadas' ? '51' : '70' }}%;" class="port-group-cell"><h2 class="port-group">{{ $grupo['nome'] }}</h2></th><th style="width:20%;" class="port-group-cell"></th>@if($id==='pausadas')<th style="width:19%;" class="port-group-cell"></th>@endif</tr><tr><th>Origem</th><th>Fonte / serviço</th><th>Alvo</th>@if($id==='pausadas')<th>Estado</th>@endif</tr></thead><tbody>
                @foreach($grupo['fontes'] as $f)
                    <tr><td class="sigla">@if($f['logo'])<img src="{{ $f['logo'] }}" alt="">@else{{ $f['sigla'] }}@endif</td><td>{{ $f['nome'] }}@if($f['privada'])<br><span class="port-private">Base privada</span>@endif</td><td class="alvo">{{ $f['alvos'] ?: 'Conforme fonte' }}</td>@if($id==='pausadas')<td class="status">{{ $f['estado'] }}<br>{{ $f['ordinaria'] ? 'Ordinária' : 'Extraordinária' }}</td>@endif</tr>
                @endforeach
            </tbody></table>
        @endforeach
        <p class="port-note">PF = pessoa física · PJ = pessoa jurídica. Cada linha é um serviço: fontes do mesmo órgão podem ter finalidades, sistemas e graus distintos. Uma fonte listada não representa cobertura integral do órgão nem busca nacional. Consulte o estado atualizado na plataforma.</p>
    @endforeach

    {{-- A arte e os contatos são desenhados no canvas da última página, com sangria total. --}}
    <div class="port-page"></div>
    <div id="contato" style="height:550px;"></div>
@endsection
