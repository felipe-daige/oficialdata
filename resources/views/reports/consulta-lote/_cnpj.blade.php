{{-- Uma página de CNPJ (ou CPF) no dossiê. Espera $d (item de getDetalhes) e $comFiscal (preset). --}}
@php
    $comFiscal = $comFiscal ?? true;
    $ehCpf = $d['is_cpf'] ?? false;
    $fiscal = $d['fiscal_resumo'] ?? null;
@endphp
{{-- O primeiro documento segue o alcance da pesquisa na mesma folha; os demais abrem folha própria. --}}
<div style="page-break-before: {{ ($primeiro ?? false) ? 'auto' : 'always' }};">
    <div class="documento-abertura">
        <div class="documento-numero">Documento {{ $loop->iteration }} de {{ $loop->count }} · {{ $ehCpf ? 'Pessoa física' : 'Pessoa jurídica' }}</div>
        @if(!$ehCpf)
            <x-empresa-pdf :nome="$d['razao_social']" :documento="$d['documento']"
                :campos="array_filter(['Situação cadastral' => $d['situacao_cadastral'] ?? null, 'Regime tributário' => $d['regime_tributario'] ?? null, 'UF' => $d['uf'] ?? null], fn ($valor) => !in_array($valor, [null, '', '—', '-', 'Não consultada', 'Não consultado', 'Não informado'], true))"
                :socios="$d['qsa'] ?? null" fonte-socios="Receita Federal" />
        @else
        <h2 class="documento-nome">{{ $d['razao_social'] ?: 'Documento consultado' }}</h2>
        <div class="documento-identidade">
            <span class="mono">{{ $ehCpf ? 'CPF' : 'CNPJ' }} <x-documento-pdf :valor="$d['documento']" /></span>
            @if(!empty($d['uf']) && $d['uf'] !== '—')
                <span class="documento-uf">· {{ $d['uf'] }}</span>
            @endif
        </div>
        @if(!$ehCpf)
            @php
                $situacao = trim((string) ($d['situacao_cadastral'] ?? ''));
                $regime = trim((string) ($d['regime_tributario'] ?? ''));
                $ausentes = ['', '—', '-', 'Não consultada', 'Não consultado', 'Não informado'];
            @endphp
            @if(!in_array($situacao, $ausentes, true) || !in_array($regime, $ausentes, true))
                <div class="documento-cadastro">
                    @if(!in_array($situacao, $ausentes, true))
                        <span class="documento-dado"><span class="documento-label">Situação cadastral</span> <strong>{{ $situacao }}</strong></span>
                    @endif
                    @if(!in_array($regime, $ausentes, true))
                        <span class="documento-dado"><span class="documento-label">Regime tributário</span> <strong>{{ $regime }}</strong></span>
                    @endif
                </div>
            @endif
        @endif        @endif
    </div>

    @if($d['status_consulta'] !== 'sucesso')
        <div class="secao"><div class="secao-body"><div class="msg">Consulta não concluída: {{ $d['error_message'] ?: 'sem detalhe disponível' }}.</div></div></div>
    @else
        @php
            $sinteseFontes = \App\Support\Reports\SinteseFontesPdf::de($d['blocos']);
        @endphp
        @include('reports.partials._sintese', [
            'tituloSintese' => 'Resultado deste documento',
            'fonteSintese' => 'Fontes discriminadas nos resultados abaixo',
            'dataSintese' => $d['consultado_em'] ?? null,
            'procedenciaSintese' => 'Respostas armazenadas neste lote; cada fonte mantém sua abrangência e ressalvas',
            'textoSintese' => $d['resumo'] ?? null,
            'apontamentosSintese' => $sinteseFontes['apontamentos'],
            'pendenciasSintese' => $sinteseFontes['pendencias'],
            'detalhesSintese' => 'resultados numerados por fonte a seguir',
        ])
        {{-- Os blocos preservam o resultado e as ressalvas classificados pelo presenter. --}}
        <div class="secao">
            <div class="secao-header">Resultados</div>
            <div class="secao-body">
                @forelse($d['blocos'] as $bloco)
                    @include('reports.consulta-lote._resultado', ['bloco' => $bloco, 'numero' => $loop->iteration, 'dataFonte' => $d['consultado_em'] ?? null])
                @empty
                    <div class="msg">Nenhum resultado por fonte disponível nesta consulta.</div>
                @endforelse
            </div>
        </div>

        @if(!empty($d['localizacoes_investigativas']))
            @include('reports.consulta-evidencia._imagens', ['localizacoes' => $d['localizacoes_investigativas'], 'capturas' => []])
        @endif

        {{-- Score de risco: RiskScoreService só pondera categorias fiscais (situação cadastral,
             CND Federal/Estadual, FGTS, CNDT) — em advogado/imobiliária ficaria "0 · INCONCLUSIVO"
             sempre, porque nenhuma delas faz parte do que a vertical compra. Mesmo motivo derruba
             pra um alvo CPF dentro do modelo contador: as 5 categorias são conceito de PJ, e o
             card só mostraria "Não avaliado" em tudo. --}}
        @if($comFiscal && !$ehCpf && !empty($d['score_detalhamento']))
            <div class="secao">
                <div class="secao-header">Score de risco
                    <span class="meta">{{ $d['score_total'] ?? '—' }} · {{ strtoupper($d['classificacao'] ?? '—') }}</span>
                </div>
                <div class="secao-body">
                    @include('reports.partials._score-detalhamento', ['detalhamento' => $d['score_detalhamento']])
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
