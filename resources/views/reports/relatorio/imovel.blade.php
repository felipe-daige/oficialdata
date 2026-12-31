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
    $modo ??= 'compra';
    $anunciar = $modo === 'anunciar';
    // Meu imóvel está regular? (22/12/2026): quem pede é o dono, sem certidão de pessoa.
    $regular = $modo === 'regular';
    $rural = in_array($modo, \App\Services\Relatorios\ComposicaoImovel::MODOS_RURAIS, true);
    $proprietario = in_array($modo, \App\Services\Relatorios\ComposicaoImovel::MODOS_COM_PROPRIETARIOS, true);
    $papel = $proprietario ? 'Proprietário' : (($anunciar || $regular) ? 'Dono' : 'Vendedor');
    $cib ??= null;
    $conferenciaCib ??= null;
    $daFicha = (bool) (($marcaPdf ?? null)?->ficha);
    // Ficha: a primeira página é o laudo (_laudo-imovel) e cada linha de fonte leva a bolinha da cor.
    $laudo = $daFicha;
    $pilula = fn (string $cor, string $texto) => '<span class="pilula" style="background-color: '.\App\Support\Reports\LaudoImovel::CORES[$cor]['fundo'].'; color: '.\App\Support\Reports\LaudoImovel::CORES[$cor]['texto'].';">'.e($texto).'</span>';
    $pontoDe = fn (string $cor) => \App\Support\Reports\LaudoImovel::CORES[$cor]['ponto'];
    $pedirLeitura = $daFicha ? 'Se precisar da leitura, escreva para '.\App\Support\Ficha\MarcaFicha::emailContato().'.' : 'Se precisar da leitura, fale com o nosso suporte pelo WhatsApp.';
    $conferirDono = $daFicha ? 'Peça '.($anunciar ? 'ao dono' : 'ao vendedor').' o CPF ou CNPJ completo dessa pessoa para conferir.' : 'Consulte pela plataforma com o documento completo.';
    $valorLeitura = 'O valor da leitura (R$ '.number_format((float) $estornoLeitura, 2, ',', '.').')';
    $devolucaoLeitura = $daFicha ? $valorLeitura.' será devolvido: nossa equipe vai responder pelo e-mail do seu pedido.' : $valorLeitura.' voltou para o seu saldo.';
    $confHex = ['confere' => '#047857', 'nao_confere' => '#b91c1c', 'nao_verificavel' => '#d97706'];
    $achadosMatricula ??= [];
    $pessoasFora ??= [];
    $processosOnus ??= [];
