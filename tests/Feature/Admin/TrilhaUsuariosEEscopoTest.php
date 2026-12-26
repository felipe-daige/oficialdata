<?php

use App\Models\AccountMember;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Admin\TrilhaConsultasService;
use App\Support\AccountContext;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A trilha lista TODA pessoa do sistema, não só quem tem consulta.
 *
 * 🔴 O filtro nasceu montado a partir da evidência ("donos e executores históricos"), então assento
 * que nunca consultou simplesmente não existia na tela — e "não aparece" é indistinguível de "não
 * usou" e de "a trilha está quebrada". Foi exatamente a dúvida que motivou isto: das 11 pessoas das
 * duas contas do mesmo escritório, 8 sumiam do seletor, e não havia como o operador responder
 * "quem da equipe consultou?" olhando a tela.
 *
 * E o escopo passou a ser explícito: a pessoa selecionada mostra a CONTA inteira (o normal, porque
 * o lote é cobrado do dono e executado por qualquer assento) ou SÓ o que ela mesma fez.
 */
function contaDoEscritorio(string $dono, array $assentos): array
{
    $owner = User::factory()->create(['email' => $dono, 'credits' => 500]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;

    $membros = [];
    foreach ($assentos as $email) {
        $pessoa = User::factory()->create(['email' => $email]);
        $membros[$email] = AccountMember::create([
            'account_id' => $conta->id, 'user_id' => $pessoa->id,
            'papel' => AccountMember::PAPEL_OPERADOR, 'entrou_em' => now(),
        ]);
    }

    return [$owner, $conta, $membros];
}

function loteDoAtor(User $owner, ?AccountMember $membro, ?User $ator = null): ConsultaLote
{
    if ($membro !== null && $ator !== null) {
        app()->instance(AccountContext::class, new AccountContext(
            $ator, $owner, $membro->account()->first(), $membro
        ));
    }

    $lote = ConsultaLote::create([
        'user_id' => $owner->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 1.00, 'tab_id' => 'tab-trilha', 'fontes_selecionadas' => ['cndt'],
    ]);

    app()->forgetInstance(AccountContext::class);

    return $lote;
}

it('lista toda pessoa da conta no seletor, inclusive quem nunca consultou', function () {
    [$owner, , $membros] = contaDoEscritorio('dona@escritorio.test', [
        'usou@escritorio.test', 'nunca-usou@escritorio.test',
    ]);
    loteDoAtor($owner, $membros['usou@escritorio.test'], $membros['usou@escritorio.test']->user);

    $pessoas = app(TrilhaConsultasService::class)->usuariosDaTrilha();
    $emails = $pessoas->pluck('email')->all();

    expect($emails)->toContain('dona@escritorio.test')
        ->toContain('usou@escritorio.test')
        // O assento que não consultou PRECISA aparecer: é a única forma de a tela responder
        // "não usou" em vez de deixar o operador no escuro.
        ->toContain('nunca-usou@escritorio.test');

    $semUso = $pessoas->firstWhere('email', 'nunca-usou@escritorio.test');
    expect((int) $semUso->lotes)->toBe(0);
});

it('agrupa cada pessoa sob a conta dela, com o dono identificado', function () {
    [$owner, , $membros] = contaDoEscritorio('dona2@escritorio.test', ['assento2@escritorio.test']);

    $pessoas = app(TrilhaConsultasService::class)->usuariosDaTrilha()->keyBy('email');

    expect((int) $pessoas['assento2@escritorio.test']->dono_id)->toBe($owner->id)
        ->and($pessoas['assento2@escritorio.test']->dono_email)->toBe('dona2@escritorio.test')
        ->and((bool) $pessoas['assento2@escritorio.test']->eh_dono)->toBeFalse()
        ->and((bool) $pessoas['dona2@escritorio.test']->eh_dono)->toBeTrue();

    expect($membros)->toHaveCount(1);
});

it('escopo pessoa: marcar o assento mostra SÓ o que ele mesmo pediu', function () {
    [$owner, , $membros] = contaDoEscritorio('dona4@escritorio.test', [
        'a4@escritorio.test', 'b4@escritorio.test',
    ]);
    $doA = loteDoAtor($owner, $membros['a4@escritorio.test'], $membros['a4@escritorio.test']->user);
    $doB = loteDoAtor($owner, $membros['b4@escritorio.test'], $membros['b4@escritorio.test']->user);

    ConsultaLote::whereIn('id', [$doA->id, $doB->id])->update(['status' => 'processando']);

    $trilha = app(TrilhaConsultasService::class);
    $assentoA = $membros['a4@escritorio.test']->user_id;

    expect($trilha->emAndamento(['user' => $assentoA, 'escopo' => 'conta'])->pluck('id')->all())
        ->toContain($doA->id)->toContain($doB->id);

    expect($trilha->emAndamento(['user' => $assentoA, 'escopo' => 'pessoa'])->pluck('id')->all())
        ->toBe([$doA->id]);
});

it('escopo pessoa no DONO fica com o que ninguém mais assinou', function () {
    [$owner, , $membros] = contaDoEscritorio('dona5@escritorio.test', ['a5@escritorio.test']);
    $doAssento = loteDoAtor($owner, $membros['a5@escritorio.test'], $membros['a5@escritorio.test']->user);
    // Lote sem NENHUM registro de autoria (o histórico anterior a 2026-09-09): responde o dono,
    // que é de quem o dinheiro saiu.
    $semAutor = loteDoAtor($owner, null);

    ConsultaLote::whereIn('id', [$doAssento->id, $semAutor->id])->update(['status' => 'processando']);

    $trilha = app(TrilhaConsultasService::class);

    expect($trilha->emAndamento(['user' => $owner->id, 'escopo' => 'pessoa'])->pluck('id')->all())
        ->toBe([$semAutor->id]);
});

it('a tela lista a conta e os assentos dela, cada um com o escopo que aplica', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    [$owner, , $membros] = contaDoEscritorio('dona6@escritorio.test', ['a6@escritorio.test']);
    $assento = $membros['a6@escritorio.test'];
    loteDoAtor($owner, $assento, $assento->user);

    $html = $this->actingAs($admin)->get('/app/admin/consultas?gaveta=trilha')->assertOk()->getContent();

    // A linha da conta aplica o escopo `conta`; a do assento, `pessoa`. É o alvo do clique que
    // diz o recorte — não existe um segundo campo para isso.
    expect($html)->toContain('dona6@escritorio.test')
        ->toContain('data-user="'.$owner->id.'" data-escopo="conta"')
        ->toContain('data-user="'.$assento->user_id.'" data-escopo="pessoa"')
        // O número do dono é o da CONTA, e a tela diz isso em vez de deixar parecer uso próprio.
        ->toContain('na conta');
});

