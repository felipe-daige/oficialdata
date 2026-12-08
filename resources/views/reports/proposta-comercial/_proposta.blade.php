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
    <p class="port-p"><b>API:</b> integração com o seu sistema, com o mesmo saldo e a mesma cota da assinatura. {{ \App\Support\Planos\EscadaPlanos::cotaDiaria() ? 'Uma consulta da cota pela API gasta a cota como na tela;' : 'Uma consulta ordinária pela API gasta a cota como na tela;' }} fora dela, é cobrada no saldo. A Parte 2 deste documento traz todas as consultas por API.</p>

    <div class="port-page"></div>
    <div class="port-kicker">ASSINATURAS</div>
    <h1 class="port-title" id="juridicos">Planos jurídicos.</h1>
    <p class="port-lead">{{ \App\Support\Planos\EscadaPlanos::cotaDiaria() ? 'Uma cota de consultas por dia, com certidões. Mais capacidade conforme sua operação cresce.' : 'Uma cota para consultas e certidões ordinárias. Mais capacidade conforme sua operação cresce.' }}</p>
    @include('reports.proposta-comercial._cards', ['familia' => 'juridico'])

    <div class="port-page"></div>
    <div class="port-kicker">ASSINATURAS</div>
    <h1 class="port-title" id="empresarial">Empresarial.</h1>
    <p class="port-lead">Capacidade para uma operação maior, com equipe e arquivos ilimitados.</p>
    @include('reports.proposta-comercial._cards', ['familia' => 'empresarial'])
    <div class="port-box"><h3>Consultas e acompanhamento</h3><p>Uma cota de {{ $empresarial['consultas'] }} {{ \App\Support\Planos\EscadaPlanos::cotaDiaria() ? 'consultas' : 'consultas ordinárias' }} por mês, compartilhada entre consultas e certidões. Acompanhamento de {{ $empresarial['oabs'] }} OABs e {{ $empresarial['partes'] }} combinações de partes por semana, nos destinos elegíveis.</p></div>
    <div class="port-box"><h3>Equipe, arquivos e relatórios</h3><p>Usuários e armazenamento ilimitados. Inclui {{ $empresarial['essencial'] }} relatório Essencial e {{ $empresarial['completo'] }} Completo por ciclo; demais relatórios elegíveis com {{ $empresarial['desconto_relatorios'] }}% de desconto, respeitados os pisos.</p></div>

    <div class="port-page"></div>
    <div class="port-kicker">ASSINATURAS</div>
    <h1 class="port-title" id="comparativo">Compare os limites.</h1>
    <p class="port-lead">Dos primeiros passos à operação empresarial, com as condições de cada plano.</p>
    <table class="table port-table"><thead><tr>
        <th style="width:25%;">Plano / mês</th><th style="width:15%;">{{ \App\Support\Planos\EscadaPlanos::cotaDiaria() ? 'Consultas/dia' : 'Ordinárias' }}</th><th style="width:11%;">OABs</th><th style="width:14%;">Partes¹</th><th style="width:19%;">Relatórios²</th><th style="width:16%;">Desconto³</th>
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
            <td>{{ $topo['consultas'] }}@if(\App\Support\Planos\EscadaPlanos::cotaDiaria())<br><span class="port-note">por mês</span>@endif</td><td>{{ $topo['oabs'] }}</td><td>{{ $topo['partes'] }}</td><td>{{ $topo['essencial'] }} Essencial<br>{{ $topo['completo'] }} Completo</td><td>Condição própria⁴</td></tr>
    </tbody></table>
    <p class="port-note">¹ Combinação = cliente × tribunal × grau; verificação semanal, apenas nos destinos elegíveis.<br>² Por ciclo, uma UF e sem adicionais. Não cobre emolumentos nem extras.<br>³ Extras elegíveis, excedentes e relatórios adicionais, respeitados os pisos e regras da fonte.<br>⁴ Empresarial: extras a custo + {{ $reais(($topo['extraordinarias_margem_centavos'] ?? 10) / 100) }} + impostos; demais relatórios com {{ $topo['desconto_relatorios'] }}% de desconto.</p>
    <div class="port-box port-gold"><h3>Uma fonte × um alvo = uma consulta</h3>@if(\App\Support\Planos\EscadaPlanos::cotaDiaria())<p>Três fontes da cota para um comprador e as mesmas três para o vendedor usam seis unidades da cota do dia. Fontes públicas gratuitas permanecem gratuitas. Pedidos de cartório não consomem a cota de consultas: pagam o emolumento mais a taxa do plano, {{ \App\Support\Consultas\PrecoOnr::textoTaxasNaCota() }} (pesquisa prévia, visualização e inteiro teor); no Escritório e no Comercial, alguns atos por dia saem sem taxa.</p>@else<p>Três fontes ordinárias para um comprador e as mesmas três para o vendedor usam seis unidades. Fontes públicas gratuitas permanecem gratuitas. Pedidos de cartório são extraordinários e não consomem a cota do plano: pagam o emolumento mais a taxa do plano, que com assinatura cai para {{ \App\Support\Consultas\PrecoOnr::textoTaxasNaCota() }} (pesquisa prévia, visualização e inteiro teor).</p>@endif</div>

    <div class="port-page"></div>
    <div class="port-kicker">INVESTIGAÇÃO</div>
    <h1 class="port-title" id="investigativos">Encontre pessoas.<br>Conecte informações.</h1>
    <p class="port-lead">Planos próprios para localização e consultas de crédito, com a ferramenta de investigação para organizar a pesquisa.</p>
    @include('reports.proposta-comercial._cards', ['familia' => 'investigativo'])

    <div class="port-page"></div>
    <div class="port-kicker">INVESTIGAÇÃO</div>
    <h1 class="port-title" id="investigacao-condicoes">As condições de cada plano.</h1>
    <p class="port-lead">Localização, crédito e equipe em um comparativo direto.</p>
    <table class="table port-table"><thead><tr><th style="width:25%;">Plano</th><th style="width:18%;">Mensal</th><th style="width:23%;">Localizações</th><th style="width:16%;">Crédito / mês</th><th style="width:18%;">Desconto</th></tr></thead><tbody>
        @foreach($investigativos as $p)
            <tr><td class="semi">{{ $p['nome'] }}</td><td class="port-money">{{ $reais($p['mensal']) }}</td><td>{{ ($p['caps']['localizacao_ilimitada'] ?? false) ? 'Ilimitadas¹' : ($p['caps']['localizacao_inclusas_mes'] ?? 0).'/mês' }}</td><td>{{ $p['caps']['credito_inclusas_mes'] ?? 0 }}</td><td>{{ $p['caps']['desconto_relatorios_pct'] ?? 0 }}%</td></tr>
        @endforeach
    </tbody></table>
    <p class="port-note">¹ Uso justo de {{ collect($investigativos)->firstWhere('codigo', 'investigacao_ilimitado')['caps']['localizacao_teto_dia'] ?? '-' }} localizações por dia, compartilhadas pela conta; a janela renova à meia-noite de São Paulo.</p>
    <h2 class="port-h">O que entra na localização</h2>
    <p class="port-p">Localizações nos serviços elegíveis e habilitados na conta, conforme os dados e requisitos de cada pesquisa. As cotas são compartilhadas entre a tela de consultas e a investigação.</p>
    <div class="port-box"><h3>Equipe e contratação anual</h3>
        @foreach($investigativos as $p)<p style="margin-bottom:5px;"><b>{{ $p['nome'] }}:</b> {{ $p['assentos'] }} {{ (string) $p['assentos'] === '1' ? 'usuário' : 'usuários' }}, {{ $reais($p['anual']) }} por ano.</p>@endforeach
    </div>
    <p class="port-p">O percentual de cada plano vale para extras elegíveis e relatórios adicionais, com os pisos e repasses aplicáveis. As consultas de crédito incluídas são uma cota de consultas; não representam saldo em reais.</p>
    <p class="port-note">Base do Gratuito: {{ \App\Support\Planos\EscadaPlanos::cotaDiaria() ? 'sem cota de consultas' : 'sem cota jurídica de ordinárias' }} e sem saldo mensal incluído. A pesquisa e o uso dos dados devem respeitar a finalidade declarada.</p>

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
        <h1 class="port-title" id="parceria">Uma parceria.<br>Duas opções exclusivas.</h1>
        <p class="port-lead">Condições apresentadas ao Brasil Salomão, reunidas para comparação. A escolha e a ativação seguem o acordo da conta.</p>
        @include('reports.proposta-comercial._cards', ['familia' => 'parceria'])
        <div class="port-page"></div>
        <div class="port-kicker">BRASIL SALOMÃO</div>
        <h1 class="port-title">Condições em detalhe.</h1>
        <p class="port-lead">Duas propostas para o escritório, com benefícios e limites lado a lado.</p>
        <table class="table port-table"><thead><tr><th style="width:40%;">Benefício</th><th style="width:30%;">Escritório Especial</th><th style="width:30%;">Plano Parceiro</th></tr></thead><tbody>
            <tr><td>Mensalidade</td><td class="port-money">{{ $reais($especial['mensalidade']) }}</td><td class="port-money">{{ $reais($parceiro['mensalidade']) }}</td></tr>
            <tr><td>Ordinárias / mês</td><td>{{ $especial['consultas'] }}</td><td>{{ $parceiro['consultas'] }}</td></tr>
            <tr><td>OABs</td><td>{{ $especial['oabs'] }}</td><td>{{ $parceiro['oabs'] }}</td></tr>
            <tr><td>Partes, semanal</td><td>{{ $especial['partes'] }} combinações</td><td>{{ $parceiro['partes'] }} combinações</td></tr>
            <tr><td>Relatórios / mês</td><td>À parte</td><td>{{ $parceiro['essencial'] }} Essencial + {{ $parceiro['completo'] }} Completo</td></tr>
            <tr><td>Extras e excedentes</td><td>{{ $especial['desconto_extras'] }}% de desconto</td><td>Custo + {{ $reais($parceiro['extraordinarias_margem_centavos'] / 100) }} + impostos</td></tr>
            <tr><td>Relatórios adicionais</td><td>{{ $especial['desconto_relatorios'] }}% de desconto</td><td>{{ $parceiro['desconto_relatorios'] }}% de desconto</td></tr>
            <tr><td>Usuários</td><td>Ilimitados</td><td>Ilimitados</td></tr>
            <tr><td>Cálculos judiciais e tributários</td><td>Ilimitados</td><td>Ilimitados</td></tr>
            <tr><td>Emolumentos</td><td>Repasse a preço de custo</td><td>Repasse a preço de custo</td></tr>
        </tbody></table>
        <div class="port-box port-gold"><h3>O Empresarial, em uma condição de parceria</h3><p>O Parceiro reúne as mesmas cotas do Empresarial de {{ $reais($empresarial['mensalidade']) }}/mês, por {{ $reais($parceiro['mensalidade']) }}/mês. Diferença de {{ $reais($empresarial['mensalidade'] - $parceiro['mensalidade']) }} por mês.</p></div>
        <p class="port-note">Escritório Especial: alternativa comercial apresentada, sem contratação automática. Descontos respeitam os pisos; relatórios incluídos cobrem uma UF, sem adicionais. API e condições por fonte dependem da liberação e do acordo vigente. Esta edição não altera assinatura, prazo ou cobrança.</p>
    @endif
