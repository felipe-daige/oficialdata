{{-- Números de processo em três colunas. Entrada: `numeros` (lista de textos).
     Linhas de texto, não tabela: com célula por número o dompdf gastava 438 MB em 5.000 processos. --}}
@foreach(array_chunk($numeros, 3) as $linha)
<div class="bn-ln">{{ implode('    ', array_map(fn ($n) => str_pad((string) $n, 25), $linha)) }}</div>
@endforeach
