<?php

use App\Models\ConsultaPergunta;
use App\Services\Advocacia\CatalogoPerguntas;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

it('declara pergunta sem entrega, com o motivo', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    $sem = collect(app(CatalogoPerguntas::class)->semEntrega('PF', null));

    expect($sem->pluck('chave'))->toContain('veiculos_no_nome')
        ->and($sem->firstWhere('chave', 'veiculos_no_nome')->resposta)->toContain('placa');
});

it('guarda o que o sistema não responde, com o que temos de mais perto', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    $serasa = ConsultaPergunta::where('chave', 'serasa_spc')->first();

    expect($serasa->cobertura)->toBe('fora_do_catalogo')
        ->and($serasa->fontes)->toBe([])
        ->and($serasa->resposta)->toContain('Quod');
});

it('nunca marca pergunta sem entrega como disponível', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    $sem = app(CatalogoPerguntas::class)->semEntrega('PF', null);

    expect($sem)->not->toBeEmpty();
    foreach ($sem as $p) {
        expect($p->padrao)->toBe([]);
    }
});

it('semeia as 12 linhas de autoconsciência, todas com resposta', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    $linhas = ConsultaPergunta::where('cobertura', 'fora_do_catalogo')->get();

    // 12 desde 26/11/2026: `contato_por_setor` (conversa 46 da Clara).
    expect($linhas)->toHaveCount(12);
    foreach ($linhas as $l) {
        expect($l->fontes)->toBe([])->and($l->padrao)->toBe([])->and(trim((string) $l->resposta))->not->toBe('');
    }
    foreach (ConsultaPergunta::where('cobertura', 'sem_entrega')->get() as $l) {
        expect(trim((string) $l->resposta))->not->toBe('', "{$l->chave} sem resposta");
    }
});

function pergunta_nacional(string $chave, array $fontes): void
{
    ConsultaPergunta::create([
        'chave' => $chave, 'rotulo' => $chave, 'texto' => 'Pergunta de teste?', 'eixo' => 'identidade',
        'fontes' => $fontes, 'padrao' => $fontes, 'cobertura' => 'nacional', 'ordem' => 999, 'ativo' => true,
    ]);
}

function sem_entrega_pf(array $atributos = []): \Illuminate\Support\Collection
{
    $user = \App\Models\User::factory()->create(['is_admin' => false] + $atributos);
    test()->actingAs($user);

    return collect(app(CatalogoPerguntas::class)->semEntrega('PF', $user->id));
}

/** Motivo que o PRÓPRIO catálogo publica no card da fonte — é o que `semEntrega()` deve devolver. */
function auto_motivo_da_fonte(string $chaveFonte, string $tipoPessoa = 'PF', ?int $userId = null): ?string
{
    foreach (app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos($tipoPessoa, $userId) as $g) {
        foreach ($g['fontes'] as $f) {
            if ($f['chave'] === $chaveFonte) {
                return $f['motivo_manutencao'];
            }
        }
    }

    return null;
}

it('percebe sozinha a pergunta cuja unica fonte real esta em manutencao, com o motivo do catalogo', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    pergunta_nacional('teste_so_manutencao', ['cnd_obra']);
    $p = sem_entrega_pf()->firstWhere('chave', 'teste_so_manutencao');
    $motivo = auto_motivo_da_fonte('cnd_obra', 'PF', auth()->id());

    expect($p)->not->toBeNull()
        ->and($p->declaraNaoEntregar())->toBeTrue()
        ->and($p->cobertura)->toBe('sem_entrega')
        ->and($p->padrao)->toBe([])
        ->and(trim((string) $motivo))->not->toBe('')
        ->and($p->resposta)->toBe($motivo)
        ->and($p->resposta)->not->toContain('nenhuma das fontes desta pergunta');
});

it('percebe sozinha a pergunta cuja unica fonte saiu do catalogo visivel', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    // Chave que não existe para tipo de alvo NENHUM: é isso que "saiu do catálogo" quer dizer.
    // `falencias` (a fixture antiga) existe e é só de PJ — aquilo é `naoSeAplica`, não isto.
    pergunta_nacional('teste_fora_do_catalogo', ['fonte_que_nunca_existiu']);

    expect(sem_entrega_pf()->pluck('chave'))->toContain('teste_fora_do_catalogo');
});

it('conta sem o primeiro deposito recebe a frase do deposito, nunca "nenhuma fonte disponivel"', function () {
    // O baseline da suíte desliga o gate comercial (`tests/Pest.php`); quem o testa o liga aqui.
    // `cenprot_sp_protestos` fica FORA da lista de propósito: ela publica outro motivo, e o do
    // depósito tem de vencer — foi o caso real do usuário 659 em produção.
    config()->set('advocacia.fontes_exigem_deposito', ['protestos', 'protestos_resumo']);
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    // Saldo sem nunca ter depositado (trial legado, bônus): desde o Pix da primeira consulta
    // (20/11/2026) a conta com saldo R$ 0 não trava, porque paga a consulta no próprio Pix.
    $p = sem_entrega_pf(['credits' => 10])->firstWhere('chave', 'protestos');

    expect($p)->not->toBeNull('protestos deveria cair em semEntrega numa conta sem depósito')
        ->and($p->resposta)->toBe(\App\Support\Consultas\ExigeDeposito::MOTIVO)
        ->and($p->resposta)->not->toContain('nenhuma das fontes desta pergunta');
});

