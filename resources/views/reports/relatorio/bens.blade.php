@use('App\Support\Reports\ResumoBensPdf')
@php $corResumo = '#061122'; @endphp
@extends('reports.relatorio.layout')
@section('titulo', data_get($pedido->composicao, 'socio_anexo') ? 'Anexo patrimonial do sócio' : 'Busca de bens')
@section('rodape_hash', $hashDoc)
@section('rodape_doc_tipo', 'rel')
@section('fecho')
@php $conferenciaUrl = \App\Support\Documento\Conferencia::url('rel', $hashDoc, ficha: (bool) ($marcaPdf ?? null)?->ficha); @endphp
<table class="fecho-bens"><tr>
<td style="width:82%;"><strong>Autenticidade</strong><br><a href="{{ $conferenciaUrl }}">{{ preg_replace('#^https?://#', '', $conferenciaUrl) }}</a></td>
<td class="qr" style="width:18%;"><img src="{{ \App\Support\QrCode::pngDataUri($conferenciaUrl, 4, 4, ($marcaPdf ?? null)?->ficha ? \App\Support\Ficha\MarcaFicha::TINTA : null) }}" width="78" height="78" alt="QR de conferência"></td>
</tr></table>
@endsection
@section('cobertura_no_conteudo', '1')
@section('rodape_identidade')
{{ $pedido->tipo_pessoa === 'PF' ? 'CPF' : 'CNPJ' }} <x-documento-pdf :valor="$pedido->documento" /> · Pedido #{{ ($marcaPdf ?? null)?->pedido ?? $pedido->id }}
@endsection
@push('estilos')
@include('reports.relatorio._bens-estilos')
@endpush
@section('conteudo')
@php
    $formatarData = fn ($data) => $data ? \Carbon\Carbon::parse($data)->format('d/m/Y') : 'Não informada';
    $resultadoFonte = fn ($situacao) => ResumoBensPdf::situacao($situacao);
    $corResultado = fn ($situacao) => match ($situacao) {
        'positiva' => 'background-color:#e6f1ef;color:#22564f;',
        'negativa' => 'background-color:#e6f1ef;color:#22564f;',
        'nao_consultada' => 'background-color:#edf1f5;color:#465970;',
        default => 'background-color:#f8efd9;color:#76581b;',
    };
    $resumo = ResumoBensPdf::montar($bens, $empresas, $fontes);
    $todosBens = collect($bens)->merge($basePropria)->merge(collect($empresas)->flatMap(fn ($empresa) => $empresa['bens'] ?? []));
    $temMatriculas = $todosBens->contains('tipo', 'imovel_matriculado');
    $camposAlvo = $pedido->tipo_pessoa === 'PJ'
        ? \App\Support\Reports\FichaEmpresaPdf::campos($identificacao)
        : array_filter(['Situação cadastral' => $identificacao['situacao'] ?? null, 'Localidade' => implode(' / ', array_filter([$identificacao['municipio'] ?? '', $identificacao['uf'] ?? '']))]);
    $outrasParticipacoes = ResumoBensPdf::outrasParticipacoes($vinculos, $empresas);
    $anexoSocio = data_get($pedido->composicao, 'socio_anexo');
    $enderecosPrivados = $enderecosPrivados ?? [];
    $matriculasAlvo = collect($bens)->where('tipo', 'imovel_matriculado')->count();
    $baseRespondeu = $enderecosPrivados !== [] || in_array($situacaoBasePrivada ?? '', ['positiva', 'negativa'], true);
    $onrRespondeu = $matriculasAlvo > 0 || collect($fontes)->contains(fn ($fonte) => ($fonte['chave'] ?? '') === 'pesquisa_previa_bens' && in_array($fonte['situacao'] ?? '', ['positiva', 'negativa'], true));
    $identidadeCurta = array_intersect_key($camposAlvo, array_flip(['Situação cadastral', 'Localidade']));
    $camposAlvo = array_diff_key($camposAlvo, $identidadeCurta);
    $temDetalhes = $bens !== [] || $empresas !== [] || $basePropria !== [] || $enderecosPrivados !== [] || $outrasParticipacoes !== [] || $jucesp !== [] || $camposAlvo !== [] || !empty($sociosAlvo);

@endphp
<div class="abertura{{ !$temDetalhes ? ' abertura-compacta' : '' }}">
    <p class="edicao">{{ $anexoSocio ? 'ANEXO DO SÓCIO' : 'BUSCA DE BENS' }} · {{ $pedido->tipo_pessoa === 'PF' ? 'PESSOA FÍSICA' : 'PESSOA JURÍDICA' }}</p>
    <h1>{{ $nome ?: 'Nome não identificado' }}</h1>
    <p class="documento">{{ $pedido->tipo_pessoa === 'PF' ? 'CPF' : 'CNPJ' }} <x-documento-pdf :valor="$pedido->documento" /></p>
    @if($identidadeCurta !== [])<p class="nota">@foreach($identidadeCurta as $rotulo => $valor){{ $rotulo }}: {{ $valor }}@if(!$loop->last) · @endif @endforeach</p>@endif
    <p class="metadados">{{ $emitidoEm }} · Pedido #{{ ($marcaPdf ?? null)?->pedido ?? $pedido->id }}</p>
