{{-- R2 — Relatório de compra de imóvel (docs/produtos/relatorios/r2-compra-imovel.md §7).
     🔴 Nunca "imóvel livre": o verde diz o que foi consultado e manda conferir o checklist. --}}
@php
    $corResumo = $semaforo['hex'];
    $amarelo = $semaforo['cor'] === 'amarelo';
    $doc = fn ($v) => \App\Support\Documento::formatar((string) $v) ?? $v;
    $sit = fn (string $s) => match ($s) {
        'negativa' => 'Nada consta', 'positiva' => 'Consta', 'indeterminada' => 'Indeterminada',
        'nao_respondeu' => 'Não respondeu', default => 'Não consultada',
    };
    $confRotulo = ['confere' => 'Confere', 'nao_confere' => 'Não confere', 'nao_verificavel' => 'Não verificável'];
    // Ficha do Imóvel: quem comprou lá não tem saldo, plataforma nem o suporte da OficialData.
    $anunciar = ($modo ?? 'compra') === 'anunciar';
    $papel = $anunciar ? 'Dono' : 'Vendedor';
    $daFicha = (bool) (($marcaPdf ?? null)?->ficha);
    $pedirLeitura = $daFicha ? 'Se precisar da leitura, escreva para '.\App\Support\Ficha\MarcaFicha::emailContato().'.' : 'Se precisar da leitura, fale com o nosso suporte pelo WhatsApp.';
    $conferirDono = $daFicha ? 'Peça '.($anunciar ? 'ao dono' : 'ao vendedor').' o CPF ou CNPJ completo dessa pessoa para conferir.' : 'Consulte pela plataforma com o documento completo.';
    $valorLeitura = 'O valor da leitura (R$ '.number_format((float) $estornoLeitura, 2, ',', '.').')';
    $devolucaoLeitura = $daFicha ? $valorLeitura.' será devolvido: nossa equipe vai responder pelo e-mail do seu pedido.' : $valorLeitura.' voltou para o seu saldo.';
    $confHex = ['confere' => '#047857', 'nao_confere' => '#b91c1c', 'nao_verificavel' => '#d97706'];
    $achadosMatricula ??= [];
    $pessoasFora ??= [];
    $processosOnus ??= [];
    $sitProcesso = fn (?string $s) => match ($s) {
        'arquivado' => 'Arquivado', 'suspenso' => 'Suspenso', 'em_andamento' => 'Em andamento', default => 'Sem movimentação informada',
    };
