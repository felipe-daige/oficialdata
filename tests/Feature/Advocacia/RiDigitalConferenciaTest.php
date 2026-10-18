<?php

use App\Models\CertidaoPedido;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Notifications\CertidaoProntaNotification;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\Contracts\FonteCertidaoDireta;
use App\Services\Consultas\Contracts\FonteExigeCodigoNoPdf;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoDiretaFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\RpaRiDigitalCertidaoProvider;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Services\Rpa\RpaClient;
use App\Services\Rpa\RpaDisponibilidade;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Robôs próprios do RI Digital — conferência (docs/provedores/onr/robos-matricula-certidao.md).
 * Pedido #85 (2026-10-08): o recibo do cartório saiu como certidão porque a revenda só baixa o
 * 1º anexo. Aqui a escolha é do documento que PROVA ser a certidão.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Queue::fake();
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
 * alfanuméricas e a ordem das listagens é a da tela — que nunca decide qual anexo é a certidão: só
 * quantos se examinam (teto), qual de DUAS provas vence (a primeira, e a conferência para nela) e o
 * desempate do fallback sem nome de arquivo (o último baixado).
 */

/**
 * O nó fake: a listagem devolve os anexos dados, NA ORDEM dada (a chave solta, ou o item inteiro para
 * simular `anexo_id` nulo com candidatos); o documento devolve a prova de cada um.
 *  - `$provas[chave] = null`: o anexo sumiu entre a listagem e o download (`VAZIO`);
 *  - `$falha['/onr/certidao/…']`: falha TODA chamada daquela rota; `$falha[chave]`: falha só o
 *    download daquele anexo, com o código dado;
 *  - `$nomes[chave]`: nome original do arquivo, campo OPCIONAL da resposta do documento;
 *  - `$numeroPedido`: como a listagem escreve o `numero_pedido`.
 */
function riNoFake(array $anexos, array $provas, array $falha = [], array $nomes = [], string $numeroPedido = 'P26100250427D'): void
{
    Http::fake(function ($req) use ($anexos, $provas, $falha, $nomes, $numeroPedido) {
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
                'numero_pedido' => $numeroPedido,
                'itens' => array_map(
                    fn ($anexo) => ['protocolo' => 'S26100270024D', 'status_origem' => 'Respondido'] + (is_array($anexo) ? $anexo : ['anexo_id' => $anexo]),
                    $anexos,
                ),
            ]] : []], 200);
        }
        $chave = (string) $req['anexo_id'];
        if (isset($falha[$chave])) {
            return Http::response(['estado' => 'FALHA', 'codigo' => $falha[$chave]], 200);
        }
        if ($provas[$chave] === null) {
            return Http::response(['estado' => 'VAZIO', 'anexo_id' => $chave], 200);
        }
        $corpo = [
            'estado' => 'SUCESSO', 'anexo_id' => $chave, 'arquivo' => "rpa/ridigital/certidao/P26100250427D/{$chave}.pdf",
            'sha256' => Storage::disk('local')->exists("rpa/ridigital/certidao/P26100250427D/{$chave}.pdf")
                ? hash('sha256', Storage::disk('local')->get("rpa/ridigital/certidao/P26100250427D/{$chave}.pdf"))
                : str_repeat('a', 64), 'prova' => $provas[$chave],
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

it('a certidão listada PRIMEIRO é a escolhida e a conferência PARA nela: o anexo seguinte nem é baixado', function () use ($prova) {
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
        // `anexos` é o que foi examinado até a parada: o recibo, depois da certidão, não entra.
        ->and($r->raw['data'][0]['anexos'])->toEqual([
            ['anexo_id' => 'KeyCertid2', 'nome_arquivo' => 'S26100270024D_52444574.pdf', 'prova' => $prova(true, 'validador_onr', 'GP4MD-3MDPV-HEDY6-L6XHN')],
        ])
        ->and(riChavesBaixadas())->toBe(['KeyCertid2']);
    Http::assertSentCount(1 + 1);
});

it('a certidão listada em SEGUNDO de três, depois de um sem prova, é a escolhida e o terceiro não é baixado', function () use ($prova) {
    riNoFake(['KeyRecibo1', 'KeyCertid2', 'KeyOutroDoc3'], [
        'KeyRecibo1' => $prova(false, 'recibo_cartorio'),
        'KeyCertid2' => $prova(true, 'validador_onr', 'GP4MD-3MDPV-HEDY6-L6XHN'),
        'KeyOutroDoc3' => $prova(false, 'desconhecido'),
    ]);

    $r = riConferirCertidao();

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['anexo_id'])->toBe('KeyCertid2')
        ->and(array_column($r->raw['data'][0]['anexos'], 'anexo_id'))->toBe(['KeyRecibo1', 'KeyCertid2'])
        ->and(riChavesBaixadas())->toBe(['KeyRecibo1', 'KeyCertid2']);
});

