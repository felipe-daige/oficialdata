{{-- R1 — Relatório de pessoa ou empresa (Essencial), em formato de parecer: meia-capa + miolo
     numerado. Payload: App\Services\Relatorios\MontarRelatorio::dados. Renderizado por
     App\Support\Reports\ParecerPdf (numeração das páginas e armadilhas do dompdf documentadas lá).
     Spec: docs/produtos/relatorios/r1-pessoa-empresa.md §9.
     Não estende reports.layout: capa sangrando e cabeçalho só a partir da página 2. --}}
@use('App\Services\Relatorios\LeitorResultados', 'L')
@use('App\Services\Relatorios\MontarRelatorio')
@use('App\Services\Relatorios\Semaforo')
@use('App\Support\CertidaoBadge')
@use('App\Support\Reports\ParecerPdf')
@php
    $completo = ($pedido->tipo ?? 'essencial') === 'completo';
    $tituloRelatorio = $tituloRelatorio ?? 'Relatório de diligência';
    $pf = $alvo['tipo_pessoa'] === 'PF';
    $nome = $alvo['nome'] ?: 'Nome não identificado';
    $rotuloDoc = $pf ? 'CPF' : 'CNPJ';

    // Numeração das seções: o advogado cita "item 3" na petição, então o número é fixo por
    // relatório e calculado antes de qualquer seção (o sumário remete às seguintes).
    $ordem = ['sumario', 'identificacao', 'certidoes', 'processos', 'dividas', 'sancoes'];
    if ($pf) {
        $ordem[] = 'privada';
    }
    if ($completo) { $ordem[] = 'credito'; }
    if (!empty($empresasAprofundadas) || (int) data_get($pedido->composicao, 'opcoes.aprofundar_empresas', 0) > 0) { $ordem[] = 'empresas'; }
    $ordem[] = 'metodologia';
    $anexos = $anexos ?? [];
    if ($anexos !== []) {
        $ordem[] = 'anexos';
    }
    $num = [];
    foreach ($ordem as $i => $s) {
        $num[$s] = sprintf('%02d', $i + 1);
    }

    // Para onde cada apontamento do sumário remete.
    $secaoDaChave = [];
    foreach ($certidoes as $l) { $secaoDaChave[$l['chave']] = $num['certidoes']; }
    foreach ($processos as $p) { $secaoDaChave[$p['chave']] = $num['processos']; }
    foreach ($dividas as $l) { $secaoDaChave[$l['chave']] = $num['dividas']; }
    foreach ($sancoes as $l) { $secaoDaChave[$l['chave']] = $num['sancoes']; }
    $secaoDaChave['cadastro'] = $secaoDaChave['cadastro_pf'] = $num['identificacao'];

    $consultadas = fn (array $linhas) => array_values(array_filter($linhas, fn ($l) => $l['situacao'] !== L::NAO_CONSULTADA));
    $positivas = fn (array $linhas) => count(array_filter($linhas, fn ($l) => $l['situacao'] === L::POSITIVA));
    $certConsultadas = $consultadas($certidoes);
    $certNegativas = count(array_filter($certConsultadas, fn ($l) => $l['situacao'] === L::NEGATIVA));
    $totalProcessos = array_sum(array_column($processos, 'total'));
    $tribunaisComProcesso = count(array_filter($processos, fn ($p) => $p['total'] > 0));
    $apontDividas = $positivas($dividas);
    $apontSancoes = $positivas($sancoes);

    // Selo da capa: âmbar da marca para Atenção; verde e vermelho semânticos nos outros dois.
    [$seloFundo, $seloTexto] = match ($semaforo['cor']) {
        \App\Models\RelatorioPedido::SEMAFORO_AMARELO => [ParecerPdf::AMBAR, ParecerPdf::NAVY],
        default => [$semaforo['hex'], '#ffffff'],
    };
    $resumoSelo = $semaforo['gatilhos'] === []
        ? 'Nenhum apontamento nas fontes que responderam'
        : count($semaforo['gatilhos']).' '.(count($semaforo['gatilhos']) === 1 ? 'apontamento' : 'apontamentos')
            .($apontSancoes === 0 ? ' · nenhuma sanção' : '');

    $conferenciaUrl = \App\Support\Documento\Conferencia::url('rel', $hash);
    $qr = \App\Support\QrCode::pngDataUri($conferenciaUrl, 4, 4);
    $conferenciaTexto = preg_replace('#^https?://#', '', $conferenciaUrl);

    // Chip de resultado: rótulo canônico do MontarRelatorio::badge, com "Em andamento" à parte.
    $chip = function (array $l) {
        if (($l['status_texto'] ?? null) === CertidaoBadge::STATUS_EM_ANDAMENTO) {
            return ['Em andamento', 'c-and'];
        }
        [$rotulo] = MontarRelatorio::badge($l['situacao']);

        return [$rotulo, match ($l['situacao']) {
            L::NEGATIVA => 'c-ok',
            L::POSITIVA => in_array($l['grupo'] ?? '', ['sancao', 'tj_falencia', 'tj_criminal'], true) ? 'c-bad' : 'c-warn',
            L::INDETERMINADA => 'c-unk',
            default => 'c-unk',
        }];
    };
    $detalheCertidao = function (array $l) {
        $b = $l['bloco'] ?? [];
        $partes = [];
        $status = $l['status_texto'] ?? null;
        if ($status && $status !== CertidaoBadge::STATUS_EM_ANDAMENTO) { $partes[] = $status; }
        if (! empty($b['emissao_data'])) { $partes[] = 'emitida em '.$b['emissao_data']; }
        if (! empty($b['certidao_codigo'])) { $partes[] = 'código '.$b['certidao_codigo']; }
        if (! empty($l['comprovante'])) { $partes[] = 'comprovante em Meus Arquivos'; }
        if (! empty($l['motivo_exclusao'])) { $partes[] = $l['motivo_exclusao']; }

        return implode(' · ', $partes);
    };
    $comUf = fn (array $l) => in_array($l['grupo'], ['tj_civel', 'tj_criminal', 'tj_falencia'], true) || in_array($l['chave'], ['cnd_estadual', 'cnd_municipal'], true);

    $gruposCertidao = [
        'Fiscais' => ['fiscal'],
        'Trabalhistas' => ['trabalhista'],
        'Justiça Federal' => ['judicial_federal'],
        'Tribunais de Justiça' => ['tj_civel', 'tj_criminal', 'tj_falencia'],
    ];

    $abrangencia = 'Federal'.(! empty($alvo['ufs']) ? ' · '.implode(', ', $alvo['ufs']) : '');
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>{{ $tituloRelatorio }} · {{ $pf ? 'pessoa' : 'empresa' }} · {{ $nome }}</title>
<style>
@include('reports.relatorio._parecer-estilos')
</style>
</head>
<body>