@endphp
@extends('reports.relatorio.layout')
@push('estilos')
<style>
.ressalva-leitura { background-color: #e8f0fb; border-left: 3pt solid #1e4679; padding: 4mm; margin: 4mm 0 8mm; color: #12305a; page-break-inside: avoid; }
.ressalva-leitura p { margin: 0; }
</style>
@endpush
@section('titulo', $anunciar ? 'Pronto para anunciar' : 'Compra de imóvel')
@section('rodape_hash', $hashDoc)
@section('rodape_doc_tipo', 'rel')

@push('estilos')
@include('reports.relatorio._editorial-estilos')
@endpush
@section('fecho')
@include('reports.relatorio._editorial-fecho', ['hashEditorial' => $hashDoc])
@endsection
@section('rodape_identidade')
{{ $pedido->tipo_pessoa === 'PF' ? 'CPF' : 'CNPJ' }} <x-documento-pdf :valor="$pedido->documento" /> · Pedido #{{ ($marcaPdf ?? null)?->pedido ?? $pedido->id }}
@endsection
@section('conteudo')
@php $n = 0; @endphp
@include('reports.relatorio._editorial-abertura', ['edicao' => $anunciar ? 'PRONTO PARA ANUNCIAR' : 'COMPRA DE IMÓVEL', 'nomeAbertura' => 'Matrícula '.($imovel['matricula'] ?? '-'), 'documentoAbertura' => ($imovel['cartorio'] ?? '-').'º RI · '.($imovel['municipio'] ?? '').'/'.($imovel['uf'] ?? ''), 'abrangenciaAbertura' => $papel.': '.($nome ?: $pedido->documentoFormatado())])


@include('reports.relatorio._editorial-resultado', ['numero' => ++$n, 'titulo' => 'Pontos para conferir', 'resultadoCor' => $semaforo['cor'], 'resultadoRotulo' => $semaforo['rotulo']])
<div class="sintese-editorial">
    <p class="nota">Fonte: Matrícula arquivada, leitura armazenada e consultas {{ $anunciar ? 'do dono' : 'dos vendedores' }}. Emissão: {{ $emitidoEm }}. Cada resposta/ato mantém sua data nos detalhes.</p>
    @php
        $gruposGatilhos = \App\Support\Reports\SinteseFontesPdf::gatilhos($semaforo['gatilhos']);
    @endphp
    @if($semaforo['gatilhos'] === [])
        <p>{{ $anunciar ? 'Não encontramos impedimento nas bases consultadas e na leitura da matrícula. Confira a lista antes de anunciar.' : \App\Services\Relatorios\SemaforoImovel::TEXTO_VERDE }}</p>
    @else
        @foreach(['apontamentos' => 'Apontamentos no recorte', 'pendencias' => 'Pendências de confirmação'] as $grupo => $tituloGrupo)
            @if($gruposGatilhos[$grupo])
                <h3>{{ $tituloGrupo }}</h3>
                @foreach($gruposGatilhos[$grupo] as $g)<p>{{ $g['cor'] === 'vermelho' ? 'Grave' : 'Atenção' }}: {{ $g['texto'] }}</p>@endforeach
            @endif
        @endforeach
    @endif
</div>
@include('reports.relatorio._editorial-indicadores', ['indicadores' => [
    ['valor' => count(array_filter((array) ($conferencia['vendedores'] ?? []), fn ($v) => ($v['resultado'] ?? '') === 'confere')).'/'.count((array) ($conferencia['vendedores'] ?? [])), 'rotulo' => $anunciar ? 'Donos conferidos' : 'Vendedores conferidos', 'nota' => $papel.' × matrícula'],
    ['valor' => $leituraDados !== null ? count($leituraDados['onus_vigentes'] ?? []) : '-', 'rotulo' => 'Ônus vigentes', 'nota' => $leituraDados !== null ? 'Constam na leitura' : 'Leitura indisponível'],
    ['valor' => count($semResposta), 'rotulo' => 'Fontes sem resposta', 'nota' => 'Cobertura ao final'],
]])

@include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => $papel.' × matrícula'])
<table class="table"><thead><tr><th style="width:44%">{{ $papel }} informado</th><th style="width:26%">Documento</th><th style="width:30%">Conferência</th></tr></thead><tbody>
@foreach((array) ($conferencia['vendedores'] ?? []) as $v)
    <tr><td>{{ $v['nome'] ?: '-' }}</td><td><x-documento-pdf :valor="$v['documento']" /></td>
        <td><span class="badge" style="background-color: {{ $confHex[$v['resultado']] ?? '#6b7280' }}">{{ $confRotulo[$v['resultado']] ?? $v['resultado'] }}</span>@if($v['por'])<div class="nota">Por {{ $v['por'] }}</div>@endif
        @if($v['resultado'] === 'nao_confere')<div class="nota">Conferir documento do {{ $anunciar ? 'dono informado' : 'vendedor' }} e titular na matrícula.</div>@endif</td></tr>
@endforeach
</tbody></table>
@php $consultadosMatricula = array_column($achadosMatricula, 'documento'); @endphp
@foreach((array) ($conferencia['nao_informados'] ?? []) as $d)
    <p class="nota">{{ $d['nome'] }} (<x-documento-pdf :valor="$d['documento']" />) consta como dono na matrícula e não foi informado{{ $anunciar ? '. Na venda, todos os donos precisam assinar.'
        : (in_array($d['documento'], $consultadosMatricula, true) ? ' como vendedor. Consultamos as certidões e os processos dele (seção Outros donos e cônjuge); a venda exige a assinatura de todos os donos.'
            : ' como vendedor. Inclua como vendedor: a venda exige a assinatura de todos os donos.') }}</p>
@endforeach

@if($leituraDados !== null)
    @include('reports.matricula._leitura-corpo', ['dados' => $leituraDados, 'alertas' => $leituraAlertas, 'visualizacao' => $visualizacao, 'secaoInicial' => $n + 1, 'editorialRelatorio' => true])
    @php $n += 4 + (empty($leituraAlertas) ? 0 : 1) + (empty($leituraDados['onus_cancelados']) ? 0 : 1); @endphp
@else
    @include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Leitura da matrícula'])
    @if(($leituraModel?->status ?? null) === \App\Models\MatriculaLeitura::STATUS_FALHOU)
    <p class="aviso">A leitura automática da matrícula não pôde ser feita por uma instabilidade na integração com o serviço de leitura; confira o PDF anexo. {{ $pedirLeitura }}@if($estornoLeitura > 0) {{ $devolucaoLeitura }}@endif</p>
    @else
    <p class="aviso">Não conseguimos ler a matrícula com segurança; confira o PDF anexo.@if($estornoLeitura > 0) {{ $devolucaoLeitura }}@endif</p>
    @endif
@endif