it('com DUAS provas, a primeira da listagem vence e a segunda nem é baixada', function () use ($prova) {
    riNoFake(['KeyCertid2', 'KeyCertid3'], [
        'KeyCertid2' => $prova(true, 'validador_onr', 'GP4MD-3MDPV-HEDY6-L6XHN'),
        'KeyCertid3' => $prova(true, 'validador_onr', '86X33-P6XAX-ADGT5-VLF95'),
    ]);

    $r = riConferirCertidao();

    expect($r->raw['data'][0]['anexo_id'])->toBe('KeyCertid2')
        ->and($r->raw['data'][0]['prova']['codigo'])->toBe('GP4MD-3MDPV-HEDY6-L6XHN')
        ->and(riChavesBaixadas())->toBe(['KeyCertid2']);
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

it('sem prova, o número do nome medido no portal concorre: só dígitos ou depois de "_"; certidao-<código>.pdf não', function (array $nomes, string $esperado) use ($prova) {
    $chaves = ['KeyAnexoA1', 'KeyAnexoB2', 'KeyAnexoC3'];
    riNoFake($chaves, array_fill_keys($chaves, $prova(false, 'desconhecido')), [], $nomes);

    expect(riConferirCertidao()->raw['data'][0]['anexo_id'])->toBe($esperado);
})->with([
    // Nomes medidos no #85 (2026-10-10): o recibo `52444573.pdf` e a certidão `certidao-<código>.pdf`.
    'só dígitos: o maior vence' => [['KeyAnexoA1' => '52444573.pdf', 'KeyAnexoB2' => '52444574.pdf'], 'KeyAnexoB2'],
    'só dígitos contra o formato com "_", comparado como número' => [['KeyAnexoA1' => 'S26100270024D_9876543.pdf', 'KeyAnexoB2' => '10234567.PDF'], 'KeyAnexoB2'],
    'o código da certidão não é número de idade: vale o último baixado' => [['KeyAnexoA1' => 'certidao-86X33-P6XAX-ADGT5-VLF95.pdf'], 'KeyAnexoC3'],
]);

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
    // A repetição é de um anexo SEM prova: a da certidão encerraria a conferência antes de ser pedida de novo.
    riNoFake([null, '../../etc', 'ab', str_repeat('x', 21), 'Key Com Espaco', "KeyNovaLinha\n", 'KeyRecibo1', 'KeyRecibo1', 'KeyCertid2'], [
        'KeyRecibo1' => $prova(false, 'recibo_cartorio'),
        'KeyCertid2' => $prova(true, 'validador_onr', 'GP4MD-3MDPV-HEDY6-L6XHN'),
    ]);

    $r = riConferirCertidao();

    expect(riChavesBaixadas())->toBe(['KeyRecibo1', 'KeyCertid2'])
        ->and($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['anexo_id'])->toBe('KeyCertid2');
});

/**
 * Um anexo que não se consegue baixar não decide o pedido: o que decide é a prova. Depois da certidão,
 * nada mais é baixado (não muda o resultado, só abriria um caminho de falha — um anexo extra, não-PDF ou
 * velho, que falha sempre, fazia o motor repetir até desistir com a certidão já na listagem). Antes dela,
 * a falha é lembrada e a conferência segue. Sessão caída ou nó fora do ar valem para TODO anexo: para na hora.
 */
it('falha em anexo DEPOIS da prova nem é alcançada: a conferência para na certidão', function () use ($prova) {
    riNoFake(['KeyCertid2', 'KeyFalha99'], ['KeyCertid2' => $prova(true, 'validador_onr', 'GP4MD-3MDPV-HEDY6-L6XHN')], ['KeyFalha99' => 'TIMEOUT']);

    $r = riConferirCertidao();

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['anexo_id'])->toBe('KeyCertid2')
        ->and(riChavesBaixadas())->toBe(['KeyCertid2']);
});

it('anexo que falha ANTES da certidão não derruba a conferência: segue e entrega a certidão', function (string $codigo) use ($prova) {
    riNoFake(['KeyFalha99', 'KeyCertid2'], ['KeyCertid2' => $prova(true, 'validador_onr', 'GP4MD-3MDPV-HEDY6-L6XHN')], ['KeyFalha99' => $codigo]);

    $r = riConferirCertidao();

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['anexo_id'])->toBe('KeyCertid2')
        ->and(array_column($r->raw['data'][0]['anexos'], 'anexo_id'))->toBe(['KeyCertid2'])
        ->and(riChavesBaixadas())->toBe(['KeyFalha99', 'KeyCertid2'])
        ->and($r->origemRespondeu)->toBeTrue();
})->with(['TIMEOUT', 'SELETOR_AUSENTE']);

