<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\Trf3PjePrimeiroGrauFonte;
use App\Services\Consultas\PjeLegado\PonteNavegadorPje;
use App\Services\Consultas\Providers\PjeLegadoPortaisProvider;
use App\Services\Monitoramento\ElegibilidadeVarreduraJudicial;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/*
 * TRF3 pelo PJe 1.x, 1º grau (15/11/2026): a tela é a do TJCE, com o captcha desligado, mas o Akamai
 * segura o TLS de quem não é navegador. O Laravel monta o formulário e lê a relação; a ponte
 * `rpa/pje-transporte` só transporta, por `fetch` dentro do Chrome honesto. Medição em
 * docs/provedores/trf3/smokes.md.
 */

if (! function_exists('pjeTrf3Fixture')) {
    function pjeTrf3Fixture(string $nome): string
    {
        $html = file_get_contents(base_path('tests/Fixtures/TjcePje/'.$nome));

        return str_replace(['/pje1grau', '.8.06.'], ['/pje', '.4.03.'], $html);
    }
}

beforeEach(function () {
    config([
        'consultas.providers.pje_legado.portais.trf3.habilitado' => true,
        'consultas.providers.pje_legado.portais.trf3.busca_documento' => true,
        'consultas.providers.pje_legado.portais.trf3.max_fichas' => 0,
        'consultas.providers.pje_legado.portais.trf3.pausa_retentativa_ms' => 0,
        'consultas.providers.pje_legado.portais.trf3.pausa_entre_requisicoes_ms' => 0,
        'consultas.providers.pje_legado.portais.trf3.intervalo_minimo_s' => 0,
    ]);
    Http::preventStrayRequests();
});

it('busca por CNPJ no 1º grau do TRF3 sai inteira pela ponte do navegador, nunca por HTTP direto', function () {
    $pedidos = [];
    $ponte = Mockery::mock(PonteNavegadorPje::class);
    $ponte->shouldReceive('requisitar')->andReturnUsing(function (string $sessao, string $url, ?string $corpo) use (&$pedidos) {
        $pedidos[] = compact('sessao', 'url', 'corpo');

        return ['http' => 200, 'corpo' => pjeTrf3Fixture($corpo === null ? 'formulario-1g.html' : 'relacao-documento-1g.html')];
    });
    $ponte->shouldReceive('fechar')->once();
    $ponte->shouldReceive('desafiosResolvidos')->andReturn(0);
    app()->instance(PonteNavegadorPje::class, $ponte);

    $r = app(PjeLegadoPortaisProvider::class)->consultar('trf3-pje/primeiro-grau', ['documento' => '00000000000191']);
    parse_str((string) $pedidos[1]['corpo'], $post);
    $p = $r->raw['data'][0]['processos'][0];

    expect($r->status)->toBe('sucesso')
        ->and($pedidos[0]['url'])->toBe('https://pje1g.trf3.jus.br/pje/ConsultaPublica/listView.seam')
        ->and($pedidos[0]['corpo'])->toBeNull()
        ->and($post['fPP:dpDec:documentoParte'])->toBe('00.000.000/0001-91')
        ->and(array_unique(array_column($pedidos, 'sessao')))->toHaveCount(1)
        ->and($pedidos[0]['sessao'])->toMatch('/^[A-Za-z0-9]{10}$/')
        ->and($p['processo'])->toContain('.4.03.')
        ->and($p['grau'])->toBe(1);
    Http::assertNothingSent();
});

it('sem a ponte de pé a busca vira retry e nada sai por HTTP direto', function () {
    $ponte = Mockery::mock(PonteNavegadorPje::class);
    $ponte->shouldReceive('requisitar')->andReturnNull();
    $ponte->shouldReceive('fechar');
    $ponte->shouldReceive('desafiosResolvidos')->andReturn(0);
    app()->instance(PonteNavegadorPje::class, $ponte);

    expect(app(PjeLegadoPortaisProvider::class)->consultar('trf3-pje/primeiro-grau', ['documento' => '00000000000191'])->status)->toBe('retry');
    Http::assertNothingSent();
});

it('portal sem navegador segue por HTTP direto: a ponte não é tocada', function () {
    config(['consultas.providers.pje_legado.portais.tjma.pausa_retentativa_ms' => 0,
        'consultas.providers.pje_legado.portais.tjma.pausa_entre_requisicoes_ms' => 0]);
    $ponte = Mockery::mock(PonteNavegadorPje::class);
    $ponte->shouldNotReceive('requisitar');
    app()->instance(PonteNavegadorPje::class, $ponte);
    Http::fakeSequence()
        ->push(str_replace(['/pje1grau', '.8.06.'], ['/pje2g', '.8.10.'], file_get_contents(base_path('tests/Fixtures/TjcePje/formulario-1g.html'))))
        ->push(str_replace(['/pje1grau', '.8.06.'], ['/pje2g', '.8.10.'], file_get_contents(base_path('tests/Fixtures/TjcePje/relacao-documento-1g.html'))));

    expect(app(PjeLegadoPortaisProvider::class)->consultar('tjma-pje/segundo-grau', ['documento' => '00000000000191'])->status)->toBe('sucesso');
});

