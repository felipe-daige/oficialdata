{{-- Atalhos do campo "Motivo da consulta" (15/12/2026): lidos por `public/js/finalidade-contador.js`, que monta os
     mesmos botões embaixo de todo campo de motivo. Lista em `advocacia.sensivel.atalhos` (e `atalhos_ficha`).
     O último motivo é texto do usuário: o escape de `<` e `>` é que impede de fechar a tag. A diretiva json parte a
     expressão na vírgula e, com uma chamada de 2 argumentos dentro dela, perde o escape em silêncio: só variável. --}}
@php($motivoDados = \App\Support\MotivoAtalhos::dados(auth()->user(), $publico ?? \App\Support\MotivoAtalhos::PUBLICO_APP))
<script type="application/json" id="motivo-atalhos-dados">@json($motivoDados)</script>