it('sem prova e com um anexo que não deu para ler é retry: ele podia ser a certidão', function (array $chaves) use ($prova) {
    riNoFake($chaves, ['KeyRecibo1' => $prova(false, 'recibo_cartorio')], ['KeyFalha99' => 'TIMEOUT']);

    $r = riConferirCertidao();

    expect($r->status)->toBe('retry')
        ->and($r->raw['codigo'])->toBe('TIMEOUT')
        ->and($r->raw['etapa'])->toBe('documento')
        ->and($r->raw['anexo_id'])->toBe('KeyFalha99')
        // A chave pode valer como link do PDF no portal: a mensagem, que vai para `erro`, só a mostra mascarada.
        ->and($r->mensagem)->toContain('TIMEOUT')->toContain('no anexo Key…(10)')->not->toContain('KeyFalha99')
        ->and($r->billable)->toBeFalse()
        ->and($r->origemRespondeu)->not->toBeTrue()
        // A falha de um anexo não interrompe o exame dos outros: os DOIS foram pedidos, na ordem da listagem.
        ->and(riChavesBaixadas())->toBe($chaves);
})->with([
    'o recibo e depois o que falha' => [['KeyRecibo1', 'KeyFalha99']],
    'o que falha e depois o recibo' => [['KeyFalha99', 'KeyRecibo1']],
]);

it('com várias falhas e sem prova, o retry nomeia a PRIMEIRA', function () {
    riNoFake(['KeyFalhaA1', 'KeyFalhaB2'], [], ['KeyFalhaA1' => 'TIMEOUT', 'KeyFalhaB2' => 'SELETOR_AUSENTE']);

    $r = riConferirCertidao();

    expect($r->status)->toBe('retry')
        ->and($r->raw['codigo'])->toBe('TIMEOUT')
        ->and($r->raw['anexo_id'])->toBe('KeyFalhaA1')
        ->and(riChavesBaixadas())->toBe(['KeyFalhaA1', 'KeyFalhaB2']);
});

it('falha de sessão ou de transporte para a conferência na hora: o próximo anexo nem é pedido', function (string $codigo) use ($prova) {
    riNoFake(['KeyFalha99', 'KeyCertid2'], ['KeyCertid2' => $prova(true, 'validador_onr', 'GP4MD-3MDPV-HEDY6-L6XHN')], ['KeyFalha99' => $codigo]);

    $r = riConferirCertidao();

    expect($r->status)->toBe('retry')
        ->and($r->raw['codigo'])->toBe($codigo)
        ->and($r->raw['anexo_id'])->toBe('KeyFalha99')
        ->and($r->origemRespondeu)->not->toBeTrue()
        ->and(riChavesBaixadas())->toBe(['KeyFalha99']);
})->with(['SESSAO_EXPIRADA', 'RPA_INALCANCAVEL', 'RPA_NAO_CONFIGURADO']);

it('o protocolo casa sem importar a caixa nem os espaços, dos dois lados, e o nó recebe o normalizado', function (string $nosParams, string $naListagem) use ($prova) {
    riNoFake(['KeyCertid2'], ['KeyCertid2' => $prova(true, 'validador_onr', 'GP4MD-3MDPV-HEDY6-L6XHN')], [], [], $naListagem);

    $r = riConferirCertidao($nosParams);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['anexo_id'])->toBe('KeyCertid2')
        ->and($r->raw['data'][0]['numero_pedido'])->toBe('P26100250427D');
    // Listagem e documento: nenhuma chamada vai com o protocolo cru.
    Http::assertSentCount(1 + 1);
    Http::assertNotSent(fn ($req) => ($req['protocolo'] ?? null) !== 'P26100250427D');
})->with([
    'minúsculo e com espaços nos params' => ['  p26100250427d ', 'P26100250427D'],
    'minúsculo e com espaços na listagem' => ['P26100250427D', ' p26100250427d '],
    'os dois diferentes do canônico' => ['p26100250427d', "P26100250427D\n"],
]);

it('protocolo fora do formato do portal é fatal e não chama o nó: o robô só devolveria FORMA_INESPERADA, em retry sem fim', function (string $protocolo) {
    Http::fake();

    $r = riConferirCertidao($protocolo);

    expect($r->status)->toBe('fatal')
        ->and($r->httpCode)->toBe(422)
        ->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0);
    Http::assertNothingSent();
})->with([
    'poucos dígitos' => 'P1',
    'só dígitos' => '26100250427',
    'três letras no início' => 'PPP26100250427D',
    'duas letras no fim' => 'P26100250427DD',
    'espaço no meio' => 'P2610025 0427D',
    'letra no meio dos dígitos' => 'P261002A0427D',
    'caminho' => 'P26100250427D/../x',
]);

