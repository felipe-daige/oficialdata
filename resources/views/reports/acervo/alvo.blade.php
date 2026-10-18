{{-- A ficha de UM alvo, fora de qualquer investigação.

     🔴 Reusa o MESMO parcial `_ficha` do dossiê. Escrever uma segunda montagem daria duas verdades
     sobre o mesmo documento, e a que ninguém olha é a que fica errada. --}}
@extends('reports.layout')

@section('titulo', 'Ficha do alvo')
@section('rodape_hash', $hashDoc)

@section('meta')
    <div>Alvo: {{ $ficha['rotulo'] }}</div>
    <div>Emitido em: {{ $emitidoEm }}</div>
@endsection

@section('rodape_nota')
    Reúne o que esta conta consultou sobre este documento — <strong>não é certidão, não prova
    titularidade e não afirma identidade de sócio com CPF mascarado</strong>. A ficha declara o que
    não afirma.
@endsection

@section('conteudo')

    @include('reports.dossie-investigacao._ficha', ['ficha' => $ficha, 'numero' => 1, 'primeiro' => true])

    {{-- 🔴 A folha de proveniência vem junto, e sem teto: uma ficha que lista bens sem dizer que
         consulta os trouxe, quando e a que custo é o mesmo despejo de painel que o mercado faz. --}}
    @if(!empty($ficha['proveniencia']))
        <div class="secao" style="page-break-before:always;">
            <div class="secao-header">Folha de proveniência<span class="meta">{{ count($ficha['proveniencia']) }} execução(ões)</span></div>
            <div class="secao-body">
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width:80px;">Quando</th>
                            <th style="width:80px;">Protocolo</th>
                            <th>Fontes do pedido</th>
                            <th style="width:60px;">Situação</th>
                            <th style="width:66px;" class="right">Custo</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($ficha['proveniencia'] as $linha)
                            <tr>
                                <td class="small mono">{{ $linha['consultado_em'] ? \Carbon\Carbon::parse($linha['consultado_em'])->format('d/m/Y H:i') : '—' }}</td>
                                <td class="small mono">{{ $linha['protocolo'] }}</td>
                                <td class="small">{{ $linha['fontes'] ? implode(' · ', $linha['fontes']) : '—' }}</td>
                                <td class="small">
                                    {{ $linha['status'] }}
                                    @if($linha['erro'])
                                        <div class="muted">{{ \Illuminate\Support\Str::limit((string) $linha['erro'], 70) }}</div>
                                    @endif
                                </td>
                                <td class="small right mono">{{ \App\Support\Dinheiro::brl($linha['custo']) }}{{ $linha['rateado'] ? '*' : '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="small muted" style="margin-top:4px;">
                    Custo é rateio do lote; <strong>*</strong> marca a linha dividida entre mais de um
                    alvo. Execução com erro foi tentada e não respondida — não é resultado negativo.
                </div>
            </div>
        </div>
    @endif

@endsection
