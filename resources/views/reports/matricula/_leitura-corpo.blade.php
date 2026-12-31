{{-- Corpo da leitura da matrícula em PDF (docs/produtos/leitura-matricula.md §2). Usado pelo PDF
     avulso (`reports.matricula.leitura`) e pelo R2 (compra de imóvel).

     Espera: $dados (leitura validada), $alertas (regra PHP), $visualizacao (bool) e, opcional,
     $secaoInicial (numeração das seções no documento que inclui). 🔴 Nunca "livre de ônus". --}}
@php
    $L = \App\Services\Cartorio\LeituraMatricula::class;
    $n = (int) ($secaoInicial ?? 1) - 1;
    $im = (array) ($dados['imovel'] ?? []);
    $pessoas = fn ($lista) => collect((array) $lista)->map(function ($p) {
        $doc = filled($p['documento'] ?? null) ? ' <span class="pdf-documento">'.e(\App\Support\Documento::formatar((string) $p['documento'])).'</span>' : (!empty($p['documento_ilegivel']) ? ' (documento ilegível)' : '');
        return e((string) ($p['nome'] ?? '')).$doc;
    })->filter()->implode('; ');
@endphp

@unless($editorialRelatorio ?? false)
<div class="ressalva-leitura">
    <p><strong>{{ $L::RESSALVA }}</strong>@if($visualizacao) {{ $L::RESSALVA_VISUALIZACAO }}@endif</p>
</div>
@endunless

@if($alertas !== [])
    @include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Alertas'])
    <table class="table"><tbody>
    @foreach($alertas as $a)
        <tr><td class="center" style="width:14%"><span class="badge" style="background-color: {{ ($a['nivel'] ?? '') === 'vermelho' ? '#b91c1c' : '#d97706' }}">{{ ($a['nivel'] ?? '') === 'vermelho' ? 'Atenção' : 'Confira' }}</span></td><td>{{ $a['texto'] }}</td></tr>
    @endforeach
    </tbody></table>
@endif

@include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Imóvel'])
<table class="table"><tbody>
@foreach(['matricula' => 'Matrícula', 'cartorio' => 'Cartório', 'descricao' => 'Descrição', 'area' => 'Área', 'endereco' => 'Endereço', 'alteracoes' => 'Numeração/desmembramento'] as $k => $rotulo)
    @if(filled($im[$k] ?? null))<tr><td style="width:28%">{{ $rotulo }}</td><td>{{ $im[$k] }}</td></tr>@endif
@endforeach
</tbody></table>

@include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Dono atual'])
@forelse((array) ($dados['proprietarios_atuais'] ?? []) as $p)
    <p><strong>{{ $p['nome'] ?? (!empty($p['nome_nao_conferido']) ? 'Nome não conferido no documento' : 'Nome ilegível') }}</strong>@if(filled($p['documento'] ?? null)) · <x-documento-pdf :valor="$p['documento']" />@elseif(!empty($p['documento_ilegivel'])) · documento ilegível no documento @endif
    @if(filled($p['fracao'] ?? null)) · fração {{ $p['fracao'] }}@endif
    @if(filled($p['forma_aquisicao'] ?? null)) · {{ $L::FORMAS[$p['forma_aquisicao']] ?? $p['forma_aquisicao'] }}@endif
    @if(filled($p['data_aquisicao'] ?? null)) · {{ $p['data_aquisicao'] }}@endif
    @if(filled($p['ato'] ?? null)) · ato <span class="mono">{{ $p['ato'] }}</span>@endif</p>
@empty
    <p>Não identificado no documento.</p>
@endforelse

@include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Ônus em vigor'])
@if(empty($dados['onus_vigentes']))
    <p>{{ $L::SEM_ONUS }}</p>
@else
    <table class="table">
        <thead><tr><th style="width:10%">Ato</th><th style="width:34%">Tipo</th><th style="width:16%">Data</th><th style="width:40%">Credor / beneficiário · processo · valor</th></tr></thead>
        <tbody>
        @foreach((array) $dados['onus_vigentes'] as $o)
            <tr><td class="mono">{{ $o['ato'] }}</td><td>{{ mb_convert_case(str_replace('_', ' ', $L::TIPOS_ONUS[$o['tipo']] ?? $o['tipo']), MB_CASE_TITLE, 'UTF-8') }}</td><td class="nw">{{ $o['data'] ?? '-' }}</td>
                <td>{{ $o['credor'] ?? (!empty($o['credor_nao_conferido']) ? 'Credor não conferido no documento' : '-') }}@if(filled($o['credor_documento'] ?? null)) · <x-documento-pdf :valor="$o['credor_documento']" />@endif
                    @if(filled($o['processo'] ?? null)) · processo <span class="mono">{{ $o['processo'] }}</span>@endif
                    @if(filled($o['valor'] ?? null)) · {{ $o['valor'] }}@endif
                    @if(filled($o['observacao'] ?? null))<br><span class="mut">{{ $o['observacao'] }}</span>@endif</td></tr>
        @endforeach
        </tbody>
    </table>
@endif

@if(!empty($dados['onus_cancelados']))
    @include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Ônus cancelados'])
    <table class="table">
        <thead><tr><th style="width:15%">Ato</th><th style="width:20%">Tipo</th><th style="width:40%">Credor / beneficiário</th><th style="width:25%">Cancelamento</th></tr></thead>
        <tbody>
        @foreach((array) $dados['onus_cancelados'] as $o)
            <tr><td class="mono">{{ $o['ato'] }}</td><td>{{ mb_convert_case(str_replace('_', ' ', $L::TIPOS_ONUS[$o['tipo']] ?? $o['tipo']), MB_CASE_TITLE, 'UTF-8') }}</td><td>{{ $o['credor'] ?? '-' }}</td>
                <td><span class="mono">{{ $o['ato_cancelamento'] ?? '-' }}</span>@if(filled($o['data_cancelamento'] ?? null)) · {{ $o['data_cancelamento'] }}@endif</td></tr>
        @endforeach
        </tbody>
    </table>
@endif

@include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Cadeia de donos'])
@if(empty($dados['cadeia']))
    <p>Nenhuma transmissão identificada no documento.</p>
@else
    <table class="table">
        <thead><tr><th style="width:12%">Ato</th><th style="width:14%">Data</th><th style="width:12%">Forma</th><th style="width:24%">De</th><th style="width:24%">Para</th><th style="width:14%" class="right">Valor</th></tr></thead>
        <tbody>
        @foreach((array) $dados['cadeia'] as $t)
            <tr><td class="mono">{{ $t['ato'] }}</td><td class="nw">{{ $t['data'] ?? '-' }}</td><td>{{ $L::FORMAS[$t['forma']] ?? $t['forma'] }}</td>
                <td>{!! $pessoas($t['transmitentes'] ?? []) ?: '-' !!}</td><td>{!! $pessoas($t['adquirentes'] ?? []) ?: '-' !!}</td>
                <td class="right">{{ $t['valor'] ?? '-' }}</td></tr>
        @endforeach
        </tbody>
    </table>
@endif
