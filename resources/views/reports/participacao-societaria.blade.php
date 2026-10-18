@extends('reports.layout')

@section('titulo', 'Participação societária — Receita Federal')
@section('rodape_hash', $hashDoc)

@section('meta')
    <div>Fonte: Quadro de sócios — Dados Abertos do CNPJ (Receita Federal)</div>
    <div>Emitido em: {{ $emitidoEm }}</div>
@endsection

@section('conteudo')
    {{--
        🔴 O veredito vem PRIMEIRO, e com a cor invertida em relação às certidões: aqui ACHAR é o
        resultado que o cliente comprou. Verde para achado, âmbar para ausência — nunca vermelho:
        não ter empresa não é irregularidade de ninguém. Mesma regra do PDF da Pesquisa Prévia.
    --}}
    @include('reports.partials._procedencia', ['fonteResultado' => 'Receita Federal — Dados Abertos do CNPJ', 'dataResultado' => $competencia ?: null, 'procedenciaResultado' => 'Base local de participação societária; critério e confiança descritos abaixo'])

    <div class="secao">
        <div class="secao-header">Resultado da pesquisa</div>
        <div class="secao-body">
            <table>
                <tr>
                    <td style="width:150px;">
                        @if($totalRegistros > 0)
                            <span class="badge" style="background-color:#047857;">
                                {{ $totalRegistros }} {{ $totalRegistros === 1 ? 'participação' : 'participações' }}
                            </span>
                        @else
                            <span class="badge" style="background-color:#b45309;">Nenhuma participação</span>
                        @endif
                    </td>
                    <td class="muted" style="font-size:9pt;">{{ $mensagem }}</td>
                </tr>
            </table>
        </div>
    </div>

    <div class="secao">
        <div class="secao-header">Dados da consulta</div>
        <div class="secao-body">
            <table class="table">
                <tr><td class="muted" style="width:190px;">Pesquisado</td><td>{{ $alvoNome !== '' ? $alvoNome : '—' }}</td></tr>
                <tr><td class="muted">Documento pesquisado</td><td class="mono">{{ $documento !== '' ? $documento : '—' }}</td></tr>
                <tr><td class="muted">Base consultada</td><td>Quadro de sócios dos Dados Abertos do CNPJ, publicados pela Receita Federal — cobertura nacional</td></tr>
                <tr><td class="muted">Competência da base</td><td>{{ $competencia !== '' ? $competencia : '—' }}</td></tr>
                <tr><td class="muted">Critério de casamento</td><td>{{ $criterio }}</td></tr>
                <tr><td class="muted">Grau de confiança</td><td>{{ $confianca }}</td></tr>
                <tr><td class="muted">Participações ativas</td><td>{{ count($ativas) }}</td></tr>
                <tr><td class="muted">Participações encerradas</td><td>{{ count($encerradas) }}</td></tr>
                <tr><td class="muted">Data/hora da consulta</td><td>{{ $emitidoEm }}</td></tr>
            </table>
        </div>
    </div>

    @foreach([['Participações ativas', $ativas, false], ['Participações encerradas', $encerradas, true]] as [$titulo, $linhas, $encerrada])
        @if($linhas !== [])
            <div class="secao">
                <div class="secao-header">{{ $titulo }}</div>
                <div class="secao-body">
                    @foreach($linhas as $p)
                        <x-empresa-pdf :nome="$p['razao_social'] ?? null" :documento="$p['cnpj'] ?? null"
                            :campos="['Nome fantasia' => $p['nome_fantasia'] ?? null, 'Ficha cadastral' => $p['ficha'] ?? null, 'Endereço' => $p['endereco'] ?? null, 'Vínculo do pesquisado' => $p['qualificacao'] ?? null, 'Entrada no quadro' => $p['data_entrada'] ?? null, ($encerrada ? 'Saída detectada' : 'Situação cadastral') => ($encerrada ? $p['saida_detectada_em'] : $p['situacao_cadastral']) ?? null]"
                            :socios="$p['socios'] ?: null" fonte-socios="Receita Federal (dados abertos)" />
                    @endforeach
                </div>
            </div>
        @endif
    @endforeach

    {{--
        A prova de ALCANCE, o mesmo papel que as estatísticas do ONR cumprem no PDF da Pesquisa
        Prévia: "nada consta" só vale como peça se vier com o que foi varrido. Aqui o alcance é
        nacional e a base é nominal, então o que precisa ficar impresso é a competência e o
        critério — sem eles, uma ausência não é aferível por ninguém.
    --}}
    <div class="secao">
        <div class="secao-header">Alcance e limites da pesquisa</div>
        <div class="secao-body">
            <table class="table">
                <tr><td class="muted" style="width:190px;">Abrangência</td><td>Nacional — todas as unidades da federação, sem recorte por junta comercial</td></tr>
                <tr><td class="muted">Atualização da origem</td><td>Mensal. Entrada ou saída ocorrida depois da competência acima ainda não consta.</td></tr>
                <tr><td class="muted">Data de saída</td><td>Apurada por diferença entre competências: é o mês em que a linha deixou de constar, não a data do arquivamento na junta comercial.</td></tr>
                @if($detalhadas !== null)
                    <tr><td class="muted">Empresas com ficha completa</td><td>{{ $detalhadas }} de {{ $totalRegistros }} — as demais constam com o CNPJ apurado na base de sócios.</td></tr>
                @endif
            </table>
        </div>
    </div>

    <div class="card-slate" style="margin-top:6px;">
        <span class="muted" style="font-size:9pt;">
            Este comprovante é gerado pelo OficialData e atesta que a pesquisa acima foi realizada na
            data indicada, sobre os Dados Abertos do CNPJ publicados pela Receita Federal.
            <strong>Não é certidão e não tem fé pública</strong> — a Receita não emite documento para
            esta consulta, e a base é republicada mensalmente. O resultado é <strong>indício</strong>:
            a Receita publica o CPF do sócio mascarado, e o casamento é feito por máscara mais nome
            completo, de modo que homônimo de nome comum pode aparecer. Para elevar uma participação
            a registro oficial, emita a ficha da junta comercial do estado da empresa. O código de
            verificação (Doc, no rodapé) identifica esta consulta de forma reproduzível.
        </span>
    </div>
@endsection
