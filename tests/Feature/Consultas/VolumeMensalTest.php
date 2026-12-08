<?php

use App\Models\AccountMember;
use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Consultas\ConsumoInclusoService;
use App\Services\Consultas\FranquiaCota;
use App\Services\Consultas\VolumeMensal;
use App\Support\Consultas\EixoFranquia;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Desconto por volume no mês (Felipe, 07/12/2026): o contador reusa o ledger da franquia com dois
 * eixos próprios. Spec: docs/superpowers/specs/2026-12-07-faixas-volume-cartorio-design.md.
 */
function contaComMembroVolume(): array
{
    $dono = User::factory()->create();
    $vinculo = app(AccountService::class)->ensureForOwner($dono);
    $membro = User::factory()->create();
    AccountMember::create([
        'account_id' => $vinculo->account_id,
        'user_id' => $membro->id,
        'papel' => AccountMember::PAPEL_OPERADOR,
        'permissoes' => array_fill_keys(AccountMember::MODULOS, true),
        'entrou_em' => now(),
    ]);

    return [$dono, $membro, (int) $vinculo->account_id];
}

it('conta só a conta do dono, somando membros', function () {
    [$dono, $membro] = contaComMembroVolume();
    $volume = app(VolumeMensal::class);

    $volume->registrar($dono, EixoFranquia::VOLUME_CARTORIO, 'registradores_matricula', 'cliente:1', null);
    $volume->registrar($membro, EixoFranquia::VOLUME_CARTORIO, 'pesquisa_previa_bens', 'cliente:2', null);
    [$outro] = contaComMembroVolume();
    $volume->registrar($outro, EixoFranquia::VOLUME_CARTORIO, 'registradores_matricula', 'cliente:3', null);

    expect($volume->noMes($membro, EixoFranquia::VOLUME_CARTORIO))->toBe(2)
        ->and($volume->noMes($dono, EixoFranquia::VOLUME_CARTORIO))->toBe(2)
        ->and($volume->proximaPosicao($dono, EixoFranquia::VOLUME_CARTORIO))->toBe(3)
        ->and($volume->noMes($dono, EixoFranquia::VOLUME_API))->toBe(0);
});

it('vira o mês à meia-noite de São Paulo, não às 21h', function () {
    [$dono] = contaComMembroVolume();
    $volume = app(VolumeMensal::class);

    // 30/11 às 22h em São Paulo = 01/12 01h UTC: é novembro.
    $this->travelTo(\Carbon\Carbon::parse('2026-12-01 01:00:00', 'UTC'));
    $volume->registrar($dono, EixoFranquia::VOLUME_API, 'cndt', 'cliente:1', null);

    $this->travelTo(\Carbon\Carbon::parse('2026-12-01 02:59:00', 'UTC'));
    $volume->esquecer();
    expect($volume->noMes($dono, EixoFranquia::VOLUME_API))->toBe(1);

    $this->travelTo(\Carbon\Carbon::parse('2026-12-01 04:00:00', 'UTC'));
    $volume->esquecer();
    expect($volume->noMes($dono, EixoFranquia::VOLUME_API))->toBe(0);
});

it('ignora linha estornada', function () {
    [$dono] = contaComMembroVolume();
    $volume = app(VolumeMensal::class);

    $id = $volume->registrar($dono, EixoFranquia::VOLUME_CARTORIO, 'registradores_matricula', 'cliente:1', null);
    app(FranquiaCota::class)->estornarRegistro($id);
    $volume->esquecer();

    expect($volume->noMes($dono, EixoFranquia::VOLUME_CARTORIO))->toBe(0);
});

it('classifica as faixas nas divisas', function () {
    expect(VolumeMensal::faixa(EixoFranquia::VOLUME_CARTORIO, 10))->toBe('padrao')
        ->and(VolumeMensal::faixa(EixoFranquia::VOLUME_CARTORIO, 11))->toBe('volume')
        ->and(VolumeMensal::faixa(EixoFranquia::VOLUME_CARTORIO, 50))->toBe('volume')
        ->and(VolumeMensal::faixa(EixoFranquia::VOLUME_CARTORIO, 51))->toBe('atacado')
        ->and(VolumeMensal::faixa(EixoFranquia::VOLUME_API, 500))->toBe('padrao')
        ->and(VolumeMensal::faixa(EixoFranquia::VOLUME_API, 501))->toBe('volume')
        ->and(VolumeMensal::faixa(EixoFranquia::VOLUME_API, 2000))->toBe('volume')
        ->and(VolumeMensal::faixa(EixoFranquia::VOLUME_API, 2001))->toBe('atacado')
        ->and(VolumeMensal::proximaFaixaEm(EixoFranquia::VOLUME_CARTORIO, 12))->toBe(51)
        ->and(VolumeMensal::proximaFaixaEm(EixoFranquia::VOLUME_CARTORIO, 3))->toBe(11)
        ->and(VolumeMensal::proximaFaixaEm(EixoFranquia::VOLUME_API, 2500))->toBeNull()
        ->and(VolumeMensal::divisas(EixoFranquia::VOLUME_API))->toBe(['padrao' => 500, 'volume' => 2000]);
});

it('não soma volume como cota usada', function () {
    [$dono, , $conta] = contaComMembroVolume();
    app(VolumeMensal::class)->registrar($dono, EixoFranquia::VOLUME_CARTORIO, 'registradores_matricula', 'cliente:1', null);
    FranquiaConsumoRegistro::create([
        'account_id' => $conta, 'eixo' => EixoFranquia::CONSULTAS, 'unidades' => 1,
        'fonte_chave' => 'cndt', 'alvo_chave' => 'cliente:1', 'created_at' => now(),
    ]);

    $desde = now()->subDay();
    expect(app(FranquiaCota::class)->usado($conta, EixoFranquia::CONSULTAS, $desde))->toBe(1)
        ->and(app(ConsumoInclusoService::class)->consultasUsadas($conta, $desde))->toBe(1)
        ->and(EixoFranquia::TODOS)->not->toContain(EixoFranquia::VOLUME_CARTORIO)
        ->and(EixoFranquia::TODOS)->not->toContain(EixoFranquia::VOLUME_API);
});

it('a faixa Padrão é o avulso de hoje', function () {
    expect(config('planos.onr.taxas.registradores_certidao'))->toBe(39.90)
        ->and(config('planos.onr.faixas_volume.taxas.padrao.registradores_certidao'))->toBe(39.90)
        ->and(config('planos.onr.faixas_volume.taxas.atacado.registradores_cadeia_dominial'))->toBe(11.90)
        ->and(config('api.faixa_propria_avulsa'))->toBe(0.33)
        ->and(config('api.faixas_volume.base_066.atacado'))->toBe(0.39);
});
