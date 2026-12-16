{{-- Parte 1 da proposta comercial: plataforma, planos jurídicos e Empresarial, investigação,
     relatórios e equipe, e as condições do Brasil Salomão quando a edição é dele. Veio do antigo
     portfólio comercial (até 28/11/2026), sem as seções de API, cartório e inventário de fontes: a
     API é a Parte 2 (Guia das APIs) e a lista de fontes é o Catálogo de consultas. Dados de
     `PropostaComercialPdf::dados()`; nenhum número digitado aqui. --}}
@php $topo = $empresarial; @endphp

    @if($comBrasilSalomao)
        <div class="port-page"></div>
        @include('reports.proposta-comercial._parceria-resumo')
    @endif

    <div class="port-page"></div>
    <div class="port-kicker">PARTE 1 · PROPOSTA COMERCIAL</div>
    <h1 class="port-title" id="visao">Uma plataforma.<br>Três formas de trabalhar.</h1>
    <p class="port-lead">Conecte informações cadastrais, fiscais, judiciais e patrimoniais à sua rotina.</p>
    <div class="port-box"><h3>Advocacia</h3><p>Consulte processos e certidões, acompanhe publicações por OAB, monitore partes nos destinos elegíveis e organize relações entre pessoas, empresas e bens.</p></div>
    <div class="port-box"><h3>Imobiliárias</h3><p>Pesquise as partes de uma negociação, localize registros de imóveis, consulte matrículas e solicite certidões conforme a cobertura de cada cartório.</p></div>
    <div class="port-box"><h3>Contabilidade</h3><p>Importe SPED e XML, organize documentos fiscais, consulte cadastros e regularidade e use os painéis para analisar clientes e participantes.</p></div>
    <h2 class="port-h">Você escolhe como acessar</h2>
    <p class="port-p"><b>Plataforma web:</b> operação pela tela, com saldo em reais, consultas avulsas e benefícios de assinatura.</p>
    <p class="port-p"><b>API:</b> integração com o seu sistema, com o mesmo saldo e a mesma cota da assinatura. Uma consulta da cota pela API gasta a cota como na tela; fora dela, é cobrada no saldo. A Parte 2 deste documento traz todas as consultas por API.</p>

    <div class="port-page"></div>
    <div class="port-kicker">ASSINATURAS</div>
    <h1 class="port-title" id="juridicos">Planos jurídicos.</h1>
    <p class="port-lead">Uma cota de consultas por dia, com certidões. Mais capacidade conforme sua operação cresce.</p>
    @include('reports.proposta-comercial._cards', ['familia' => 'juridico'])

    <div class="port-page"></div>
    <div class="port-kicker">ASSINATURAS</div>
    <h1 class="port-title" id="empresarial">Empresarial.</h1>
    <p class="port-lead">Capacidade para uma operação maior, com equipe e arquivos ilimitados.</p>
    @include('reports.proposta-comercial._cards', ['familia' => 'empresarial'])
    <div class="port-box"><h3>Consultas e acompanhamento</h3><p>Uma cota de {{ $empresarial['consultas'] }} consultas por mês, compartilhada entre consultas e certidões. Acompanhamento de {{ $empresarial['oabs'] }} OABs e {{ $empresarial['partes'] }} combinações de partes por semana, nos destinos elegíveis.</p></div>
    <div class="port-box"><h3>Equipe, arquivos e relatórios</h3><p>Usuários e armazenamento ilimitados. Inclui {{ $empresarial['essencial'] }} relatório Essencial e {{ $empresarial['completo'] }} Completo por ciclo; demais relatórios elegíveis com {{ $empresarial['desconto_relatorios'] }}% de desconto, respeitados os pisos.</p></div>

    <div class="port-page"></div>
    <div class="port-kicker">ASSINATURAS</div>
    <h1 class="port-title" id="comparativo">Compare os limites.</h1>
    <p class="port-lead">Dos primeiros passos à operação empresarial, com as condições de cada plano.</p>
    <table class="table port-table"><thead><tr>
        <th style="width:25%;">Plano / mês</th><th style="width:15%;">Consultas/dia</th><th style="width:11%;">OABs</th><th style="width:14%;">Partes¹</th><th style="width:19%;">Relatórios²</th><th style="width:16%;">Desconto³</th>
    </tr></thead><tbody>
        @foreach($juridicos as $p)
            <tr><td><span class="semi">{{ $p['nome'] }}</span><br><span class="port-money">{{ $reais($p['mensal']) }}</span></td>
                <td>{{ \App\Support\Planos\EscadaPlanos::diaria((array) $p['caps']) ? $p['caps']['consultas_inclusas_dia'] : ($p['caps']['consultas_inclusas_mes'] ?? '-') }}</td>
                <td>{{ $p['caps']['oabs_monitoradas'] ?? '-' }}@if($p['codigo'] === 'free')<br><span class="port-note">alertas</span>@endif</td>
                <td>{{ $p['caps']['partes_inclusas'] ?? '-' }}</td>
                <td>{{ ($p['caps']['relatorios_essencial_inclusos_mes'] ?? 0) > 0 ? $p['caps']['relatorios_essencial_inclusos_mes'].' Essencial' : '-' }}</td>
                <td>{{ isset($p['caps']['desconto_relatorios_pct']) ? $p['caps']['desconto_relatorios_pct'].'%' : 'Tabela' }}</td></tr>
        @endforeach
        <tr><td><span class="semi">Empresarial</span><br><span class="port-money">{{ $reais($topo['mensalidade']) }}</span><br><span class="port-note">Sob consulta</span></td>
            <td>{{ $topo['consultas'] }}<br><span class="port-note">por mês</span></td><td>{{ $topo['oabs'] }}</td><td>{{ $topo['partes'] }}</td><td>{{ $topo['essencial'] }} Essencial<br>{{ $topo['completo'] }} Completo</td><td>Condição própria⁴</td></tr>
    </tbody></table>
    <p class="port-note">¹ Combinação = cliente × tribunal × grau; verificação semanal, apenas nos destinos elegíveis.<br>² Por ciclo, uma UF e sem adicionais. Não cobre emolumentos nem extras.<br>³ Extras elegíveis, excedentes e relatórios adicionais, respeitados os pisos e regras da fonte.<br>⁴ Empresarial: extras a custo + {{ $reais(($topo['extraordinarias_margem_centavos'] ?? 10) / 100) }} + impostos; demais relatórios com {{ $topo['desconto_relatorios'] }}% de desconto.</p>
    <div class="port-box port-gold"><h3>Uma fonte × um alvo = uma consulta</h3><p>Três fontes da cota para um comprador e as mesmas três para o vendedor usam seis unidades da cota do dia. Fontes públicas gratuitas permanecem gratuitas. Pedidos de cartório não consomem a cota de consultas: pagam o emolumento mais a taxa do plano, {{ \App\Support\Consultas\PrecoOnr::textoTaxasNaCota() }} (pesquisa prévia, visualização e inteiro teor); no Escritório e no Comercial, alguns atos por dia saem sem taxa.</p></div>

    <div class="port-page"></div>
    <div class="port-kicker">INVESTIGAÇÃO</div>
    <h1 class="port-title" id="investigativos">Encontre pessoas.<br>Conecte informações.</h1>
    <p class="port-lead">Localizações e consultas de crédito em cotas compartilhadas pela conta.</p>
    @include('reports.proposta-comercial._cards', ['familia' => 'investigativo'])

    <div class="port-page"></div>
    <div class="port-kicker">INVESTIGAÇÃO</div>
    <h1 class="port-title" id="investigacao-condicoes">As condições de cada plano.</h1>
    <p class="port-lead">Localização, crédito e equipe em um comparativo direto.</p>
    <table class="table port-table"><thead><tr><th style="width:24%;">Plano</th><th style="width:13%;">Mensal</th><th style="width:17%;">Localizações</th><th style="width:13%;">Crédito / mês</th><th style="width:20%;">Consultas e taxas de cartório</th><th style="width:13%;">Relatórios</th></tr></thead><tbody>
        @foreach($investigativos as $p)
            <tr><td class="semi">{{ $p['nome'] }}</td><td class="port-money">{{ $reais($p['mensal']) }}</td><td>{{ ($p['caps']['localizacao_ilimitada'] ?? false) ? 'Ilimitadas¹' : (($p['caps']['localizacao_inclusas_dia'] ?? null) ? $p['caps']['localizacao_inclusas_dia'].'/dia' : ($p['caps']['localizacao_inclusas_mes'] ?? 0).'/mês') }}</td><td>{{ $p['caps']['credito_inclusas_mes'] ?? 0 }}</td><td>Até {{ \App\Support\Planos\MatrizPlanos::descontoAvulsa($p['caps']) ?? 0 }}%</td><td>{{ $p['caps']['desconto_relatorios_pct'] ?? 0 }}%</td></tr>
        @endforeach
    </tbody></table>
    <p class="port-note">¹ Uso justo de {{ collect($investigativos)->firstWhere('codigo', 'investigacao_ilimitado')['caps']['localizacao_teto_dia'] ?? '-' }} localizações por dia, compartilhadas pela conta; a janela renova à meia-noite de São Paulo.</p>
    <h2 class="port-h">O que entra na localização</h2>
    <p class="port-p">Localizações nos serviços elegíveis e habilitados na conta, conforme os dados e requisitos de cada pesquisa. As cotas são compartilhadas entre a tela de consultas e a investigação. Também entra a {{ \App\Support\Planos\MatrizPlanos::PREVIA_NA_LOCALIZACAO }}.</p>
    <div class="port-box"><h3>Equipe e contratação anual</h3>
        @foreach($investigativos as $p)<p style="margin-bottom:5px;"><b>{{ $p['nome'] }}:</b> {{ $p['assentos'] }} {{ (string) $p['assentos'] === '1' ? 'usuário' : 'usuários' }}, {{ $reais($p['anual']) }} por ano.</p>@endforeach
    </div>
    <p class="port-p">Descontos sobre consultas fora da cota, taxas de cartório na tela e relatórios, conforme os pisos de cada serviço. Emolumentos à parte.</p>
    <p class="port-note">Base do Gratuito: sem cota de consultas e sem saldo mensal incluído. A pesquisa e o uso dos dados devem respeitar a finalidade declarada.</p>

    <div class="port-page"></div>
    <div class="port-kicker">ENTREGAS E EQUIPE</div>
    <h1 class="port-title" id="relatorios">Da consulta ao relatório.</h1>
    <p class="port-lead">Reúna achados, documentos e lacunas da pesquisa em um material para análise.</p>
    <table class="table port-table port-compact"><thead><tr><th style="width:32%;">Relatório</th><th style="width:18%;">Base avulsa</th><th style="width:50%;">Aplicação</th></tr></thead><tbody>
        @foreach($relatorios as $r)<tr><td class="semi">{{ $r['nome'] }}</td><td class="port-money">{{ $reais($r['preco']) }}</td><td>{{ $r['texto'] }}</td></tr>@endforeach
    </tbody></table>
    <p class="port-note">Preços-base sem desconto. UFs, pessoas e empresas adicionais, pesquisas registrais e emolumentos podem alterar o total. Liberação dos relatórios conforme o produto e a conta; novos formatos podem exigir atendimento assistido.</p>

    <div class="port-page"></div>
    <div class="port-kicker">ENTREGAS E EQUIPE</div>
    <h1 class="port-title" id="armazenamento">Usuários e armazenamento.</h1>
    <p class="port-lead">Os limites de todos os planos, em um só lugar. Os membros compartilham os benefícios e o espaço da conta responsável.</p>
    <table class="table port-table port-compact"><thead><tr><th style="width:54%;">Plano</th><th style="width:22%;">Usuários</th><th style="width:24%;">Arquivos</th></tr></thead><tbody>
        @foreach($limitesArquivos as $p)<tr><td>{{ $p['nome'] }}</td><td>{{ $p['usuarios'] }}</td><td>{{ $p['arquivos'] }}</td></tr>@endforeach
    </tbody></table>
    <p class="port-note">Cálculos judiciais ilimitados nos planos jurídicos pagos; cálculos tributários a partir do Profissional. O acesso à API depende só da liberação da conta pela nossa equipe, com ou sem plano.</p>

    @if($comBrasilSalomao)
        <div class="port-page"></div>
        <div class="port-kicker">CONDIÇÕES RESERVADAS · BRASIL SALOMÃO</div>
        <h1 class="port-title" id="parceria">Uma parceria.<br>O Comercial por menos.</h1>
        <p class="port-lead">O Plano Parceiro é o Comercial, com as mesmas cotas e condições, por {{ $reais($parceiro['mensalidade']) }}/mês. A ativação segue o acordo da conta.</p>
        @include('reports.proposta-comercial._cards', ['familia' => 'parceria'])
        <div class="port-page"></div>
        <div class="port-kicker">BRASIL SALOMÃO</div>
        <h1 class="port-title">Condições em detalhe.</h1>
        <p class="port-lead">O Comercial da vitrine e o Plano Parceiro, lado a lado.</p>
        @php
            $relatoriosParceria = $parceiro['essencial'] > 0 || $parceiro['completo'] > 0
                ? trim(($parceiro['essencial'] > 0 ? $parceiro['essencial'].' Essencial' : '').($parceiro['essencial'] > 0 && $parceiro['completo'] > 0 ? ' + ' : '').($parceiro['completo'] > 0 ? $parceiro['completo'].' Completo' : ''))
                : 'À parte';
            $linhasParceria = [
                'Consultas por dia, certidões incluídas' => $parceiro['consultas_dia'],
                'Atos de cartório por dia sem taxa' => $parceiro['cartorio_dia'] > 0 ? $parceiro['cartorio_dia'] : '-',
                'Além da cota' => $parceiro['alem_da_cota'],
                'OABs' => $parceiro['oabs'],
                'Partes, semanal' => $parceiro['partes'].' combinações',
                'Relatórios / mês' => $relatoriosParceria,
                'Relatórios adicionais' => $parceiro['desconto_relatorios'].'% de desconto',
                'Usuários' => $parceiro['usuarios'],
                'Cálculos judiciais e tributários' => 'Ilimitados',
                'Emolumentos' => 'Repasse a preço de custo',
            ];
        @endphp
        <table class="table port-table"><thead><tr><th style="width:40%;">Benefício</th><th style="width:30%;">Comercial</th><th style="width:30%;">Plano Parceiro</th></tr></thead><tbody>
            <tr><td>Mensalidade</td><td class="port-money">{{ $reais($comercial['mensal']) }}</td><td class="port-money">{{ $reais($parceiro['mensalidade']) }}</td></tr>
            @foreach($linhasParceria as $beneficio => $valor)
                <tr><td>{{ $beneficio }}</td><td>{{ $valor }}</td><td>{{ $valor }}</td></tr>
            @endforeach
        </tbody></table>
        <div class="port-box port-gold"><h3>{{ $parceiro['desconto_parceria'] }}% de desconto de parceria</h3><p>O Comercial custa {{ $reais($comercial['mensal']) }}/mês na vitrine. Na parceria, {{ $reais($parceiro['mensalidade']) }}/mês: {{ $reais($economiaParceria['mensal']) }} a menos por mês e {{ $reais($economiaParceria['doze_meses']) }} em 12 mensalidades.</p></div>
        <p class="port-note">A cota renova à meia-noite de São Paulo e não acumula de um dia para o outro. Descontos respeitam os pisos; relatórios incluídos cobrem uma UF, sem adicionais. API e condições por fonte dependem da liberação e do acordo vigente. Esta edição não altera assinatura, prazo ou cobrança.</p>
    @endif
