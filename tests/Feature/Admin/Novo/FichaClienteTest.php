<?php

use App\Models\Account;
use App\Models\AccountMember;
use App\Models\AccountSubscription;
use App\Models\AdminActionLog;
use App\Models\AssistenteConversa;
use App\Models\ConsultaLote;
use App\Models\SubscriptionPlan;
use App\Models\TrialQualificacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Admin\ConsoleContas;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function fcliAdmin(): User
{
    return User::factory()->create(['is_admin' => true, 'name' => 'Operadora', 'sobrenome' => 'Admin']);
}

/** @return array{0: User, 1: Account} */
function fcliConta(string $nome, array $dono = []): array
{
    $usuario = User::factory()->create(['name' => 'Dona', 'sobrenome' => 'de '.$nome] + $dono);
    $conta = Account::create(['owner_user_id' => $usuario->id, 'nome' => $nome]);
    AccountMember::create(['account_id' => $conta->id, 'user_id' => $usuario->id, 'papel' => AccountMember::PAPEL_OWNER]);

    return [$usuario, $conta];
}

function fcliMembro(Account $conta, string $nome, string $papel = AccountMember::PAPEL_OPERADOR): User
{
    $pessoa = User::factory()->create(['name' => $nome, 'sobrenome' => 'Membro']);
    AccountMember::create(['account_id' => $conta->id, 'user_id' => $pessoa->id, 'papel' => $papel, 'entrou_em' => now()]);

    return $pessoa;
}

function fcliPlano(string $codigo, string $nome, int $centavos): SubscriptionPlan
{
    return SubscriptionPlan::create([
        'codigo' => $codigo, 'nome' => $nome, 'preco_mensal_centavos' => $centavos, 'preco_anual_centavos' => $centavos * 12,
    ]);
}

/** Texto visível de um trecho, com espaços colapsados e o NBSP do dinheiro trocado por espaço. */
function fcliTexto(string $html): string
{
    return trim(preg_replace('/\s+/u', ' ', str_replace("\u{A0}", ' ', html_entity_decode(strip_tags($html)))));
}

/** HTML de um elemento pelo id (gaveta, bloco). */
function fcliTrecho(string $html, string $tag, string $id): string
{
    preg_match('/<'.$tag.'\b[^>]*id="'.preg_quote($id, '/').'".*?<\/'.$tag.'>/s', $html, $trecho);

    return $trecho[0] ?? '';
}

/**
 * O que o primeiro formulário da gaveta enviaria, como o navegador: campos com nome, caixas só
 * marcadas, o select pela opção marcada. Nomes com colchetes viram arrays (parse_str).
 *
 * @return array{acao: string, dados: array<string, mixed>}
 */
function fcliFormulario(string $html, string $gaveta): array
{
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR);
    $xp = new DOMXPath($dom);
    $form = $xp->query("//dialog[@id='{$gaveta}']//form")->item(0);
    expect($form)->not->toBeNull();

    $pares = [];
    foreach ($xp->query('.//input|.//select|.//textarea', $form) as $no) {
        $nome = $no->getAttribute('name');
        $tipo = strtolower($no->getAttribute('type'));
        if ($nome === '' || $no->hasAttribute('disabled') || in_array($tipo, ['submit', 'button'], true)) {
            continue;
        }
        if (in_array($tipo, ['checkbox', 'radio'], true) && ! $no->hasAttribute('checked')) {
            continue;
        }
        $valor = match ($no->nodeName) {
            'select' => ($xp->query('.//option[@selected]', $no)->item(0) ?? $xp->query('.//option', $no)->item(0))?->getAttribute('value') ?? '',
            'textarea' => $no->textContent,
            default => $no->getAttribute('value'),
        };
        $pares[] = urlencode($nome).'='.urlencode($valor);
    }
    parse_str(implode('&', $pares), $dados);

    return ['acao' => $form->getAttribute('action'), 'dados' => $dados];
}

afterEach(fn () => CarbonImmutable::setTestNow());

it('visitante vai para o login e quem não é admin recebe 403', function () {
    [$dono] = fcliConta('Escritório Aurora');

    $this->get(route('app.admin.cliente', $dono))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create(['is_admin' => false]))->get(route('app.admin.cliente', $dono))->assertForbidden();
});

