{{-- Atalhos do campo "Motivo da consulta" (15/12/2026): lidos por `public/js/finalidade-contador.js`, que monta os
     mesmos botões embaixo de todo campo de motivo. `@json` escapa `<`, `>`, `&` e aspas: o último motivo é texto
     do usuário e não fecha a tag. Lista em `advocacia.sensivel.atalhos` (e `atalhos_ficha`). --}}
<script type="application/json" id="motivo-atalhos-dados">@json(\App\Support\MotivoAtalhos::dados(auth()->user(), $publico ?? \App\Support\MotivoAtalhos::PUBLICO_APP))</script>
