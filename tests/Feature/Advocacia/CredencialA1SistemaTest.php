<?php

use App\Services\Consultas\Fontes\CndEstadualFonte;
use Illuminate\Support\Facades\Storage;

/**
 * Certificado A1 de SISTEMA como par alternativo ao login GOV.BR.
 *
 * 🔴 A InfoSimples aceita **um dos dois pares** — `login_cpf`+`login_senha` OU
 * `pkcs12_cert`+`pkcs12_pass` — e a escolha não é estética: o GOV.BR exige autorização MANUAL uma
 * vez por portal, e até o titular autorizar a origem devolve `620` **faturado** (SEFAZ-MG em
 * 2026-08-28, R$ 0,28; o MTE antes disso). Cada portal novo repete a dança.
 *
 * O que estes casos prendem:
 *
 *  1. A troca vive num ponto SÓ (`credencialOrigem()`), como o docblock da trait desenhou em 2026-07.
 *     Nenhuma das 13 fontes que usam a trait foi tocada — e é isso que este teste garante, exercendo
 *     por uma delas.
 *  2. **O GOV.BR não é descartado, é fallback.** Dois pares aceitos: se o certificado vencer ou for
 *     recusado, o outro cobre.
 *  3. **A1 nasce DESLIGADO.** O encoding (base64 do `.pfx`) roda no clearance desde 2026-07-13 sem
 *     confirmação do fornecedor e com zero certificados — ligar 13 fontes sobre isso antes do smoke
 *     real é construir sobre areia.
 *  4. O certificado autentica QUEM PERGUNTA. O alvo continua em `cnpj`/`cpf`.
 */
beforeEach(function () {
    config()->set('consultas.cnd_estadual.ufs_cobertas', ['MG']);
    config()->set('consultas.cnd_estadual.ufs_govbr', ['MG']);
    config()->set('consultas.govbr.login_cpf', '111.444.777-35');
    config()->set('consultas.govbr.login_senha', 'senha-govbr');
    config()->set('consultas.certificado_a1.ativo', false);
    config()->set('consultas.certificado_a1.caminho', null);
    config()->set('consultas.certificado_a1.senha', null);
});

$alvoMg = ['documento' => '07464960000151', 'cnpj' => '07464960000151', 'uf' => 'MG'];

/** Grava um "pfx" de mentira no disk local e liga a config. O teste é do CAMINHO, não do OpenSSL. */
function a1Falso(string $conteudo = 'conteudo-binario-do-pfx'): void
{
    Storage::fake('local');
    Storage::disk('local')->put('certificados/sistema/oficialdata.pfx', $conteudo);
    config()->set('consultas.certificado_a1.ativo', true);
    config()->set('consultas.certificado_a1.caminho', 'certificados/sistema/oficialdata.pfx');
    config()->set('consultas.certificado_a1.senha', 'senha-do-pfx');
}

it('desligado, segue no GOV.BR — nada muda para as 13 fontes', function () use ($alvoMg) {
    $p = (new CndEstadualFonte)->params($alvoMg);

    expect($p['login_cpf'])->toBe('11144477735')
        ->and($p['login_senha'])->toBe('senha-govbr')
        ->and($p)->not->toHaveKey('pkcs12_cert');
});

it('ligado, o certificado vem primeiro e o GOV.BR sai do corpo', function () use ($alvoMg) {
    a1Falso();

    $p = (new CndEstadualFonte)->params($alvoMg);

    expect($p['pkcs12_cert'])->toBe(base64_encode('conteudo-binario-do-pfx'))
        ->and($p['pkcs12_pass'])->toBe('senha-do-pfx')
        // Os dois pares JUNTOS não fazem sentido — a origem pede um OU outro.
        ->and($p)->not->toHaveKey('login_cpf')
        // E o alvo continua sendo o alvo: o certificado autentica quem pergunta.
        ->and($p['cnpj'] ?? null)->toBe('07464960000151')
        ->and($p['uf'])->toBe('MG');
});

it('ligado mas com arquivo ausente, cai no GOV.BR em vez de ficar sem credencial', function () use ($alvoMg) {
    Storage::fake('local');
    config()->set('consultas.certificado_a1.ativo', true);
    config()->set('consultas.certificado_a1.caminho', 'certificados/sistema/nao-existe.pfx');
    config()->set('consultas.certificado_a1.senha', 'x');

    $p = (new CndEstadualFonte)->params($alvoMg);

    expect($p['login_cpf'])->toBe('11144477735')
        ->and($p)->not->toHaveKey('pkcs12_cert');
});

it('ligado sem senha nao manda certificado pela metade', function () use ($alvoMg) {
    a1Falso();
    config()->set('consultas.certificado_a1.senha', '');

    expect((new CndEstadualFonte)->params($alvoMg))->not->toHaveKey('pkcs12_cert');
});

it('so com A1, sem GOV.BR nenhum, a fonte segue aplicavel', function () use ($alvoMg) {
    a1Falso();
    config()->set('consultas.govbr.login_cpf', '');
    config()->set('consultas.govbr.login_senha', '');

    // O gate é "há material de autenticação", não "há login GOV.BR".
    expect((new CndEstadualFonte)->aplicavelPara($alvoMg))->toBeTrue();
});

it('sem A1 e sem GOV.BR a fonte fica indisponivel, sem queimar chamada', function () use ($alvoMg) {
    config()->set('consultas.govbr.login_cpf', '');
    config()->set('consultas.govbr.login_senha', '');

    $f = new CndEstadualFonte;

    expect($f->aplicavelPara($alvoMg))->toBeFalse()
        ->and($f->motivoIndisponivel($alvoMg))->toContain('login GOV.BR');
});
