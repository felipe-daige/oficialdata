<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<title>OficialData: Tabela comercial da API</title>
<style>
@page { margin: 38pt 34pt 46pt; }
body { font-family: 'DejaVu Sans', sans-serif; font-size: 11pt; line-height: 1.3; color: #243449; }
h1,h2,h3,p { margin: 0; }
h1 { font-size: 24pt; line-height: 1.15; color: #183b63; margin: 10pt 0 8pt; }
h2 { font-size: 19pt; line-height: 1.25; color: #183b63; margin: 8pt 0 9pt; }
h3 { font-size: 12pt; color: #183b63; margin: 14pt 0 6pt; }
p { margin-bottom: 7pt; }
a { color: #183b63; text-decoration: none; }
.page { page-break-before: always; }
.brand { padding-bottom: 7pt; border-bottom: 2pt solid #183b63; }
.brand img { width: 28pt; height: 28pt; vertical-align: middle; margin-right: 8pt; }
.brand strong { color: #183b63; font-size: 17pt; vertical-align: middle; }
.eyebrow { color: #526174; font-size: 9pt; letter-spacing: 1pt; text-transform: uppercase; margin-top: 9pt; }
.apoio { font-size: 9pt; line-height: 1.4; color: #526174; }
.lead { color: #526174; font-size: 12pt; margin-bottom: 10pt; }
.price-card { padding: 10pt 14pt; background: #edf4fb; border-left: 4pt solid #183b63; margin: 10pt 0; }
.price { font-size: 26pt; font-weight: bold; line-height: 1.2; color: #183b63; margin: 5pt 0; }
.price small { font-size: 11pt; font-weight: normal; }
.note { background: #f5f7fa; padding: 10pt 12pt; margin: 10pt 0; }
.note p:last-child,.price-card p:last-child { margin-bottom: 0; }
.contact { border-top: 1pt solid #dde3eb; padding-top: 9pt; margin-top: 10pt; }
table { width: 100%; border-collapse: collapse; font-size: 10pt; line-height: 1.35; }
th { background: #183b63; color: #ffffff; text-align: left; font-weight: bold; padding: 8pt; }
td { padding: 5pt 8pt; border-bottom: 1pt solid #dde3eb; vertical-align: top; }
tbody tr:nth-child(even) { background: #f5f7fa; }
thead { display: table-header-group; }
tr { page-break-inside: avoid; }
.money { text-align: right; white-space: nowrap; }
.scope { white-space:normal; word-wrap:break-word; }
.onr-table td { padding: 3pt 8pt; }
.documento-table { line-height: 1.1; }
.documento-table td { padding: 1pt 6pt; }
.documento-table th { padding: 5pt 6pt; }
.emolumento { font-size: 9pt; white-space: nowrap; }
.onr-table .split { border-left: 7pt solid #ffffff; }
.status { font-size: 9pt; color: #526174; white-space: nowrap; }
.status.available { color: #146b50; }
.keep { page-break-inside: avoid; }
</style>
</head>
<body>
@php
    $onr = array_values(array_filter($consultas, fn ($consulta) => $consulta['onr']));
    $demais = array_values(array_filter($consultas, fn ($consulta) => ! $consulta['onr']));
    $previa = collect($onr)->firstWhere('slug', 'pesquisa-previa-bens');
    $ufs = array_keys($previa['precos'] ?? []);
    $metade = (int) ceil(count($ufs) / 2);
    $reais = fn ($valor) => 'R$ '.number_format($valor, 2, ',', '.');
@endphp
<div class="brand">
    <img src="{{ \App\Support\PdfReport::logoDataUri() }}" alt="">
    <strong>OficialData <span style="font-weight: normal; font-size: 11pt;">/ API</span></strong>
</div>
<p class="eyebrow">Tabela comercial · {{ $hoje }}</p>
<h1>Consultas oficiais.<br>Preços para sua integração.</h1>
<p class="lead">Preços e condições para conectar seu sistema às consultas da OficialData.</p>
<div class="note">
    <p><strong>Preços definidos para registro de imóveis.</strong></p>
    <p class="apoio">TJGO e demais APIs em preparação ainda não têm preço comercial definido.</p>
</div>
<h2>Registro de imóveis</h2>
<p>Emolumento do cartório + custo de execução aplicável + taxa por pedido, que cai com o volume do mês.</p>
@php $dv = $escadaCartorio['divisas']; @endphp
<table>
    <thead><tr><th>Tipo de serviço</th><th class="money">Padrão<br>1º ao {{ $dv['padrao'] }}º ato</th><th class="money">Volume<br>{{ $dv['padrao'] + 1 }}º ao {{ $dv['volume'] }}º</th><th class="money">Atacado<br>a partir do {{ $dv['volume'] + 1 }}º</th></tr></thead>
    <tbody>
        @foreach ($escadaCartorio['linhas'] as $linha)
            <tr><td>{{ $linha['nome'] }}@if ($linha['resumo'] !== '')<br><span class="apoio">{{ $linha['resumo'] }}</span>@endif</td><td class="money"><strong>{{ $reais($linha['padrao']) }}</strong></td><td class="money">{{ $reais($linha['volume']) }}</td><td class="money">{{ $reais($linha['atacado']) }}</td></tr>
        @endforeach
    </tbody>
</table>
@php $da = $escadaApi['divisas']; @endphp
<h2>Demais consultas pela API</h2>
<table>
    <thead><tr><th>Chamadas no mês</th><th class="money">Consultas de {{ $reais($escadaApi['base_033']['padrao']) }}</th><th class="money">Consultas de {{ $reais($escadaApi['base_066']['padrao']) }}</th></tr></thead>
    <tbody>
        <tr><td>Padrão, 1 a {{ number_format($da['padrao'], 0, ',', '.') }}</td><td class="money">{{ $reais($escadaApi['base_033']['padrao']) }}</td><td class="money">{{ $reais($escadaApi['base_066']['padrao']) }}</td></tr>
        <tr><td>Volume, {{ number_format($da['padrao'] + 1, 0, ',', '.') }} a {{ number_format($da['volume'], 0, ',', '.') }}</td><td class="money">{{ $reais($escadaApi['base_033']['volume']) }}</td><td class="money">{{ $reais($escadaApi['base_066']['volume']) }}</td></tr>
        <tr><td>Atacado, a partir de {{ number_format($da['volume'] + 1, 0, ',', '.') }}</td><td class="money">{{ $reais($escadaApi['base_033']['atacado']) }}</td><td class="money">{{ $reais($escadaApi['base_066']['atacado']) }}</td></tr>
    </tbody>
</table>
<p class="apoio">Sem mensalidade. Só o que passa de cada faixa fica mais barato; a contagem soma toda a conta e recomeça no dia 1º, horário de Brasília. Atos de cartório somam plataforma e API; as demais consultas contam só pela API. Pedidos de cartório não consomem a cota do plano; com assinatura, vale a menor entre a taxa do plano ({{ \App\Support\Consultas\PrecoOnr::textoTaxasNaCota() }}) e a da faixa. Orçamento e acompanhamento não geram nova cobrança. Regra completa: {{ $urlPrecos }}</p>
<p class="apoio"><strong>Confira antes de executar:</strong> o orçamento do alvo real informa preço e disponibilidade sem cobrar. Assinatura Corporativo e acordos vigentes podem alterar as condições da conta.</p>
<div class="contact apoio">
    <strong>Documentação e integração</strong><br>
    <a href="{{ $base }}/docs">{{ $base }}/docs</a> · {{ \App\Support\Marca::emailSuporte() }}
</div>
<div class="page">
    <p class="eyebrow">01 / Registro de imóveis</p>
    <h2>Pesquisa Prévia de Bens</h2>
    <p>Pesquisa Prévia localiza imóveis. Matrícula e certidão consultam seus documentos.</p>
    <h3>Pesquisa Prévia de Bens: por estado</h3>
    <p class="apoio">Valores com taxa fixa de {{ $reais($taxasOnr['pesquisa_previa_bens']) }} por pedido. O orçamento da conta informa o preço final.</p>
    <table class="onr-table">
        <thead><tr><th>UF</th><th class="money">Por consulta</th><th class="split">UF</th><th class="money">Por consulta</th></tr></thead>
        <tbody>
            @for ($i = 0; $i < $metade; $i++)
                <tr>
                    @foreach ([$i, $i + $metade] as $posicao)
                        @php
                            $uf = $ufs[$posicao] ?? null;
                            $valor = $uf === null ? null : $previa['precos'][$uf];
                        @endphp
                        <td class="{{ $loop->last ? 'split' : '' }}">{{ $uf ?? '-' }}</td>
                        <td class="money">{{ $uf === null ? '-' : (is_numeric($valor) && $valor > 0 ? $reais($valor) : 'Indisponível') }}</td>
                    @endforeach
                </tr>
            @endfor
        </tbody>
    </table>
    <p class="apoio" style="margin-top: 7pt;">UF sem preço conhecido fica indisponível para execução. Custas e cobertura podem mudar.</p>
    <div class="note"><p class="apoio">Visualização de Matrícula e Certidão de Inteiro Teor têm tabelas próprias nas páginas seguintes, com preços de referência por estado.</p></div>
</div>
@foreach ($documentosOnr as $documento)
<div class="page">
    <p class="eyebrow">{{ $loop->first ? '02' : '03' }} / Registro de imóveis</p>
    <h2><a href="{{ $base }}/docs/{{ $loop->first ? 'visualizacao-matricula' : 'certidao-inteiro-teor' }}">{{ $documento['nome'] }}</a></h2>
    <p>{{ $loop->first ? 'Acesso à imagem da matrícula do imóvel para leitura e análise.' : 'Certidão de inteiro teor da matrícula, emitida pelo registro de imóveis.' }}</p>
    <p class="apoio"><strong>Referências por estado · medições até {{ $documento['medidoAte'] }}.</strong> Emolumentos mínimo e máximo medidos no 1º RI de cada município. Os preços “desde” usam o menor emolumento da UF e incluem {{ $reais($custoExecucaoOnr) }} de execução, sem margem sobre esse custo.</p>
    <table class="documento-table">
        <thead>
            <tr><th>UF</th><th>Emolumento<br>mín.–máx.</th>
                <th class="money">Preço desde</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($documento['referencias'] as $uf => $referencia)
                <tr>
                    <td>{{ $uf }}</td>
                    <td class="emolumento">{{ $referencia['minimo'] === null ? 'Sem referência' : ($referencia['minimo'] === $referencia['maximo'] ? $reais($referencia['minimo']) : number_format($referencia['minimo'], 2, ',', '.').'–'.number_format($referencia['maximo'], 2, ',', '.')) }}</td>
                    @foreach ($referencia['precos'] as $valor)
                        <td class="money">{{ $valor === null ? '-' : $reais($valor) }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="note">
        <p class="apoio"><strong>Preço do pedido:</strong> varia por município, cartório e documento. Valores de referência; confirme preço e disponibilidade no orçamento do imóvel. “Sem referência” indica ausência de medição.</p>
    </div>

</div>
@endforeach
@if ($demais !== [])
<div class="page">
    <p class="eyebrow">04 / Catálogo de consultas</p>
    <h2>Demais APIs</h2>
    <p>Os preços destas integrações ainda serão definidos. <strong>Em preparação</strong> significa que a execução por API ainda não está disponível.</p>
    <table>
        <thead><tr><th style="width: 49%;">Consulta</th><th>UF</th><th class="money">Preço</th><th>Integração</th></tr></thead>
        <tbody>
            @foreach ($demais as $consulta)
                @php
                    $valores = array_values(array_filter($consulta['precos'], fn ($valor) => is_numeric($valor) && $valor > 0));
                    $minimo = $valores === [] ? null : min($valores);
                    $maximo = $valores === [] ? null : max($valores);
                @endphp
                <tr>
                    <td><a href="{{ $base }}/docs/{{ $consulta['slug'] }}">{{ $consulta['nome'] }}</a></td>
                    <td class="scope">{{ implode(', ', array_keys($consulta['precos'])) }}</td>
                    <td class="money">{{ $minimo === null ? 'A definir' : ($minimo === $maximo ? $reais($minimo) : 'Desde '.$reais($minimo)) }}</td>
                    <td class="status {{ $consulta['disponivel'] ? 'available' : '' }}">{{ $consulta['disponivel'] ? 'Disponível' : 'Em preparação' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="apoio" style="margin-top: 8pt;">BR = abrangência nacional. Clique no nome da consulta para abrir seu contrato na documentação.</p>
    <p class="apoio">Integração: Bearer token com escopo por fonte e liberação da conta. Cada POST inicia uma consulta nova. Consulte o orçamento, envie os dados e acompanhe o protocolo por GET.</p>
</div>
@endif
<script type="text/php">
if (isset($pdf)) {
    $pdf->page_text(34, 812, "OficialData | Tabela comercial da API", null, 9, [0.32, 0.38, 0.45]);
    $pdf->page_text(460, 812, "{PAGE_NUM} / {PAGE_COUNT}", null, 9, [0.32, 0.38, 0.45]);
}
</script>
</body>
</html>
