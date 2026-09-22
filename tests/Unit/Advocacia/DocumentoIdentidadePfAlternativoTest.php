<?php

use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Matriz;

/**
 * Buraco do lote 704 (2026-09-21): `certidao_tjsp_criminal` cobrou R$ 1,00 de um CPF sem RG nem
 * CIN. `requisitos_pf`, sendo uma lista única (E), não sabe expressar o OU exclusivo que a origem
 * exige (RG × CIN) — por isso a exigência não estava em lugar nenhum, e a fonte só descobria a
 * falta DEPOIS de debitar, dentro do job (`TjspDistribuicaoFonteBase::identidade()`), sendo
 * estornada em seguida. Estes testes travam `AplicabilidadeMatriz::camposFaltantes()` — o ÚNICO
 * ponto que decide se a célula (fonte × alvo) roda, ANTES do dinheiro sair.
 */
function alvoPfTjsp(array $extra = []): array
{
    return array_merge([
        'tipo' => 'participante', 'id' => 1, 'tipo_pessoa' => 'PF', 'documento' => '85567990510',
        'nome' => 'DIEGO DE MAGALHAES SIMAS', 'genero' => 'MASCULINO',
        'nome_mae' => 'SOLANGE CRISTINA DE MAGALHAES SIMAS', 'birthdate' => '1993-11-19',
    ], $extra);
}

function liberarCertidaoTjspCriminal(): void
{
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjsp_criminal']);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
}

it('trava certidao_tjsp_criminal quando o alvo PF não tem RG nem CIN', function () {
    liberarCertidaoTjspCriminal();

    $alvo = alvoPfTjsp();
    $matriz = app(AplicabilidadeMatriz::class)->montar(['certidao_tjsp_criminal'], [$alvo]);

    expect($matriz->vazia())->toBeTrue();

    $exclusao = $matriz->exclusoesDe($alvo)['certidao_tjsp_criminal'] ?? null;
    expect($exclusao)->not->toBeNull()
        ->and($exclusao['motivo'])->toBe(Matriz::FALTA_DADO)
        ->and($exclusao['detalhe'])->toContain('RG (ou expedição da CIN)')
        // A chave crua nunca chega ao usuário — mesma regra do `rotular()` para requisitos comuns.
        ->and($exclusao['detalhe'])->not->toContain('documento_identidade_pf');
});

it('libera certidao_tjsp_criminal quando o alvo PF só tem RG', function () {
    liberarCertidaoTjspCriminal();

    $matriz = app(AplicabilidadeMatriz::class)
        ->montar(['certidao_tjsp_criminal'], [alvoPfTjsp(['rg' => '123456789'])]);

    expect($matriz->vazia())->toBeFalse();
});

it('libera certidao_tjsp_criminal quando o alvo PF só declarou a CIN', function () {
    liberarCertidaoTjspCriminal();

    $matriz = app(AplicabilidadeMatriz::class)
        ->montar(['certidao_tjsp_criminal'], [alvoPfTjsp(['cin_expedicao' => '2020-01-01'])]);

    expect($matriz->vazia())->toBeFalse();
});

it('não altera fonte PF sem grupo alternativo configurado (regressão)', function () {
    // `cadastro_pf` só pede `birthdate` — nunca teve exigência de RG/CIN, e não pode passar a ter.
    config()->set('advocacia.fontes_publicas_liberadas', ['cadastro_pf']);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');

    $matriz = app(AplicabilidadeMatriz::class)->montar(['cadastro_pf'], [alvoPfTjsp(['birthdate' => '1993-11-19'])]);

    expect($matriz->vazia())->toBeFalse();
});

it('antecedentes_sp exige os TRÊS campos do ramo RG, não bastando um deles', function () {
    config()->set('advocacia.fontes_sensiveis.antecedentes_sp', true);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');

    // RG sozinho, sem dígito nem expedição — o ramo RG completo não fecha, e CIN não foi informada.
    $matriz = app(AplicabilidadeMatriz::class)
        ->montar(['antecedentes_sp'], [alvoPfTjsp(['rg' => '123456789'])]);

    expect($matriz->vazia())->toBeTrue();
});

it('antecedentes_sp libera pelo ramo CIN sozinho', function () {
    config()->set('advocacia.fontes_sensiveis.antecedentes_sp', true);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');

    $matriz = app(AplicabilidadeMatriz::class)
        ->montar(['antecedentes_sp'], [alvoPfTjsp(['cin_expedicao' => '2020-01-01'])]);

    expect($matriz->vazia())->toBeFalse();
});

/**
 * TJAL herda `SajDistribuicaoDiretaFonteBase::identidade()` (mesmo RG × CIN do TJSP) e é a ÚNICA
 * implementação da certidão — não há revenda por trás para pegar o caso que a matriz deixasse
 * passar. Sem o grupo alternativo, um alvo só-CIN seria bloqueado tendo documento válido (aqui o
 * risco não é cobrar à toa, e sim recusar venda boa).
 */
it('trava certidao_tjal_civel sem RG nem CIN, e libera com qualquer um dos dois', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjal_civel']);

    $alvoBase = ['tipo' => 'participante', 'id' => 1, 'tipo_pessoa' => 'PF', 'documento' => '85567990510',
        'nome' => 'DIEGO DE MAGALHAES SIMAS', 'genero' => 'MASCULINO',
        'nacionalidade' => 'Brasileira', 'estado_civil' => 'Solteiro'];

    $semDocumento = app(AplicabilidadeMatriz::class)->montar(['certidao_tjal_civel'], [$alvoBase]);
    expect($semDocumento->vazia())->toBeTrue();

    $comRg = app(AplicabilidadeMatriz::class)
        ->montar(['certidao_tjal_civel'], [$alvoBase + ['rg' => '123456789']]);
    expect($comRg->vazia())->toBeFalse();

    $comCin = app(AplicabilidadeMatriz::class)
        ->montar(['certidao_tjal_civel'], [$alvoBase + ['cin_expedicao' => '2020-01-01']]);
    expect($comCin->vazia())->toBeFalse();
});