it('admin abre a ficha do dono com saldo, plano e equipe', function () {
    [$dono, $conta] = fcliConta('Escritório Aurora', [
        'credits' => 125.5, 'email' => 'aurora@exemplo.com', 'telefone' => '(11) 98765-4321', 'cnpj' => '12345678000195',
    ]);
    $plano = fcliPlano('escritorio', 'Escritório', 29700);
    AccountSubscription::create([
        'user_id' => $dono->id, 'subscription_plan_id' => $plano->id, 'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal', 'iniciada_em' => now()->subMonth(), 'renova_em' => now()->addDays(5),
    ]);
    $membro = fcliMembro($conta, 'Bruno');

    expect(route('app.admin.cliente', $dono))->toBe(url('/app/admin/clientes/'.$dono->id));

    $html = $this->actingAs(fcliAdmin())->get(route('app.admin.cliente', $dono))
        ->assertOk()
        ->assertSee('Ficha do cliente')
        ->assertSee('Escritório Aurora')
        ->assertSeeText('aurora@exemplo.com')
        ->assertSee('12.345.678/0001-95')
        ->assertSee("R$\u{A0}125,50")
        ->assertSee('<span class="chip az">Escritório</span>', false)
        ->assertSee('Bruno Membro')
        ->assertSee('id="equipe"', false)
        ->assertSee('href="/app/whatsapp?telefone=11987654321"', false)
        ->assertSee('href="/app/admin/consultas?user='.$dono->id.'&amp;escopo=conta"', false)
        ->assertSee('href="'.e(route('app.admin.cliente', ['user' => $dono->id, 'acordo' => 1])).'"', false)
        ->getContent();

    // O menu marca Clientes como aba atual; a ficha não tem travessão.
    expect($html)->toMatch('/<a\b[^>]*href="'.preg_quote(route('app.admin.clientes'), '/').'"[^>]*aria-current="page"/')
        ->and($html)->not->toContain('—');

    $equipe = fcliTexto(fcliTrecho($html, 'section', 'equipe'));
    expect($equipe)->toContain('Dona de Escritório Aurora')->toContain('Dono')
        ->toContain('Bruno Membro')->toContain('Operador');
    expect(fcliTexto(fcliTrecho($html, 'section', 'ficha-plano')))
        ->toContain('Escritório · R$ 297,00 por mês')->toContain('Em dia')->toContain('Sem acordo personalizado');
});

it('sem telefone a ficha não oferece o WhatsApp', function () {
    [$dono] = fcliConta('Conta Sem Fone', ['telefone' => '']);

    $this->actingAs(fcliAdmin())->get(route('app.admin.cliente', $dono))
        ->assertOk()
        ->assertDontSee('/app/whatsapp?telefone=', false)
        ->assertDontSee('Falar no WhatsApp');
});

it('membro redireciona para a ficha do dono', function () {
    [$dono, $conta] = fcliConta('Escritório Aurora');
    $membro = fcliMembro($conta, 'Bruno');

    $this->actingAs(fcliAdmin())->get(route('app.admin.cliente', $membro))
        ->assertRedirect(route('app.admin.cliente', $dono).'#equipe');
});

it('membro com conta pessoal antiga também vai para a ficha da equipe', function () {
    [$dono, $conta] = fcliConta('Escritório Aurora');
    $membro = fcliMembro($conta, 'Bruno');
    Account::create(['owner_user_id' => $membro->id, 'nome' => 'Conta antiga do Bruno']);

    $this->actingAs(fcliAdmin())->get(route('app.admin.cliente', $membro))
        ->assertRedirect(route('app.admin.cliente', $dono).'#equipe');
});

it('usuário sem conta abre a ficha sem erro', function () {
    $pessoa = User::factory()->create(['name' => 'Carla', 'sobrenome' => 'Sem Conta', 'email' => 'carla@exemplo.com']);
    expect(Account::where('owner_user_id', $pessoa->id)->exists())->toBeFalse();

    $this->actingAs(fcliAdmin())->get(route('app.admin.cliente', $pessoa))
        ->assertOk()
        ->assertSee('Carla Sem Conta')
        ->assertSeeText('carla@exemplo.com')
        ->assertSee('Sem conta ainda')
        // A API, as fontes sensíveis e a Clara são da conta: sem conta não há o que liberar.
        ->assertDontSee(route('app.admin.usuarios.acesso-api', $pessoa), false)
        ->assertDontSee(route('app.admin.usuarios.fontes-sensiveis', $pessoa), false)
        ->assertDontSee(route('app.admin.usuarios.acesso-assistente', $pessoa), false)
        // Saldo, trial e plano são da pessoa e seguem na ficha.
        ->assertSee(route('app.admin.usuarios.creditar', $pessoa), false)
        ->assertSee(route('app.admin.usuarios.trial', $pessoa), false)
        ->assertSee(route('app.admin.usuarios.assinatura', $pessoa), false);
});

