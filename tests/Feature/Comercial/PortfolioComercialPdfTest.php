<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Comercial\PortfolioComercialPdf;
use App\Services\Consultas\FonteRegistry;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->seed(SubscriptionPlanSeeder::class);
    config()->set('planos.ordinarias', ['cadastro']);
    config()->set('advocacia.custo_maximo.cadastro', 0);
    $api = Mockery::mock(CatalogoApisProprias::class);
    $api->shouldReceive('porSlug')->with('pesquisa-previa-bens')->andReturnNull();
    $api->shouldReceive('publicas')->andReturn([]);
    $this->app->instance(CatalogoApisProprias::class, $api);
    $catalogo = Mockery::mock(CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('grupos')->with('PF')->andReturn([]);
    $catalogo->shouldReceive('grupos')->with('PJ')->andReturn([]);
    $base = ['estado' => 'disponivel', 'estado_label' => 'Disponível', 'tipos_pessoa' => ['PJ'], 'tipos_pessoa_planejados' => [], 'orgao_logo' => null, 'preco_cheio' => 98765.43];
    $catalogo->shouldReceive('grupos')->withNoArgs()->andReturn([
        'cadastros' => ['label' => 'Cadastros', 'fontes' => [
            ['chave' => 'cadastro', 'nome' => 'Fonte ordinária de controle'] + $base,
            ['chave' => 'cnd_federal', 'nome' => 'Fonte extraordinária de controle'] + $base,
            ['chave' => 'cndt', 'nome' => 'Fonte pausada de controle', 'estado' => 'manutencao', 'estado_label' => 'Em manutenção'] + $base,
        ]],
    ]);
    $this->app->instance(CatalogoFontesAvulsas::class, $catalogo);
    $registry = Mockery::mock(FonteRegistry::class);
    $registry->shouldReceive('get')->andReturnNull();
    $this->app->instance(FonteRegistry::class, $registry);
});

it('consolida planos ativos e separa disponibilidade sem exportar preços no inventário', function () {
    $dados = app(PortfolioComercialPdf::class)->dados();

    expect(array_column($dados['investigativos'], 'nome'))->toBe(['Investigação 50', 'Investigação 100', 'Investigação Ilimitado'])
        ->and($dados['totalFontes'])->toBe(3)
        ->and(array_column($dados['secoesFontes'], 'total'))->toBe([1, 1, 1])
        ->and(json_encode($dados['secoesFontes']))->not->toContain('preco', '98765')
        ->and($dados['contato']['cnpj'])->toBe(App\Support\Marca::cnpj());
});

it('gera as duas versões com sumário e contatos sem vazar a proposta exclusiva na geral', function () {
    $servico = app(PortfolioComercialPdf::class);
    $dados = $servico->dados();
    foreach ([false, true] as $exclusiva) {
        $bytes = $servico->render($dados, $exclusiva);
        expect(substr($bytes, 0, 5))->toBe('%PDF-');
        $arquivo = tempnam(sys_get_temp_dir(), 'portfolio-teste-');
        try {
            file_put_contents($arquivo, $bytes);
            $processo = new Process(['pdftotext', '-layout', $arquivo, '-']);
            $processo->mustRun();
            $texto = $processo->getOutput();
            $paginas = array_values(array_filter(explode("\f", $texto), fn ($p) => trim($p) !== ''));
            $contracapa = preg_replace('/\s+/u', ' ', $paginas[array_key_last($paginas)]);
            expect($contracapa)->toContain('Telefone e WhatsApp', $dados['contato']['telefone'], 'Site oficial', $dados['contato']['site'], 'API', $dados['base'], 'Guia: '.$dados['contato']['api']);
            expect($texto)->toContain('Investigação 50', 'Investigação 100', 'Investigação Ilimitado', '63.112.970/0001-07', 'F. D. D. SERVICOS LTDA', 'Fonte ordinária de controle', 'Fonte extraordinária de controle', 'Fonte pausada de controle')
                ->not->toContain('98.765,43', 'José', '28/10/2026');
            if ($exclusiva) {
                expect($texto)->toContain('Brasil Salomão', 'Escritório Especial', 'R$ 699,00', '150');
                $abertura = preg_replace('/\s+/u', ' ', $paginas[2]);
                expect($paginas[0])->toContain('600,00/mês a menos');
                expect($abertura)->toContain('Sua economia.', 'R$ 600,00', '46,2%', 'R$ 7.200,00', '+50% de consultas', '60%', '80%', '150 em vez de 100', 'sujeitos aos pisos');
            } else {
                expect($texto)->not->toContain('Brasil Salomão', 'Escritório Especial', 'R$ 699,00', 'ECONOMIA NA MENSALIDADE', 'R$ 7.200,00');
            }
            expect(preg_match('/Planos investigativos\s+\d+/', $texto))->toBe(1);
        } finally {
            @unlink($arquivo);
        }
    }
});

