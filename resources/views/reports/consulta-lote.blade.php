@extends('reports.layout')

{{-- Consulta de pessoa vendida pela Ficha do Imóvel (13/12/2026): a marca dela, o número do pedido dela e sem a capa da OficialData. --}}
@section('titulo', ($marcaPdf ?? null)?->ficha ? 'Consulta da pessoa · Pedido #'.($marcaPdf->pedido ?? $lote->id) : 'Relatório de consulta · #'.$lote->id)
@section('rodape_hash', \App\Support\PdfReport::hashDocumento('lote', $lote->id, optional($lote->updated_at)->timestamp))
@section('rodape_doc_tipo', ($marcaPdf ?? null)?->ficha ? 'rel' : 'lote')

{{-- Capa de parecer (2026-10-07), a mesma do R1. Substituiu a capa textual e o cabeçalho
     próprio (`_cabecalho`, lockup antigo em mono): o miolo usa o cabeçalho padrão do layout. --}}
@unless(($marcaPdf ?? null)?->ficha)
@section('capa')
    @php
        $alvosCapa = collect($resultados ?? []);
        $unico = $alvosCapa->count() === 1 ? $alvosCapa->first() : null;
        $fontesCapa = collect($capa['escopo'] ?? [])->flatten()->unique();
        $buscaCapa = collect($detalhes ?? [])->count() === 1 ? (collect($detalhes)->first()['busca'] ?? null) : null;
        $rotuloBuscaCapa = $buscaCapa ? (collect(collect($detalhes)->first()['quadro']['grupos'] ?? [])->flatMap(fn ($g) => $g['linhas'])->pluck('rotulo')->unique()->implode(' · ') ?: 'Concluída') : null;
        $apontCapa = collect($detalhes ?? [])->sum(fn ($d) => count($d['quadro']['apontamentos'] ?? []));
        $pendCapa = collect($detalhes ?? [])->sum(fn ($d) => count($d['quadro']['pendentes'] ?? []));
        // Ficha da capa: o que identifica o documento primeiro, quem e o quê depois. Valores inteiros
        // (a coluna tem 118 mm), sem reticências.
        $metaCapa = array_filter([
            'Protocolo' => \App\Support\PdfReport::hashDocumento('lote', $lote->id, optional($lote->updated_at)->timestamp),
            'Data da consulta' => $capa['periodo_consulta'] ?? 'Sem data de consulta registrada',
            'Emissão' => $gerado_em,
            'Responsável pela emissão' => \Illuminate\Support\Str::limit((string) ($emitente ?? \App\Support\Marca::nome()), 70),
            'Cliente vinculado' => !empty($capa['cliente']) ? \Illuminate\Support\Str::limit((string) $capa['cliente'], 70) : null,
            'Contratação' => $compra_label ? \Illuminate\Support\Str::limit((string) preg_replace('/^À la carte(?: —|:) /u', '', (string) $compra_label), 70) : null,
        ], fn ($v) => filled($v));
    @endphp
    @include('reports.partials._capa-parecer', [
        'eyebrow' => $buscaCapa ? 'RELATÓRIO DE CONSULTA · BUSCA POR '.$buscaCapa['tipo'] : 'RELATÓRIO DE CONSULTA · '.($unico ? (($unico['is_cpf'] ?? false) ? 'PESSOA FÍSICA' : 'PESSOA JURÍDICA') : $alvosCapa->count().' DOCUMENTOS'),
        'nome' => $buscaCapa ? $buscaCapa['termo'] : ($unico ? mb_strtoupper((string) ($unico['razao_social'] ?: 'Documento consultado')) : 'Pesquisa em '.$alvosCapa->count().' documentos'),
        'documento' => $buscaCapa ? null : ($unico ? ((($unico['is_cpf'] ?? false) ? 'CPF ' : 'CNPJ ').(\App\Support\Documento::formatar((string) $unico['documento']) ?? $unico['documento'])) : null),
        'selo' => $buscaCapa ? [
            'rotulo' => 'RESULTADO DA BUSCA',
            'valor' => \Illuminate\Support\Str::limit($rotuloBuscaCapa, 26),
            'resumo' => \Illuminate\Support\Str::limit((string) ($buscaCapa['achado'] ?? 'Nenhum registro vinculado ao termo pesquisado'), 60),
        ] : ($fontesCapa->isEmpty() ? null : [
            'rotulo' => 'RESULTADO DA PESQUISA',
            'valor' => $fontesCapa->count().' '.($fontesCapa->count() === 1 ? 'fonte' : 'fontes'),
            'resumo' => $apontCapa.' com apontamento · '.$pendCapa.' não '.($pendCapa === 1 ? 'confirmada' : 'confirmadas'),
        ]),
        'meta' => $metaCapa,
        'conferenciaUrl' => \App\Support\Documento\Conferencia::url('lote', \App\Support\PdfReport::hashDocumento('lote', $lote->id, optional($lote->updated_at)->timestamp), ficha: (bool) ($marcaPdf ?? null)?->ficha),
    ])