it('cada gaveta posta na rota de ação existente', function () {
    [$dono, $conta] = fcliConta('Escritório Aurora');
    $membro = fcliMembro($conta, 'Bruno');
    $membro->forceFill(['telefone_verificado_em' => null])->save();

    $html = $this->actingAs(fcliAdmin())->get(route('app.admin.cliente', $dono))->assertOk()->getContent();

    foreach (['creditar', 'trial', 'acesso-api', 'fontes-sensiveis', 'acesso-assistente', 'assinatura', 'bloquear', 'admin', 'impersonar'] as $acao) {
        expect($html)->toContain(route('app.admin.usuarios.'.$acao, $dono));
    }
    // A gaveta de cada pessoa da equipe traz as ações de usuário dela.
    foreach (['bloquear', 'admin', 'exigir-celular', 'confirmar-celular', 'suspeita', 'marketing', 'impersonar'] as $acao) {
        expect(fcliTrecho($html, 'dialog', 'pessoa-'.$membro->id))->toContain(route('app.admin.usuarios.'.$acao, $membro));
    }

    // Cada formulário leva a gaveta de volta para reabrir no erro, e o motivo obrigatório.
    foreach (['saldo-creditar', 'saldo-debitar', 'trial', 'api', 'fontes-sensiveis', 'assistente', 'assinatura', 'bloquear', 'admin', 'entrar', 'pessoa-'.$membro->id] as $gaveta) {
        $trecho = fcliTrecho($html, 'dialog', $gaveta);
        expect($trecho)->toContain('<input type="hidden" name="_gaveta" value="'.$gaveta.'">')
            ->and($trecho)->toMatch('/<textarea\b[^>]*name="motivo"[^>]*required[^>]*minlength="3"[^>]*maxlength="500"/')
            ->and($html)->toContain('data-abrir="'.$gaveta.'"');
    }
});

it('bloquear na gaveta da pessoa pede confirmação e fica separado das ações inofensivas', function () {
    [$dono, $conta] = fcliConta('Escritório Aurora');
    $membro = fcliMembro($conta, 'Bruno');
    $bloquear = route('app.admin.usuarios.bloquear', $membro);

    $gaveta = fcliTrecho($this->actingAs(fcliAdmin())->get(route('app.admin.cliente', $dono))->getContent(), 'dialog', 'pessoa-'.$membro->id);

    preg_match('/<div class="adm-lista-acoes">.*?<\/div>/s', $gaveta, $lista);
    preg_match('/<div class="adm-zona-perigo">.*?<\/div>/s', $gaveta, $zona);
    expect($lista[0] ?? '')->toContain(route('app.admin.usuarios.exigir-celular', $membro))->not->toContain($bloquear)
        ->and($zona[0] ?? '')->toMatch('/<button\b[^>]*class="odBotao perigo"[^>]*formaction="'.preg_quote($bloquear, '/').'"[^>]*data-confirmar="'.preg_quote(e('Bloquear Bruno Membro? A pessoa deixa de entrar e consultar.'), '/').'"/');

    // Desbloquear devolve o acesso: não pergunta.
    $membro->forceFill(['bloqueado_em' => now()])->save();
    $gaveta = fcliTrecho($this->actingAs(fcliAdmin())->get(route('app.admin.cliente', $dono))->getContent(), 'dialog', 'pessoa-'.$membro->id);
    expect($gaveta)->toContain('Desbloquear esta pessoa')->not->toContain('data-confirmar');
});

it('creditar pela ficha nova credita e volta para ela', function () {
    [$dono] = fcliConta('Escritório Aurora', ['credits' => 5]);

    $this->actingAs(fcliAdmin())
        ->from(route('app.admin.cliente', $dono))
        ->post(route('app.admin.usuarios.creditar', $dono), ['valor' => 10, 'motivo' => 'teste de ficha', '_gaveta' => 'saldo-creditar'])
        ->assertRedirect(route('app.admin.cliente', $dono))
        ->assertSessionHas('status');

    expect((float) $dono->fresh()->credits)->toBe(15.0);
});

it('debitar pela gaveta tira do saldo o valor positivo digitado', function () {
    [$dono] = fcliConta('Escritório Aurora', ['credits' => 50]);
    $admin = fcliAdmin();

    $html = $this->actingAs($admin)->get(route('app.admin.cliente', $dono))->assertOk()->getContent();
    $gaveta = fcliTrecho($html, 'dialog', 'saldo-debitar');
    expect($gaveta)->toContain('Debitar saldo')
        ->toMatch('/<input\b[^>]*name="valor"[^>]*min="0.01"/')
        ->and($html)->toContain('data-abrir="saldo-debitar"');

    $form = fcliFormulario($html, 'saldo-debitar');
    expect($form['acao'])->toBe(route('app.admin.usuarios.creditar', $dono))
        ->and($form['dados']['operacao'] ?? null)->toBe('debitar');

    $this->actingAs($admin)->from(route('app.admin.cliente', $dono))
        ->post($form['acao'], ['valor' => '20', 'motivo' => 'estorno manual'] + $form['dados'])
        ->assertRedirect(route('app.admin.cliente', $dono))
        ->assertSessionHasNoErrors();

    expect((float) $dono->fresh()->credits)->toBe(30.0);
});