it('pergunta cujas fontes nao existem para este tipo de alvo sai de semEntrega e vai para naoSeAplica', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    $catalogo = app(CatalogoPerguntas::class);

    // `certidao_tjmt_*` só existe para PF; `falencias` (única fonte de `falencia`) só para PJ.
    $pj = collect($catalogo->naoSeAplica('PJ', null))->pluck('chave');
    $pf = collect($catalogo->naoSeAplica('PF', null))->pluck('chave');

    expect($pj)->toContain('certidoes_tjmt_civel')
        ->and(collect($catalogo->semEntrega('PJ', null))->pluck('chave'))->not->toContain('certidoes_tjmt_civel')
        ->and($pf)->toContain('falencia')
        ->and(collect($catalogo->semEntrega('PF', null))->pluck('chave'))->not->toContain('falencia');
});

it('nenhuma pergunta sai de semEntrega com a frase genérica: o motivo é sempre do catálogo', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    $catalogo = app(CatalogoPerguntas::class);
    $user = \App\Models\User::factory()->create(['is_admin' => false]);

    foreach (['PF', 'PJ'] as $tipo) {
        foreach ([null, $user->id] as $uid) {
            foreach ($catalogo->semEntrega($tipo, $uid) as $p) {
                expect((string) $p->resposta)->not->toContain('nenhuma das fontes desta pergunta',
                    "{$p->chave} ({$tipo}) ainda devolve a frase genérica")
                    ->and(trim((string) $p->resposta))->not->toBe('', "{$p->chave} ({$tipo}) sem motivo");
            }
        }
    }
});

it('o filtro de tipo de pessoa vale também para a pergunta que declara não entregar', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    ConsultaPergunta::create([
        'chave' => 'teste_so_pf_sem_entrega', 'rotulo' => 'T', 'texto' => 'T?', 'eixo' => 'identidade',
        'fontes' => [], 'padrao' => [], 'cobertura' => 'sem_entrega', 'resposta' => 'Não entregamos.',
        'tipo_pessoa' => 'PF', 'ordem' => 998, 'ativo' => true,
    ]);
    $catalogo = app(CatalogoPerguntas::class);

    expect(collect($catalogo->todas('PF', null))->pluck('chave'))->toContain('teste_so_pf_sem_entrega')
        ->and(collect($catalogo->todas('PJ', null))->pluck('chave'))->not->toContain('teste_so_pf_sem_entrega');
});

it('cobertura declarada se desfaz quando a fonte volta a entregar', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    $disponivel = collect(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos('PF', null))
        ->flatMap(fn ($g) => $g['fontes'])->firstWhere('estado', 'disponivel')['chave'];
    ConsultaPergunta::where('chave', 'marcas')->update(['fontes' => [$disponivel], 'padrao' => []]);
    $catalogo = app(CatalogoPerguntas::class);

    expect(ConsultaPergunta::where('chave', 'marcas')->value('cobertura'))->toBe('sem_entrega')
        ->and(collect($catalogo->semEntrega('PF', null))->pluck('chave'))->not->toContain('marcas')
        ->and(collect($catalogo->naoSeAplica('PF', null))->pluck('chave'))->not->toContain('marcas')
        ->and(collect($catalogo->todas('PF', null))->pluck('chave'))->toContain('marcas');
});

it('basta uma fonte entregar: manutencao mais disponivel fica fora de semEntrega', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    pergunta_nacional('teste_mista', ['cnd_obra', 'cadastro_pf']);

    expect(sem_entrega_pf()->pluck('chave'))->not->toContain('teste_mista', 'quem_e', 'ficha_criminal');
});

it('fonte vendida por orcamento entrega: as perguntas do TJGO nao entram em semEntrega', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    $chaves = sem_entrega_pf()->pluck('chave');
    $catalogo = app(CatalogoPerguntas::class);
    $user = auth()->user();

    foreach (['certidoes_tjgo_outras', 'certidoes_tjgo_execucao', 'certidoes_tjgo_familia_sucessoes'] as $k) {
        expect($catalogo->de($k))->not->toBeNull()
            ->and($chaves)->not->toContain($k)
            ->and(collect($catalogo->todas('PF', $user->id))->pluck('chave'))->toContain($k);
    }
});

it('a sobreposicao existe e significa: esta na tela e nao entrega agora', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    pergunta_nacional('teste_so_manutencao', ['cnd_obra']);
    $sem = sem_entrega_pf();
    $todas = collect(app(CatalogoPerguntas::class)->todas('PF', auth()->id()))->pluck('chave');
    $sobrepostas = $sem->filter(fn ($p) => $todas->contains($p->chave));

    expect($sobrepostas->pluck('chave'))->toContain('teste_so_manutencao');
    foreach ($sobrepostas as $p) {
        expect($p->declaraNaoEntregar())->toBeTrue();
    }
});
