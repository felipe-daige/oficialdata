{{-- Guia das APIs de Registro de Imóveis (25/11/2026): material para o integrador ler e repassar.
     Design system de PDFs (`reports.layout`, meia-capa parecer). Dados de
     `App\Services\Api\GuiaCartorioApiPdf`: nenhum número digitado aqui. Com `$comPrecos = false`
     nenhum valor em R$ aparece (cópia para quem revende). Texto lido por cliente: sem travessão.

     Desenho (25/11/2026, 2ª versão): a cadeia em três passos é o único elemento forte; o resto é
     régua e tipografia. Fé pública tem cor própria (verde) em todo o documento. Taxa é FIXA e
     emolumento é ESTIMATIVA (varia por cartório): a página de preço separa os dois, e a tabela por
     estado é rotulada como estimativa. A execução não é citada (Felipe, 25/11/2026). --}}
@extends('reports.layout')

@php
    $reais = fn ($valor) => 'R$ '.number_format((float) $valor, 2, ',', '.');
    // Mensalidade como no site: "R$ 97", sem ",00".
    $reaisCurto = fn ($valor) => fmod((float) $valor, 1.0) === 0.0 ? 'R$ '.number_format((float) $valor, 0, ',', '.') : $reais($valor);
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
        'Serviços' => count($servicos).' serviços de cartório',
        'Cobertura' => $ufsAtendidas.' estados',
        'Documentação' => $base.'/guia',
        'Contato' => $email,
    ]);
    // Cor de fé pública, usada no diagrama, nos serviços e na tabela.
    $verde = '#165b3a';
@endphp

@section('titulo', 'Guia das APIs de Registro de Imóveis')
@section('rodape_emissor', 'OficialData')

{{-- Rodapé de UMA linha com o contato: o guia é repassado, e cada folha precisa dizer com quem
     falar. O "N / total" continua desenhado pelo script do `_footer`. --}}
@section('rodape_conteudo')
    @include('api_docs.partials.guia._rodape')
@endsection

{{-- Cabeçalho do padrão, sem a hora de geração: em material comercial ela faz o guia parecer
     relatório interno, e a data já está na capa. --}}
@section('cabecalho')
    @include('api_docs.partials.guia._cabecalho', ['tituloGuia' => 'Guia das APIs de Registro de Imóveis'])
@endsection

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
@include('api_docs.partials.guia._estilos')
@endpush