{{-- ═════════════ CAPA ═════════════ --}}
@include('reports.partials._capa-parecer', [
    'eyebrow' => mb_strtoupper($tituloRelatorio).' · '.($pf ? 'PESSOA FÍSICA' : 'PESSOA JURÍDICA'),
    'nome' => $nome,
    'documento' => $rotuloDoc.' '.$alvo['documento'],
    'selo' => ['rotulo' => $completo ? 'DILIGÊNCIA OFICIAL · POR REGRA' : 'CLASSIFICAÇÃO POR REGRA', 'valor' => $semaforo['rotulo'], 'resumo' => $resumoSelo, 'fundo' => $seloFundo, 'texto' => $seloTexto],
    'meta' => [
        'Emitido em' => $emitidoEm,
        'Abrangência' => $abrangencia,
        'Fontes consultadas' => $totais['consultadas'].' · oficiais e privadas',
        'Finalidade declarada' => \Illuminate\Support\Str::limit((string) $alvo['finalidade'], 60),
        'Protocolo' => $hash,
    ],
    'conferenciaUrl' => $conferenciaUrl,
])

{{-- ═════════════ CROMO DO MIOLO (a partir da página 2) ═════════════ --}}
<table class="hd">
    <tr>
        <td style="padding-bottom:2.5mm;">@include('reports.partials._marca-cabecalho', ['titulo' => $tituloRelatorio])</td>
        <td class="r" style="font-size:7.5pt; padding-bottom:2.5mm;">Protocolo <span class="mono">{{ $hash }}</span></td>
    </tr>