it('assento sem consulta aparece com travessão, não some da lista', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    [, , $membros] = contaDoEscritorio('dona9@escritorio.test', ['quieto9@escritorio.test']);

    $html = $this->actingAs($admin)->get('/app/admin/consultas?gaveta=trilha')->assertOk()->getContent();

    expect($html)->toContain('data-user="'.$membros['quieto9@escritorio.test']->user_id.'"')
        ->toContain('title="nenhuma consulta"');
});

/**
 * Terceira perna da autoria: a consulta GRÁTIS anterior a 2026-09-09 não deixava rastro nenhum
 * que a trilha soubesse ler — sem débito não há linha no ledger, e o log `consulta_criada` ainda
 * não existia. O lote caía no dono por descarte, e a tela dizia que o titular consultou quando
 * quem consultou foi um assento. Aconteceu com o lote #535: a Cecília executou, e a trilha
 * respondia "Mariana".
 *
 * O que sobrou é o redirect logo depois do `executar`: a página do lote traz o ID no CAMINHO, e é
 * gravada no mesmo segundo. Medido em produção: recupera 31 lotes, nenhum com dois atores.
 */
it('a consulta grátis sem débito tem autoria pelo redirect para a página do lote', function () {
    [$owner, $conta, $membros] = contaDoEscritorio('dona7@escritorio.test', ['a7@escritorio.test']);
    $assento = $membros['a7@escritorio.test'];

    $lote = loteDoAtor($owner, null);
    ConsultaLote::whereKey($lote->id)->update(['status' => 'processando', 'creditos_cobrados' => 0]);

    \App\Models\AccountActivityLog::create([
        'account_id' => $conta->id, 'actor_user_id' => $assento->user_id, 'acao' => 'pagina_vista',
        'detalhes' => ['caminho' => '/app/consulta/lote/'.$lote->id, 'titulo' => 'Consulta › Lote'],
        'created_at' => $lote->created_at->copy()->addSecond(),
    ]);

    $trilha = app(TrilhaConsultasService::class);

    expect($trilha->emAndamento(['user' => $assento->user_id, 'escopo' => 'pessoa'])->pluck('id')->all())
        ->toBe([$lote->id])
        // E some do recorte do DONO: o lote deixou de ser "de ninguém".
        ->and($trilha->emAndamento(['user' => $owner->id, 'escopo' => 'pessoa'])->pluck('id')->all())
        ->toBe([]);
});

it('abrir o lote muito depois é leitura, não autoria', function () {
    [$owner, $conta, $membros] = contaDoEscritorio('dona8@escritorio.test', ['a8@escritorio.test']);
    $assento = $membros['a8@escritorio.test'];

    $lote = loteDoAtor($owner, null);
    ConsultaLote::whereKey($lote->id)->update(['status' => 'processando']);

    // Colega abrindo o lote do outro meia hora depois: não vira autoria.
    \App\Models\AccountActivityLog::create([
        'account_id' => $conta->id, 'actor_user_id' => $assento->user_id, 'acao' => 'pagina_vista',
        'detalhes' => ['caminho' => '/app/consulta/lote/'.$lote->id],
        'created_at' => $lote->created_at->copy()->addMinutes(30),
    ]);

    expect(app(TrilhaConsultasService::class)
        ->emAndamento(['user' => $assento->user_id, 'escopo' => 'pessoa'])->pluck('id')->all())->toBe([]);
});

/**
 * Guarda de FIAÇÃO entre a blade e o `mobile-filters.js`: o contador do acordeão do celular só
 * enxerga hidden que se declara filtro. Sem o atributo, o JS funciona e a tela continua dizendo
 * "Filtros" sem número com a lista já recortada — falha muda, e só no celular.
 */
it('os hidden que guardam filtro se declaram para o contador do celular', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $html = $this->actingAs($admin)->get('/app/admin/consultas?gaveta=trilha')->assertOk()->getContent();

    expect($html)->toContain('name="user" value="" data-pessoa-user data-filtro')
        ->toContain('name="lote" value="" data-filtro');
});
