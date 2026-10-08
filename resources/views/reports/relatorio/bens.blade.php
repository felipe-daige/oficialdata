@extends('reports.layout')
@section('titulo', 'Relatório de busca de bens')
@section('rodape_hash', $hashDoc)
@section('rodape_nota')
Só a certidão do cartório tem fé pública. Base própria OficialData: indício histórico, não substitui a certidão de matrícula.
@endsection
@section('conteudo')
@php
    $formatarData = fn ($data) => $data ? \Carbon\Carbon::parse($data)->format('d/m/Y') : 'data não informada';
    $tipos = ['imovel_matriculado' => 'Imóveis por UF', 'imovel_uniao' => 'Imóveis da União', 'imovel_rural' => 'Imóveis rurais', 'marca' => 'Marcas', 'credito' => 'Valores a receber'];
@endphp
<h1>Relatório de busca de bens</h1>
<h2>{{ $nome }}</h2>
<p><x-documento-pdf :documento="$pedido->documento" /> · Pedido #{{ $pedido->id }}</p>
<div class="box"><h2>{{ $termometro['rotulo'] }}</h2>
<p>{{ count($pedido->ufs ?? []) === 26 ? 'Busca nacional — 26 UFs' : 'UFs pesquisadas: '.(implode(', ', $pedido->ufs ?? []) ?: 'nenhuma; bases nacionais sem emolumento') }}</p>
@foreach($termometro['contagens'] as $tipo => $quantidade)<p>{{ $tipos[$tipo] ?? $tipo }}: {{ $quantidade }}</p>@endforeach
<p>Contagens incluem bens localizados nas empresas pesquisadas. Capital social não é patrimônio disponível para penhora.</p></div>
<h2>Camadas de origem</h2>
<table class="table"><thead><tr><th>Selo</th><th>O que significa</th><th>Fé pública</th></tr></thead><tbody>
<tr><td>Cartório</td><td>Certidão de matrícula ou inteiro teor. Compra à parte; não emitida neste relatório.</td><td>Sim — só esta</td></tr>
<tr><td>Registro de imóveis (pesquisa)</td><td>Vínculo registral no ONR; indica onde pedir certidão.</td><td>Não</td></tr>
<tr><td>Fonte oficial</td><td>Registro do órgão, sem prova de propriedade atual.</td><td>Não para propriedade</td></tr>
<tr><td>Base própria OficialData</td><td>Imóvel visto anteriormente, com data.</td><td>Não</td></tr>
</tbody></table>
<h2>Leitura patrimonial</h2>
@foreach(explode("\n\n", $leitura['texto']) as $paragrafo)<p>{{ $paragrafo }}</p>@endforeach
<h2>Identificação e vínculos</h2>
<p>{{ $nome }} · {{ $identificacao['situacao'] ?? 'Situação não confirmada' }} · {{ $identificacao['municipio'] ?? '' }}/{{ $identificacao['uf'] ?? '' }}</p>
@if($pedido->tipo_pessoa === 'PF' && empty($identificacao['nascimento_confirmado']))<p>Identificação não confirmada na Receita. Valores a receber não consultados sem nascimento confirmado.</p>@endif
@foreach($vinculos as $v)<p>{{ $v['razao_social'] ?? 'Empresa' }} · <x-documento-pdf :documento="$v['cnpj'] ?? $v['documento'] ?? ''" /> · {{ $v['situacao_cadastral'] ?? 'Situação não informada' }} · capital social R$ {{ number_format((float) ($v['capital_social'] ?? 0), 2, ',', '.') }}</p>@endforeach
@foreach($tipos as $tipo => $titulo)
<h2>{{ $titulo }}</h2>
@php($lista = array_values(array_filter($bens, fn ($b) => $b['tipo'] === $tipo)))
@forelse($lista as $bem)
@include('reports.relatorio._bem-bens', ['bem' => $bem])
@empty<p>Nenhum bem listado neste grupo. Verifique a cobertura e as fontes que não responderam antes de concluir ausência.</p>@endforelse
@if($tipo === 'imovel_matriculado')
@foreach($fontes as $fonte)
@if($fonte['chave'] === 'pesquisa_previa_bens')<p>{{ $fonte['uf'] }} — {{ $fonte['situacao'] === 'negativa' ? 'Nada localizado na pesquisa desta UF' : ($fonte['texto'] ?: $fonte['situacao']) }}</p>@endif
@endforeach
<h3>Imóveis já vistos na base própria</h3><p>{{ $avisoBasePropria }}</p>
@forelse($basePropria as $bem) @include('reports.relatorio._bem-bens', ['bem' => $bem]) @empty<p>Nenhum imóvel histórico adicional.</p>@endforelse
@endif
@endforeach
<h2>Empresas do alvo</h2>
@forelse($empresas as $empresa)
<h3>{{ $empresa['razao_social'] ?? 'Empresa' }} · <x-documento-pdf :documento="$empresa['cnpj'] ?? $empresa['documento']" /></h3>
@foreach($empresa['fontes'] as $fonte)<p>{{ $fonte['fonte'] }}: {{ $fonte['situacao'] }}</p>@endforeach
@forelse($empresa['bens'] as $bem) @include('reports.relatorio._bem-bens', ['bem' => $bem]) @empty<p>Nenhum bem listado. A ausência de resposta da empresa não altera o termômetro do alvo.</p>@endforelse
@empty<p>Nenhuma participação ativa com situação cadastral confirmada selecionada.</p>@endforelse
<h3>Vínculos informados pela JUCESP</h3>
@forelse($jucesp as $empresa)<p>{{ $empresa['empresa'] ?? 'Empresa' }} · NIRE {{ $empresa['nire'] ?? 'não informado' }} · {{ $empresa['municipio'] ?? '' }} · Situação cadastral {{ $empresa['situacao_cadastral'] ?? $empresa['situacao'] ?? 'não confirmada' }}</p>@empty<p>Nenhum vínculo adicional informado.</p>@endforelse
<p>A lista da JUCESP pode incluir vínculos históricos e não informa necessariamente a situação cadastral atual; sem confirmação de atividade, não acende o termômetro.</p>
<h2>Concorrência de credores — PGFN</h2>
<p>{{ $pgfn['mensagem'] ?? $pgfn['status'] ?? 'Fonte não respondeu ou não foi consultada.' }}</p>
<h2>Próximos passos</h2>
<p>Para vínculos de imóveis: pedir certidão de matrícula ou inteiro teor, verificar titularidade atual, ônus e averbações e avaliar averbação de penhora. Compra à parte em Consultas: {{ url('/app/consulta/nova') }}.</p>
<p>Empresas e marcas exigem exame dos direitos do devedor. Para ativos financeiros e veículos, avaliar pedidos de SISBAJUD, RENAJUD e INFOJUD ao juízo competente.</p>
<p>Não há garantia de penhorabilidade: avaliar bem de família, impenhorabilidade legal e direitos de terceiros.</p>
<h2>Fontes, cobertura e limites</h2>
<table class="table"><thead><tr><th>Fonte / UF</th><th>Resultado</th><th>Data</th></tr></thead><tbody>
@foreach($fontes as $fonte)<tr><td>{{ $fonte['fonte'] }} {{ $fonte['uf'] }}</td><td>{{ $fonte['situacao'] }} · {{ $fonte['texto'] }}</td><td>{{ $formatarData($fonte['em'] ?? null) }}</td></tr>@endforeach
</tbody></table>
<p>UFs não pesquisadas: {{ implode(', ', array_diff(\App\Services\Relatorios\ComposicaoEssencial::UFS, $pedido->ufs ?? [])) ?: 'nenhuma' }}.</p>
@foreach((array) data_get($pedido->composicao, 'estornos_ufs', []) as $uf => $valor)<p>UF {{ $uf }} não paga na origem: R$ {{ number_format($valor, 2, ',', '.') }} devolvidos.</p>@endforeach
@foreach(['paginacao_alvo', 'paginacao_empresas'] as $grupo)
@foreach((array) data_get($pedido->composicao, $grupo, []) as $paginacao)<p>SIGEF: {{ $paginacao['ate'] }} de {{ $paginacao['total'] }} páginas previstas; {{ $paginacao['restantes'] }} além do teto da origem. Falhas podem reduzir a cobertura efetivamente recebida.</p>@endforeach
@endforeach
<h2>Metodologia</h2>
<p>Registro em base pública não prova propriedade atual. Vínculo registral pode indicar ex-proprietário, credor, usufrutuário ou locador. Só a certidão do cartório tem fé pública. A pesquisa prévia não inclui transcrições anteriores a 1º/01/1976 e depende da cobertura dos cartórios.</p>
<p>Veículos, aeronaves e embarcações estão fora do escopo. Ausência na base consultada não prova inexistência de patrimônio. Este relatório não substitui análise jurídica individual.</p>
<p>Conferência: {{ \App\Support\Documento\Conferencia::url('rel', $hashDoc) }} · {{ $hashDoc }}</p>
@endsection
