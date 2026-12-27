<?php

use App\Models\IntegracaoStatus;
use App\Models\ProvedorSaldo;
use App\Models\User;
use App\Notifications\MensalidadeProvedorAdmin;
use App\Services\Accounts\AccountService;
use App\Services\Consultas\Fontes\Investigacao\InvestigativaCpfFonte;
use App\Services\Consultas\Providers\SkynetProvider;
use App\Services\Provedores\MensalidadeProvedorService;
use App\Services\Telegram\PonteClient;
use App\Services\Telegram\PonteIndisponivel;
use App\Services\Telegram\SkynetService;
use App\Support\Telegram\ComandoSkynet;
use App\Support\Telegram\RespostaSkynet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

// O painel lê o faturamento da Sollos (pós-pago); sem token o teste não sai para a rede.
beforeEach(fn () => config()->set('consultas.providers.sollos.token', ''));

/**
 * O bot do Telegram é pago por MÊS, não por chamada — e quando a mensalidade vence ele não
 * devolve erro: responde um texto de chat. Foi o lote 629 (2026-09-13): o aviso caiu como
 * "fora do formato", foi estornado e ninguém ficou sabendo que TODAS as buscas do bot estavam
 * mortas até alguém pagar.
 */
function textoPlanoSkynetExpirado(): string
{
    return 'Seu plano expirou. Por favor, renove o seu plano para continuar utilizando os nossos serviços.';
}

function adminMensalidade(): User
{
    $u = User::factory()->create(['is_admin' => true]);
    app(AccountService::class)->ensureForOwner($u);

    return $u;
}

function botRespondeMensalidade(string $texto): void
{
    Http::fake(['telegram:3100/*' => Http::response([
        'enviada' => ['id' => 1], 'respondeu' => true,
        'respostas' => [['id' => 2, 'texto' => $texto, 'minha' => false, 'em' => null, 'botoes' => []]],
    ])]);
}