it('creditar pela gaveta soma ao saldo o valor digitado', function () {
    [$dono] = fcliConta('Escritório Aurora', ['credits' => 50]);
    $admin = fcliAdmin();

    $html = $this->actingAs($admin)->get(route('app.admin.cliente', $dono))->assertOk()->getContent();
    $gaveta = fcliTrecho($html, 'dialog', 'saldo-creditar');
    expect($gaveta)->toContain('Creditar saldo')
        ->toMatch('/<input\b[^>]*name="valor"[^>]*min="0.01"/')
        ->not->toContain('name="operacao"')
        ->and($html)->toContain('data-abrir="saldo-creditar"');

    $form = fcliFormulario($html, 'saldo-creditar');
    $this->actingAs($admin)->from(route('app.admin.cliente', $dono))
        ->post($form['acao'], ['valor' => '20', 'motivo' => 'cortesia combinada'] + $form['dados'])
        ->assertSessionHasNoErrors();

    expect((float) $dono->fresh()->credits)->toBe(70.0);
});

it('formulário antigo sem operacao segue com o sinal do valor', function () {
    [$dono] = fcliConta('Escritório Aurora', ['credits' => 50]);
    $admin = fcliAdmin();

    $this->actingAs($admin)->from('/app/admin/usuarios/'.$dono->id)
        ->post(route('app.admin.usuarios.creditar', $dono), ['valor' => -20, 'motivo' => 'débito pela ficha antiga'])
        ->assertSessionHasNoErrors();
    expect((float) $dono->fresh()->credits)->toBe(30.0);

    $this->actingAs($admin)->from('/app/admin/usuarios/'.$dono->id)
        ->post(route('app.admin.usuarios.creditar', $dono), ['valor' => 5, 'motivo' => 'crédito pela ficha antiga'])
        ->assertSessionHasNoErrors();
    expect((float) $dono->fresh()->credits)->toBe(35.0);
});

it('ação que voltava para a ficha antiga volta para a nova quando saiu dela', function () {
    [$dono, $conta] = fcliConta('Escritório Aurora');
    $admin = fcliAdmin();

    $this->actingAs($admin)
        ->from(route('app.admin.cliente', $dono))
        ->post(route('app.admin.usuarios.acesso-api', $dono), ['motivo' => 'integração aprovada', '_gaveta' => 'api'])
        ->assertRedirect(route('app.admin.cliente', $dono));
    expect($conta->fresh()->api_liberada_em)->not->toBeNull();

    // Na gaveta de uma pessoa da equipe a ação é do membro, e a volta é para a ficha do dono.
    $membro = fcliMembro($conta, 'Bruno');
    $this->actingAs($admin)
        ->from(route('app.admin.cliente', $dono))
        ->post(route('app.admin.usuarios.exigir-celular', $membro), ['motivo' => 'conferir número', '_gaveta' => 'pessoa-'.$membro->id])
        ->assertRedirect(route('app.admin.cliente', $dono));
    expect($membro->fresh()->exige_celular_em)->not->toBeNull();
});

it('ação fora da ficha redireciona para a ficha do cliente', function () {
    [$dono] = fcliConta('Escritório Aurora');
    $admin = fcliAdmin();

    $this->actingAs($admin)
        ->post(route('app.admin.usuarios.acesso-api', $dono), ['motivo' => 'liberar sem origem'])
        ->assertRedirect(route('app.admin.cliente', $dono));

    $this->actingAs($admin)
        ->from('/app/admin/usuarios/'.$dono->id)
        ->post(route('app.admin.usuarios.acesso-api', $dono), ['motivo' => 'retirar pela tela antiga'])
        ->assertRedirect(route('app.admin.cliente', $dono));

    // A lista de Clientes não é ficha: só /app/admin/clientes/{id} volta para a origem.
    $this->actingAs($admin)
        ->from(route('app.admin.clientes', ['q' => 'aurora']))
        ->post(route('app.admin.usuarios.acesso-api', $dono), ['motivo' => 'liberar pela lista'])
        ->assertRedirect(route('app.admin.cliente', $dono));
});

it('preserva o aviso quando a ficha de um membro redireciona para a do titular', function () {
    [, $conta] = fcliConta('Escritório Aurora');
    $membro = fcliMembro($conta, 'Bruno');

    $this->actingAs(fcliAdmin())
        ->followingRedirects()
        ->post(route('app.admin.usuarios.exigir-celular', $membro), ['motivo' => 'conferir número'])
        ->assertOk()
        ->assertSee('Exigência de celular atualizada.')
        ->assertSee('Escritório Aurora');
});

