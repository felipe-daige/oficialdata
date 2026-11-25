<?php

use App\Models\Processo;
use App\Models\ProcessoPasta;
use App\Models\User;
use App\Services\Assistente\ConversaAssistente;
use App\Services\Assistente\HistoricoConversa;
use App\Services\Assistente\PastasProcessos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

uses(DatabaseTransactions::class);

/** Helpers com prefixo próprio: helper de Pest é global e colide entre arquivos da suíte. */
function pastasDono(): User
{
    return User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
}

function pastasProcesso(User $user, string $cnj): Processo
{
    $id = DB::table('processos')->insertGetId(['user_id' => $user->id, 'numero_cnj' => $cnj,
        'numero_formatado' => $cnj, 'classe' => 'PROCEDIMENTO COMUM', 'tribunal' => 'TJSP',
        'created_at' => now(), 'updated_at' => now()]);

    return Processo::findOrFail($id);
}

function pastasPropor(User $dono, array $args): array
{
    return app(PastasProcessos::class)->propor($args + ['novo_nome' => '', 'processos' => []], $dono, app(HistoricoConversa::class)->abrir($dono));
}

beforeEach(function () {
    config(['cache.default' => 'array']);
});

it('lista as pastas com contagem e os sem pasta, e abre os processos de uma pasta pelo nome', function () {
    $dono = pastasDono();
    $a = pastasProcesso($dono, '10000011120268260001');
    pastasProcesso($dono, '10000022220268260001');
    $pasta = ProcessoPasta::paraNome($dono->id, 'Banco Alfa (teste)', $dono->id);
    $pasta->processos()->attach($a->id, ['created_at' => now()]);
    $semAntes = Processo::where('user_id', $dono->id)->whereDoesntHave('pastas')->count();

    $lista = app(PastasProcessos::class)->ler(['pasta' => ''], $dono->id);
    $linha = collect($lista['pastas'])->firstWhere('nome', 'Banco Alfa (teste)');
    expect($linha['processos'])->toBe(1)->and($linha['url'])->toBe('/app/processos?pasta='.$pasta->id)
        ->and($lista['sem_pasta'])->toBe($semAntes);

    $dentro = app(PastasProcessos::class)->ler(['pasta' => 'banco alfa'], $dono->id);
    expect($dentro['pasta'])->toBe('Banco Alfa (teste)')->and($dentro['processos_na_pasta'])->toBe(1)
        ->and($dentro['processos'][0]['numero'])->toBe('10000011120268260001');

    expect(app(PastasProcessos::class)->ler(['pasta' => 'Sem pasta'], $dono->id)['processos_na_pasta'])->toBe($semAntes);
});

it('pasta de outra conta nao aparece nem e achada pelo nome', function () {
    $dono = pastasDono();
    $outro = User::factory()->create();
    ProcessoPasta::paraNome($outro->id, 'Pasta Alheia (teste)', $outro->id);

    expect(collect(app(PastasProcessos::class)->ler(['pasta' => ''], $dono->id)['pastas'])->pluck('nome'))->not->toContain('Pasta Alheia (teste)')
        ->and(fn () => app(PastasProcessos::class)->ler(['pasta' => 'Pasta Alheia (teste)'], $dono->id))->toThrow(ValidationException::class);
});

it('propor nao grava nada; so o clique cria a pasta com os processos da conta, uma unica vez', function () {
    $dono = pastasDono();
    $meu = pastasProcesso($dono, '10000033320268260001');
    $alheio = pastasProcesso(User::factory()->create(), '10000044420268260001');

    $r = pastasPropor($dono, ['acao' => 'criar', 'pasta' => 'Execuções (teste)',
        'processos' => ['1000003-33.2026.8.26.0001', $alheio->numero_cnj]]);
    expect($r['processos_total'])->toBe(1)->and($r['nao_encontrados'])->toBe([$alheio->numero_cnj])
        ->and(ProcessoPasta::where('user_id', $dono->id)->where('nome', 'Execuções (teste)')->exists())->toBeFalse();

    $ok = $this->actingAs($dono)->postJson('/app/assistente/pastas/confirmar', ['confirmacao' => $r['confirmacao'], 'confirmado' => true])->assertOk()->json();
    $pasta = ProcessoPasta::where('user_id', $dono->id)->where('nome', 'Execuções (teste)')->firstOrFail();
    expect($pasta->processos()->pluck('processos.id')->all())->toBe([$meu->id])
        ->and($ok['url'])->toBe('/app/processos?pasta='.$pasta->id);

    $this->actingAs($dono)->postJson('/app/assistente/pastas/confirmar', ['confirmacao' => $r['confirmacao'], 'confirmado' => true])->assertStatus(409);
});

