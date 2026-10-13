@use('App\Services\Relatorios\LeitorResultados', 'L')
<style>
.credito-relatorio .txt { font-size: 11pt; }
.credito-relatorio .nota, .credito-relatorio .sub, .credito-relatorio .ident .k { font-size: 9pt; }
.credito-relatorio .t th, .credito-relatorio .t td { font-size: 10pt; }
</style>
<div class="credito-relatorio">
    <table class="sec"><tr><td class="sec-n-td"><span class="sec-n">{{ $num['credito'] }}</span></td><td class="sec-t">Crédito e renda estimada</td></tr></table>
    <p class="txt">Informações de bureau de crédito (base privada), sem fé pública. Score baixo não significa negativação. Renda estimada não é comprovação de renda. Estes dados não alteram o semáforo da diligência oficial.</p>
    @php($c = $credito['score'])
    <div class="bloco" style="page-break-inside: avoid;">
    <h3 class="sub">Score e negativações</h3>
    <p class="nota">{{ $c['origem'] }} · Consulta: {{ $c['em'] ?? 'data não informada' }}</p>
    <table class="ident"><tr><td><div class="k">Score · estimativa da origem</div><div class="v">{{ $c['score'] ?? 'Não informado' }} @if(isset($c['score_faixa'])) · {{ $c['score_faixa'] }} @endif</div></td></tr><tr><td><div class="k">Negativações</div><div class="v">{{ $c['negativacoes'] }}</div></td></tr>
    <tr><td><div class="k">Quantidade / total informado</div><div class="v">{{ $c['total_registros'] ?? 'Não informada' }} / {{ $c['valor_total'] ?? 'Não informado' }}</div></td></tr></table>
    @if(in_array($c['situacao'], [L::NAO_RESPONDEU, L::NAO_CONSULTADA], true))<p class="nota">A fonte de crédito não entregou resposta. Não é possível afirmar ausência de negativações.</p>@endif
    </div>
    @if($c['registros'])
    <table class="t"><thead><tr><th>Informante</th><th>Débito / inclusão</th><th>Praça / UF</th><th class="r">Valor</th></tr></thead><tbody>
    @foreach($c['registros'] as $r)<tr><td>{{ $r['informante'] ?? 'Não informado' }}</td><td>{{ $r['data_debito'] ?? '—' }} / {{ $r['data_disponibilizacao'] ?? '—' }}</td><td>{{ $r['praca'] ?? '—' }} / {{ $r['uf'] ?? '—' }}</td><td class="r nw">{{ $r['valor'] ?? 'Não informado' }}</td></tr>@endforeach
    </tbody></table>
    @endif
    @if($pf)
        @php($r = $credito['renda'])
        <div class="bloco" style="page-break-inside: avoid;">
        <h3 class="sub">Renda estimada · CPF</h3>
        <p class="nota">{{ $r['origem'] }} · Consulta: {{ $r['em'] ?? 'data não informada' }}</p>
        <table class="ident"><tr><td><div class="k">Renda presumida / familiar</div><div class="v">{{ $r['renda_presumida'] ?? 'Não informada' }} / {{ $r['renda_familiar'] ?? 'Não informada' }}</div></td></tr><tr><td><div class="k">Classe econômica</div><div class="v">{{ $r['classe_economica'] ?? 'Não informada' }}</div></td></tr></table>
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
