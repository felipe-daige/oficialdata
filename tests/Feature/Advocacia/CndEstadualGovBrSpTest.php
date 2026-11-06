<?php

use App\Services\Consultas\Fontes\CndEstadualFonte;

/**
 * 🔴 SP exige LOGIN GOV.BR na CND estadual desde o SIDEB (14/10/2026).
 *
 * A SEFAZ-SP e a PGE-SP consolidaram a certidão única no SIDEB
 * (`www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/EmitirECND`) e o portal passou a exigir
 * conta GOV.BR prata ou superior. A revenda NÃO resolve esse login: a página pública do serviço
 * `sefaz/sp/certidao-debitos` publica como parâmetros exatamente
 * `login_cpf`/`login_senha` **ou** `pkcs12_cert`/`pkcs12_pass` — isto é, a credencial é do
 * SOLICITANTE, igual a MG (lote 432) e PE (lote 1014).
 *
 * Sem SP em `consultas.cnd_estadual.ufs_govbr` a chamada sai sem credencial, a origem recusa no
 * login e o provedor FATURA o `606` sem certidão — o mesmo prejuízo que a lista medida nasceu
 * para evitar.
 *
 * O que estes casos prendem:
 *
 *  1. Em SP a credencial vai nos params e o alvo continua em `cnpj`/`cpf`.
 *  2. Sem credencial SP fica INDISPONÍVEL (R$ 0) em vez de queimar o `606` faturado.
 *  3. A lista EMBARCADA no repo inclui SP — o default é o que vale onde a env não está setada.
 *  4. O slug segue o standalone por UF, nunca a unificada.
 */
beforeEach(function () {
    config()->set('consultas.cnd_estadual.ufs_cobertas', ['MG', 'PE', 'RJ', 'SP']);
    config()->set('consultas.cnd_estadual.ufs_govbr', ['MG', 'PE', 'SP']);
    config()->set('consultas.govbr.login_cpf', '111.444.777-35');
    config()->set('consultas.govbr.login_senha', 'senha-de-sistema');
    config()->set('consultas.certificado_a1.ativo', false);
    // A janela 06h–21h da SEFAZ-SP é real, mas aqui o alvo do teste é a credencial: sem desligar,
    // a suíte passaria ou falharia conforme a hora em que roda.
    config()->set('consultas.janelas_portal_ativas', false);
});

$alvoSp = ['documento' => '63112970000107', 'cnpj' => '63112970000107', 'uf' => 'SP'];

it('em SP a credencial GOV.BR vai nos params, sem mexer no alvo', function () use ($alvoSp) {
    $params = (new CndEstadualFonte)->params($alvoSp);

    expect($params['uf'])->toBe('SP')
        // Só os dígitos: a origem recusa CPF pontuado.
        ->and($params['login_cpf'])->toBe('11144477735')
        ->and($params['login_senha'])->toBe('senha-de-sistema')
        // O alvo continua sendo o alvo — o login autentica quem consulta.
        ->and($params['cnpj'])->toBe('63112970000107');
});

it('sem credencial SP fica indisponivel em vez de queimar o 606 faturado', function () use ($alvoSp) {
    config()->set('consultas.govbr.login_cpf', '');
    config()->set('consultas.govbr.login_senha', '');

    $fonte = new CndEstadualFonte;

    expect($fonte->aplicavelPara($alvoSp))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvoSp))->toContain('SEFAZ-SP')->toContain('login GOV.BR');
});

it('UF sem exigencia medida segue sem credencial nos params', function () {
    // O contrário do bug: mandar param que a origem não espera é risco novo em quem já funciona.
    $params = (new CndEstadualFonte)->params(['cnpj' => '63112970000107', 'documento' => '63112970000107', 'uf' => 'RJ']);

    expect($params['uf'])->toBe('RJ')
        ->and($params)->not->toHaveKey('login_cpf')
        ->and($params)->not->toHaveKey('login_senha');
});

it('o slug de SP e o standalone por UF, nao a unificada', function () use ($alvoSp) {
    expect((new CndEstadualFonte)->slugPara($alvoSp))->toBe('sefaz/sp/certidao-debitos');
});

it('a lista embarcada no repo inclui SP', function () {
    // Sem passar pela config de teste: é o default do `config/consultas.php` que vale em qualquer
    // ambiente onde a env não esteja setada, e foi o default velho que deixou SP sem credencial.
    $padrao = require base_path('config/consultas.php');

    expect($padrao['cnd_estadual']['ufs_govbr'])->toContain('MG')->toContain('PE')->toContain('SP');
});
