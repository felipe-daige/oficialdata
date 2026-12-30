@use('App\Services\Relatorios\LeitorResultados', 'L')
<style>
.credito-relatorio .txt { font-size: 11pt; }
.credito-relatorio .nota, .credito-relatorio .sub, .credito-relatorio .ident .k { font-size: 9pt; }
.credito-relatorio .t th, .credito-relatorio .t td { font-size: 10pt; }
</style>
<div class="credito-relatorio">
    <table class="sec"><tr><td class="sec-n-td"><span class="sec-n">{{ $num['credito'] }}</span></td><td class="sec-t">Crédito e renda estimada</td></tr></table>
    @if(isset($credito['reunido']))
        @include('reports.relatorio._credito-reunido', ['reunido' => $credito['reunido']])
    @else
    <p class="txt">Crédito não altera a diligência oficial. Score não equivale a negativação; renda presumida não comprova renda.</p>
    @php
        $c = $credito['score'];
        $indicadoresCredito = [
            ['valor' => $c['score'] ?? '-', 'rotulo' => 'Score informado', 'nota' => $c['score_faixa'] ?? 'Estimativa da base', 'largura' => $pf ? 20 : 35],
            ['valor' => $c['total_registros'] ?? '-', 'rotulo' => 'Negativações', 'nota' => $c['valor_total'] ?? 'Total não informado', 'largura' => $pf ? 40 : 65],
        ];
        if ($pf) {
            $indicadoresCredito[] = ['valor' => \App\Support\Reports\ValorMonetarioPdf::formatar($credito['renda']['renda_presumida'] ?? null, true), 'rotulo' => 'Renda presumida', 'nota' => 'Não comprovada', 'largura' => 40];
        }
    @endphp
    @include('reports.relatorio._editorial-indicadores', ['indicadores' => $indicadoresCredito])
    <div @if(count($c['registros']) <= 3)class="grupo-curto"@endif>
    <div class="bloco">
    <p class="nota">{{ $c['origem'] }}</p>
    @include('reports.relatorio._editorial-credito-status', ['situacaoCredito' => $c['situacao'], 'temRegistrosCredito' => !empty($c['registros']), 'dataConsultaCredito' => $c['em'] ?? null])
    @if(in_array($c['situacao'], [L::NAO_RESPONDEU, L::NAO_CONSULTADA], true))<p class="nota">A fonte de crédito não entregou resposta. Não é possível afirmar ausência de negativações.</p>@endif
    </div>
    @if($c['registros'])
    <table class="t" @if(count($c['registros']) <= 3)style="page-break-inside:avoid;"@endif><thead><tr><th>Informante</th><th>Débito / inclusão</th><th>Praça / UF</th><th class="r">Valor</th></tr></thead><tbody>
    @foreach($c['registros'] as $r)<tr><td>{{ $r['informante'] ?? 'Não informado' }}</td><td>{{ $r['data_debito'] ?? '-' }} / {{ $r['data_disponibilizacao'] ?? '-' }}</td><td>{{ $r['praca'] ?? '-' }} / {{ $r['uf'] ?? '-' }}</td><td class="r nw">{{ $r['valor'] ?? 'Não informado' }}</td></tr>@endforeach
    </tbody></table>
    @endif
    </div>
    @endif
    @if($pf)
        @php($r = $credito['renda'])
        <div class="bloco" style="page-break-inside: avoid;">
        <h3 class="sub">Renda estimada · CPF</h3>
        <p class="nota">{{ $r['origem'] }} · Consulta: {{ $r['em'] ?? 'data não informada' }}</p>
        <table class="ident"><tr><td><div class="k">Renda presumida / familiar</div><div class="v"><span class="valor-monetario">{{ \App\Support\Reports\ValorMonetarioPdf::formatar($r['renda_presumida'] ?? null) }}</span> / <span class="valor-monetario">{{ \App\Support\Reports\ValorMonetarioPdf::formatar($r['renda_familiar'] ?? null) }}</span></div></td></tr><tr><td><div class="k">Classe econômica</div><div class="v">{{ $r['classe_economica'] ?? 'Não informada' }}</div></td></tr></table>
        <p class="nota">A base não cobre todos os CPFs. Ausência de estimativa não significa renda zero nem falta de capacidade de pagamento.</p>
        </div>
    @endif
    @php($q = $credito['cadastro'])
    <div class="bloco" style="page-break-inside: avoid;">
    <h3 class="sub">Cadastro corroborativo</h3>
    <p class="nota">{{ $q['origem'] }} · Consulta: {{ $q['em'] ?? 'data não informada' }}</p>
    <table class="ident"><tr><td><div class="k">Nome</div><div class="v">{{ $q['nome'] ?? 'Não informado' }}</div></td></tr><tr><td><div class="k">{{ $pf ? 'Nascimento' : 'Abertura' }} / situação informada</div><div class="v">{{ ($pf ? ($q['data_nascimento'] ?? null) : ($q['data_abertura'] ?? null)) ?? 'Não informada' }} / {{ $q['situacao_origem'] ?? 'Não informada' }}</div></td></tr></table>
</div>
</div>
