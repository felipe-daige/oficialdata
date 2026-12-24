<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Matriz;
use App\Support\Cnpj;
use App\Support\Consultas\FontesDaRaiz;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/** Matriz e filiais no mesmo pedido: fonte que cobre a raiz roda uma vez. docs/produtos/consulta-cnpj/filiais.md */
function raizAlvo(int $id, int $ordem, string $raiz = '33000167'): array
{
    return ['tipo' => 'participante', 'id' => $id, 'documento' => Cnpj::daOrdem($raiz, $ordem), 'tipo_pessoa' => 'PJ'];
}

function raizMatriz(array $fontes, array $alvos, bool $umaVezPorRaiz = true): Matriz
{
    $catalogo = Mockery::mock(CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('chavesDisponiveis')->andReturn($fontes);
    $catalogo->shouldReceive('aceitaTipo')->andReturn(true);
    $catalogo->shouldReceive('fonteDe')->andReturn(null);
    $catalogo->shouldReceive('fontesSemPrecoPara', 'fontesComVendaBloqueada')->andReturn([]);
    $catalogo->shouldIgnoreMissing();

    return (new AplicabilidadeMatriz($catalogo))->montar($fontes, $alvos, umaVezPorRaiz: $umaVezPorRaiz);
}

it('a fonte da raiz fica só na matriz; a de estabelecimento roda em todos', function () {
    $alvos = [raizAlvo(1, 2), raizAlvo(2, 1), raizAlvo(3, 3)];
    $m = raizMatriz(['cnd_federal', 'crf_fgts'], $alvos);

    expect($m->fontesDe($alvos[0]))->toBe(['crf_fgts'])
        ->and($m->fontesDe($alvos[1]))->toBe(['cnd_federal', 'crf_fgts'])
        ->and($m->fontesDe($alvos[2]))->toBe(['crf_fgts'])
        ->and($m->exclusoesDe($alvos[0])['cnd_federal']['motivo'])->toBe(Matriz::COBERTA_PELA_RAIZ)
        ->and($m->exclusoesDe($alvos[0])['cnd_federal']['detalhe'])->toContain(Cnpj::formatar(Cnpj::daOrdem('33000167', 1)));
});

it('sem a regra da raiz (KYC de empresa), matriz e filial levam a fonte da raiz', function () {
    $alvos = [raizAlvo(1, 1), raizAlvo(2, 2)];
    $m = raizMatriz(['cndt', 'crf_fgts'], $alvos, umaVezPorRaiz: false);

    expect($m->fontesDe($alvos[0]))->toBe(['cndt', 'crf_fgts'])
        ->and($m->fontesDe($alvos[1]))->toBe(['cndt', 'crf_fgts'])
        ->and($m->exclusoesDe($alvos[1]))->toBe([]);
});

it('sem a matriz no pedido, a primeira filial representa a empresa', function () {
    $alvos = [raizAlvo(1, 4), raizAlvo(2, 2)];
    $m = raizMatriz(['cndt'], $alvos);

    expect($m->fontesDe($alvos[0]))->toBe(['cndt'])->and($m->fontesDe($alvos[1]))->toBe([]);
});

it('🔴 filial sozinha, empresas diferentes e CPF não perdem fonte nenhuma', function () {
    $sozinha = raizAlvo(1, 2);
    expect(raizMatriz(['cnd_federal'], [$sozinha])->fontesDe($sozinha))->toBe(['cnd_federal']);

    $duas = [raizAlvo(1, 1), raizAlvo(2, 1, '00000000')];
    $m = raizMatriz(['cnd_federal'], $duas);
    expect($m->fontesDe($duas[0]))->toBe(['cnd_federal'])->and($m->fontesDe($duas[1]))->toBe(['cnd_federal']);

    $pf = [['tipo' => 'cliente', 'id' => 1, 'documento' => '52998224725', 'tipo_pessoa' => 'PF'], ['tipo' => 'cliente', 'id' => 2, 'documento' => '52998224806', 'tipo_pessoa' => 'PF']];
    $m = raizMatriz(['cndt'], $pf);
    expect($m->fontesDe($pf[0]))->toBe(['cndt'])->and($m->fontesDe($pf[1]))->toBe(['cndt']);
});

it('o mesmo alvo repetido na lista não vira irmão de si mesmo', function () {
    $alvo = raizAlvo(1, 2);

    expect(raizMatriz(['cnd_federal'], [$alvo, $alvo])->fontesDe($alvo))->toBe(['cnd_federal']);
});

it('toda chave da lista existe no registro de fontes', function () {
    $registro = app(App\Services\Consultas\FonteRegistry::class);

    foreach (FontesDaRaiz::CHAVES as $chave) {
        expect($registro->get($chave))->not->toBeNull("fonte {$chave} não existe");
    }
});

it('🔴 a cotação da tela descobre as irmãs pelo cadastro, sem depender do que o navegador manda', function () {
    $user = User::factory()->create();
    $c = Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => Cnpj::daOrdem('33000167', 1), 'razao_social' => 'EMPRESA TESTE SA', 'nome' => 'EMPRESA TESTE SA', 'ativo' => true]);
    $p = Participante::create(['user_id' => $user->id, 'documento' => Cnpj::daOrdem('33000167', 2), 'razao_social' => 'EMPRESA TESTE SA', 'cliente_id' => $c->id]);

    $metodo = new ReflectionMethod(App\Http\Controllers\Dashboard\ConsultaController::class, 'escopoDeCadastroDosAlvos');
    $this->actingAs($user);
    $escopo = $metodo->invoke(app(App\Http\Controllers\Dashboard\ConsultaController::class), [['tipo' => 'cliente', 'id' => $c->id], ['tipo' => 'participante', 'id' => $p->id]]);

    expect($escopo['cliente:'.$c->id]['documento'])->toBe($c->documento)
        ->and($escopo['participante:'.$p->id]['documento'])->toBe($p->documento);
});