</table>
<div class="ft"><b>{{ $nome }}</b> · {{ $rotuloDoc }} {{ $alvo['documento'] }}</div>
@if(!empty($marcaDagua))
    @include('reports.partials._marca-dagua')
@endif

{{-- ═════════════ 01 SUMÁRIO ═════════════ --}}
@include('reports.relatorio._cobertura-entregue')
<div class="bloco">
    <table class="sec"><tr><td class="sec-n-td"><span class="sec-n">{{ $num['sumario'] }}</span></td><td class="sec-t">Sumário executivo</td></tr></table>

    <table class="regua">
        <tr>
            <td class="{{ $semaforo['cor'] === \App\Models\RelatorioPedido::SEMAFORO_VERDE ? 'on' : '' }}"></td><td class="gap"></td>
            <td class="{{ $semaforo['cor'] === \App\Models\RelatorioPedido::SEMAFORO_AMARELO ? 'on' : '' }}"></td><td class="gap"></td>
            <td class="{{ $semaforo['cor'] === \App\Models\RelatorioPedido::SEMAFORO_VERMELHO ? 'on' : '' }}"></td>
        </tr>
    </table>
    <table class="regua-l">
        <tr>
            <td style="width:33%;">Sem apontamentos</td>
            <td style="width:34%; text-align:center;"><span class="semi" style="color:{{ $semaforo['hex'] }};">{{ $semaforo['rotulo'] }}</span></td>
            <td class="r">Alto risco</td>
        </tr>
    </table>

    <table class="kpi">
        <tr>
            <td><div class="v">{{ $certNegativas }}<span class="de">/{{ count($certConsultadas) }}</span></div><div class="k">certidões sem apontamento</div></td>
            <td><div class="v" @if($totalProcessos > 0) style="color:#8a4b00;" @endif>{{ number_format($totalProcessos, 0, ',', '.') }}</div><div class="k">processos listados{{ $tribunaisComProcesso > 0 ? ' em '.$tribunaisComProcesso.' '.($tribunaisComProcesso === 1 ? 'pesquisa' : 'pesquisas') : '' }}</div></td>
            <td><div class="v" @if($apontDividas > 0) style="color:#8a4b00;" @endif>{{ $apontDividas }}</div><div class="k">apontamentos em dívida ativa e protesto</div></td>
            <td><div class="v" @if($apontSancoes > 0) style="color:#a11d16;" @endif>{{ $apontSancoes }}</div><div class="k">sanções e listas restritivas</div></td>
        </tr>
    </table>

    @foreach(preg_split('/\n\s*\n/', trim($leitura['texto'])) as $paragrafo)
        <p class="txt">{{ $paragrafo }}</p>
    @endforeach
    <div class="nota">Leitura {{ $leitura['origem'] === 'ia' ? 'redigida com apoio de IA sobre os fatos deste relatório' : 'redigida por regra a partir dos apontamentos' }}.</div>

    <div class="sub">APONTAMENTOS</div>
    @if(empty($semaforo['gatilhos']))
        <p class="txt">{{ $achados[0] ?? 'Nenhum apontamento nas fontes oficiais que responderam.' }}
            @if($completo)<br><span class="semi">Crédito (base privada):</span> {{ $credito['score']['negativacoes'] }}. Score: {{ $credito['score']['score'] ?? 'não informado' }}. Não altera o semáforo oficial; ver {{ $num['credito'] }}.@endif</p>
    @else
        <table class="apt">
            @foreach($semaforo['gatilhos'] as $g)
                <tr>
                    <td class="dot"><span style="background-color:{{ Semaforo::hex($g['cor']) }};"></span></td>
                    <td>{{ $g['texto'] }}</td>
                    <td class="ref">@if(isset($secaoDaChave[$g['chave']]))ver {{ $secaoDaChave[$g['chave']] }}@endif</td>
                </tr>
            @endforeach
        </table>
    @endif
