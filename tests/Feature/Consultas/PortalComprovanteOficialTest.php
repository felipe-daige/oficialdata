<?php

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\PortalTransparencia\ComprovanteOficialCgu;
use App\Services\Consultas\PortalTransparencia\PortalSancaoLocalizador;
use App\Services\Consultas\PortalTransparencia\PortalWafToken;
use App\Services\Consultas\Providers\PortalTransparenciaProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * O comprovante OFICIAL das fontes de sanção da CGU: a página de detalhe do Portal da
 * Transparência, impressa pelo contêiner de RPA (2026-09-05).
 *
 * Enquanto estas fontes rodavam pela revenda, o cliente recebia o `site_receipt` da InfoSimples —
 * a página do portal. Ao migrar para a API oficial o DADO melhorou e o PAPEL piorou: o comprovante
 * virou um PDF autorado por nós. Isto devolve a peça do órgão, sem pagar a revenda.
 *
 * As regras duras que estes testes protegem:
 *  - só no POSITIVO (no Negativo a origem não tem página que afirme a ausência);
 *  - a ponte com o portal é o par (nome, miolo do CPF) — a API e o portal não compartilham id;
 *  - falhar aqui NUNCA muda veredito nem derruba consulta já paga.
 */
beforeEach(function () {
    Cache::flush();
    config([
        'consultas.providers.portal_transparencia.comprovante_oficial' => true,
        'consultas.providers.portal_transparencia.waf_token_ttl' => 300,
        'consultas.providers.portal_transparencia.user_agent' => 'Mozilla/5.0 (teste)',
        'rpa.proxy' => ['ativo' => true, 'host' => 'proxy.interno', 'porta' => 8080, 'usuario' => 'u', 'senha' => 's', 'tipo' => 'http'],
    ]);
});

/** CapSolver que devolve o cookie pedido — e conta quantas vezes foi chamado. */
function capsolverFake(?string $cookie, ?object $placar = null): void
{
    app()->instance(CapSolver::class, new class($cookie, $placar) extends CapSolver
    {
        public function __construct(private ?string $cookie, private ?object $placar) {}

        public function resolverAwsWaf(string $pageUrl, array $proxy): ?string
        {
            if ($this->placar !== null) {
                $this->placar->vezes++;
                $this->placar->proxy = $proxy;
            }

            return $this->cookie;
        }
    });
}

/** Linha do portal, no shape medido em 2026-09-05. */
function linhaPortal(string $nome, string $cpfCnpj, string $link = '/sancoes/consulta/272075'): array
{
    return [
        'skSancao' => 272075,
        'cadastro' => 'CEAF',
        'cpfCnpj' => $cpfCnpj,
        // O portal devolve o nome com marcação de destaque do termo buscado.
        'nomeSancionado' => '<strong>'.$nome.'</strong>',
        'ufSancionado' => 'GO',
        'categoriaSancao' => 'Demissão',
        'linkDetalhamento' => $link,
    ];
}

// ---------------------------------------------------------------------------------------------
// PortalWafToken
// ---------------------------------------------------------------------------------------------

it('resolve o token do AWS WAF pelo MESMO proxy que o consumo usa', function () {
    $placar = new class
    {
        public int $vezes = 0;

        public array $proxy = [];
    };
    capsolverFake('token-abc', $placar);

    expect(app(PortalWafToken::class)->token())->toBe('token-abc');
    expect($placar->proxy['host'])->toBe('proxy.interno');
    expect($placar->vezes)->toBe(1);
});

it('reaproveita o token em cache — resolver de novo custa dinheiro', function () {
    $placar = new class
    {
        public int $vezes = 0;

        public array $proxy = [];
    };
    capsolverFake('token-abc', $placar);

    $waf = app(PortalWafToken::class);
    $waf->token();
    $waf->token();
    $waf->token();

    expect($placar->vezes)->toBe(1);
});

it('renovar descarta o token velho e resolve outro', function () {
    $placar = new class
    {
        public int $vezes = 0;

        public array $proxy = [];
    };
    capsolverFake('token-abc', $placar);

    $waf = app(PortalWafToken::class);
    $waf->token();
    $waf->renovar();

    expect($placar->vezes)->toBe(2);
});

