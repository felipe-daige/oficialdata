@extends('reports.layout')

@section('titulo', 'Comprovante de consulta')
@section('rodape_hash', $hashDoc)
@section('fecho_proprio', '1')

@section('meta')
    <div>{{ \Illuminate\Support\Str::limit((string) ($tituloFonte = filled($chaveFonte ?? null) ? \App\Support\NomeFonte::de($chaveFonte) : $fonteLabel), 46) }}</div>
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

    @php
        // Nome de catálogo da fonte; o rótulo recebido é nome de ARQUIVO ("Confirmacao Veicular 631…").
        $tituloFonte = filled($chaveFonte ?? null) ? \App\Support\NomeFonte::de($chaveFonte) : $fonteLabel;
        // Busca por telefone, placa, e-mail ou nome: o assunto é o termo, e o alvo é quem pediu.
        $busca = $busca ?? null;
        $ehCpfAlvo = \App\Support\Documento::ehCpf($documento);
        $corVeredito = $semEmissao ? \App\Support\CertidaoBadge::HEX_INDETERMINADO : ($vazio ? '#6b7280' : '#047857');
        if ($semEmissao) {
            $veredito = 'Sem emissão';
            $explica = 'A origem respondeu à consulta, mas não emitiu a certidão para o documento informado.';
        } elseif ($vazio) {
            $veredito = 'Nada consta';
            $explica = 'A fonte consultada não retornou registros para o que foi pesquisado.';
        } elseif ($registros->isNotEmpty()) {
            $veredito = $registros->count().' '.($registros->count() === 1 ? 'registro' : 'registros');
            $explica = 'A fonte consultada retornou os registros relacionados abaixo.';
        } else {
            $veredito = 'Dados obtidos';
            $explica = 'A fonte consultada respondeu com os dados reproduzidos abaixo.';
        }
        if ($busca && !$vazio && !$semEmissao && filled($busca['achado'] ?? null)) {
            $veredito = $busca['achado'];
            $explica = 'Registro que a fonte vincula ao termo pesquisado. Dados obtidos reproduzidos abaixo.';
        }
    @endphp

    <div class="evidencia-abertura">
        <table class="evidencia-ident">
            <tr>
                <td class="evidencia-ident-quem">
                    <div class="evidencia-tipo">COMPROVANTE DE CONSULTA</div>
                    <div class="evidencia-titulo">{{ $tituloFonte }}</div>
                    @if($busca)
                        <div class="evidencia-alvo">{{ $busca['tipo'] }} {{ $busca['termo'] }}</div>
                        <div class="evidencia-documento">Solicitado por {{ $alvoNome !== '' ? mb_strtoupper($alvoNome) : 'titular da conta' }}@if($documento !== '') · {{ $ehCpfAlvo ? 'CPF' : 'CNPJ' }} <x-documento-pdf :valor="$documento" />@endif</div>
                    @else
                        <div class="evidencia-alvo">{{ $alvoNome !== '' ? mb_strtoupper($alvoNome) : 'Alvo consultado' }}</div>
                        <div class="evidencia-documento">@if($documento !== ''){{ $ehCpfAlvo ? 'CPF' : 'CNPJ' }} <x-documento-pdf :valor="$documento" />@else Documento não informado @endif</div>
                    @endif
                </td>
                <td class="evidencia-ident-registro">
                    <table class="evidencia-kv">
                        <tr><td class="k">Código</td><td class="v">{{ $hashDoc }}</td></tr>
                        <tr><td class="k">Consulta</td><td class="v">{{ ($consultadoEm ?? null) ?: 'Não informada no registro' }}</td></tr>
                        <tr><td class="k">Emissão</td><td class="v">{{ $emitidoEm }}</td></tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    <div class="evidencia-resultado" style="border-left-color: {{ $corVeredito }};">
        <div class="evidencia-legenda">Resultado da consulta</div>
        <div class="evidencia-veredito">{{ $veredito }}</div>
        <div class="evidencia-explica">{{ $explica }}</div>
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

    {{-- Ressalva e QR num bloco só: separados, o QR caía sozinho na última folha. --}}
    <div style="page-break-inside:avoid;">
    <div class="evidencia-ressalva">
        <strong>Não é a certidão oficial do órgão.</strong> Este comprovante é gerado pelo OficialData e
        atesta que a consulta acima foi realizada na data indicada, com o resultado reproduzido neste
        documento; a fonte respondeu sem emitir documento próprio. O código acima identifica esta
        consulta de forma reproduzível.
        @if($capturas->isNotEmpty())
            As imagens reproduzem a tela da origem renderizada a partir dos bytes recebidos na
            consulta — não de uma visita posterior ao portal.
        @endif
    </div>
        @include('reports.partials._fecho', ['conferenciaUrl' => \App\Support\Documento\Conferencia::url('doc', $hashDoc)])
    </div>
@endsection