@section('conteudo')

    {{-- Como funciona: a cadeia é o elemento forte do documento. --}}
    <h1 class="g-h1">Do CPF ao documento do imóvel, sem sair do seu sistema.</h1>
    <p class="g-lead">A OficialData liga o seu sistema aos cartórios de registro de imóveis do Brasil, pelo RI Digital, o serviço eletrônico oficial dos registradores. Você envia os dados por API; nós fazemos o pedido no cartório, pagamos o emolumento, acompanhamos até o documento sair e o guardamos para você baixar quando quiser.</p>

    @include('api_docs.partials.guia._cadeia')

    <div class="g-secao" style="margin-top:20px;">
        <h2 class="g-h2">O que você ganha</h2>
        <div class="g-regua"></div>
        <table class="g-ganhos">
            <tr><td class="q">Uma integração, todos os cartórios</td><td>O mesmo formato de pedido e de resposta em {{ $ufsAtendidas }} estados, sem cadastro em cada portal.</td></tr>
            <tr><td class="q">Preço antes de pedir</td><td>O orçamento da API é gratuito e mostra o valor exato antes de qualquer cobrança.</td></tr>
            <tr><td class="q">Documento guardado</td><td>O PDF fica arquivado conosco e é baixado pelo nosso link, que não expira.</td></tr>
            <tr><td class="q">Aviso quando termina</td><td>Acompanhe pelo protocolo ou receba um webhook quando o documento estiver pronto.</td></tr>
        </table>
    </div>

    {{-- Serviços. Régua verde = fé pública. --}}
    <div class="g-secao" style="page-break-before:always;">
        <h2 class="g-h2">Os serviços</h2>
        <div class="g-regua"></div>

        @isset($servicos['pesquisa_previa_bens'])
        <div class="g-serv">
            <table class="g-serv-cab"><tr><td class="g-serv-nome">{{ $servicos['pesquisa_previa_bens']['nome'] }}</td><td class="g-marca">Busca por CPF ou CNPJ</td></tr></table>
            <p class="g-serv-desc">Procura o CPF ou CNPJ nos cartórios de registro de imóveis de um estado e lista as matrículas em que ele aparece.</p>
            <table class="g-fatos">
                <tr><td class="r">Você informa</td><td>CPF ou CNPJ e o estado. Cada pedido pesquisa um estado.</td></tr>
                <tr><td class="r">Você recebe</td><td>Cartório, município e matrícula de cada ocorrência, e quais cartórios responderam.</td></tr>
                <tr><td class="r">Prazo</td><td>{{ $prazoPrevia }}</td></tr>
                <tr><td class="r">Atenção</td><td>Aparecer numa matrícula não prova propriedade atual: confirme na visualização ou na certidão.</td></tr>
            </table>
        </div>
        @endisset

        @isset($servicos['registradores_matricula'])
        <div class="g-serv">
            <table class="g-serv-cab"><tr><td class="g-serv-nome">{{ $servicos['registradores_matricula']['nome'] }}</td><td class="g-marca">Sem fé pública</td></tr></table>
            <p class="g-serv-desc">O conteúdo da matrícula direto do cartório: titular, área, confrontações, ônus, penhoras, hipotecas e a sequência de atos.</p>
            <table class="g-fatos">
                <tr><td class="r">Você informa</td><td>Matrícula e cartório (número do registro, município e estado, ou o CNS), mais o CPF ou CNPJ de quem consulta.</td></tr>
                <tr><td class="r">Você recebe</td><td>O PDF da matrícula emitido pelo sistema do cartório.</td></tr>
                <tr><td class="r">Prazo</td><td>Minutos.</td></tr>
                <tr><td class="r">Uso</td><td>Análise, due diligence e decisão interna. Não substitui a certidão.</td></tr>
            </table>
        </div>
        @endisset

        @isset($servicos['registradores_certidao'])
        <div class="g-serv fe">
            <table class="g-serv-cab"><tr><td class="g-serv-nome">{{ $servicos['registradores_certidao']['nome'] }}</td><td class="g-marca fe">Com fé pública</td></tr></table>
            <p class="g-serv-desc">A certidão da matrícula assinada digitalmente pelo oficial do registro. Aceita para instruir processo, registrar ato e fechar negócio.</p>
            <table class="g-fatos">
                <tr><td class="r">Você informa</td><td>Os mesmos dados da visualização.</td></tr>
                <tr><td class="r">Você recebe</td><td>O PDF oficial assinado e a previsão de entrega já calculada.</td></tr>
                <tr><td class="r">Prazo</td><td>Cerca de 4 horas úteis do cartório (09h às 16h, de segunda a sexta). Pedido de sexta à tarde sai na segunda.</td></tr>
            </table>
        </div>
        @endisset

        @if($temCadeia)
        <div class="g-serv fe">
            <table class="g-serv-cab"><tr><td class="g-serv-nome">{{ $servicos['registradores_cadeia_dominial']['nome'] }}</td><td class="g-marca @if($servicos['registradores_cadeia_dominial']['beta']) beta @else fe @endif">@if($servicos['registradores_cadeia_dominial']['beta'])Com fé pública, em beta @else Com fé pública @endif</td></tr></table>
            <p class="g-serv-desc">A sequência de proprietários e transmissões do imóvel, certificada pelo cartório.</p>
            <table class="g-fatos">
                <tr><td class="r">Como funciona</td><td>O pedido é gratuito. O cartório analisa e informa o valor, em geral em até 3 dias úteis; você aprova pela API e só então é cobrado.</td></tr>
                <tr><td class="r">Prazo</td><td>Até 5 dias úteis depois da aprovação.</td></tr>
                <tr><td class="r">Atenção</td><td>Nem todo cartório oferece este tipo: nesse caso o pedido é cancelado sem custo.</td></tr>
            </table>
        </div>
        @endif

        @if($leitura['ativa'])
        <div class="g-serv">
            <table class="g-serv-cab"><tr><td class="g-serv-nome">Leitura da matrícula por IA</td><td class="g-marca">Opcional</td></tr></table>
            <p class="g-serv-desc">Transforma o PDF da matrícula ou do inteiro teor, que é uma imagem, em dados estruturados: imóvel, proprietário atual, cadeia de proprietários, ônus vigentes e cancelados e alertas.</p>
            <table class="g-fatos">
                <tr><td class="r">Quando</td><td>Depois que a visualização ou a certidão foi entregue, sobre o mesmo protocolo. Só é feita se você pedir.</td></tr>
            </table>
        </div>
        @endif
    </div>

    {{-- Preço: o que é fixo e o que varia. Some na versão sem preços. --}}
    @if($comPrecos)
    <div class="g-secao" style="page-break-before:always;">
        <h2 class="g-h2">Quanto custa</h2>
        <div class="g-regua"></div>

        <table class="g-formula"><tr>
            <td style="width:36%;"><div class="termo">Emolumento do cartório</div><div class="sub">Valor oficial, repassado sem acréscimo.</div></td>
            <td class="op">+</td>
            <td style="width:25%;"><div class="termo">Taxa do serviço</div><div class="sub">Fixa por pedido.</div></td>
            <td class="op">=</td>
            <td style="width:25%;"><div class="termo">Preço</div><div class="sub">Mostrado no orçamento, antes de cobrar.</div></td>
        </tr></table>

        <table class="g-fixo"><tr>
            <td style="background-color:#eef6f1; border-right:8px solid #ffffff;">
                <div class="t" style="color:#165b3a;">O que é fixo</div>
                A taxa do serviço, a mensalidade do Integrador e a leitura por IA. Os valores desta página são exatos.
            </td>
            <td style="background-color:#fdf5e6;">
                <div class="t" style="color:#9a5b00;">O que varia</div>
                O emolumento. Cada cartório cobra o seu, pela tabela do estado, e a tabela muda com o tempo. Por isso os valores por estado da página seguinte são estimativas.
            </td>
        </tr></table>

        <table class="g-taxas">
            <thead><tr>
                <th style="width:44%;"><div class="p" style="font-size:10.5pt;">Taxa fixa por pedido</div><div class="m">mais o emolumento do cartório</div></th>
                <th style="width:28%;"><div class="p">Avulso</div><div class="m">sem mensalidade</div></th>
                <th class="ofer" style="width:28%;"><div class="p">Integrador</div><div class="m">{{ $reaisCurto($integrador['mensal']) }} por mês</div></th>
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
                        <td>{{ $reais($taxas['registradores_cadeia_dominial'] ?? 0) }}</td>
                        <td class="ofer">{{ $reais($integrador['taxas']['registradores_cadeia_dominial'] ?? 0) }}</td>
                    </tr>
                @endif
                @if($leitura['ativa'])
                    <tr>
                        <td><span class="semi">Leitura da matrícula por IA</span><div class="d">opcional, sem emolumento</div></td>
                        <td>{{ $reais($leitura['avulso']) }}</td>
                        <td class="ofer">{{ $reais($leitura['assinante']) }}</td>
                    </tr>
                @endif
            </tbody>
        </table>
        <p class="g-nota">No Integrador a taxa fica {{ $integrador['desconto_minimo'] }}% ou mais abaixo do avulso. Os pedidos usam saldo pré-pago; a mensalidade não vira saldo. Contas com plano ou acordo próprio veem a sua condição no orçamento.</p>

        <h2 class="g-h2" style="margin-top:12px;">Como contratar</h2>
        <div class="g-regua"></div>
        <table class="g-opcoes"><tr>
            <td style="border-right:8px solid #ffffff;">
                <div class="t">Avulso</div>
                <div class="v">Sem mensalidade</div>
                <div class="x">Paga a taxa avulsa por pedido, mais o emolumento do cartório. A equipe libera a API na sua conta e você recarrega o saldo quando precisar.</div>
            </td>
            <td class="dest">
                <div class="t">Integrador</div>
                <div class="v">{{ $reaisCurto($integrador['mensal']) }} por mês</div>
                <div class="x">Taxa de cartório reduzida em todos os pedidos. Compensa a partir de poucos pedidos por mês.</div>
            </td>
        </tr></table>
    </div>
    @endif

    {{-- Cobertura. Com preço: estimativa pelo menor emolumento; sem preço: atende ou não. --}}
    @include('api_docs.partials.guia._cobertura-uf')

    {{-- Integração. Os passos são uma sequência real, por isso numerados. --}}
    <div class="g-secao" style="page-break-before:always;">
        <h2 class="g-h2">Como integrar</h2>
        <div class="g-regua"></div>
        <table class="g-passo">
            <tr><td class="n">1</td><td><span class="semi">Crie o token</span> na sua conta, em API, com acesso só aos serviços que vai usar. Guarde-o no servidor da sua aplicação; ele vai no cabeçalho <span class="g-code">Authorization: Bearer</span>.</td></tr>
            <tr><td class="n">2</td><td><span class="semi">Peça o orçamento</span>: <span class="g-code">POST /v1/orcamento/{serviço}</span>. Mostra disponibilidade e preço exato, sem cobrar.</td></tr>
            <tr><td class="n">3</td><td><span class="semi">Faça o pedido</span>: <span class="g-code">POST /v1/consultas/{serviço}</span>. A resposta traz o protocolo.</td></tr>
            <tr><td class="n">4</td><td><span class="semi">Acompanhe</span>: <span class="g-code">GET /v1/consultas/{protocolo}</span> a cada 10 segundos, ou receba o webhook. Acompanhar não cobra.</td></tr>
            <tr><td class="n">5</td><td><span class="semi">Baixe o documento</span>: <span class="g-code">GET /v1/consultas/{protocolo}/documento</span>, pelo nosso link, que não expira.@if($leitura['ativa']) Para os dados estruturados, <span class="g-code">POST /v1/consultas/{protocolo}/leitura</span>.@endif</td></tr>
        </table>

        <p class="g-p" style="margin-top:12px;"><span class="semi">Exemplo de pedido</span>, Visualização de Matrícula:</p>
