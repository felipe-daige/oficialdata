{{-- Guia das APIs de Registro de Imóveis (25/11/2026): material para o integrador ler e repassar.
     Design system de PDFs (`reports.layout`, meia-capa parecer). Dados de
     `App\Services\Api\GuiaCartorioApiPdf`: nenhum número digitado aqui. Com `$comPrecos = false`
     nenhum valor em R$ aparece (cópia para quem revende). Texto lido por cliente: sem travessão. --}}
@extends('reports.layout')

@php
    $reais = fn ($valor) => 'R$ '.number_format((float) $valor, 2, ',', '.');
    $minutos = fn (?int $s) => $s === null ? null : max(1, (int) round($s / 60));
    $previa = $servicos['pesquisa_previa_bens'] ?? null;
    $temCadeia = isset($servicos['registradores_cadeia_dominial']);
    $p50 = $minutos($previa['limites']['latencia_p50_s'] ?? null);
    $p95 = $minutos($previa['limites']['latencia_p95_s'] ?? null);
    $prazoPrevia = $p50 === null ? 'Minutos.'
        : 'Cerca de '.$p50.' '.($p50 === 1 ? 'minuto' : 'minutos').($p95 !== null && $p95 > $p50 ? '; em 95% dos pedidos, até '.$p95.' minutos.' : '.');
    $ufsAtendidas = count(array_filter($cobertura, fn ($c) => $c['previa'] !== null || $c['matricula'] !== null || $c['certidao'] !== null));
    $metaCapa = array_filter([
        'Data' => $hoje,
        'Serviços' => count($servicos).' APIs de cartório',
        'Cobertura' => $ufsAtendidas.' estados',
        'Documentação' => $base.'/guia',
        'Contato' => $email,
    ]);
@endphp

@section('titulo', 'Guia das APIs de Registro de Imóveis')
@section('rodape_emissor', 'OficialData')
@section('rodape_nota', $comPrecos
    ? 'Valores de referência em '.$hoje.'. O orçamento da API, gratuito, informa o preço exato de cada pedido antes de cobrar.'
    : 'Referência em '.$hoje.'. Condições comerciais: '.$email.'.')

@section('capa')
    @include('reports.partials._capa-parecer', [
        'eyebrow' => 'GUIA DE INTEGRAÇÃO',
        'nome' => 'APIs de Registro de Imóveis',
        'documento' => null,
        'selo' => ['rotulo' => 'API OFICIALDATA', 'valor' => 'Cartórios'],
        'meta' => $metaCapa,
    ])
@endsection

