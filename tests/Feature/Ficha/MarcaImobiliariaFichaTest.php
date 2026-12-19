<?php

use App\Models\AccountMember;
use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Ficha\MarcaImobiliaria;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * Marca da imobiliária no PDF (plano pago da Ficha, 15/12/2026): o dono envia a logo, o nome e uma linha de
 * contato em Plano e crédito, e todo relatório pedido depois sai com ela.
 */

function marcaConta(?string $plano = 'ficha_corretor', string $email = 'imob@exemplo.com'): User
{
    $u = User::factory()->create(['origem_cadastro' => 'ficha', 'email' => $email, 'name' => 'Imobiliária', 'sobrenome' => 'Centro', 'cpf' => '52998224725', 'credits' => 0]);
    app(AccountService::class)->ensureForOwner($u);
    if ($plano !== null) {
        $p = SubscriptionPlan::where('codigo', $plano)->firstOrFail();
        AccountSubscription::create(['user_id' => $u->id, 'subscription_plan_id' => $p->id, 'status' => AccountSubscription::STATUS_ATIVA,
            'ciclo' => 'mensal', 'creditos_inclusos_saldo' => 0, 'saldo_mensal_contratado' => $p->creditos_inclusos,
            'asaas_subscription_id' => 'sub_'.$u->id, 'iniciada_em' => now(), 'renova_em' => now()->addMonth()]);
    }

    return $u->fresh();
}

function marcaColega(User $dono): User
{
    $colega = User::factory()->create(['origem_cadastro' => 'ficha', 'email' => 'colega@exemplo.com']);
    AccountMember::create(['account_id' => app(AccountService::class)->ensureForOwner($dono)->account_id ?? $dono->ownedAccount->id, 'user_id' => $colega->id,
        'papel' => AccountMember::PAPEL_OPERADOR, 'permissoes' => AccountMember::permissoesPadrao(AccountMember::PAPEL_OPERADOR)]);

    return $colega->fresh();
}

function marcaLogo(int $l = 900, int $a = 300, string $tipo = 'png'): UploadedFile
{
    return UploadedFile::fake()->image('logo.'.$tipo, $l, $a);
}

beforeEach(function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    Storage::fake('local');
    Notification::fake();
    config(['app.ficha_compra' => true]);
    $this->h = 'https://fichadoimovel.com.br';
});

it('o dono com plano salva nome, contato e a logo, refeita em PNG pequeno; a API recebe tudo', function () {
    $dono = marcaConta();
    $svc = app(MarcaImobiliaria::class);
    $svc->salvar($dono, ['nome' => ' Imobiliária Centro ', 'contato' => 'CRECI 1234-J · (67) 99999-0000'], marcaLogo());

    $api = $svc->paraApi($dono);
    expect($api['nome'])->toBe('Imobiliária Centro')->and($api['contato'])->toBe('CRECI 1234-J · (67) 99999-0000');
    [$l, $a, $tipo] = getimagesizefromstring(base64_decode($api['logo']));
    expect($tipo)->toBe(IMAGETYPE_PNG)->and($l)->toBe(600)->and($a)->toBe(200);
});

it('sem plano, a marca é salva (16/12/2026) mas não vai sozinha no relatório; plano que acabou leva a marca junto', function () {
    $svc = app(MarcaImobiliaria::class);
    $sem = marcaConta(null);
    $svc->salvar($sem, ['nome' => 'Imobiliária Centro'], null);
    // Sem plano: o relatório pedido sai só com a Ficha; a marca vem pelo botão "Gerar com a minha marca", que cobra.
    expect($svc->paraApi($sem))->toBeNull()->and($svc->paraPdf($sem))->toBe(['nome' => 'Imobiliária Centro', 'contato' => null, 'logo' => null]);

    $dono = marcaConta('ficha_entrada', 'outra@exemplo.com');
    $svc->salvar($dono, ['nome' => 'Imobiliária Centro'], null);
    expect($svc->paraApi($dono))->toBe(['nome' => 'Imobiliária Centro', 'contato' => null, 'logo' => null]);

    AccountSubscription::where('user_id', $dono->id)->update(['status' => AccountSubscription::STATUS_CANCELADA, 'renova_em' => now()->subDay()]);
    expect($svc->paraApi($dono->fresh()))->toBeNull();
});

