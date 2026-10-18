@extends('reports.layout')

@section('titulo', 'Fontes e integrações')
@section('meta')
    <div>Apresentação para {{ $destinatario }}</div>
    <div>{{ $data }} · catálogo sem preços</div>
@endsection
@section('rodape_emissor', 'oficialdata.com.br')

@section('capa')
    @include('reports.partials._capa-parecer', [
        'eyebrow' => 'FONTES E INTEGRAÇÕES',
        'nome' => 'Dados na origem. Conexões para o seu produto.',
        'documento' => 'Imóveis · Rural · Ambiental · Judicial',
        'selo' => ['rotulo' => 'CATÁLOGO ATUALIZADO', 'valor' => $disponiveis.' fontes disponíveis', 'resumo' => 'Mais '.$sobConsulta.' serviços sob consulta ou em preparação.'],
        'meta' => [
            'Preparado para' => $destinatario,
            'Atualização' => $data,
            'Foco' => 'Aplicações para engenharia e imóveis',
            'API' => count($integracoes).' integrações publicadas',
            'Novidades' => 'TJMT e TRT23; API CNDT',
            'Escopo' => 'Fontes, cobertura e canais de acesso',
        ],
        'conferenciaUrl' => null,
    ])
@endsection

@push('estilos')
<style>
    .cf-break { page-break-before:always; }
    .cf-kicker { font-family:'InterSemi'; font-size:9pt; letter-spacing:1px; color:#8b691b; margin-bottom:8px; }
    .cf-title { font-size:25pt; line-height:1.12; margin:0 0 14px; }
    .cf-lead { font-size:11pt; color:#526175; line-height:1.5; margin:0 0 17px; }
    .cf-box { background-color:#f3f6fa; border-left:2.5pt solid #17385e; padding:13px 15px; margin:13px 0; page-break-inside:avoid; }
    .cf-box h2 { font-size:14pt; line-height:1.2; margin:0 0 7px; }
    .cf-box p { font-size:11pt; line-height:1.42; margin:5px 0; }
    .cf-gold { background-color:#fcf8ec; border-color:#b88b2c; }
    .cf-note { font-size:9pt; line-height:1.4; color:#526175; margin:9px 0; }
    .cf-table { width:100%; table-layout:fixed; border-collapse:collapse; margin:12px 0; }
    .cf-table th { font-family:'InterSemi'; font-size:10pt; text-align:left; padding:8px 6px; background-color:#17385e; color:#ffffff; }
    .cf-table td { font-size:10pt; line-height:1.35; padding:8px 6px; border-bottom:.5pt solid #dce2e8; vertical-align:top; }
    .cf-table tr { page-break-inside:avoid; }
    .cf-table .cf-muted { color:#526175; font-size:9pt; }
    .cf-table .cf-name { font-family:'InterSemi'; }
    .cf-index { width:100%; border-collapse:collapse; }
    .cf-index td { font-size:10pt; line-height:1.15; padding:1px 0; border-bottom:.4pt solid #e8edf3; }
    .cf-index a { text-decoration:none; color:#17385e; }
    .cf-index .cf-n { width:8%; text-align:right; font-family:'InterSemi'; color:#8b691b; }
    .cf-api { display:inline-block; background-color:#e6f1eb; color:#20533b; padding:3px 5px; font-family:'InterSemi'; font-size:9pt; }
    .cf-stat { font-family:'InterXB'; font-size:30pt; color:#17385e; line-height:1.1; }
    .cf-code { font-family:'DejaVu Sans Mono'; font-size:9pt; }
    .cf-tags { font-size:9pt; color:#526175; margin:8px 0; }
</style>
@endpush

@section('conteudo')
    <div class="cf-kicker">GUIA DE LEITURA</div>
    <h1 class="cf-title">Sumário</h1>
    <p class="cf-lead">O que você encontra em cada página.</p>
    <table class="cf-index">
        @foreach($sumario ?? [1=>'Capa', 2=>'Sumário'] as $pagina=>$titulo)
            <tr><td><a href="#pagina-{{ $pagina }}">{{ $titulo }}</a></td><td class="cf-n">{{ $pagina }}</td></tr>
        @endforeach
    </table>
    <p class="cf-note">O catálogo reúne fontes públicas e registrais, sem planos ou preços. “Disponível na plataforma” e “integrável por API” são condições distintas. A legenda de canais acompanha as listas.</p>

    <div class="cf-break"></div>
    <div class="cf-kicker">IMÓVEIS · PARA A SUA APLICAÇÃO</div>
    <h1 class="cf-title" data-sumario="Imóveis · Do titular à matrícula">Do titular à matrícula.<br>Do registro à análise.</h1>
    <p class="cf-lead">Três serviços de registro de imóveis com integração API publicada em beta. A cobertura depende da UF, do município, do cartório e da modalidade solicitada.</p>
    <div class="cf-box">
        <span class="cf-api">API · beta</span>
        <h2>01 · Pesquisa Prévia de Bens</h2>
        <p>Parte do CPF ou CNPJ e de uma UF para localizar referências de registros vinculados ao titular. Ajuda a identificar matrícula e cartório para a próxima etapa.</p>
    </div>
    <div class="cf-box">
        <span class="cf-api">API · beta</span>
        <h2>02 · Visualização de Matrícula</h2>
        <p>Consulta o conteúdo registral do imóvel a partir da matrícula, cartório, município e UF. O documento reúne os atos e as páginas disponibilizados pela origem.</p>
        <p class="cf-note">Modalidade de consulta simples; não substitui a certidão de inteiro teor. A identificação, as marcas e as ressalvas do documento da origem são preservadas.</p>
    </div>
    <div class="cf-box">
        <span class="cf-api">API · beta</span>
        <h2>03 · Certidão de Inteiro Teor</h2>
        <p>Solicitação de certidão ao registro de imóveis, com entrega do documento emitido pelo cartório. Prazo e disponibilidade seguem a serventia e o serviço.</p>
    </div>
    <p class="cf-note">O número de páginas varia por matrícula. A conclusão depende da origem; nenhuma modalidade é apresentada como entrega imediata garantida. As fontes rurais e ambientais das páginas seguintes ampliam o contexto do imóvel.</p>

    <div class="cf-break"></div>
    <div class="cf-kicker">AMPLIAÇÕES RECENTES · 15 E 16/10/2026</div>
    <h1 class="cf-title" data-sumario="Novidades · TJMT, TRT23 e CNDT">Novas fontes.<br>Mais contexto para a análise.</h1>
    <div class="cf-box cf-gold">
        <h2>TJMT · Processos em Mato Grosso</h2>
        <p>PJe de 1º e 2º grau, Apolo e Projudi na consulta processual unificada. Pesquisa por CPF/CNPJ e número; carteira por OAB na plataforma.</p>
        <p class="cf-note">Disponível na plataforma. A integração API dessa fonte deve ser alinhada; não integra a lista de endpoints publicados desta edição.</p>
    </div>
    <div class="cf-box">
        <h2>TJMT · Seis certidões online para pessoa física</h2>
        <p>Cível e criminal de 1º e 2º grau, mais as duas modalidades para fins eleitorais. Exigem CPF e data de nascimento.</p>
        <p class="cf-note">1º grau cível/criminal: processos em andamento em que a pessoa é ré. As demais modalidades têm recortes próprios. Pedidos com custas e certidões de pessoa jurídica seguem fora dessa oferta online. Um apontamento pode impedir a emissão de negativa.</p>
    </div>
    <div class="cf-box">
        <h2>TRT23 · Consulta processual por número</h2>
        <p>Consulta de processos trabalhistas de Mato Grosso, no PJe de 1º e 2º grau, com movimentações nos acervos públicos atendidos.</p>
        <p class="cf-note">Disponível na plataforma por número. Não equivale à busca de carteira por CPF, CNPJ ou OAB nem a um endpoint API publicado.</p>
    </div>
    <div class="cf-box">
        <h2>CNDT · Agora também por API</h2>
        <p>Emissão da Certidão Negativa de Débitos Trabalhistas do TST para CPF/CNPJ, com documento e classificação do resultado. Integração publicada em beta.</p>
    </div>

    <div class="cf-break"></div>
    <div class="cf-kicker">INTEGRAÇÃO · ESTADO ATUAL</div>
    <h1 class="cf-title" data-sumario="API · Integrações publicadas">O que já pode<br>ser integrado.</h1>
    <p class="cf-lead">{{ count($integracoes) }} integrações públicas com endpoint no catálogo de API desta edição. Acesso e escopo dependem da liberação da conta; a disponibilidade do alvo deve ser conferida antes da execução.</p>
    <table class="cf-table"><thead><tr><th style="width:55%;">Serviço</th><th style="width:27%;">Identificador da API</th><th style="width:18%;">Estado</th></tr></thead><tbody>
        @foreach($integracoes as $api)
            <tr><td class="cf-name">{{ $api['nome'] }}</td><td style="overflow-wrap:break-word;">{{ $api['slug'] }}</td><td>API · {{ $api['estado'] }}</td></tr>
        @endforeach
    </tbody></table>
    <div class="cf-box"><h2>Um fluxo para integrar</h2><p>Identificar a fonte e o alvo → conferir cobertura → solicitar → acompanhar o protocolo → receber o resultado e os documentos disponíveis.</p></div>
    <div class="cf-box cf-gold"><h2>O restante do catálogo amplia as possibilidades</h2><p>As listas a seguir mostram as fontes da plataforma e o estado de cada uma. Para utilizá-las no seu aplicativo, alinhamos o escopo e a entrega da integração. A presença na lista não anuncia um endpoint pronto.</p></div>
    <p class="cf-note">Documentação: <a href="{{ $contato['guia'] }}">{{ $contato['guia'] }}</a>. APIs beta podem exigir acompanhamento assistido. Esta peça não inclui limites de volume, prazos garantidos ou condições comerciais.</p>

    @foreach($grupos as $grupo)
        <div class="cf-break"></div>
        <div class="cf-kicker">CATÁLOGO DE FONTES · {{ $data }}</div>
        <h1 class="cf-title" data-sumario="{{ $grupo['nome'] }}">{{ $grupo['nome'] }}.</h1>
        <p class="cf-lead">{{ count($grupo['fontes']) }} serviços relacionados nesta categoria. O estado e o canal são informados individualmente.</p>
        <p class="cf-note"><b>API · beta:</b> endpoint publicado, sujeito a acesso e cobertura. <b>Plataforma:</b> disponível pela tela; API a alinhar. <b>Sob consulta:</b> serviço não selecionável nesta edição; confira o estado indicado.</p>
        <table class="cf-table"><thead><tr><th style="width:62%;">Fonte / serviço</th><th style="width:12%;">Alvo</th><th style="width:26%;">Canal / estado</th></tr></thead><tbody>
            @foreach($grupo['fontes'] as $f)
                <tr><td><span class="cf-name">{{ $f['nome'] }}</span>@if($f['orgao'])<br><span class="cf-muted">{{ $f['orgao'] }}</span>@endif</td><td>{{ $f['alvos'] ?: 'Conforme serviço' }}</td><td>{{ $f['canal'] }}@if(!$f['disponivel'])<br><span class="cf-muted">{{ $f['estado'] }}</span>@endif</td></tr>
            @endforeach
        </tbody></table>
        <p class="cf-note">PF = pessoa física · PJ = pessoa jurídica. Cada linha é um serviço e pode ter requisitos próprios. Uma consulta não representa cobertura integral do órgão, do território ou de todos os acervos. A informação retornada depende dos dados e das regras da origem.</p>
    @endforeach

    <div class="cf-break"></div>
    <h1 class="cf-title" data-sumario="Contato institucional" style="color:#ffffff;">Contato institucional</h1>
    <div style="height:490px;"></div>
@endsection