it('falha do solver NÃO entra no cache', function () {
    $placar = new class
    {
        public int $vezes = 0;

        public array $proxy = [];
    };
    capsolverFake(null, $placar);

    $waf = app(PortalWafToken::class);
    expect($waf->token())->toBeNull();
    expect($waf->token())->toBeNull();
    expect($placar->vezes)->toBe(2);
});

it('com o comprovante oficial desligado não chama o solver', function () {
    config(['consultas.providers.portal_transparencia.comprovante_oficial' => false]);
    $placar = new class
    {
        public int $vezes = 0;

        public array $proxy = [];
    };
    capsolverFake('token-abc', $placar);

    expect(app(PortalWafToken::class)->token())->toBeNull();
    expect($placar->vezes)->toBe(0);
});

// ---------------------------------------------------------------------------------------------
// PortalSancaoLocalizador
// ---------------------------------------------------------------------------------------------

it('acha a página de detalhe pelo par nome + miolo do CPF mascarado', function () {
    capsolverFake('token-abc');
    $placar = placarRpa();
    rpaFake([], $placar, [buscaRpa([
        linhaPortal('OUTRA PESSOA', '***.999.999-**', '/sancoes/consulta/1'),
        linhaPortal('MARIA DE FATIMA PEREIRA', '***.435.151-**', '/sancoes/consulta/272075'),
    ])]);

    $url = app(PortalSancaoLocalizador::class)->detalhe('ceaf', 'MARIA DE FATIMA PEREIRA', '00043515100');

    expect($url)->toBe('https://portaldatransparencia.gov.br/sancoes/consulta/272075');

    // O contrato medido: `cadastro` numérico, filtro por `nomeSancionado` e — a pegadinha —
    // `colunaOrdenacao=nomeSancionado`, sem o qual a origem devolve linha VAZIA com 200.
    $pedida = $placar->buscas[0]['url'];
    expect($pedida)->toContain('cadastro=3');
    expect($pedida)->toContain('colunaOrdenacao=nomeSancionado');
    expect($pedida)->toContain('nomeSancionado=MARIA');
    expect($placar->buscas[0]['cookie'])->toBe('token-abc');
});

it('homônimo com outro CPF NÃO vira comprovante do alvo', function () {
    capsolverFake('token-abc');
    rpaFake([], null, [buscaRpa([linhaPortal('MARIA DE FATIMA PEREIRA', '***.999.999-**')])]);

    expect(app(PortalSancaoLocalizador::class)->detalhe('ceaf', 'MARIA DE FATIMA PEREIRA', '00043515100'))->toBeNull();
});

it('405 do WAF é token vencido, não recusa da origem: renova e repete', function () {
    capsolverFake('token-abc');
    $placar = placarRpa();
    rpaFake([], $placar, [
        buscaRpa([], 405),
        buscaRpa([linhaPortal('MARIA DE FATIMA PEREIRA', '***.435.151-**')]),
    ]);

    expect(app(PortalSancaoLocalizador::class)->detalhe('ceaf', 'MARIA DE FATIMA PEREIRA', '00043515100'))
        ->toBe('https://portaldatransparencia.gov.br/sancoes/consulta/272075');
    expect($placar->buscas)->toHaveCount(2);
});

it('409 CAPTCHA_VISIVEL na busca também renova o token', function () {
    capsolverFake('token-abc');
    $placar = placarRpa();
    rpaFake([], $placar, [
        ['estado' => 'FALHA', 'codigo' => 'CAPTCHA_VISIVEL'],
        buscaRpa([linhaPortal('MARIA DE FATIMA PEREIRA', '***.435.151-**')]),
    ]);

    expect(app(PortalSancaoLocalizador::class)->detalhe('ceaf', 'MARIA DE FATIMA PEREIRA', '00043515100'))
        ->toBe('https://portaldatransparencia.gov.br/sancoes/consulta/272075');
    expect($placar->buscas)->toHaveCount(2);
});

it('WAF barrando duas vezes desiste — não vira laço contra a origem', function () {
    capsolverFake('token-abc');
    $placar = placarRpa();
    rpaFake([], $placar, [buscaRpa([], 405), buscaRpa([], 405)]);

    expect(app(PortalSancaoLocalizador::class)->detalhe('ceaf', 'MARIA DE FATIMA PEREIRA', '00043515100'))->toBeNull();
    expect($placar->buscas)->toHaveCount(2);
});

