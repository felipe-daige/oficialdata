<?php

use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * O comando existe para gastar dinheiro UMA vez e trazer a resposta certa: o pedido custou
 * emolumento e não há segundo tiro no orçamento. Se o veredito mentir — dizendo que a fonte
 * renderiza quando não renderiza — o smoke queima o emolumento e ainda entrega conclusão errada.
 */
beforeEach(function () {
    config()->set('consultas.providers.infosimples.base_url', 'https://api.infosimples.com/api/v2/consultas');
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('consultas.registradores.login', 'conta@exemplo.com');
    config()->set('consultas.registradores.senha', 'segredo');
    config()->set('consultas.registradores.tipo_login', '');
    Storage::fake('local');
});

function respostaDownload(array $data): void
{
    Http::fake([
        'api.infosimples.com/*' => Http::response([
            'code' => 200,
            'code_message' => 'A requisição foi processada com sucesso.',
            'header' => ['billable' => true, 'price' => 0.28],
            'data' => [$data],
        ], 200),
    ]);
}

it('exige numero_pedido antes de gastar chamada', function () {
    Http::fake();

    $this->artisan('consulta:probe-registradores-download', ['--force' => true])
        ->assertExitCode(1);

    Http::assertNothingSent();
});

it('aprova quando o conteúdo chega numa das candidatas que a fonte lê', function () {
    $chave = RegistradoresMatriculaFonte::CANDIDATAS_CONTEUDO[0];
    respostaDownload([$chave => str_repeat('MATRÍCULA 21916 ', 40), 'numero_pedido' => '999']);

    $this->artisan('consulta:probe-registradores-download', [
        '--numero-pedido' => '999', '--force' => true, '--trecho' => 0,
    ])
        ->expectsOutputToContain("acerta pela chave `{$chave}`")
        ->assertExitCode(0);
});

it('reprova e aponta a chave real quando não vem nem PDF nem candidata — o card sairia vazio', function () {
    respostaDownload([
        'numero_pedido' => '999',
        'corpo_matricula' => str_repeat('x', 900),
    ]);

    $this->artisan('consulta:probe-registradores-download', [
        '--numero-pedido' => '999', '--force' => true,
    ])
        ->expectsOutputToContain('sem `site_receipt` E sem nenhuma das candidatas')
        ->expectsOutputToContain('corpo_matricula (900 chars)')
        ->assertExitCode(0);
});

it('trata entrega só por site_receipt como forma esperada e avisa da expiração', function () {
    // Forma medida no pedido real VM030132758 (2026-08-11): PDF e nada de texto.
    respostaDownload([
        'numero_pedido' => 'VM030132758',
        'site_receipt' => 'https://exemplo.test/matricula.pdf',
        'informacoes_conta' => ['normalizado_creditos' => 1.92],
    ]);

    $this->artisan('consulta:probe-registradores-download', [
        '--numero-pedido' => 'VM030132758', '--force' => true,
    ])
        ->expectsOutputToContain('entrega por `site_receipt` (PDF)')
        ->expectsOutputToContain('EXPIRA em ~7 dias')
        ->doesntExpectOutputToContain('card vazio')
        ->assertExitCode(0);
});

it('manda numero_pedido e credencial, e nunca grava a senha no arquivo salvo', function () {
    respostaDownload(['conteudo' => 'texto da matrícula', 'numero_pedido' => '4242']);

    $this->artisan('consulta:probe-registradores-download', [
        '--numero-pedido' => '4242', '--force' => true, '--trecho' => 0,
    ])->assertExitCode(0);

    Http::assertSent(fn ($req) => str_contains($req->url(), 'registradores/matric/download')
        && $req['numero_pedido'] === '4242'
        && $req['email'] === 'conta@exemplo.com'
        && $req['senha'] === 'segredo');

    $arquivo = 'probes/registradores-download-4242.json';
    Storage::disk('local')->assertExists($arquivo);
    expect(Storage::disk('local')->get($arquivo))
        ->not->toContain('segredo')
        ->and(Storage::disk('local')->get($arquivo))->toContain('texto da matrícula');
});

it('não trata 200 sem data como sucesso de conteúdo', function () {
    Http::fake([
        'api.infosimples.com/*' => Http::response([
            'code' => 200, 'header' => ['billable' => true, 'price' => 0.28], 'data' => [],
        ], 200),
    ]);

    $this->artisan('consulta:probe-registradores-download', [
        '--numero-pedido' => '999', '--force' => true,
    ])
        ->expectsOutputToContain('ainda não assentou')
        ->assertExitCode(0);
});