@endsection
@endunless

@section('meta')
    @php $unicoMeta = collect($resultados ?? [])->count() === 1 ? collect($resultados)->first() : null; @endphp
    @php $buscaMeta = collect($detalhes ?? [])->count() === 1 ? (collect($detalhes)->first()['busca'] ?? null) : null; @endphp
    @if($buscaMeta)
        <div>BUSCA POR {{ $buscaMeta['tipo'] }}</div>
        <div>{{ \Illuminate\Support\Str::limit($buscaMeta['termo'], 42) }}</div>
    @elseif($unicoMeta)
        <div>{{ \Illuminate\Support\Str::limit(mb_strtoupper((string) ($unicoMeta['razao_social'] ?: 'Documento consultado')), 42) }}</div>
        <div>{{ ($unicoMeta['is_cpf'] ?? false) ? 'CPF' : 'CNPJ' }} {{ \App\Support\Documento::formatar((string) $unicoMeta['documento']) ?? $unicoMeta['documento'] }}</div>
    @else
        <div>{{ collect($resultados ?? [])->count() }} documentos · Lote #{{ $lote->id }}</div>
    @endif
@endsection

@push('estilos')
    @include('reports.consulta-lote._estilos')
@endpush

@section('conteudo')
    {{-- Lote com vários documentos abre com uma linha por documento; com um só, o próprio
         cabeçalho do documento já é a abertura. --}}
    @if(!empty($detalhes) && $detalhes->count() > 1)
        <div class="secao">
            <div class="secao-header">Resumo do lote <span class="meta">{{ $detalhes->count() }} documentos</span></div>
            <table class="quadro-fontes">
                <thead>
                    <tr>
                        <th>Titular</th>
                        <th style="width:14%; text-align:right;">Fontes</th>
                        <th style="width:17%; text-align:right;">Apontamentos</th>
                        <th style="width:19%; text-align:right;">Não confirmadas</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($detalhes as $d)
                    @php
                        $nApont = count($d['quadro']['apontamentos'] ?? []);
                        $nPend = count($d['quadro']['pendentes'] ?? []);
                        $falhou = ($d['status_consulta'] ?? null) !== 'sucesso';
                    @endphp
                    <tr>
                        <td style="border-left:3pt solid {{ $falhou ? '#92400e' : ($nApont ? '#dc2626' : ($nPend ? '#b45309' : '#047857')) }};">
                            <span class="semi">{{ mb_strtoupper((string) ($d['razao_social'] ?: 'Documento consultado')) }}</span>
                            <div class="quadro-complemento">{{ ($d['is_cpf'] ?? false) ? 'CPF' : 'CNPJ' }} <x-documento-pdf :valor="$d['documento']" /></div>
                        </td>
                        @if($falhou)
                            <td colspan="3" style="text-align:right;">Consulta não concluída</td>
                        @else
                            <td style="text-align:right;">{{ $d['quadro']['total'] ?? 0 }}</td>
                            <td style="text-align:right;"><span class="semi" @if($nApont) style="color:#b91c1c;" @endif>{{ $nApont }}</span></td>
                            <td style="text-align:right;"><span class="semi" @if($nPend) style="color:#b45309;" @endif>{{ $nPend }}</span></td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if(!empty($detalhes) && $detalhes->count())
        @foreach($detalhes as $d)
            @include('reports.consulta-lote._cnpj', ['d' => $d, 'comFiscal' => $preset->comFiscal, 'primeiro' => $loop->first && $detalhes->count() === 1])
        @endforeach
    @else
        <div class="msg">Nenhum resultado disponível para este lote.</div>
    @endif
    <p class="small muted" style="margin-top:0;">Documento de uso restrito. Responsável pela emissão: {{ $emitente ?? 'OficialData' }}.</p>
    @include('reports.consulta-lote._comprovantes')
@endsection