it('avisa no log quando a listagem traz mais anexos que o teto, e só então', function (int $quantos, bool $avisa) use ($prova) {
    config(['rpa.onr.ri_certidao_max_anexos' => 3]);
    $chaves = array_map(fn (int $n) => sprintf('KeyAnexo%02d', $n), range(1, $quantos));
    riNoFake($chaves, array_fill_keys($chaves, $prova(false, 'desconhecido')));
    Log::spy();

    riConferirCertidao();

    if ($avisa) {
        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($mensagem, $contexto = []) => str_contains($mensagem, 'teto')
            && ($contexto['protocolo'] ?? null) === 'P26100250427D' && ($contexto['anexos'] ?? null) === $quantos && ($contexto['teto'] ?? null) === 3);
    } else {
        Log::shouldNotHaveReceived('warning');
    }
})->with([
    'no teto, sem aviso' => [3, false],
    'um acima do teto' => [4, true],
    'cinco, teto três' => [5, true],
]);

it('avisa no log quando o robô não decidiu o anexo de um item (2 ou mais candidatos) e segue com os outros', function (array $candidatos, bool $avisa) use ($prova) {
    riNoFake([['anexo_id' => null, 'anexo_ids_candidatos' => $candidatos], 'KeyCertid2'], ['KeyCertid2' => $prova(true, 'validador_onr', 'GP4MD-3MDPV-HEDY6-L6XHN')]);
    Log::spy();

    $r = riConferirCertidao();

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['anexo_id'])->toBe('KeyCertid2')
        ->and(riChavesBaixadas())->toBe(['KeyCertid2']);
    if ($avisa) {
        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($mensagem, $contexto = []) => str_contains($mensagem, 'candidatos')
            && ($contexto['protocolo'] ?? null) === 'P26100250427D' && ($contexto['candidatos'] ?? null) === count($candidatos));
    } else {
        Log::shouldNotHaveReceived('warning');
    }
})->with([
    'dois candidatos' => [['KeyAmbigA1', 'KeyAmbigB2'], true],
    'três candidatos' => [['KeyAmbigA1', 'KeyAmbigB2', 'KeyAmbigC3'], true],
    'um candidato só' => [['KeyAmbigA1'], false],
    'nenhum candidato' => [[], false],
]);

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

function desligarDiretaRi(): void
{
    config(['advocacia.fontes_publicas_liberadas' => array_values(array_diff((array) config('advocacia.fontes_publicas_liberadas', []), ['registradores_certidao_direta']))]);
}

function liberarDiretaRi(string $chave): void
{
    config(['advocacia.fontes_publicas_liberadas' => array_merge((array) config('advocacia.fontes_publicas_liberadas', []), [$chave])]);
}

/** Pedido de certidão PROTOCOLADO PELA REVENDA (slug da InfoSimples) — a conferência própria tem de ler mesmo assim. */
function pedidoRiDaRevenda(): CertidaoPedido
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    ConsultaResultado::create([
        'consulta_lote_id' => $loteId, 'participante_id' => $participanteId,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['registradores_certidao' => ['status_consulta' => 'EM_EMISSAO', 'identificadores' => ['numero_pedido' => 'P26100250427D']]],
    ]);

    return CertidaoPedido::create([
        'user_id' => $userId, 'participante_id' => $participanteId, 'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197', 'tipo' => 'registradores_certidao',
        'slug_obter' => 'registradores/certid/download', 'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => 'P26100250427D'],
        'alvo_contexto' => ['matricula' => '19097', 'cartorio' => '1', 'municipio' => 'DOURADOS', 'uf' => 'MS'],
        'tentativas' => 0, 'consulta_lote_id' => $loteId,
        'solicitado_em' => now()->subMinutes(31), 'proxima_verificacao_em' => now()->subMinute(),
    ]);
}

