<?php

use App\Models\ConsultaResultado;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\RetryConsultaService;
use Tests\Support\FonteDiagnosticoFake;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * F3 da spec: o diagnóstico por fonte também governa a OFERTA de reconsulta. Errar aqui não é só
 * texto — é oferecer ao cliente um botão que cobra de novo por uma falha que a origem já disse que
 * não muda. Ver docs/plataforma/camada-consultas/diagnostico-por-fonte.md.
 */

/** Registry só com as fontes de teste, para não depender de override de fonte real. */
function registryComFakes(FonteDiagnosticoFake ...$fontes): void
{
    app()->instance(FonteRegistry::class, new FonteRegistry($fontes));
}

function gravarErroFonteDireto(int $loteId, int $participanteId, array $erros): void
{
    $linha = ConsultaResultado::firstOrNew([
        'consulta_lote_id' => $loteId,
        'participante_id' => $participanteId,
    ]);
    $dados = $linha->resultado_dados ?? [];
    $dados['_fontes_erro'] = $erros;
    $linha->resultado_dados = $dados;
    $linha->status = 'erro';
    $linha->save();
}

it('não oferece reconsulta quando a fonte declara que repetir não muda nada', function () {
    [$loteId, $participanteId] = montarLoteParticipante();

    registryComFakes(
        new FonteDiagnosticoFake('fonte_veto', [
            620 => [
                'rotulo' => 'Sem dados na origem',
                'texto' => 'A origem não tem dados suficientes sobre este alvo. Repetir é cobrado e devolve o mesmo.',
                'reconsulta_util' => false,
                'responsavel' => 'origem',
            ],
        ]),
        new FonteDiagnosticoFake('fonte_neutra'),
    );

    gravarErroFonteDireto($loteId, $participanteId, [
        'fonte_veto' => ['origem' => 'integracao', 'status' => 'erro_participante', 'codigo' => 620, 'tentativas' => 0],
        'fonte_neutra' => ['origem' => 'integracao', 'status' => 'erro_participante', 'codigo' => 620, 'tentativas' => 0],
    ]);

    $pend = app(RetryConsultaService::class)->pendentesRetry(
        App\Models\ConsultaLote::find($loteId),
    );

    expect(collect($pend['elegiveis'])->pluck('fonte')->all())->toBe(['fonte_neutra'])
        ->and(collect($pend['inelegiveis'])->pluck('fonte')->all())->toBe(['fonte_veto'])
        ->and(collect($pend['inelegiveis'])->firstWhere('fonte', 'fonte_veto')['motivo'])->toBe('reconsulta_inutil');
});

it('fonte sem override mantém o comportamento de hoje na reconsulta', function () {
    [$loteId, $participanteId] = montarLoteParticipante();

    // `reconsulta_util` global do 620 já é false (config), e mesmo assim a fonte segue elegível —
    // é o comportamento vigente, e esta feature não o altera: só o override, que é uma afirmação
    // específica daquela origem, tira o botão.
    registryComFakes(new FonteDiagnosticoFake('fonte_neutra'));

    gravarErroFonteDireto($loteId, $participanteId, [
        'fonte_neutra' => ['origem' => 'integracao', 'status' => 'erro_participante', 'codigo' => 620, 'tentativas' => 0],
    ]);

    $pend = app(RetryConsultaService::class)->pendentesRetry(
        App\Models\ConsultaLote::find($loteId),
    );

    expect(collect($pend['elegiveis'])->pluck('fonte')->all())->toBe(['fonte_neutra'])
        ->and($pend['inelegiveis'])->toBe([]);
});

it('override sobrescreve os dois eixos da taxonomia, sem mexer no texto do motivo', function () {
    registryComFakes(new FonteDiagnosticoFake('fonte_veto', [
        615 => [
            'rotulo' => 'Nada a reconsultar',
            'texto' => 'A origem respondeu em definitivo.',
            'reconsulta_util' => false,
            'responsavel' => 'plataforma',
        ],
    ]));

    $svc = app(RetryConsultaService::class);

    // Sem chave: taxonomia global intacta (615 = origem instável, reconsulta vale a pena).
    expect($svc->motivoDe(615)['reconsulta_util'])->toBeTrue()
        ->and($svc->motivoDe(615)['responsavel'])->toBe('origem')
        ->and($svc->reconsultaUtil(615))->toBeTrue();

    // Com a chave da fonte que reinterpreta o código: os eixos viram os dela...
    $comFonte = $svc->motivoDe(615, 'fonte_veto');
    expect($comFonte['reconsulta_util'])->toBeFalse()
        ->and($comFonte['responsavel'])->toBe('plataforma')
        ->and($svc->reconsultaUtil(615, 'fonte_veto'))->toBeFalse()
        // ...mas rótulo/orientação/ícone continuam sendo os do motivo global, que agrupa a tarja
        // da tela do lote — o override é sobre o EIXO, não sobre a apresentação do grupo.
        ->and($comFonte['motivo'])->toBe($svc->motivoDe(615)['motivo'])
        ->and($comFonte['orientacao'])->toBe($svc->motivoDe(615)['orientacao']);
});

it('override sem os eixos declarados não muda nada na taxonomia', function () {
    registryComFakes(new FonteDiagnosticoFake('fonte_texto', [
        620 => ['rotulo' => 'Só texto', 'texto' => 'Override que só reescreve o card.'],
    ]));

    $svc = app(RetryConsultaService::class);

    expect($svc->motivoDe(620, 'fonte_texto'))->toBe($svc->motivoDe(620));
});
