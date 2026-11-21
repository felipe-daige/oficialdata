<?php

use App\Models\IntegracaoStatus;
use App\Models\User;
use App\Notifications\VerificacaoSkynetAdmin;
use App\Services\Accounts\AccountService;
use App\Services\Consultas\Providers\SkynetProvider;
use App\Services\Consultas\Saude\FonteSaudeService;
use App\Services\Telegram\PonteClient;
use App\Services\Telegram\PonteIndisponivel;
use App\Services\Telegram\SkynetService;
use App\Services\Telegram\VerificacaoSkynet;
use App\Support\Telegram\ComandoSkynet;
use App\Support\Telegram\RespostaSkynet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

/**
 * Captcha anti-flood do bot (13/11/2026): 10 perguntas em 56 s, e o bot passou a responder
 * "Resolva o captcha" no lugar da ficha. Os três textos abaixo são os medidos naquela noite.
 */
defined('CAPTCHA_SKYNET_FLOOD') || define('CAPTCHA_SKYNET_FLOOD', '⚠️ Muitas consultas em pouco tempo. Resolva o captcha para continuar.');
defined('CAPTCHA_SKYNET_EXPIRADO') || define('CAPTCHA_SKYNET_EXPIRADO', '⏳ Verificação pendente. Faça uma consulta novamente em cerca de 2 minutos para receber um novo captcha.');
defined('CAPTCHA_SKYNET_PENDENTE') || define('CAPTCHA_SKYNET_PENDENTE', '🔐 Verificação pendente. Resolva o captcha para continuar.');

function captchaSkynetAdmin(): User
{
    $u = User::factory()->create(['is_admin' => true]);
    app(AccountService::class)->ensureForOwner($u);

    return $u;
}

/** Mensagem do chat no formato da ponte. */
function captchaSkynetMsg(int $id, string $texto, bool $minha = false, array $botoes = []): array
{
    return ['id' => $id, 'texto' => $texto, 'minha' => $minha, 'em' => null, 'botoes' => $botoes, 'arquivo' => null];
}

/** A ponte: `/perguntar` devolve `$resposta`; `/historico` devolve o chat atual de `$chat`. */
function captchaSkynetPonte(?array $resposta, array &$chat): void
{
    Http::fake(function (Request $req) use ($resposta, &$chat) {
        if (str_ends_with($req->url(), '/historico')) {
            return Http::response(['mensagens' => array_reverse($chat)]);
        }

        return Http::response(['enviada' => ['id' => 99], 'respondeu' => true, 'respostas' => [$resposta]]);
    });
}

beforeEach(function () {
    config()->set('consultas.providers.sollos.token', '');
    config()->set('telegram.ponte.ativa', true);
    config()->set('telegram.ponte.base_url', 'http://telegram:3100');
    config()->set('telegram.ponte.token', 'ponte-teste');
    config()->set('telegram.ponte.peers', ['@Skynet07Robot']);
    config()->set('telegram.ponte.peer_padrao', '@Skynet07Robot');
    config()->set('telegram.skynet.comandos', array_fill_keys(array_column(ComandoSkynet::cases(), 'value'), true));

    $ordem = 1;
    foreach (['investigativa_cpf', 'busca_cpf_por_nome', 'titular_telefone', 'titular_email', 'confirmacao_veicular', 'cnd_federal'] as $chave) {
        IntegracaoStatus::create([
            'chave' => $chave, 'nome' => $chave, 'grupo' => IntegracaoStatus::GRUPO_CONSULTAS,
            'ordem' => $ordem++, 'status' => IntegracaoStatus::STATUS_OPERACIONAL,
            'origem' => IntegracaoStatus::ORIGEM_AUTO,
        ]);
    }

    Notification::fake();
});

it('reconhece os três textos de captcha medidos e não confunde ficha com eles', function () {
    foreach ([CAPTCHA_SKYNET_FLOOD, CAPTCHA_SKYNET_EXPIRADO, CAPTCHA_SKYNET_PENDENTE] as $texto) {
        expect(RespostaSkynet::pediuVerificacao('/nome', $texto))->toBeTrue()
            ->and(RespostaSkynet::pediuVerificacao('/cnpj', $texto))->toBeTrue();
    }

    foreach (['cpf3', 'nome', 'email', 'telefone', 'placa'] as $comando) {
        $ficha = file_get_contents(base_path("tests/Fixtures/Skynet/{$comando}.txt"));
        expect(RespostaSkynet::verificacaoPendente($ficha))->toBeFalse()
            ->and(RespostaSkynet::pediuVerificacao("/{$comando}", $ficha.' captcha'))->toBeFalse();
    }
});