it('a direta é conferente da certidão e não protocola', function () {
    desligarDiretaRi();
    $direta = app(FonteRegistry::class)->get('registradores_certidao_direta');

    expect($direta)->toBeInstanceOf(RegistradoresCertidaoDiretaFonte::class)
        ->toBeInstanceOf(FonteCertidaoDireta::class)
        ->toBeInstanceOf(FonteExigeCodigoNoPdf::class)
        ->and($direta->provider())->toBe('rpa_ridigital_certidao')
        ->and($direta->protocoloPronto())->toBeFalse()
        ->and($direta->pronta())->toBeFalse();

    liberarDiretaRi('registradores_certidao_direta');
    expect($direta->pronta())->toBeTrue();

    $vendida = app(FonteRegistry::class)->get('registradores_certidao');
    $resolver = app(CaminhoDiretoResolver::class);
    expect($resolver->conferenteDaEtapa2($vendida))->toBe($direta)
        ->and($resolver->efetiva($vendida, ['documento' => '19131243000197']))->toBe($vendida);
});

it('a direta não vira card próprio na vitrine e tem o rótulo da vendida', function () {
    $vitrine = collect(config('advocacia.grupos', []))->flatMap(fn ($g) => $g['fontes'] ?? []);

    expect($vitrine)->toContain('registradores_certidao')->not->toContain('registradores_certidao_direta')
        ->and(config('consultas.fonte_nome.registradores_certidao_direta'))->not->toBeNull()
        ->toBe(config('consultas.fonte_nome.registradores_certidao'));
});

it('com a conferência própria, a 1ª conferência da certidão sai em minutos', function () {
    desligarDiretaRi();
    $vendida = app(FonteRegistry::class)->get('registradores_certidao');
    expect($vendida->prazoInicialMinutos())->toBe((int) config('consultas.registradores.certidao_prazo_inicial_minutos', 30));

    liberarDiretaRi('registradores_certidao_direta');
    expect($vendida->prazoInicialMinutos())->toBe(1);
});

it('pedido da REVENDA é conferido pelo robô e entrega a certidão, não o recibo', function () use ($prova) {
    Notification::fake();
    Storage::fake('local');
    liberarDiretaRi('registradores_certidao_direta');
    Storage::disk('local')->put('rpa/ridigital/certidao/P26100250427D/KeyRecibo1.pdf', "%PDF-1.4\nPedido de Certidao\n%%EOF");
    Storage::disk('local')->put('rpa/ridigital/certidao/P26100250427D/KeyCertid2.pdf', pdfComValidador('GP4MD-3MDPV-HEDY6-L6XHN'));
    riNoFake(['KeyRecibo1', 'KeyCertid2'], [
        'KeyRecibo1' => $prova(false, 'recibo_cartorio'),
        'KeyCertid2' => $prova(true, 'validador_onr', 'GP4MD-3MDPV-HEDY6-L6XHN'),
    ]);
    $pedido = pedidoRiDaRevenda();

    app(CertidaoPedidoService::class)->verificar($pedido);

    $pedido->refresh();
    expect($pedido->estado)->toBe(CertidaoPedido::BAIXADA)
        ->and($pedido->certidao_codigo)->toBe('GP4MD-3MDPV-HEDY6-L6XHN');
    Notification::assertSentTo(User::find($pedido->user_id), CertidaoProntaNotification::class);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'infosimples'));
});

it('pedido ainda em aberto segue conferindo; sessão caída não gasta conferência', function () {
    Storage::fake('local');
    liberarDiretaRi('registradores_certidao_direta');

    riNoFake([], []);
    $pedido = pedidoRiDaRevenda();
    app(CertidaoPedidoService::class)->verificar($pedido);
    expect($pedido->refresh()->estado)->toBe(CertidaoPedido::PROCESSANDO)
        ->and($pedido->tentativas)->toBe(1);

    Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
    riNoFake([], [], ['/onr/certidao/listagem' => 'SESSAO_EXPIRADA']);
    $pedido->update(['proxima_verificacao_em' => now()->subMinute()]);
    app(CertidaoPedidoService::class)->verificar($pedido->refresh());
    expect($pedido->refresh()->tentativas)->toBe(1)
        ->and($pedido->tentativas_tecnicas)->toBe(1);
});

it('ri:certidao-conferir mostra os anexos e o escolhido, sem entregar nada e sem a chave do anexo', function () use ($prova) {
    riNoFake(['RecKey0001', 'CerKey0002'], [
        'RecKey0001' => $prova(false, 'recibo_cartorio'),
        'CerKey0002' => $prova(true, 'validador_onr', '86X33-P6XAX-ADGT5-VLF95'),
    ]);

    // A chave pode valer como link do PDF no portal (o robô nunca a publica): a saída só a mostra mascarada.
    $this->artisan('ri:certidao-conferir', ['protocolo' => 'P26100250427D'])
        ->expectsOutputToContain('Rec…(10)')
        ->expectsOutputToContain('escolhido: Cer…(10) → rpa/ridigital/certidao/P26100250427D/Cer…(10).pdf')
        ->doesntExpectOutputToContain('RecKey0001')
        ->doesntExpectOutputToContain('CerKey0002')
        ->assertSuccessful();
});

