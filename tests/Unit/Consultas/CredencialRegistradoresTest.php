<?php

use App\Services\Consultas\Fontes\Concerns\CredencialRegistradores;
use Illuminate\Support\Facades\Storage;

/**
 * A credencial do RI Digital — e o defeito que este arquivo existe para impedir.
 *
 * 🔴 Desde 2026-09-12 são DUAS contas: a de e-mail+senha é pessoal, de terceiro (é quem tem saldo);
 * a de certificado é a PJ da OficialData. Elas têm caixas diferentes. Um certificado configurado e
 * ilegível que "cai" para o e-mail+senha protocola na conta errada e debita o emolumento do caixa
 * errado — sem erro na tela, sem estorno depois do ato, e ninguém percebe até a fatura.
 *
 * O docblock do trait já dizia isso; o código fazia o contrário. Estes testes congelam o certo.
 */
function credencial(): object
{
    return new class
    {
        use CredencialRegistradores;

        public function ler(): array
        {
            return $this->credencialRegistradores();
        }

        public function tem(): bool
        {
            return $this->temCredencialRegistradores();
        }
    };
}

beforeEach(function () {
    config()->set('consultas.registradores.login', 'pessoal@exemplo.com');
    config()->set('consultas.registradores.senha', 'senha-de-14-ch');
    config()->set('consultas.registradores.certificado_caminho', '');
    config()->set('consultas.registradores.certificado_senha', '');
    config()->set('consultas.registradores.tipo_login', '');
});

it('sem certificado, usa a conta de e-mail e senha', function () {
    expect(credencial()->ler())->toBe(['email' => 'pessoal@exemplo.com', 'senha' => 'senha-de-14-ch']);
});

it('com certificado, manda o pkcs12 e NÃO manda e-mail nem senha', function () {
    $pfx = tempnam(sys_get_temp_dir(), 'pfx');
    file_put_contents($pfx, 'conteudo-binario-do-certificado');

    config()->set('consultas.registradores.certificado_caminho', $pfx);
    config()->set('consultas.registradores.certificado_senha', 'segredo-do-pfx');

    $cred = credencial()->ler();

    // A API aceita um par OU outro: mandar os dois é deixar a origem escolher a conta por nós.
    expect($cred)->toBe([
        'pkcs12_cert' => base64_encode('conteudo-binario-do-certificado'),
        'pkcs12_pass' => 'segredo-do-pfx',
    ]);

    unlink($pfx);
});

it('aceita caminho relativo ao disco local — a mesma grafia de consultas.certificado_a1', function () {
    Storage::fake('local');
    Storage::disk('local')->put('certificados/sistema/e-cnpj.pfx', 'binario');

    config()->set('consultas.registradores.certificado_caminho', 'certificados/sistema/e-cnpj.pfx');
    config()->set('consultas.registradores.certificado_senha', 'segredo-do-pfx');

    expect(credencial()->ler())->toBe([
        'pkcs12_cert' => base64_encode('binario'),
        'pkcs12_pass' => 'segredo-do-pfx',
    ]);
});

it('🔴 certificado ilegível NÃO cai para a conta de e-mail e senha — fecha a fonte', function () {
    config()->set('consultas.registradores.certificado_caminho', '/caminho/que/nao/existe/e-cnpj.pfx');
    config()->set('consultas.registradores.certificado_senha', 'segredo-do-pfx');

    // As duas credenciais estão configuradas e são de contas diferentes. Escolher a outra sozinho
    // é o acidente: sem credencial a fonte fica INDISPONÍVEL, que não cobra ninguém.
    expect(credencial()->ler())->toBe([])
        ->and(credencial()->tem())->toBeFalse();
});

it('sem credencial nenhuma, a fonte fica indisponível', function () {
    config()->set('consultas.registradores.login', '');
    config()->set('consultas.registradores.senha', '');

    expect(credencial()->ler())->toBe([])
        ->and(credencial()->tem())->toBeFalse();
});

it('tipo_login viaja junto quando declarado — é ele que diz "área restrita"', function () {
    config()->set('consultas.registradores.tipo_login', 'corporativo');

    expect(credencial()->ler())->toBe([
        'email' => 'pessoal@exemplo.com',
        'senha' => 'senha-de-14-ch',
        'tipo_login' => 'corporativo',
    ]);
});
