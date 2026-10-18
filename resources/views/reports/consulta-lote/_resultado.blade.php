{{-- Resultado da fonte: manter a classificação do presenter, sem inferir regularidade. --}}
@php
    $corResultado = $bloco['badge']['hex'] ?? \App\Support\Reports\ReportTheme::NEUTRO;
    // Fonte de DADO não tem selo de certidão: o desfecho dela é o "Status da consulta" que o
    // presenter já traduz. Sem isto a JUCESP abria cada alvo com "Resultado não informado"
    // sobre empresas encontradas (lote 755, 2026-09-24).
    $statusConsulta = collect($bloco['itens'] ?? [])->first(fn ($item) => in_array($item['label'] ?? '', ['Status da consulta', 'Situação da busca'], true))['valor'] ?? null;
    $rotuloResultado = $bloco['badge']['label'] ?? $statusConsulta ?? 'Resultado não informado';
    // Campos curtos lado a lado; textos extensos fluem fora de células indivisíveis do dompdf.
    $gruposCampos = [];
    $curtos = [];
    foreach (($bloco['itens'] ?? []) as $item) {
        $item['documento'] = (bool) preg_match('/^(CPF|CNPJ|CPF\s*\/\s*CNPJ)$/iu', trim((string) $item['label']));
        if (mb_strlen((string) $item['valor']) > 110 || str_contains((string) $item['valor'], "\n")) {
            if ($curtos) {
                $gruposCampos[] = ['campos' => $curtos, 'longo' => false];
                $curtos = [];
            }
            $gruposCampos[] = ['campos' => [$item], 'longo' => true];
        } else {
            $curtos[] = $item;
            if (count($curtos) === 2) {
                $gruposCampos[] = ['campos' => $curtos, 'longo' => false];
                $curtos = [];
            }
        }
    }
    if ($curtos) {
        $gruposCampos[] = ['campos' => $curtos, 'longo' => false];
    }
@endphp
<div class="resultado-fonte">
    <div class="resultado-abertura" style="border-left-color: {{ $corResultado }};">
        <div class="resultado-fonte-nome"><span class="resultado-indice">{{ str_pad((string) $numero, 2, '0', STR_PAD_LEFT) }}</span> {{ $bloco['titulo'] }}</div>
        <div class="resultado-rotulo">Resultado da fonte</div>
        <div class="resultado-veredito">{{ $rotuloResultado }}</div>
        @include('reports.partials._procedencia', [
            'fonteResultado' => $bloco['titulo'],
            'dataResultado' => collect($bloco['itens'] ?? [])->first(fn ($item) => in_array($item['label'] ?? '', ['Data/hora da consulta', 'Data da consulta', 'Consultado em'], true))['valor'] ?? $dataFonte ?? null,
            'procedenciaResultado' => 'Resposta armazenada; confira as ressalvas e o comprovante da origem',
        ])
    </div>

    @if(($bloco['chave'] ?? '') === 'investigativa_cpf')
        <div class="resultado-nota">
            <strong>Dados retornados pela busca</strong><br>
            @foreach(($bloco['listas'] ?? []) as $lista)
                {{ $lista['titulo'] }}: {{ count($lista['linhas'] ?? []) }}{{ $loop->last ? '.' : ' · ' }}
            @endforeach
        </div>
    @endif

    @if(!empty($bloco['mensagem']))
        <div class="resultado-mensagem">{{ $bloco['mensagem'] }}</div>
    @endif

    @if(!empty($bloco['ressalvas_leitura']))
        <div class="resultado-ressalva">
            <div class="resultado-legenda">Como ler esta certidão</div>
            @foreach($bloco['ressalvas_leitura'] as $ressalva)
                <div>{{ is_array($ressalva) ? $ressalva['texto'] : $ressalva }}</div>
            @endforeach
        </div>
    @endif

    @foreach($gruposCampos as $grupo)
        @if($grupo['longo'])
            <div class="resultado-campo-longo">
                <div class="resultado-campo-label">{{ $grupo['campos'][0]['label'] }}</div>
                <div class="resultado-campo-valor">@if($grupo['campos'][0]['documento'])<x-documento-pdf :valor="$grupo['campos'][0]['valor']" />@else{{ $grupo['campos'][0]['valor'] }}@endif</div>
            </div>
        @else
            <table class="resultado-campos">
                <tr>
                    @foreach($grupo['campos'] as $item)
                        <td>
                            <div class="resultado-campo-label">{{ $item['label'] }}</div>
                            <div class="resultado-campo-valor">@if($item['documento'])<x-documento-pdf :valor="$item['valor']" />@else{{ $item['valor'] }}@endif</div>
                        </td>
                    @endforeach
                    @if(count($grupo['campos']) === 1)<td></td>@endif
                </tr>
            </table>
        @endif
    @endforeach

    @foreach(($bloco['listas'] ?? []) as $lista)
        <div class="resultado-lista-titulo">{{ $lista['titulo'] }}</div>
        @foreach($lista['linhas'] as $linha)
            <div class="resultado-lista-item">{{ $linha }}</div>
        @endforeach
    @endforeach

    @if(!empty($bloco['nota']))
        <div class="resultado-nota"><span class="resultado-legenda">Observação</span><br>{{ $bloco['nota'] }}</div>
    @endif

</div>