it('o log da conferência não carrega a chave do anexo, só a forma mascarada', function () use ($prova) {
    riNoFake(['AbcRecibo1', 'DefFalha99', 'GhiCertid2'], [
        'AbcRecibo1' => $prova(false, 'recibo_cartorio'),
        'GhiCertid2' => $prova(true, 'validador_onr', 'GP4MD-3MDPV-HEDY6-L6XHN'),
    ], ['DefFalha99' => 'TIMEOUT']);
    Log::spy();

    expect(riConferirCertidao()->raw['data'][0]['anexo_id'])->toBe('GhiCertid2');

    Log::shouldHaveReceived('info')->once()->withArgs(function ($mensagem, $contexto = []) {
        $texto = json_encode($contexto, JSON_UNESCAPED_UNICODE);

        return str_contains($mensagem, 'conferência da certidão')
            && ($contexto['anexos'] ?? null) === ['Abc…(10)', 'Def…(10)', 'Ghi…(10)']
            && ($contexto['escolhido'] ?? null) === 'Ghi…(10)'
            && ($contexto['falha'] ?? null) === 'TIMEOUT no anexo Def…(10)'
            && ! str_contains($texto, 'AbcRecibo1') && ! str_contains($texto, 'DefFalha99') && ! str_contains($texto, 'GhiCertid2');
    });
});

it('a chave mascarada mostra só os 3 primeiros caracteres e o tamanho', function (string $chave, string $mascarada) {
    expect(RpaRiDigitalCertidaoProvider::mascararChave($chave))->toBe($mascarada);
})->with([
    'chave de 10 do portal' => ['RedigidoA1', 'Red…(10)'],
    'chave longa' => [str_repeat('Ab', 10), 'AbA…(20)'],
    'curta demais para mostrar prefixo' => ['abc', '…(3)'],
]);

it('certidão própria rejeita documento fora do pedido ou com integridade inválida', function (string $arquivo, string $bytes, ?string $sha) {
    Storage::fake('local');
    Storage::disk('local')->put($arquivo, $bytes);
    $fonte = app(RegistradoresCertidaoDiretaFonte::class);

    expect($fonte->mapearObter([
        'numero_pedido' => 'P26100250427D', 'arquivo' => $arquivo, 'sha256' => $sha,
    ]))->toBe(['pronta' => false, 'bloco' => []]);
})->with([
    'outro pedido' => ['rpa/ridigital/certidao/P26100278497D/KeyCertid2.pdf', '%PDF-1.4', null],
    'travessia' => ['rpa/ridigital/certidao/P26100250427D/../KeyCertid2.pdf', '%PDF-1.4', null],
    'html' => ['rpa/ridigital/certidao/P26100250427D/KeyCertid2.pdf', '<html>login</html>', null],
    'hash divergente' => ['rpa/ridigital/certidao/P26100250427D/KeyCertid2.pdf', '%PDF-1.4', str_repeat('0', 64)],
    'hash ausente' => ['rpa/ridigital/certidao/P26100250427D/KeyCertid2.pdf', '%PDF-1.4', null],
]);

it('certidão própria aceita PDF íntegro e deixa a prova final para o motor', function () {
    Storage::fake('local');
    $arquivo = 'rpa/ridigital/certidao/P26100250427D/KeyCertid2.pdf';
    $bytes = pdfComValidador('GP4MD-3MDPV-HEDY6-L6XHN');
    Storage::disk('local')->put($arquivo, $bytes);
    $resultado = app(RegistradoresCertidaoDiretaFonte::class)->mapearObter([
        'numero_pedido' => 'P26100250427D', 'arquivo' => $arquivo, 'sha256' => hash('sha256', $bytes),
    ]);

    expect($resultado['pronta'])->toBeTrue()
        ->and(base64_decode($resultado['bloco']['comprovante_bytes_base64']))->toBe($bytes);
});

it('falta de configuração mantém a conferência própria sem chamar outro nó nem revenda', function (string $configuracao) {
    liberarDiretaRi('registradores_certidao_direta');
    config([$configuracao => '']);
    Http::fake();
    $vendida = app(FonteRegistry::class)->get('registradores_certidao');
    $direta = app(CaminhoDiretoResolver::class)->conferenteDaEtapa2($vendida);

    expect($direta)->toBeInstanceOf(RegistradoresCertidaoDiretaFonte::class)
        ->and($direta->pronta())->toBeTrue()
        ->and(riConferirCertidao()->status)->toBe('retry');
    Http::assertNothingSent();
})->with(['rpa.token', 'rpa.onr.base_url']);

