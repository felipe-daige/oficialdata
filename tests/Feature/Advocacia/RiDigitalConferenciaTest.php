<?php

use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\RpaRiDigitalCertidaoProvider;
use App\Services\Rpa\RpaClient;
use App\Services\Rpa\RpaDisponibilidade;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

/**
 * Robôs próprios do RI Digital — conferência (docs/provedores/onr/robos-matricula-certidao.md).
 * Pedido #85 (2026-10-08): o recibo do cartório saiu como certidão porque a revenda só baixa o
 * 1º anexo. Aqui a escolha é do documento que PROVA ser a certidão.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'rpa.token' => 'tok',
        'rpa.onr.base_url' => 'http://rpa-onr:3000',
        'rpa.onr.conta' => 'pj-a1',
    ]);
});

it('espiar a listagem vai ao nó do ONR e não mexe no disjuntor da pesquisa prévia', function () {
    Http::fake(['rpa-onr:3000/*' => Http::response(['estado' => 'FALHA', 'codigo' => 'TIMEOUT'], 200)]);

    foreach (range(1, 3) as $_) {
        app(RpaClient::class)->riEspiar('certidao');
    }

    Http::assertSent(fn ($r) => $r->url() === 'http://rpa-onr:3000/onr/ridigital/espiar' && $r['servico'] === 'certidao');
    expect(app(RpaDisponibilidade::class)->disponivel())->toBeTrue();
});

it('espiar o detalhe de um pedido manda o IDPedido junto com o serviço', function () {
    Http::fake(['rpa-onr:3000/*' => Http::response(['estado' => 'SUCESSO'], 200)]);

    app(RpaClient::class)->riEspiar('certidao', '45468045');

    $enviados = Http::recorded()->map(fn ($par) => [$par[0]->url(), $par[0]->data()])->all();
    expect($enviados)->toBe([
        ['http://rpa-onr:3000/onr/ridigital/espiar', ['servico' => 'certidao', 'id_pedido' => '45468045']],
    ]);
});

it('espiar sem IDPedido não manda id_pedido: o nó lê a listagem', function () {
    Http::fake(['rpa-onr:3000/*' => Http::response(['estado' => 'SUCESSO'], 200)]);

    app(RpaClient::class)->riEspiar('certidao');
    app(RpaClient::class)->riEspiar('certidao', null);
    app(RpaClient::class)->riEspiar('certidao', '');

    $corpos = Http::recorded()->map(fn ($par) => $par[0]->data())->all();
    expect($corpos)->toBe([['servico' => 'certidao'], ['servico' => 'certidao'], ['servico' => 'certidao']]);
});

/**
 * Leitura da CERTIDÃO no nó do ONR: a listagem de "Meus pedidos" e o download de UM anexo. R$ 0 —
 * só lê. As duas rotas ficam FORA do disjuntor da Pesquisa Prévia (`ROTAS_ONR_FORA_DO_DISJUNTOR`).
 */
it('a listagem e o documento da certidão vão ao nó do ONR com protocolo e anexo', function () {
    Http::fake(['rpa-onr:3000/*' => Http::response(['estado' => 'SUCESSO', 'pedidos' => []], 200)]);

    $c = app(RpaClient::class);
    $c->riCertidaoListagem('P26100250427D');
    $c->riCertidaoDocumento('P26100250427D', '52444574');

    $enviados = Http::recorded()->map(fn ($par) => [$par[0]->url(), $par[0]->data()])->all();
    expect($enviados)->toBe([
        ['http://rpa-onr:3000/onr/certidao/listagem', ['protocolo' => 'P26100250427D']],
        ['http://rpa-onr:3000/onr/certidao/documento', ['protocolo' => 'P26100250427D', 'anexo_id' => '52444574']],
    ]);
});

it('a listagem da certidão sem protocolo não manda protocolo: o nó lê todos os pedidos', function () {
    Http::fake(['rpa-onr:3000/*' => Http::response(['estado' => 'SUCESSO'], 200)]);

    app(RpaClient::class)->riCertidaoListagem();
    app(RpaClient::class)->riCertidaoListagem(null);
    app(RpaClient::class)->riCertidaoListagem('');

    $corpos = Http::recorded()->map(fn ($par) => $par[0]->data())->all();
    expect($corpos)->toBe([[], [], []]);
});