it('motivo curto volta para a ficha com o erro e a gaveta aberta', function () {
    [$dono] = fcliConta('Escritório Aurora', ['credits' => 5]);

    $html = $this->actingAs(fcliAdmin())
        ->from(route('app.admin.cliente', $dono))
        ->followingRedirects()
        ->post(route('app.admin.usuarios.creditar', $dono), ['valor' => 10, 'motivo' => 'ab', '_gaveta' => 'saldo-creditar'])
        ->assertOk()
        ->assertSee('data-gaveta-aberta="saldo-creditar"', false)
        ->assertSee('A alteração não foi aplicada.')
        ->getContent();

    expect((float) $dono->fresh()->credits)->toBe(5.0);
    // O banner fica no topo da ficha e o motivo digitado volta só na gaveta que falhou.
    expect(fcliTexto(fcliTrecho($html, 'div', 'adm-erros')))->toContain('motivo');
    expect(fcliTrecho($html, 'dialog', 'saldo-creditar'))->toContain('>ab</textarea>');
    expect(fcliTrecho($html, 'dialog', 'saldo-debitar'))->not->toContain('>ab</textarea>');
    expect(fcliTrecho($html, 'dialog', 'trial'))->not->toContain('>ab</textarea>');
});

it('erro da ação sem old input também aparece no topo da ficha', function () {
    // Debitar acima do saldo é recusado pelo serviço com back()->withErrors(), sem input antigo.
    [$dono] = fcliConta('Escritório Aurora', ['credits' => 5]);

    $this->actingAs(fcliAdmin())
        ->from(route('app.admin.cliente', $dono))
        ->followingRedirects()
        ->post(route('app.admin.usuarios.creditar', $dono), ['valor' => -50, 'motivo' => 'debitar demais'])
        ->assertOk()
        ->assertSee('id="adm-erros"', false)
        ->assertSee('A alteração não foi aplicada.');

    expect((float) $dono->fresh()->credits)->toBe(5.0);
});

it('a gaveta de trial não zera o que ela não mostra', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-24 15:00', 'America/Sao_Paulo'));
    [$dono, $conta] = fcliConta('Conta do Trial', [
        'trial_used' => true,
        'trial_started_at' => CarbonImmutable::parse('2026-12-22 10:15:42', 'UTC'),
        'trial_expires_at' => CarbonImmutable::parse('2026-12-25 10:15:42', 'UTC'),
        'trial_source' => \App\Support\TrialOferta::MANUAL_COMERCIAL,
        'trial_credits_granted' => 12.5, 'trial_credits_remaining' => 3.25, 'trial_credits_expired' => 1,
    ]);
    $admin = fcliAdmin();
    TrialQualificacao::create([
        'account_id' => $conta->id, 'user_id' => $dono->id, 'status' => TrialQualificacao::CONCLUIDO, 'valor_formulario' => 0,
        'respostas' => [], 'concluido_por' => $admin->id, 'concluido_em' => now(),
    ]);

    $html = $this->actingAs($admin)->get(route('app.admin.cliente', $dono))->assertOk()->getContent();
    expect(fcliTexto(fcliTrecho($html, 'section', 'ficha-acesso')))->toContain('Trial até 25/12');

    $form = fcliFormulario($html, 'trial');
    expect($form['acao'])->toBe(route('app.admin.usuarios.trial', $dono));
    $form['dados']['trial_expires_at'] = '2026-12-30T10:15';
    $form['dados']['motivo'] = 'estender o teste';

    $this->actingAs($admin)->from(route('app.admin.cliente', $dono))
        ->post($form['acao'], $form['dados'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('app.admin.cliente', $dono));

    $dono->refresh();
    expect($dono->trial_expires_at->format('Y-m-d H:i'))->toBe('2026-12-30 10:15')
        ->and($dono->trial_used)->toBeTrue()
        ->and($dono->trial_started_at->format('Y-m-d H:i:s'))->toBe('2026-12-22 10:15:42')
        ->and($dono->trial_source)->toBe(\App\Support\TrialOferta::MANUAL_COMERCIAL)
        ->and((float) $dono->trial_credits_granted)->toBe(12.5)
        ->and((float) $dono->trial_credits_remaining)->toBe(3.25)
        ->and((float) $dono->trial_credits_expired)->toBe(1.0);
});