@if($processosOnus !== [])
    @include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Processos dos ônus'])
    <p class="nota">Processo citado em cada ônus da matrícula, lido uma vez pelo número. O tribunal não informa a situação: ela vem da movimentação mais recente.</p>
    <table class="table"><thead><tr><th style="width:20%">Ato</th><th style="width:32%">Processo</th><th style="width:18%">Situação</th><th style="width:30%">Última movimentação</th></tr></thead><tbody>
    @foreach($processosOnus as $p)
        <tr><td>{{ $p['ato'] ?? '-' }}<div class="nota">{{ \App\Services\Cartorio\LeituraMatricula::TIPOS_ONUS[$p['tipo_onus'] ?? ''] ?? ($p['tipo_onus'] ?? '') }}</div></td>
            <td><span class="mono">{{ $p['numero_formatado'] }}</span><div class="nota">{{ $p['tribunal_sigla'] ?? 'Tribunal não identificado' }}@if(filled($p['classe'] ?? null)) · {{ $p['classe'] }}@endif</div>
                @if(($p['valor'] ?? null) !== null)<div class="nota">Valor da causa: R$ {{ number_format((float) $p['valor'], 2, ',', '.') }}</div>@endif
                @if(! empty($p['partes']))<div class="nota">Partes: {{ implode(', ', (array) $p['partes']) }}</div>@endif</td>
            <td>{{ ($p['consultado'] ?? false) ? $sitProcesso($p['situacao'] ?? null) : ($p['motivo_texto'] ?? 'Não consultado') }}</td>
            <td>@if(! empty($p['ultima_movimentacao'])){{ \App\Support\DataBr::formatar($p['ultima_movimentacao']['data'] ?? null) ?: 'Sem data' }}: {{ $p['ultima_movimentacao']['texto'] }}@else - @endif</td></tr>
    @endforeach
    </tbody></table>
@endif

@foreach($vendedores as $v)
    @include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => $papel.': '.($v['nome'] ?: $doc($v['documento']))])
    <p class="linha-status"><span class="linha-status-texto"><x-documento-pdf :valor="$v['documento']" /></span><span class="badge" style="background-color: {{ \App\Services\Relatorios\Semaforo::hex($v['semaforo']['cor']) }}">{{ \App\Services\Relatorios\Semaforo::rotulo($v['semaforo']['cor']) }}</span></p>
    <table class="table"><thead><tr><th style="width:45%">Fonte</th><th style="width:8%">UF</th><th style="width:25%">Resultado</th><th style="width:22%">Data da consulta</th></tr></thead><tbody>
    @foreach($v['linhas'] as $l)
        <tr><td>{{ $l['rotulo'] }}</td><td>{{ $l['uf'] ?? '-' }}</td><td>{{ $l['status_texto'] ?: $sit($l['situacao']) }}</td><td>{{ \App\Support\DataBr::formatar($l['em'] ?? null) ?: 'Não informada' }}</td></tr>
    @endforeach
    </tbody></table>
    @if($v['processos'] !== [])
        <h3>Processos</h3>
        <table class="table"><thead><tr><th style="width:36%">Número</th><th style="width:22%">Tribunal</th><th style="width:26%">Classe</th><th style="width:16%">Distribuição</th></tr></thead><tbody>
        @foreach($v['processos'] as $p)<tr><td class="mono">{{ $p['numero'] }}</td><td>{{ $p['tribunal'] }}</td><td>{{ $p['classe'] }}</td><td>{{ $p['distribuicao'] }}</td></tr>@endforeach
        </tbody></table>
    @endif
@endforeach

@if($achadosMatricula !== [] || $pessoasFora !== [])
    @include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Outros donos e cônjuge'])
    <p class="nota">Pessoas que a matrícula mostra e que não foram informadas no pedido. Consultamos as mesmas fontes do vendedor, no estado do imóvel.</p>
    @foreach($achadosMatricula as $v)
        <h3>{{ $v['nome'] ?: $doc($v['documento']) }}</h3>
        <p class="linha-status"><span class="linha-status-texto"><x-documento-pdf :valor="$v['documento']" /> · {{ $v['vinculo'] ?? '' }}</span><span class="badge" style="background-color: #4d7c0f">Achado na matrícula</span> <span class="badge" style="background-color: {{ \App\Services\Relatorios\Semaforo::hex($v['semaforo']['cor']) }}">{{ \App\Services\Relatorios\Semaforo::rotulo($v['semaforo']['cor']) }}</span></p>
        <table class="table"><thead><tr><th style="width:45%">Fonte</th><th style="width:8%">UF</th><th style="width:25%">Resultado</th><th style="width:22%">Data da consulta</th></tr></thead><tbody>
        @foreach($v['linhas'] as $l)
            <tr><td>{{ $l['rotulo'] }}</td><td>{{ $l['uf'] ?? '-' }}</td><td>{{ $l['status_texto'] ?: $sit($l['situacao']) }}</td><td>{{ \App\Support\DataBr::formatar($l['em'] ?? null) ?: 'Não informada' }}</td></tr>
        @endforeach
        </tbody></table>
        @if($v['processos'] !== [])
            <table class="table"><thead><tr><th style="width:36%">Número</th><th style="width:22%">Tribunal</th><th style="width:26%">Classe</th><th style="width:16%">Distribuição</th></tr></thead><tbody>
            @foreach($v['processos'] as $p)<tr><td class="mono">{{ $p['numero'] }}</td><td>{{ $p['tribunal'] }}</td><td>{{ $p['classe'] }}</td><td>{{ $p['distribuicao'] }}</td></tr>@endforeach
            </tbody></table>
        @endif
    @endforeach
    @if($pessoasFora !== [])
        <h3>Ficaram de fora</h3>
        @foreach($pessoasFora as $f)
            @php
                $quemFora = $f['nome'].(filled($f['documento'] ?? null) ? ' ('.$doc($f['documento']).')' : '').(filled($f['vinculo'] ?? null) ? ', '.$f['vinculo'] : '');
            @endphp
            <p class="nota">{{ $quemFora }}: {{ $f['motivo_texto'] }}.</p>
        @endforeach
    @endif