// Os dois códigos que de fato abrem o disjuntor numa rota que o alimenta: `FONTE_EM_MANUTENCAO` na
// primeira, `TIMEOUT` na segunda seguida. Um código qualquer (`SELETOR_AUSENTE`) não o abriria nem
// com a rota registrada — a asserção passaria vazia.
it('falha na listagem ou no documento da certidão não abre o disjuntor da pesquisa prévia', function (string $codigo) {
    Http::fake(['rpa-onr:3000/*' => Http::response(['estado' => 'FALHA', 'codigo' => $codigo], 200)]);

    foreach (range(1, 3) as $_) {
        app(RpaClient::class)->riCertidaoListagem('P26100250427D');
        app(RpaClient::class)->riCertidaoDocumento('P26100250427D', '52444574');
    }

    $d = app(RpaDisponibilidade::class);
    expect($d->disponivel())->toBeTrue()
        ->and($d->falhasSeguidas())->toBe(0);
})->with(['FONTE_EM_MANUTENCAO', 'TIMEOUT']);

it('o teto do documento da certidão é o dela: o da VM não vaza para cá', function () {
    config([
        'rpa.onr.ri_listagem_timeout' => 91,
        'rpa.onr.ri_documento_timeout' => 241, // da VM
        'rpa.onr.ri_certidao_documento_timeout' => 151,
    ]);
    $tetos = [];
    Http::fake(function ($request, $options) use (&$tetos) {
        $tetos[basename($request->url())] = $options['timeout'];

        return Http::response(['estado' => 'SUCESSO'], 200);
    });

    app(RpaClient::class)->riCertidaoListagem('P26100250427D');
    app(RpaClient::class)->riCertidaoDocumento('P26100250427D', '52444574');

    expect($tetos)->toBe(['listagem' => 91, 'documento' => 151]);
});

it('a config declara o teto do documento da certidão e o máximo de anexos baixados por conferência', function () {
    expect(config('rpa.onr.ri_certidao_documento_timeout'))->toBeInt()->toBeGreaterThan(0)
        ->and(config('rpa.onr.ri_certidao_max_anexos'))->toBeInt()->toBeGreaterThan(0);
});

/**
 * Conferência própria da CERTIDÃO de inteiro teor (`RpaRiDigitalCertidaoProvider`). R$ 0: só lê.
 *
 * 🔴 O portal identifica cada anexo por uma CHAVE OPACA alfanumérica (`DownloadAnexosPedidos.aspx?c=`),
 * não por número: a chave não ordena nem diz a idade do anexo. Os números do pedido #85
 * (52444573/52444574) só aparecem no NOME do arquivo baixado. Por isso as chaves daqui são
 * alfanuméricas e a ordem das listagens é a da tela — que nunca decide qual anexo é a certidão.
 */

/**
 * O nó fake: a listagem devolve as chaves dadas, NA ORDEM dada; o documento devolve a prova de cada
 * uma. `$provas[chave] = null` é o anexo que sumiu entre a listagem e o download (`VAZIO`).
 * `$nomes[chave]` é o nome original do arquivo, campo OPCIONAL da resposta do documento.
 */
function riNoFake(array $anexos, array $provas, array $falha = [], array $nomes = []): void
{
    Http::fake(function ($req) use ($anexos, $provas, $falha, $nomes) {
        // Só o nó é simulado; o resto (ex.: a conferência do código no `assinador-web`) fica fora do ar.
        if (! str_contains($req->url(), 'rpa-onr:3000')) {
            return Http::response('', 503);
        }
        $rota = parse_url($req->url(), PHP_URL_PATH);
        if (isset($falha[$rota])) {
            return Http::response(['estado' => 'FALHA', 'codigo' => $falha[$rota]], 200);
        }
        if (str_ends_with($rota, '/listagem')) {
            return Http::response(['estado' => $anexos ? 'SUCESSO' : 'VAZIO', 'pedidos' => $anexos ? [[
                'numero_pedido' => 'P26100250427D',
                'itens' => array_map(fn ($chave) => ['protocolo' => 'S26100270024D', 'status_origem' => 'Respondido', 'anexo_id' => $chave], $anexos),
            ]] : []], 200);
        }
        $chave = (string) $req['anexo_id'];
        if ($provas[$chave] === null) {
            return Http::response(['estado' => 'VAZIO', 'anexo_id' => $chave], 200);
        }
        $corpo = [
            'estado' => 'SUCESSO', 'anexo_id' => $chave, 'arquivo' => "rpa/ridigital/certidao/P26100250427D/{$chave}.pdf",
            'sha256' => str_repeat('a', 64), 'prova' => $provas[$chave],
        ];
        if (isset($nomes[$chave])) {
            $corpo['nome_arquivo'] = $nomes[$chave];
        }

        return Http::response($corpo, 200);
    });
}

