{{-- Crédito Completo nos relatórios: a resposta, quem cobra, protestos à parte e o score de cada base. --}}
@php
    $reais = fn ($valor) => $valor === null ? 'Valor Não Informado' : \App\Support\Dinheiro::brl($valor);
    $plural = fn (int $n, string $um, string $varios) => $n.' '.($n === 1 ? $um : $varios);
    $totalCredores = $totalCredores ?? count($reunido['credores']);
    $protestos = $reunido['protestos'];
    $temProtesto = ($protestos['quantidade'] ?? 0) > 0;
    $nomes = array_column($reunido['bases'], 'nome', 'chave');
    $celula = 'padding: 7px 0; border: 0; border-top: 1px solid #dce2ea; vertical-align: middle; text-align: left; background: none;';
    $apoio = 'font-size: 9pt; line-height: 12pt; color: #45536a;';
    $titulo = 'margin: 16px 0 6px; font-size: 13pt; line-height: 16pt; font-weight: 700; color: #0e1a2b;';
@endphp
<div style="font-size: 11pt; line-height: 15pt; color: #0e1a2b;">
    @if ($continua ?? false)
        <div style="{{ $titulo }} margin-top: 0;">Quem Cobra, Continuação</div>
    @else
        <div style="font-size: 16pt; line-height: 20pt; font-weight: 700;">Paga em Dia?</div>
        <div style="margin: 4px 0 12px;">
            @if ($reunido['quantidade'] > 0)
                Consta dívida de <strong>{{ $reunido['total'] > 0 ? $reais($reunido['total']) : 'valor não informado' }}</strong> com {{ $plural($totalCredores, 'credor', 'credores') }}{!! $temProtesto ? ' e <strong>'.$plural((int) $protestos['quantidade'], 'protesto', 'protestos').'</strong> em cartório' : '' !!}.
            @else
                {{ \App\Services\Relatorios\CreditoRelatorio::frase($reunido) }}
            @endif
        </div>
    @endif

    @if ($reunido['credores'] !== [])
        @unless ($continua ?? false)<div style="{{ $titulo }}">Quem Cobra</div>@endunless
        <table style="width: 100%; border-collapse: collapse; font-size: 10pt; line-height: 13pt;">
            @foreach ($reunido['credores'] as $credor)
                <tr style="page-break-inside: avoid;">
                    <td style="{{ $celula }}"><strong>{{ \App\Services\Relatorios\Conhecer\DesenhoConhecer::cabe($credor['credor'] ?? 'Credor Não Informado', 510, 13.33, 'SemiBold') }}</strong>
                        <div style="{{ $apoio }}">{{ implode(', ', array_filter([$credor['ultima_data'] ?? null, ...array_map(fn ($b) => $nomes[$b] ?? null, $credor['bases'] ?? [])])) }}</div></td>
                    <td style="{{ $celula }} width: 150px; text-align: right;"><strong>{{ $reais($credor['valor']) }}</strong>
                        @if ($credor['valor'] > 0 && $reunido['total'] > 0)
                            <div style="width: 120px; height: 5px; margin: 4px 0 0 auto; border-radius: 3px; background-color: #e6ebf2;"><div style="width: {{ max(3, min(120, (int) round(120 * $credor['valor'] / $reunido['total']))) }}px; height: 5px; border-radius: 3px; background-color: #e8912d;"></div></div>
                        @endif
                    </td>
                </tr>
            @endforeach
        </table>
    @endif

    @unless ($continua ?? false)
        @if ($reunido['parcial'])<div style="{{ $apoio }}">Uma base informou mais registros ou valores do que detalhou.</div>@endif

        <table style="width: 100%; border-collapse: collapse; margin-top: 16px;"><tr>
            <td style="padding: 0 0 6px; border: 0; font-size: 13pt; line-height: 16pt; font-weight: 700; text-align: left;">Protestos em Cartório</td>
            <td style="padding: 0 0 6px; border: 0; width: 330px; text-align: right;"><strong>{{ $protestos === null ? 'Sem Resposta' : (! $temProtesto ? 'Nada Consta' : $plural($protestos['quantidade'], 'Protesto', 'Protestos').', '.$reais($protestos['valor'])) }}</strong></td>
        </tr></table>
        @if ($temProtesto && ! empty($protestos['registros']))
            <table style="width: 100%; border-collapse: collapse; font-size: 10pt; line-height: 13pt;">
                @foreach (array_chunk(array_slice($protestos['registros'], 0, 6), 2) as $par)
                    <tr style="page-break-inside: avoid;">
                        @foreach ([$par[0], $par[1] ?? null] as $registro)
                            @if ($loop->last)<td style="width: 24px; border: 0; background: none;"></td>@endif
                            <td style="{{ $registro ? $celula : 'border: 0; background: none;' }} width: 29%;">@if ($registro)<strong>{{ $registro['desde'] ?? 'Data Não Informada' }}</strong><div style="{{ $apoio }}">{{ implode(', ', array_filter([$registro['cidade'] ?? null, $registro['uf'] ?? null])) ?: ($registro['credor'] ?? '') }}</div>@endif</td>
                            <td style="{{ $registro ? $celula : 'border: 0; background: none;' }} width: 18%; text-align: right;">@if ($registro)<strong>{{ $reais($registro['valor'] ?? null) }}</strong>@endif</td>
                        @endforeach
                    </tr>
                @endforeach
            </table>
            @if (count($protestos['registros']) > 6)<div style="{{ $apoio }}">Mais {{ count($protestos['registros']) - 6 }} na consulta de protestos.</div>@endif
        @endif
        @if ($temProtesto)<div style="{{ $apoio }}">Fora do total de dívidas{{ $protestos['fonte'] === 'serasa' ? ', informados pela Serasa' : '' }}.</div>@endif
        @if (isset($reunido['consulta_protestos']) && ! $reunido['consulta_protestos']['respondeu'])<div style="{{ $apoio }}">A consulta aos cartórios não respondeu.</div>@endif

        <div style="{{ $titulo }}">Score de Cada Base</div>
        <table style="width: 100%; border-collapse: collapse; font-size: 10pt; line-height: 13pt;">
            @foreach ($reunido['bases'] as $base)
                @php
                    $score = $base['score'];
                    $escala = ($score['escala'] ?? null) ?: ['minimo' => 0, 'maximo' => 1000];
                    $ponto = $score !== null && $escala['maximo'] > $escala['minimo'] ? max(0, min(1, ($score['valor'] - $escala['minimo']) / ($escala['maximo'] - $escala['minimo']))) : null;
                @endphp
                <tr style="page-break-inside: avoid;">
                    <td style="{{ $celula }}"><strong>{{ $base['nome'] }}</strong>
                        <div style="{{ $apoio }}">{{ ! $base['consultada'] ? 'Não Consultada' : (! $base['respondeu'] ? 'Sem Resposta' : ($base['quantidade'] > 0 ? $plural($base['quantidade'], 'Registro', 'Registros') : 'Nenhum Registro')) }}</div></td>
                    <td style="{{ $celula }} width: 180px;">
                        @if ($ponto !== null)
                            <div style="position: relative; width: 160px; height: 11px;">
                                @foreach ([[0, '#c9362a'], [54, '#f0a922'], [108, '#1f8a4c']] as [$x, $tom])<div style="position: absolute; left: {{ $x }}px; top: 3px; width: 52px; height: 5px; border-radius: 3px; background-color: {{ $tom }};"></div>@endforeach
                                <div style="position: absolute; left: {{ (int) round(155 * $ponto) }}px; top: 0; width: 5px; height: 11px; border-radius: 2px; background-color: #0e1a2b;"></div>
                            </div>
                        @endif
                    </td>
                    <td style="{{ $celula }} width: 120px; text-align: right;">@if ($score !== null)<strong style="font-size: 14pt;">{{ $score['valor'] }}</strong>@else<span style="{{ $apoio }}">{{ $base['chave'] === 'quod' && $base['consultada'] ? 'Não Usa Score' : 'Sem Score' }}</span>@endif</td>
                </tr>
            @endforeach
        </table>

        @if ($reunido['quantidade'] > 0 || $temProtesto)
            <div style="{{ $titulo }}">O Que Fazer</div>
            <div><strong>Pedir Comprovantes</strong> de acordo ou de quitação.</div>
            <div><strong>Pedir Garantia</strong> antes de contratar ou vender a prazo.</div>
        @endif
        <div style="{{ $apoio }} margin-top: 12px;">Informação de bureau de crédito, não é certidão. Use só para a finalidade declarada.</div>
    @endunless
</div>