@endif

@unless($anunciar)
@include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Donos anteriores'])
@if($donos === [] && $donosSemDocumento === [])
    <p>Nenhuma transmissão nos últimos {{ (int) config('relatorios.imovel.donos_anteriores_anos', 5) }} anos com dono anterior identificável na leitura.</p>
@endif
@foreach($donos as $d)
    <h3>{{ $d['nome'] ?: $doc($d['documento']) }} · transmitiu em {{ $d['data_transmissao'] }} ({{ $d['ato'] }})</h3>
    @if($d['acao_anterior'] !== [])
        <p class="aviso">Ação contra quem vendeu já existia quando o imóvel foi transmitido ({{ count($d['acao_anterior']) }}). Avalie risco de fraude contra credores.</p>
    @endif
    <table class="table"><thead><tr><th style="width:60%">Fonte</th><th style="width:40%">Resultado</th></tr></thead><tbody>
    @foreach($d['linhas'] as $l)<tr><td>{{ $l['rotulo'] }}</td><td>{{ $l['status_texto'] ?: $sit($l['situacao']) }}</td></tr>@endforeach
    </tbody></table>
    @if($d['processos'] !== [])
        <table class="table"><thead><tr><th style="width:36%">Número</th><th style="width:30%">Tribunal</th><th style="width:18%">Distribuição</th><th style="width:16%">Antes da venda?</th></tr></thead><tbody>
        @foreach($d['processos'] as $p)<tr><td class="mono">{{ $p['numero'] }}</td><td>{{ $p['tribunal'] }}</td><td>{{ $p['distribuicao'] }}</td><td>{{ $p['anterior_transmissao'] === null ? 'Sem data' : ($p['anterior_transmissao'] ? 'Sim' : 'Não') }}</td></tr>@endforeach
        </tbody></table>
    @endif
@endforeach
@foreach($donosSemDocumento as $d)
    <p class="nota">{{ $d['nome'] }} ({{ $d['ato'] }}{{ $d['data'] ? ', '.$d['data'] : '' }}): não verificado, sem CPF/CNPJ legível na matrícula. {{ $conferirDono }}</p>
@endforeach
@endunless

@include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Prefeitura'])
@if($prefeitura !== [])
    <table class="table"><thead><tr><th style="width:60%">Consulta</th><th style="width:40%">Resultado</th></tr></thead><tbody>
    @foreach($prefeitura as $p)<tr><td>{{ $p['rotulo'] }}</td><td>{{ $p['status_texto'] ?: $sit($p['situacao']) }}</td></tr>@endforeach
    </tbody></table>
@else
    <p>Não temos consulta automática à prefeitura de {{ $municipioImovel ?: 'deste município' }}{{ $prefeituraSolicitada ? ' para este imóvel' : '' }}; peça {{ $anunciar ? 'ao dono' : 'ao vendedor' }} a certidão negativa de débitos do IPTU.</p>
@endif

@include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => $anunciar ? 'Antes de anunciar' : 'Checklist antes de assinar'])
<table class="table"><tbody>
@foreach($checklist as [$item, $porque])<tr><td style="width:6%"><span style="display:inline-block;width:3mm;height:3mm;border:0.8pt solid #0f1a29"></span></td><td><strong>{{ $item }}</strong><br><span class="nota">{{ $porque }}</span></td></tr>@endforeach
</tbody></table>

@if($semResposta !== [])
    @include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Fontes que não responderam'])
    <p>{{ implode(' · ', $semResposta) }}</p>
@endif

<p class="nota">Anexo: o PDF da matrícula emitido pelo cartório, nas páginas seguintes.</p>
@endsection
