<?php

use App\Services\Consultas\Contracts\FonteDaTelaPropria;
use App\Services\Consultas\FonteRegistry;
use App\Support\Consultas\AcordoComercial;
use App\Support\Consultas\CustoFonte;
use App\Support\Consultas\EixoFranquia;
use App\Support\Planos\EscadaPlanos;

/*
 * A cota do dia sai do CUSTO da fonte, não de lista fechada (Felipe, 16/12/2026).
 * Contrato: docs/plataforma/camada-consultas/cota-diaria.md
 */

test('fonte de custo quase zero entra na cota do dia sem ninguém listar', function (string $chave) {
    expect(config('planos.ordinarias'))->not->toContain($chave)
        ->and(EscadaPlanos::ordinaria($chave))->toBeTrue()
        ->and(EixoFranquia::de($chave, true, diaria: true))->toBe(EixoFranquia::CONSULTAS);
})->with([
    'trf5_pje_segundo_grau', 'tjpe_pje_primeiro_grau', 'trf2_eproc_segundo_grau', 'tjpa_processos_primeiro_grau',
    'tjrr_projudi_primeiro_grau', 'pdpj_processos_stj', 'pdpj_processos_tse', 'pdpj_processos_tjpi_g1',
    'certidao_tjes', 'ofac_sancoes', 'onu_sancoes', 'icij_offshore_leaks', 'sit_trabalho_escravo',
]);

test('revenda, custo variável e localização vão para a cota especial (16/12/2026)', function (string $chave) {
    expect(EixoFranquia::de($chave, true, diaria: true))->toBe(EixoFranquia::ESPECIAIS);
})->with([
    'protestos', 'ibama_embargos', 'credito_score_pf', 'tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau',
    'investigativa_cpf', 'confirmacao_veicular',
]);

test('dinheiro de terceiro e fonte desconhecida ficam fora das duas cotas', function (string $chave) {
    expect(EixoFranquia::de($chave, true, diaria: true))->toBeNull();
})->with([
    'cetesb_cnd', 'svma_certidao_ambiental', 'registradores_matricula',
    'registradores_eprotocolo', 'pesquisa_previa_nacional', 'fonte_futura',
]);

test('nenhuma fonte do registro entra por custo zero gastando dinheiro de terceiro', function () {
    $erradas = [];
    foreach (app(FonteRegistry::class)->todas() as $chave => $fonte) {
        if (! EscadaPlanos::ordinaria((string) $chave)) {
            continue;
        }
        $custo = CustoFonte::de((string) $chave);
        if (AcordoComercial::ehRepasse((string) $chave) || $fonte instanceof FonteDaTelaPropria
            || $custo === null || (AcordoComercial::ehSensivel((string) $chave) && ! in_array($chave, config('planos.ordinarias'), true))) {
            $erradas[] = $chave;
        }
    }

    expect($erradas)->toBe([]);
});

test('a lista de exceção tira da cota uma fonte barata', function () {
    config(['planos.fora_da_cota_do_dia' => ['ofac_sancoes', 'certidao_stj']]);

    expect(EscadaPlanos::ordinaria('ofac_sancoes'))->toBeFalse()
        ->and(EscadaPlanos::ordinaria('certidao_stj'))->toBeFalse();
});