it('captcha trava o bot, tira as fontes da venda, avisa uma vez e não cobra', function () {
    $admin = captchaSkynetAdmin();
    $chat = [];
    captchaSkynetPonte(captchaSkynetMsg(7908, CAPTCHA_SKYNET_FLOOD, botoes: ['14', '10', '🔄 Trocar captcha']), $chat);

    $r = app(SkynetProvider::class)->consultar('/nome', ['argumento' => 'PESSOA TESTE']);

    expect($r->status)->toBe('fatal')
        ->and($r->foiFaturada())->toBeFalse()
        ->and($r->raw['erro'])->toBe('VERIFICACAO_PENDENTE')
        ->and(app(VerificacaoSkynet::class)->situacao()['captchas'])->toBe([7908])
        ->and(IntegracaoStatus::where('chave', 'busca_cpf_por_nome')->value('motivo_auto'))
        ->toStartWith(FonteSaudeService::MOTIVO_VERIFICACAO)
        ->and(IntegracaoStatus::where('chave', 'titular_email')->value('status'))->toBe(IntegracaoStatus::STATUS_FORA)
        ->and(IntegracaoStatus::where('chave', 'cnd_federal')->value('status'))->toBe(IntegracaoStatus::STATUS_OPERACIONAL);

    Notification::assertSentTo($admin, VerificacaoSkynetAdmin::class, fn ($n) => $n->estado === VerificacaoSkynetAdmin::PENDENTE);

    // Travado: a próxima consulta não manda nada ao bot e o admin não recebe outro aviso.
    Http::fake();
    $r2 = app(SkynetProvider::class)->consultar('/cpf3', ['argumento' => '11144477735']);

    expect($r2->status)->toBe('fatal')->and($r2->foiFaturada())->toBeFalse();
    Http::assertNothingSent();
    Notification::assertSentTimes(VerificacaoSkynetAdmin::class, 1);
});

it('a busca que não passa pelo motor também detecta o captcha e trava', function () {
    captchaSkynetAdmin();
    $chat = [];
    captchaSkynetPonte(captchaSkynetMsg(7910, CAPTCHA_SKYNET_EXPIRADO), $chat);

    try {
        (new SkynetService(new PonteClient))->consultar(ComandoSkynet::Nome, 'Pessoa Teste', 'localização de parte em execução');
        $this->fail('Deveria ter recusado.');
    } catch (PonteIndisponivel $e) {
        expect($e->codigo)->toBe('VERIFICACAO_PENDENTE')->and($e->retentavel())->toBeFalse();
    }

    // Desafio expirado não tem botão: nada a vigiar até alguém pedir outro pelo app.
    expect(app(VerificacaoSkynet::class)->situacao()['captchas'])->toBe([]);

    Http::fake();
    expect(fn () => (new SkynetService(new PonteClient))
        ->consultar(ComandoSkynet::Cpf, '111.444.777-35', 'localização de parte em execução'))
        ->toThrow(PonteIndisponivel::class);
    Http::assertNothingSent();
});

it('o vigia libera quando o desafio some do chat e reabre só o que o captcha derrubou', function () {
    captchaSkynetAdmin();

    // Caiu ANTES por outro motivo: resolver o captcha não prova que essa origem voltou.
    IntegracaoStatus::where('chave', 'titular_telefone')->first()->forceFill([
        'status' => IntegracaoStatus::STATUS_FORA, 'motivo_auto' => 'Origem sem resposta em 3 alvos',
    ])->save();

    $desafio = captchaSkynetMsg(7908, CAPTCHA_SKYNET_FLOOD, botoes: ['14', '🔄 Trocar captcha']);
    $chat = [captchaSkynetMsg(7900, 'ficha antiga'), captchaSkynetMsg(7907, '/nome X', minha: true), $desafio];
    captchaSkynetPonte($desafio, $chat);
    app(SkynetProvider::class)->consultar('/nome', ['argumento' => 'PESSOA TESTE']);

    // Desafio ainda no chat: segue travado.
    expect(app(VerificacaoSkynet::class)->vigiar())->toBeNull()
        ->and(app(VerificacaoSkynet::class)->pendente())->toBeTrue();

    // Resolvido no app: o bot apaga a mensagem do desafio.
    array_pop($chat);

    expect(app(VerificacaoSkynet::class)->vigiar())->toContain('sumiu')
        ->and(app(VerificacaoSkynet::class)->pendente())->toBeFalse()
        ->and(IntegracaoStatus::where('chave', 'busca_cpf_por_nome')->value('status'))->toBe(IntegracaoStatus::STATUS_OPERACIONAL)
        ->and(IntegracaoStatus::where('chave', 'titular_telefone')->value('status'))->toBe(IntegracaoStatus::STATUS_FORA);

    Notification::assertSentTimes(VerificacaoSkynetAdmin::class, 2);
    Notification::assertSentTo(User::where('is_admin', true)->first(), VerificacaoSkynetAdmin::class,
        fn ($n) => $n->estado === VerificacaoSkynetAdmin::LIBERADA);
});

