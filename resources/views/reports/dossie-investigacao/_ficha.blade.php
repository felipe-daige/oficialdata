{{-- SPIKE — Caderno B: uma ficha por CPF/CNPJ. Ordem fixa (o leitor aprende o mapa uma vez). --}}
@php
    $completa = ($ficha['peso'] ?? 'completa') === 'completa';
    $identidade = $ficha['identidade']['itens'] ?? null;      // PF
    $cadastral = $ficha['ficha_cadastral']['itens'] ?? null;  // PJ
    $itensIdentidade = $identidade ?: ($cadastral ?: []);
    $bens = collect($ficha['bens'] ?? []);
    $processos = collect($ficha['processos'] ?? []);
    $movimentacoes = collect($ficha['movimentacoes'] ?? [])->groupBy('processo_id');
    $certidoes = collect($ficha['certidoes'] ?? []);
    $consultas = collect($ficha['consultas'] ?? []);
    $correlacoes = collect($ficha['correlacoes'] ?? []);
    $relacoes = collect($ficha['relacoes'] ?? []);
@endphp

<div class="secao" style="{{ $completa && !($primeiro ?? false) ? 'page-break-before:always;' : '' }}">
    <div class="secao-header">
        B{{ $numero }} · {{ $ficha['rotulo'] }}
        <span class="meta">{{ $ficha['documento_formatado'] ?? $ficha['documento'] }}</span>
    </div>
    <div class="secao-body">
        @include('reports.partials._sintese', [
            'tituloSintese' => 'Achados desta ficha',
            'fonteSintese' => 'Acervo de consultas da conta, com origens discriminadas nos registros',
            'dataSintese' => null,
            'indicadoresSintese' => [
                ['label' => 'Bens localizados', 'valor' => $bens->count()],
                ['label' => 'Processos', 'valor' => $processos->count()],
                ['label' => 'Certidões', 'valor' => $certidoes->count()],
            ],
            'textoSintese' => 'Cada registro abaixo conserva fonte, data e confiança; bem localizado não comprova titularidade.',
            'detalhesSintese' => 'bens, processos, certidões e proveniência desta ficha',
        ])

        {{-- 1 · Identidade --}}
        @if(count($itensIdentidade))
            <div class="small muted" style="text-transform:uppercase;letter-spacing:.08em;margin-bottom:3px;">1 · Identidade</div>
            <table class="ident">
                @foreach(collect($itensIdentidade)->chunk(2) as $par)
                    <tr>
                        @foreach($par as $item)
                            <td>
                                <div class="ident-k">{{ $item['label'] }}</div>
                                <div class="ident-v">{{ $item['valor'] }}</div>
                            </td>
                        @endforeach
                        @if(count($par) === 1)<td></td>@endif
                    </tr>
                @endforeach
            </table>
            <div class="small muted" style="margin-top:2px;">
                Origem: {{ $ficha['identidade']['origem'] ?? $ficha['ficha_cadastral']['origem'] ?? '—' }}
            </div>
        @endif

        {{-- 2 · Localização --}}
        @if(!empty($ficha['imagens']['satelite']) || !empty($ficha['imagens']['fachada']))
            <div class="small muted" style="text-transform:uppercase;letter-spacing:.08em;margin:10px 0 3px;">2 · Localização</div>
            <table style="width:100%;border-collapse:collapse;">
                <tr>
                    @if(!empty($ficha['imagens']['satelite']))
                        <td style="width:50%;padding-right:4px;vertical-align:top;">
                            <img src="{{ $ficha['imagens']['satelite'] }}" style="width:100%;">
                            <div class="small muted">Satélite · imagem do lote</div>
                        </td>
                    @endif
                    @if(!empty($ficha['imagens']['fachada']))
                        <td style="width:50%;vertical-align:top;">
                            <img src="{{ $ficha['imagens']['fachada'] }}" style="width:100%;">
                            {{-- 🔴 §18.3: a foto NUNCA aparece sem a data da captura. --}}
                            <div class="small muted">Fachada · captura de {{ $ficha['imagens']['capturada_em'] ?? 'data não informada' }}</div>
                        </td>
                    @endif
                </tr>
            </table>
        @endif

        {{-- 3 · Rede — a figura DESTE ramo, que é o que a página consegue mostrar legível.
             A do caso inteiro vira mapa-índice sem texto assim que o quadro cresce. --}}
        @if(!empty($ficha['ramo']))
            @php
                $ramo = $ficha['ramo'];
                $escalaRamo = min(531 / max(1, $ramo['largura']), 300 / max(1, $ramo['altura']));
            @endphp
            <div class="small muted" style="text-transform:uppercase;letter-spacing:.08em;margin:10px 0 3px;">
                3 · A rede deste documento
                <span style="text-transform:none;letter-spacing:0;">— {{ $ramo['nos'] }} nós · {{ $ramo['arestas'] }} vínculos</span>
            </div>
            <div class="center">
                <img src="{{ $ramo['data_uri'] }}"
                     width="{{ (int) round($ramo['largura'] * $escalaRamo) }}"
                     height="{{ (int) round($ramo['altura'] * $escalaRamo) }}">
                @if(!empty($ramo['rearranjado']))
                    <div class="small muted" style="margin-top:3px;text-align:left;">
                        ⚠️ <strong>Arranjo recalculado.</strong> No quadro do caso estes nós estão longe
                        uns dos outros, e o recorte real sairia ilegível nesta página. As ligações e a
                        confiança são as mesmas; só a disposição não é a que o usuário salvou.
                    </div>
                @endif
            </div>
        @endif

        @if($relacoes->isNotEmpty())
            <div class="small muted" style="text-transform:uppercase;letter-spacing:.08em;margin:10px 0 3px;">{{ empty($ficha['ramo']) ? '3' : '3.1' }} · Rede no acervo</div>
            <table class="table">
                <thead><tr><th style="width:70px;">Vínculo</th><th>Nome</th></tr></thead>
                <tbody>
                    @foreach($relacoes as $r)
                        <tr><td>{{ $r['tipo'] ?? '—' }}</td><td>{{ $r['nome'] ?? '—' }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        {{-- 4 · Bens --}}
        @if($bens->isNotEmpty())
            <div class="small muted" style="text-transform:uppercase;letter-spacing:.08em;margin:10px 0 3px;">4 · Bens localizados<span style="float:right;">{{ $bens->count() }}</span></div>
            @foreach($bens as $bem)
                @if(($bem['tipo_chave'] ?? '') === \App\Support\Bem::TIPO_EMPRESA)
                    <x-empresa-pdf :nome="$bem['descricao'] ?? null" :documento="$bem['identificador'] ?? null"
                        :campos="['Vínculo do consultado' => $bem['vinculo'] ?? null, 'Confiança' => $bem['confianca'] ?? null, 'Localidade' => $bem['onde'] ?? null] + collect($bem['fatos'] ?? [])->pluck('valor', 'label')->all()"
                        :socios="$bem['socios'] ?? null" :fonte="$bem['fonte_rotulo'] ?? $bem['fonte'] ?? null"
                        :fonte-socios="$bem['fonte_rotulo'] ?? $bem['fonte'] ?? null" :consultado-em="$bem['consultado_em'] ?? null" />
                @else
                <div class="card-slate" style="margin-bottom:5px;page-break-inside:avoid;">
                    <table style="width:100%;border-collapse:collapse;">
                        <tr>
                            <td style="vertical-align:top;">
                                <strong style="font-size:9pt;">{{ $bem['descricao'] ?? '—' }}</strong>
                                <div class="small muted mono">{{ $bem['identificador'] ?? '' }} · {{ $bem['onde'] ?? '' }}</div>
                            </td>
                            <td style="width:120px;text-align:right;vertical-align:top;">
                                @include('reports.partials._badge', [
                                    'label' => $bem['confianca'] ?? '—',
                                    'hex' => ($bem['confianca'] ?? '') === 'Indício' ? '#b45309' : '#047857',
                                ])
                                <div class="small muted" style="margin-top:2px;">{{ $bem['tipo'] ?? '' }}</div>
                            </td>
                        </tr>
                    </table>
                    @if(!empty($bem['fatos']))
                        <table class="ident" style="margin-top:4px;">
                            @foreach(collect($bem['fatos'])->chunk(3) as $trio)
                                <tr>
                                    @foreach($trio as $fato)
                                        <td style="width:33%;">
                                            <div class="ident-k">{{ $fato['label'] }}</div>
                                            <div style="font-size:9pt;">{{ $fato['valor'] }}</div>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </table>
                    @endif
                    @if(!empty($bem['socios']))
                        <x-quadro-societario-pdf :socios="$bem['socios']" :fonte="$bem['fonte_rotulo'] ?? $bem['fonte'] ?? null" />
                    @endif
                    <div class="small muted" style="margin-top:3px;">
                        Fonte: {{ $bem['fonte_rotulo'] ?? $bem['fonte'] ?? '—' }} · consultado em {{ $bem['consultado_em'] ?? '—' }}
                    </div>
                </div>
                @endif
            @endforeach
        @endif

        {{-- 5 · Processos e movimentações --}}
        @if($processos->isNotEmpty())
            <div class="small muted" style="text-transform:uppercase;letter-spacing:.08em;margin:10px 0 3px;">5 · Processos<span style="float:right;">{{ $processos->count() }}</span></div>
            @foreach($processos as $processo)
                <div class="card-slate" style="margin-bottom:5px;page-break-inside:avoid;">
                    <table style="width:100%;border-collapse:collapse;">
                        <tr>
                            <td style="vertical-align:top;">
                                <strong class="mono" style="font-size:9pt;">{{ $processo['numero'] ?? '—' }}</strong>
                                <div class="small muted">{{ $processo['classe'] ?? '' }} · {{ $processo['tribunal'] ?? '' }} · {{ $processo['foro'] ?? '' }}</div>
                            </td>
                            <td style="width:130px;text-align:right;vertical-align:top;">
                                @if(!empty($processo['polo']))
                                    @include('reports.partials._badge', ['label' => $processo['polo'], 'hex' => '#1e4679'])
                                @endif
                                <div class="small muted" style="margin-top:2px;">{{ $processo['valor'] ?? '' }}</div>
                            </td>
                        </tr>
                    </table>
                    @php $movs = $movimentacoes[$processo['id']] ?? collect(); @endphp
                    @if($movs->isNotEmpty())
                        <table class="table" style="margin-top:4px;">
                            <thead><tr><th style="width:52px;">Data</th><th style="width:58px;">Peso</th><th>Movimentação</th></tr></thead>
                            <tbody>
                                @foreach($movs as $mov)
                                    <tr>
                                        <td class="mono">{{ $mov['data'] ?? '—' }}</td>
                                        <td>
                                            {{-- O peso vem do classificador que já roda no monitoramento: é ele
                                                 que decide o que entra na ficha, não uma contagem. --}}
                                            @include('reports.partials._badge', [
                                                'label' => $mov['tier'] ?? '—',
                                                'hex' => ($mov['tier'] ?? '') === 'CRITICO' ? '#b91c1c' : '#64748b',
                                            ])
                                        </td>
                                        <td>
                                            @if(!empty($mov['rotulo']))
                                                <div style="font-weight:bold;">{{ ucfirst($mov['rotulo']) }}</div>
                                            @endif
                                            {{ $mov['texto'] ?? '' }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            @endforeach
        @endif

        {{-- 6 · Certidões --}}
        @if($certidoes->isNotEmpty())
            <div class="small muted" style="text-transform:uppercase;letter-spacing:.08em;margin:10px 0 3px;">6 · Certidões</div>
            <table class="table">
                <thead><tr><th>Órgão / tipo</th><th style="width:52px;">Status</th><th style="width:52px;">Emitida</th><th style="width:96px;">Validade</th><th style="width:52px;" class="center">Anexo</th></tr></thead>
                <tbody>
                    @foreach($certidoes as $certidao)
                        <tr>
                            <td>{{ $certidao['tipo'] ?? '—' }}<div class="small muted">{{ $certidao['orgao'] ?? '' }}</div></td>
                            <td>{{ $certidao['status'] ?? '—' }}</td>
                            <td class="mono">{{ $certidao['emitida_em'] ?? '—' }}</td>
                            <td>{{ $certidao['validade_rotulo'] ?? '—' }}</td>
                            <td class="center">{{ !empty($certidao['tem_arquivo']) ? 'sim' : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        {{-- 7 · Consultas executadas --}}
        @if($consultas->isNotEmpty())
            <div class="small muted" style="text-transform:uppercase;letter-spacing:.08em;margin:10px 0 3px;">7 · Consultas executadas<span style="float:right;">{{ $ficha['totais']['consultas'] ?? $consultas->count() }} no total · {{ $ficha['gasto']['rotulo'] ?? '' }}</span></div>
            <table class="table">
                <thead><tr><th style="width:82px;">Quando</th><th style="width:52px;">Status</th><th>Fontes</th></tr></thead>
                <tbody>
                    @foreach($consultas as $consulta)
                        <tr>
                            <td class="mono">{{ $consulta['consultado_em'] ?? '—' }}</td>
                            <td>{{ $consulta['status'] ?? '—' }}</td>
                            <td>{{ implode(' · ', $consulta['fontes_nomes'] ?? []) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        {{-- 8 · Correlações --}}
        @if($correlacoes->isNotEmpty())
            <div class="small muted" style="text-transform:uppercase;letter-spacing:.08em;margin:10px 0 3px;">8 · Correlações</div>
            @foreach($correlacoes as $correlacao)
                <div class="card-slate" style="margin-bottom:5px;page-break-inside:avoid;">
                    <strong style="font-size:9pt;">{{ $correlacao['titulo'] ?? '—' }}</strong>
                    <div class="small" style="margin-top:2px;">{{ $correlacao['explica'] ?? '' }}</div>
                    @if(!empty($correlacao['itens']))
                        <ul style="margin:4px 0 0 12px;">
                            @foreach($correlacao['itens'] as $item)
                                <li class="small">{{ is_array($item) ? implode(' · ', array_filter($item, 'is_scalar')) : $item }}</li>
                            @endforeach
                        </ul>
                    @endif
                    {{-- 🔴 §21.2: a correlação termina no que ela NÃO afirma, na mesma página. --}}
                    <div class="small" style="margin-top:4px;color:#b45309;">
                        <strong>Não afirma:</strong> {{ $correlacao['nao_afirma'] ?? '—' }}
                    </div>
                </div>
            @endforeach
        @endif

        {{-- 8b · Identificação cruzada (corroboração de fontes) --}}
        @php
            $cruz = $ficha['cruzamento'] ?? ['multi' => [], 'identidade' => []];
            $cruzMulti = $cruz['multi'] ?? [];
            $cruzIdent = $cruz['identidade'] ?? [];
            $rotuloFonteCruz = fn ($c) => ['investigativa_cpf' => 'Base própria', 'cadastro_quod' => 'Quod', 'titular_telefone' => 'Telefone reverso', 'cadastro_pf' => 'Cadastral', 'serasa' => 'Serasa', 'titular_email' => 'E-mail'][$c] ?? $c;
            $tipoRotCruz = ['endereco' => 'Endereço', 'telefone' => 'Telefone'];
        @endphp
        @if(!empty($cruzMulti) || !empty($cruzIdent))
            <div class="small muted" style="text-transform:uppercase;letter-spacing:.08em;margin:10px 0 3px;">Identificação cruzada</div>
            @foreach($cruzMulti as $item)
                @php $n = (int) ($item['ocorrencias'] ?? 1); @endphp
                <div class="card-slate" style="margin-bottom:4px;page-break-inside:avoid;">
                    <strong style="font-size:9pt;">{{ ($tipoRotCruz[$item['tipo']] ?? $item['tipo']) }}: {{ $item['valor'] ?? '' }}</strong>
                    <span class="small" style="float:right;{{ $n > 1 ? 'color:#1e4fa0;font-weight:700;' : '' }}">{{ $n }} {{ $n > 1 ? 'fontes' : 'fonte' }}</span>
                    <div class="small" style="margin-top:2px;">Confirmado por: {{ implode(' · ', array_map($rotuloFonteCruz, $item['fontes'] ?? [])) }}</div>
                </div>
            @endforeach
            @foreach($cruzIdent as $campo)
                @php $rot = ['nome' => 'Nome', 'nascimento' => 'Nascimento', 'situacao' => 'Situação'][$campo['campo']] ?? $campo['campo']; @endphp
                @if(!empty($campo['divergencia']))
                    <div class="card-slate" style="margin-bottom:4px;page-break-inside:avoid;border-top-color:#b45309;">
                        <strong style="font-size:9pt;color:#b45309;">{{ $rot }} · fontes discordam</strong>
                        <ul style="margin:4px 0 0 12px;">
                            @foreach($campo['valores'] as $v)
                                <li class="small">{{ $v['valor'] ?? '' }} — {{ implode(' · ', array_map($rotuloFonteCruz, $v['fontes'] ?? [])) }}</li>
                            @endforeach
                        </ul>
                    </div>
                @else
                    @php $v = $campo['valores'][0] ?? []; @endphp
                    <div class="card-slate" style="margin-bottom:4px;page-break-inside:avoid;">
                        <strong style="font-size:9pt;">{{ $rot }}: {{ $v['valor'] ?? '' }}</strong>
                        <span class="small" style="float:right;">{{ count($v['fontes'] ?? []) ?: 1 }} fonte(s)</span>
                    </div>
                @endif
            @endforeach
        @endif

        {{-- 9 · O que esta ficha não afirma --}}
        <div class="card-slate" style="margin-top:8px;border-top-color:#b45309;">
            <div class="small">
                <strong>O que esta ficha não afirma.</strong>
                Bem marcado como <em>Indício</em> não é prova de titularidade — é registro em que o
                documento aparece. CPF de sócio vem mascarado da origem e não foi completado aqui.
                Ausência de bem, processo ou certidão significa <strong>ausência nas bases
                efetivamente consultadas</strong>, listadas no item 7 — não significa que não exista.
            </div>
        </div>

    </div>
</div>
