{{-- Proposta comercial da API no design system de PDFs (padrão parecer, `reports.layout`):
     meia-capa navy, cabeçalho/rodapé corridos, seções com régua, tabela padrão. Dados de
     `App\Services\Api\PropostaApiPdf` — nenhum número digitado aqui. --}}
@extends('reports.layout')

@php
    $reais = fn ($valor) => 'R$ '.number_format((float) $valor, 2, ',', '.');
    $minimoDocumento = fn ($doc) => collect($doc['referencias'])->pluck('desde')->filter(fn ($v) => $v !== null)->min();
    $ufs = array_keys($documentos[0]['referencias'] ?? []);
    $matricula = collect($documentos)->firstWhere('chave', 'registradores_matricula');
    $inteiroTeor = collect($documentos)->firstWhere('chave', 'registradores_certidao');
    $servicos = [
        ['nome' => 'Pesquisa Prévia de Bens', 'desde' => $previa === [] ? null : min($previa), 'chave' => 'pesquisa_previa_bens',
            'texto' => 'Imóveis de um CPF ou CNPJ num estado. Devolve matrícula, cartório e município de cada um.'],
        ['nome' => 'Visualização de Matrícula', 'desde' => $matricula ? $minimoDocumento($matricula) : null, 'chave' => 'registradores_matricula',
            'texto' => 'Conteúdo completo da matrícula — titular, ônus, penhoras, cadeia de atos. Em minutos, sem fé pública.'],
        ['nome' => 'Certidão de Inteiro Teor', 'desde' => $inteiroTeor ? $minimoDocumento($inteiroTeor) : null, 'chave' => 'registradores_certidao',
            'texto' => 'O mesmo conteúdo com fé pública, emitido pelo cartório em até cerca de 4 horas úteis.'],
    ];
    $metaCapa = array_filter([
        'Preparado para' => $para,
        'Emitido em' => $hoje,
        'Acesso' => 'Plano Profissional+ ou '.$reais($depositoMinimo).' em depósitos',
        'Teste' => $testeAte ? 'até '.$testeAte : null,
        'Documentação' => preg_replace('#^https?://#', '', $base).'/guia',
        'Contato' => $email,
    ]);
@endphp

@section('titulo', 'Proposta comercial da API'.($para ? ' — '.$para : ''))
@section('rodape_emissor', 'Equipe comercial')
@section('rodape_nota', 'Valores de referência em '.$hoje.'. O orçamento da API (gratuito) informa o preço exato de cada pedido antes de cobrar.')

@section('capa')
    @include('reports.partials._capa-parecer', [
        'eyebrow' => 'PROPOSTA COMERCIAL · API',
        'nome' => 'Documentos de imóveis para o seu sistema',
        'documento' => null,
        'selo' => $matricula && $minimoDocumento($matricula) !== null ? [
            'rotulo' => 'VISUALIZAÇÃO DE MATRÍCULA',
            'valor' => 'Desde '.$reais($minimoDocumento($matricula)),
            'resumo' => 'Emolumento do cartório + taxa, por pedido',
        ] : null,
        'meta' => $metaCapa,
    ])
@endsection

