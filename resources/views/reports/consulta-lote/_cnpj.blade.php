{{-- Uma página de CNPJ (ou CPF) no dossiê. Espera $d (item de getDetalhes) e $comFiscal (preset). --}}
@php
    $comFiscal = $comFiscal ?? true;
    $ehCpf = $d['is_cpf'] ?? false;
@endphp
{{-- O primeiro documento segue o alcance da pesquisa na mesma folha; os demais abrem folha própria. --}}
<div style="page-break-before: {{ ($primeiro ?? false) ? 'auto' : 'always' }};">
    @php
        $quadro = $d['quadro'] ?? ['total' => 0, 'apontamentos' => [], 'pendentes' => [], 'grupos' => [], 'leituras' => [], 'notas' => [], 'detalhados' => []];
        $ausentes = [null, '', '—', '-', 'Não consultada', 'Não consultado', 'Não informado'];
        $camposIdent = array_filter([
            'Situação cadastral' => $ehCpf ? null : ($d['situacao_cadastral'] ?? null),
            'Regime tributário' => $ehCpf ? null : ($d['regime_tributario'] ?? null),
        ], fn ($valor) => !in_array($valor, $ausentes, true));
        $protocolo = \App\Support\PdfReport::hashDocumento('lote', $lote->id, optional($lote->updated_at)->timestamp);
        $ufIdent = !in_array($d['uf'] ?? null, $ausentes, true) ? $d['uf'] : null;
        // Busca por telefone, placa, e-mail ou nome: o assunto é o termo, não quem pediu.
        $busca = $d['busca'] ?? null;
    @endphp
    {{-- Cabeçalho do documento: quem foi consultado à esquerda, o registro da consulta à direita. --}}
    <div class="documento-abertura">
        <table class="doc-ident">
            <tr>
                <td class="doc-ident-quem">
                    @if($busca)
                        <div class="doc-ident-tipo">BUSCA POR {{ $busca['tipo'] }}@if($loop->count > 1) · DOCUMENTO {{ $loop->iteration }} DE {{ $loop->count }}@endif</div>
                        <h2 class="doc-ident-nome">{{ $busca['termo'] }}</h2>
                        <div class="doc-ident-solicitante">Solicitado por {{ $emitente ?? 'OficialData' }}</div>
                    @else
                    <div class="doc-ident-tipo">{{ $ehCpf ? 'PESSOA FÍSICA' : 'PESSOA JURÍDICA' }}@if($loop->count > 1) · DOCUMENTO {{ $loop->iteration }} DE {{ $loop->count }}@endif</div>
                    <h2 class="doc-ident-nome">{{ mb_strtoupper((string) ($d['razao_social'] ?: 'Documento consultado')) }}</h2>
                    <div class="doc-ident-doc">{{ $ehCpf ? 'CPF' : 'CNPJ' }} <x-documento-pdf :valor="$d['documento']" />@if($ufIdent) · {{ $ufIdent }}@endif</div>
                    @endif
                </td>
                <td class="doc-ident-registro">
                    <table class="doc-ident-kv">
                        <tr><td class="k">Protocolo</td><td class="v">{{ $protocolo }}</td></tr>
                        <tr><td class="k">Consulta</td><td class="v">{{ $d['consultado_em'] ?: 'sem registro' }}</td></tr>
                        <tr><td class="k">Emissão</td><td class="v">{{ $gerado_em }}</td></tr>
                    </table>
                </td>
            </tr>
        </table>
        @if($camposIdent && !$busca)
            <div class="doc-ident-campos">
                @foreach($camposIdent as $rotuloIdent => $valorIdent)
                    <span class="doc-ident-campo">@if(!$loop->first)&nbsp;·&nbsp; @endif<span class="k">{{ $rotuloIdent }}</span> <strong>{{ $valorIdent }}</strong></span>
                @endforeach
            </div>
        @endif
    </div>

    @if($d['status_consulta'] !== 'sucesso')
        <div class="secao"><div class="secao-body"><div class="msg">Consulta não concluída: {{ $d['error_message'] ?: 'sem detalhe disponível' }}.</div></div></div>
    @elseif($busca)
        {{-- Busca reversa: o resultado É o relatório. Sem contagem de fontes nem quadro. --}}
        <div class="secao secao-busca">
            <div class="secao-header">Resultado da busca</div>
            <div class="secao-body">
                <div class="busca-achado" style="border-left-color: {{ $busca['achado'] ? '#047857' : '#6b7280' }};">
                    <div class="busca-achado-k">{{ $busca['achado'] ? 'ENCONTRADO' : 'SEM REGISTRO' }}</div>
                    <div class="busca-achado-v">{{ $busca['achado'] ?: 'Nenhum registro vinculado ao termo pesquisado' }}</div>
                </div>
                @foreach($d['blocos'] as $bloco)
                    @include('reports.consulta-lote._resultado', ['bloco' => $bloco, 'numero' => $loop->iteration, 'dataFonte' => $d['consultado_em'] ?? null, 'semIndice' => count($d['blocos']) === 1])
                @endforeach
            </div>
        </div>
    @else
        @include('reports.consulta-lote._quadro', ['quadro' => $quadro])

        {{-- O cartão de dados cadastrais já lista o quadro societário; aqui só quando ele não veio. --}}
        @if(!$ehCpf && !empty($d['qsa']) && !collect($quadro['detalhados'])->contains('chave', 'cadastro'))
            <x-quadro-societario-pdf :socios="$d['qsa']" fonte="Receita Federal" />
        @endif

        {{-- 4. Só as fontes que têm conteúdo além do veredito ganham detalhamento. --}}
        @if($quadro['detalhados'])
            <div class="secao">
                <div class="secao-header">Detalhamento por fonte</div>
                <div class="secao-body">
                    @foreach($quadro['detalhados'] as $bloco)
                        @include('reports.consulta-lote._resultado', ['bloco' => $bloco, 'numero' => $loop->iteration, 'dataFonte' => $d['consultado_em'] ?? null])
                    @endforeach
                </div>
            </div>
        @endif

        @if(!empty($d['localizacoes_investigativas']))
            @include('reports.consulta-evidencia._imagens', ['localizacoes' => $d['localizacoes_investigativas'], 'capturas' => []])
        @endif

        {{-- Score de Risco por eixos (13/11/2026): lê o catálogo inteiro, CNPJ e CPF, nas três
             verticais — por isso não depende mais do preset fiscal. --}}
        @if(!empty($d['score_detalhamento']) && ! ($marcaPdf ?? null)?->ficha)
            @php($rotuloScoreLote = app(\App\Services\RiskScoreService::class)->getLabelClassificacao($d['classificacao'] ?? 'nao_avaliado'))
            <div class="secao">
                <div class="secao-header">Score de risco
                    <span class="meta">{{ ($d['classificacao'] ?? '') !== 'inconclusivo' && $d['score_total'] !== null ? $d['score_total'].' · ' : '' }}{{ mb_strtoupper($rotuloScoreLote) }}</span>
                </div>
                <div class="secao-body">
                    @if(!empty($d['score_cobertura']['falta']))
                        <div class="muted" style="font-size:10pt;margin-bottom:4px;">{{ $d['score_cobertura']['falta'] }}</div>
                    @endif
                    @include('reports.partials._score-detalhamento', ['detalhamento' => $d['score_detalhamento'], 'aFavor' => $d['score_a_favor'] ?? []])
                </div>
            </div>
        @endif

        {{-- Parecer: resumoTextual() já lê os blocos com badge de QUALQUER fonte consultada
             (fiscal, judicial, imobiliária) — vale pras três verticais. --}}

        
    @endif
</div>