it('cadastro desconhecido não sai para a rede', function () {
    capsolverFake('token-abc');
    $placar = placarRpa();
    rpaFake([], $placar);

    expect(app(PortalSancaoLocalizador::class)->detalhe('inventado', 'FULANO', '00043515100'))->toBeNull();
    expect($placar->buscas)->toBeEmpty();
});

// ---------------------------------------------------------------------------------------------
// ComprovanteOficialCgu
// ---------------------------------------------------------------------------------------------

/**
 * RpaClient de teste. Cobre as DUAS rotas do portal, porque desde 2026-09-05 a busca também sai
 * pelo navegador: com o mesmo cookie, o cliente HTTP leva `405` e o chromium leva `200`.
 *
 * @param  list<array<string,mixed>>  $impressoes
 * @param  list<array<string,mixed>>  $buscas
 */
function rpaFake(array $impressoes, ?object $placar = null, array $buscas = []): void
{
    app()->instance(RpaClient::class, new class($impressoes, $placar, $buscas) extends RpaClient
    {
        public function __construct(private array $impressoes, private ?object $placar, private array $buscas) {}

        public function portalTransparenciaBuscar(string $url, string $cookie): array
        {
            if ($this->placar !== null) {
                $this->placar->buscas[] = ['url' => $url, 'cookie' => $cookie];
            }

            return array_shift($this->buscas) ?? ['estado' => 'SUCESSO', 'http' => 200, 'corpo' => json_encode(['data' => []])];
        }

        public function portalTransparenciaImprimir(string $url, string $cookie, string $rotulo): array
        {
            if ($this->placar !== null) {
                $this->placar->chamadas[] = ['url' => $url, 'cookie' => $cookie, 'rotulo' => $rotulo];
            }

            return array_shift($this->impressoes) ?? [];
        }
    });
}

/** Resposta de busca do contêiner, com as linhas que o portal devolveria. */
function buscaRpa(array $linhas, int $http = 200): array
{
    return ['estado' => 'SUCESSO', 'http' => $http, 'corpo' => json_encode(['data' => $linhas])];
}

/** Placar com as duas listas que o fake preenche. */
function placarRpa(): object
{
    return new class
    {
        public array $chamadas = [];

        public array $buscas = [];
    };
}

it('imprime a página de detalhe e devolve o caminho no volume compartilhado', function () {
    capsolverFake('token-abc');
    $placar = placarRpa();
    rpaFake(
        [['estado' => 'SUCESSO', 'arquivo' => 'rpa/portal-transparencia/ceaf-1.pdf']],
        $placar,
        [buscaRpa([linhaPortal('MARIA DE FATIMA PEREIRA', '***.435.151-**')])],
    );

    $arquivo = app(ComprovanteOficialCgu::class)
        ->paraSancao('ceaf', ['MARIA DE FATIMA PEREIRA'], '00043515100', 'ceaf-00043515100');

    expect($arquivo)->toBe('rpa/portal-transparencia/ceaf-1.pdf');
    expect($placar->chamadas[0]['url'])->toBe('https://portaldatransparencia.gov.br/sancoes/consulta/272075');
    expect($placar->chamadas[0]['cookie'])->toBe('token-abc');
});

it('409 CAPTCHA_VISIVEL renova o token e tenta mais UMA vez', function () {
    capsolverFake('token-abc');
    $placar = placarRpa();
    rpaFake(
        [
            ['estado' => 'FALHA', 'codigo' => 'CAPTCHA_VISIVEL'],
            ['estado' => 'SUCESSO', 'arquivo' => 'rpa/portal-transparencia/ceaf-2.pdf'],
        ],
        $placar,
        [buscaRpa([linhaPortal('MARIA DE FATIMA PEREIRA', '***.435.151-**')])],
    );

    expect(app(ComprovanteOficialCgu::class)->paraSancao('ceaf', ['MARIA DE FATIMA PEREIRA'], '00043515100', 'r'))
        ->toBe('rpa/portal-transparencia/ceaf-2.pdf');
    expect($placar->chamadas)->toHaveCount(2);
});

it('sem nome não há como pesquisar o portal — e não se inventa', function () {
    capsolverFake('token-abc');
    $placar = placarRpa();
    rpaFake([], $placar);

    expect(app(ComprovanteOficialCgu::class)->paraSancao('ceaf', ['', '  '], '00043515100', 'r'))->toBeNull();
    expect($placar->buscas)->toBeEmpty();
});

