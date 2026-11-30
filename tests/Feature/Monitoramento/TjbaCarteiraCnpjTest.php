<?php

use App\Models\Processo;
use App\Models\User;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjbaCarteiraCnpjFonte;
use App\Services\Consultas\Fontes\Advocacia\TjbaPjePrimeiroGrauFonte;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use App\Services\Consultas\Providers\MinhaReceitaProvider;
use App\Services\Consultas\Providers\TjbaCertidoesProvider;
use App\Services\Monitoramento\TribunalRouter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('vigilância inclui descoberta CNPJ adicional mesmo se o principal falha e não a consulta para CPF', function (string $documento, int $chamadas, string $statusPrincipal, int $processos) {
    Illuminate\Support\Facades\Notification::fake();
    Illuminate\Support\Facades\Bus::fake();
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true,
        'consultas.providers.tjba_certidoes.carteira_cnpj_habilitada' => true,
        'consultas.providers.tjba_projudi.habilitado' => true, 'services.twocaptcha.key' => 'teste',
        'advocacia.fontes_publicas_liberadas' => ['tjba_carteira_cnpj', 'tjba_projudi_primeiro_grau'],
        // Saída residencial é do `.env` de produção; sem ela o Projudi do TJBA não fica pronto.
        'egresso.sobrepor' => 'tjba_projudi_primeiro_grau=direto;tjba_carteira_cnpj=direto']);
    $principal = new App\Services\Consultas\Fontes\Advocacia\TjbaProjudiPrimeiroGrauFonte;
    $lista = new TjbaCarteiraCnpjFonte;
    app()->instance(TribunalRouter::class, new TribunalRouter(new FonteRegistry([$principal, $lista])));
    $fake = Mockery::mock(App\Services\Consultas\Contracts\ConsultaProvider::class);
    $fake->shouldReceive('nome')->andReturn('fake');
    $fake->shouldReceive('consultar')->with('tjba-projudi/primeiro-grau', Mockery::type('array'))->once()
        ->andReturn(new RespostaProvider($statusPrincipal, 200, ['data' => [['processos' => [[
            'processo' => '80000010020268050001', 'ultimas_movimentacoes' => [],
        ]]]]]));
    if ($chamadas === 2) {
        $fake->shouldReceive('consultar')->with('tjba-certidoes/carteira', Mockery::on(fn ($p) => $p['documento'] === $documento && $p['resolver_cadastro']))->once()
            ->andReturn(new RespostaProvider('sucesso', 200, ['data' => [['processos' => [[
                'processo' => '80000020020268050001', 'movimentacoes_nao_servidas' => true, 'leitura_rasa' => true,
            ]]]]]));
    }
    app()->instance(App\Services\Consultas\Contracts\ConsultaProvider::class, $fake);
    $user = User::factory()->create();
    $cliente = App\Models\Cliente::create(['user_id' => $user->id, 'nome' => 'Parte teste', 'documento' => $documento,
        'tipo_pessoa' => strlen($documento) === 14 ? 'PJ' : 'PF']);
    $v = App\Models\VigilanciaParte::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'tribunal' => '8.05',
        'grau' => 1, 'status' => 'ativa', 'frequencia_dias' => 1, 'paginas_por_varredura' => 1, 'proxima_pagina' => 1]);
    $r = app(App\Services\Monitoramento\VigilanciaPartes::class)->executar(collect([$v]));
    expect($r['chamadas'])->toBe($chamadas)->and($r['processos'])->toBe($processos)
        ->and(Processo::withoutGlobalScopes()->where('user_id', $user->id)->count())->toBe($processos);
})->with([['29979036000140', 2, 'sucesso', 2], ['08403652178', 1, 'sucesso', 1], ['29979036000140', 2, 'retry', 1]]);

