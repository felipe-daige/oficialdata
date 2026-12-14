<?php

use App\Http\Controllers\Dashboard\ProcessosController;
use App\Models\User;
use App\Services\Consultas\Pdpj\PdpjTransporte;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * O modal "Buscar processos" nasce com tudo marcado. Desde que as combinadas viraram internas
 * (02/12/2026), o catálogo oferecia a combinada E as duas por grau do mesmo tribunal, e uma busca
 * rodaria as três. Aqui vale a combinada, uma chamada por tribunal, como na busca nacional.
 */
it('o modal de busca oferece a combinada do tribunal, nunca ela e as por grau juntas', function () {
    // O TJSP eproc só fica pronto com saída pela porta do eproc (residencial ou Oracle), que a produção
    // liga no `.env` e o CI não. O teste declara o mundo que descreve.
    config(['consultas.providers.pdpj.habilitado' => true, 'rpa.proxy_residencial.ativo' => true,
        'rpa.proxy_residencial.host' => 'res.test', 'rpa.proxy_residencial.porta' => 12321]);
    app()->instance(PdpjTransporte::class, Mockery::mock(PdpjTransporte::class, ['sessaoValida' => true, 'disponivel' => true]));
    $this->actingAs(User::factory()->create());

    $metodo = new ReflectionMethod(ProcessosController::class, 'fontesDeBusca');
    $chaves = array_column($metodo->invoke(app(ProcessosController::class)), 'chave');

    expect($chaves)->toContain('tjmt_processos', 'pdpj_processos_tjes', 'trf1_pje_primeiro_grau', 'tjsp_eproc_primeiro_grau', 'tjsp_eproc_segundo_grau')
        ->not->toContain('tjmt_processos_primeiro_grau', 'tjmt_processos_segundo_grau', 'pdpj_processos_tjes_g1', 'pdpj_processos_tjes_g2');
});
