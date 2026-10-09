<?php

use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;

/**
 * Credencial da nossa conta no RI Digital — dois modos, e o certificado vence.
 *
 * 🔴 O que estes testes guardam é dinheiro: com a conta PJ entrando por certificado (2026-08-31),
 * qualquer caminho que continue mandando e-mail e senha protocola pelo lugar errado, e ato
 * registral não estorna.
 */
function credencialDa(): array
{
    // O trait é protegido; o teste chama pela fonte que o usa, que é como a produção chama.
    $fonte = app(RegistradoresMatriculaFonte::class);

    return (fn () => $this->credencialRegistradores())->call($fonte);
}

beforeEach(function () {
    config()->set('consultas.registradores.login', 'conta@exemplo.com.br');
    config()->set('consultas.registradores.senha', 'senha-de-teste');
    config()->set('consultas.registradores.tipo_login', '');
    config()->set('consultas.registradores.certificado_caminho', '');
    config()->set('consultas.registradores.certificado_senha', '');
});

it('sem certificado, entra por e-mail e senha', function () {
    $cred = credencialDa();

    expect($cred['email'])->toBe('conta@exemplo.com.br');
    expect($cred['senha'])->toBe('senha-de-teste');
    expect($cred)->not->toHaveKey('pkcs12_cert');
});

it('com certificado, manda o pfx em base64 e NÃO manda e-mail nem senha', function () {
    $pfx = tempnam(sys_get_temp_dir(), 'cert').'.pfx';
    file_put_contents($pfx, 'conteudo-binario-do-pfx');

    config()->set('consultas.registradores.certificado_caminho', $pfx);
    config()->set('consultas.registradores.certificado_senha', 'senha-do-cert');

    $cred = credencialDa();

    expect($cred['pkcs12_cert'])->toBe(base64_encode('conteudo-binario-do-pfx'));
    expect($cred['pkcs12_pass'])->toBe('senha-do-cert');

    // 🔴 Nunca os dois juntos: a API aceita um OU outro, e mandar o par completo além do
    // certificado é deixar a origem escolher a conta por nós.
    expect($cred)->not->toHaveKey('email');
    expect($cred)->not->toHaveKey('senha');

    @unlink($pfx);
});

it('certificado configurado mas ilegível não troca para outra credencial, com log de erro', function () {
    config()->set('consultas.registradores.certificado_caminho', '/caminho/que/nao/existe.pfx');
    config()->set('consultas.registradores.certificado_senha', 'x');

    Illuminate\Support\Facades\Log::shouldReceive('error')->once();

    // O certificado identifica a conta PJ. Não substituir por senha quando ele não está legível:
    // um ato irreversível pode sair de outra conta. O código já recusa; a expectativa era antiga.
    $cred = credencialDa();

    expect($cred)->toBe([]);
});

it('tipo_login entra nos dois modos quando configurado', function () {
    config()->set('consultas.registradores.tipo_login', 'corporativo');

    expect(credencialDa()['tipo_login'])->toBe('corporativo');

    $pfx = tempnam(sys_get_temp_dir(), 'cert').'.pfx';
    file_put_contents($pfx, 'x');
    config()->set('consultas.registradores.certificado_caminho', $pfx);
    config()->set('consultas.registradores.certificado_senha', 'y');

    expect(credencialDa()['tipo_login'])->toBe('corporativo');

    @unlink($pfx);
});

it('sem nada configurado, devolve vazio — e a fonte não fica pronta', function () {
    config()->set('consultas.registradores.login', '');
    config()->set('consultas.registradores.senha', '');

    expect(credencialDa())->toBe([]);

    // `pronta()` falso é o que impede a chamada sem login, que voltaria `608` FATURADO.
    expect(app(RegistradoresMatriculaFonte::class)->pronta())->toBeFalse();
});

it('a fila de represados usa a MESMA credencial das fontes', function () {
    $pfx = tempnam(sys_get_temp_dir(), 'cert').'.pfx';
    file_put_contents($pfx, 'pfx-da-conta-pj');
    config()->set('consultas.registradores.certificado_caminho', $pfx);
    config()->set('consultas.registradores.certificado_senha', 'z');

    $executor = app(App\Services\Consultas\Credito\RiDigitalExecutor::class);
    $doExecutor = (fn () => $this->credencial())->call($executor);

    // 🔴 Enquanto o executor tinha cópia própria, a fila de represados entraria por e-mail e senha
    // com as vendas entrando por certificado — dois pedidos do mesmo imóvel, contas diferentes.
    expect($doExecutor)->toBe(credencialDa());
    expect($doExecutor['pkcs12_cert'])->toBe(base64_encode('pfx-da-conta-pj'));

    @unlink($pfx);
});