it('adicionar, remover, renomear e excluir valem so depois do clique e nunca apagam processo', function () {
    $dono = pastasDono();
    $p = pastasProcesso($dono, '10000055520268260001');
    $pasta = ProcessoPasta::paraNome($dono->id, 'Trabalhistas (teste)', $dono->id);
    $confirmar = fn (array $r) => $this->actingAs($dono)->postJson('/app/assistente/pastas/confirmar', ['confirmacao' => $r['confirmacao'], 'confirmado' => true])->assertOk();

    $r = pastasPropor($dono, ['acao' => 'adicionar', 'pasta' => 'trabalhistas', 'processos' => [$p->numero_cnj]]);
    expect($pasta->processos()->count())->toBe(0);
    $confirmar($r);
    expect($pasta->processos()->count())->toBe(1);

    $confirmar(pastasPropor($dono, ['acao' => 'renomear', 'pasta' => 'Trabalhistas (teste)', 'novo_nome' => 'Trabalhista 2026 (teste)']));
    expect($pasta->fresh()->nome)->toBe('Trabalhista 2026 (teste)');

    $confirmar(pastasPropor($dono, ['acao' => 'remover', 'pasta' => 'Trabalhista 2026 (teste)', 'processos' => [$p->numero_cnj]]));
    expect($pasta->processos()->count())->toBe(0);

    $r = pastasPropor($dono, ['acao' => 'excluir', 'pasta' => 'Trabalhista 2026 (teste)']);
    expect($r['irreversivel'])->toBeTrue()->and(ProcessoPasta::whereKey($pasta->id)->exists())->toBeTrue();
    $confirmar($r);
    expect(ProcessoPasta::whereKey($pasta->id)->exists())->toBeFalse()
        ->and(Processo::whereKey($p->id)->exists())->toBeTrue();
});

it('recusa o que nao pode propor: nome repetido, renomear sem nome, adicionar sem processo da conta', function () {
    $dono = pastasDono();
    ProcessoPasta::paraNome($dono->id, 'Repetida (teste)', $dono->id);

    expect(fn () => pastasPropor($dono, ['acao' => 'criar', 'pasta' => 'Repetida (teste)']))->toThrow(ValidationException::class)
        ->and(fn () => pastasPropor($dono, ['acao' => 'renomear', 'pasta' => 'Repetida (teste)']))->toThrow(ValidationException::class)
        ->and(fn () => pastasPropor($dono, ['acao' => 'adicionar', 'pasta' => 'Repetida (teste)', 'processos' => ['99999999999999999999']]))->toThrow(ValidationException::class)
        ->and(fn () => pastasPropor($dono, ['acao' => 'apagar_tudo', 'pasta' => 'Repetida (teste)']))->toThrow(ValidationException::class);
});

it('o turno oferece as duas ferramentas, o token nao fica no historico e quem nao e o piloto nao confirma', function () {
    config(['assistente.aberto_para_todos' => false]); // semântica do piloto (antes da abertura de 21/11/2026)
    $ferramentas = collect((new ReflectionMethod(ConversaAssistente::class, 'ferramentas'))->invoke(new ConversaAssistente));
    $prompt = (string) (new ReflectionClass(ConversaAssistente::class))->getConstant('INSTRUCOES');
    expect($ferramentas->firstWhere('name', 'pastas_processos'))->not->toBeNull()
        ->and($ferramentas->firstWhere('name', 'organizar_pastas')['parameters']['properties']->acao['enum'] ?? null)->toBe(PastasProcessos::ACOES)
        ->and($prompt)->toContain('pastas_processos')->toContain('nunca mandando abrir a tela');

    $dono = pastasDono();
    $conversa = app(HistoricoConversa::class)->abrir($dono);
    $r = pastasPropor($dono, ['acao' => 'criar', 'pasta' => 'Token (teste)']);
    $msg = app(HistoricoConversa::class)->registrarAssistente($conversa, 'ok', [['ferramenta' => 'organizar_pastas', 'resultado' => $r]]);
    expect($msg->payload[0]['resultado'])->not->toHaveKey('confirmacao');

    $this->actingAs(User::factory()->create())->postJson('/app/assistente/pastas/confirmar', ['confirmacao' => $r['confirmacao'], 'confirmado' => true])->assertStatus(403);
});