/** O provider como o motor o chama: o slug da conferência e o protocolo do pedido (o #85, por padrão). */
function riConferirCertidao(string $protocolo = 'P26100250427D')
{
    return app(RpaRiDigitalCertidaoProvider::class)->consultar(RpaRiDigitalCertidaoProvider::SLUG_CONFERIR, ['protocolo' => $protocolo]);
}

/** As chaves que o provider pediu ao nó para BAIXAR, na ordem em que pediu. */
function riChavesBaixadas(): array
{
    return Http::recorded()
        ->filter(fn ($par) => str_ends_with($par[0]->url(), '/documento'))
        ->map(fn ($par) => $par[0]['anexo_id'])
        ->values()
        ->all();
}

$prova = fn (bool $ok, string $tipo, ?string $codigo = null) => ['achado' => $ok, 'tipo' => $tipo, 'codigo' => $codigo];

it('escolhe o anexo que PROVA ser a certidão, não o primeiro da tela (pedido #85)', function () use ($prova) {
    riNoFake(['KeyRecibo1', 'KeyCertid2'], [
        'KeyRecibo1' => $prova(false, 'recibo_cartorio'),
        'KeyCertid2' => $prova(true, 'validador_onr', '86X33-P6XAX-ADGT5-VLF95'),
    ]);

    $r = riConferirCertidao();

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['anexo_id'])->toBe('KeyCertid2')
        ->and($r->raw['data'][0]['arquivo'])->toBe('rpa/ridigital/certidao/P26100250427D/KeyCertid2.pdf')
        ->and($r->raw['data'][0]['prova']['codigo'])->toBe('86X33-P6XAX-ADGT5-VLF95')
        ->and($r->raw['data'][0]['numero_pedido'])->toBe('P26100250427D')
        ->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0)
        ->and($r->origemRespondeu)->toBeTrue();
});

it('a certidão listada PRIMEIRO também é a escolhida: o recibo depois dela é examinado, não entregue', function () use ($prova) {
    riNoFake(['KeyCertid2', 'KeyRecibo1'], [
        'KeyCertid2' => $prova(true, 'validador_onr', 'GP4MD-3MDPV-HEDY6-L6XHN'),
        'KeyRecibo1' => $prova(false, 'recibo_cartorio'),
    ], [], [
        'KeyCertid2' => 'S26100270024D_52444574.pdf',
        'KeyRecibo1' => 'S26100270024D_52444573.pdf',
    ]);

    $r = riConferirCertidao();

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['anexo_id'])->toBe('KeyCertid2')
        ->and($r->raw['data'][0]['prova']['codigo'])->toBe('GP4MD-3MDPV-HEDY6-L6XHN')
        ->and($r->raw['data'][0]['nome_arquivo'])->toBe('S26100270024D_52444574.pdf')
        ->and($r->raw['data'][0]['anexos'])->toEqual([
            ['anexo_id' => 'KeyCertid2', 'nome_arquivo' => 'S26100270024D_52444574.pdf', 'prova' => $prova(true, 'validador_onr', 'GP4MD-3MDPV-HEDY6-L6XHN')],
            ['anexo_id' => 'KeyRecibo1', 'nome_arquivo' => 'S26100270024D_52444573.pdf', 'prova' => $prova(false, 'recibo_cartorio')],
        ]);
    Http::assertSentCount(1 + 2);
});

it('a certidão listada em SEGUNDO de três, entre dois anexos sem prova, é a escolhida', function () use ($prova) {
    riNoFake(['KeyRecibo1', 'KeyCertid2', 'KeyOutroDoc3'], [
        'KeyRecibo1' => $prova(false, 'recibo_cartorio'),
        'KeyCertid2' => $prova(true, 'validador_onr', 'GP4MD-3MDPV-HEDY6-L6XHN'),
        'KeyOutroDoc3' => $prova(false, 'desconhecido'),
    ]);

    $r = riConferirCertidao();

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['anexo_id'])->toBe('KeyCertid2')
        ->and(array_column($r->raw['data'][0]['anexos'], 'anexo_id'))->toBe(['KeyRecibo1', 'KeyCertid2', 'KeyOutroDoc3']);
});

it('só o recibo: sem prova em nenhum anexo, entrega o baixado para o motor RETER e avisar', function () use ($prova) {
    riNoFake(['KeyRecibo1'], ['KeyRecibo1' => $prova(false, 'recibo_cartorio')]);

    $r = riConferirCertidao();

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['anexo_id'])->toBe('KeyRecibo1')
        ->and($r->raw['data'][0]['prova']['achado'])->toBeFalse()
        ->and($r->origemRespondeu)->toBeTrue();
});