@push('estilos')
<style>
    .prop-lead { font-size:11pt; color:#334155; margin-bottom:12px; }
    .prop-servico td { padding:8px 10px 8px 0; vertical-align:top; border-bottom:0.5pt solid #e2e6ec; }
    .prop-servico .nome { font-family:'InterSemi', 'Inter', sans-serif; font-size:11pt; color:#0f1a29; }
    .prop-servico .preco { font-family:'InterXB', 'Inter', sans-serif; font-size:13pt; color:#0f1a29; text-align:right; white-space:nowrap; }
    .prop-passo { padding:6px 0; border-bottom:0.5pt solid #e2e6ec; page-break-inside:avoid; }
    .prop-passo .n { font-family:'InterXB', 'Inter', sans-serif; color:#061122; }
    .prop-code { font-family:'DejaVu Sans Mono', monospace; font-size:9pt; color:#0f1a29; }
    .prop-cert { page-break-inside:avoid; margin-bottom:8px; }
    .prop-cert-titulo { font-family:'InterSemi', 'Inter', sans-serif; font-size:10.5pt; color:#0f1a29; }
    .prop-cert-preco { float:right; font-size:9pt; color:#475569; }
    .prop-cert-itens { font-size:10pt; color:#374151; margin-top:3px; }
    .prop-caminho td { width:50%; vertical-align:top; padding:0 8px 0 0; }
    /* 27 UFs numa folha: linha compacta, mesma tipografia da tabela padrão. */
    .prop-uf td { padding:2px 4px; line-height:1.25; }
    .prop-uf th { padding:4px; }
    .prop-planos td { line-height:1.3; padding:4px; }
</style>
@endpush

@section('conteudo')

    {{-- 1. Síntese: o que a API entrega e por quanto. --}}
    <div class="pdf-sintese">
        <h2 class="pdf-sintese-titulo">Registro de imóveis por API</h2>
        @include('reports.partials._kpi-strip', ['itens' => array_map(fn ($s) => [
            'label' => $s['nome'],
            'valor' => $s['desde'] === null ? 'Sob orçamento' : 'Desde '.$reais($s['desde']),
        ], $servicos)])
        <p>Três serviços em cadeia: localizar os imóveis de uma pessoa, ler a matrícula e, quando precisar
           de fé pública, pedir a certidão. Cada pedido custa o <strong>emolumento oficial do cartório</strong>
           mais uma taxa fixa; não há mensalidade obrigatória para usar a API.</p>
    </div>

    <div class="secao">
        <div class="secao-header">Serviços</div>
        <div class="secao-body">
            <table class="prop-servico">
                @foreach ($servicos as $s)
                    <tr>
                        <td style="width:72%;"><div class="nome">{{ $s['nome'] }}</div><div class="small muted">{{ $s['texto'] }}</div></td>
                        <td class="preco">{{ $s['desde'] === null ? 'Sob orçamento' : 'Desde '.$reais($s['desde']) }}</td>
                    </tr>
                @endforeach
            </table>
            <p class="small muted" style="margin-top:6px;">Preço "desde" = menor emolumento medido no país + taxa da API
                {{ $execucao > 0 ? '+ '.$reais($execucao).' de execução (matrícula e inteiro teor)' : '' }}. A mesma matrícula só pode
                ser pedida de novo depois de {{ $limites['janela_matricula_dias'] }} dias.</p>
        </div>
    </div>

    {{-- 2. Acesso: as duas portas. --}}
    <div class="secao">
        <div class="secao-header">Como liberar o acesso</div>
        <div class="secao-body">
            <table class="prop-caminho">
                <tr>
                    <td>
                        <div class="card-slate">
                            <div class="ident-k">Pré-pago, sem mensalidade</div>
                            <div class="ident-v">{{ $reais($depositoMinimo) }} em depósitos de saldo</div>
                            <div class="small muted" style="margin-top:3px;">O saldo é seu e vai sendo usado nas próprias consultas. Bônus e créditos manuais não contam.</div>
                        </div>
                    </td>
                    <td>
                        <div class="card-slate">
                            <div class="ident-k">Assinatura</div>
                            <div class="ident-v">Plano Profissional ou superior</div>
                            <div class="small muted" style="margin-top:3px;">Os planos trazem consultas e descontos na plataforma web; a API é cobrada à parte, pela tabela da API.</div>
                        </div>
                    </td>
                </tr>
            </table>
            <p class="small muted" style="margin-top:8px;">Nos dois caminhos a conta é liberada pela nossa equipe antes do primeiro token.</p>
            @if ($testeAte)
                <div class="card-slate" style="margin-top:8px;">
                    <div class="ident-k">Período de teste</div>
                    <div class="ident-v">Até {{ $testeAte }}</div>
                    <div class="small muted" style="margin-top:3px;">Durante o teste a assinatura não é exigida. As consultas usam o saldo pré-pago, com a taxa do teste; o orçamento mostra o valor final.</div>
                </div>
            @endif
        </div>
    </div>

    {{-- 3. Preços por estado. --}}
    <div class="secao" style="page-break-before:always;">
        <div class="secao-header">Preço por estado <span class="meta">emolumentos medidos até {{ $documentos[0]['medidoAte'] ?? '—' }}</span></div>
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
                                <td class="right">{{ $documento['referencias'][$uf]['desde'] === null ? 'Sob orçamento' : $reais($documento['referencias'][$uf]['desde']) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="small muted" style="margin-top:6px;">Pesquisa Prévia: preço do estado. Matrícula e inteiro teor: menor emolumento medido no estado; o valor varia por município e cartório. "Sob orçamento": sem medição de referência.</p>
        </div>
    </div>

    {{-- 4. Integração, taxas e limites. --}}
    <div class="secao" style="page-break-before:always;">
        <div class="secao-header">Do orçamento à entrega</div>
        <div class="secao-body">
            <div class="prop-passo"><span class="n">1.</span> <span class="semi">Crie o token</span> na conta liberada, com acesso só aos serviços que vai usar. <span class="small muted">Guarde-o no servidor da sua aplicação.</span></div>
            <div class="prop-passo"><span class="n">2.</span> <span class="semi">Peça o orçamento</span> — <span class="prop-code">POST /v1/orcamento/{serviço}</span> — preço e disponibilidade, sem cobrar.</div>
            <div class="prop-passo"><span class="n">3.</span> <span class="semi">Faça o pedido</span> — <span class="prop-code">POST /v1/consultas/{serviço}</span> com o cabeçalho <span class="prop-code">Idempotency-Key</span>, que impede cobrança em dobro por {{ $limites['idempotencia_h'] }} h.</div>
            <div class="prop-passo"><span class="n">4.</span> <span class="semi">Acompanhe o protocolo</span> — <span class="prop-code">GET /v1/consultas/{protocolo}</span> — e baixe o documento pelo nosso link, que não expira. Acompanhar não cobra.</div>
        </div>
    </div>

    <div class="secao">
        <div class="secao-header">Taxa por pedido</div>
        <div class="secao-body">
            <table class="table">
                <thead><tr><th style="width:52%;">Serviço</th><th class="right" style="width:24%;">API</th><th class="right" style="width:24%;">{{ $testeAte ? 'No teste' : 'Plataforma web' }}</th></tr></thead>
                <tbody>
                    @foreach (['pesquisa_previa_bens' => 'Pesquisa Prévia', 'registradores_matricula' => 'Visualização de Matrícula', 'registradores_certidao' => 'Certidão de Inteiro Teor'] as $chave => $nome)
                        <tr>
                            <td>{{ $nome }}</td>
                            <td class="right"><span class="semi">{{ $reais($taxasApi[$chave] ?? 0) }}</span></td>
                            <td class="right">{{ $reais(($testeAte ? $taxasPiloto : $taxasTela)[$chave] ?? 0) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="small muted" style="margin-top:6px;">Somam-se o emolumento do cartório e {{ $reais($execucao) }} de execução na matrícula e no inteiro teor. Taxa fixa, sem faixas de volume; para volume alto e recorrente, conversamos.</p>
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
            <p class="small muted" style="margin-top:6px;">Acima do limite a API responde HTTP 429 com Retry-After, sem cobrar; repita com a mesma Idempotency-Key. Guia completo: {{ preg_replace('#^https?://#', '', $base) }}/guia</p>
        </div>
    </div>

    {{-- 5. Planos (lidos da matriz da plataforma). --}}
    <div class="secao" style="page-break-before:always;">
        <div class="secao-header">Planos da plataforma <span class="meta">{{ preg_replace('#^https?://#', '', $site) }}/precos</span></div>
        <div class="secao-body">
            <p class="prop-lead">Assinatura é uma das portas da API e traz franquia de consultas na plataforma web. Os pedidos pela API são cobrados à parte, pela tabela da API. Sem plano, a API também é liberada com {{ $reais($depositoMinimo) }} em depósitos de saldo; o Empresarial é oferta negociada.</p>
            <table class="table prop-planos">
                <thead><tr><th style="width:26%;">Plano</th><th style="width:16%;" class="right">Mensal</th><th style="width:42%;">Na plataforma</th><th style="width:16%;" class="center">Libera API</th></tr></thead>
                <tbody>
                    @foreach ($planos as $plano)
                        <tr>
                            <td><span class="semi">{{ $plano['nome'] }}</span>@if($plano['publico'])<br><span class="small muted">{{ $plano['publico'] }}</span>@endif</td>
                            <td class="right">{{ $plano['preco_mes'] > 0 ? $reais($plano['preco_mes']) : 'Grátis' }}</td>
                            <td class="small">@forelse ($plano['resumo'] as $item){{ $item }}@unless($loop->last)<br>@endunless @empty Uso avulso. @endforelse</td>
                            <td class="center">{{ $plano['api'] ? 'Sim' : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- 6. Certidões na plataforma. --}}
    @if ($certidoes !== [])
        <div class="secao" style="page-break-before:always;">
            <div class="secao-header">Certidões cíveis e criminais na plataforma</div>
            <div class="secao-body">
                <p class="prop-lead">Disponíveis hoje na plataforma web; por API, sob consulta. Preço avulso, sem plano — nos planos pagos entram na franquia mensal.</p>
                @foreach ($certidoes as $grupo)
                    <div class="card-slate prop-cert">
                        <span class="prop-cert-preco">{{ $grupo['desde'] === null ? 'Sob orçamento' : 'desde '.$reais($grupo['desde']) }}</span>
                        <div class="prop-cert-titulo">{{ $grupo['tribunal'] }}</div>
                        <div class="prop-cert-itens">{{ implode(' · ', $grupo['itens']) }}</div>
                    </div>
                @endforeach
                <p class="small muted" style="margin-top:4px;">PF = pessoa física; PJ = pessoa jurídica. Grau, sistema e requisitos são confirmados na escolha da fonte; a lista não representa cobertura integral de cada tribunal.</p>
            </div>
        </div>
    @endif

@endsection