it('a ponte só responde com batimento recente e devolve a resposta do atendente', function () {
    Storage::fake('local');
    $ponte = new PonteNavegadorPje;

    expect($ponte->disponivel())->toBeFalse()
        ->and($ponte->requisitar('Abc1234567', 'https://pje1g.trf3.jus.br/pje/ConsultaPublica/listView.seam'))->toBeNull();
    expect(Storage::disk('local')->allFiles('rpa/pje-transporte/pedidos'))->toBe([]);

    Storage::disk('local')->put('rpa/pje-transporte/status.json', json_encode(['ts' => now()->toIso8601String()]));
    $id = '11111111-1111-4111-8111-111111111111';
    Str::createUuidsUsing(fn () => Uuid::fromString($id));
    Storage::disk('local')->put("rpa/pje-transporte/respostas/{$id}.json", json_encode(['http' => 200, 'corpo' => '<html>ok</html>']));

    try {
        $r = $ponte->requisitar('Abc1234567', 'https://pje1g.trf3.jus.br/pje/ConsultaPublica/listView.seam', 'a=1');
    } finally {
        Str::createUuidsNormally();
    }

    expect($ponte->disponivel())->toBeTrue()
        ->and($r)->toBe(['http' => 200, 'corpo' => '<html>ok</html>'])
        ->and(Storage::disk('local')->allFiles('rpa/pje-transporte'))->toBe(['rpa/pje-transporte/status.json']);
});

it('a fonte do 1º grau é federal da 3ª Região, busca por documento e entra na varredura de CNPJ', function () {
    $fonte = new Trf3PjePrimeiroGrauFonte;

    expect($fonte->chave())->toBe('trf3_pje_primeiro_grau')
        ->and($fonte->slug())->toBe('trf3-pje/primeiro-grau')
        ->and($fonte->provider())->toBe('pje_legado')
        ->and($fonte->tribunaisAtendidos())->toBe(['4.03'])
        ->and($fonte->grausAtendidos())->toBe([1])
        ->and($fonte->aceitaBuscaPorDocumento())->toBeTrue()
        ->and($fonte->origemPorExtenso())->toBe('O Tribunal Regional Federal da 3ª Região (TRF3)')
        ->and((new ElegibilidadeVarreduraJudicial)->evidencia($fonte, 'PJ'))->not->toBeNull()
        ->and(config('advocacia.esferas.trf3_pje_primeiro_grau'))->toBe('federal')
        ->and(config('orgaos.por_fonte.trf3_pje_primeiro_grau'))->toBe('trf3')
        ->and(array_map(fn ($f) => $f->chave(), app(FonteRegistry::class)->todas()))->toContain('trf3_pje_primeiro_grau');
});

it('o aviso de nenhum processo do TRF3 é nada consta, por documento e por número; outra mensagem segue falha', function () {
    $vazio = file_get_contents(base_path('tests/Fixtures/Trf3Pje/relacao-vazia-1g.html'));
    $ponte = Mockery::mock(PonteNavegadorPje::class);
    $ponte->shouldReceive('requisitar')->andReturnUsing(function (string $s, string $url, ?string $corpo) use (&$vazio) {
        return ['http' => 200, 'corpo' => $corpo === null ? pjeTrf3Fixture('formulario-1g.html') : $vazio];
    });
    $ponte->shouldReceive('fechar');
    $ponte->shouldReceive('desafiosResolvidos')->andReturn(0);
    app()->instance(PonteNavegadorPje::class, $ponte);
    $p = app(PjeLegadoPortaisProvider::class);

    expect($p->consultar('trf3-pje/primeiro-grau', ['documento' => '63112970000107'])->status)->toBe('nao_encontrado')
        ->and($p->consultar('trf3-pje/primeiro-grau', ['processo' => '5000001-23.2024.4.03.6100'])->status)->toBe('nao_encontrado');

    $vazio = str_replace('Sua pesquisa não encontrou nenhum processo disponível.', 'Erro inesperado no servidor.', $vazio);
    expect($p->consultar('trf3-pje/primeiro-grau', ['documento' => '63112970000107'])->status)->toBe('retry');
});

it('trava de ritmo: a segunda consulta ao TRF3 dentro do intervalo não vai à origem e volta retry', function () {
    config(['consultas.providers.pje_legado.portais.trf3.intervalo_minimo_s' => 90,
        'consultas.providers.pje_legado.portais.trf3.espera_ritmo_max_s' => 0]);
    \Illuminate\Support\Facades\Cache::forget('pje_legado:ritmo:trf3');
    $chamadas = 0;
    $ponte = Mockery::mock(PonteNavegadorPje::class);
    $ponte->shouldReceive('requisitar')->andReturnUsing(function (string $s, string $url, ?string $corpo) use (&$chamadas) {
        $chamadas++;

        return ['http' => 200, 'corpo' => pjeTrf3Fixture($corpo === null ? 'formulario-1g.html' : 'relacao-documento-1g.html')];
    });
    $ponte->shouldReceive('fechar');
    $ponte->shouldReceive('desafiosResolvidos')->andReturn(0);
    app()->instance(PonteNavegadorPje::class, $ponte);
    $p = app(PjeLegadoPortaisProvider::class);

    expect($p->consultar('trf3-pje/primeiro-grau', ['documento' => '00000000000191'])->status)->toBe('sucesso');
    $antes = $chamadas;
    $r = $p->consultar('trf3-pje/primeiro-grau', ['documento' => '00000000000191']);

    expect($r->status)->toBe('retry')
        ->and($r->mensagem)->toContain('ritmo')
        ->and($chamadas)->toBe($antes);
    \Illuminate\Support\Facades\Cache::forget('pje_legado:ritmo:trf3');
});
