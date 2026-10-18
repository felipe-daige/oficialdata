@php
    /** @var array $memoria */
    /** @var array $form */

    // Centavos → R$ só aqui, na borda de saída. O cálculo nunca sai do inteiro.
    $brl = fn ($cents) => 'R$ '.number_format(((int) $cents) / 100, 2, ',', '.');
    $dt = fn (?string $iso) => empty($iso) ? '—' : \Carbon\Carbon::parse($iso)->format('d/m/Y');

    $tipoLabel = ['debito' => 'Débito', 'credito' => 'Crédito', 'custas' => 'Custas', 'despesas' => 'Despesas'];
    $modeloPdf = $modeloPdf ?? 'completo';
    $completo = $modeloPdf === 'completo';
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

{{-- Tabelas de juntada: escala aprovada pelo usuário na referência Jusfy. --}}
@push('estilos')
@include('autenticado.calculos._pdf-estilos')
@endpush

@section('conteudo')
    @include('reports.partials._sintese', [
        'tituloSintese' => 'Resultado da atualização',
        'fonteSintese' => 'Parâmetros do usuário e séries dos índices declarados na memória',
        'dataSintese' => \App\Support\HoraBr::de($geradoEm),
        'indicadoresSintese' => [['label' => 'Total devido', 'valor' => $brl($memoria['total_devido_cents'] ?? $memoria['total_geral_cents'] ?? 0)], ['label' => 'Lançamentos', 'valor' => count($linhas)]],
        'textoSintese' => '',
        'apontamentosSintese' => [],
        'pendenciasSintese' => !empty($memoria['defasado']) ? ['Índice ainda não publicado para todo o período; valor limitado à última competência disponível.'] : [],
        'detalhesSintese' => 'lançamentos, critérios e totais',
    ])


    <div class="calculo-identificacao">
        <div class="calculo-titulo">{{ $completo ? 'Memória de cálculo' : 'Resumo do cálculo' }}</div>
        <table class="calculo-partes">
            <tr><td colspan="2"><span class="calculo-rotulo">Processo</span><div class="calculo-ident-valor">{{ ($form['numero_processo'] ?? null) ?: '—' }}</div></td></tr>
            <tr>
                <td><span class="calculo-rotulo">Parte autora</span><div class="calculo-ident-valor">{{ ($form['parte_autora'] ?? null) ?: '—' }}</div></td>
                <td><span class="calculo-rotulo">Parte ré</span><div class="calculo-ident-valor">{{ ($form['parte_re'] ?? null) ?: '—' }}</div></td>
            </tr>
        </table>
        <div class="calculo-criterios">Atualizado até {{ $corrigidoAte }} · {{ $memoria['regime_label'] ?? '—' }}</div>
    </div>

    @if(! $completo && collect($linhas)->contains(fn ($l) => !empty($l['vencimento'])))
    <div class="secao">
        <div class="secao-header">Parcelas e vencimentos</div>
        <div class="secao-body">
            <p class="small">Juros simples proporcionais · mês de 30 dias.</p>
            <table class="table"><thead><tr><th>Parcela</th><th>Vencimento</th><th class="right">Original</th><th class="right">Correção</th><th class="right">Juros</th><th class="right">A pagar</th></tr></thead><tbody>
                @foreach($linhas as $l)
                    <tr><td>{{ ($l['descricao'] ?? null) ?: $loop->iteration }}<br><span class="small">{{ $tipoLabel[$l['tipo'] ?? ''] ?? '—' }} · base {{ $dt($l['data'] ?? null) }}</span></td><td>{{ $dt($l['vencimento'] ?? null) }}</td><td class="right mono">{{ $brl($l['valor_original_cents']) }}</td><td class="right mono">{{ $brl($l['correcao_cents']) }}</td><td class="right mono">{{ $brl($l['juros_cents']) }}</td><td class="right mono">{{ $brl($l['subtotal_cents']) }}</td></tr>
                @endforeach
                <tr><td colspan="5"><b>Total das parcelas</b></td><td class="right mono"><b>{{ $brl($memoria['total_devido_cents']) }}</b></td></tr>
            </tbody></table>
        </div>
    </div>
    @endif

    @if(! $completo && $linhas !== [] && ! collect($linhas)->contains(fn ($l) => ! empty($l['vencimento'])))
    <div class="secao">
        <div class="secao-header">Valores nominais</div>
        <div class="secao-body">
            <table class="table">
                <thead><tr><th>Lançamento</th><th>Tipo</th><th>Data base</th><th class="right">Valor nominal</th></tr></thead>
                <tbody>
                    @foreach($linhas as $l)
                        <tr>
                            <td>{{ ($l['descricao'] ?? null) ?: 'Lançamento '.$loop->iteration }}</td>
                            <td>{{ $tipoLabel[$l['tipo'] ?? ''] ?? '—' }}</td>
                            <td>{{ $dt($l['data'] ?? null) }}</td>
                            <td class="right mono">{{ ($l['tipo'] ?? '') === 'credito' ? '− ' : '' }}{{ $brl($l['valor_original_cents'] ?? 0) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

    @if($completo)
    <div class="secao">
        <div class="secao-header">
            Lançamentos
            <span class="meta">{{ count($linhas) }} lançamento(s)</span>
        </div>
        <div class="secao-body">
            @if($linhas === [])
                <p class="muted">Nenhum lançamento informado.</p>
            @else
                <table class="table lancamentos">
                    <thead><tr>
                        <th style="width:46%">Lançamento / critérios</th>
                        <th class="right" style="width:18%">Original (R$)</th>
                        <th class="right" style="width:18%">Corrigido (R$)</th>
                        <th class="right" style="width:18%">Juros (R$)</th>
                    </tr></thead>
                    @foreach($linhas as $l)
                    <tbody class="lancamento-grupo">
                        <tr>
                            <td>
                                <b>{{ $loop->iteration }}. {{ $tipoLabel[$l['tipo'] ?? ''] ?? ucfirst($l['tipo'] ?? '') }} — {{ ($l['descricao'] ?? null) ?: '—' }}</b>
                            </td>
                            @foreach(['valor_original_cents', 'valor_corrigido_cents', 'juros_cents'] as $campo)
                                <td class="right valor">{{ ($l['tipo'] ?? '') === 'credito' ? '− ' : '' }}{{ number_format(((int) ($l[$campo] ?? 0)) / 100, 2, ',', '.') }}</td>
                            @endforeach
                        </tr>
                        <tr><td colspan="4">
                                <div class="small">Base: {{ $dt($l['data'] ?? null) }} · Juros desde: {{ $dt($l['juros_desde'] ?? $l['data_inicio_juros'] ?? null) }} · Índice: {{ ($l['indice_label'] ?? null) ?: '—' }}@if(! empty($l['vencimento'])) · Vencimento: {{ $dt($l['vencimento']) }}@endif</div>
                                @foreach(($l['trechos'] ?? []) as $t)
                                    <div class="small">
                                        {{ \App\Services\Correcao\CatalogoIndices::rotulo($t['indice']) }}:
                                        {{ $mesAno($t['mes_de']) }} = {{ $numIndice($t['indice_de']) }}
                                        → {{ $mesAno($t['mes_ate']) }} = {{ $numIndice($t['indice_ate']) }};
                                        fator {{ number_format($t['fator'], 8, ',', '.') }}
                                    </div>
                                @endforeach
                                @if(! empty($l['vencimento']))
                                    <div class="small">A pagar: {{ $brl($l['subtotal_cents']) }}</div>
                                @endif
                        </td></tr>
                    </tbody>
                    @endforeach
                </table>
                @if($temRastreio)
                    <p class="small muted" style="margin-top:4px">
                        Fator = índice final ÷ índice anterior à data base. Corrigido = original × fator.
                    </p>
                @endif
            @endif
        </div>
    </div>

    @endif

    <div class="secao secao-totais">
        <div class="secao-header">Apuração</div>
        <div class="secao-body">
            <table class="table">
                <tbody>
                    <tr><td>Total de débitos (com juros)</td><td class="right mono">{{ $brl($memoria['total_debitos_cents'] ?? 0) }}</td></tr>
                    <tr><td>Total de créditos (com juros)</td><td class="right mono">− {{ $brl($memoria['total_creditos_cents'] ?? 0) }}</td></tr>
                    <tr><td>Juros (débitos − créditos)</td><td class="right mono">{{ $brl($memoria['juros_total_cents'] ?? 0) }}</td></tr>
                    <tr><td><b>Principal atualizado</b></td><td class="right mono"><b>{{ $brl($memoria['principal_atualizado_cents'] ?? 0) }}</b></td></tr>
                    @if(($memoria['multa_cents'] ?? 0) != 0)
                    <tr><td>Multa</td><td class="right mono">{{ $brl($memoria['multa_cents'] ?? 0) }}</td></tr>
                    @endif
                    @if(($memoria['total_custas_cents'] ?? 0) != 0)
                    <tr><td>Custas e despesas</td><td class="right mono">{{ $brl($memoria['total_custas_cents'] ?? 0) }}</td></tr>
                    @endif
                    <tr>
                        <td style="border-top:1.5px solid #1f2937"><b>TOTAL GERAL</b></td>
                        <td class="right mono" style="border-top:1.5px solid #1f2937"><b>{{ $brl($memoria['total_geral_cents'] ?? 0) }}</b></td>
                    </tr>
                    @if(($memoria['sucumbenciais_cents'] ?? 0) != 0 || ($memoria['contratados_cents'] ?? 0) != 0 || ($memoria['cumprimento_cents'] ?? 0) != 0)

                    <tr><td>Honorários · Sucumbenciais</td><td class="right mono">{{ $brl($memoria['sucumbenciais_cents'] ?? 0) }}</td></tr>
                    @if(($memoria['contratados_cents'] ?? 0) != 0)
                    <tr><td>Contratados (a cargo do cliente; fora do total devido)</td><td class="right mono">{{ $brl($memoria['contratados_cents'] ?? 0) }}</td></tr>
                    @endif
                    @if(($memoria['cumprimento_cents'] ?? 0) != 0)
                        <tr><td>Honorários · Cumprimento de sentença (art. 523)</td><td class="right mono">{{ $brl($memoria['cumprimento_cents']) }}</td></tr>
                    @endif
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
        </div>
    </div>

    {{-- Quem publica cada índice usado e de onde a série foi baixada — é o que a parte contrária
         e o perito conferem. A base legal entra na busca porque cita a SELIC dos juros da Taxa
         Legal, que não aparece no rótulo das linhas. --}}
    @php
        $fontesIndices = \App\Services\Correcao\CatalogoIndices::citadosEm(array_merge(
            array_column($linhas, 'indice_label'),
            [$memoria['regime_label'] ?? null, $memoria['base_legal'] ?? null],
        ));
    @endphp
    @if($completo && $fontesIndices !== [])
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
                    <p class="small">
                        Índice ainda não publicado para o mês-alvo — valores corrigidos até {{ $memoria['corrigido_ate'] ?? '—' }}.
                    </p>
                @endif
                @foreach(($memoria['avisos'] ?? []) as $aviso)
                    <p class="small">{{ $aviso }}</p>
                @endforeach
                @if(! empty($memoria['erro']))
                    <p class="small">{{ $memoria['erro'] }}</p>
                @endif
            </div>
        </div>
    @endif

    <p class="small muted" style="margin-top:10px; border-top:1px solid #e5e7eb; padding-top:6px">
        <b>Base legal:</b> {{ $memoria['base_legal'] ?? '—' }}
    </p>
@endsection