beforeEach(function () {
    config()->set('telegram.ponte.ativa', true);
    config()->set('telegram.ponte.base_url', 'http://telegram:3100');
    config()->set('telegram.ponte.token', 'ponte-teste');
    config()->set('telegram.ponte.peers', ['@Skynet07Robot']);
    config()->set('telegram.ponte.peer_padrao', '@Skynet07Robot');
    config()->set('telegram.skynet.comandos', array_fill_keys(
        array_column(ComandoSkynet::cases(), 'value'),
        true,
    ));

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

it('reconhece o aviso de plano expirado, e não confunde ficha com ele', function () {
    expect(RespostaSkynet::planoExpirado(textoPlanoSkynetExpirado()))->toBeTrue()
        ->and(RespostaSkynet::planoExpirado(file_get_contents(base_path('tests/Fixtures/Skynet/telefone.txt'))))->toBeFalse();
});

it('plano expirado trava as fontes do bot, avisa o admin uma vez e manda o cliente ao WhatsApp', function () {
    $admin = adminMensalidade();
    botRespondeMensalidade(textoPlanoSkynetExpirado());

    $r = app(SkynetProvider::class)->consultar('/cpf3', ['argumento' => '11144477735']);

    // `fatal` e não `retry`: repetir sozinho só mandaria outra mensagem ao bot para ouvir o mesmo
    // aviso. Não faturada: o motor estorna o cliente.
    expect($r->status)->toBe('fatal')
        ->and($r->foiFaturada())->toBeFalse()
        ->and($r->mensagem)->toContain(config('support.whatsapp_url'));

    // O card do resultado diz a mesma coisa que a linha — sem isto ele diria só "não concluída".
    $bloco = (new InvestigativaCpfFonte)->normalizar($r->raw, $r->status)['investigativa_cpf'];
    expect($bloco['mensagem'])->toContain(config('support.whatsapp_url'));

    expect(app(MensalidadeProvedorService::class)->bloqueado('skynet'))->toBeTrue()
        ->and(IntegracaoStatus::where('chave', 'investigativa_cpf')->value('status'))->toBe(IntegracaoStatus::STATUS_FORA)
        ->and(IntegracaoStatus::where('chave', 'titular_email')->value('status'))->toBe(IntegracaoStatus::STATUS_FORA)
        // Fonte de outro provedor não tem nada com a mensalidade do bot.
        ->and(IntegracaoStatus::where('chave', 'cnd_federal')->value('status'))->toBe(IntegracaoStatus::STATUS_OPERACIONAL);

    Notification::assertSentTo($admin, MensalidadeProvedorAdmin::class);

    // Segunda tentativa: nada sai para o bot e o admin não recebe o aviso de novo.
    Http::fake();
    $r2 = app(SkynetProvider::class)->consultar('/cpf3', ['argumento' => '11144477735']);

    expect($r2->status)->toBe('fatal')->and($r2->foiFaturada())->toBeFalse();
    Http::assertNothingSent();
    Notification::assertSentTimes(MensalidadeProvedorAdmin::class, 1);
});

it('a busca que não passa pelo motor também detecta o plano expirado e trava', function () {
    adminMensalidade();
    botRespondeMensalidade(textoPlanoSkynetExpirado());

    try {
        (new SkynetService(new PonteClient))->consultar(ComandoSkynet::Nome, 'Pessoa Teste', 'localização de parte em execução');
        $this->fail('Deveria ter recusado.');
    } catch (PonteIndisponivel $e) {
        expect($e->codigo)->toBe('PLANO_EXPIRADO')
            ->and($e->retentavel())->toBeFalse()
            ->and($e->getMessage())->toContain(config('support.whatsapp_url'));
    }

    expect(app(MensalidadeProvedorService::class)->bloqueado('skynet'))->toBeTrue();

    // Travado: o canvas não chega a mandar a mensagem.
    Http::fake();
    expect(fn () => (new SkynetService(new PonteClient))
        ->consultar(ComandoSkynet::Cpf, '111.444.777-35', 'localização de parte em execução'))
        ->toThrow(PonteIndisponivel::class);
    Http::assertNothingSent();
});

it('registrar a mensalidade destrava e reabre só o que o plano derrubou', function () {
    adminMensalidade();
    $servico = app(MensalidadeProvedorService::class);

    // Caiu ANTES por outro motivo: pagar o bot não prova que essa origem voltou.
    IntegracaoStatus::where('chave', 'titular_telefone')->first()->forceFill([
        'status' => IntegracaoStatus::STATUS_FORA, 'motivo_auto' => 'Origem sem resposta em 3 alvos',
    ])->save();

    expect($servico->registrarExpiracao('skynet', textoPlanoSkynetExpirado()))->toBeTrue()
        ->and($servico->registrarExpiracao('skynet', textoPlanoSkynetExpirado()))->toBeFalse();

    $servico->registrarPagamento('skynet', 40.00, now(), null, 'Pix');

    expect($servico->bloqueado('skynet'))->toBeFalse()
        ->and(IntegracaoStatus::where('chave', 'investigativa_cpf')->value('status'))->toBe(IntegracaoStatus::STATUS_OPERACIONAL)
        ->and(IntegracaoStatus::where('chave', 'titular_telefone')->value('status'))->toBe(IntegracaoStatus::STATUS_FORA);
});

it('a mensalidade vale 30 dias a partir do pagamento e o vencimento por data não trava', function () {
    Carbon::setTestNow('2026-09-14 10:00:00');
    $servico = app(MensalidadeProvedorService::class);

    expect($servico->situacao('skynet')['estado'])->toBe(MensalidadeProvedorService::ESTADO_SEM_REGISTRO);

    $servico->registrarPagamento('skynet', 40.00, now());

    $s = $servico->situacao('skynet');
    expect($s['estado'])->toBe(MensalidadeProvedorService::ESTADO_EM_DIA)
        ->and($s['valido_ate']->toDateString())->toBe('2026-10-14')
        ->and($s['dias_restantes'])->toBe(30);

    Carbon::setTestNow('2026-10-12 08:00:00');
    expect($servico->situacao('skynet')['estado'])->toBe(MensalidadeProvedorService::ESTADO_VENCENDO)
        ->and($servico->situacao('skynet')['dias_restantes'])->toBe(2);

    Carbon::setTestNow('2026-10-15 08:00:00');
    expect($servico->situacao('skynet')['estado'])->toBe(MensalidadeProvedorService::ESTADO_VENCIDA)
        // Quem trava é o aviso do bot, não o calendário: o plano de lá pode durar horas a mais.
        ->and($servico->bloqueado('skynet'))->toBeFalse();

    Carbon::setTestNow();
});

it('lembrete avisa só quando está para vencer, uma vez por dia', function () {
    $admin = adminMensalidade();
    Carbon::setTestNow('2026-09-14 10:00:00');
    app(MensalidadeProvedorService::class)->registrarPagamento('skynet', 40.00, now());

    $this->artisan('provedores:verificar-mensalidades')->assertSuccessful();
    Notification::assertNothingSent();

    Carbon::setTestNow('2026-10-12 09:05:00');
    $this->artisan('provedores:verificar-mensalidades')->assertSuccessful();
    $this->artisan('provedores:verificar-mensalidades')->assertSuccessful();
    Notification::assertSentToTimes($admin, MensalidadeProvedorAdmin::class, 1);

    Carbon::setTestNow();
});

it('painel mostra a mensalidade e registra o pagamento', function () {
    $admin = adminMensalidade();
    $comum = User::factory()->create(['is_admin' => false]);
    app(AccountService::class)->ensureForOwner($comum);

    $this->actingAs($comum)->post('/app/admin/provedores/mensalidade', [
        'provedor' => 'skynet', 'valor_reais' => 40, 'pago_em' => '2026-09-14',
    ])->assertForbidden();

    $this->actingAs($admin)->get(route('app.admin.dinheiro', ['gaveta' => 'custos']))
        ->assertOk()
        ->assertSee('Bot do Telegram');

    $this->actingAs($admin)->post('/app/admin/provedores/mensalidade', [
        'provedor' => 'skynet', 'valor_reais' => 40, 'pago_em' => '2026-09-14',
    ])->assertRedirect();

    $linha = ProvedorSaldo::where('provedor', 'skynet')->where('tipo', ProvedorSaldo::TIPO_MENSALIDADE)->sole();
    expect($linha->valido_ate->toDateString())->toBe('2026-10-14')
        ->and((float) $linha->saldo_reais)->toBe(40.0)
        ->and($linha->registrado_por_user_id)->toBe($admin->id);

    // Provedor sem mensalidade no catálogo não vira mensalidade por digitação.
    $this->actingAs($admin)->post('/app/admin/provedores/mensalidade', [
        'provedor' => 'infosimples', 'valor_reais' => 40, 'pago_em' => '2026-09-14',
    ])->assertSessionHasErrors('provedor');
});
