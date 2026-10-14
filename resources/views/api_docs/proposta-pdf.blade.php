<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<title>OficialData — Proposta da API{{ $para ? ' para '.$para : '' }}</title>
<style>
@page { margin: 38pt 34pt 46pt; }
body { font-family: Helvetica, sans-serif; font-size: 11pt; line-height: 1.35; color: #243449; }
h1,h2,h3,p { margin: 0; }
h1 { font-size: 25pt; line-height: 1.18; color: #183b63; margin: 12pt 0; }
h2 { font-size: 19pt; line-height: 1.2; color: #183b63; margin: 8pt 0 12pt; }
h3 { font-size: 12pt; color: #183b63; margin: 14pt 0 7pt; }
p { margin-bottom: 8pt; }
a { color: #183b63; text-decoration: none; }
.page { page-break-before: always; }
.brand { padding-bottom: 9pt; border-bottom: 2pt solid #183b63; }
.brand img { width: 28pt; height: 28pt; vertical-align: middle; margin-right: 8pt; }
.brand strong { color: #183b63; font-size: 17pt; vertical-align: middle; }
.eyebrow { color: #526174; font-size: 9pt; letter-spacing: 1pt; text-transform: uppercase; margin-top: 10pt; }
.lead { color: #526174; font-size: 12pt; }
.apoio { font-size: 9pt; line-height: 1.4; color: #526174; }
.note { background: #f5f7fa; padding: 10pt 12pt; margin: 12pt 0; page-break-inside: avoid; }
.highlight { background: #edf4fb; border-left: 4pt solid #183b63; padding: 12pt; margin: 12pt 0; }
.note p:last-child,.highlight p:last-child { margin-bottom: 0; }
.contact { border-top: 1pt solid #dde3eb; padding-top: 10pt; margin-top: 14pt; }
table { width: 100%; border-collapse: collapse; font-size: 10pt; line-height: 1.3; }
th { background: #183b63; color: #ffffff; text-align: left; padding: 7pt; }
td { padding: 6pt 7pt; border-bottom: 1pt solid #dde3eb; vertical-align: top; }
tbody tr:nth-child(even) { background: #f5f7fa; }
thead { display: table-header-group; }
tr { page-break-inside: avoid; }
.money { text-align: right; white-space: nowrap; }
.prices { line-height: 1.15; }
.prices td { padding: 2pt 7pt; }
.plans { line-height: 1.2; }
.plans td { padding: 5pt 7pt; }
.certidao { page-break-inside: avoid; border-bottom: 1pt solid #dde3eb; padding: 6pt 0; font-size: 10pt; line-height: 1.25; }
.certidao h3 { font-size: 10pt; margin: 0 0 3pt; }
.integration td { padding: 4pt 7pt; }
.integration p { margin-bottom: 5pt; }
.step { border-bottom: 1pt solid #dde3eb; padding: 4pt 0; page-break-inside: avoid; }
code { font-family: 'DejaVu Sans Mono', monospace; font-size: 9pt; }
</style>
</head>
<body>
@php
    $reais = fn ($valor) => 'R$ '.number_format($valor, 2, ',', '.');
    $minimoDocumento = fn ($doc) => collect($doc['referencias'])->pluck('desde')->filter(fn ($v) => $v !== null)->min();
    $ufs = array_keys($documentos[0]['referencias']);
@endphp
<div class="brand">
    <img src="{{ \App\Support\PdfReport::logoDataUri() }}" alt="">
    <strong>OficialData <span style="font-weight: normal; font-size: 11pt;">/ API</span></strong>
</div>
<p class="eyebrow">Proposta comercial · {{ $hoje }} · Integração em beta</p>
<h1>Documentos de imóveis<br>para o seu sistema.</h1>
@if ($para)
    <p class="lead">Preparado para <strong>{{ $para }}</strong>.</p>
@endif
<p>Consulte registros de imóveis pela API e acompanhe a entrega dos documentos por protocolo.</p>
<table>
    <thead><tr><th>Serviço</th><th class="money">Preço de referência</th></tr></thead>
    <tbody>
        <tr><td>Pesquisa Prévia de Bens</td><td class="money">{{ $previa === [] ? 'Sob orçamento' : 'Desde '.$reais(min($previa)) }}</td></tr>
        @foreach ($documentos as $documento)
            <tr><td>{{ $documento['nome'] }}</td><td class="money">{{ $minimoDocumento($documento) === null ? 'Sob orçamento' : 'Desde '.$reais($minimoDocumento($documento)) }}</td></tr>
        @endforeach
    </tbody>
</table>
<p class="apoio" style="margin-top: 7pt;">Valores padrão da API, por pedido. Emolumentos variam por estado, município e cartório. Consulte o orçamento da sua conta antes de executar.</p>
<div class="highlight">
    <p><strong>Duas formas de acesso</strong></p>
    <p>Assinatura Profissional ou superior, ou {{ $reais($depositoMinimo) }} acumulados em depósitos pagos. A conta também precisa de liberação da equipe.</p>
    <p class="apoio">Trial, bônus e saldo adicionado manualmente não contam como depósito pago. Pilotos autorizados seguem a condição e o prazo da conta.</p>
</div>
@if ($testeAte)
    <div class="note">
        <p><strong>Período de teste informado: até {{ $testeAte }}.</strong></p>
        <p class="apoio">O piloto dispensa a condição de assinatura durante o prazo autorizado. As consultas usam saldo pré-pago; o preço final aparece no orçamento. Esta proposta não cria ou prorroga o acesso.</p>
    </div>
@endif
<p class="apoio"><strong>Inteiro teor:</strong> emissão assíncrona pelo cartório, com prazo próprio. A integração está em validação assistida; alinhe sua utilização com a equipe.</p>
<div class="contact apoio">
    <strong>Documentação e suporte</strong><br>
    <a href="{{ $base }}/docs">{{ $base }}/docs</a><br>
    <a href="mailto:{{ $email }}">{{ $email }}</a>
</div>

<div class="page">
    <p class="eyebrow">01 / Preços de referência</p>
    <h2>Registro de imóveis por estado</h2>
    <p class="apoio">Pesquisa Prévia: preço por UF. Matrícula e inteiro teor: menor preço medido na UF, incluindo a taxa padrão da API e {{ $reais($execucao) }} de execução aplicável.</p>
    <table class="prices">
        <thead><tr><th>UF</th><th class="money">Pesquisa<br>Prévia</th><th class="money">Matrícula<br>desde</th><th class="money">Inteiro teor<br>desde</th></tr></thead>
        <tbody>
            @foreach ($ufs as $uf)
                <tr>
                    <td><strong>{{ $uf }}</strong></td>
                    <td class="money">{{ isset($previa[$uf]) ? $reais($previa[$uf]) : 'Indisponível' }}</td>
                    @foreach ($documentos as $documento)
                        <td class="money">{{ $documento['referencias'][$uf]['desde'] === null ? 'Sob orçamento' : $reais($documento['referencias'][$uf]['desde']) }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="apoio" style="margin-top: 8pt;">Referências de emolumentos medidas até {{ $documentos[0]['medidoAte'] ?? 'data não informada' }}. Preço de referência não garante disponibilidade do cartório ou do documento. “Sob orçamento” indica ausência de referência medida.</p>
</div>

<div class="page integration">
    <p class="eyebrow">02 / Integração e cobrança</p>
    <h2>Do orçamento à entrega</h2>
    <div class="step"><p><strong>1. Crie seu token na conta liberada.</strong></p><p class="apoio">Use Bearer token com escopo para o serviço. Guarde a credencial no servidor da sua aplicação.</p></div>
    <div class="step"><p><strong>2. Confira preço e disponibilidade.</strong></p><p class="apoio"><code>POST /v1/orcamento/{slug}</code> não executa a consulta e não cobra. Envie os dados exigidos pelo contrato do serviço.</p></div>
    <div class="step"><p><strong>3. Execute uma consulta por pedido.</strong></p><p class="apoio"><code>POST /v1/consultas/{slug}</code> usa saldo e exige o cabeçalho <code>Idempotency-Key</code>. A chave protege contra débito duplicado na mesma operação durante {{ $limites['idempotencia_h'] }} horas.</p></div>
    <div class="step"><p><strong>4. Acompanhe o protocolo.</strong></p><p class="apoio"><code>GET /v1/consultas/{protocolo}</code> não gera nova cobrança. Resposta HTTP 202 indica que ainda há processamento ou emissão; respeite o intervalo de acompanhamento indicado pela API.</p></div>
    <h3>Limites atuais</h3>
    <table>
        <tbody>
            <tr><td>Requisições por minuto por token</td><td class="money">{{ $limites['por_token'] }}</td></tr>
            <tr><td>Requisições por minuto por conta</td><td class="money">{{ $limites['por_conta'] }}</td></tr>
            <tr><td>Consultas em andamento por conta</td><td class="money">{{ $limites['em_voo_conta'] }}</td></tr>
            <tr><td>Consultas em andamento no conjunto da API</td><td class="money">{{ $limites['em_voo_total'] }}</td></tr>
        </tbody>
    </table>
    <p class="apoio" style="margin-top: 8pt;">Ao atingir os limites, a API responde HTTP 429. Aguarde o prazo de Retry-After antes de tentar novamente. O limite de requisições não representa a capacidade de emissão do cartório.</p>
    <h3>Taxa de serviço por pedido</h3>
    <table>
        <thead><tr><th>Serviço</th><th class="money">API padrão</th><th class="money">Piloto vigente*</th></tr></thead>
        <tbody>
            @foreach (['pesquisa_previa_bens' => 'Pesquisa Prévia', 'registradores_matricula' => 'Visualização de Matrícula', 'registradores_certidao' => 'Inteiro Teor'] as $chave => $nome)
                <tr><td>{{ $nome }}</td><td class="money">{{ $reais($taxasApi[$chave]) }}</td><td class="money">{{ $reais($taxasPiloto[$chave]) }}</td></tr>
            @endforeach
        </tbody>
    </table>
    <p class="apoio" style="margin-top: 6pt;">Emolumento e execução aplicável somam-se à taxa. *Condição exclusiva de piloto vigente configurado na conta; confirme no orçamento. Franquias e descontos da tela seguem outro canal.</p>
    <p class="apoio"><a href="{{ $base }}/guia">{{ $base }}/guia</a></p>
</div>

<div class="page">
    <p class="eyebrow">03 / Assinaturas da plataforma</p>
    <h2>Planos e benefícios</h2>
    <p>Mensalidades e benefícios da plataforma. As chamadas da API são cobradas separadamente, com saldo pré-pago.</p>
    <table class="plans">
        <thead><tr><th style="width: 24%;">Plano / mês</th><th>Benefícios na plataforma</th></tr></thead>
        <tbody>
            @foreach ($planos as $plano)
                <tr>
                    <td><strong>{{ $plano['nome'] }}</strong><br>{{ $reais($plano['preco_mes']) }}</td>
                    <td>
                        @forelse ($plano['resumo'] as $item)
                            {{ $item }}@unless ($loop->last)<br>@endunless
                        @empty
                            Uso avulso da plataforma.
                        @endforelse
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="note">
        <p class="apoio">Consultas ordinárias e certidões compartilham a franquia da plataforma. Documentos de cartório e chamadas da API são cobrados à parte. Empresarial é oferta negociada; acesso à API depende dos benefícios efetivos do acordo e da liberação da conta.</p>
    </div>
    <p class="apoio"><a href="{{ $site }}/precos">{{ $site }}/precos</a></p>
</div>

@foreach (array_chunk($certidoes, 7) as $paginaCertidoes)
<div class="page">
    <p class="eyebrow">04 / Certidões na plataforma{{ $loop->first ? '' : ' · Continuação' }}</p>
    <h2>Certidões cíveis e criminais</h2>
    <p>Serviços selecionáveis na plataforma na data de emissão. A execução destas certidões por API ainda não está disponível.</p>
    @foreach ($paginaCertidoes as $grupo)
        <div class="certidao">
            <h3>{{ $grupo['tribunal'] }} · {{ $grupo['desde'] === null ? 'Sob orçamento' : 'Desde '.$reais($grupo['desde']) }}</h3>
            @foreach ($grupo['itens'] as $item)
                <div>{{ $item }}</div>
            @endforeach
        </div>
    @endforeach
    <p class="apoio" style="margin-top: 10pt;">PF = pessoa física; PJ = pessoa jurídica. Preços avulsos sem plano. Tipo, grau, sistema, requisitos e disponibilidade devem ser confirmados na seleção da fonte. A lista não representa cobertura integral de cada tribunal.</p>
</div>
@endforeach
<script type="text/php">
if (isset($pdf)) {
    $pdf->page_text(34, 812, "OficialData | Proposta comercial da API", null, 9, [0.32, 0.38, 0.45]);
    $pdf->page_text(460, 812, "{PAGE_NUM} / {PAGE_COUNT}", null, 9, [0.32, 0.38, 0.45]);
}
</script>
</body>
</html>