it('desafio expirado: guarda o desafio novo pedido pelo app e libera quando ele some', function () {
    captchaSkynetAdmin();
    $chat = [captchaSkynetMsg(7909, '/nome X', minha: true), captchaSkynetMsg(7910, CAPTCHA_SKYNET_EXPIRADO)];
    captchaSkynetPonte(captchaSkynetMsg(7910, CAPTCHA_SKYNET_EXPIRADO), $chat);
    app(SkynetProvider::class)->consultar('/nome', ['argumento' => 'PESSOA TESTE']);

    // A pessoa manda uma consulta pelo app e recebe desafio novo, com botões.
    $chat[] = captchaSkynetMsg(7911, '/nome Y', minha: true);
    $chat[] = captchaSkynetMsg(7912, CAPTCHA_SKYNET_PENDENTE, botoes: ['3', '🔄 Trocar captcha']);

    expect(app(VerificacaoSkynet::class)->vigiar())->toBeNull()
        ->and(app(VerificacaoSkynet::class)->situacao()['captchas'])->toBe([7912]);

    array_pop($chat);

    expect(app(VerificacaoSkynet::class)->vigiar())->toContain('sumiu');
});

it('o vigia libera quando o bot volta a responder normalmente a uma mensagem nossa', function () {
    captchaSkynetAdmin();
    $chat = [captchaSkynetMsg(7910, CAPTCHA_SKYNET_EXPIRADO)];
    captchaSkynetPonte(captchaSkynetMsg(7910, CAPTCHA_SKYNET_EXPIRADO), $chat);
    app(SkynetProvider::class)->consultar('/nome', ['argumento' => 'PESSOA TESTE']);

    // Mensagem do bot sem pergunta nossa depois do bloqueio (aviso diário dele) não libera.
    $chat[] = captchaSkynetMsg(7911, 'Novidades do bot: novos comandos disponíveis.');
    expect(app(VerificacaoSkynet::class)->vigiar())->toBeNull();

    $chat[] = captchaSkynetMsg(7912, '/nome Y', minha: true);
    $chat[] = captchaSkynetMsg(7913, CAPTCHA_SKYNET_PENDENTE, botoes: ['3']);
    expect(app(VerificacaoSkynet::class)->vigiar())->toBeNull();

    $chat[] = captchaSkynetMsg(7914, '/nome Z', minha: true);
    $chat[] = captchaSkynetMsg(7915, "• RESULTADO: 1\n• NOME: FULANO");

    expect(app(VerificacaoSkynet::class)->vigiar())->toContain('voltou a responder')
        ->and(app(VerificacaoSkynet::class)->pendente())->toBeFalse();
});

it('o comando vigia sem trava não toca na ponte, e liberar à mão destrava', function () {
    captchaSkynetAdmin();
    Http::fake();

    $this->artisan('skynet:verificacao', ['acao' => 'vigiar'])->assertSuccessful();
    Http::assertNothingSent();

    app(VerificacaoSkynet::class)->registrar(CAPTCHA_SKYNET_FLOOD, [captchaSkynetMsg(7908, CAPTCHA_SKYNET_FLOOD, botoes: ['1'])]);
    expect(IntegracaoStatus::where('chave', 'investigativa_cpf')->value('status'))->toBe(IntegracaoStatus::STATUS_FORA);

    $this->artisan('skynet:verificacao', ['acao' => 'status'])->expectsOutputToContain('PENDENTE')->assertSuccessful();
    $this->artisan('skynet:verificacao', ['acao' => 'liberar'])->expectsOutputToContain('Liberado')->assertSuccessful();

    expect(app(VerificacaoSkynet::class)->pendente())->toBeFalse()
        ->and(IntegracaoStatus::where('chave', 'investigativa_cpf')->value('status'))->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});