it('desligado, nem procura', function () {
    config(['consultas.providers.portal_transparencia.comprovante_oficial' => false]);
    capsolverFake('token-abc');
    $placar = placarRpa();
    rpaFake([], $placar);

    expect(app(ComprovanteOficialCgu::class)->paraSancao('ceaf', ['MARIA'], '00043515100', 'r'))->toBeNull();
    expect($placar->buscas)->toBeEmpty();
});

it('exceção do contêiner de RPA não escapa — consulta já paga não cai por causa do papel', function () {
    capsolverFake('token-abc');
    app()->instance(RpaClient::class, new class extends RpaClient
    {
        public function __construct() {}

        public function portalTransparenciaBuscar(string $url, string $cookie): array
        {
            throw new \RuntimeException('rpa fora do ar');
        }
    });

    expect(app(ComprovanteOficialCgu::class)->paraSancao('ceaf', ['MARIA DE FATIMA PEREIRA'], '00043515100', 'r'))->toBeNull();
});

// ---------------------------------------------------------------------------------------------
// A ponte até o job
// ---------------------------------------------------------------------------------------------

it('CeafFonte leva o arquivo do RPA até o bloco, para o job adotar', function () {
    $fonte = app(FonteRegistry::class)->get('ceaf');

    $bloco = $fonte->normalizar([
        'data' => [['pessoa' => ['nome' => 'MARIA'], 'punicao' => ['nomePunido' => 'MARIA']]],
        'data_count' => 1,
        'arquivo_rpa' => 'rpa/portal-transparencia/ceaf-1.pdf',
    ], 'sucesso')['ceaf'];

    expect($bloco['arquivo_rpa'])->toBe('rpa/portal-transparencia/ceaf-1.pdf');
    expect($fonte->arquivoDoRpa($bloco))->toBe('rpa/portal-transparencia/ceaf-1.pdf');
});

it('sem arquivo do RPA o bloco fica sem a chave — e o comprovante sintético segue valendo', function () {
    $fonte = app(FonteRegistry::class)->get('ceaf');

    $bloco = $fonte->normalizar(['data' => [], 'data_count' => 0], 'nao_encontrado')['ceaf'];

    expect($fonte->arquivoDoRpa($bloco))->toBeNull();
});

// ---------------------------------------------------------------------------------------------
// PortalTransparenciaProvider — o fio inteiro
// ---------------------------------------------------------------------------------------------

it('o POSITIVO do CEAF sai com o comprovante oficial no envelope', function () {
    config([
        'consultas.providers.portal_transparencia.api_key' => 'chave-de-teste',
        'consultas.providers.portal_transparencia.base_url' => 'https://api.portaldatransparencia.gov.br/api-de-dados',
    ]);
    capsolverFake('token-abc');
    rpaFake(
        [['estado' => 'SUCESSO', 'arquivo' => 'rpa/portal-transparencia/ceaf-1.pdf']],
        null,
        [buscaRpa([linhaPortal('MARIA DE FATIMA PEREIRA', '***.435.151-**')])],
    );

    Http::fake([
        'api.portaldatransparencia.gov.br/*' => Http::sequence()
            ->push([[
                'id' => 141911,
                'pessoa' => ['nome' => 'MARIA DE FATIMA PEREIRA', 'cpfFormatado' => '***.435.151-**'],
                'punicao' => ['nomePunido' => 'MARIA DE FATIMA PEREIRA'],
                'tipoPunicao' => ['descricao' => 'Demissão'],
            ]], 200)
            ->push([], 200),
    ]);

    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceaf', ['cpf' => '00043515100']);

    expect($r->status)->toBe('sucesso');
    expect($r->raw['arquivo_rpa'])->toBe('rpa/portal-transparencia/ceaf-1.pdf');
});

it('o NEGATIVO não tenta imprimir: a origem não tem página que afirme a ausência', function () {
    config(['consultas.providers.portal_transparencia.api_key' => 'chave-de-teste']);
    capsolverFake('token-abc');
    $placar = placarRpa();
    rpaFake([], $placar);

    Http::fake(['api.portaldatransparencia.gov.br/*' => Http::response([], 200)]);

    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceaf', ['cpf' => '00043515100']);

    expect($r->status)->toBe('nao_encontrado');
    expect($r->raw)->not->toHaveKey('arquivo_rpa');
    expect($placar->buscas)->toBeEmpty();
});