@push('estilos')
<style>
    .g-lead { font-size:11pt; color:#334155; line-height:1.5; margin:0 0 10px; }
    .g-p { font-size:10.5pt; color:#334155; line-height:1.5; margin:0 0 8px; }
    .g-eyebrow { font-family:'InterSemi','Inter',sans-serif; font-size:9pt; letter-spacing:1px; color:#1e6b3a; }
    .g-titulo { font-size:21pt; line-height:1.2; margin:4px 0 10px; color:#0f1a29; }
    .g-cadeia { width:100%; border-collapse:collapse; margin:12px 0 6px; }
    .g-cadeia td { vertical-align:top; }
    .g-cadeia .passo { width:30%; background:#f1f4f8; padding:10px 11px; }
    .g-cadeia .seta { width:5%; text-align:center; vertical-align:middle; font-size:16pt; color:#94a3b8; }
    .g-cadeia .n { font-family:'InterXB','Inter',sans-serif; font-size:9pt; color:#1e6b3a; letter-spacing:1px; }
    .g-cadeia .nome { font-family:'InterSemi','Inter',sans-serif; font-size:11.5pt; color:#0f1a29; margin:3px 0 4px; }
    .g-cadeia .txt { font-size:9.5pt; color:#334155; line-height:1.4; }
    .g-cadeia .sai { font-size:9pt; color:#475569; margin-top:6px; border-top:0.5pt solid #d5dde6; padding-top:5px; }
    .g-card { border:0.5pt solid #d5dde6; margin:0 0 10px; page-break-inside:avoid; }
    .g-card .cab { width:100%; border-collapse:collapse; background:#12304f; }
    .g-card .cab td { padding:7px 11px; vertical-align:middle; color:#fff; }
    .g-card .cab .nome { font-family:'InterSemi','Inter',sans-serif; font-size:12.5pt; }
    .g-card .cab .tag { text-align:right; font-size:9pt; color:#dce7f4; white-space:nowrap; }
    .g-card .beta { font-family:'InterSemi','Inter',sans-serif; font-size:8.5pt; background-color:#d97706; color:#111827; padding:1px 6px; border-radius:3px; margin-left:6px; }
    .g-card .corpo { padding:8px 11px 4px; }
    .g-card .desc { font-size:10pt; color:#334155; line-height:1.45; margin:0 0 6px; }
    .g-ficha { width:100%; border-collapse:collapse; }
    .g-ficha td { padding:4px 0; border-top:0.5pt solid #e2e8f0; vertical-align:top; font-size:9.5pt; line-height:1.4; color:#334155; }
    .g-ficha td.r { width:24%; font-family:'InterSemi','Inter',sans-serif; color:#0f1a29; }
    .g-precos { width:100%; border-collapse:collapse; margin:8px 0; }
    .g-precos th { padding:6px 8px; background:#f1f4f8; text-align:center; font-weight:normal; vertical-align:bottom; }
    .g-precos th:first-child { text-align:left; background:#fff; padding-left:0; }
    .g-precos th .k { font-family:'InterSemi','Inter',sans-serif; font-size:9pt; color:#475569; }
    .g-precos th .p { font-family:'InterSemi','Inter',sans-serif; font-size:12.5pt; color:#0f1a29; margin-top:3px; }
    .g-precos th .m { font-size:9pt; color:#475569; margin-top:2px; }
    .g-precos th.ofer { background:#165b3a; }
    .g-precos th.ofer .k, .g-precos th.ofer .p, .g-precos th.ofer .m { color:#fff; }
    .g-precos td { padding:4px 8px; border-bottom:0.5pt solid #dce3e9; text-align:center; font-size:11pt; vertical-align:middle; }
    .g-precos td:first-child { text-align:left; padding-left:0; font-size:10pt; }
    .g-precos td .d { font-size:9pt; color:#475569; margin-top:2px; }
    .g-precos td.ofer { background:#edf7f0; color:#165b3a; font-family:'InterSemi','Inter',sans-serif; }
    .g-soma { width:100%; border-collapse:collapse; margin:6px 0 4px; }
    .g-soma td { padding:6px 9px; background:#f1f4f8; vertical-align:top; width:33%; }
    .g-soma .t { font-family:'InterSemi','Inter',sans-serif; font-size:10.5pt; color:#0f1a29; }
    .g-soma .x { font-size:9pt; color:#334155; line-height:1.4; margin-top:3px; }
    .g-exemplo { border-left:3pt solid #165b3a; background:#edf7f0; padding:6px 12px; margin:8px 0 0; page-break-inside:avoid; }
    .g-exemplo table { width:100%; border-collapse:collapse; }
    .g-exemplo td { padding:2px 0; font-size:10pt; color:#254b39; }
    .g-exemplo td.v { text-align:right; white-space:nowrap; }
    .g-exemplo tr.tot td { border-top:0.5pt solid #9cc5ab; padding-top:4px; font-family:'InterSemi','Inter',sans-serif; color:#165b3a; }
    .g-uf td { padding:1px 5px; line-height:1.2; font-size:9.5pt; }
    .g-uf th { padding:3px 5px; }
    .g-ind { color:#94a3b8; }
    .g-ok { color:#165b3a; font-family:'InterSemi','Inter',sans-serif; }
    .g-passo { padding:7px 0; border-bottom:0.5pt solid #e2e6ec; page-break-inside:avoid; font-size:10pt; line-height:1.45; color:#334155; }
    .g-passo .n { font-family:'InterXB','Inter',sans-serif; color:#061122; }
    .g-code { font-family:'DejaVu Sans Mono', monospace; font-size:8.5pt; color:#0f1a29; }
    .g-bloco-code { font-family:'DejaVu Sans Mono', monospace; font-size:8.5pt; line-height:1.45; color:#0f1a29; background:#f4f6f9; border:0.5pt solid #dce3e9; padding:8px 10px; margin:6px 0 10px; white-space:pre; }
    .g-regra { width:100%; border-collapse:collapse; }
    .g-regra td { padding:4px 0; border-bottom:0.5pt solid #e2e8f0; vertical-align:top; font-size:10pt; line-height:1.4; color:#334155; }
    .g-regra td.q { width:38%; font-family:'InterSemi','Inter',sans-serif; color:#0f1a29; padding-right:12px; }
    .g-faq .q { font-family:'InterSemi','Inter',sans-serif; font-size:10.5pt; color:#0f1a29; margin:9px 0 2px; }
    .g-faq .a { font-size:10pt; color:#334155; line-height:1.45; }
    .g-opcoes { width:100%; border-collapse:collapse; margin:8px 0; }
    .g-opcoes td { width:50%; vertical-align:top; padding:10px 12px; background:#f1f4f8; }
    .g-opcoes td.dest { background:#edf7f0; }
    .g-opcoes .t { font-family:'InterSemi','Inter',sans-serif; font-size:12.5pt; color:#0f1a29; }
    .g-opcoes .v { font-family:'InterXB','Inter',sans-serif; font-size:17pt; color:#165b3a; margin:3px 0; }
    .g-opcoes .x { font-size:9.5pt; color:#334155; line-height:1.45; }
</style>
@endpush

@section('conteudo')

    {{-- 2. Como funciona: a cadeia em três passos. --}}
    <div class="g-eyebrow">REGISTRO DE IMÓVEIS POR API</div>
    <h2 class="g-titulo">Do CPF ao documento do imóvel, sem sair do seu sistema.</h2>
    <p class="g-lead">A OficialData liga o seu sistema aos cartórios de registro de imóveis do Brasil, pelo RI Digital, o serviço eletrônico oficial dos registradores. Você envia os dados por API; nós fazemos o pedido no cartório, pagamos o emolumento, acompanhamos até o documento sair e o guardamos para você baixar quando quiser.</p>

    <table class="g-cadeia"><tr>
        <td class="passo">
            <div class="n">PASSO 1</div>
            <div class="nome">Pesquisa Prévia</div>
            <div class="txt">Descobre em quais cartórios de um estado um CPF ou CNPJ aparece em matrícula.</div>
            <div class="sai">Devolve: cartório, município e número da matrícula.</div>
        </td>
        <td class="seta">&rsaquo;</td>
        <td class="passo">
            <div class="n">PASSO 2</div>
            <div class="nome">Visualização de Matrícula</div>
            <div class="txt">Traz o conteúdo da matrícula: titular, ônus, penhoras, hipotecas e atos.</div>
            <div class="sai">Para análise e decisão. Sem fé pública.</div>
        </td>
        <td class="seta">&rsaquo;</td>
        <td class="passo">
            <div class="n">PASSO 3</div>
            <div class="nome">Certidão de Inteiro Teor</div>
            <div class="txt">O mesmo conteúdo, emitido e assinado digitalmente pelo cartório.</div>
            <div class="sai">Com fé pública: vale perante terceiros.</div>
        </td>
    </tr></table>
    <p class="g-p small muted">Os passos são independentes. Quem já sabe o cartório e a matrícula começa direto no passo 2 ou no 3.@if($temCadeia) A Certidão de Cadeia Dominial, que mostra a sequência de proprietários, completa o conjunto.@endif</p>

    <div class="secao" style="margin-top:14px;">
        <div class="secao-header">O que você ganha</div>
        <div class="secao-body">
            <table class="g-regra">
                <tr><td class="q">Uma integração, todos os cartórios</td><td>O mesmo formato de pedido e de resposta em {{ $ufsAtendidas }} estados, sem cadastro em cada portal.</td></tr>
                <tr><td class="q">Preço antes de pedir</td><td>O orçamento da API é gratuito e mostra emolumento, taxa e total antes de qualquer cobrança.</td></tr>
                <tr><td class="q">Documento guardado</td><td>O PDF fica arquivado conosco e é baixado pelo nosso link, que não expira.</td></tr>
                <tr><td class="q">Aviso quando termina</td><td>Acompanhe pelo protocolo ou receba um webhook quando o documento estiver pronto.</td></tr>
            </table>
        </div>
    </div>

    {{-- 3. Os serviços, um cartão cada. --}}
    <div class="secao" style="page-break-before:always;">
        <div class="secao-header">Os serviços</div>
        <div class="secao-body">

            @isset($servicos['pesquisa_previa_bens'])
            <div class="g-card">
                <table class="cab"><tr><td class="nome">{{ $servicos['pesquisa_previa_bens']['nome'] }}</td><td class="tag">busca reversa por CPF/CNPJ</td></tr></table>
                <div class="corpo">
                    <p class="desc">Procura o CPF ou CNPJ nos cartórios de registro de imóveis de um estado e lista as matrículas em que ele aparece.</p>
                    <table class="g-ficha">
                        <tr><td class="r">Você informa</td><td>CPF ou CNPJ e o estado (UF). Cada pedido pesquisa um estado.</td></tr>
                        <tr><td class="r">Você recebe</td><td>Cartório, município e matrícula de cada ocorrência, e quais cartórios responderam.</td></tr>
                        <tr><td class="r">Prazo</td><td>{{ $prazoPrevia }}</td></tr>
                        <tr><td class="r">Atenção</td><td>Aparecer numa matrícula não prova propriedade atual: confirme na visualização ou na certidão.</td></tr>
                    </table>
                </div>
            </div>
            @endisset

            @isset($servicos['registradores_matricula'])
            <div class="g-card">
                <table class="cab"><tr><td class="nome">{{ $servicos['registradores_matricula']['nome'] }}</td><td class="tag">conteúdo da matrícula</td></tr></table>
                <div class="corpo">
                    <p class="desc">O conteúdo da matrícula direto do cartório: titular, área, confrontações, ônus, penhoras, hipotecas e a sequência de atos.</p>
                    <table class="g-ficha">
                        <tr><td class="r">Você informa</td><td>Matrícula e cartório (número do registro, município e UF, ou o CNS), mais o CPF/CNPJ de quem consulta.</td></tr>
                        <tr><td class="r">Você recebe</td><td>O PDF da matrícula emitido pelo sistema do cartório.</td></tr>
                        <tr><td class="r">Prazo</td><td>Minutos.</td></tr>
                        <tr><td class="r">Fé pública</td><td>Não. Serve para análise, due diligence e decisão interna; não substitui a certidão.</td></tr>
                    </table>
                </div>
            </div>
            @endisset

            @isset($servicos['registradores_certidao'])
            <div class="g-card">
                <table class="cab"><tr><td class="nome">{{ $servicos['registradores_certidao']['nome'] }}</td><td class="tag">com fé pública</td></tr></table>
                <div class="corpo">
                    <p class="desc">A certidão da matrícula assinada digitalmente pelo oficial do registro. Aceita para instruir processo, registrar ato e fechar negócio.</p>
                    <table class="g-ficha">
                        <tr><td class="r">Você informa</td><td>Os mesmos dados da visualização.</td></tr>
                        <tr><td class="r">Você recebe</td><td>O PDF oficial assinado e a previsão de entrega já calculada.</td></tr>
                        <tr><td class="r">Prazo</td><td>Cerca de 4 horas úteis do cartório (09h às 16h, de segunda a sexta). Pedido de sexta à tarde sai na segunda.</td></tr>
                        <tr><td class="r">Fé pública</td><td>Sim.</td></tr>
                    </table>
                </div>
            </div>
            @endisset

            @if($temCadeia)
            <div class="g-card">
                <table class="cab"><tr><td class="nome">{{ $servicos['registradores_cadeia_dominial']['nome'] }}@if($servicos['registradores_cadeia_dominial']['beta'])<span class="beta">BETA</span>@endif</td><td class="tag">valor orçado pelo cartório</td></tr></table>
                <div class="corpo">
                    <p class="desc">A sequência de proprietários e transmissões do imóvel, certificada pelo cartório.</p>
                    <table class="g-ficha">
                        <tr><td class="r">Como funciona</td><td>O pedido é gratuito. O cartório analisa e informa o valor, em geral em até 3 dias úteis; você aprova pela API e só então é cobrado.</td></tr>
                        <tr><td class="r">Prazo</td><td>Até 5 dias úteis depois da aprovação.</td></tr>
                        <tr><td class="r">Fé pública</td><td>Sim. Nem todo cartório oferece este tipo: nesse caso o pedido é cancelado sem custo.</td></tr>
                    </table>
                </div>
            </div>
            @endif

            @if($leitura['ativa'])
            <div class="g-card">
                <table class="cab"><tr><td class="nome">Leitura da matrícula por IA</td><td class="tag">opcional</td></tr></table>
                <div class="corpo">
                    <p class="desc">Transforma o PDF da matrícula ou do inteiro teor, que é uma imagem, em dados estruturados: imóvel, proprietário atual, cadeia de proprietários, ônus vigentes e cancelados e alertas.</p>
                    <table class="g-ficha">
                        <tr><td class="r">Quando</td><td>Depois que a visualização ou a certidão foi entregue, sobre o mesmo protocolo. Só é feita se você pedir.</td></tr>
                    </table>
                </div>
            </div>
            @endif
        </div>
    </div>

    {{-- 4. Preço: composição, tabela e uma conta resolvida. Some na versão sem preços. --}}
    @if($comPrecos)
    <div class="secao" style="page-break-before:always;">
        <div class="secao-header">Quanto custa</div>
        <div class="secao-body">
            <p class="g-p">Cada pedido soma três partes. O emolumento é o valor oficial do cartório, definido por tabela estadual, e é igual para qualquer forma de contratação.</p>
            <table class="g-soma"><tr>
                <td style="border-right:6px solid #fff;"><div class="t">Emolumento</div><div class="x">Valor do cartório, repassado sem acréscimo. Varia por estado e por cartório.</div></td>
                <td style="border-right:6px solid #fff;"><div class="t">+ Taxa do serviço</div><div class="x">Fixa por pedido, conforme a tabela abaixo.</div></td>
                <td><div class="t">+ Execução</div><div class="x">{{ $reais($execucao) }} na visualização e no inteiro teor do uso avulso. Incluída no Integrador.</div></td>
            </tr></table>

            <table class="g-precos">
                <thead><tr>
                    <th style="width:40%;">Taxa por pedido<div class="m" style="text-align:left;">emolumento à parte</div></th>
                    <th style="width:30%;"><div class="k">SEM MENSALIDADE</div><div class="p">Avulso</div><div class="m">paga só o que usar</div></th>
                    <th class="ofer" style="width:30%;"><div class="k">PLANO</div><div class="p">Integrador</div><div class="m">{{ $reais($integrador['mensal']) }} por mês</div></th>
                </tr></thead>
                <tbody>
                    @foreach($integrador['linhas'] as $linha)
                        <tr>
                            <td><span class="semi">{{ $linha['nome'] }}</span></td>
                            <td>{{ $reais($linha['avulso']) }}</td>
                            <td class="ofer">{{ $reais($linha['plano']) }}</td>
                        </tr>
                    @endforeach
                    @if($temCadeia)
                        <tr>
                            <td><span class="semi">Certidão de Cadeia Dominial</span><div class="d">emolumento orçado pelo cartório</div></td>
                            <td>{{ $reais($taxas['registradores_certidao'] ?? 0) }}</td>
                            <td class="ofer">{{ $reais($integrador['taxas']['registradores_certidao'] ?? 0) }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td><span class="semi">Execução</span><div class="d">visualização e inteiro teor</div></td>
                        <td>{{ $reais($execucao) }}</td>
                        <td class="ofer">incluída</td>
                    </tr>
                    @if($leitura['ativa'])
                        <tr>
                            <td><span class="semi">Leitura da matrícula por IA</span><div class="d">opcional, sem emolumento</div></td>
                            <td>{{ $reais($leitura['avulso']) }}</td>
                            <td class="ofer">{{ $reais($leitura['assinante']) }}</td>
                        </tr>
                    @endif
                </tbody>
            </table>
            <p class="g-p small muted">No Integrador a taxa de cartório fica {{ $integrador['desconto_minimo'] }}% ou mais abaixo do avulso. Os pedidos usam saldo pré-pago; a mensalidade não vira saldo. Contas com plano ou acordo próprio veem a sua condição no orçamento.</p>

            @if($exemplo)
            <div class="g-exemplo">
                <div class="semi" style="font-size:10.5pt; margin-bottom:4px;">Exemplo: Visualização de Matrícula no estado de {{ $exemplo['uf'] }}, no cartório de menor emolumento</div>
                <table>
                    <tr><td>Emolumento do cartório</td><td class="v">{{ $reais($exemplo['emolumento']) }}</td><td class="v" style="width:26%;">{{ $reais($exemplo['emolumento']) }}</td></tr>
                    <tr><td>Taxa do serviço</td><td class="v">{{ $reais($exemplo['taxa']) }}</td><td class="v">{{ $reais($exemplo['integrador_taxa']) }}</td></tr>
                    <tr><td>Execução</td><td class="v">{{ $reais($exemplo['execucao']) }}</td><td class="v">incluída</td></tr>
                    <tr class="tot"><td>Total</td><td class="v">{{ $reais($exemplo['total']) }} <span class="small">avulso</span></td><td class="v">{{ $reais($exemplo['integrador_total']) }} <span class="small">Integrador</span></td></tr>
                </table>
            </div>
            @endif
        </div>
    </div>
    @endif

    {{-- 5. Cobertura por estado. Com preço: "desde"; sem preço: atende ou não. --}}
    <div class="secao" style="page-break-before:always;">
        <div class="secao-header">Cobertura por estado @if($comPrecos && $medidoAte)<span class="meta">emolumentos medidos até {{ $medidoAte }}</span>@endif</div>
        <div class="secao-body">
            @if(($coberturaPrevia['cartorios'] ?? 0) > 0)
                <p class="g-p">{{ number_format((int) $coberturaPrevia['cartorios'], 0, ',', '.') }} cartórios de registro de imóveis em {{ $ufsAtendidas }} estados.@if($comPrecos) Valores do uso avulso: emolumento, taxa e execução. Na visualização e no inteiro teor, o menor valor do estado; o preço exato depende do cartório.@endif</p>
            @endif
            <table class="table g-uf">
                <thead><tr>
                    <th style="width:16%;">UF</th>
                    <th class="right" style="width:28%;">Pesquisa Prévia</th>
                    <th class="right" style="width:28%;">Visualização{{ $comPrecos ? ' desde' : '' }}</th>
                    <th class="right" style="width:28%;">Inteiro teor{{ $comPrecos ? ' desde' : '' }}</th>
                </tr></thead>
                <tbody>
                    @foreach($cobertura as $uf => $c)
                        <tr>
                            <td><span class="semi">{{ $uf }}</span></td>
                            @foreach(['previa', 'matricula', 'certidao'] as $col)
                                <td class="right">
                                    @if($c[$col] === null)<span class="g-ind">Indisponível</span>
                                    @elseif($comPrecos){{ $reais($c[$col]) }}
                                    @else<span class="g-ok">Disponível</span>@endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="small muted" style="margin-top:6px;">"Indisponível": o cartório do estado não publica o valor antes do pedido, ou a origem não informa o emolumento, e não vendemos sem preço fechado. A cobertura cresce sem mudança na integração.</p>
        </div>
    </div>

    {{-- 6. Integração. --}}
    <div class="secao" style="page-break-before:always;">
        <div class="secao-header">Como integrar</div>
        <div class="secao-body">
            <div class="g-passo"><span class="n">1.</span> <span class="semi">Crie o token</span> na sua conta, em API, com acesso só aos serviços que vai usar. Guarde-o no servidor da sua aplicação; ele vai no cabeçalho <span class="g-code">Authorization: Bearer</span>.</div>
            <div class="g-passo"><span class="n">2.</span> <span class="semi">Peça o orçamento</span>: <span class="g-code">POST /v1/orcamento/{serviço}</span>. Mostra disponibilidade e preço, sem cobrar.</div>
            <div class="g-passo"><span class="n">3.</span> <span class="semi">Faça o pedido</span>: <span class="g-code">POST /v1/consultas/{serviço}</span>. A resposta traz o protocolo.</div>
            <div class="g-passo"><span class="n">4.</span> <span class="semi">Acompanhe</span>: <span class="g-code">GET /v1/consultas/{protocolo}</span> a cada 10 segundos, ou receba o webhook. Acompanhar não cobra.</div>
            <div class="g-passo"><span class="n">5.</span> <span class="semi">Baixe o documento</span>: <span class="g-code">GET /v1/consultas/{protocolo}/documento</span>, pelo nosso link, que não expira.@if($leitura['ativa']) Se quiser os dados estruturados, <span class="g-code">POST /v1/consultas/{protocolo}/leitura</span>.@endif</div>

            <p class="g-p" style="margin-top:10px;"><span class="semi">Exemplo de pedido</span> (Visualização de Matrícula):</p>
<div class="g-bloco-code">curl -X POST https://{{ $base }}/v1/consultas/visualizacao-matricula \
  -H "Authorization: Bearer SEU_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"cpf_cnpj": "CPF ou CNPJ de quem consulta",
       "imovel_matricula": "21916", "imovel_cartorio": 1,
       "imovel_municipio": "Taquaritinga", "imovel_uf": "SP",
       "imovel_finalidade": 2}'</div>
            <p class="g-p small muted">O município é o do cartório, não o do imóvel. A finalidade é uma declaração ao cartório, exigida por ele. Os serviços seguem o mesmo padrão; cada um tem sua página com campos, respostas e códigos em {{ $base }}/docs.</p>
        </div>
    </div>

    <div class="secao">
        <div class="secao-header">Limites</div>
        <div class="secao-body">
            <table class="table">
                <tbody>
                    <tr><td style="width:76%;">Requisições por minuto, por token</td><td class="right">{{ $limites['por_token'] }}</td></tr>
                    <tr><td>Requisições por minuto, por conta</td><td class="right">{{ $limites['por_conta'] }}</td></tr>
                    <tr><td>Consultas em andamento ao mesmo tempo, por conta</td><td class="right">{{ $limites['em_voo_conta'] }}</td></tr>
                </tbody>
            </table>
            <p class="small muted" style="margin-top:6px;">Acima do limite a API responde HTTP 429 com Retry-After, sem cobrar. Repita depois do tempo indicado.</p>
        </div>
    </div>

    {{-- 7. Quando cobra. --}}
    <div class="secao" style="page-break-before:always;">
        <div class="secao-header">Quando cobra e quando não cobra</div>
        <div class="secao-body">
            <table class="g-regra">
                <tr><td class="q">Orçamento e acompanhamento</td><td>Nunca cobram.</td></tr>
                <tr><td class="q">Pedido recusado antes do cartório</td><td>Dados inválidos, estado sem cobertura ou falta de saldo: a API recusa na hora, sem cobrança.</td></tr>
                <tr><td class="q">Falha antes do ato no cartório</td><td>O valor volta ao saldo automaticamente.</td></tr>
                <tr><td class="q">Ato feito no cartório</td><td>É definitivo: o cartório não devolve emolumento de ato emitido.</td></tr>
                <tr><td class="q">Mesma matrícula de novo</td><td>Pedido igual em menos de {{ $limites['janela_matricula_dias'] }} dias é barrado, para você não pagar duas vezes. Use o documento já entregue.</td></tr>
                <tr><td class="q">Matrícula igual ao CPF/CNPJ</td><td>Recusada sem cobrança: costuma ser campo trocado no seu sistema.</td></tr>
                @if($temCadeia)<tr><td class="q">Cadeia dominial</td><td>Só cobra depois da sua aprovação do valor orçado. Sem aprovação, nada é cobrado.</td></tr>@endif
            </table>
        </div>
    </div>

    <div class="secao g-faq">
        <div class="secao-header">Perguntas frequentes</div>
        <div class="secao-body">
            <div class="q">A visualização serve como certidão?</div>
            <div class="a">Não. Tem o mesmo conteúdo, mas sem assinatura do cartório. Para processo, registro ou negócio, use a Certidão de Inteiro Teor.</div>
            <div class="q">Preciso saber em que cartório está o imóvel?</div>
            <div class="a">Não. A Pesquisa Prévia encontra pelo CPF ou CNPJ e devolve exatamente os dados que a visualização e a certidão pedem.</div>
            <div class="q">Quem paga o cartório?</div>
            <div class="a">Nós, pela nossa conta no RI Digital. Você paga um valor só, pelo saldo pré-pago, e vê o total no orçamento antes.</div>
            <div class="q">Como sei quando a certidão fica pronta?</div>
            <div class="a">A resposta traz a previsão de entrega em horas úteis do cartório. Acompanhe pelo protocolo ou cadastre um webhook.</div>
            <div class="q">O documento expira?</div>
            <div class="a">Não no nosso link. O PDF fica arquivado e pode ser baixado de novo sem custo.</div>
        </div>
    </div>

    {{-- 8. Como contratar. --}}
    <div class="secao" style="page-break-before:always;">
        <div class="secao-header">Como contratar</div>
        <div class="secao-body">
            @if($comPrecos)
            <table class="g-opcoes"><tr>
                <td style="border-right:8px solid #fff;">
                    <div class="t">Avulso</div>
                    <div class="v">sem mensalidade</div>
                    <div class="x">Paga a taxa avulsa por pedido, mais emolumento e execução. A equipe libera a API na sua conta e você recarrega o saldo quando precisar.</div>
                </td>
                <td class="dest">
                    <div class="t">Integrador</div>
                    <div class="v">{{ $reais($integrador['mensal']) }}/mês</div>
                    <div class="x">Taxas de cartório reduzidas em todos os pedidos, com a execução incluída. Compensa a partir de poucos pedidos por mês.</div>
                </td>
            </tr></table>
            @else
            <p class="g-p">A API é liberada pela equipe comercial. Condições, prazos de teste e preços: {{ $email }}.</p>
            @endif
            <table class="g-regra" style="margin-top:8px;">
                <tr><td class="q">Documentação completa</td><td>{{ $base }}/guia e {{ $base }}/docs</td></tr>
                <tr><td class="q">Contato</td><td>{{ $email }}</td></tr>
            </table>
        </div>
    </div>

@endsection
