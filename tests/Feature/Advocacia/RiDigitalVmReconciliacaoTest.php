<?php

use App\Models\CartorioDocumentoPedido;
use App\Services\Consultas\Cartorio\ReconciliacaoMatriculaOnr;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('casa fixture real do lote 901, recusa dono e ambiguidade', function () {
    $lista = [['protocolo' => 'VM031239928', 'matricula' => '30438', 'cartorio' => '01º - PARAGUAÇU PAULISTA - SP', 'data' => '08/10/2026']];
    $imovel = ['matricula' => '30438', 'cartorio' => '1', 'municipio' => 'Paraguaçu Paulista', 'uf' => 'SP'];
    $ref = CarbonImmutable::parse('2026-10-08 20:00:00', 'UTC');
    $svc = app(ReconciliacaoMatriculaOnr::class);
    expect($svc->resultadoNaLista($imovel, $lista, $ref))->toBe(['respondeu' => true, 'protocolo' => 'VM031239928']);
    expect($svc->resultadoNaLista($imovel, [...$lista, array_replace($lista[0], ['protocolo' => 'VM031239929'])], $ref))
        ->toBe(['respondeu' => false, 'protocolo' => null]);
    expect($svc->resultadoNaLista(array_replace($imovel, ['uf' => 'MS']), $lista, $ref))
        ->toBe(['respondeu' => true, 'protocolo' => null]);
    CartorioDocumentoPedido::create(['documento' => 'registradores_matricula', 'user_id' => \App\Models\User::factory()->create()->id, 'uf' => 'SP', 'municipio' => 'Paraguaçu Paulista', 'municipio_slug' => 'paraguacu-paulista', 'cartorio' => 1, 'matricula' => '30438', 'origem' => 'protocolo', 'numero_pedido' => 'VM031239928', 'observado_em' => now()]);
    expect($svc->resultadoNaLista($imovel, $lista, $ref))->toBe(['respondeu' => true, 'protocolo' => null]);
});
