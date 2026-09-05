{{-- Relatório de UM processo — o entregável que o escritório repassa ao cliente final.
     Payload: ProcessosController::relatorioPdf. Spec: docs/verticais/advocacia/feats/relatorio-pdf-do-processo.md --}}
@extends('reports.layout')

@section('titulo', 'Relatório do Processo')
@section('rodape_hash', \App\Support\PdfReport::hashDocumento('processo', $processo->id, $processo->numero_cnj))
@section('rodape_doc_tipo', 'proc')
@section('meta')
    <div class="mono">{{ $processo->numero_formatado ?: $processo->numero_cnj }}</div>
    <div>{{ $recorte['rotulo'] }}</div>
@endsection

{{-- A ressalva viaja com o documento, em todas as páginas: fora do produto ninguém viu a tela
     onde ela estava. --}}
@section('rodape_nota', 'Serviço auxiliar de acompanhamento processual. Não substitui a consulta ao Diário de Justiça nem ao sistema do tribunal, e não constitui aviso oficial de prazo.')

@section('conteudo')
    @include('reports.processo._processo', [
        'processo' => $processo,
        'eventos' => $eventos,
        'previaValor' => $previaValor,
        'calculoSalvo' => $calculoSalvo ?? null,
        'recorte' => $recorte,
    ])
@endsection
