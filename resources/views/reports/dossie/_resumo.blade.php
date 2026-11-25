@php
    $k = $movimentacao['kpis'];
    $fmt = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $docNum = preg_replace('/\D/', '', (string) $participante->documento);
    $isCpf = strlen($docNum) === 11;
    $classificacaoScore = $score['classificacao'] ?? 'nao_avaliado';
    $scoreHex = \App\Support\Reports\ReportTheme::riscoHex($classificacaoScore);
    $scoreInconclusivo = $classificacaoScore === 'inconclusivo';
    $scoreNaoAvaliado = ($score['score_total'] ?? null) === null && in_array($classificacaoScore, ['nao_avaliado', 'inconclusivo'], true);
    $classificacaoLabel = app(\App\Services\RiskScoreService::class)->getLabelClassificacao($classificacaoScore);
    $scoreTotalBarra = max(0, min(100, (int) ($score['score_total'] ?? 0)));
    $scoreBarraPct = $scoreTotalBarra === 0 ? 100 : $scoreTotalBarra;
@endphp
@php
    // Mesmo desenho do relatório de consulta: cabeçalho estruturado, três números, o que exige
    // leitura e uma linha por fonte. Os cartões de detalhe ficam em `_detalhamento`.
    $quadroDossie = \App\Support\Reports\QuadroFontesPdf::de(
        $consulta['blocos'] ?? [],
        fn (string $chave) => app(\App\Services\ConsultaReportService::class)->temaDaFonte($chave),
    );
    $docLabel = $isCpf ? 'CPF' : 'CNPJ';
    $cadastro = collect($consulta['blocos'] ?? [])->firstWhere('chave', 'cadastro');
    $cadastroItens = collect($cadastro['itens'] ?? []);
    $valorCadastro = function (string $label) use ($cadastroItens): ?string {
        $valor = trim((string) ($cadastroItens->firstWhere('label', $label)['valor'] ?? ''));

        return $valor !== '' && $valor !== '-' ? $valor : null;
    };
    $situacaoCadastro = trim((string) ($participante->situacao_cadastral ?? '')) ?: $valorCadastro('Situação cadastral') ?: 'Não consultada';
    $regimeTributario = trim((string) ($participante->regime_tributario ?? '')) ?: $valorCadastro('Regime tributário') ?: 'Não consultado';
    $camposDossie = $isCpf ? [] : ['Situação cadastral' => $situacaoCadastro, 'Regime tributário' => $regimeTributario];
@endphp
<div class="documento-abertura">
    <table class="doc-ident">
        <tr>
            <td class="doc-ident-quem">
                <div class="doc-ident-tipo">DOSSIÊ · {{ $isCpf ? 'PESSOA FÍSICA' : 'PESSOA JURÍDICA' }}</div>
                <h2 class="doc-ident-nome">{{ mb_strtoupper((string) ($participante->razao_social ?: 'Nome não informado')) }}</h2>
                <div class="doc-ident-doc">{{ $docLabel }} <x-documento-pdf :valor="$participante->documento" />@if(filled($participante->uf)) · {{ $participante->uf }}@endif</div>
            </td>
            <td class="doc-ident-registro">
                <table class="doc-ident-kv">
                    <tr><td class="k">Score de risco</td><td class="v" style="color: {{ $scoreHex }};">{{ $scoreNaoAvaliado ? 'Não avaliado' : ($scoreInconclusivo ? $classificacaoLabel : $score['score_total'].' · '.$classificacaoLabel) }}</td></tr>
                    <tr><td class="k">Última consulta</td><td class="v">{{ ($consulta['consultado_em'] ?? null) ?: 'sem registro' }}</td></tr>
                    @if($comFiscalDossie)<tr><td class="k">Movimentado</td><td class="v">{{ $fmt($k['valor_movimentado']) }} · {{ $k['total_notas'] }} notas</td></tr>@endif
                </table>
            </td>
        </tr>
    </table>
    @if($camposDossie)
        <div class="doc-ident-campos">
            @foreach($camposDossie as $rotuloIdent => $valorIdent)
                <span class="doc-ident-campo">@if(!$loop->first)&nbsp;·&nbsp; @endif<span class="k">{{ $rotuloIdent }}</span> <strong>{{ $valorIdent }}</strong></span>
            @endforeach
        </div>
    @endif
</div>

@if(!empty($consulta['tem']) && $quadroDossie['total'] > 0)
    @include('reports.consulta-lote._quadro', ['quadro' => $quadroDossie])
@else
    <div class="secao"><div class="msg">Sem consulta de certidões ou fontes registrada para este cadastro.</div></div>
@endif

@if(!$isCpf && !empty($consulta['qsa']) && !collect($quadroDossie['detalhados'])->contains('chave', 'cadastro'))
    <x-quadro-societario-pdf :socios="$consulta['qsa']" fonte="Receita Federal" />
@endif

<div class="secao">
    <div class="secao-header">Score de Risco</div>
    <div class="secao-body">
        <table class="grid2"><tr>
            <td style="width:100%;">
                <div class="kpi"><table><tr>
                    <td><div class="lbl">Score de Risco</div><div class="val" style="color: {{ $scoreHex }}">{{ ($scoreNaoAvaliado || $scoreInconclusivo) ? '-' : $score['score_total'] }}</div></td>
                    <td><div class="lbl">Classificação</div><div class="val">{{ $classificacaoLabel }}</div></td>
                </tr></table></div>
                @if($scoreInconclusivo)
                    <div style="margin-top:4px;font-size:10pt;color:#6b7280;">{{ ($score['cobertura']['falta'] ?? '') ?: 'Sem apontamentos no que foi consultado.' }}</div>
                @elseif(! $scoreNaoAvaliado)
                    {{-- Barra = intensidade do risco do pior eixo: sem apontamento cheia verde; crítico (100) cheia vermelha. --}}
                    <div class="score-bar" style="margin-top:4px;"><div style="background-color:{{ $scoreHex }};width:{{ $scoreBarraPct }}%;height:14px;"></div></div>
                @endif
                <div style="margin-top:8px;">
                    @include('reports.partials._score-detalhamento', ['detalhamento' => $score['detalhamento'] ?? [], 'aFavor' => $score['a_favor'] ?? []])
                </div>
            </td>
        </tr></table>
    </div>
</div>

@if($comFiscalDossie)
<div class="secao">
    <div class="secao-header">Movimentações (resumo)</div>
    @include('reports.partials._kpi-strip', ['compacto' => true, 'itens' => [
        ['label' => 'Total Notas', 'valor' => $k['total_notas']],
        ['label' => 'Valor Movimentado', 'valor' => $fmt($k['valor_movimentado'])],
        ['label' => 'Entradas', 'valor' => $k['entradas_qtd'].' · '.$fmt($k['entradas_valor'])],
        ['label' => 'Saídas', 'valor' => $k['saidas_qtd'].' · '.$fmt($k['saidas_valor'])],
        ['label' => 'Período', 'valor' => ($k['periodo_inicio'] ?? '-').' a '.($k['periodo_fim'] ?? '-')],
    ]])
</div>
@endif
