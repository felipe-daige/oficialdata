@push('structured-data')
@include('landing_page.partials.breadcrumb-schema', [
    'trail' => [
        ['name' => 'Início', 'url' => \App\Support\Marca::url('/')],
        ['name' => 'Sobre a OficialData', 'url' => \App\Support\Marca::url('/sobre')],
    ],
])
<script type="application/ld+json">
{!! json_encode([
    '@@context' => 'https://schema.org',
    '@type' => 'AboutPage',
    '@id' => \App\Support\Marca::url('/sobre#webpage'),
    'url' => \App\Support\Marca::url('/sobre'),
    'name' => 'Sobre a OficialData',
    'inLanguage' => 'pt-BR',
    'isPartOf' => ['@id' => \App\Support\Marca::url('/#website')],
    'mainEntity' => ['@id' => \App\Support\Marca::url('/#organization')],
    'about' => [
        '@type' => 'SoftwareApplication',
        '@id' => \App\Support\Marca::url('/#software'),
        'name' => \App\Support\Marca::nome(),
        'url' => \App\Support\Marca::url('/'),
        'applicationCategory' => 'BusinessApplication',
        'operatingSystem' => 'Web',
        'description' => 'Consultas de CPF/CNPJ, investigação, monitoramento processual, cálculos judiciais, relatórios e organização do escritório no Brasil.',
        'publisher' => ['@id' => \App\Support\Marca::url('/#organization')],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}
</script>
@endpush

<style>
    .od-about { max-width: 960px; margin: auto; padding: 64px 24px; color: var(--public-text, #172d48); }
    .od-about h1 { font-family: var(--font-sans, Inter, sans-serif); font-size: clamp(2rem, 5vw, 3.5rem); line-height: 1.15; margin: 16px 0 24px; }
    .od-about h2 { font-size: 1.5rem; font-weight: 700; margin: 0 0 16px; }
    .od-about h3 { font-size: 1.15rem; font-weight: 700; margin: 24px 0 8px; }
    .od-about p, .od-about li { font-size: 1.05rem; line-height: 1.8; margin-bottom: 16px; }
    .od-about section { padding: 32px 0; border-top: 1px solid var(--public-border, #dbe3ec); }
    .od-about a:not(.btn-cta) { color: var(--public-link, #1e4fa0); text-decoration: underline; text-underline-offset: 4px; overflow-wrap: anywhere; }
    .od-about a:focus-visible { outline: 2px solid var(--public-link, #1e4fa0); outline-offset: 5px; }
    .od-about ul { padding-left: 24px; list-style: disc; }
    .od-about nav { margin-bottom: 32px; line-height: 2; }
    .od-about .od-about-lead { font-size: 1.2rem; }
</style>
<article class="od-about">
    <header>
        <p>Conheça a plataforma</p>
        <h1>O que é a OficialData?</h1>
        <p class="od-about-lead">A OficialData é uma plataforma brasileira para consultas de CPF e CNPJ, investigação, monitoramento processual, cálculos judiciais e relatórios. Ajuda advogados, contadores e imobiliárias a organizar clientes, tarefas, conversas da equipe, documentos, processos e alertas no mesmo sistema.</p>
        <p>O nome também aparece escrito como Oficial Data. Até agosto de 2026, a plataforma se chamava FiscalDock, e o endereço antigo redireciona para oficialdata.com.br.</p>
        <p>É uma plataforma privada e independente. Não é um órgão público e não representa a Receita Federal, tribunais ou cartórios. Os resultados dependem da cobertura e da disponibilidade de cada fonte consultada.</p>
        <nav aria-label="Nesta página"><a href="#para-quem">Para quem serve</a> · <a href="#como-funciona">Como funciona</a> · <a href="#ferramentas">Ferramentas</a> · <a href="#precos">Preços</a> · <a href="#fontes">Fontes e limites</a> · <a href="#contato">Contato</a></nav>
    </header>
    <section id="para-quem">
        <h2>Para quem a OficialData serve?</h2>
        @foreach ($verticais as $vertical)
            <h3><a href="{{ \App\Support\Marca::url('/solucoes/'.$vertical['slug']) }}">{{ $vertical['card_titulo'] }}</a></h3>
            <p>{{ $vertical['card_resumo'] }}</p>
            <p>{{ implode(' · ', $vertical['card_itens']) }}.</p>
        @endforeach
    </section>
    <section id="como-funciona">
        <h2>Como funcionam as consultas e o monitoramento?</h2>
        <p>Você informa o alvo, escolhe as fontes disponíveis e confere o preço antes de executar a consulta. A plataforma reúne os resultados e, quando a fonte oferece, o comprovante de emissão. O monitoramento permite acompanhar mudanças conforme a cobertura e a modalidade contratada.</p>
        <p>Para conhecer a ferramenta sem criar conta, use a <a href="/consulta">consulta pública de CNPJ</a>. Para integrar consultas ao seu sistema, consulte o <a href="/apis">catálogo de APIs</a>, que informa o estágio de disponibilidade de cada integração.</p>
    </section>
    <section id="ferramentas">
        <h2>O que posso fazer na OficialData?</h2>
        @foreach(\App\Support\Landing\FerramentasPublicas::all() as $slugFerramenta => $ferramenta)
            @if($slugFerramenta === 'imoveis')
                <h3><a href="{{ route('solucoes.ferramenta', ['ferramenta' => 'imoveis']) }}">{{ $ferramenta['nome'] }}</a></h3>
            @else
                <h3>{{ $ferramenta['nome'] }}</h3>
            @endif
            <p>{{ $ferramenta['resumo'] }}</p>
            <p>{{ $ferramenta['nota'] }}</p>
        @endforeach
        <h3>Como monitorar processos de um CPF ou CNPJ?</h3>
        <p>A busca encontra a relação de processos nos tribunais cobertos. Você escolhe os processos para acompanhar movimentações. A vigilância da parte acompanha novidades na relação de processos daquele CPF/CNPJ, por tribunal e grau, em comparação com uma linha de base. São serviços distintos, com cobertura e cadência próprias.</p>
        <h3>Como organizar a rotina de um advogado?</h3>
        <p>Associe o trabalho aos clientes e processos, delegue tarefas com responsável e revisão, converse com colegas e mantenha arquivos e comprovantes privados. A data de entrega de uma tarefa organiza o trabalho interno; a conferência de um prazo judicial continua com o profissional.</p>
    </section>
    <section id="precos">
        <h2>Quanto custa usar a OficialData?</h2>
        <p>As consultas usam saldo pré-pago em reais. Assinaturas opcionais oferecem recursos e condições comerciais conforme o plano. Os valores, a cobertura e as condições vigentes estão na <a href="/precos">página de preços</a> e são apresentados antes da contratação.</p>
        <p>A conta é grátis e sem cartão. Responda o formulário para solicitar {{ \App\Support\TrialOferta::valorEPrazo() }}. O trial começa após a aprovação, sem concessão de saldo.</p>
        <a class="btn-cta" href="/cadastro">Criar conta grátis</a>
    </section>
    <section id="fontes">
        <h2>De onde vêm os dados e quais são os limites?</h2>
        <p>As consultas utilizam fontes como Receita Federal, PGFN, SEFAZ, prefeituras, tribunais e cartórios, diretamente ou por provedores de integração. O catálogo informa a origem e a disponibilidade de cada consulta; estar no catálogo não significa estar disponível para todos os alvos, localidades ou planos.</p>
        <p>Uma consulta retrata o que a origem informou naquele momento. Ausência de ocorrência não garante ausência de risco. Correspondências por nome exigem conferência humana e os resultados apoiam, sem substituir, a análise profissional.</p>
        <p>Confira os <a href="/termos" target="_blank" rel="noopener">termos de uso</a>, a <a href="/privacidade" target="_blank" rel="noopener">política de privacidade</a> e as <a href="/#duvidas">dúvidas frequentes</a>.</p>
    </section>
    <section id="contato">
        <h2>Onde encontrar informações oficiais sobre a plataforma?</h2>
        <ul>
            <li>Site da marca: <a href="{{ \App\Support\Marca::url('/') }}">{{ \App\Support\Marca::dominio() }}</a>.</li>
            <li>Contato: <a href="mailto:{{ \App\Support\Marca::emailContato() }}">{{ \App\Support\Marca::emailContato() }}</a>.</li>
            <li><a href="/agendar">Converse com a equipe</a> sobre a operação do seu escritório.</li>
        </ul>
    </section>
</article>