it('sem prova em nenhum anexo, entrega o de nome com o MAIOR número final, comparado como número', function () use ($prova) {
    $chaves = ['KeyAnexoA1', 'KeyAnexoB2', 'KeyAnexoC3'];
    riNoFake($chaves, array_fill_keys($chaves, $prova(false, 'desconhecido')), [], [
        'KeyAnexoA1' => 'S26100270024D_9876543.pdf',
        'KeyAnexoB2' => 'S26100270024D_10234567.PDF', // 8 dígitos: MAIOR como número, MENOR como texto
        'KeyAnexoC3' => 'S26100270024D_9998877.pdf',
    ]);

    $r = riConferirCertidao();

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['anexo_id'])->toBe('KeyAnexoB2')
        ->and($r->raw['data'][0]['nome_arquivo'])->toBe('S26100270024D_10234567.PDF')
        ->and($r->raw['data'][0]['prova']['achado'])->toBeFalse();
});

it('sem prova, nome de arquivo sem número final não concorre: vale o maior entre os que têm', function () use ($prova) {
    $chaves = ['KeyAnexoA1', 'KeyAnexoB2', 'KeyAnexoC3'];
    riNoFake($chaves, array_fill_keys($chaves, $prova(false, 'desconhecido')), [], [
        'KeyAnexoA1' => 'comprovante.pdf',
        'KeyAnexoB2' => 'S26100270024D_52444573.pdf',
        // KeyAnexoC3 vem sem nome_arquivo
    ]);

    $r = riConferirCertidao();

    expect($r->raw['data'][0]['anexo_id'])->toBe('KeyAnexoB2');
});

it('sem prova e sem nome_arquivo, entrega o ÚLTIMO baixado e não inventa o campo', function () use ($prova) {
    $chaves = ['KeyAnexoA1', 'KeyAnexoB2', 'KeyAnexoC3'];
    riNoFake($chaves, array_fill_keys($chaves, $prova(false, 'desconhecido')));

    $r = riConferirCertidao();

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['anexo_id'])->toBe('KeyAnexoC3')
        ->and($r->raw['data'][0])->not->toHaveKey('nome_arquivo')
        ->and($r->raw['data'][0]['anexos'])->toHaveCount(3)
        ->each->not->toHaveKey('nome_arquivo');
});

it('sem prova e com nomes sem número final em todos, entrega o ÚLTIMO baixado', function () use ($prova) {
    $chaves = ['KeyAnexoA1', 'KeyAnexoB2', 'KeyAnexoC3'];
    riNoFake($chaves, array_fill_keys($chaves, $prova(false, 'desconhecido')), [], [
        'KeyAnexoA1' => 'certidao.pdf',
        'KeyAnexoB2' => 'recibo.pdf',
        'KeyAnexoC3' => 'anexo.pdf',
    ]);

    $r = riConferirCertidao();

    expect($r->raw['data'][0]['anexo_id'])->toBe('KeyAnexoC3')
        ->and($r->raw['data'][0]['nome_arquivo'])->toBe('anexo.pdf');
});

it('o último BAIXADO não é o último da lista: anexo que sumiu no download (VAZIO) não conta', function () use ($prova) {
    riNoFake(['KeyAnexoA1', 'KeyAnexoB2', 'KeyAnexoC3'], [
        'KeyAnexoA1' => $prova(false, 'desconhecido'),
        'KeyAnexoB2' => $prova(false, 'desconhecido'),
        'KeyAnexoC3' => null,
    ]);

    $r = riConferirCertidao();

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['anexo_id'])->toBe('KeyAnexoB2')
        ->and(array_column($r->raw['data'][0]['anexos'], 'anexo_id'))->toBe(['KeyAnexoA1', 'KeyAnexoB2']);
});

it('anexo listado que não vem no download (VAZIO) segue em aberto, nunca falha', function () {
    riNoFake(['KeyAnexoA1'], ['KeyAnexoA1' => null]);

    $r = riConferirCertidao();

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->raw['errors'][0])->toStartWith(RpaRiDigitalCertidaoProvider::EM_ABERTO)
        ->and($r->origemRespondeu)->toBeTrue();
});

it('pedido fora da listagem ou sem anexo é EM ABERTO, nunca falha', function () {
    riNoFake([], []);

    $r = riConferirCertidao();

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->raw['errors'][0])->toStartWith(RpaRiDigitalCertidaoProvider::EM_ABERTO)
        ->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0)
        ->and($r->origemRespondeu)->toBeTrue();
    Http::assertSentCount(1);
});