it('a gaveta de plano não zera grants, saldo incluso, teto e assentos', function () {
    [$dono] = fcliConta('Conta Com Plano');
    $plano = fcliPlano('profissional', 'Profissional', 10900);
    $outro = fcliPlano('escritorio', 'Escritório', 29700);
    AccountSubscription::create([
        'user_id' => $dono->id, 'subscription_plan_id' => $plano->id, 'status' => AccountSubscription::STATUS_ATIVA, 'ciclo' => 'mensal',
        'iniciada_em' => '2026-11-03 12:34:56', 'renova_em' => '2027-01-03 12:34:56',
        'proximo_grant_em' => '2027-01-03 12:00:00', 'ultimo_grant_em' => '2026-12-03 12:00:00',
        'creditos_inclusos_saldo' => 40, 'limite_consumo_automatico' => 150, 'assentos_extras' => 2,
    ]);
    $admin = fcliAdmin();

    $html = $this->actingAs($admin)->get(route('app.admin.cliente', $dono))->assertOk()->getContent();
    $form = fcliFormulario($html, 'assinatura');
    expect($form['dados'])->toHaveKeys(['subscription_plan_id', 'status', 'ciclo', 'renova_em', 'mensalidade_reais'])
        ->and((string) $form['dados']['subscription_plan_id'])->toBe((string) $plano->id);
    $form['dados']['subscription_plan_id'] = $outro->id;
    $form['dados']['motivo'] = 'subiu de plano';

    $this->actingAs($admin)->from(route('app.admin.cliente', $dono))
        ->post($form['acao'], $form['dados'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('app.admin.cliente', $dono));

    $assinatura = AccountSubscription::where('user_id', $dono->id)->first();
    expect($assinatura->subscription_plan_id)->toBe($outro->id)
        ->and($assinatura->iniciada_em->format('Y-m-d H:i:s'))->toBe('2026-11-03 12:34:56')
        ->and($assinatura->proximo_grant_em->format('Y-m-d H:i:s'))->toBe('2027-01-03 12:00:00')
        ->and($assinatura->ultimo_grant_em->format('Y-m-d H:i:s'))->toBe('2026-12-03 12:00:00')
        ->and((float) $assinatura->creditos_inclusos_saldo)->toBe(40.0)
        ->and((float) $assinatura->limite_consumo_automatico)->toBe(150.0)
        ->and($assinatura->assentos_extras)->toBe(2);
});

it('a gaveta de plano preserva as condições do acordo personalizado', function () {
    [$dono] = fcliConta('Conta Com Acordo');
    $personalizado = fcliPlano(SubscriptionPlan::CODIGO_PERSONALIZADO, 'Personalizado', 0);
    $acordo = [
        'mensalidade_centavos' => 50900, 'duracao_meses' => 12, 'termina_em' => '2027-11-03T12:34:56+00:00',
        'cobranca' => 'administrativa', 'rotulo' => 'Parceria Aurora', 'modo_consultas' => 'cortesia',
        'cotas' => ['consultas_inclusas_mes' => 300], 'beneficios' => ['desconto_relatorios_pct' => 40],
    ];
    AccountSubscription::create([
        'user_id' => $dono->id, 'subscription_plan_id' => $personalizado->id, 'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal', 'iniciada_em' => '2026-11-03 12:34:56', 'assentos_extras' => 3, 'acordo_personalizado' => $acordo,
    ]);
    $admin = fcliAdmin();

    $html = $this->actingAs($admin)->get(route('app.admin.cliente', $dono))->assertOk()->getContent();
    expect(fcliTexto(fcliTrecho($html, 'section', 'ficha-plano')))->toContain('Parceria Aurora')->toContain('R$ 509,00 por mês')
        ->toContain('até 03/11/2027')->toContain('Editar acordo');

    $form = fcliFormulario($html, 'assinatura');
    expect($form['dados']['mensalidade_reais'])->toBe('509.00');
    $form['dados']['motivo'] = 'revisão sem mudança';

    $this->actingAs($admin)->from(route('app.admin.cliente', $dono))
        ->post($form['acao'], $form['dados'])
        ->assertSessionHasNoErrors();

    $assinatura = AccountSubscription::where('user_id', $dono->id)->first();
    expect($assinatura->acordo_personalizado)->toMatchArray([
        'mensalidade_centavos' => 50900, 'duracao_meses' => 12, 'termina_em' => '2027-11-03T12:34:56+00:00',
        'rotulo' => 'Parceria Aurora', 'modo_consultas' => 'cortesia', 'cotas' => ['consultas_inclusas_mes' => 300],
        'beneficios' => ['desconto_relatorios_pct' => 40],
    ])->and($assinatura->assentos_extras)->toBe(3)
        ->and($assinatura->iniciada_em->format('Y-m-d H:i:s'))->toBe('2026-11-03 12:34:56');
});

it('números do dia contam o dono e a equipe no dia de São Paulo e o gasto do mês sem ajuste', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-24 15:00', 'America/Sao_Paulo'));
    [$dono, $conta] = fcliConta('Escritório Aurora');
    $membro = fcliMembro($conta, 'Bruno');
    $estranho = User::factory()->create();

    $lote = function (User $quem, string $quando, float $cobrado = 0) {
        $lote = ConsultaLote::create([
            'user_id' => $quem->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => $cobrado,
            'tab_id' => 'ficha-'.uniqid(), 'fontes_selecionadas' => ['cnd_federal'],
        ]);
        $lote->forceFill(['created_at' => CarbonImmutable::parse($quando, 'America/Sao_Paulo')->utc()])->saveQuietly();
    };
    $lote($dono, '2026-12-24 00:30', 6);   // hoje (03:30 UTC)
    $lote($membro, '2026-12-24 14:00');    // hoje, pela equipe
    $lote($dono, '2026-12-23 23:30', 4);   // ontem em SP, já 24/12 em UTC: fora
    $lote($estranho, '2026-12-24 10:00');  // outra conta: fora

    $movimento = function (string $tipo, float $valor, string $quando) use ($dono) {
        DB::table('credit_transactions')->insert([
            'user_id' => $dono->id, 'amount' => $valor, 'balance_after' => 0, 'type' => $tipo,
            'created_at' => CarbonImmutable::parse($quando, 'America/Sao_Paulo')->utc(), 'updated_at' => now(),
        ]);
    };
    $movimento('consulta_lote', -10, '2026-12-10 12:00');
    $movimento('consulta_refund', 3, '2026-12-11 12:00');
    $movimento('consulta_lote', -50, '2026-11-30 22:00'); // mês passado em SP
    $movimento('manual_ajuste', -20, '2026-12-12 12:00'); // ajuste do admin não é gasto

    $html = $this->actingAs(fcliAdmin())->get(route('app.admin.cliente', $dono))->assertOk()->getContent();
    $numeros = fcliTexto(fcliTrecho($html, 'section', 'ficha-numeros'));

    expect($numeros)->toContain('Consultas hoje 2')
        ->toContain('Gastou no mês R$ 7,00')
        ->toContain('2 consultas pagas');
});