it('metadados da direta conservam categoria e preço da fonte vendida', function () {
    foreach (['fonte_etapa', 'fontes'] as $campo) {
        expect(config("consultas.{$campo}.registradores_certidao_direta"))->not->toBeNull()
            ->toBe(config("consultas.{$campo}.registradores_certidao"));
    }
});

it('conferência própria retém recibo sem validador e não o entrega como certidão', function () use ($prova) {
    Notification::fake();
    Storage::fake('local');
    liberarDiretaRi('registradores_certidao_direta');
    Storage::disk('local')->put('rpa/ridigital/certidao/P26100250427D/KeyRecibo1.pdf', "%PDF-1.4\nPedido de Certidao\n%%EOF");
    riNoFake(['KeyRecibo1'], ['KeyRecibo1' => $prova(false, 'recibo_cartorio')]);
    $pedido = pedidoRiDaRevenda();

    app(CertidaoPedidoService::class)->verificar($pedido);

    expect($pedido->refresh()->estado)->toBe(CertidaoPedido::PROCESSANDO)
        ->and($pedido->certidao_codigo)->toBeNull();
    Notification::assertNotSentTo(User::find($pedido->user_id), CertidaoProntaNotification::class);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'infosimples'));
});

it('conferência própria usa 30 segundos e encerra por prazo em vez de esgotar 29 tentativas', function () {
    config([
        'consultas.registradores.certidao_prazo_inicial_minutos' => 30,
        'consultas.registradores.certidao_intervalo_longo_minutos' => 60,
        'consultas.registradores.certidao_max_verificacoes' => 24,
    ]);
    $fonte = app(RegistradoresCertidaoDiretaFonte::class);
    expect($fonte->intervaloVerificacaoSegundos())->toBe(30)
        ->and($fonte->limiteConferenciaEm(CarbonImmutable::parse('2026-08-12 10:30:00', 'America/Sao_Paulo'))
            ->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i'))->toBe('2026-08-17 10:32');
});

it('conferência sem e-mail segue a cada 30 segundos no domingo e não repete o ato pago', function () {
    Notification::fake();
    Storage::fake('local');
    liberarDiretaRi('registradores_certidao_direta');
    $this->travelTo(CarbonImmutable::parse('2026-10-18 11:00:00', 'America/Sao_Paulo'));
    riNoFake([], []);
    $pedido = pedidoRiDaRevenda();
    $pedido->update(['tentativas' => 29]);
    $service = app(CertidaoPedidoService::class);
    $service->verificar($pedido);
    expect($pedido->refresh()->estado)->toBe(CertidaoPedido::PROCESSANDO)
        ->and($pedido->tentativas)->toBe(30)
        ->and($pedido->proxima_verificacao_em->getTimestamp())->toBe(now()->addSeconds(30)->getTimestamp())
        ->and($pedido->correlacao['medicao_entrega']['ultima_conferencia_sem_pdf_em'])->toBe(now()->toIso8601String());
    \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\VerificarCertidaoPedidoJob::class,
        fn ($job) => $job->pedidoId === $pedido->id && $job->delay->getTimestamp() === now()->addSeconds(30)->getTimestamp());
    $service->verificar($pedido->fresh()); // claim impede dois workers de conferir o mesmo vencimento.
    Http::assertSentCount(1);
    $this->travel(29)->seconds();
    $service->verificar($pedido->fresh());
    Http::assertSentCount(1);
    $this->travel(1)->seconds();
    $service->verificar($pedido->fresh());
    Http::assertSentCount(2);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'infosimples') || str_ends_with($r->url(), '/onr/certidao/pedido'));
    Notification::assertNothingSent();
});

/**
 * Painel do cliente (`ResultadoDetalhePresenter::acompanhamentoPedido`) de uma certidão protocolada na
 * quarta 12/08/2026 às 10h30, com o cartório aberto (9h–16h, seg–sex, sem feriado), depois de `$feitas`
 * conferências que voltaram sem documento.
 */
function riPainelCertidao(int $feitas): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $loteId, 'participante_id' => $participanteId,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['registradores_certidao' => [
            'status_consulta' => 'EM_EMISSAO',
            'identificadores' => ['numero_pedido' => 'P26100250427D'],
            'consultado_em' => '2026-08-12T10:30:00-03:00',
            'previsao_entrega_em' => '2026-08-12T14:30:00-03:00',
        ]],
    ]);
    CertidaoPedido::create([
        'user_id' => $userId, 'participante_id' => $participanteId, 'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197', 'tipo' => 'registradores_certidao',
        'slug_obter' => 'registradores/certid/download',
        'estado' => $feitas > 0 ? CertidaoPedido::PROCESSANDO : CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => 'P26100250427D'], 'tentativas' => $feitas,
        'consulta_lote_id' => $loteId, 'solicitado_em' => now(), 'proxima_verificacao_em' => now()->addMinutes(5),
    ]);

    $bloco = collect(app(ResultadoDetalhePresenter::class)->blocos($resultado, ['registradores_certidao']))
        ->firstWhere('chave', 'registradores_certidao');

    return (array) ($bloco['acompanhamento'] ?? []);
}

