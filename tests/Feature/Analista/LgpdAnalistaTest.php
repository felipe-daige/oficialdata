<?php

use App\Models\EventoUso;
use App\Models\ParecerUso;
use App\Models\User;
use App\Models\UsuarioEstado;
use App\Services\Admin\AdminAcaoService;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

function titularComRastro(): User
{
    $u = User::factory()->create();
    app(SaldoService::class)->concederCreditoCampanha($u, 20.0, 'Campanha');
    EventoUso::create(['user_id' => $u->id, 'visitante_id' => 'vis-1', 'tipo' => 'tela_vista', 'tela' => '/app/consulta', 'criado_em' => now()]);
    EventoUso::create(['user_id' => null, 'visitante_id' => 'vis-1', 'tipo' => 'tela_vista', 'tela' => '/app/x', 'criado_em' => now()]);
    EventoUso::create(['user_id' => null, 'visitante_id' => 'vis-outro', 'tipo' => 'tela_vista', 'tela' => '/app/y', 'criado_em' => now()]);
    UsuarioEstado::create(['user_id' => $u->id, 'estado' => 'nunca_rodou', 'entrou_em' => now(), 'motivo' => []]);
    \App\Models\ContatoMarketing::create(['user_id' => $u->id, 'canal' => 'whatsapp', 'resultado' => 'pendente', 'anotacao' => 'Pessoa dificil, ligou 3x', 'contatado_em' => now()]);
    ParecerUso::create(['user_id' => $u->id, 'estado' => 'nunca_rodou', 'texto' => 'Prosa sobre a pessoa.', 'decisao' => 'aprovado']);

    return $u->fresh();
}

it('anonimizar apaga evento e parecer e preserva o lancamento financeiro', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $alvo = titularComRastro();

    app(AdminAcaoService::class)->anonimizarUsuario($admin, $alvo, 'pedido do titular');

    expect(EventoUso::where('user_id', $alvo->id)->count())->toBe(0)
        ->and(EventoUso::where('visitante_id', 'vis-1')->count())->toBe(0)
        ->and(EventoUso::where('visitante_id', 'vis-outro')->count())->toBe(1)
        ->and(ParecerUso::where('user_id', $alvo->id)->count())->toBe(0)
        ->and(UsuarioEstado::where('user_id', $alvo->id)->count())->toBe(0)
        ->and(DB::table('credit_transactions')->where('user_id', $alvo->id)->exists())->toBeTrue()
        ->and(DB::table('credit_transactions')->where('user_id', $alvo->id)->where('type', 'credito_campanha_expiracao')->exists())->toBeTrue()
        ->and($alvo->fresh()->credito_campanha_restante)->toBe(0.0)
        ->and(\App\Models\ContatoMarketing::where('user_id', $alvo->id)->count())->toBe(1)
        ->and(\App\Models\ContatoMarketing::where('user_id', $alvo->id)->value('anotacao'))->toBeNull();
});

it('o comando lgpd:processar-exclusoes --force faz as mesmas limpezas', function () {
    $alvo = titularComRastro();
    $alvo->forceFill(['deletion_requested_at' => now()->subDay()])->save();

    $this->artisan('lgpd:processar-exclusoes --force')->assertExitCode(0);

    expect($alvo->fresh()->anonimizado_em)->not->toBeNull()
        ->and(EventoUso::where('user_id', $alvo->id)->count())->toBe(0)
        ->and(EventoUso::where('visitante_id', 'vis-1')->count())->toBe(0)
        ->and(ParecerUso::where('user_id', $alvo->id)->count())->toBe(0)
        ->and(UsuarioEstado::where('user_id', $alvo->id)->count())->toBe(0)
        ->and(\App\Models\ContatoMarketing::where('user_id', $alvo->id)->value('anotacao'))->toBeNull()
        ->and(DB::table('credit_transactions')->where('user_id', $alvo->id)->exists())->toBeTrue()
        ->and($alvo->fresh()->credito_campanha_restante)->toBe(0.0);
});

it('anonimizar nao apaga a jornada de OUTRA pessoa que compartilha o visitante_id', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $alvo = titularComRastro();
    $outra = User::factory()->create();
    EventoUso::create(['user_id' => $outra->id, 'visitante_id' => 'vis-1', 'tipo' => 'tela_vista', 'tela' => '/app/z', 'criado_em' => now()]);

    app(AdminAcaoService::class)->anonimizarUsuario($admin, $alvo, 'pedido do titular');

    expect(EventoUso::where('user_id', $outra->id)->count())->toBe(1);
});

it('a exportacao do titular inclui os eventos e os pareceres dele', function () {
    $u = titularComRastro();
    $outro = User::factory()->create();
    ParecerUso::create(['user_id' => $outro->id, 'estado' => 'nunca_rodou', 'texto' => 'DE OUTRA PESSOA', 'decisao' => 'pendente']);

    $json = actingAs($u)->get('/app/privacidade/exportar')->assertOk()->json('analise_de_uso');

    expect($json['eventos'])->toHaveCount(1)
        ->and($json['pareceres'][0]['texto'])->toBe('Prosa sobre a pessoa.')
        ->and($json['estados'])->toHaveCount(1)
        ->and($json['contatos'][0]['anotacao'])->toBe('Pessoa dificil, ligou 3x')
        ->and(json_encode($json))->not->toContain('DE OUTRA PESSOA');
});

it('anonimizar um assento nao expira o credito do dono da conta', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $dono = User::factory()->create();
    app(SaldoService::class)->concederCreditoCampanha($dono, 20.0, 'Campanha');
    $membro = User::factory()->create();
    app(\App\Services\Accounts\AccountService::class)->ensureForOwner($dono);
    \App\Models\AccountMember::create(['account_id' => $dono->accountOwner()->account_id ?? \App\Models\Account::where('owner_user_id', $dono->id)->value('id'), 'user_id' => $membro->id, 'role' => 'member']);

    expect($membro->accountOwner()->id)->toBe($dono->id);
    app(AdminAcaoService::class)->anonimizarUsuario($admin, $membro, 'pedido do titular');

    expect((float) $dono->fresh()->credito_campanha_restante)->toBe(20.0);
});
