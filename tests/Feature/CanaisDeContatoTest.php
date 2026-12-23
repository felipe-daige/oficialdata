<?php

use App\Models\User;
use App\Support\Marca;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/**
 * São DOIS canais, e a diferença é o telefone que toca.
 *
 * `support.whatsapp_url` é o celular pessoal de quem faz suporte TÉCNICO — só defeito da
 * plataforma chega lá. `support.comercial_*` é o número da empresa: público, comercial,
 * administrativo, LGPD e atendimento.
 *
 * Antes da separação existia uma chave só, e o rodapé da landing, os textos legais, o `llms.txt`,
 * o JSON-LD e o `/agendar` mandavam qualquer visitante para o celular pessoal.
 *
 * O teste guarda a fronteira com um número de SENTINELA em cada canal e, principalmente, com o
 * assert de AUSÊNCIA: é ele que pega a regressão silenciosa, porque trocar o link de volta não
 * quebra nada — a página continua respondendo 200 com o número errado.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('support.whatsapp_url', 'https://wa.me/5500000000001');
    config()->set('support.telefone', '(00) 00000-0001');
    config()->set('support.contact_label', 'Falar com o suporte');
    config()->set('support.comercial_whatsapp_url', 'https://wa.me/5500000000002');
    config()->set('support.comercial_telefone', '(00) 00000-0002');
    config()->set('support.comercial_label', 'Falar com a OficialData');
});

it('superfície pública só mostra o canal comercial', function (string $rota) {
    $html = get($rota)->assertOk()->getContent();

    expect($html)->toContain('5500000000002')
        ->and($html)->not->toContain('5500000000001');
})->with(['/', '/termos', '/privacidade', '/agendar', '/precos']);

it('mantém os canais comerciais no rodapé e nos dados institucionais da OficialData', function () {
    get('/sobre')->assertOk()->assertSee([
        'mailto:'.Marca::emailContato(), 'https://wa.me/5500000000002', '(00) 00000-0002',
        'systemSupportConfig', '"contactPoint"', '/llms.txt', route('agendar'),
    ], false);
});

it('não oferece o WhatsApp do plantão em falha interna na consulta pública', function () {
    app()->instance('request', Request::create('/consulta/11222333000181'));

    expect(view('errors.500')->render())->not->toContain('wa.me');
});

it('a tela de suporte da área logada é o canal técnico', function () {
    actingAs(User::factory()->create());

    $html = get('/app/suporte')->assertOk()->getContent();

    expect($html)->toContain('5500000000001')
        ->and($html)->toContain('(00) 00000-0001');
});

it('erro sem culpa nossa vai para a empresa; erro nosso vai para o suporte técnico', function () {
    // 404: quem caiu aqui veio de link velho ou endereço errado — não é defeito, é atendimento.
    $html404 = get('/rota-que-nao-existe-em-lugar-nenhum')->assertNotFound()->getContent();

    expect($html404)->toContain('5500000000002')
        ->and($html404)->not->toContain('5500000000001');

    // 500: quebrou do nosso lado. Este é o caso que EXISTE para tocar o celular do plantão.
    expect(view('errors.500')->render())
        ->toContain('5500000000001')
        ->not->toContain('5500000000002');
});

it('acesso, saldo e manutenção são conversa com a empresa, não com o plantão técnico', function (string $view) {
    // 401 (entre para continuar), 402 (saldo insuficiente) e 503 (em manutenção) não são defeito
    // para depurar: são acesso, cobrança e recado de operação.
    // A 503 lê o `Retry-After` do próprio erro para dizer quando volta — sem `$exception` ela nem
    // renderiza. As outras duas ignoram o parâmetro.
    $erro = new \Symfony\Component\HttpKernel\Exception\HttpException(503);

    expect(view($view, ['exception' => $erro])->render())
        ->toContain('5500000000002')
        ->not->toContain('5500000000001');
})->with(['errors.401', 'errors.402', 'errors.503']);