</div>

{{-- ═════════════ 02 IDENTIFICAÇÃO ═════════════ --}}
<div class="bloco">
    <table class="sec"><tr><td class="sec-n-td"><span class="sec-n">{{ $num['identificacao'] }}</span></td><td class="sec-t">Identificação</td></tr></table>
    @if(!$pf)
        <x-empresa-pdf :nome="$nome" :documento="$alvo['documento']"
            :campos="array_diff_key($identificacao, ['Razão social' => true])"
            :socios="$vinculos" fonte-socios="Receita Federal" />
    @else
    <table class="ident">
        @foreach(array_chunk($identificacao, 2, true) as $par)
            <tr>
                @foreach($par as $rotulo => $valor)
                    <td><div class="k">{{ $rotulo }}</div><div class="v">{{ is_array($valor) ? implode('; ', $valor) : $valor }}</div></td>
                @endforeach
            </tr>
        @endforeach
    </table>
    @endif

    @if($pf)
        <div class="sub">EMPRESAS EM QUE É SÓCIO · {{ count($vinculos) }}</div>
        @forelse($vinculos as $v)
            <x-empresa-pdf :nome="$v['nome']" :documento="$v['documento']"
                :campos="['Vínculo do consultado' => $v['qualificacao'], 'Entrada no quadro' => $v['desde'], 'Situação cadastral' => $v['situacao'] ?? null]"
                :socios="$v['socios'] ?? null" fonte-socios="Receita Federal" />
        @empty
            <p class="nota">Nenhum vínculo societário encontrado na base da Receita Federal.</p>
        @endforelse
    @endif

</div>

{{-- ═════════════ 03 CERTIDÕES ═════════════ --}}
<div class="bloco">
    <table class="sec"><tr><td class="sec-n-td"><span class="sec-n">{{ $num['certidoes'] }}</span></td><td class="sec-t">Certidões</td></tr></table>
    <table class="t">
        <thead><tr><th>CERTIDÃO</th><th style="width:12%;">ÂMBITO</th><th style="width:27%;" class="r">RESULTADO</th></tr></thead>
        <tbody>
        @foreach($gruposCertidao as $titulo => $grupos)
            @php $doGrupo = array_values(array_filter($certidoes, fn ($c) => in_array($c['grupo'], $grupos, true))); @endphp
            @continue(empty($doGrupo))
            <tr class="grp"><td colspan="3">{{ mb_strtoupper($titulo) }} · {{ count($doGrupo) }}</td></tr>
            @foreach($doGrupo as $c)
                @php [$rot, $cls] = $chip($c); $det = $detalheCertidao($c); @endphp
                <tr>
                    <td><span class="semi">{{ $c['rotulo'] }}</span>@if($det !== '')<div class="det">{{ $det }}</div>@endif
                        @foreach(\App\Support\RessalvaDeLeitura::de($c['chave']) as $ressalva)
                            <div class="det">{{ $ressalva }}</div>
                        @endforeach
                    </td>
                    <td>{{ $comUf($c) && $c['uf'] ? $c['uf'] : 'Federal' }}</td>
                    <td class="r"><span class="chip {{ $cls }}">{{ $rot }}</span></td>
                </tr>
            @endforeach
        @endforeach
        </tbody>
    </table>
    @if(collect($certidoes)->contains(fn ($c) => ($c['status_texto'] ?? null) === CertidaoBadge::STATUS_EM_ANDAMENTO))
        <div class="aviso">Certidões em andamento foram pedidas ao tribunal, que emite depois (de horas a alguns dias úteis). O resultado chega em Consultas e não está avaliado neste relatório; por isso a pesquisa processual daquele tribunal foi feita.</div>
    @endif
</div>