@endphp
@extends('reports.relatorio.layout')
@push('estilos')
<style>
.ressalva-leitura { background-color: #e8f0fb; border-left: 3pt solid #1e4679; padding: 4mm; margin: 4mm 0 8mm; color: #12305a; page-break-inside: avoid; }
.ressalva-leitura p { margin: 0; }
</style>
@endpush
@section('titulo', match (true) {
    $proprietario => \App\Services\Relatorios\PedidoRelatorioImovel::rotulo($modo),
    $rural => 'Posso comprar esta terra?',
    $regular => 'Meu imóvel está regular?',
    $anunciar => 'Pronto para anunciar',
    $daFicha => 'Posso comprar?',
    default => 'Compra de imóvel',
})
@if(($marcaPdf ?? null)?->ficha)
@section('cabecalho_direita', 'Matrícula '.($imovel['matricula'] ?? '-'))
@endif
@section('rodape_hash', $hashDoc)
@section('rodape_doc_tipo', 'rel')

@push('estilos')
@include('reports.relatorio._editorial-estilos')
@endpush
@section('fecho')
@include('reports.relatorio._editorial-fecho', ['hashEditorial' => $hashDoc])
@endsection
@section('rodape_identidade')
@if($laudo)
Matrícula {{ $imovel['matricula'] ?? '-' }} · {{ $imovel['municipio'] ?? '' }}/{{ $imovel['uf'] ?? '' }} · Pedido #{{ ($marcaPdf ?? null)?->pedido ?? $pedido->id }}
@else
{{ $pedido->tipo_pessoa === 'PF' ? 'CPF' : 'CNPJ' }} <x-documento-pdf :valor="$pedido->documento" /> · Pedido #{{ ($marcaPdf ?? null)?->pedido ?? $pedido->id }}
@endif
@endsection
@section('conteudo')
@php $n = 0; @endphp
@if($rural)
@include('reports.relatorio._terra-imovel', ['numeroTerra' => ++$n])
@elseif($laudo)
@include('reports.relatorio._laudo-imovel')
@else
@include('reports.relatorio._editorial-abertura', ['edicao' => $regular ? 'MEU IMÓVEL ESTÁ REGULAR?' : ($anunciar ? 'PRONTO PARA ANUNCIAR' : 'COMPRA DE IMÓVEL'), 'nomeAbertura' => 'Matrícula '.($imovel['matricula'] ?? '-'), 'documentoAbertura' => ($imovel['cartorio'] ?? '-').'º RI · '.($imovel['municipio'] ?? '').'/'.($imovel['uf'] ?? ''), 'abrangenciaAbertura' => $papel.': '.($nome ?: $pedido->documentoFormatado())])


@include('reports.relatorio._editorial-resultado', ['numero' => ++$n, 'titulo' => 'Pontos para conferir', 'resultadoCor' => $semaforo['cor'], 'resultadoRotulo' => $semaforo['rotulo']])
<div class="sintese-editorial">
    <p class="nota">Fonte: Matrícula arquivada, leitura armazenada e consultas {{ $regular ? 'do CIB e da prefeitura' : ($proprietario ? 'dos proprietários' : ($anunciar ? 'do dono' : 'dos vendedores')) }}. Emissão: {{ $emitidoEm }}. Cada resposta/ato mantém sua data nos detalhes.</p>
    @php
        $gruposGatilhos = \App\Support\Reports\SinteseFontesPdf::gatilhos($semaforo['gatilhos']);
    @endphp
    @if($semaforo['gatilhos'] === [])
        <p>{{ $regular ? \App\Services\Relatorios\SemaforoImovel::TEXTO_VERDE_REGULAR : ($anunciar ? 'Não encontramos impedimento nas bases consultadas e na leitura da matrícula. Confira a lista antes de anunciar.' : \App\Services\Relatorios\SemaforoImovel::TEXTO_VERDE) }}</p>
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
    ['valor' => count(array_filter((array) ($conferencia['vendedores'] ?? []), fn ($v) => ($v['resultado'] ?? '') === 'confere')).'/'.count((array) ($conferencia['vendedores'] ?? [])), 'rotulo' => ($anunciar || $regular || $proprietario) ? 'Donos conferidos' : 'Vendedores conferidos', 'nota' => $papel.' × matrícula'],
    ['valor' => $leituraDados !== null ? count($leituraDados['onus_vigentes'] ?? []) : '-', 'rotulo' => 'Ônus vigentes', 'nota' => $leituraDados !== null ? 'Constam na leitura' : 'Leitura indisponível'],
    ['valor' => count($semResposta), 'rotulo' => 'Fontes sem resposta', 'nota' => 'Cobertura ao final'],
]])
@endif

@if($laudo)
@include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => $papel.' na matrícula', 'icone' => 'perfil'])
<table class="table"><thead><tr><th style="width:50%">{{ $papel }} informado</th><th class="center" style="width:50%">Conferência</th></tr></thead><tbody>
@foreach((array) ($conferencia['vendedores'] ?? []) as $v)
    <tr><td><strong>{{ \App\Support\Reports\LaudoImovel::nome($v['nome'] ?? null) ?: '-' }}</strong><span class="sob">{{ strlen((string) preg_replace('/\W/', '', (string) $v['documento'])) > 11 ? 'CNPJ' : 'CPF' }} {{ $doc($v['documento']) }}</span></td>
        <td class="center">{!! $pilula(['confere' => 'verde', 'nao_confere' => 'vermelho'][$v['resultado']] ?? 'amarelo', ['confere' => 'Confere', 'nao_confere' => 'Não confere'][$v['resultado']] ?? 'Não deu para conferir') !!}@if(filled($v['por'] ?? null))<span class="sob">{{ ['documento' => 'Pelo CPF ou CNPJ', 'nome' => 'Pelo nome', 'nome_parecido' => 'Nome parecido, confira o documento'][$v['por']] ?? $v['por'] }}</span>@endif</td></tr>