it('mostra as últimas consultas, as conversas da Clara e a trilha do admin com limite', function () {
    [$dono, $conta] = fcliConta('Escritório Aurora');
    $admin = fcliAdmin();
    for ($i = 1; $i <= 7; $i++) {
        $lote = ConsultaLote::create([
            'user_id' => $dono->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0,
            'tab_id' => 'lote-'.$i, 'fontes_selecionadas' => ['cnd_federal'],
        ]);
        $lote->forceFill(['created_at' => now()->subMinutes(60 - $i)])->saveQuietly();
    }
    for ($i = 1; $i <= 7; $i++) {
        $conversa = AssistenteConversa::create(['user_id' => $dono->id, 'ator_id' => $dono->id, 'titulo' => 'Conversa número '.$i]);
        $conversa->forceFill(['updated_at' => now()->subMinutes(60 - $i)])->saveQuietly();
    }
    AdminActionLog::create(['admin_user_id' => $admin->id, 'target_user_id' => $dono->id, 'acao' => 'liberar_api', 'motivo' => 'piloto', 'created_at' => now()]);

    $html = $this->actingAs($admin)->get(route('app.admin.cliente', $dono))->assertOk()->getContent();

    expect(substr_count(fcliTrecho($html, 'section', 'ficha-consultas'), 'class="ln"'))->toBe(5);
    $conversas = fcliTrecho($html, 'section', 'ficha-conversas');
    expect($conversas)->toContain('Conversa número 7')->not->toContain('Conversa número 2')
        ->toContain(e(route('app.admin.sistema', ['conversa' => AssistenteConversa::where('titulo', 'Conversa número 7')->value('id')])));
    expect(fcliTexto(fcliTrecho($html, 'section', 'ficha-trilha')))->toContain('Acesso à API liberado')->toContain('piloto');
});

it('equipe grande mostra 8 pessoas e o resto numa gaveta', function () {
    [$dono, $conta] = fcliConta('Escritório Grande');
    $pessoas = collect(range(1, 10))->map(fn ($i) => fcliMembro($conta, sprintf('Pessoa %02d', $i)));

    $html = $this->actingAs(fcliAdmin())->get(route('app.admin.cliente', $dono))->assertOk()->getContent();
    $equipe = fcliTrecho($html, 'section', 'equipe');

    expect(substr_count($equipe, 'data-abrir="pessoa-'))->toBe(8)
        ->and(fcliTexto($equipe))->toContain('e mais 3 pessoas')
        ->and($equipe)->toContain('data-abrir="equipe-toda"');
    $toda = fcliTrecho($html, 'dialog', 'equipe-toda');
    foreach ($pessoas as $pessoa) {
        expect($toda)->toContain('data-abrir="pessoa-'.$pessoa->id.'"');
        expect($html)->toContain('id="pessoa-'.$pessoa->id.'"');
    }
});