function riConfigPainelCertidao(): void
{
    config([
        'consultas.registradores.expediente' => [
            'timezone' => 'America/Sao_Paulo', 'inicio' => '09:00', 'fim' => '16:00', 'dias' => [1, 2, 3, 4, 5], 'feriados' => [],
        ],
        'consultas.registradores.certidao_prazo_inicial_minutos' => 30,
        'consultas.registradores.certidao_intervalo_longo_minutos' => 60,
        'consultas.registradores.certidao_max_verificacoes' => 24,
        'consultas.registradores.certidao_prazo_entrega_minutos' => 240,
    ]);
}

/** "Conferência automática nº N": a nota diz o intervalo e o teto que o cliente lê. */
function riNotaProximaConferencia(array $painel, int $feitas): string
{
    return (string) (collect($painel['linha'] ?? [])->firstWhere('label', 'Conferência automática nº '.($feitas + 1))['nota'] ?? '');
}

/** O instante a partir do qual o valor volta sozinho, no relógio do cartório. */
function riDevolucaoDoPainel(array $painel): ?string
{
    $iso = collect($painel['linha'] ?? [])->firstWhere('label', 'Devolvemos o valor')['iso'] ?? null;

    return $iso === null ? null : CarbonImmutable::parse($iso)->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i');
}

it('com a conferência própria ligada, o painel do cliente mostra a cadência, o teto e a devolução de quem CONFERE', function () {
    riConfigPainelCertidao();
    liberarDiretaRi('registradores_certidao_direta');

    // A vendida diria "a cada 2 minutos… até 24" em toda conferência: o motor confere pela direta.
    foreach ([0, 1, 2, 3, 4, 5, 12, 13, 29] as $feitas) {
        expect(riNotaProximaConferencia(riPainelCertidao($feitas), $feitas))
            ->toContain('a cada 30 segundos', 'sem depender de e-mail')
            ->not->toContain('São até 29 conferências');
    }

    $painel = riPainelCertidao(2);
    expect(collect($painel['linha'])->pluck('label'))->toContain('Já conferimos 2×')
        // 2 + 5 + 10 + 15 + 30 + 8×30 + 16×60 = 1262 min úteis (~21 h): da quarta 10h30 à segunda 10h32 —
        // não os 48 min úteis (quarta 11h18) que a janela da vendida dava.
        ->and(riDevolucaoDoPainel($painel))->toBe('2026-08-17 10:32');
    expect(collect($painel['linha'])->firstWhere('label', 'Já conferimos 2×')['nota'])
        ->not->toContain('última conferência')
        ->toContain('Seguimos conferindo');
});

it('com a conferência própria desligada, o painel segue a cadência, o teto e a devolução da revenda', function () {
    riConfigPainelCertidao();
    desligarDiretaRi();

    foreach ([0 => 30, 1 => 30, 7 => 30, 8 => 60] as $feitas => $minutos) {
        expect(riNotaProximaConferencia(riPainelCertidao($feitas), $feitas))
            ->toContain("a cada {$minutos} minutos de expediente")
            ->toContain('São até 24 conferências');
    }

    $painel = riPainelCertidao(2);
    expect(collect($painel['linha'])->pluck('label'))->toContain('Já conferimos 2× de até 24')
        // 30 + 7×30 + 16×60 = 1200 min úteis: da quarta 10h30 à segunda 9h30.
        ->and(riDevolucaoDoPainel($painel))->toBe('2026-08-17 09:30');
});

it('a direta ligada antecipa só a 1ª conferência da vendida: o degrau denso da revenda continua o da config', function () {
    riConfigPainelCertidao();
    liberarDiretaRi('registradores_certidao_direta');
    $vendida = app(FonteRegistry::class)->get('registradores_certidao');
    $vendida->usarPrazoEntregaMinutos(null);

    expect($vendida->prazoInicialMinutos())->toBe(1)
        ->and($vendida->intervaloVerificacaoMinutos(1))->toBe(30)
        ->and($vendida->intervaloVerificacaoMinutos(7))->toBe(30)
        ->and($vendida->intervaloVerificacaoMinutos(8))->toBe(60)
        ->and($vendida->maxVerificacoes())->toBe(24);
});