it('fonte documental usa cadastro confirmado e alimenta acervo sem substituir ficha rica', function () {
    Http::preventStrayRequests();
    $this->mock(MinhaReceitaProvider::class)->shouldReceive('consultar')->once()->andReturn(new RespostaProvider('sucesso', 200,
        ['cnpj' => '29979036000140', 'razao_social' => 'INSTITUTO NACIONAL DO SEGURO SOCIAL', 'municipio' => 'BRASILIA', 'uf' => 'DF']));
    Http::fake(['portalcertidoesws.tjba.jus.br/*' => Http::response([
        'numCertidao' => 'teste', 'situacao' => '1', 'cnpj' => '29979036000140', 'tipoParticipacao' => '3', 'modeloCertidao' => '1',
        'viewCertidaoCivelUnijudList' => [
            ['processo' => '80000010020268050001', 'cpfCnpj' => '29979036000140', 'sistema' => 'PJE', 'instancia' => 1, 'classe' => 'Lista'],
            ['processo' => '80000020020268050001', 'cpfCnpj' => '29979036000140', 'sistema' => 'PJE', 'instancia' => 1],
        ],
    ])]);
    $user = User::factory()->create();
    $p = Processo::withoutGlobalScopes()->create(['user_id' => $user->id, 'numero_cnj' => '80000010020268050001',
        'grau' => 2, 'classe' => 'Ficha', 'fonte_chave' => 'tjba_pje_segundo_grau', 'monitorado' => true]);
    $fonte = new TjbaCarteiraCnpjFonte;
    $r = app(TjbaCertidoesProvider::class)->consultar($fonte->slug(), $fonte->params(['cnpj' => '29979036000140']));
    expect($r->status)->toBe('sucesso');
    $resultado = app(PersistenciaProcessos::class)->gravar($fonte, $r->raw, $user->id);
    $p->refresh();
    expect($resultado['processos'])->toBe(2)->and($resultado['movimentacoes_novas'])->toBe(0)
        ->and($p->classe)->toBe('Ficha')->and($p->grau)->toBe(2)->and($p->fonte_chave)->toBe('tjba_pje_segundo_grau')
        ->and($p->monitorado)->toBeTrue()->and($p->extras['escopo_certidao']['carteira_integral_tjba'])->toBeFalse();
    Http::assertSent(fn ($q) => $q['razaoSocial'] === 'INSTITUTO NACIONAL DO SEGURO SOCIAL' && $q['endereco'] === 'BRASILIA/DF');
});

it('roteador oferece descoberta adicional por documento mas nunca usa certidão para monitorar número', function () {
    config(['consultas.providers.tjba_certidoes.carteira_cnpj_habilitada' => true,
        'consultas.providers.tjba_pje.habilitado' => true, 'services.twocaptcha.key' => 'teste',
        'advocacia.fontes_publicas_liberadas' => ['tjba_carteira_cnpj', 'tjba_pje_primeiro_grau']]);
    $lista = new TjbaCarteiraCnpjFonte;
    $pje = new TjbaPjePrimeiroGrauFonte;
    $router = new TribunalRouter(new FonteRegistry([$lista, $pje]));
    expect($router->resolver('80000010020268050001')->chave())->toBe($pje->chave())
        ->and($router->outrosAcervosPorDocumento($pje, '8.05', 1))->toBe([$lista])
        ->and($lista->aceitaPessoa())->toBe(['PJ'])->and($lista->aceitaNumeroProcesso())->toBeFalse()
        ->and($lista->aplicavelPara(['documento' => '08403652178']))->toBeFalse();
});

it('processa a captura real de 24412 CNJs dentro da memória do worker', function () {
    $api = json_decode(file_get_contents(getenv('TJBA_SMOKE_CERTIDAO_INSS_FILE')), true, 512, JSON_THROW_ON_ERROR);
    $this->mock(MinhaReceitaProvider::class)->shouldReceive('consultar')->once()->andReturn(new RespostaProvider('sucesso', 200,
        ['cnpj' => '29979036000140', 'razao_social' => 'INSTITUTO NACIONAL DO SEGURO SOCIAL', 'municipio' => 'BRASILIA', 'uf' => 'DF']));
    Http::preventStrayRequests();
    Http::fake(['portalcertidoesws.tjba.jus.br/*' => Http::response($api)]);
    $fonte = new TjbaCarteiraCnpjFonte;
    $r = app(TjbaCertidoesProvider::class)->consultar($fonte->slug(), $fonte->params(['cnpj' => '29979036000140']));
    $out = $fonte->normalizar($r->raw)[$fonte->chave()];
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['quantidade_linhas'])->toBe(24439)
        ->and($out['total_registros'])->toBe(24412)->and(count($out['registros']))->toBe(24412)
        ->and($out['total_detalhados'])->toBe(0)->and(memory_get_peak_usage(true))->toBeLessThan(256 * 1024 * 1024);
})->skip(! getenv('TJBA_SMOKE_CERTIDAO_INSS_FILE'), 'Captura real privada fornecida apenas no smoke de volume.');

