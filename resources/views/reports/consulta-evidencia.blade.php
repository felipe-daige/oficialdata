@extends('reports.layout')

@section('titulo', 'Comprovante de consulta')
@section('rodape_hash', $hashDoc)

@section('meta')
    <div>Emitido em: {{ $emitidoEm }}</div>
@endsection

@push('estilos')
    @include('reports.consulta-evidencia._estilos')
@endpush

@section('conteudo')
    @php
        $registros = collect($registros ?? []);
        $procedencia = collect($procedencia ?? []);
        $capturas = collect($capturas ?? []);
        $localizacoes = collect($localizacoes ?? []);
        $fichas = collect($fichas ?? []);
        // Preservar valores como zero; omitir apenas campos sem conteúdo.
        $colunasUsadas = collect($colunas ?? [])
            ->filter(fn ($rotulo, $campo) => $registros->contains(fn ($r) => trim((string) ($r[$campo] ?? '')) !== ''))
            ->all();
        // Fichas e listas também são retorno: nunca classificá-las como "nada consta".
        $temFicha = $fichas->contains(fn ($f) => collect($f['itens'] ?? [])->contains(fn ($i) => trim((string) ($i['valor'] ?? '')) !== '')
            || collect($f['listas'] ?? [])->contains(fn ($l) => ! empty($l['linhas'])));
        $vazio = $registros->isEmpty() && ! $temFicha;
        // A origem respondeu sem emitir (INDETERMINADO): não é "nada consta" nem achado.
        $semEmissao = (bool) ($semEmissao ?? false);
        $notaSemEmissao = trim((string) ($notaSemEmissao ?? ''));
    @endphp

    <div class="evidencia-abertura">
        <div class="evidencia-legenda">Fonte consultada</div>
        <div class="evidencia-titulo">{{ $fonteLabel }}</div>
        <div class="evidencia-alvo">{{ $alvoNome !== '' ? $alvoNome : 'Alvo consultado' }}</div>
        <div class="mono evidencia-documento">@if($documento !== '')<x-documento-pdf :valor="$documento" />@else Documento não informado @endif</div>
        <table class="evidencia-datas">
            <tr>
                <td><div class="evidencia-legenda">Data/hora da consulta</div>{{ ($consultadoEm ?? null) ?: 'Não informada no registro' }}</td>
                <td><div class="evidencia-legenda">Emissão do comprovante</div>{{ $emitidoEm }}</td>
            </tr>
        </table>
    </div>

    <div class="evidencia-resultado" style="border-left-color: {{ $semEmissao ? \App\Support\CertidaoBadge::HEX_INDETERMINADO : ($vazio ? \App\Support\Reports\ReportTheme::OK : '#0f766e') }};">
        <div class="evidencia-legenda">Resultado da consulta</div>
        <div class="evidencia-veredito">
            @if($semEmissao)
                Sem emissão
            @elseif($vazio)
                Nada consta
            @elseif($registros->isNotEmpty())
                {{ $registros->count() }} {{ $registros->count() === 1 ? 'registro' : 'registros' }}
            @else
                Dados obtidos
            @endif
        </div>
        <div class="muted">
            @if($semEmissao)
                A origem respondeu à consulta, mas não emitiu a certidão para o documento informado.
            @elseif($vazio)
                A fonte consultada não retornou registros para o documento informado.
            @elseif($registros->isNotEmpty())
                A fonte consultada retornou os registros relacionados abaixo para o documento informado.
            @else
                A fonte consultada respondeu com os dados reproduzidos abaixo.
            @endif
        </div>
    </div>
    @if($mensagemOrigem !== '')
        <div class="evidencia-mensagem"><div class="evidencia-legenda">Mensagem da origem</div>{{ $mensagemOrigem }}</div>
    @endif
    @if($semEmissao && $notaSemEmissao !== '')
        <div class="evidencia-mensagem"><div class="evidencia-legenda">O que fazer</div>{{ $notaSemEmissao }}</div>
    @endif
    @if(isset($codigo) && (string) $codigo !== '')
        <div class="evidencia-nota">Código de retorno da origem: <span class="mono">{{ $codigo }}</span></div>
    @endif

    @include('reports.consulta-evidencia._fichas')
    @include('reports.consulta-evidencia._registros')
    @include('reports.consulta-evidencia._imagens')

    <div class="card-slate" style="margin-top:6px;">
        <span class="muted" style="font-size:9pt;">
            Este comprovante é gerado pelo OficialData e atesta que a consulta acima foi realizada na
            data indicada, com o resultado reproduzido neste documento.
            <strong>Não é a certidão oficial do órgão</strong> — a fonte respondeu sem emitir documento
            próprio para este alvo. O código de verificação (Doc, no rodapé) identifica esta consulta
            de forma reproduzível.
            @if($capturas->isNotEmpty())
                As imagens reproduzem a tela da origem renderizada a partir dos bytes recebidos na
                consulta — não de uma visita posterior ao portal.
            @endif
        </span>
    </div>
@endsection
