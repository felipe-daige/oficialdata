<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Arquivos\ArquivoUsuarioService;
use App\Services\Consultas\ResultadoDetalhePresenter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * 🔴 O BCB só diz SE existem valores. Valor, banco e tipo ficam no SVR logado, que só o próprio
 * titular abre (gov.br prata/ouro + duas etapas; o manual do BCB veda terceiros). O caminho é o
 * titular salvar a tela e o usuário anexá-la ao resultado — lote 628, o primeiro positivo da base.
 */
beforeEach(function () {
    Storage::fake('local');
});

function resultadoBcb(User $user, bool $possui = true, string $tipoPessoa = 'PF'): ConsultaResultado
{
    $documento = $tipoPessoa === 'PF' ? '52998224725' : '19131243000197';

    $participante = Participante::firstOrCreate(
        ['user_id' => $user->id, 'documento' => $documento],
        ['cliente_id' => donoTeste($user->id), 'razao_social' => 'MARIA APARECIDA TESTE'],
    );

    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null,
        'fontes_selecionadas' => ['bcb_valores_receber'],
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 1.00, 'tab_id' => 't',
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => 'sucesso',
        'consultado_em' => now(),
        'resultado_dados' => [
            '_alvo_contexto' => [
                'documento' => $documento, 'tipo_pessoa' => $tipoPessoa, 'nome' => 'Maria Aparecida Teste',
            ],
            'bcb_valores_receber' => [
                'status' => $possui ? 'Positiva' : 'Negativa',
                'possui_valores_receber' => $possui,
                'nada_consta' => ! $possui,
            ],
        ],
    ]);
}

function blocoBcbDe(ConsultaResultado $resultado): ?array
{
    return collect((new ResultadoDetalhePresenter)->blocos($resultado->fresh()))
        ->firstWhere('chave', 'bcb_valores_receber');
}

it('o card positivo ensina o caminho e traz a mensagem pronta para o titular', function () {
    $user = User::factory()->create();
    $resultado = resultadoBcb($user);

    $svr = blocoBcbDe($resultado)['svr'] ?? null;

    expect($svr)->not->toBeNull()
        ->and($svr['mensagem_cliente'])->toContain('Olá, Maria!')
        ->and($svr['mensagem_cliente'])->toContain('valoresareceber.bcb.gov.br')
        ->and($svr['mensagem_cliente'])->toContain('Meus valores a receber')
        // O BCB avisa que não pede senha nem manda link: a mensagem não pode parecer golpe.
        ->and($svr['mensagem_cliente'])->toContain('não precisa me passar senha')
        // Cabe numa mensagem de WhatsApp sem rolar: foi a "mensagem gigante" que o dono rejeitou.
        ->and(mb_strlen($svr['mensagem_cliente']))->toBeLessThan(260)
        ->and($svr['upload_url'])->toBe(route('app.consulta.svr-tela.enviar', $resultado->id))
        ->and($svr['telas'])->toBe([]);
});

it('para CNPJ a mensagem pede o gov.br com a empresa vinculada', function () {
    $user = User::factory()->create();
    $svr = blocoBcbDe(resultadoBcb($user, true, 'PJ'))['svr'];

    expect($svr['mensagem_cliente'])->toContain('CNPJ vinculado')
        ->and($svr['mensagem_cliente'])->not->toContain('Olá, Maria!');
});

it('com valores o card não repete o parágrafo do Banco Central', function () {
    $user = User::factory()->create();
    $resultado = resultadoBcb($user);
    $dados = $resultado->resultado_dados;
    $dados['bcb_valores_receber']['mensagem'] = 'O CPF pesquisado tem valores a receber. Você precisa ter Conta gov.br...';
    $resultado->update(['resultado_dados' => $dados]);

    // O bloco do SVR já diz o que o parágrafo diz, e no celular ele eram 8 linhas em itálico.
    // O texto da origem continua no comprovante.
    expect(blocoBcbDe($resultado)['mensagem'])->toBeNull();
});

it('sem valores o card não oferece o caminho do SVR', function () {
    $user = User::factory()->create();

    expect(blocoBcbDe(resultadoBcb($user, false)))->not->toHaveKey('svr');
});

