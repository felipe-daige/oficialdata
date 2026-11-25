<?php

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Api\BuscaNacional\EmpresaBuscaNacional;
use App\Services\Api\BuscaNacional\ResultadoBuscaNacional;
use App\Support\Cnpj;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/** Buscas da mesma empresa lado a lado, processo contado uma vez. docs/produtos/consulta-cnpj/filiais.md */
function empLote(User $u, string $doc, string $status = 'concluido'): ConsultaLote
{
    return ConsultaLote::create(['user_id' => $u->id, 'status' => $status, 'total_participantes' => 1,
        'resultado_resumo' => ['api_slug' => 'busca-processual-nacional', 'busca_nacional' => ['documento' => $doc, 'fontes' => ['trt1']]]]);
}

function empResultados(array $porLote): void
{
    $fake = Mockery::mock(ResultadoBuscaNacional::class);
    $fake->shouldReceive('montar')->andReturnUsing(fn (ConsultaLote $l) => $porLote[$l->id]);
    app()->instance(ResultadoBuscaNacional::class, $fake);
}

function empRes(array $numeros, int $naoListados = 0): array
{
    return ['total' => count($numeros) + $naoListados, 'nao_listados' => $naoListados,
        'processos' => array_map(fn ($n) => ['numero' => $n, 'so_bndt' => false], $numeros)];
}

it('soma a empresa contando cada processo uma vez, a matriz primeiro', function () {
    $u = User::factory()->create();
    $filial = empLote($u, Cnpj::daOrdem('33000167', 2));
    $matriz = empLote($u, Cnpj::daOrdem('33000167', 1));
    empLote(User::factory()->create(), Cnpj::daOrdem('33000167', 3));
    empLote($u, Cnpj::daOrdem('00000000', 1));
    empResultados([$matriz->id => empRes(['A', 'B'], 3), $filial->id => empRes(['B', 'C'])]);

    $e = app(EmpresaBuscaNacional::class)->montar($filial);

    expect($e['unicos'])->toBe(3)
        ->and($e['nao_listados'])->toBe(3)
        ->and(array_column($e['estabelecimentos'], 'lote_id'))->toBe([$matriz->id, $filial->id])
        ->and($e['estabelecimentos'][0]['matriz'])->toBeTrue()
        ->and($e['estabelecimentos'][1]['atual'])->toBeTrue();
});

it('busca refeita conta só a mais recente; erro e busca solitária não aparecem', function () {
    $u = User::factory()->create();
    empLote($u, Cnpj::daOrdem('33000167', 1));
    $nova = empLote($u, Cnpj::daOrdem('33000167', 1));
    empLote($u, Cnpj::daOrdem('33000167', 2), 'erro');

    expect(app(EmpresaBuscaNacional::class)->montar($nova))->toBeNull();
});

it('sem total enquanto alguma busca roda', function () {
    $u = User::factory()->create();
    $a = empLote($u, Cnpj::daOrdem('33000167', 1));
    empLote($u, Cnpj::daOrdem('33000167', 2), 'processando');
    empResultados([$a->id => empRes(['A'])]);

    $e = app(EmpresaBuscaNacional::class)->montar($a);

    expect($e['unicos'])->toBeNull()->and($e['estabelecimentos'][1]['pronto'])->toBeFalse();
});