@endforeach
</tbody></table>
@else
@include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => $papel.' × matrícula'])
<table class="table"><thead><tr><th style="width:44%">{{ $papel }} informado</th><th style="width:26%">Documento</th><th class="center" style="width:30%">Conferência</th></tr></thead><tbody>
@foreach((array) ($conferencia['vendedores'] ?? []) as $v)
    <tr><td>{{ $v['nome'] ?: '-' }}</td><td><x-documento-pdf :valor="$v['documento']" /></td>
        <td class="center"><span class="badge" style="background-color: {{ $confHex[$v['resultado']] ?? '#6b7280' }}">{{ $confRotulo[$v['resultado']] ?? $v['resultado'] }}</span>@if($v['por'])<div class="nota">Por {{ $v['por'] }}</div>@endif
        @if($v['resultado'] === 'nao_confere')<div class="nota">Conferir documento do {{ $anunciar ? 'dono informado' : 'vendedor' }} e titular na matrícula.</div>@endif</td></tr>
@endforeach
</tbody></table>
@endif
@php $consultadosMatricula = array_column($achadosMatricula, 'documento'); @endphp
@foreach($laudo ? [] : (array) ($conferencia['nao_informados'] ?? []) as $d)
    <p class="nota">{{ $d['nome'] }} (<x-documento-pdf :valor="$d['documento']" />) consta como dono na matrícula e não foi informado{{ $anunciar ? '. Na venda, todos os donos precisam assinar.'.(in_array($d['documento'], $consultadosMatricula, true) ? ' Consultamos os processos dele (seção Outros donos e cônjuge).' : '')
        : (in_array($d['documento'], $consultadosMatricula, true) ? ' como vendedor. Consultamos as certidões e os processos dele (seção Outros donos e cônjuge); a venda exige a assinatura de todos os donos.'
            : ' como vendedor. Inclua como vendedor: a venda exige a assinatura de todos os donos.') }}</p>
@endforeach

@if($conferenciaCib !== null)
@include('reports.relatorio._cib-conferencia', ['numero' => ++$n])
@endif

@if($leituraDados !== null && $laudo)
    @include('reports.relatorio._laudo-matricula', ['dados' => $leituraDados, 'alertas' => $leituraAlertas])
@elseif($leituraDados !== null)
    @include('reports.matricula._leitura-corpo', ['dados' => $leituraDados, 'alertas' => $leituraAlertas, 'visualizacao' => $visualizacao, 'secaoInicial' => $n + 1, 'editorialRelatorio' => true])
    @php $n += 4 + (empty($leituraAlertas) ? 0 : 1) + (empty($leituraDados['onus_cancelados']) ? 0 : 1); @endphp
@else
    @include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Leitura da matrícula', 'icone' => 'documento'])
    @if(($leituraModel?->status ?? null) === \App\Models\MatriculaLeitura::STATUS_FALHOU)
    <p class="aviso">A leitura automática da matrícula não pôde ser feita por uma instabilidade na integração com o serviço de leitura; confira o PDF anexo. {{ $pedirLeitura }}@if($estornoLeitura > 0) {{ $devolucaoLeitura }}@endif</p>
    @else
    <p class="aviso">Não conseguimos ler a matrícula com segurança; confira o PDF anexo.@if($estornoLeitura > 0) {{ $devolucaoLeitura }}@endif</p>
    @endif
@endif

@if($processosOnus !== [])
    @if($laudo)
    @foreach(\App\Support\Reports\LaudoMatricula::processos($processosOnus) as $po)
    <div class="laudo-junto">
    @if($loop->first)
    @include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Processos citados na matrícula', 'icone' => 'balanca'])
    <p class="laudo-apoio">Lidos uma vez, pelo número. A situação vem da última movimentação.</p>
    @endif
    <div class="laudo-registro">
        <table class="laudo-registro-topo"><tr><td><strong>{{ $po['tipo'] }}</strong></td><td class="laudo-registro-selo laudo-registro-de">{{ $po['onus'] }}</td></tr></table>
        @include('reports.relatorio._laudo-campos', ['campos' => $po['campos']])
    </div>
    </div>
    @endforeach
    @else
    @include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Processos dos ônus'])
    @include('reports.relatorio._processos-onus', ['processosOnus' => $processosOnus])
    @endif
@endif