</div>
@if($anexoSocio)
<p class="nota"><strong>Anexo de {{ $anexoSocio['empresa_nome'] ?: 'empresa não identificada' }}</strong> · CNPJ <x-documento-pdf :valor="$anexoSocio['empresa_documento']" /> · pedido #{{ $anexoSocio['pedido_origem_id'] }}.<br>
Identidade do sócio declarada pelo solicitante; nome ou CPF parcial não afastam homônimos. Sem pesquisa adicional em cartórios. Bens do sócio não são bens da empresa de origem.</p>
@endif
@include('reports.relatorio._secao', ['numero' => 1, 'titulo' => 'Resultado da busca'])
@if($temDetalhes)
<table class="indicadores-bens"><tr>
    <td><span class="indicador-numero">{{ $onrRespondeu ? $matriculasAlvo : '-' }}</span><p>Matrículas vinculadas</p><span class="indicador-badge" style="background-color:#e9edf3;color:#243c59;">{{ !empty($pedido->ufs) ? 'Cartórios · '.count($pedido->ufs).' UF'.(count($pedido->ufs) > 1 ? 's' : '') : 'Pesquisa não selecionada' }}</span></td>
    <td><span class="indicador-numero">{{ $baseRespondeu ? count($enderecosPrivados) : '-' }}</span><p>Endereços</p><span class="indicador-badge" style="background-color:#f6eedc;color:#745a26;">{{ $baseRespondeu ? 'Base própria' : (($situacaoBasePrivada ?? '') === 'nao_respondeu' ? 'Base sem resposta' : 'Base não consultada') }}</span></td>
    <td><span class="indicador-numero">{{ count($empresas) }}</span><p>Empresas pesquisadas</p><span class="indicador-badge" style="background-color:#e9edf3;color:#243c59;">Vínculos societários</span></td>
</tr></table>
@endif
@if(!$temDetalhes)<p class="resultado-titulo">{{ ($termometro['faixa'] ?? null) === 'inconclusivo' ? 'Pesquisa inconclusiva' : 'Nenhum registro listado' }}</p>@endif
@include('reports.relatorio._cobertura-entregue')

@if($temDetalhes)
@if($enderecosPrivados !== [])
<h3>Endereços · base própria</h3>
@foreach($enderecosPrivados as $bem)
@include('reports.relatorio._endereco-bens', ['bem' => $bem, 'titularBens' => null])
@endforeach
@endif
@if($bens !== [])
<h3>Imóveis e demais registros</h3>
@foreach(ResumoBensPdf::TIPOS as $tipo => $rotulo)
@php $lista = array_values(array_filter($bens, fn ($bem) => $bem['tipo'] === $tipo)); @endphp
@if($lista !== [])
@if($tipo !== 'imovel_matriculado')<h3>{{ $rotulo }}</h3>@endif
@include('reports.relatorio._lista-bens', ['listaBens' => $lista])
@endif
@endforeach
@endif

@if($empresas !== [])
<h3>Empresas vinculadas</h3>
@foreach($empresas as $empresa)
<x-empresa-pdf :nome="$empresa['razao_social'] ?? null" :documento="$empresa['cnpj'] ?? $empresa['documento'] ?? null"
    :campos="\App\Support\Reports\FichaEmpresaPdf::campos($empresa)"
    :socios="$empresa['socios'] ?? $empresa['qsa'] ?? null" :mostrar-socios="!empty($empresa['socios'] ?? $empresa['qsa'] ?? null)" fonte-socios="Receita Federal" />
@if($empresa['bens'] !== [])
@include('reports.relatorio._lista-bens', ['listaBens' => $empresa['bens'], 'titularBens' => $empresa])
@endif
<table class="fontes-empresa">
@forelse($empresa['fontes'] as $fonte)<tr><td>{{ $fonte['fonte'] }}</td><td class="fonte-empresa-selo"><span class="resultado-badge" style="{{ $corResultado($fonte['situacao']) }}">{{ $resultadoFonte($fonte['situacao']) }}</span></td></tr>
@empty<tr><td colspan="2">Cobertura por fonte não informada.</td></tr>@endforelse
</table>
@endforeach
@endif
@if($outrasParticipacoes !== [])
<h3>Participações sem pesquisa de bens</h3>
@foreach($outrasParticipacoes as $empresa)
<x-empresa-pdf :nome="$empresa['razao_social'] ?? 'Empresa'" :documento="$empresa['cnpj'] ?? $empresa['documento'] ?? null"
    :campos="\App\Support\Reports\FichaEmpresaPdf::campos($empresa)"
    :socios="$empresa['socios'] ?? $empresa['qsa'] ?? null" :mostrar-socios="!empty($empresa['socios'] ?? $empresa['qsa'] ?? null)" fonte-socios="Receita Federal" />
