<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\AvisoConsultaConcluidaService;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O e-mail de entrega do lote síncrono conta o PRODUTO, não as portas por onde ele tentou sair.
 *
 * Arquivo separado do `CaminhoDiretoUmCardTest` porque depende do `AvisoConsultaConcluidaService`,
 * que ainda não está no git — anda junto da feature de e-mail do lote síncrono.
 */
it('o e-mail do lote síncrono conta o produto uma vez, não os dois caminhos', function () {
    $user = User::factory()->create();

    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'fontes_selecionadas' => ['cnd_federal'],
        'processado_em' => now(),
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(),
        'resultado_dados' => [
            'consultas_realizadas' => ['cnd_federal_direta', 'cnd_federal'],
            'cnd_federal_direta' => ['status' => 'INDETERMINADO', 'mensagem' => 'Sem emissão online.'],
            'cnd_federal' => [
                'status' => 'Negativa', 'situacao' => 'Válida', 'conseguiu_emitir' => true,
                'comprovante_arquivo' => 'comprovantes/1/2026/09/cnd.pdf',
            ],
        ],
    ]);

    $metodo = (new ReflectionClass(AvisoConsultaConcluidaService::class))->getMethod('alvosDoLote');
    $metodo->setAccessible(true);

    $alvos = $metodo->invoke(app(AvisoConsultaConcluidaService::class), $lote->id);

    expect(array_column($alvos[0]['fontes'], 'chave'))->toBe(['cnd_federal']);
});