<div class="g-bloco-code">curl -X POST https://{{ $base }}/v1/consultas/visualizacao-matricula \
  -H "Authorization: Bearer SEU_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"cpf_cnpj": "CPF ou CNPJ de quem consulta",
       "imovel_matricula": "21916", "imovel_cartorio": 1,
       "imovel_municipio": "Taquaritinga", "imovel_uf": "SP",
       "imovel_finalidade": 2}'</div>
        <p class="g-nota">O município é o do cartório, não o do imóvel. A finalidade é uma declaração exigida pelo cartório. Os demais serviços seguem o mesmo padrão; campos, respostas e códigos de cada um estão em {{ $base }}/docs.</p>

        <p class="g-nota">Limites: {{ $limites['por_token'] }} requisições por minuto por token e {{ $limites['em_voo_conta'] }} consultas em andamento ao mesmo tempo por conta. Acima disso a API responde HTTP 429, sem cobrar; repita depois do tempo indicado.</p>
    </div>

    {{-- Cobrança e dúvidas. --}}
    <div class="g-secao" style="page-break-before:always;">
        <h2 class="g-h2">Quando cobra e quando não cobra</h2>
        <div class="g-regua"></div>
        <table class="g-regra">
            <tr><td class="q">Orçamento e acompanhamento</td><td>Nunca cobram.</td></tr>
            <tr><td class="q">Pedido recusado antes do cartório</td><td>Dados inválidos, estado sem cobertura ou falta de saldo: a API recusa na hora, sem cobrança.</td></tr>
            <tr><td class="q">Falha antes do ato no cartório</td><td>O valor volta ao saldo automaticamente.</td></tr>
            <tr><td class="q">Ato feito no cartório</td><td>É definitivo: o cartório não devolve emolumento de ato emitido.</td></tr>
            <tr><td class="q">Mesma matrícula de novo</td><td>Pedido igual em menos de {{ $limites['janela_matricula_dias'] }} dias é barrado, para você não pagar duas vezes. Use o documento já entregue.</td></tr>
            <tr><td class="q">Matrícula igual ao CPF ou CNPJ</td><td>Recusada sem cobrança: costuma ser campo trocado no seu sistema.</td></tr>
            @if($temCadeia)<tr><td class="q">Cadeia dominial</td><td>Só cobra depois da sua aprovação do valor orçado. Sem aprovação, nada é cobrado.</td></tr>@endif
        </table>
    </div>

    <div class="g-secao g-faq">
        <h2 class="g-h2">Perguntas frequentes</h2>
        <div class="g-regua"></div>
        <div class="q">A visualização serve como certidão?</div>
        <div class="a">Não. Tem o mesmo conteúdo, mas sem assinatura do cartório. Para processo, registro ou negócio, use a Certidão de Inteiro Teor.</div>
        <div class="q">Preciso saber em que cartório está o imóvel?</div>
        <div class="a">Não. A Pesquisa Prévia encontra pelo CPF ou CNPJ e devolve exatamente os dados que a visualização e a certidão pedem.</div>
        <div class="q">Quem paga o cartório?</div>
        <div class="a">Nós, pela nossa conta no RI Digital. Você paga um valor só, pelo saldo pré-pago, e vê o total no orçamento antes.</div>
        <div class="q">Por que o preço de um cartório é diferente do outro?</div>
        <div class="a">Porque o emolumento é do cartório e segue a tabela do estado. A nossa taxa é a mesma em todos.</div>
    </div>

    {{-- Fecho: segue o FAQ, sem página própria. --}}
    <div class="g-secao" style="page-break-inside:avoid;">
        @include('api_docs.partials.guia._contato')
    </div>

@endsection
