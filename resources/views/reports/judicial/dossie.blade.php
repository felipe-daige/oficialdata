@extends('reports.layout')
@section('titulo', 'Dossiê Judicial')
@section('rodape_hash', $hash)
@section('rodape_nota', 'Cobertura restrita aos acervos e documentos informados. Não constitui certidão nacional de antecedentes nem aviso oficial de prazo.')
@section('conteudo')
    <div class="pdf-sintese">
        <h1 class="pdf-sintese-titulo">{{ $pedido->rotuloTipo() }}</h1>
        <p><strong>{{ $pedido->nome_informado }}</strong> · <x-documento-pdf :valor="$pedido->documento" /></p>
        <p>{{ count($numeros) }} processos únicos nos registros recebidos · {{ count($linhas) }} fontes contratadas</p>
        <p>UFs selecionadas: {{ implode(', ', $pedido->ufs) }}. Esferas: {{ implode(', ', data_get($pedido->composicao, 'judicial.esferas', [])) }}.</p>
        <p class="pdf-procedencia">Gerado em {{ now()->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }} · dados disponíveis no acervo na emissão.</p>
    </div>
    <div style="page-break-inside:avoid;margin-bottom:16px;text-align:center">
        <h2 style="font-size:13pt">Mapa do escopo contratado</h2>
        <img src="{{ $mapaCobertura }}" style="width:300px;height:255px" alt="Mapa dos estados selecionados e das fontes regionais contratadas">
        <p class="small muted">Azul: alguma fonte estadual ou regional contratada. Contorno forte: UF selecionada. Fontes de escopo próprio não preenchem estados. O mapa não comprova cobertura integral nem resposta bem-sucedida.</p>
    </div>
    <div class="secao"><h2 class="secao-header">Cobertura e respostas</h2><div class="secao-body">
        <p>A cobertura inclui somente as fontes abaixo. Fontes de escopo próprio não garantem todos os estados. Certidão negativa não interrompe a varredura.</p>
        @foreach($linhas as $linha)
            <div style="margin-top:12px;page-break-inside:avoid">
                <strong>{{ $linha['nome'] }}</strong> · {{ $linha['ufs'] ? implode(', ', $linha['ufs']) : 'Escopo próprio, independente de UF' }}
                <p>{{ $linha['resposta'] ?: str_replace('_', ' ', $linha['situacao']) }}</p>
                <p class="small muted">Registro no sistema: {{ $linha['em'] ? \App\Support\HoraBr::de($linha['em']) : 'data não informada' }}@if($linha['consultado_em']) · Data da origem: {{ \App\Support\HoraBr::de($linha['consultado_em']) }}@endif</p>
                <p class="small muted">{{ $linha['limite'] }}</p>
                @foreach($linha['ressalvas'] as $ressalva)<p class="small muted">{{ $ressalva }}</p>@endforeach
            </div>
        @endforeach
        @foreach(data_get($pedido->composicao, 'judicial.excluidas', []) as $fonte)
            <p style="margin-top:8px"><strong>Não contratada: {{ $fonte['nome'] }}</strong> · {{ $fonte['detalhe'] }}</p>
        @endforeach
    </div></div>
    <div class="secao"><h2 class="secao-header">Processos únicos</h2><div class="secao-body">
        @forelse($numeros as $cnj)
            @php($processo = $processos->get($cnj))
            <div style="margin-bottom:14px;page-break-inside:avoid">
                <strong>{{ \App\Models\Processo::formatarNumero($cnj) }}</strong>
                <p>{{ $processo?->classe ?: 'Classe não informada' }} · {{ $processo?->tribunal ?: 'Tribunal não informado' }}</p>
                @foreach($ocorrencias[$cnj] ?? [] as $origem)
                    <p class="small">{{ $origem['nome'] }} · instância: {{ $origem['instancia_informada'] ?? 'não informada' }} · participação: {{ $origem['participacao'] ?? 'não informada' }} · situação: {{ $origem['situacao'] ?? 'não informada' }}</p>
                @endforeach
                @if(data_get($pedido->composicao, 'judicial.classe') === 'aprofundado')
                    <p class="small">Órgão: {{ $processo?->orgao_julgador ?: 'não informado' }} · área: {{ $processo?->area ?: 'não informada' }}. Dados do acervo; nenhum acesso sigiloso ou nova leitura por número está incluído.</p>
                @endif
            </div>
        @empty<p>{{ data_get($pedido->composicao, 'judicial.classe') === 'certidoes' ? 'Esta modalidade não contrata descoberta processual. Processos eventualmente citados nas certidões permanecem nos documentos da origem.' : 'Nenhum processo identificado nos registros recebidos. Confira respostas parciais e fontes sem conclusão acima.' }}</p>@endforelse
    </div></div>
    <div class="secao" style="page-break-inside:avoid"><h2 class="secao-header">Documentos e limites</h2><div class="secao-body">
        <p>{{ count($anexos) }} documentos oficiais arquivados{{ $anexosDisponiveis ? ', anexados a seguir quando disponíveis.' : '; anexação indisponível neste ambiente. Consulte os lotes do pedido para obter os originais.' }}</p>
        <p>Consulta inicial de cada fonte, conforme os limites informados. Páginas adicionais e monitoramento são contratados separadamente. Processo criminal não equivale a condenação; valor da causa não equivale a dívida. Resposta vazia não prova ausência em outros acervos.</p>
    </div></div>
@endsection
