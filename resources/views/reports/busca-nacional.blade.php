{{-- Relatório da busca processual nacional (24/11/2026). Dados de `RelatorioBuscaNacional::pdf()`.
     Cada processo aparece uma vez, no tribunal do próprio número. --}}
@extends('reports.layout')

@php
    $num = fn (int $n): string => number_format($n, 0, ',', '.');
    $hash = \App\Support\PdfReport::hashDocumento('lote', $lote->id, optional($lote->updated_at)->timestamp);
    $nome = $r['alvo']['nome'] ?: ($r['alvo']['documento'] ?? 'Documento pesquisado');
    $doc = $r['alvo']['documento'] ? $r['alvo']['tipo'].' '.$r['alvo']['documento'] : null;
    $semResposta = count($r['sem_resposta']);
    $plural = fn (int $n, string $um, string $mais): string => $num($n).' '.($n === 1 ? $um : $mais);
    $alcance ??= [];
    $anexos ??= [];
    // Alcance é nota de rodapé, não seção (Felipe, 25/11/2026: o relatório detalha o que a busca acha).
    $notasAlcance = \App\Services\Api\BuscaNacional\AlcanceBuscaNacional::notas($alcance, ($r['alvo']['tipo'] ?? null) === 'CNPJ');
    $falhas = array_values(array_filter($r['avisos'], fn ($a) => ($a['tipo'] ?? 'falhou') === 'falhou'));
    $ressalvas = array_values(array_filter($r['avisos'], fn ($a) => ($a['tipo'] ?? 'falhou') !== 'falhou'));
    $paginasAnexas = array_sum(array_map(fn (array $a) => count($a['paginas']), $anexos));
    $esferaDe = fn (string $sigla): string => match (true) {
        str_starts_with($sigla, 'TRT') => 'trabalhista',
        str_starts_with($sigla, 'TRF') => 'federal',
        in_array($sigla, ['STJ', 'STF', 'TST', 'TSE', 'STM'], true) => 'superior',
        default => 'estadual',
    };
    $resultadoCeat = fn (?string $s): string => match ($s) { 'Negativa' => 'Nada consta', 'Positiva' => 'Constam processos', default => 'Ver certidão' };
@endphp

@section('titulo', 'Busca processual nacional · #'.$lote->id)
@section('rodape_hash', $hash)
@section('rodape_doc_tipo', 'lote')

@section('capa')
    @include('reports.partials._capa-parecer', [
        'eyebrow' => 'BUSCA PROCESSUAL NACIONAL',
        'nome' => mb_strtoupper((string) $nome),
        'documento' => $r['alvo']['nome'] ? $doc : null,
        'selo' => [
            'rotulo' => 'RESULTADO',
            'valor' => $plural($r['total'], 'processo', 'processos'),
            'resumo' => 'em '.$num($r['com_processo']).' de '.$plural($r['tribunais_total'], 'tribunal', 'tribunais').($semResposta > 0 ? ' · '.$plural($semResposta, 'não respondeu', 'não responderam') : ''),
        ],
        'meta' => array_filter([
            'Número da busca' => (string) $lote->id,
            'Busca' => $r['consultado_em']?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
            'Emissão' => $gerado_em,
            'Pesquisas respondidas' => $num($r['pesquisas']['respondidas']).' de '.$num($r['pesquisas']['previstas']),
            'Responsável pela emissão' => filled($emitente) ? \Illuminate\Support\Str::limit((string) $emitente, 70) : null,
        ], fn ($v) => filled($v)),
        'conferenciaUrl' => \App\Support\Documento\Conferencia::url('lote', $hash),
    ])
@endsection

@section('meta')
    <div>{{ \Illuminate\Support\Str::limit(mb_strtoupper((string) $nome), 42) }}</div>
    @if($doc && $r['alvo']['nome'])<div>{{ $doc }}</div>@endif
@endsection

