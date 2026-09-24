@php
    /** @var array $memoria */
    /** @var array $form */
    use App\Support\Reports\ReportTheme;

    // Centavos → R$ só aqui, na borda de saída. O cálculo nunca sai do inteiro.
    $brl = fn ($cents) => 'R$ '.number_format(((int) $cents) / 100, 2, ',', '.');
    $dt = fn (?string $iso) => empty($iso) ? '—' : \Carbon\Carbon::parse($iso)->format('d/m/Y');

    $tipoLabel = ['debito' => 'Débito', 'credito' => 'Crédito', 'custas' => 'Custas', 'despesas' => 'Despesas'];
    $linhas = $memoria['linhas'] ?? [];

    // Rastreio da correção: '2025-01' → '01/2025'; número-índice com as casas que a série tem
    // (IPCA do SIDRA vem com 2; série acumulada pelo sistema, até 6) — o perito refaz a conta
    // com o número impresso, então cortar casa aqui mudaria o fator dele.
    $mesAno = fn (string $ym) => substr($ym, 5, 2).'/'.substr($ym, 0, 4);
    $numIndice = function (float $v): string {
        $txt = rtrim(rtrim(number_format($v, 6, ',', '.'), '0'), ',');
        $casas = str_contains($txt, ',') ? strlen(substr($txt, strpos($txt, ',') + 1)) : 0;

        return $casas >= 2 ? $txt : number_format($v, 2, ',', '.');
    };
    $temRastreio = collect($linhas)->contains(fn ($l) => ! empty($l['trechos']));

    // "Corrigido até" tem duas fontes: o mês real alcançado quando o índice está
    // defasado, senão a data pedida. O jusdock caía em Carbon::parse(null) = hoje
    // quando não havia data — aqui isso vira "—".
    $corrigidoAte = ! empty($memoria['corrigido_ate'])
        ? $memoria['corrigido_ate']
        : (! empty($form['data_correcao']) ? \Carbon\Carbon::parse($form['data_correcao'])->format('m/Y') : '—');
@endphp
@extends('reports.layout')

@section('titulo', ($form['titulo'] ?? null) ?: 'Memória de Cálculo — Atualização de Débito Judicial')
{{-- Código de integridade + QR de conferência no rodapé, como nos demais relatórios. --}}
@section('rodape_hash', \App\Support\PdfReport::hashDocumento('atualizacao', json_encode($form), (string) ($memoria['total'] ?? '')))
@section('rodape_doc_tipo', 'doc')

@section('meta')
    <div>{{ $memoria['regime_label'] ?? '' }}</div>
    <div>Corrigido até: {{ $corrigidoAte }}</div>
@endsection