{{-- ═════════════ 04 PROCESSOS ═════════════ --}}
<div class="bloco">
    <table class="sec"><tr><td class="sec-n-td"><span class="sec-n">{{ $num['processos'] }}</span></td><td class="sec-t">Processos</td></tr></table>
    @if(empty($processos))
        <p class="txt">A pesquisa processual roda nos tribunais cuja certidão não saiu negativa e nas UFs sem certidão online. Nenhum tribunal precisou dela neste relatório.</p>
    @endif
    @foreach($processos as $p)
        <table class="trib" style="margin-top:{{ $loop->first ? '0' : '6mm' }}; page-break-inside:avoid; page-break-after:avoid;">
            <tr>
                <td><div class="nm">{{ $p['rotulo'] }}@if($p['uf']) · {{ $p['uf'] }}@endif</div>
                    <div class="mut" style="font-size:8pt;">@if($p['situacao'] === L::NAO_RESPONDEU)O tribunal não respondeu a tempo.@elseif($p['total'] > count($p['mostrados'])){{ count($p['mostrados']) }} mostrados: os mais recentes e os de maior valor @else Todos os processos encontrados @endif</div></td>
                <td class="r" style="width:30%;"><div class="tot">{{ number_format($p['total'], 0, ',', '.') }}</div><div class="mut" style="font-size:8pt;">{{ $p['total'] === 1 ? 'processo' : 'processos' }}</div></td>
            </tr>
        </table>
        @if($p['aviso'])
            <div class="aviso">{{ $p['aviso'] }}</div>
        @endif
        @if($p['situacao'] !== L::NAO_RESPONDEU && empty($p['mostrados']))
            <p class="nota">Nenhum processo encontrado.</p>
        @elseif(!empty($p['mostrados']))
            <table class="t proc" style="margin-top:2mm;">
                <thead><tr><th style="width:28%;">NÚMERO · DISTRIBUIÇÃO</th><th>CLASSE · ASSUNTO · LOCAL</th><th style="width:19%;" class="r">VALOR DA CAUSA</th></tr></thead>
                <tbody>
                @foreach($p['mostrados'] as $proc)
                    <tr>
                        <td><div class="n">{{ $proc['numero'] }}</div>@if($proc['distribuicao'])<div class="det">{{ $proc['distribuicao'] }}</div>@endif</td>
                        <td><span class="semi">{{ $proc['classe'] ?: '—' }}</span>
                            @php $linhaDet = implode(' · ', array_filter([$proc['assunto'], $proc['partes'], $proc['local']])); @endphp
                            @if($linhaDet !== '')<div class="det">{{ $linhaDet }}</div>@endif</td>
                        <td class="vl">{{ $proc['valor'] ?: '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    @endforeach
</div>

{{-- ═════════════ 05 DÍVIDAS · 06 SANÇÕES ═════════════ --}}
@foreach([['dividas', 'Dívidas e protestos', $dividas], ['sancoes', 'Sanções e listas restritivas', $sancoes]] as [$chaveSec, $titulo, $linhas])
<div class="bloco">
    <table class="sec"><tr><td class="sec-n-td"><span class="sec-n">{{ $num[$chaveSec] }}</span></td><td class="sec-t">{{ $titulo }}</td></tr></table>
    <table class="t">
        <thead><tr><th>FONTE</th><th style="width:27%;" class="r">RESULTADO</th></tr></thead>
        <tbody>
        @php
            // A lista da PGFN (dados abertos) não publica dívida negociada; o CADIN Nacional publica.
            $pgfnNegativa = (collect($linhas)->firstWhere('chave', 'pgfn_devedores')['situacao'] ?? null) === L::NEGATIVA;
        @endphp
        @foreach($linhas as $l)
            @php
                [$rot, $cls] = $chip($l);
                $b = $l['bloco'];
                $det = [];
                if ($l['chave'] === 'cadin_nacional' && $l['situacao'] === L::POSITIVA) {
                    if (!empty($b['valor_total'])) {
                        $det[] = 'Total inscrito: '.$b['valor_total'];
                    }
                    foreach ((array) ($b['por_origem'] ?? []) as $o) {
                        $det[] = ($o['rotulo'] ?? '').': '.($o['valor'] ?? '');
                    }
                    if ($pgfnNegativa && isset($b['por_origem']['sida'])) {
                        $det[] = 'A base de dados abertos da PGFN não traz esta inscrição; o CADIN Nacional traz (pode estar parcelada)';
                    }
                }
                if (isset($b['total_divida']) && (float) $b['total_divida'] > 0) {
                    $det[] = 'Total inscrito: R$ '.number_format((float) $b['total_divida'], 2, ',', '.').(!empty($b['posicao']) ? ' (posição '.$b['posicao'].')' : '');
                }
                if (isset($b['quantidade_titulos'])) {
                    $det[] = (int) $b['quantidade_titulos'].' título(s) protestado(s)';
                }
                $msg = $l['motivo_exclusao'] ?? ($b['mensagem'] ?? $l['status_texto'] ?? null);
                if ($msg) { $det[] = $msg; }
            @endphp
            <tr>
                <td><span class="semi">{{ $l['rotulo'] }}</span>@if($det)<div class="det">{{ implode(' · ', $det) }}</div>@endif</td>
                <td class="r"><span class="chip {{ $cls }}">{{ $rot }}</span></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endforeach

{{-- ═════════════ 07 BASE PRIVADA (só CPF) ═════════════ --}}
@if($pf)
<div class="bloco">
    <table class="sec"><tr><td class="sec-n-td"><span class="sec-n">{{ $num['privada'] }}</span></td><td class="sec-t">Base privada</td></tr></table>
    <div class="privada">
        <span class="tag-privada">{{ $rotuloPrivada }}</span>
        <p class="nota" style="margin:2mm 0 3mm;">Dados agregados de fonte não oficial, usados para localizar a pessoa e conferidos com a Receita Federal quando possível. Não pesam na classificação de risco.</p>
        @if(empty($privada))
            <p class="nota">A base privada não devolveu dados para este CPF.</p>
        @else
            <table class="ident">
                @foreach($privada as $rotulo => $valor)
                    <tr><td style="width:100%;"><div class="k">{{ $rotulo }}</div><div class="v">{{ is_array($valor) ? implode(' | ', $valor) : $valor }}</div></td></tr>
                @endforeach
            </table>
        @endif
    </div>
</div>
@endif

@if($completo)
    @include('reports.relatorio._credito-completo')
@endif

@if(isset($num['empresas']))
    @include('reports.relatorio._empresas-aprofundadas')
@endif

{{-- ═════════════ METODOLOGIA, FONTES NÃO VERIFICADAS E FECHO ═════════════ --}}
<div>
    <table class="sec"><tr><td class="sec-n-td"><span class="sec-n">{{ $num['metodologia'] }}</span></td><td class="sec-t">Metodologia e limites</td></tr></table>
    <p class="txt">Este relatório reúne consultas automáticas a fontes oficiais e dados de bases privadas, feitas em {{ $emitidoEm }}, com a finalidade declarada de “{{ $alvo['finalidade'] }}”. Cada resultado indica a fonte e, quando a origem emite documento, o comprovante foi arquivado em Meus Arquivos da conta que pediu o relatório.</p>
    <p class="txt">A classificação segue regra fixa. Sanção, falência ou recuperação judicial, situação cadastral irregular e certidão criminal positiva indicam alto risco. Processos, protestos, dívida ativa, certidões positivas ou sem veredito e fontes que não responderam indicam atenção. Dados da base privada não entram na classificação.</p>
    <p class="txt">A pesquisa processual roda nos tribunais cuja certidão não saiu negativa e nas UFs sem certidão online, até {{ (int) config('relatorios.paginas_max_por_tribunal', 20) }} páginas por tribunal.</p>

    <div class="sub">FONTES QUE NÃO RESPONDERAM OU NÃO FORAM CONSULTADAS</div>
    @if(empty($nao_responderam) && empty($nao_consultadas) && empty($ufs_sem_cobertura))
        <p class="txt">Todas as fontes pedidas responderam.</p>
    @endif
    @if(!empty($nao_responderam))
        <p class="txt"><span class="semi">Não responderam a tempo:</span> {{ implode('; ', array_map(fn ($l) => $l['rotulo'].($l['uf'] ? ' ('.$l['uf'].')' : ''), $nao_responderam)) }}.</p>
    @endif
    @foreach($nao_consultadas as $l)
        <p class="txt" style="margin-bottom:1.5mm;"><span class="semi">{{ $l['rotulo'] }}@if(!empty($l['uf'])) ({{ $l['uf'] }})@endif:</span> {{ $l['motivo_exclusao'] ?? 'não se aplica a este alvo' }}</p>
    @endforeach
    @if(!empty($ufs_sem_cobertura))
        <p class="txt"><span class="semi">UFs sem cobertura online do Tribunal de Justiça:</span> {{ implode(', ', $ufs_sem_cobertura) }}.</p>
    @endif

    <div class="sub">LIMITES</div>
    <p class="txt">Ausência de registro significa ausência na base consultada, na data da consulta. Homônimos e atualizações posteriores podem alterar o resultado; confira os comprovantes antes de decisões relevantes. Dados de base privada são indício, não registro oficial.</p>

    <table class="fecho">
        <tr>
            <td style="width:34mm;"><img src="{{ $qr }}" alt=""></td>
            <td>
                <div class="k">AUTENTICIDADE</div>
                <div class="t1">Confira este documento</div>
                <div class="t2">Aponte a câmera para o código ou acesse o endereço abaixo.</div>
                <div class="h">{{ $conferenciaTexto }}</div>
            </td>
        </tr>
    </table>
</div>

{{-- ═════════════ ANEXOS: DOCUMENTOS OFICIAIS ═════════════
     Índice dos originais arquivados. Com `anexosIncorporados`, os PDFs vêm a seguir, inteiros
     e sem retoque (AnexosPdf::juntar); sem a ferramenta, o índice diz onde cada um está. --}}
@if($anexos !== [])
<div style="page-break-before: always;">
    <table class="sec"><tr><td class="sec-n-td"><span class="sec-n">{{ $num['anexos'] }}</span></td><td class="sec-t">Anexos · documentos oficiais</td></tr></table>
    <p class="txt">{{ !empty($anexosIncorporados)
        ? 'As certidões e os comprovantes emitidos pelas fontes seguem a partir da próxima página, na íntegra e sem alteração, na ordem abaixo.'
        : 'As certidões e os comprovantes emitidos pelas fontes estão arquivados em Meus Arquivos da conta que pediu o relatório.' }}</p>
    <table class="t">
        <thead><tr><th style="width:7%;">#</th><th>DOCUMENTO</th><th style="width:22%;">EMISSÃO · CÓDIGO</th><th style="width:18%;" class="r">PÁGINAS</th></tr></thead>
        <tbody>
        @foreach($anexos as $a)
            <tr>
                <td class="mono">{{ chr(64 + $loop->iteration) }}</td>
                <td><span class="semi">{{ $a['rotulo'] }}</span>@if($a['uf']) · {{ $a['uf'] }}@endif<div class="det">{{ $a['resultado'] }}@if(($a['paginas_total'] ?? null) && $a['paginas'] < $a['paginas_total']) · anexada só a 1ª de {{ $a['paginas_total'] }} páginas (lista pública inteira); íntegra em Meus Arquivos @endif</div></td>
                <td style="font-size:8.5pt;">{{ $a['emissao'] ?: '—' }}@if($a['codigo'])<div class="det mono">{{ $a['codigo'] }}</div>@endif</td>
                <td class="r nw" style="font-size:8.5pt;">
                    @if($a['de'])
                        {{ $a['de'] === $a['ate'] ? 'pág. '.$a['de'] : 'págs. '.$a['de'].'–'.$a['ate'] }}
                    @else
                        <span class="mut">{{ $a['caminho'] === null ? 'não anexável' : 'em Meus Arquivos' }}</span>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endif

</body>
</html>
