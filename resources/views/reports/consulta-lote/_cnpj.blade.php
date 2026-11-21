{{-- Uma página de CNPJ (ou CPF) no dossiê. Espera $d (item de getDetalhes) e $comFiscal (preset). --}}
@php
    $comFiscal = $comFiscal ?? true;
    $ehCpf = $d['is_cpf'] ?? false;
    $fiscal = $d['fiscal_resumo'] ?? null;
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
        @if(!empty($d['score_detalhamento']))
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

        {{-- Panorama fiscal — só no modelo com bloco fiscal (contador): advogado/imobiliária
             nunca têm acervo EFD desse CNPJ, e a seção só serviria pra dizer "sem movimentação". --}}
        @if($comFiscal && !empty($fiscal))
            @include('reports.consulta-lote._movimentacao', ['fiscal' => $fiscal])

            @if(!empty($fiscal['credito_reforma']))
                @include('reports.consulta-lote._credito-reforma', ['cr' => $fiscal['credito_reforma'], 'base' => (float) ($fiscal['total_comprado'] ?? 0)])
            @endif

            @include('reports.consulta-lote._lista', [
                'titulo' => 'Top produtos',
                'cabecalho' => ['Descrição', 'Valor', 'Qtd'], 'aligns' => ['left', 'right', 'right'],
                'linhas' => collect($fiscal['top_produtos'] ?? [])->take(10)->map(fn ($p) => [
                    $p['descricao'] ?? $p['cod_item'] ?? '—',
                    'R$ '.number_format((float) ($p['valor'] ?? 0), 2, ',', '.'),
                    (string) (int) ($p['qtd'] ?? 0),
                ])->all(),
                'vazio' => 'Sem produtos no acervo.',
            ])

            @include('reports.consulta-lote._lista', [
                'titulo' => 'Top CFOPs',
                'cabecalho' => ['CFOP', 'Descrição', 'Valor', 'Qtd'], 'aligns' => ['left', 'left', 'right', 'right'],
                'linhas' => collect($fiscal['top_cfops'] ?? [])->take(10)->map(fn ($c) => [
                    (string) ($c['cfop'] ?? '—'),
                    $c['descricao'] ?? '',
                    'R$ '.number_format((float) ($c['valor'] ?? 0), 2, ',', '.'),
                    (string) (int) ($c['qtd'] ?? 0),
                ])->all(),
                'vazio' => 'Sem CFOPs no acervo.',
            ])

            @include('reports.consulta-lote._lista', [
                'titulo' => 'Top notas — entradas',
                'cabecalho' => ['Nota', 'CFOP', 'Data', 'Valor'], 'aligns' => ['left', 'left', 'left', 'right'],
                'linhas' => collect($fiscal['top_notas_entrada'] ?? [])->take(10)->map(fn ($n) => [
                    ($n['numero'] ?? '—').(!empty($n['serie']) ? '/'.$n['serie'] : ''),
                    (string) ($n['cfop'] ?? '—'),
                    $n['data'] ? \Carbon\Carbon::parse($n['data'])->format('d/m/Y') : '—',
                    'R$ '.number_format((float) ($n['valor'] ?? 0), 2, ',', '.'),
                ])->all(),
                'vazio' => 'Sem entradas.',
            ])

            @include('reports.consulta-lote._lista', [
                'titulo' => 'Top notas — saídas',
                'cabecalho' => ['Nota', 'CFOP', 'Data', 'Valor'], 'aligns' => ['left', 'left', 'left', 'right'],
                'linhas' => collect($fiscal['top_notas_saida'] ?? [])->take(10)->map(fn ($n) => [
                    ($n['numero'] ?? '—').(!empty($n['serie']) ? '/'.$n['serie'] : ''),
                    (string) ($n['cfop'] ?? '—'),
                    $n['data'] ? \Carbon\Carbon::parse($n['data'])->format('d/m/Y') : '—',
                    'R$ '.number_format((float) ($n['valor'] ?? 0), 2, ',', '.'),
                ])->all(),
                'vazio' => 'Sem saídas.',
            ])

            @include('reports.consulta-lote._lista', [
                'titulo' => $fiscal['relacionamentos_titulo'] ?? 'Por empresa',
                'cabecalho' => ['Empresa', 'Papel', 'Valor'], 'aligns' => ['left', 'left', 'right'],
                'linhas' => collect($fiscal['relacionamentos'] ?? [])->take(10)->map(fn ($r) => [
                    $r['nome'] ?? $r['empresa_nome'] ?? '—',
                    ucfirst((string) ($r['papel'] ?? '—')),
                    'R$ '.number_format((float) ($r['valor_entrada'] ?? 0) + (float) ($r['valor_saida'] ?? 0), 2, ',', '.'),
                ])->all(),
                'vazio' => 'Sem contrapartes.',
            ])
        @endif
    @endif
</div>