it('só o dono muda a marca; quem é da equipe vê e os relatórios dela também saem com a marca', function () {
    $dono = marcaConta('ficha_imobiliaria');
    $colega = marcaColega($dono);
    $svc = app(MarcaImobiliaria::class);
    $svc->salvar($dono, ['nome' => 'Imobiliária Centro'], marcaLogo());

    expect(fn () => $svc->salvar($colega, ['nome' => 'Outra'], null))->toThrow(RuntimeException::class, 'Só o dono da conta')
        ->and($svc->paraApi($colega)['nome'])->toBe('Imobiliária Centro');
    $this->actingAs($colega)->get($this->h.'/app/plano/marca/logo')->assertOk()->assertHeader('Content-Type', 'image/png');
});

it('arquivo que não é imagem é recusado com uma frase clara', function () {
    $dono = marcaConta();
    $this->actingAs($dono)->post($this->h.'/app/plano/marca', ['nome' => 'Imobiliária Centro', 'logo' => UploadedFile::fake()->create('logo.pdf', 20, 'application/pdf')])
        ->assertSessionHasErrors('logo');
    expect(app(MarcaImobiliaria::class)->da($dono))->toBeNull();
});

it('mantém a marca no perfil e fora de Plano e crédito com e sem assinatura', function () {
    $dono = marcaConta();
    $sem = marcaConta(null, 'sem@exemplo.com');
    foreach ([$dono, $sem] as $conta) {
        $this->actingAs($conta)->get($this->h.'/app/plano')->assertOk()
            ->assertDontSee('Sua marca no PDF')->assertDontSee('name="logo"', false)->assertDontSee('—');
    }

    $this->actingAs($dono)->get($this->h.'/app/perfil')->assertOk()->assertSee('Sua marca no PDF')->assertSee('name="logo"', false)
        ->assertSee('name="nome"', false)->assertSee('name="contato"', false);

    $this->actingAs($dono)->post($this->h.'/app/plano/marca', ['nome' => 'Imobiliária Centro', 'contato' => 'CRECI 1234-J', 'logo' => marcaLogo()])
        ->assertRedirect($this->h.'/app/perfil#marca')->assertSessionHas('status', 'Pronto. A sua marca está salva.');
    $this->actingAs($dono)->get($this->h.'/app/perfil')->assertSee('value="Imobiliária Centro"', false)->assertSee('/app/plano/marca/logo?v=', false);

    $this->actingAs($dono)->post($this->h.'/app/plano/marca/remover')->assertRedirect($this->h.'/app/perfil#marca');
    expect(app(MarcaImobiliaria::class)->da($dono))->toBeNull();

    $this->actingAs($sem)->get($this->h.'/app/perfil')->assertOk()->assertSee('Sua marca no PDF')->assertSee('name="logo"', false)
        ->assertSee("Sem plano, cada PDF com a sua marca custa R$\u{00A0}4,90, pago com o saldo da conta.")->assertDontSee('Faz parte dos planos');
    $this->actingAs($sem)->get($this->h.'/app/plano/marca/logo')->assertNotFound();
});

it('separa a marca dos dados pessoais no perfil e restringe a edição ao titular', function () {
    $dono = marcaConta();
    $perfil = $this->h.'/app/perfil';
    $url = $this->h.'/app/plano/marca';
    $this->actingAs($dono)->post($url, ['origem' => 'perfil', 'nome' => 'X'])
        ->assertRedirect($perfil.'#marca')->assertSessionHasErrors('nome', null, 'marca');
    $this->get($perfil)->assertOk()->assertSee('value="Imobiliária"', false)->assertSee('value="X"', false);
    $this->post($url, ['origem' => 'perfil', 'nome' => 'Casa Verde'])->assertRedirect($perfil.'#marca');
    $this->get($perfil)->assertSee('Casa Verde')->assertSee('Salvar a marca');
    $this->actingAs(marcaColega($dono))->get($perfil)->assertSee('Casa Verde')->assertDontSee('Salvar a marca');
    $this->actingAs($dono)->post($url.'/remover', ['origem' => 'perfil'])->assertRedirect($perfil.'#marca');
});
