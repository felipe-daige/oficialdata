{{-- Bloco reusável do dossiê: resumo + detalhamento por fonte. Fonte única usada pelos PDFs de
     dossiê standalone (participante/cliente). Consome do escopo: $participante (Participante OU
     Cliente no slot participante), $score e $consulta. A movimentação em notas saiu com a área
     fiscal (10/12/2026). --}}
@include('reports.dossie._resumo', ['participante' => $participante])
@include('reports.dossie._detalhamento', ['participante' => $participante])