@section('conteudo')

    <div class="secao">
        <div class="secao-header">
            Identificação
            {{-- Fuso de São Paulo, como o "gerado em" do cabeçalho: `now()` do Laravel é UTC e o
                 mesmo documento saía com duas horas diferentes (3h de distância). --}}
            <span class="meta">Emitido em {{ \App\Support\HoraBr::de($geradoEm) }}</span>
        </div>
        <div class="secao-body">
            <table class="ident">
                <tr>
                    <td>
                        <div class="ident-k">Título</div>
                        <div class="ident-v">{{ ($form['titulo'] ?? null) ?: '—' }}</div>
                    </td>
                    <td>
                        <div class="ident-k">Processo</div>
                        <div class="ident-v mono">{{ ($form['numero_processo'] ?? null) ?: '—' }}</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <div class="ident-k">Parte autora</div>
                        <div class="ident-v">{{ ($form['parte_autora'] ?? null) ?: '—' }}</div>
                    </td>
                    <td>
                        <div class="ident-k">Parte ré</div>
                        <div class="ident-v">{{ ($form['parte_re'] ?? null) ?: '—' }}</div>
                    </td>
                </tr>
            </table>
        </div>
    </div>

    <div class="secao">
        <div class="secao-header">
            Memória de cálculo
            <span class="meta">{{ count($linhas) }} lançamento(s)</span>
        </div>
        <div class="secao-body">
            @if($linhas === [])
                <p class="muted">Nenhum lançamento informado.</p>
            @else
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width:9%">Tipo</th>
                            <th style="width:25%">Descrição</th>
                            <th style="width:10%">Data base</th>
                            <th style="width:10%">Juros desde</th>
                            <th style="width:10%">Índice</th>
                            <th class="right" style="width:12%">Original</th>
                            <th class="right" style="width:12%">Corrigido</th>
                            <th class="right" style="width:12%">Juros</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($linhas as $l)
                            <tr>
                                <td>{{ $tipoLabel[$l['tipo'] ?? ''] ?? ucfirst($l['tipo'] ?? '') }}</td>
                                <td>{{ $l['descricao'] ?: '—' }}</td>
                                <td>{{ $dt($l['data'] ?? null) }}</td>
                                <td>{{ $dt($l['juros_desde'] ?? $l['data_inicio_juros'] ?? null) }}</td>
                                <td>{{ $l['indice_label'] ?: '—' }}</td>
                                <td class="right mono">{{ $brl($l['valor_original_cents'] ?? 0) }}</td>
                                <td class="right mono">{{ $brl($l['valor_corrigido_cents'] ?? 0) }}</td>
                                <td class="right mono">{{ $brl($l['juros_cents'] ?? 0) }}</td>
                            </tr>
                            @if(! empty($l['trechos']))
                                <tr>
                                    <td></td>
                                    <td colspan="7" class="small muted" style="padding-top:0">
                                        @foreach($l['trechos'] as $t)
                                            <div class="mono">
                                                {{ \App\Services\Correcao\CatalogoIndices::rotulo($t['indice']) }}:
                                                {{ $mesAno($t['mes_de']) }} = {{ $numIndice($t['indice_de']) }}
                                                → {{ $mesAno($t['mes_ate']) }} = {{ $numIndice($t['indice_ate']) }}
                                                · fator {{ number_format($t['fator'], 8, ',', '.') }}
                                            </div>
                                        @endforeach
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
                @if($temRastreio)
                    <p class="small muted" style="margin-top:4px">
                        Fator = número-índice do mês final ÷ número-índice do mês anterior ao da data base (a inflação do mês da data base entra, como na Calculadora do Cidadão do BCB). Valor corrigido = original × fator.
                    </p>
                @endif
            @endif
        </div>
    </div>

    <div class="secao">
        <div class="secao-header">Apuração</div>
        <div class="secao-body">
            <table class="table">
                <tbody>
                    <tr><td>Total de débitos (com juros)</td><td class="right mono">{{ $brl($memoria['total_debitos_cents'] ?? 0) }}</td></tr>
                    <tr><td>Total de créditos (com juros)</td><td class="right mono">− {{ $brl($memoria['total_creditos_cents'] ?? 0) }}</td></tr>
                    <tr><td>Juros (débitos − créditos)</td><td class="right mono">{{ $brl($memoria['juros_total_cents'] ?? 0) }}</td></tr>
                    <tr><td><b>Principal atualizado</b></td><td class="right mono"><b>{{ $brl($memoria['principal_atualizado_cents'] ?? 0) }}</b></td></tr>
                    <tr><td>Multa</td><td class="right mono">{{ $brl($memoria['multa_cents'] ?? 0) }}</td></tr>
                    <tr><td>Custas e despesas</td><td class="right mono">{{ $brl($memoria['total_custas_cents'] ?? 0) }}</td></tr>
                    <tr>
                        <td style="border-top:1.5px solid #1f2937"><b>TOTAL GERAL</b></td>
                        <td class="right mono" style="border-top:1.5px solid #1f2937"><b>{{ $brl($memoria['total_geral_cents'] ?? 0) }}</b></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Honorários ficam em seção própria de propósito: são calculados SOBRE o
         principal, não são parcelas dentro do total geral. Zerados os dois, a seção some — ocupava
         meia página dizendo "R$ 0,00" duas vezes. --}}
    @if(($memoria['sucumbenciais_cents'] ?? 0) != 0 || ($memoria['contratados_cents'] ?? 0) != 0 || ($memoria['cumprimento_cents'] ?? 0) != 0)
    <div class="secao">
        <div class="secao-header">Honorários</div>
        <div class="secao-body">
            <table class="table">
                <tbody>
                    <tr><td>Sucumbenciais</td><td class="right mono">{{ $brl($memoria['sucumbenciais_cents'] ?? 0) }}</td></tr>
                    <tr><td>Contratados</td><td class="right mono">{{ $brl($memoria['contratados_cents'] ?? 0) }}</td></tr>
                    @if(($memoria['cumprimento_cents'] ?? 0) != 0)
                        <tr><td>Cumprimento de sentença (art. 523)</td><td class="right mono">{{ $brl($memoria['cumprimento_cents']) }}</td></tr>
                    @endif
                    {{-- Total devido mora AQUI, depois dos honorários: é o total geral + o que o réu paga
                         de honorários (sucumbência e 523). Contratados não entram — são do cliente. --}}
                    @if(($memoria['total_devido_cents'] ?? null) !== null && ($memoria['total_devido_cents'] ?? 0) !== ($memoria['total_geral_cents'] ?? 0))
                        <tr>
                            <td style="border-top:1.5px solid #1f2937"><b>TOTAL DEVIDO (com honorários do réu)</b></td>
                            <td class="right mono" style="border-top:1.5px solid #1f2937"><b>{{ $brl($memoria['total_devido_cents']) }}</b></td>
                        </tr>
                    @endif
                </tbody>
            </table>
            <p class="small muted" style="margin-top:4px">
                Sucumbenciais, contratados e cumprimento são independentes — nenhum entra na base de cálculo do outro.
            </p>
        </div>
    </div>
    @endif

    {{-- Quem publica cada índice usado e de onde a série foi baixada — é o que a parte contrária
         e o perito conferem. A base legal entra na busca porque cita a SELIC dos juros da Taxa
         Legal, que não aparece no rótulo das linhas. --}}
    @php
        $fontesIndices = \App\Services\Correcao\CatalogoIndices::citadosEm(array_merge(
            array_column($linhas, 'indice_label'),
            [$memoria['regime_label'] ?? null, $memoria['base_legal'] ?? null],
        ));
    @endphp
    @if($fontesIndices !== [])
        <div class="secao">
            <div class="secao-header">Fontes dos índices</div>
            <div class="secao-body">
                @foreach($fontesIndices as $slugIndice)
                    <p class="small">{{ \App\Services\Correcao\CatalogoIndices::citacao($slugIndice) }}</p>
                @endforeach
            </div>
        </div>
    @endif

    @if(! empty($memoria['defasado']) || ! empty($memoria['avisos']) || ! empty($memoria['erro']))
        <div class="secao">
            <div class="secao-header">Ressalvas</div>
            <div class="secao-body">
                @if(! empty($memoria['defasado']))
                    <p class="small" style="color: {{ ReportTheme::ALERTA }}">
                        Índice ainda não publicado para o mês-alvo — valores corrigidos até {{ $memoria['corrigido_ate'] ?? '—' }}.
                    </p>
                @endif
                @foreach(($memoria['avisos'] ?? []) as $aviso)
                    <p class="small" style="color: {{ ReportTheme::ALERTA }}">{{ $aviso }}</p>
                @endforeach
                @if(! empty($memoria['erro']))
                    <p class="small" style="color: {{ ReportTheme::IRREGULAR }}">{{ $memoria['erro'] }}</p>
                @endif
            </div>
        </div>
    @endif

    <p class="small muted" style="margin-top:10px; border-top:1px solid #e5e7eb; padding-top:6px">
        <b>Base legal:</b> {{ $memoria['base_legal'] ?? '—' }}
    </p>
@endsection
