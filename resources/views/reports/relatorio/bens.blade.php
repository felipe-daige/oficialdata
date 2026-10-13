@php
    $corResumo = '#061122';
@endphp
@extends('reports.relatorio.layout')
@section('titulo', data_get($pedido->composicao, 'socio_anexo') ? 'Anexo patrimonial do sócio' : 'Relatório de busca de bens')
@section('rodape_hash', $hashDoc)
@section('rodape_doc_tipo', 'rel')
@section('rodape_nota')
Só a certidão do cartório tem fé pública. Base própria OficialData: indício histórico, não substitui a certidão de matrícula.
@endsection
@section('capa')
@include('reports.partials._capa-parecer', [
    'eyebrow' => (data_get($pedido->composicao, 'socio_anexo') ? 'ANEXO DO SÓCIO' : 'BUSCA DE BENS').' · '.($pedido->tipo_pessoa === 'PF' ? 'PESSOA FÍSICA' : 'PESSOA JURÍDICA'),
    'nome' => $nome ?: 'Nome não identificado',
    'documento' => ($pedido->tipo_pessoa === 'PF' ? 'CPF ' : 'CNPJ ').\App\Support\Documento::formatar($pedido->documento),
    'selo' => ['rotulo' => 'TERMÔMETRO PATRIMONIAL', 'valor' => $termometro['rotulo'], 'resumo' => 'Pesquisa de patrimônio · não é classificação de risco', 'fundo' => '#061122', 'texto' => '#ffffff'],
    'meta' => [
        'Emitido em' => $emitidoEm,
        'Abrangência' => implode(', ', $pedido->ufs ?? []) ?: 'Bases nacionais',
        'Pedido' => '#'.$pedido->id,
        'Finalidade declarada' => \Illuminate\Support\Str::limit((string) $pedido->finalidade, 60),
        'Protocolo' => $hashDoc,
    ],
    'conferenciaUrl' => \App\Support\Documento\Conferencia::url('rel', $hashDoc),
])
@endsection
@push('estilos')
<style>
.bem-card { border: 0.7pt solid #dfe5ed; border-left: 2pt solid #061122; padding: 4mm; margin: 3mm 0 5mm; page-break-inside: avoid; }
.bem-card h3, .empresa-cabecalho h3 { margin: 0 0 2mm; font-family: 'InterSemi'; font-size: 13pt; line-height: 1.35; }
.bem-card p { margin-bottom: 2mm; }
.bem-cartorio { font-size: 11pt; color: #253246; }
.bem-dados { margin: 3mm 0; }
.bem-dados td { vertical-align: top; padding: 1.5mm 0; font-size: 10pt; }
.bem-dados .campo { width: 30%; padding-right: 3mm; color: #5f6b7c; font-size: 9pt; }
.bem-procedencia { border-top: 0.5pt solid #dfe5ed; padding-top: 2.5mm; margin-top: 3mm; color: #5f6b7c; font-size: 9pt; line-height: 1.5; }
.bem-procedencia p { margin-bottom: 1mm; font-size: 9pt; }
.empresa-cabecalho { border-left: 2pt solid #061122; background-color: #f3f5f8; padding: 4mm; margin-top: 6mm; page-break-inside: avoid; page-break-after: avoid; }
.empresa-cabecalho p { margin: 0; font-size: 10pt; }
.empresa-subtitulo { font-size: 11pt; margin: 4mm 0 2mm; }
.empresa-fontes th:first-child { width: 65%; }
.empresa-fontes { margin-top: 0; }
.empresa-bens-cabecalho { page-break-inside: avoid; page-break-after: avoid; }
.bem-acao { background-color: #f3f6fb; border-left: 2pt solid #2f5fa7; padding: 2.5mm 3mm; margin-top: 3mm; }
.bem-acao p { margin-bottom: 1.5mm; font-size: 9.5pt; line-height: 1.5; }
.bem-acao p:last-child { margin-bottom: 0; }
.bem-acao a { color: #1d4f9a; text-decoration: underline; }
.aviso-patrimonial { font-size: 9pt; color: #5f6b7c; padding: 3mm 0; line-height: 1.5; }
</style>
@endpush
@section('conteudo')
@if($anexo = data_get($pedido->composicao, 'socio_anexo'))
<div class="aviso-patrimonial">
    <strong>Anexo do relatório da empresa {{ $anexo['empresa_nome'] ?: 'não identificada' }}</strong>
    · CNPJ <x-documento-pdf :valor="$anexo['empresa_documento']" /> · pedido #{{ $anexo['pedido_origem_id'] }}.
    O CPF foi escolhido e a identidade declarada pelo solicitante. Correspondência por nome ou CPF parcial é indício sujeito a homônimos.
    Os resultados abaixo pertencem ao sócio e às empresas vinculadas indicadas, sem pesquisa adicional em cartórios. Bens do sócio não são bens da empresa de origem.
</div>
@endif
@php
    $numeroSecao = 0;
@endphp
@php
    $formatarData = fn ($data) => $data ? \Carbon\Carbon::parse($data)->format('d/m/Y') : 'data não informada';
    $resultadoFonte = fn ($situacao) => [
        'positiva' => 'Registros encontrados',
        'negativa' => 'Nenhum registro encontrado',
        'indeterminada' => 'Sem veredito',
        'nao_respondeu' => 'Não respondeu',
        'nao_consultada' => 'Não consultada',
    ][$situacao] ?? (str_replace('_', ' ', (string) $situacao) ?: 'Não informado');
    $tipos = ['imovel_matriculado' => 'Imóveis por UF', 'imovel_uniao' => 'Imóveis da União', 'imovel_rural' => 'Imóveis rurais', 'marca' => 'Marcas', 'credito' => 'Valores a receber'];
@endphp
@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Sumário patrimonial'])
<div class="box"><h3>{{ $termometro['rotulo'] }}</h3>
<p>{{ count($pedido->ufs ?? []) === 26 ? 'Busca nacional — 26 UFs' : 'UFs pesquisadas: '.(implode(', ', $pedido->ufs ?? []) ?: 'nenhuma; bases nacionais sem emolumento') }}</p>
<table class="table"><thead><tr><th>Tipo de bem</th><th class="right">Localizados</th></tr></thead><tbody>
@forelse($termometro['contagens'] as $tipo => $quantidade)<tr><td>{{ $tipos[$tipo] ?? $tipo }}</td><td class="right">{{ $quantidade }}</td></tr>
@empty<tr><td colspan="2">Nenhum bem localizado nas fontes que responderam.</td></tr>@endforelse
</tbody></table>
<p>Contagens incluem bens localizados nas empresas pesquisadas. Capital social não é patrimônio disponível para penhora.</p></div>
@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Leitura patrimonial'])
@foreach(explode("\n\n", $leitura['texto']) as $paragrafo)<p>{{ $paragrafo }}</p>@endforeach
@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Identificação e vínculos'])
@if($pedido->tipo_pessoa === 'PJ')
<x-empresa-pdf :nome="$nome" :documento="$pedido->documento"
    :campos="\App\Support\Reports\FichaEmpresaPdf::campos($identificacao)"
    :socios="$sociosAlvo ?? null" fonte-socios="Receita Federal" />
@else
<table class="table"><tbody>
<tr><td>Nome</td><td>{{ $nome }}</td></tr>
<tr><td>{{ $pedido->tipo_pessoa === 'PF' ? 'CPF' : 'CNPJ' }}</td><td><x-documento-pdf :valor="$pedido->documento" /></td></tr>
<tr><td>Situação cadastral</td><td>{{ $identificacao['situacao'] ?? 'Situação não confirmada' }}</td></tr>
@if(!empty($identificacao['municipio']) || !empty($identificacao['uf']))
<tr><td>Localidade</td><td>{{ implode(' / ', array_filter([$identificacao['municipio'] ?? '', $identificacao['uf'] ?? ''])) }}</td></tr>
@endif
</tbody></table>
@endif
@if($pedido->tipo_pessoa === 'PF' && empty($identificacao['nascimento_confirmado']))<p class="aviso-patrimonial">Identificação não confirmada na Receita. Valores a receber não consultados sem nascimento confirmado.</p>@endif
@if($vinculos !== [] || $empresas !== [])
<p>{{ count($vinculos) === 1 ? '1 participação societária informada' : count($vinculos).' participações societárias informadas' }}. A ficha de cada empresa e os bens localizados nela estão na seção Empresas do alvo, no fim do relatório.</p>
@endif
@foreach($tipos as $tipo => $titulo)
@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => $titulo])
@php $lista = array_values(array_filter($bens, fn ($b) => $b['tipo'] === $tipo)); @endphp
@if($tipo === 'imovel_matriculado' && collect($lista)->contains(fn ($b) => in_array($b['vinculo'] ?? null, [null, '', \App\Support\Bem::VINCULO_INDETERMINADO], true)))
<div class="bem-acao" style="margin:0 0 4mm;">
<p><strong>Como descobrir o vínculo.</strong> A pesquisa achou o documento nestas matrículas, mas não diz se o consultado é proprietário, ex-proprietário, credor ou outro papel. A matrícula responde, e dá para emitir pela {{ \App\Support\Marca::nome() }} a partir de cada card: a visualização traz o conteúdo em minutos, e a certidão de inteiro teor tem fé pública para juntar ao processo.</p>
</div>
@endif
@forelse($lista as $bem)
@include('reports.relatorio._bem-bens', ['bem' => $bem])
@empty<p>Nenhum bem listado neste grupo. Verifique a cobertura e as fontes que não responderam antes de concluir ausência.</p>@endforelse
@if($tipo === 'imovel_matriculado')
@foreach($fontes as $fonte)
@if($fonte['chave'] === 'pesquisa_previa_bens')<p>{{ $fonte['uf'] }} — {{ $fonte['situacao'] === 'negativa' ? 'Nada localizado na pesquisa desta UF' : ($fonte['texto'] ?: $resultadoFonte($fonte['situacao'])) }}</p>@endif
@endforeach
<h3>Imóveis já vistos na base própria</h3><p>{{ $avisoBasePropria }}</p>
@forelse($basePropria as $bem) @include('reports.relatorio._bem-bens', ['bem' => $bem]) @empty<p>Nenhum imóvel histórico adicional.</p>@endforelse
@endif
@endforeach
@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Empresas do alvo'])
<p class="aviso-patrimonial">As empresas abaixo foram pesquisadas por vínculo societário com o alvo. Os bens listados nesta seção se referem a cada empresa; não comprovam propriedade direta do alvo.</p>
@forelse($empresas as $empresa)
<x-empresa-pdf :nome="$empresa['razao_social'] ?? null" :documento="$empresa['cnpj'] ?? $empresa['documento'] ?? null"
    :campos="\App\Support\Reports\FichaEmpresaPdf::campos($empresa)"
    :socios="$empresa['socios'] ?? $empresa['qsa'] ?? null" fonte-socios="Receita Federal" />
<h3 class="empresa-subtitulo">Resultado das fontes pesquisadas</h3>
<table class="table empresa-fontes"><thead><tr><th>Fonte</th><th>Resultado</th></tr></thead><tbody>
@forelse($empresa['fontes'] as $fonte)
<tr><td>{{ $fonte['fonte'] }}</td><td>{{ $resultadoFonte($fonte['situacao']) }}</td></tr>
@empty<tr><td colspan="2">Nenhuma fonte informada para esta empresa.</td></tr>@endforelse
</tbody></table>
<div class="empresa-bens-cabecalho">
<h3 class="empresa-subtitulo">Bens listados nesta empresa</h3>
<p class="nota">{{ $empresa['razao_social'] ?? 'Empresa' }} · CNPJ <x-documento-pdf :valor="$empresa['cnpj'] ?? $empresa['documento'] ?? ''" /></p>
</div>
@forelse($empresa['bens'] as $bem)
@include('reports.relatorio._bem-bens', ['bem' => $bem])
@empty<p class="aviso-patrimonial">Nenhum bem listado nas respostas recebidas para esta empresa. A ausência de resposta da empresa não altera o termômetro do alvo.</p>@endforelse
@empty<p>Nenhuma participação ativa com situação cadastral confirmada selecionada.</p>@endforelse
@php
    $digitosCnpj = fn ($e) => preg_replace('/\D/', '', (string) ($e['cnpj'] ?? $e['documento'] ?? ''));
    $cnpjsPesquisados = array_map($digitosCnpj, $empresas);
    $outrasParticipacoes = array_values(array_filter($vinculos, fn ($v) => ! in_array($digitosCnpj($v), $cnpjsPesquisados, true)));
@endphp
@if($outrasParticipacoes !== [])
<h3 class="empresa-subtitulo">Outras participações informadas pela Receita Federal</h3>
<p class="aviso-patrimonial">Empresas em que o alvo consta como sócio, mas que não foram pesquisadas por bens neste relatório.</p>
@foreach($outrasParticipacoes as $v)
<x-empresa-pdf :nome="$v['razao_social'] ?? 'Empresa'" :documento="$v['cnpj'] ?? $v['documento'] ?? null"
    :campos="\App\Support\Reports\FichaEmpresaPdf::campos($v)"
    :socios="$v['socios'] ?? $v['qsa'] ?? null" fonte-socios="Receita Federal" />
@endforeach
@endif
<h3 class="empresa-subtitulo">Vínculos informados pela JUCESP</h3>
@forelse($jucesp as $empresa)
<x-empresa-pdf :nome="$empresa['empresa'] ?? null" :documento="$empresa['cnpj'] ?? null"
    :campos="['NIRE' => $empresa['nire'] ?? 'Não informado', 'Município' => $empresa['municipio'] ?? null, 'Situação cadastral' => $empresa['situacao_cadastral'] ?? $empresa['situacao'] ?? 'Não confirmada']"
    :socios="$empresa['socios'] ?? null" fonte="JUCESP" fonte-socios="JUCESP" />
@empty<p>Nenhum vínculo adicional informado.</p>@endforelse
<p class="aviso-patrimonial">A lista da JUCESP pode incluir vínculos históricos e não informa necessariamente a situação cadastral atual; sem confirmação de atividade, não acende o termômetro.</p>
@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Concorrência de credores — PGFN'])
<p>{{ $pgfn['mensagem'] ?? $pgfn['status'] ?? 'Fonte não respondeu ou não foi consultada.' }}</p>
@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Próximos passos'])
<p>Para vínculos de imóveis: pedir certidão de matrícula ou inteiro teor, verificar titularidade atual, ônus e averbações e avaliar averbação de penhora. Compra à parte em Consultas: {{ url('/app/consulta/nova') }}.</p>
<p>Empresas e marcas exigem exame dos direitos do devedor. Para ativos financeiros e veículos, avaliar pedidos de SISBAJUD, RENAJUD e INFOJUD ao juízo competente.</p>
<p>Não há garantia de penhorabilidade: avaliar bem de família, impenhorabilidade legal e direitos de terceiros.</p>
@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Fontes, cobertura e limites'])
<table class="table"><thead><tr><th style="width:37%;">Fonte / UF</th><th style="width:43%;">Resultado</th><th style="width:20%;">Data</th></tr></thead><tbody>
@foreach($fontes as $fonte)<tr><td>{{ $fonte['fonte'] }} {{ $fonte['uf'] }}</td><td>{{ $resultadoFonte($fonte['situacao']) }}@if(!empty($fonte['texto']))<div class="nota">{{ $fonte['texto'] }}</div>@endif</td><td>{{ $formatarData($fonte['em'] ?? null) }}</td></tr>@endforeach
</tbody></table>
<p>UFs não pesquisadas: {{ implode(', ', array_diff(\App\Services\Relatorios\ComposicaoEssencial::UFS, $pedido->ufs ?? [])) ?: 'nenhuma' }}.</p>
@foreach((array) data_get($pedido->composicao, 'estornos_ufs', []) as $uf => $valor)<p>UF {{ $uf }} não paga na origem: R$ {{ number_format($valor, 2, ',', '.') }} devolvidos.</p>@endforeach
@foreach(['paginacao_alvo', 'paginacao_empresas'] as $grupo)
@foreach((array) data_get($pedido->composicao, $grupo, []) as $paginacao)<p>SIGEF: {{ $paginacao['ate'] }} de {{ $paginacao['total'] }} páginas previstas; {{ $paginacao['restantes'] }} além do teto da origem. Falhas podem reduzir a cobertura efetivamente recebida.</p>@endforeach
@endforeach
@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Metodologia'])
@php
    $legendaOrigens = [
        'Registro de imóveis (pesquisa)' => 'a pesquisa do serviço de registro de imóveis ligou o documento a uma matrícula e diz em qual cartório pedir a certidão.',
        'Fonte oficial' => 'o bem consta no cadastro do órgão (União, INCRA, INPI, Banco Central), o que não prova propriedade atual.',
        'Base própria OficialData' => 'imóvel que apareceu numa consulta anterior, com a data em que foi visto.',
    ];
    $origensPresentes = collect($bens)->merge($basePropria)->merge(collect($empresas)->flatMap(fn ($e) => $e['bens'] ?? []))
        ->pluck('origem')->filter()->unique()->all();
    $legendaOrigens = array_intersect_key($legendaOrigens, array_flip($origensPresentes));
@endphp
@if($legendaOrigens !== [])
<p>Cada bem traz, no rodapé do card, a origem do dado:</p>
@foreach($legendaOrigens as $origem => $explicacao)<p><strong>{{ $origem }}:</strong> {{ $explicacao }}</p>@endforeach
<p>Para usar um imóvel como prova em juízo, peça a certidão de matrícula ou de inteiro teor ao cartório indicado.</p>
@endif
<p>Registro em base pública não prova propriedade atual. Vínculo registral pode indicar ex-proprietário, credor, usufrutuário ou locador. Só a certidão do cartório tem fé pública. A pesquisa prévia não inclui transcrições anteriores a 1º/01/1976 e depende da cobertura dos cartórios.</p>
<p>Veículos, aeronaves e embarcações estão fora do escopo. Ausência na base consultada não prova inexistência de patrimônio. Este relatório não substitui análise jurídica individual.</p>
@if(!empty($anexos))
<div style="page-break-before: always;">
@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Anexos · documentos oficiais'])
<p>{{ !empty($anexosIncorporados) ? 'Os comprovantes disponíveis emitidos pelas fontes seguem ao final deste relatório, na íntegra e sem alteração, na ordem abaixo.' : 'Os comprovantes emitidos pelas fontes estão arquivados em Meus Arquivos da conta que pediu o relatório.' }}</p>
<table class="table"><thead><tr><th>Documento</th><th class="right">Páginas</th></tr></thead><tbody>
@foreach($anexos as $anexo)
<tr><td>{{ $anexo['rotulo'] }}</td><td class="right">@if($anexo['de']){{ $anexo['de'] }}@if($anexo['ate'] !== $anexo['de'])–{{ $anexo['ate'] }}@endif @else Disponível em Meus Arquivos @endif</td></tr>
@endforeach
</tbody></table>
</div>
@endif
@endsection
