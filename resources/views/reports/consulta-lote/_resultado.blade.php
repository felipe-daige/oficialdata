{{-- Resultado da fonte: manter a classificação do presenter, sem inferir regularidade. --}}
@php
    $corResultado = $bloco['badge']['hex'] ?? \App\Support\Reports\ReportTheme::NEUTRO;
    // Valor a receber no Banco Central é achado a favor, não pendência: sem vermelho no PDF.
    if (($bloco['chave'] ?? '') === 'bcb_valores_receber' && $corResultado === \App\Support\CertidaoBadge::HEX_IRREGULAR) {
        $corResultado = '#0f766e';
    }
    // Fonte de DADO não tem selo de certidão: o desfecho dela é o "Status da consulta" que o
    // presenter já traduz. Sem isto a JUCESP abria cada alvo com "Resultado não informado"
    // sobre empresas encontradas (lote 755, 2026-09-24).
    $statusConsulta = collect($bloco['itens'] ?? [])->first(fn ($item) => in_array($item['label'] ?? '', ['Status da consulta', 'Situação da busca'], true))['valor'] ?? null;
    $rotuloResultado = $bloco['badge']['label'] ?? $statusConsulta ?? 'Resultado não informado';
    // Campos curtos lado a lado; textos extensos fluem fora de células indivisíveis do dompdf.
    $gruposCampos = [];
    $curtos = [];
    foreach (($bloco['itens'] ?? []) as $item) {
        // O desfecho já está no topo do cartão: o campo que só o repete não ocupa uma linha.
        if (in_array($item['label'] ?? '', ['Status da consulta', 'Situação da busca', 'Situação informada'], true)
            && mb_strtolower(trim((string) $item['valor'])) === mb_strtolower(trim((string) $rotuloResultado))) {
            continue;
        }
        $item['documento'] = (bool) preg_match('/^(CPF|CNPJ|CPF\s*\/\s*CNPJ)$/iu', trim((string) $item['label']));
        if (mb_strlen((string) $item['valor']) > 110 || str_contains((string) $item['valor'], "\n")) {
            if ($curtos) {
                $gruposCampos[] = ['campos' => $curtos, 'longo' => false];
                $curtos = [];
            }
            $gruposCampos[] = ['campos' => [$item], 'longo' => true];
        } else {
            // Três por linha quando os três valores são curtos; senão, dois. Em lote com dezenas
            // de fontes, é o que mais encurta o detalhamento sem tirar nenhum campo.
            $compacto = fn (array $campo) => mb_strlen((string) $campo['valor']) <= 30 && mb_strlen((string) $campo['label']) <= 30;
            if (count($curtos) === 2 && ! ($compacto($item) && $compacto($curtos[0]) && $compacto($curtos[1]))) {
                $gruposCampos[] = ['campos' => $curtos, 'longo' => false];
                $curtos = [];
            }
            $curtos[] = $item;
            if (count($curtos) === 3) {
                $gruposCampos[] = ['campos' => $curtos, 'longo' => false];
                $curtos = [];
            }
        }
    }
    if ($curtos) {
        $gruposCampos[] = ['campos' => $curtos, 'longo' => false];
    }
    [$listasAlerta, $listasComuns] = collect($bloco['listas'] ?? [])
        ->partition(fn ($lista) => preg_match('/restri|gravame|impedimento|bloqueio/iu', (string) ($lista['titulo'] ?? '')) && count($lista['linhas'] ?? []));
@endphp
<div class="resultado-fonte">
    <div class="resultado-abertura" style="border-left-color: {{ $corResultado }};">
        <table class="resultado-topo">
            <tr>
                <td>@if(empty($semIndice))<span class="resultado-indice">{{ str_pad((string) $numero, 2, '0', STR_PAD_LEFT) }}</span> @endif<span class="resultado-fonte-nome">{{ $bloco['titulo'] }}</span></td>
                <td class="resultado-veredito" style="color: {{ empty($bloco['badge']) ? '#14294a' : $corResultado }};">{{ $rotuloResultado }}</td>
            </tr>
        </table>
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
            <div class="resultado-legenda">Abrangência desta fonte</div>
            @foreach($bloco['ressalvas_leitura'] as $ressalva)
                <div>{{ is_array($ressalva) ? $ressalva['texto'] : $ressalva }}</div>
            @endforeach
        </div>
    @endif

    {{-- Restrição, gravame ou bloqueio vem ANTES dos campos: é o que o leitor procura primeiro. --}}
    @foreach($listasAlerta as $lista)
        @include('reports.consulta-lote._lista-resultado', ['lista' => $lista])
    @endforeach

    @foreach($gruposCampos as $grupo)
        @if($grupo['longo'])
            <div class="resultado-campo-longo">
                <div class="resultado-campo-label">{{ $grupo['campos'][0]['label'] }}</div>
                <div class="resultado-campo-valor">@if($grupo['campos'][0]['documento'])<x-documento-pdf :valor="$grupo['campos'][0]['valor']" />@else{{ $grupo['campos'][0]['valor'] }}@endif</div>
            </div>
        @else
            @php $colunasGrupo = count($grupo['campos']) === 3 ? 3 : 2; @endphp
            <table class="resultado-campos">
                <tr>
                    @foreach($grupo['campos'] as $item)
                        <td style="width: {{ 100 / $colunasGrupo }}%;">
                            <div class="resultado-campo-label">{{ $item['label'] }}</div>
                            <div class="resultado-campo-valor">@if($item['documento'])<x-documento-pdf :valor="$item['valor']" />@else{{ $item['valor'] }}@endif</div>
                        </td>
                    @endforeach
                    @for($vazioCampo = count($grupo['campos']); $vazioCampo < $colunasGrupo; $vazioCampo++)<td style="width: {{ 100 / $colunasGrupo }}%;"></td>@endfor
                </tr>
            </table>
        @endif
    @endforeach

    @foreach($listasComuns as $lista)
        @include('reports.consulta-lote._lista-resultado', ['lista' => $lista])
    @endforeach

    @if(!empty($bloco['nota']))
        <div class="resultado-nota"><span class="resultado-legenda">Observação</span><br>{{ $bloco['nota'] }}</div>
    @endif

</div>
