{{-- Campo de PDF da Ficha: o x-campo-arquivo, o mesmo da OficialData. `$rotulo`, `$url`, `$chave`, `$codigo`, `$nome`, `$dica`. --}}
<x-campo-arquivo :rotulo="$rotulo" :url="$url" :chave="$chave" :codigo="$codigo" :nome="$nome ?? null" :dica="$dica ?? null" />