it('remove privadas de todos os estados e recalcula grupos e totais sem modificar o snapshot', function () {
    $servico = app(PortfolioComercialPdf::class);
    $dados = $servico->dados();
    foreach ($dados['secoesFontes'] as &$secao) {
        $secao['grupos'][] = ['nome' => 'Somente privadas', 'fontes' => [
            array_merge($secao['grupos'][0]['fontes'][0], ['chave' => 'privada_controle', 'nome' => 'Origem privada de controle', 'privada' => true]),
        ]];
        $secao['total']++;
    }
    unset($secao);
    $dados['totalFontes'] = 6;
    $limpos = $servico->preparar($dados, false, false, true);

    expect($dados['totalFontes'])->toBe(6)
        ->and($limpos['totalFontes'])->toBe(3)
        ->and(array_column($limpos['secoesFontes'], 'total'))->toBe([1, 1, 1])
        ->and(json_encode($limpos['secoesFontes']))->not->toContain('Origem privada de controle', 'Somente privadas')
        ->and($limpos)->not->toHaveKey('parceiro')
        ->and($limpos['comCards'])->toBeTrue();
});

it('informa usuários e armazenamento de todos os planos e o ilimitado das ofertas de topo', function () {
    $servico = app(PortfolioComercialPdf::class);
    $dados = $servico->dados();
    $geral = collect($servico->preparar($dados)['limitesArquivos'])->keyBy('nome');
    $parceria = collect($servico->preparar($dados, true)['limitesArquivos'])->keyBy('nome');

    expect($geral)->toHaveCount(9)
        ->and($geral->get('Gratuito')['arquivos'])->toBe('250 MB')
        ->and($geral->get('Investigação 50')['arquivos'])->toBe('250 MB')
        ->and($geral->get('Empresarial'))->toBe(['nome' => 'Empresarial', 'usuarios' => 'Ilimitados', 'arquivos' => 'Ilimitado'])
        ->and($parceria)->toHaveCount(11)
        ->and($parceria->get('Parceiro · Brasil Salomão')['arquivos'])->toBe('Ilimitado')
        ->and($parceria->get('Escritório Especial · Brasil Salomão')['arquivos'])->toBe($geral->get('Escritório')['arquivos']);
});

it('renderiza a prévia com cards sem divulgar a fonte privada nem sua descrição de localização', function () {
    $servico = app(PortfolioComercialPdf::class);
    $dados = $servico->dados();
    $dados['secoesFontes']['ordinarias']['grupos'][0]['fontes'][0]['privada'] = true;
    $dados['secoesFontes']['ordinarias']['grupos'][0]['fontes'][0]['nome'] = 'Origem privada confidencial';
    $arquivo = tempnam(sys_get_temp_dir(), 'portfolio-cards-');
    try {
        file_put_contents($arquivo, $servico->render($dados, false, false, true));
        $processo = new Process(['pdftotext', '-layout', $arquivo, '-']);
        $processo->mustRun();
        $texto = preg_replace('/\s+/u', ' ', $processo->getOutput());
        expect($texto)->toContain('Prévia com cards', 'Compare os limites.', 'PARA EQUIPES', 'Investigação Ilimitado', 'sem fontes privadas')
            ->not->toContain('Origem privada confidencial', 'Base privada', 'titular de telefone', 'Brasil Salomão');
        $paginas = array_values(array_filter(explode("\f", $processo->getOutput()), fn ($p) => trim($p) !== ''));
        $sumario = preg_replace('/\s+/u', ' ', $paginas[1]);
        $cardEmpresarial = collect($paginas)->first(fn ($pagina) => str_contains($pagina, 'OPERAÇÃO EMPRESARIAL'));
        expect($cardEmpresarial)->not->toBeNull();
        expect(preg_replace('/\s+/u', ' ', $cardEmpresarial))->toContain('Empresarial', 'R$ 1.299,00', '480', 'Usuários e armazenamento ilimitados', '1 Essencial + 1 Completo por mês');
        expect($sumario)->toContain('Sumário', 'O que você encontra em cada página.', 'Usuários e armazenamento')
            ->and($sumario)->toMatch('/Contato institucional\s+'.count($paginas).'\b/')
            ->and($texto)->toContain('Empresarial Ilimitados Ilimitado');
    } finally {
        @unlink($arquivo);
    }
});