@push('estilos')
<style>
.bn-t { width:100%; border-collapse:collapse; }
.bn-t th { font-family:'InterSemi','Inter',sans-serif; font-weight:normal; font-size:10pt; color:#475569; text-align:left; padding:5px 0; border-bottom:1.2pt solid #061122; }
.bn-t td { font-size:10.5pt; padding:5px 6px 5px 0; border-bottom:0.5pt solid #d5dbe3; vertical-align:top; }
.bn-t tr { page-break-inside:avoid; }
.bn-t thead { display:table-header-group; }
.bn-n { text-align:right !important; font-family:'InterXB','Inter',sans-serif; white-space:nowrap; }
.bn-num { white-space:nowrap; font-family:'InterSemi','Inter',sans-serif; }
.bn-aviso { background:#fffbeb; border:0.8pt solid #fde68a; padding:10px 14px; margin-bottom:14px; }
.bn-aviso-t { font-family:'InterXB','Inter',sans-serif; font-size:12pt; color:#92400e; }
.bn-aviso p { margin-top:5px; font-size:10.5pt; }
.bn-barra { width:100%; border-collapse:collapse; }
.bn-barra td { font-size:10pt; padding:1px 0; vertical-align:middle; }
.bn-trib td { padding:3px 6px 3px 0; }
.bn-mapa { position:relative; width:690px; height:610px; margin:0 auto; }
.bn-mapa img { position:absolute; left:0; top:0; width:690px; height:610px; }
.bn-rot { position:absolute; width:120px; font-size:10.5pt; line-height:1.15; color:#0f1a29; white-space:nowrap; }
.bn-rot b { font-family:'InterXB','Inter',sans-serif; font-weight:normal; }
.bn-ln { white-space:pre; font-family:'DejaVu Sans Mono',monospace; font-size:9.5pt; line-height:1.45; border-bottom:0.5pt solid #e2e6ec; }
.bn-vara { font-family:'InterSemi','Inter',sans-serif; font-size:10pt; color:#334155; margin:8px 0 1px; page-break-after:avoid; }
.bn-sem-vara { margin-top:14px; }
.bn-p { font-size:10pt; line-height:1.35; padding:5px 0 6px; border-bottom:0.5pt solid #d5dbe3; page-break-inside:avoid; }
.bn-dist { font-size:9.5pt; color:#64748b; margin-left:12px; }
.bn-classe { color:#0f1a29; margin-top:1px; }
.bn-campo { color:#334155; }
.bn-rotulo { color:#64748b; }
.bn-apoio { color:#475569; }
.bn-nova { page-break-before:always; }
.bn-sem { width:100%; border-collapse:collapse; margin-top:3px; }
.bn-sem td { width:16.6%; font-size:10pt; padding:3px 4px 3px 0; white-space:nowrap; }
.bn-esfera { font-family:'InterSemi','Inter',sans-serif; font-size:10pt; color:#475569; margin-top:8px; page-break-after:avoid; }
.bn-notas { margin-top:22px; padding-top:8px; border-top:0.5pt solid #d5dbe3; font-size:9pt; line-height:1.45; color:#64748b; page-break-inside:avoid; }
.bn-notas p { margin-top:3px; }
.bn-notas .semi { color:#475569; }
.bn-anexo { page-break-before:always; text-align:center; }
.bn-anexo-leg { text-align:left; font-size:10pt; color:#334155; margin-bottom:6px; }
.bn-anexo img { border:0.5pt solid #cbd2dc; }
</style>
@endpush

@section('conteudo')
    <div class="secao">
        <div class="secao-header">Resumo</div>
        <div class="secao-body">
            <p>
                @if($r['total'] > 0)
                    A busca encontrou <span class="semi">{{ $plural($r['total'], 'processo', 'processos') }}</span> em <span class="semi">{{ $plural($r['com_processo'], 'tribunal', 'tribunais') }}</span>.
                @else
                    A busca não encontrou processo nos tribunais que responderam.
                @endif
                @if(count($r['sem_processo']) > 0)Em {{ $plural(count($r['sem_processo']), 'tribunal', 'tribunais') }} a busca não achou processo.@endif
                @if($semResposta > 0){{ $semResposta === 1 ? 'Um tribunal não respondeu' : $num($semResposta).' tribunais não responderam' }}.@endif
                O mesmo número achado em mais de um lugar conta uma vez só.
                @if($r['nao_listados'] > 0){{ $plural($r['nao_listados'], 'processo foi contado pelo tribunal, mas não listado', 'processos foram contados pelos tribunais, mas não listados') }}.@endif
            </p>
            @if($anexos !== [])
                <p style="margin-top:6px;">{{ $plural(count($anexos), 'certidão trabalhista segue anexa', 'certidões trabalhistas seguem anexas') }} no fim.</p>
            @endif
        </div>
    </div>

    <table class="bn-t" style="margin-bottom:16px;">
        <thead><tr><th>Justiça</th><th class="bn-n">Tribunais com processo</th><th class="bn-n">Processos</th></tr></thead>
        <tbody>
        @foreach($r['esferas'] as $e)
            <tr><td>{{ $e['nome'] }}</td><td class="bn-n">{{ $num($e['tribunais']) }}</td><td class="bn-n">{{ $num($e['n']) }}</td></tr>
        @endforeach
        </tbody>
    </table>

    @if($falhas !== [])
        <div class="bn-aviso">
            <div class="bn-aviso-t">O que não foi possível confirmar</div>
            @foreach($falhas as $a)
                <p>@include('reports.partials._logo-tribunal', ['sigla' => $a['sigla'], 'lado' => 16])<span class="semi">{{ $a['sigla'] }}{{ str_starts_with($a['sigla'], 'TRT') ? '' : ', '.$a['origem'] }}:</span> {{ $a['texto'] }}</p>
            @endforeach
        </div>
    @endif

    @if($r['anos'] !== [])
        @php
            $anos = \App\Services\Api\BuscaNacional\ResultadoBuscaNacional::anosResumidos($r['anos']);
            $maiorAno = max($anos);
        @endphp
        <div class="secao" style="page-break-inside:avoid;">
            <div class="secao-header">Por ano do processo</div>
            <div class="secao-body">
                {{-- Duas colunas: em uma só o gráfico partia entre duas páginas. --}}
                <table class="bn-barra">
                    @foreach(array_map(null, ...array_pad(array_chunk(array_map(null, array_keys($anos), array_values($anos)), (int) ceil(count($anos) / 2)), 2, [])) as $par)
                        <tr>
                            @foreach($par as $c => $celula)
                                <td style="width:9%;{{ $c === 1 ? ' padding-left:14px;' : '' }}">{{ $celula[0] ?? '' }}</td>
                                <td style="width:31%;">@if($celula)<div style="height:9px; width:{{ max(1, (int) round($celula[1] / $maiorAno * 100)) }}%; background:#1e4679;"></div>@endif</td>
                                <td class="bn-n" style="width:10%;">{{ $celula ? $num($celula[1]) : '' }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </table>
                <p class="small muted" style="margin-top:4px;">Ano que consta no número do processo.</p>
            </div>
        </div>
    @endif

    @if($r['total'] > 0)
        <div class="secao bn-nova">
            <div class="secao-header">Por estado</div>
            <div class="secao-body">
                <p>Processos no Tribunal de Justiça e no Tribunal do Trabalho de cada estado.</p>
                <div class="bn-mapa">
                    <img src="{{ $mapa }}" alt="">
                    @foreach($rotulos as $t)
                        <div class="bn-rot" style="left:{{ $t['esquerda'] }}px; top:{{ $t['topo'] }}px; text-align:{{ $t['alinhamento'] }};">{{ $t['uf'] }}@if($t['fora']) <b>{{ $t['texto'] }}</b>@else<br><b>{{ $t['texto'] }}</b>@endif</div>
                    @endforeach
                </div>
                @if($r['fora_do_mapa'] !== [])
                    <p class="small" style="margin-top:6px;">Fora do mapa, por não serem de um estado só: {{ implode(', ', array_map(fn ($f) => $f['nome'].' '.$num($f['n']), $r['fora_do_mapa'])) }}.</p>
                @endif
                @if(array_filter($r['ufs'], fn ($u) => $u['aviso']) !== [])
                    <p class="small">O sinal ! marca estado com tribunal que não respondeu: {{ implode(', ', array_keys(array_filter($r['ufs'], fn ($u) => $u['aviso']))) }}.</p>
                @endif
            </div>
        </div>
    @endif

    <div class="secao bn-nova">
        <div class="secao-header">Por tribunal</div>
        <div class="secao-body">
            @if($r['tribunais'] !== [])
                <table class="bn-t bn-trib" style="margin-bottom:10px;">
                    <thead><tr><th style="width:16%;">Tribunal</th><th>De onde veio</th><th class="bn-n">Processos</th></tr></thead>
                    <tbody>
                    @foreach($r['tribunais'] as $t)
                        <tr><td class="semi">@include('reports.partials._logo-tribunal', ['sigla' => $t['sigla'], 'lado' => 18]){{ $t['sigla'] }}</td><td>{{ implode(', ', $t['origens']) ?: 'listado por outro tribunal' }}</td><td class="bn-n">{{ $num($t['n']) }}</td></tr>
                    @endforeach
                    <tr><td class="semi">Total</td><td></td><td class="bn-n">{{ $num($r['total']) }}</td></tr>
                    </tbody>
                </table>
            @endif
            @foreach($ressalvas as $a)
                {{-- Pedido do Felipe (25/11/2026): lista com poucos dias faltando é ressalva pequena, não aviso. --}}
                <p class="small muted" style="margin-top:4px;">Ressalva, {{ $a['sigla'] }}{{ str_starts_with($a['sigla'], 'TRT') ? '' : ' '.$a['origem'] }}: {{ $a['texto'] }}</p>
            @endforeach
            @if($r['bndt'] > 0)
                <p><span class="semi">Banco Nacional de Devedores Trabalhistas (BNDT):</span> {{ $r['bndt'] === 1 ? 'consta 1 processo, já somado' : 'constam '.$num($r['bndt']).' processos, já somados' }} acima no tribunal de origem.</p>
            @endif
            @if($r['sem_processo'] !== [])
                <p style="margin-top:10px;"><span class="semi">Busca sem processo encontrado ({{ $num(count($r['sem_processo'])) }})</span></p>
                @foreach(\App\Services\Api\BuscaNacional\ResultadoBuscaNacional::ESFERAS as $esfera => $nomeEsfera)
                    @php($daEsfera = array_values(array_filter($r['sem_processo'], fn ($s) => $esferaDe((string) $s) === $esfera)))
                    @if($daEsfera !== [])
                        <div class="bn-esfera">{{ $nomeEsfera }}</div>
                        <table class="bn-sem">
                            @foreach(array_chunk($daEsfera, 6) as $linha)
                                <tr>
                                    @foreach(array_pad($linha, 6, null) as $sigla)
                                        <td>@if($sigla)@include('reports.partials._logo-tribunal', ['sigla' => $sigla, 'lado' => 14]){{ $sigla }}@endif</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </table>
                    @endif
                @endforeach
            @endif
            @if($r['inconclusivos'] !== [])
                <p style="margin-top:8px;"><span class="semi">Sem conclusão:</span> {{ implode(', ', $r['inconclusivos']) }}.</p>
            @endif
        </div>
    </div>

    @foreach($grupos as $i => $g)
        {{-- O nome do tribunal sai preso ao primeiro processo, num bloco que não quebra: o dompdf ignora
             page-break-after e partia o cabeçalho (o TRF4 do #1170 ficava sozinho no pé da página). --}}
        @php($abre = $g['classe'] !== [] ? 'classe' : ($g['orgao'] !== [] ? 'orgao' : 'numero'))
        @php($orgaoAbre = $abre === 'orgao' ? array_key_first($g['orgao']) : null)
        <div class="secao {{ $i === 0 ? 'bn-nova' : '' }}">
            <div style="page-break-inside:avoid;">
                <div class="secao-header">@include('reports.partials._logo-tribunal', ['sigla' => $g['tribunal']['sigla'], 'lado' => 28, 'reservar' => false]){{ $g['tribunal']['sigla'] }} <span class="meta">{{ $plural($g['tribunal']['n'], 'processo', 'processos') }}</span></div>
                <div style="padding-top:8px;">
                    @if($abre === 'classe')
                        @include('reports.partials._bn-processo', ['p' => $g['classe'][0]])
                    @elseif($abre === 'orgao')
                        <div class="bn-vara">{{ $orgaoAbre }} ({{ $num(count($g['orgao'][$orgaoAbre])) }})</div>
                        @include('reports.partials._grade-processos', ['numeros' => array_slice($g['orgao'][$orgaoAbre], 0, 3)])
                    @else
                        @if($semDetalhe === 0)<p class="small muted">O tribunal lista {{ count($g['numero']) === 1 ? 'este processo' : 'estes processos' }} sem classe nem vara.</p>@endif
                        @include('reports.partials._grade-processos', ['numeros' => array_slice($g['numero'], 0, 3)])
                    @endif
                </div>
            </div>
            <div class="secao-body" style="padding-top:0;">
                {{-- Bloco de texto, não tabela: a linha de tabela custava ~200 KB e 800 processos passavam de 256 MB. --}}
                @foreach(array_slice($g['classe'], $abre === 'classe' ? 1 : 0) as $p)
                    @include('reports.partials._bn-processo', ['p' => $p])
                @endforeach
                @foreach($g['orgao'] as $orgao => $numeros)
                    @if($orgao === $orgaoAbre)
                        @include('reports.partials._grade-processos', ['numeros' => array_slice($numeros, 3)])
                    @else
                        <div class="bn-vara">{{ $orgao }} ({{ $num(count($numeros)) }})</div>
                        @include('reports.partials._grade-processos', ['numeros' => $numeros])
                    @endif
                @endforeach
                @if($g['numero'] !== [])
                    @if($abre === 'numero')
                        @include('reports.partials._grade-processos', ['numeros' => array_slice($g['numero'], 3)])
                    @else
                        {{-- Mais um grupo, no estilo das varas: o título solto "Só o número" parecia fora do lugar (Felipe, 25/11/2026). --}}
                        <div class="bn-vara bn-sem-vara">{{ $semDetalhe === 0 ? 'Sem classe nem vara informada' : 'Só o número neste PDF' }} ({{ $num(count($g['numero'])) }})</div>
                        @include('reports.partials._grade-processos', ['numeros' => $g['numero']])
                    @endif
                @endif
            </div>
        </div>
    @endforeach
    @if($semDetalhe > 0)
        <p>{{ $plural($semDetalhe, 'processo tem', 'processos têm') }} classe e vara só na planilha, para o PDF não ficar grande demais.</p>
    @endif
    @if($cortados > 0)
        <p>Este PDF lista {{ $num(\App\Services\Api\BuscaNacional\RelatorioBuscaNacional::MAX_PROCESSOS_PDF) }} processos. {{ $plural($cortados, 'outro está', 'outros estão') }} na planilha, que traz a lista inteira.</p>
    @endif

    @if($alcance !== [] || ($r['alvo']['tipo'] ?? null) === 'CNPJ')
        <div class="bn-notas">
            <div class="semi">Alcance da busca</div>
            @foreach($notasAlcance as $nota)
                <p>{{ $nota }}</p>
            @endforeach
        </div>
    @endif

    @if($anexos !== [])
        <div class="secao bn-nova">
            <div class="secao-header">Anexos: certidões trabalhistas <span class="meta">{{ $plural(count($anexos), 'certidão', 'certidões') }} · {{ $plural($paginasAnexas, 'página', 'páginas') }}</span></div>
            <div class="secao-body">
                <p>Cópia, em imagem, das certidões que os Tribunais Regionais do Trabalho emitiram nesta busca. A autenticidade de cada uma se confere no site do tribunal, pelo código impresso nela.</p>
                @if(($anexosOmitidos ?? 0) > 0)
                    <p style="margin-top:6px;">{{ $plural($anexosOmitidos, 'outra certidão não coube', 'outras certidões não couberam') }} neste PDF e {{ $anexosOmitidos === 1 ? 'está' : 'estão' }} na tela da busca.</p>
                @endif
                <table class="bn-t bn-trib" style="margin-top:8px;">
                    <thead><tr><th style="width:16%;">Tribunal</th><th>Certidão</th><th>Resultado</th><th class="bn-n">Páginas</th></tr></thead>
                    <tbody>
                    @foreach($anexos as $a)
                        @php([$siglaAnexo, $tipoAnexo] = explode(', ', $a['titulo'], 2))
                        <tr>
                            <td class="semi">@include('reports.partials._logo-tribunal', ['sigla' => $siglaAnexo, 'lado' => 16]){{ $siglaAnexo }}</td>
                            <td>{{ ucfirst($tipoAnexo) }}</td>
                            <td>{{ $resultadoCeat($a['resultado']) }}</td>
                            <td class="bn-n">{{ $num(count($a['paginas'])) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @foreach($anexos as $a)
            @foreach($a['paginas'] as $i => $pg)
                <div class="bn-anexo">
                    <div class="bn-anexo-leg">@include('reports.partials._logo-tribunal', ['sigla' => explode(', ', $a['titulo'])[0], 'lado' => 16])<span class="semi">Anexo · {{ $a['titulo'] }}</span> · página {{ $i + 1 }} de {{ count($a['paginas']) }}</div>
                    <img src="{{ $pg['caminho'] }}" alt="" style="width:{{ $pg['largura'] }}px; height:{{ $pg['altura'] }}px;">
                </div>
            @endforeach
        @endforeach
    @endif
@endsection