it('recuperação complementar deduplica o CNJ já presente na lista cível sem prometer movimentos', function () {
    Http::preventStrayRequests();
    $this->mock(MinhaReceitaProvider::class)->shouldReceive('consultar')->twice()->andReturn(new RespostaProvider('sucesso', 200,
        ['cnpj' => '17844545000187', 'razao_social' => 'J A GOMES COMERCIO ATACADISTA, VAREJISTA E INDUSTRIA LTDA', 'municipio' => 'SALVADOR', 'uf' => 'BA']));
    $linha = ['processo' => '82243252720258050001', 'cpfCnpj' => '17844545000187', 'sistema' => 'PJE', 'instancia' => 1, 'classe' => 'Recuperação Judicial'];
    Http::fake(['*' => fn ($q) => Http::response(['numCertidao' => 'teste', 'situacao' => '1',
        'cnpj' => '17844545000187', 'tipoParticipacao' => '3', 'modeloCertidao' => $q['modeloCertidao'],
        'viewCertidaoCivelUnijudList' => [$linha, $linha]])]);
    $user = User::factory()->create();
    foreach ([new TjbaCarteiraCnpjFonte, new App\Services\Consultas\Fontes\Advocacia\TjbaCarteiraFalenciasCnpjFonte] as $fonte) {
        $r = app(TjbaCertidoesProvider::class)->consultar($fonte->slug(), $fonte->params(['cnpj' => '17844545000187']));
        expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['quantidade_linhas'])->toBe(2)
            ->and($r->raw['data'][0]['quantidade_processos'])->toBe(1);
        $out = $fonte->normalizar($r->raw)[$fonte->chave()];
        expect($out['total_detalhados'])->toBe(0)->and($out['mensagem'])->toContain('48 horas');
        app(PersistenciaProcessos::class)->gravar($fonte, $r->raw, $user->id);
    }
    expect(Processo::withoutGlobalScopes()->where('user_id', $user->id)->count())->toBe(1);
    Http::assertSent(fn ($q) => $q['modeloCertidao'] === '4' && $q['tipoParticipacao'] === '3');
    Http::assertSentCount(2);
});

it('catálogo e roteador incluem recuperação somente na descoberta PJ', function () {
    config(['consultas.providers.tjba_certidoes.carteira_cnpj_habilitada' => true,
        'consultas.providers.tjba_pje.habilitado' => true, 'services.twocaptcha.key' => 'teste',
        'advocacia.fontes_publicas_liberadas' => ['tjba_carteira_falencias_cnpj', 'tjba_pje_primeiro_grau']]);
    $fonte = new App\Services\Consultas\Fontes\Advocacia\TjbaCarteiraFalenciasCnpjFonte;
    $pje = new TjbaPjePrimeiroGrauFonte;
    $router = new TribunalRouter(new FonteRegistry([$fonte, $pje]));
    expect($fonte->pronta())->toBeTrue()->and($fonte->params(['cnpj' => '17844545000187'])['modelo'])->toBe('4')
        ->and($router->resolver('82243252720258050001')->chave())->toBe($pje->chave())
        ->and($router->outrosAcervosPorDocumento($pje, '8.05', 1))->toBe([$fonte])
        ->and($fonte->aceitaPessoa())->toBe(['PJ'])->and($fonte->aceitaNumeroProcesso())->toBeFalse();
});

it('lê a captura positiva real de recuperação judicial pelo conector final', function () {
    $api = json_decode(file_get_contents(getenv('TJBA_SMOKE_CERTIDAO_RECUPERACAO_FILE')), true, 512, JSON_THROW_ON_ERROR);
    Http::preventStrayRequests();
    $this->mock(MinhaReceitaProvider::class)->shouldReceive('consultar')->once()->andReturn(new RespostaProvider('sucesso', 200,
        ['cnpj' => '17844545000187', 'razao_social' => 'J A GOMES COMERCIO ATACADISTA, VAREJISTA E INDUSTRIA LTDA', 'municipio' => 'SALVADOR', 'uf' => 'BA']));
    Http::fake(['*' => Http::response($api)]);
    $fonte = new App\Services\Consultas\Fontes\Advocacia\TjbaCarteiraFalenciasCnpjFonte;
    $r = app(TjbaCertidoesProvider::class)->consultar($fonte->slug(), $fonte->params(['cnpj' => '17844545000187']));
    $out = $fonte->normalizar($r->raw)[$fonte->chave()];
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['quantidade_linhas'])->toBe(2)
        ->and($out['total_registros'])->toBe(1)->and($out['total_detalhados'])->toBe(0)
        ->and($r->raw['data'][0]['processos'][0]['processo'])->toBe('82243252720258050001')
        ->and($r->raw['data'][0]['processos'][0]['escopo_certidao']['modelo'])->toBe('4');
})->skip(! getenv('TJBA_SMOKE_CERTIDAO_RECUPERACAO_FILE'), 'Captura real privada de recuperação fornecida apenas no smoke.');