it('a listagem sem o NOSSO pedido, só com outro, é em aberto: anexo de outro pedido nunca é examinado', function () use ($prova) {
    riNoFake(['KeyCertid2'], ['KeyCertid2' => $prova(true, 'validador_onr', 'GP4MD-3MDPV-HEDY6-L6XHN')]);

    $r = riConferirCertidao('P26100999999X');

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->raw['errors'][0])->toStartWith(RpaRiDigitalCertidaoProvider::EM_ABERTO);
    expect(riChavesBaixadas())->toBe([]);
});

it('sessão caída ou tela mudada é retry — o pedido pago nunca morre por isso', function (string $rota, string $codigo, string $etapa) use ($prova) {
    riNoFake(['KeyCertid2'], ['KeyCertid2' => $prova(true, 'validador_onr', 'GP4MD-3MDPV-HEDY6-L6XHN')], [$rota => $codigo]);

    $r = riConferirCertidao();

    expect($r->status)->toBe('retry')
        ->and($r->raw['codigo'])->toBe($codigo)
        ->and($r->raw['etapa'])->toBe($etapa)
        ->and($r->billable)->toBeFalse()
        // Falha do robô não declara que a origem respondeu: é justamente a queda que o breaker precisa ver.
        ->and($r->origemRespondeu)->not->toBeTrue();
})->with([
    'sessão caída na listagem' => ['/onr/certidao/listagem', 'SESSAO_EXPIRADA', 'listagem'],
    'tela mudada na listagem' => ['/onr/certidao/listagem', 'SELETOR_AUSENTE', 'listagem'],
    'timeout no download' => ['/onr/certidao/documento', 'TIMEOUT', 'documento'],
]);

it('examina no máximo ri_certidao_max_anexos anexos, na ordem da listagem', function (int $teto) use ($prova) {
    config(['rpa.onr.ri_certidao_max_anexos' => $teto]);
    $chaves = ['KeyAnexo01', 'KeyAnexo02', 'KeyAnexo03', 'KeyAnexo04', 'KeyAnexo05'];
    riNoFake($chaves, array_fill_keys($chaves, $prova(false, 'desconhecido')));

    riConferirCertidao();

    Http::assertSentCount(1 + $teto);
    expect(riChavesBaixadas())->toBe(array_slice($chaves, 0, $teto));
})->with([3, 2]);

it('só chave de anexo bem formada e sem repetição vai ao nó', function () use ($prova) {
    riNoFake([null, '../../etc', 'ab', str_repeat('x', 21), 'Key Com Espaco', "KeyNovaLinha\n", 'KeyCertid2', 'KeyCertid2', 'KeyRecibo1'], [
        'KeyCertid2' => $prova(true, 'validador_onr', 'GP4MD-3MDPV-HEDY6-L6XHN'),
        'KeyRecibo1' => $prova(false, 'recibo_cartorio'),
    ]);

    $r = riConferirCertidao();

    expect(riChavesBaixadas())->toBe(['KeyCertid2', 'KeyRecibo1'])
        ->and($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['anexo_id'])->toBe('KeyCertid2');
});

it('slug desconhecido ou protocolo vazio é fatal, sem chamar o nó e sem cobrar', function (string $slug, string $protocolo) {
    Http::fake();

    $r = app(RpaRiDigitalCertidaoProvider::class)->consultar($slug, ['protocolo' => $protocolo]);

    expect($r->status)->toBe('fatal')
        ->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0);
    Http::assertNothingSent();
})->with([
    'slug de outro serviço' => ['registradores/certid/pedido', 'P26100250427D'],
    'slug da visualização' => ['ri/vm/conferir', 'P26100250427D'],
    'protocolo vazio' => ['ri/certidao/conferir', ''],
    'protocolo só com espaços' => ['ri/certidao/conferir', '   '],
]);

it('o resolvedor entrega o provider da certidão pela chave própria, e o painel tem o rótulo dele', function () {
    riNoFake([], []);
    $provider = app(ProviderResolver::class)->resolver('rpa_ridigital_certidao');

    expect($provider->nome())->toBe('rpa_ridigital_certidao')
        ->and(RpaRiDigitalCertidaoProvider::SLUG_CONFERIR)->toBe('ri/certidao/conferir')
        ->and(config('provedores.rotulos.rpa_ridigital_certidao'))->toBe('RI Digital — certidão própria')
        // Passa pelo decorator de saúde e custo de todo provider resolvido sem estourar.
        ->and($provider->consultar('ri/certidao/conferir', ['protocolo' => 'P26100250427D'])->status)->toBe('nao_encontrado');
});
