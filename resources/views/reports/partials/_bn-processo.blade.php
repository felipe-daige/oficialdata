{{-- Um processo com classe e vara na lista por tribunal do relatório da busca nacional. Entrada: `p`.
     Campo por linha, com rótulo (pedido do Felipe, 25/11/2026: a linha única separada por "·" era difícil de ler).
     O órgão vindo de outro tribunal diz de onde veio no próprio rótulo ("Órgão no STJ").
     🔴 Um bloco só, com <br>: um <div> por campo passou de 256 MB no pior caso (4.000 processos + anexos). --}}
<div class="bn-p"><span class="bn-num">{{ $p['numero'] ?? 'sem número' }}</span>@if($p['distribuicao'])<span class="bn-dist">distribuído em {{ $p['distribuicao'] }}</span>@endif
@if($p['classe'])<br>{{ $p['classe'] }}@endif
@if($p['assunto'])<br><span class="bn-rotulo">Assunto:</span> {{ $p['assunto'] }}@endif
@if($p['orgao'])<br><span class="bn-rotulo">{{ $p['detalhe_de'] ? 'Órgão no '.$p['detalhe_de'] : 'Órgão' }}:</span> {{ str_replace(' · ', ', ', (string) $p['orgao']) }}@endif</div>
