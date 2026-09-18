<?php

use App\Models\Account;
use App\Models\User;
use App\Support\FonteSensivel;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Os DOIS eixos de "fonte sensível" — e por que não podem ser a mesma lista.
 *
 * 🔴 `advocacia.fontes_sensiveis` responde "exige finalidade LGPD declarada a cada consulta?".
 * É anterior a tudo isto e vale para dado pessoal de terceiro venha de onde vier.
 *
 * 🔴 `advocacia.fontes_liberacao_por_conta` responde "só roda na conta que a operação habilitou?".
 * É o gate de 2026-09-12, e existe por causa da ORIGEM do dado, não da sua natureza: as cinco
 * fontes do agregador do Telegram não têm contrato, DPA nem origem nomeável, e por isso a conta que
 * as usa precisa estar identificada. Certidão criminal de tribunal e antecedentes da PF são dado
 * igualmente sensível — e por isso continuam exigindo finalidade —, mas vêm de provedor com
 * contrato: não há a quem identificar além de quem já declara a finalidade.
 *
 * Unir as duas listas foi o erro da primeira versão: tirar uma fonte do gate de conta apagaria
 * junto a exigência de finalidade dela, que é controle de LGPD e não tem nada a ver com origem.
 */
function contaSemLiberacao(): User
{
    $dono = User::factory()->create(['is_admin' => false]);
    Account::create(['owner_user_id' => $dono->id, 'nome' => 'Escritório']);

    return $dono->fresh();
}

it('exige liberação por conta só para as fontes listadas no eixo próprio', function () {
    config()->set('advocacia.fontes_sensiveis', ['investigativa_cpf' => true, 'mandado_prisao' => true]);
    config()->set('advocacia.fontes_liberacao_por_conta', ['investigativa_cpf']);

    $dono = contaSemLiberacao();

    expect(FonteSensivel::liberadaPara($dono, 'investigativa_cpf'))->toBeFalse()
        ->and(FonteSensivel::liberadaPara($dono, 'mandado_prisao'))->toBeTrue();
});

it('não exige liberação de fonte que é sensível mas está fora do eixo', function () {
    config()->set('advocacia.fontes_sensiveis', ['antecedentes_pf' => true, 'certidao_tjmg_criminal' => true]);
    config()->set('advocacia.fontes_liberacao_por_conta', []);

    $dono = contaSemLiberacao();

    expect(FonteSensivel::liberadaPara($dono, 'antecedentes_pf'))->toBeTrue()
        ->and(FonteSensivel::liberadaPara($dono, 'certidao_tjmg_criminal'))->toBeTrue();
});

it('não exige liberação de fonte que não é sensível nem está no eixo', function () {
    config()->set('advocacia.fontes_liberacao_por_conta', ['investigativa_cpf']);

    expect(FonteSensivel::liberadaPara(contaSemLiberacao(), 'cadastro'))->toBeTrue();
});

it('traz as cinco do Telegram no eixo, por padrão do ambiente', function () {
    // Guarda de completude: fonte do agregador sem contrato entra no eixo, não só no `fontes_sensiveis`.
    expect(FonteSensivel::chavesDoEixo())->toBe([
        'busca_cpf_por_nome',
        'confirmacao_veicular',
        'investigativa_cpf',
        'titular_email',
        'titular_telefone',
    ]);
});

it('mantém a exigência de finalidade LGPD independente do eixo', function () {
    config()->set('advocacia.fontes_sensiveis', ['mandado_prisao' => true]);
    config()->set('advocacia.fontes_liberacao_por_conta', []);

    // `chavesSensiveis()` é o que dispara a declaração de finalidade — e ela não olha o eixo novo.
    expect(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->selecaoTemSensivel(['mandado_prisao']))
        ->toBeTrue();
});

it('só oferece ao admin as fontes do eixo, nunca todas as sensíveis', function () {
    config()->set('advocacia.fontes_sensiveis', ['investigativa_cpf' => true, 'mandado_prisao' => true]);
    config()->set('advocacia.fontes_liberacao_por_conta', ['investigativa_cpf']);

    $admin = User::factory()->create(['is_admin' => true]);
    $dono = contaSemLiberacao();

    // Liberar algo fora do eixo não faz sentido: não há gate para destravar.
    expect(fn () => app(\App\Services\Admin\AdminAcaoService::class)
        ->definirFontesSensiveis($admin, $dono, ['mandado_prisao'], 'Tentativa.'))
        ->toThrow(InvalidArgumentException::class);
});