it('mostra economia e descontos da parceria na abertura sem deixar nota em página isolada', function () {
    $servico = app(PortfolioComercialPdf::class);
    $arquivo = tempnam(sys_get_temp_dir(), 'portfolio-parceria-');
    try {
        file_put_contents($arquivo, $servico->render($servico->dados(), true, false, true));
        $processo = new Process(['pdftotext', '-layout', $arquivo, '-']);
        $processo->mustRun();
        $paginas = array_values(array_filter(explode("\f", $processo->getOutput()), fn ($p) => trim($p) !== ''));
        $abertura = preg_replace('/\s+/u', ' ', $paginas[2]);
        expect($abertura)->toContain('R$ 600,00', 'R$ 7.200,00', '46,2%', '+50% de consultas', 'Ativação conforme acordo vigente.')
            ->and($paginas[3])->toContain('Uma plataforma.');
        $cards = preg_replace('/\s+/u', ' ', collect($paginas)->first(fn ($pagina) => str_contains($pagina, 'Uma parceria.')));
        expect($cards)->toContain('R$ 600,00/mês a menos', 'de desconto em extras e', 'excedentes elegíveis', 'de desconto nos demais relatórios elegíveis');
    } finally {
        @unlink($arquivo);
    }
});

/*
 * 2026-10-21: a seção de integração vendia só as 3 APIs de cartório, exigia plano Profissional ou
 * R$ 500 de depósito, dizia que a API não consome a franquia web e citava idempotência — tudo
 * superado em 16/10 (acesso só por liberação; cota vale pela API). A lista agora vem do catálogo.
 */
it('integração: APIs abertas do catálogo, acesso só por liberação e cota valendo pela API', function () {
    $servico = app(PortfolioComercialPdf::class);
    $dados = $servico->dados();
    $dados['apisAbertas'] = [
        ['nome' => 'CAR — dados e polígono do imóvel', 'slug' => 'car-imovel', 'minimo' => 2.99, 'maximo' => 2.99, 'repasse' => false],
        ['nome' => 'Visualização de Matrícula', 'slug' => 'visualizacao-matricula', 'minimo' => 24.93, 'maximo' => 24.93, 'repasse' => true],
    ];
    $arquivo = tempnam(sys_get_temp_dir(), 'portfolio-api-');
    try {
        file_put_contents($arquivo, $servico->render($dados, false, false, true));
        $processo = new Process(['pdftotext', '-layout', $arquivo, '-']);
        $processo->mustRun();
        $texto = preg_replace('/\s+/u', ' ', $processo->getOutput());
        expect($texto)->toContain('car-imovel', 'R$ 2,99', 'A partir de R$ 24,93', 'com ou sem plano', 'mesma cota')
            ->not->toContain('franquia web não é consumida', 'idempotência', 'Profissional ou superior', 'escopos dos serviços');
    } finally {
        @unlink($arquivo);
    }
});

/**
 * O portfólio vai ao cliente, e desde 31/10/2026 o cartório é EXTRAORDINÁRIO: a peça não pode mais
 * afirmar que o pedido gasta cota. A taxa por degrau continua publicada (a frase sai da config).
 * HTML direto da view: o container de teste não tem `pdftotext`, e a frase é a mesma antes do PDF.
 */
it('o portfólio diz que o cartório é extraordinário e publica a taxa do degrau', function () {
    $servico = app(PortfolioComercialPdf::class);
    $html = view('reports.portfolio-comercial', $servico->preparar($servico->dados()))->render();
    $texto = preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html)));

    expect($texto)->toContain(App\Support\Consultas\PrecoOnr::textoTaxasNaCota())
        ->toContain('não consomem a cota do plano')
        ->not->toContain('gastam a cota ordinária')
        ->not->toContain('também gastam a cota');
});

/**
 * 🔴 O portfólio agrupa por "investigativo ou jurídico", sem terceira opção: o Integrador
 * (categoria nova de 30/10/2026) cairia em `juridicos` e o material comercial anunciaria como plano
 * jurídico um plano que não tem cota, nem OAB, nem tela — só a taxa de atacado do cartório.
 *
 * Fica FORA do portfólio por enquanto. O caminho comercial dele é a proposta da API
 * (`PropostaApiPdf`), não este deck. Seção própria é pendência no backlog.
 */
it('não anuncia o Integrador como plano jurídico no portfólio', function () {
    $dados = app(PortfolioComercialPdf::class)->dados();

    expect(collect($dados['juridicos'])->pluck('codigo')->all())->not->toContain('integrador')
        ->and(collect($dados['investigativos'])->pluck('codigo')->all())->not->toContain('integrador');
});