it('Clientes e Hoje apontam para esta ficha', function () {
    [$dono, $conta] = fcliConta('Escritório Aurora');

    expect(app(ConsoleContas::class)->conta($conta->id)['ficha'])->toBe(route('app.admin.cliente', $dono));

    $admin = fcliAdmin();
    $this->actingAs($admin)->get(route('app.admin.clientes'))
        ->assertSee('href="'.route('app.admin.cliente', $dono).'"', false);
    $this->actingAs($admin)->get(route('app.admin.index'))
        ->assertSee('href="'.route('app.admin.cliente', $dono).'"', false);
});

it('fontes sensíveis marcam as liberadas e a gaveta posta a lista inteira', function () {
    config(['advocacia.fontes_liberacao_por_conta' => ['busca_cpf_por_nome', 'titular_telefone']]);
    [$dono, $conta] = fcliConta('Escritório Aurora');
    $conta->forceFill(['fontes_sensiveis_liberadas' => ['titular_telefone' => ['em' => '2026-12-01T12:00:00+00:00', 'por' => 1]]])->save();

    $html = $this->actingAs(fcliAdmin())->get(route('app.admin.cliente', $dono))->assertOk()->getContent();
    $form = fcliFormulario($html, 'fontes-sensiveis');

    expect($form['dados']['fontes'] ?? [])->toBe(['titular_telefone'])
        ->and(fcliTexto(fcliTrecho($html, 'section', 'ficha-acesso')))->toContain('1 liberada');
});

it('mostra o saldo da conta e links da trilha da conta e da pessoa', function () {
    [$owner, $account] = fcliConta('Aurora', ['credits' => 420]);
    $member = fcliMembro($account, 'Membro');

    $this->actingAs(fcliAdmin())->get(route('app.admin.cliente', $owner))->assertOk()
        ->assertSee(\App\Support\Dinheiro::brl(420))->assertSee('Aurora')->assertSee('Membro')
        ->assertSee('/app/admin/consultas?user='.$owner->id.'&amp;escopo=conta', false)
        ->assertSee(route('app.admin.consultas', ['gaveta' => 'trilha', 'user' => $member->id, 'escopo' => 'pessoa']));
});

it('mostra na ficha o caixa do responsável em vez do saldo legado do membro', function () {
    $admin = User::factory()->create(['is_admin' => true, 'credits' => 9999]);
    $owner = User::factory()->create(['credits' => 123.45]);
    $account = app(AccountService::class)->ensureForOwner($owner)->account;
    $member = User::factory()->create(['credits' => 888]);
    $account->members()->create(['user_id' => $member->id, 'papel' => 'operador']);
    $internal = User::factory()->create(['credits' => 777]);
    $adminAccount = app(AccountService::class)->ensureForOwner($admin)->account;
    $adminAccount->members()->create(['user_id' => $internal->id, 'papel' => 'operador']);

    $this->actingAs($admin);
    foreach ([$owner, $member, $internal] as $person) {
        $html = $this->followingRedirects()->get(route('app.admin.cliente', $person))->assertOk()
            ->assertSee('id="pessoa-'.$person->id.'"', false)->getContent();
        expect(fcliTexto($html))->toContain($person->id === $internal->id ? 'Conta interna' : '123,45')
            ->not->toContain('888,00')->not->toContain('777,00')->not->toContain('9.999,00');
    }
});

it('mostra na ficha o telefone e se a pessoa ou o responsável está bloqueado', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $owner = User::factory()->create(['telefone' => '67981625058', 'bloqueado_em' => '2026-10-20 15:00:00']);
    $account = app(AccountService::class)->ensureForOwner($owner)->account;
    $member = User::factory()->create(['telefone' => '']);
    $account->members()->create(['user_id' => $member->id, 'papel' => 'operador']);
    $livre = User::factory()->create(['telefone' => '(11) 3333-4444']);

    $html = $this->actingAs($admin)->get(route('app.admin.cliente', $owner))->assertOk()->getContent();
    $outra = $this->get(route('app.admin.cliente', $livre))->assertOk()->getContent();
    $celula = fn (User $u) => fcliTexto(fcliTrecho($u->is($livre) ? $outra : $html, 'dialog', 'pessoa-'.$u->id));

    expect($celula($owner))->toContain('(67) 98162-5058')->toContain('Bloqueada desde 20/10/2026')
        ->and($celula($member))->toContain('Sem telefone')->toContain('Ativa')->toContain('Responsável da conta bloqueado')
        ->and($celula($livre))->toContain('(11) 3333-4444')->toContain('Ativa')->not->toContain('bloquead');
    $this->get(route('app.admin.clientes', ['segmento' => 'bloqueadas']))->assertOk()
        ->assertSee(route('app.admin.cliente', $owner), false)
        ->assertDontSee(route('app.admin.cliente', $livre), false);
});
