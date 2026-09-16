{{-- Uma página de CNPJ (ou CPF) no dossiê. Espera $d (item de getDetalhes) e $comFiscal (preset). --}}
@php
    $comFiscal = $comFiscal ?? true;
    $ehCpf = $d['is_cpf'] ?? false;
    $fiscal = $d['fiscal_resumo'] ?? null;
    $situacao = trim((string) ($d['situacao_cadastral'] ?? ''));
    $situacao = $situacao !== '' && $situacao !== '—' ? $situacao : 'Não consultada';
    $regime = trim((string) ($d['regime_tributario'] ?? ''));
    $regime = $regime !== '' && $regime !== '—' ? $regime : 'Não consultado';
@endphp
<div @if(!$loop->first) style="page-break-before: always;" @endif>
    {{-- Identificação --}}
    <div class="secao">
        <div class="secao-header">Identificação</div>
        <div class="secao-body">
            <table class="lote-kv">
                <tr><td class="k">{{ $ehCpf ? 'CPF' : 'CNPJ' }}</td><td class="v">{{ $d['documento'] ?: '—' }}</td><td class="k">UF</td><td class="v">{{ $d['uf'] ?: '—' }}</td></tr>
                <tr><td class="k">{{ $ehCpf ? 'Nome' : 'Razão social' }}</td><td class="v" colspan="3">{{ $d['razao_social'] ?: '—' }}</td></tr>
                {{-- Regime tributário é conceito PJ-only (Simples/Presumido/Real) — não existe pra
                     pessoa física, então o CPF não ganha a coluna "Não consultado" ao lado, que
                     sugeriria uma pendência inexistente (App\Support\Documento). --}}
                @if($ehCpf)
                    <tr>
                        <td class="k">Situação cadastral</td>
                        <td class="v" colspan="3"><span class="badge" style="background-color: {{ \App\Support\Reports\ReportTheme::statusHex($situacao) }}">{{ $situacao }}</span></td>
                    </tr>
                @else
                    <tr>
                        <td class="k">Situação cadastral</td>
                        <td class="v"><span class="badge" style="background-color: {{ \App\Support\Reports\ReportTheme::statusHex($situacao) }}">{{ $situacao }}</span></td>
                        <td class="k">Regime tributário</td>
                        <td class="v"><span class="badge" style="background-color: {{ \App\Support\Reports\ReportTheme::regimeHex($regime) }}">{{ $regime }}</span></td>
                    </tr>
                @endif
            </table>
        </div>
    </div>

    @if($d['status_consulta'] !== 'sucesso')
        <div class="secao"><div class="secao-body"><div class="msg">Consulta não concluída: {{ $d['error_message'] ?: 'sem detalhe disponível' }}.</div></div></div>
    @else
        {{-- Certidões & comprovantes (empilhadas full-width). `$d['blocos']` já vem do presenter
             (ResultadoDetalhePresenter::blocos, via $esperadasCert do plano/fontes_selecionadas)
             com card "Não consultada"/"Falhou" só para o que o LOTE efetivamente pediu — nunca
             hardcoded a 6 chaves fiscais, senão advocacia/imobiliária (e até contador em plano
             menor) ganhavam certidão fantasma que nunca fez parte da compra. --}}
        <div class="secao">
            <div class="secao-header">Certidões &amp; comprovantes</div>
            <div class="secao-body">
                @foreach($d['blocos'] as $bloco)
                    <div class="cert" style="border-left-color: {{ $bloco['badge']['hex'] ?? '#9ca3af' }}">
                        <table style="width:100%; border-collapse:collapse;">
                            <tr>
                                <td class="card-title" style="border:none; padding:0;">{{ $bloco['titulo'] }}</td>
                                <td style="border:none; padding:0; text-align:right;">
                                    @if(!empty($bloco['badge']))
                                        <span class="badge" style="background-color: {{ $bloco['badge']['hex'] }}">{{ $bloco['badge']['label'] }}</span>
                                    @endif
                                </td>
                            </tr>
                        </table>
                        {{-- Como ler esta certidão: o ALCANCE do documento, antes dos itens — a mesma
                             fonte (App\Support\RessalvaDeLeitura) da tela e dos e-mails. O PDF é o que
                             se anexa ao parecer: "Negativa" sem isto vira "não tem processo". --}}
                        @if(!empty($bloco['ressalvas_leitura']))
                            <div class="msg" style="font-style: normal; color: #78350f; background-color: #fffbeb; border-left-color: #f59e0b;">
                                <strong>Como ler esta certidão:</strong>
                                @foreach($bloco['ressalvas_leitura'] as $ressalva)
                                    {{-- Só o texto: no papel não há atalho para clicar. --}}
                                    <div>• {{ is_array($ressalva) ? $ressalva['texto'] : $ressalva }}</div>
                                @endforeach
                            </div>
                        @endif

                        @if(!empty($bloco['itens']))
                            <table class="kv" style="width:100%;">
                                @foreach($bloco['itens'] as $item)
                                    <tr>
                                        <td class="k" style="width:28%;">{{ $item['label'] }}</td>
                                        <td class="v">{{ $item['valor'] }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        @endif

                        @foreach(($bloco['listas'] ?? []) as $lista)
                            <div class="list-title">{{ $lista['titulo'] }}</div>
                            @foreach($lista['linhas'] as $linha)
                                <div class="list-item">• {{ $linha }}</div>
                            @endforeach
                        @endforeach

                        @if(!empty($bloco['mensagem']))
                            <div class="msg">{{ $bloco['mensagem'] }}</div>
                        @endif

                        @if(!empty($bloco['nota']))
                            <div class="msg" style="font-style: normal; color: #1e40af; border-left-color: #bfdbfe;">{{ $bloco['nota'] }}</div>
                        @endif

                        @if(!empty($bloco['comprovante_url']))
                            <div class="comprovante">
                                <a href="{{ $bloco['comprovante_url'] }}">Baixar certidão / comprovante (PDF) ↗</a>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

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
        @if(!empty($d['resumo']))
            <div class="secao"><div class="secao-header">Parecer</div><div class="secao-body"><div class="list-item">{{ $d['resumo'] }}</div></div></div>
        @endif

        {{-- Panorama fiscal — só no modelo com bloco fiscal (contador): advogado/imobiliária
             nunca têm acervo EFD desse CNPJ, e a seção só serviria pra dizer "sem movimentação". --}}
        @if($comFiscal)
        @if(empty($fiscal))
            <div class="secao"><div class="secao-body"><div class="msg">Sem movimentação no acervo fiscal (EFD) deste {{ $ehCpf ? 'CPF' : 'CNPJ' }}.</div></div></div>
        @else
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
    @endif
</div>