it('o dono anexa a tela do SVR e ela aparece no card', function () {
    $user = User::factory()->create();
    $resultado = resultadoBcb($user);

    $this->actingAs($user)
        ->post(route('app.consulta.svr-tela.enviar', $resultado->id), [
            'arquivo' => UploadedFile::fake()->create('svr.pdf', 120, 'application/pdf'),
        ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('success', true);

    $telas = $resultado->fresh()->resultado_dados['bcb_valores_receber']['svr_telas'];

    expect($telas)->toHaveCount(1)
        ->and($telas[0]['arquivo'])->toStartWith("arquivos/{$user->id}/")
        ->and($telas[0]['nome_original'])->toBe('svr.pdf')
        ->and($telas[0]['enviado_por'])->toBe($user->id);

    Storage::disk('local')->assertExists($telas[0]['arquivo']);

    $card = blocoBcbDe($resultado)['svr']['telas'];

    expect($card)->toHaveCount(1)
        ->and($card[0]['url'])->toBe(route('app.consulta.svr-tela.baixar', [$resultado->id, 0]))
        ->and($card[0]['disponivel'])->toBeTrue();

    $this->actingAs($user)
        ->get(route('app.consulta.svr-tela.baixar', [$resultado->id, 0]))
        ->assertOk();
});

it('outra conta não anexa nem baixa a tela', function () {
    $dono = User::factory()->create();
    $intruso = User::factory()->create();
    $resultado = resultadoBcb($dono);

    $this->actingAs($dono)->post(route('app.consulta.svr-tela.enviar', $resultado->id), [
        'arquivo' => UploadedFile::fake()->create('svr.pdf', 50, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertOk();

    $this->actingAs($intruso)->post(route('app.consulta.svr-tela.enviar', $resultado->id), [
        'arquivo' => UploadedFile::fake()->create('svr.pdf', 50, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertNotFound();

    $this->actingAs($intruso)
        ->get(route('app.consulta.svr-tela.baixar', [$resultado->id, 0]))
        ->assertNotFound();
});

it('recusa anexo em resultado sem valores, formato fora da lista e a sexta tela', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('app.consulta.svr-tela.enviar', resultadoBcb($user, false)->id), [
        'arquivo' => UploadedFile::fake()->create('svr.pdf', 50, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertUnprocessable();

    $resultado = resultadoBcb($user);

    $this->actingAs($user)->post(route('app.consulta.svr-tela.enviar', $resultado->id), [
        'arquivo' => UploadedFile::fake()->create('svr.exe', 50, 'application/octet-stream'),
    ], ['Accept' => 'application/json'])->assertUnprocessable();

    foreach (range(1, 5) as $i) {
        $this->actingAs($user)->post(route('app.consulta.svr-tela.enviar', $resultado->id), [
            'arquivo' => UploadedFile::fake()->image("tela-{$i}.png"),
        ], ['Accept' => 'application/json'])->assertOk();
    }

    $this->actingAs($user)->post(route('app.consulta.svr-tela.enviar', $resultado->id), [
        'arquivo' => UploadedFile::fake()->image('tela-6.png'),
    ], ['Accept' => 'application/json'])->assertUnprocessable();

    expect($resultado->fresh()->resultado_dados['bcb_valores_receber']['svr_telas'])->toHaveCount(5);
});

it('a tela conta na cota de Meus Arquivos e é recusada quando não cabe', function () {
    $user = User::factory()->create();
    $resultado = resultadoBcb($user);

    $arquivos = Mockery::mock(ArquivoUsuarioService::class, [app(\App\Services\Entitlements\EntitlementService::class)])
        ->makePartial();
    $arquivos->shouldReceive('quotaBytes')->andReturn(1024);
    app()->instance(ArquivoUsuarioService::class, $arquivos);

    $this->actingAs($user)->post(route('app.consulta.svr-tela.enviar', $resultado->id), [
        'arquivo' => UploadedFile::fake()->create('svr.pdf', 200, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertUnprocessable();

    expect($resultado->fresh()->resultado_dados['bcb_valores_receber'])->not->toHaveKey('svr_telas');
});

it('tela apagada em Meus Arquivos deixa de ser oferecida como disponível', function () {
    $user = User::factory()->create();
    $resultado = resultadoBcb($user);

    $this->actingAs($user)->post(route('app.consulta.svr-tela.enviar', $resultado->id), [
        'arquivo' => UploadedFile::fake()->create('svr.pdf', 50, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertOk();

    Storage::disk('local')->delete($resultado->fresh()->resultado_dados['bcb_valores_receber']['svr_telas'][0]['arquivo']);

    expect(blocoBcbDe($resultado)['svr']['telas'][0]['disponivel'])->toBeFalse();

    $this->actingAs($user)
        ->get(route('app.consulta.svr-tela.baixar', [$resultado->id, 0]))
        ->assertNotFound();
});

function anexarTelaSvr($teste, User $user, ConsultaResultado $resultado): void
{
    $teste->actingAs($user)->post(route('app.consulta.svr-tela.enviar', $resultado->id), [
        'arquivo' => UploadedFile::fake()->create('svr.pdf', 50, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertOk();
}

/**
 * Parte 2a: quem anexou a tela copia dela banco, valor e tipo, e o card mostra a tabela. A leitura
 * automática do PDF vem depois e só PRÉ-PREENCHE este mesmo formulário.
 */
it('registra o valor informado a partir da tela e o card mostra a tabela com total', function () {
    $user = User::factory()->create();
    $resultado = resultadoBcb($user);
    anexarTelaSvr($this, $user, $resultado);

    $this->actingAs($user)->postJson(route('app.consulta.svr-valores.registrar', $resultado->id), [
        'instituicao' => 'Banco do Brasil',
        'valor' => 'R$ 1.234,56',
        'tipo' => 'conta_encerrada',
        'contato' => '4004-0001',
    ])->assertOk()->assertJsonPath('success', true);

    $this->actingAs($user)->postJson(route('app.consulta.svr-valores.registrar', $resultado->id), [
        'instituicao' => 'Nubank',
        'valor' => '18,9',
        'tipo' => 'tarifa',
    ])->assertOk();

    $gravados = $resultado->fresh()->resultado_dados['bcb_valores_receber']['svr_valores'];

    expect($gravados)->toHaveCount(2)
        ->and($gravados[0]['valor'])->toBe(1234.56)
        ->and($gravados[0]['informado_por'])->toBe($user->id)
        ->and($gravados[1]['valor'])->toBe(18.9)
        ->and($gravados[1])->not->toHaveKey('contato');

    $svr = blocoBcbDe($resultado)['svr'];

    expect($svr['valores'][0]['instituicao'])->toBe('Banco do Brasil')
        ->and($svr['valores'][0]['valor_formatado'])->toBe('R$ 1.234,56')
        ->and($svr['valores'][0]['tipo_rotulo'])->toBe('Conta corrente ou poupança encerrada com saldo')
        ->and($svr['valores'][0]['contato'])->toBe('4004-0001')
        ->and($svr['total_formatado'])->toBe('R$ 1.253,46')
        ->and($svr['pode_informar'])->toBeTrue();
});

it('valor entra sem anexo, com tipo da lista do BCB e número positivo', function () {
    $user = User::factory()->create();
    $resultado = resultadoBcb($user);

    $valido = ['instituicao' => 'Banco do Brasil', 'valor' => '10,00', 'tipo' => 'tarifa'];

    // O anexo é opcional: o titular pode ter mandado o print pelo WhatsApp ou dito por telefone.
    // Exigi-lo antes de digitar foi o que o dono do produto rejeitou em 2026-09-13.
    expect(blocoBcbDe($resultado)['svr']['pode_informar'])->toBeTrue();

    foreach ([
        ['tipo' => 'poupanca_inventada'],
        ['valor' => '0'],
        ['valor' => 'muito dinheiro'],
        ['instituicao' => ''],
    ] as $invalido) {
        $this->actingAs($user)->postJson(route('app.consulta.svr-valores.registrar', $resultado->id), [...$valido, ...$invalido])
            ->assertUnprocessable();
    }

    $this->actingAs(User::factory()->create())
        ->postJson(route('app.consulta.svr-valores.registrar', $resultado->id), $valido)
        ->assertNotFound();

    $this->actingAs($user)->postJson(route('app.consulta.svr-valores.registrar', resultadoBcb($user, false)->id), $valido)
        ->assertUnprocessable();

    expect($resultado->fresh()->resultado_dados['bcb_valores_receber'])->not->toHaveKey('svr_valores');

    $this->actingAs($user)->postJson(route('app.consulta.svr-valores.registrar', $resultado->id), $valido)
        ->assertOk();
});

it('remove um valor digitado errado, só pelo dono', function () {
    $user = User::factory()->create();
    $resultado = resultadoBcb($user);
    anexarTelaSvr($this, $user, $resultado);

    foreach (['Banco A', 'Banco B'] as $banco) {
        $this->actingAs($user)->postJson(route('app.consulta.svr-valores.registrar', $resultado->id), [
            'instituicao' => $banco, 'valor' => '5,00', 'tipo' => 'outros',
        ])->assertOk();
    }

    $this->actingAs(User::factory()->create())
        ->deleteJson(route('app.consulta.svr-valores.remover', [$resultado->id, 0]))
        ->assertNotFound();

    $this->actingAs($user)
        ->deleteJson(route('app.consulta.svr-valores.remover', [$resultado->id, 0]))
        ->assertOk();

    $restantes = $resultado->fresh()->resultado_dados['bcb_valores_receber']['svr_valores'];

    expect($restantes)->toHaveCount(1)
        ->and($restantes[0]['instituicao'])->toBe('Banco B');

    $this->actingAs($user)
        ->deleteJson(route('app.consulta.svr-valores.remover', [$resultado->id, 5]))
        ->assertNotFound();
});

it('a página do lote desenha o aviso, a tabela com total e o formulário', function () {
    $user = User::factory()->create();
    $resultado = resultadoBcb($user);
    anexarTelaSvr($this, $user, $resultado);

    $this->actingAs($user)->postJson(route('app.consulta.svr-valores.registrar', $resultado->id), [
        'instituicao' => 'Banco do Brasil', 'valor' => '1.234,56', 'tipo' => 'conta_encerrada',
    ])->assertOk();

    $this->actingAs($user)
        ->get("/app/consulta/lote/{$resultado->consulta_lote_id}")
        ->assertOk()
        ->assertSee('Quanto é e em qual banco?')
        ->assertSee('Só o titular vê, entrando com o gov.br dele')
        ->assertSee('Copiar mensagem')
        // Nada de caixa gigante com a mensagem: ela vai no botão.
        ->assertDontSee('<textarea', false)
        ->assertSee('Banco do Brasil')
        ->assertSee('R$ 1.234,56')
        ->assertSee('Conta corrente ou poupança encerrada com saldo')
        ->assertSee('Anotar outro valor')
        ->assertSee('Anotado por '.$user->name, false)
        ->assertDontSee('@if', false);
});