@foreach($regular ? [] : $vendedores as $v)
@if($laudo)
    @component('reports.relatorio._laudo-pessoa', ['v' => $v, 'papelPessoa' => $papel])
    @include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => \App\Support\Reports\LaudoImovel::nome($v['nome']) ?: $doc($v['documento']), 'icone' => 'perfil'])
    @endcomponent
@else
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
@endif
@if(isset($v['credito_reunido']))
    @include('reports.relatorio._credito-reunido', ['reunido' => $v['credito_reunido']])
@endif
@endforeach

@if($laudo)
@foreach($achadosMatricula as $v)
    @component('reports.relatorio._laudo-pessoa', ['v' => $v, 'papelPessoa' => (['co_dono' => 'Outro dono', 'conjuge' => 'Cônjuge'][$v['papel'] ?? ''] ?? 'Achado na matrícula').(($v['papel'] ?? '') === 'co_dono' && filled($v['vinculo'] ?? null) ? ', '.$v['vinculo'] : '')])
    @if($loop->first)
    @include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Outros donos e cônjuge', 'icone' => 'equipe'])
    <p class="nota">{{ 'Pessoas que a matrícula mostra e que não foram informadas no pedido. Consultamos as mesmas fontes do '.($anunciar ? 'dono' : 'vendedor').', no estado do imóvel.' }}</p>
    @endif
    <h3>{{ \App\Support\Reports\LaudoImovel::nome($v['nome']) ?: $doc($v['documento']) }}</h3>
    @endcomponent
@endforeach
@if($pessoasFora !== [])
    @if($achadosMatricula === [])
    @include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Outros donos e cônjuge', 'icone' => 'equipe'])
    @endif
    @include('reports.relatorio._pessoas-achadas', ['achados' => [], 'fora' => $pessoasFora, 'nota' => 'Também aparecem na matrícula, e não consultamos.'])
@endif
@elseif($achadosMatricula !== [] || $pessoasFora !== [])
    @include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Outros donos e cônjuge'])
    @include('reports.relatorio._pessoas-achadas', ['achados' => $achadosMatricula, 'fora' => $pessoasFora,
        'nota' => 'Pessoas que a matrícula mostra e que não foram informadas no pedido. Consultamos as mesmas fontes do '.($anunciar ? 'dono' : 'vendedor').', no estado do imóvel.'])
@endif

@unless($anunciar || $regular)
@include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Donos anteriores', 'icone' => 'historico'])
@if($donos === [] && $donosSemDocumento === [])
    <p>Nenhuma transmissão nos últimos {{ (int) config('relatorios.imovel.donos_anteriores_anos', 5) }} anos com dono anterior identificável na leitura.</p>
@endif
@foreach($donos as $d)
    <h3>{{ ($laudo ? \App\Support\Reports\LaudoImovel::nome($d['nome']) : $d['nome']) ?: $doc($d['documento']) }} · {{ $laudo ? 'vendeu em' : 'transmitiu em' }} {{ $d['data_transmissao'] }} ({{ $d['ato'] }})</h3>
    @if($d['acao_anterior'] !== [])
        <p class="aviso">Ação contra quem vendeu já existia quando o imóvel foi transmitido ({{ count($d['acao_anterior']) }}). Avalie risco de fraude contra credores.</p>
    @endif
    <table class="table"><thead><tr><th style="width:{{ $laudo ? 66 : 60 }}%">{{ $laudo ? 'O que consultamos' : 'Fonte' }}</th><th style="width:{{ $laudo ? 34 : 40 }}%">Resultado</th></tr></thead><tbody>
    @foreach($d['linhas'] as $l)<tr><td @class(['com-ponto' => $laudo])>@if($laudo)<span class="ponto" style="background-color: {{ $pontoDe(\App\Support\Reports\LaudoImovel::corDaLinha($l)) }};"></span>@endif{{ $laudo ? \App\Support\Reports\LaudoImovel::fonte($l['rotulo'], array_column($d['linhas'], 'rotulo')) : $l['rotulo'] }}</td><td @class(['consta' => $laudo && in_array(\App\Support\Reports\LaudoImovel::corDaLinha($l), ['consta', 'vermelho'], true), 'atencao' => $laudo && \App\Support\Reports\LaudoImovel::corDaLinha($l) === 'amarelo'])>{{ $laudo ? \App\Support\Reports\LaudoImovel::resultado($l, $d['processos']) : ($l['status_texto'] ?: $sit($l['situacao'])) }}</td></tr>@endforeach
    </tbody></table>
    @if($d['processos'] !== [] && $laudo)
        @include('reports.relatorio._laudo-processos', ['processos' => $d['processos'], 'comVenda' => true])
    @elseif($d['processos'] !== [])
        <table class="table"><thead><tr><th style="width:36%">Número</th><th style="width:30%">Tribunal</th><th style="width:18%">Distribuição</th><th style="width:16%">Antes da venda?</th></tr></thead><tbody>
        @foreach($d['processos'] as $p)<tr><td class="mono">{{ $p['numero'] }}</td><td>{{ $p['tribunal'] }}</td><td>{{ $p['distribuicao'] }}</td><td>{{ $p['anterior_transmissao'] === null ? 'Sem data' : ($p['anterior_transmissao'] ? 'Sim' : 'Não') }}</td></tr>@endforeach
        </tbody></table>
    @endif