@endforeach
@endif
@if($jucesp !== [])
<h3>Vínculos adicionais · JUCESP</h3>
<p class="nota">Podem incluir vínculos históricos; atividade atual não confirmada.</p>
@foreach($jucesp as $empresa)
<x-empresa-pdf :nome="$empresa['empresa'] ?? null" :documento="$empresa['cnpj'] ?? null"
    :campos="['NIRE' => $empresa['nire'] ?? null, 'Município' => $empresa['municipio'] ?? null, 'Situação cadastral' => $empresa['situacao_cadastral'] ?? $empresa['situacao'] ?? null]"
    :socios="$empresa['socios'] ?? null" :mostrar-socios="!empty($empresa['socios'])" fonte="JUCESP" fonte-socios="JUCESP" />
@endforeach
@endif
@if($basePropria !== [])
<h3>Acervo de consultas anteriores</h3>
@include('reports.relatorio._lista-bens', ['listaBens' => $basePropria])
@endif

@if($camposAlvo !== [] || !empty($sociosAlvo))
<h3>Cadastro do consultado</h3>
@if($camposAlvo !== [])
<table class="table cadastro-dados"><tbody>
@foreach($camposAlvo as $rotulo => $valor)<tr><td>{{ $rotulo }}</td><td>{{ is_array($valor) ? implode('; ', $valor) : $valor }}</td></tr>@endforeach
</tbody></table>
@endif
@if(!empty($sociosAlvo))<x-quadro-societario-pdf :socios="$sociosAlvo" fonte="Receita Federal" />@endif
@endif

@endif
<div class="inicio-cobertura">
@include('reports.relatorio._secao', ['numero' => 2, 'titulo' => 'Cobertura e conferência'])
<p class="nota">Cartórios · {{ implode(', ', $pedido->ufs ?? []) ?: 'não contratada' }}</p>
@if(!empty($pedido->finalidade))<p class="nota">Finalidade: {{ $pedido->finalidade }}</p>@endif
</div>
<table class="table"><thead><tr><th style="width:40%;">Fonte / UF</th><th class="center" style="width:40%;">Resultado</th><th style="width:20%;">Data</th></tr></thead><tbody>
@forelse($fontes as $fonte)
<tr><td>{{ $fonte['fonte'] }}{{ !empty($fonte['uf']) ? ' · '.$fonte['uf'] : '' }}</td><td class="center"><span class="resultado-badge" style="{{ $corResultado($fonte['situacao']) }}">{{ $resultadoFonte($fonte['situacao']) }}</span>@if(!empty($fonte['texto']) && !in_array(mb_strtolower(trim($fonte['texto'], '. ')), [mb_strtolower($resultadoFonte($fonte['situacao'])), 'pesquisa sem resposta', 'matrículas vinculadas ao documento'], true))<div class="nota">{{ $fonte['texto'] }}</div>@endif</td><td>{{ $formatarData($fonte['em'] ?? null) }}</td></tr>
@empty<tr><td colspan="3">Cobertura por fonte não informada.</td></tr>@endforelse
</tbody></table>
@if(!empty($pgfn['mensagem']) || !empty($pgfn['status']))<p class="nota"><strong>PGFN:</strong> {{ $pgfn['mensagem'] ?? $pgfn['status'] }}</p>@endif
@if($pedido->tipo_pessoa === 'PF' && empty($identificacao['nascimento_confirmado']))<p class="nota">Nascimento não confirmado na Receita; valores a receber não consultados.</p>@endif
@foreach((array) data_get($pedido->composicao, 'estornos_ufs', []) as $uf => $valor)<p class="nota">{{ $uf }}: pesquisa não paga na origem; R$ {{ number_format($valor, 2, ',', '.') }} devolvidos.</p>@endforeach
@foreach(['paginacao_alvo', 'paginacao_empresas'] as $grupo)
@foreach((array) data_get($pedido->composicao, $grupo, []) as $paginacao)<p class="nota">SIGEF: {{ $paginacao['ate'] }} de {{ $paginacao['total'] }} páginas previstas; {{ $paginacao['restantes'] }} além do teto. Falhas podem reduzir a cobertura recebida.</p>@endforeach
@endforeach

@if(!empty($anexos))
<h3>Anexos · documentos oficiais</h3>
<p class="nota">{{ !empty($anexosIncorporados) ? 'Originais disponíveis ao final, sem alteração.' : 'Documentos arquivados em Meus Arquivos.' }}</p>
<table class="table"><thead><tr><th>Documento</th><th class="right">Páginas</th></tr></thead><tbody>
@foreach($anexos as $anexo)
<tr><td>{{ $anexo['rotulo'] }}</td><td class="right">@if($anexo['de']){{ $anexo['de'] }}@if($anexo['ate'] !== $anexo['de'])–{{ $anexo['ate'] }}@endif @else Meus Arquivos @endif</td></tr>
@endforeach
</tbody></table>
@endif
@endsection