@endforeach
@foreach($donosSemDocumento as $d)
    <p class="nota">{{ $laudo ? \App\Support\Reports\LaudoImovel::nome($d['nome']) : $d['nome'] }} ({{ $d['ato'] }}{{ $d['data'] ? ', '.$d['data'] : '' }}): não verificado, sem CPF/CNPJ legível na matrícula. {{ $conferirDono }}</p>
@endforeach
@endunless

@if(! $rural || $prefeitura !== [])
@include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Prefeitura', 'icone' => 'predio'])
@if($prefeitura !== [])
    <table class="table"><thead><tr><th style="width:60%">Consulta</th><th style="width:40%">Resultado</th></tr></thead><tbody>
    @foreach($prefeitura as $p)<tr><td @class(['com-ponto' => $laudo])>@if($laudo)<span class="ponto" style="background-color: {{ $pontoDe(\App\Support\Reports\LaudoImovel::corDaPrefeitura($p, $semaforo['gatilhos'])) }};"></span>@endif{{ $p['rotulo'] }}</td><td @class(['consta' => $laudo && in_array(\App\Support\Reports\LaudoImovel::corDaPrefeitura($p, $semaforo['gatilhos']), ['consta', 'vermelho'], true), 'atencao' => $laudo && \App\Support\Reports\LaudoImovel::corDaPrefeitura($p, $semaforo['gatilhos']) === 'amarelo'])>{{ $p['status_texto'] ?: $sit($p['situacao']) }}</td></tr>@endforeach
    </tbody></table>
@else
    <p>Não temos consulta automática à prefeitura de {{ $municipioImovel ?: 'deste município' }}{{ $prefeituraSolicitada ? ' para este imóvel' : '' }}; {{ $regular ? 'tire na prefeitura' : 'peça '.($anunciar ? 'ao dono' : 'ao vendedor') }} a certidão negativa de débitos do IPTU.</p>
@endif

@endif

@if(($rural && $checklist !== []) || (! $rural && ! $laudo))
@include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => $rural ? 'Antes de assinar' : ($regular ? 'Para deixar em ordem' : ($anunciar ? 'Antes de anunciar' : 'Checklist antes de assinar'))])
<table class="table"><tbody>
@foreach($checklist as [$item, $porque])<tr><td style="width:6%"><span style="display:inline-block;width:3mm;height:3mm;border:0.8pt solid #0f1a29"></span></td><td><strong>{{ $item }}</strong>@if($porque !== '')<br><span class="nota">{{ $porque }}</span>@endif</td></tr>@endforeach
</tbody></table>
@endif

@if($semResposta !== [] && ! $laudo)
    @include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Fontes que não responderam'])
    <p>{{ implode(' · ', $semResposta) }}</p>
@endif

@if($laudo)
<div class="laudo-junto">
@include('reports.relatorio._secao', ['numero' => ++$n, 'titulo' => 'Palavras deste relatório', 'icone' => 'livro'])
<table class="laudo-glossario">@foreach(\App\Support\Reports\LaudoImovel::GLOSSARIO as [$termo, $sentido])<tr><td class="termo" style="width:34mm">{{ $termo }}</td><td>{{ \App\Support\Reports\TextoPdf::junto($sentido) }}</td></tr>@endforeach</table>
</div>
@endif

<p class="nota">Anexo: o PDF da matrícula emitido pelo cartório, nas páginas seguintes.</p>
@endsection
