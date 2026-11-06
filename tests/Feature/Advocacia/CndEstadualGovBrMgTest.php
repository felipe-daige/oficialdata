<?php

use App\Services\Consultas\Fontes\CndEstadualFonte;

/**
 * 🔴 MG exige LOGIN GOV.BR na CND estadual — e o contrato do painel dizia o contrário.
 *
 * Medido em produção em 2026-08-28 (lote 432, alvo `07464960000151`, Piumhi/MG):
 *
 *   slug `sefaz/mg/certidao-debitos` · `606` · **billable** · R$ 0,28
 *   errors: ["Um dos pares de parâmetros deve ser informado para login no gov.br:
 *            'login_cpf'/'login_senha' OU 'pkcs12_cert'/'pkcs12_pass'."]
 *
 * A §4.11 do README do provedor registrava a credencial como **opcional** em MG. É falso, e cada
 * tentativa sem ela custa R$ 0,28 — a chamada sai, é faturada e volta sem certidão.
 *
 * O que estes casos prendem:
 *
 *  1. Em MG a credencial VAI nos params, e o alvo continua em `cnpj`/`cpf` — login autentica quem
 *     consulta, nunca quem é consultado.
 *  2. Nas outras 26 UFs **nada muda**: param que a origem não espera é risco novo em quem já
 *     funciona. A lista é MEDIDA (`consultas.cnd_estadual.ufs_govbr`), não deduzida.
 *  3. Sem credencial, MG fica INDISPONÍVEL — que custa R$ 0 — em vez de queimar o `606` faturado.
 */
beforeEach(function () {
    config()->set('consultas.cnd_estadual.ufs_cobertas', ['MG', 'RJ']);
    config()->set('consultas.cnd_estadual.ufs_govbr', ['MG']);
    config()->set('consultas.govbr.login_cpf', '111.444.777-35');
    config()->set('consultas.govbr.login_senha', 'senha-de-sistema');
});

$alvoMg = ['documento' => '07464960000151', 'cnpj' => '07464960000151', 'uf' => 'MG', 'municipio' => 'Piumhi'];
// Controle: UF SEM exigência medida de login. Era SP até 06/11/2026, quando o SIDEB passou a
// exigir GOV.BR e SP entrou em `ufs_govbr` — ver CndEstadualGovBrSpTest.
$alvoControle = ['documento' => '07464960000151', 'cnpj' => '07464960000151', 'uf' => 'RJ', 'municipio' => 'Rio de Janeiro'];

it('em MG a credencial GOV.BR vai nos params, sem mexer no alvo', function () use ($alvoMg) {
    $params = (new CndEstadualFonte)->params($alvoMg);

    expect($params['uf'])->toBe('MG')
        // Só os dígitos: a origem recusa CPF pontuado.
        ->and($params['login_cpf'])->toBe('11144477735')
        ->and($params['login_senha'])->toBe('senha-de-sistema')
        // O alvo continua sendo o alvo — o login é de quem consulta.
        ->and($params['cnpj'] ?? null)->toBe('07464960000151');
});

it('nas demais UFs nada muda — a lista e medida, nao deduzida', function () use ($alvoControle) {
    $params = (new CndEstadualFonte)->params($alvoControle);

    expect($params['uf'])->toBe('RJ')
        ->and($params)->not->toHaveKey('login_cpf')
        ->and($params)->not->toHaveKey('login_senha');
});

it('sem credencial MG fica indisponivel em vez de queimar o 606 faturado', function () use ($alvoMg) {
    config()->set('consultas.govbr.login_cpf', '');
    config()->set('consultas.govbr.login_senha', '');

    $fonte = new CndEstadualFonte;

    expect($fonte->aplicavelPara($alvoMg))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvoMg))->toContain('login GOV.BR');
});

it('sem credencial as demais UFs seguem consultaveis', function () use ($alvoControle) {
    config()->set('consultas.govbr.login_cpf', '');
    config()->set('consultas.govbr.login_senha', '');

    expect((new CndEstadualFonte)->aplicavelPara($alvoControle))->toBeTrue();
});

it('o slug de MG e o standalone por UF, nao a unificada', function () use ($alvoMg) {
    expect((new CndEstadualFonte)->slugPara($alvoMg))->toBe('sefaz/mg/certidao-debitos');
});

/**
 * 🔴 O `620` de MG é AUTORIZAÇÃO PENDENTE, não erro.
 *
 * Medido em 2026-08-28 (lote 433), logo depois de a credencial fechar o `606`:
 *
 *   620 · billable R$ 0,28 · "É necessário, ao menos uma vez, realizar um acesso manual no portal
 *   da SEFAZ / MG (https://cdt.fazenda.mg.gov.br) e autorizar o acesso ao sistema com este login
 *   GOV.BR."
 *
 * Mesma porta do SIGEF: o titular do login autoriza UMA vez e a consulta passa. Mostrar "erro"
 * esconde do usuário a única ação que resolve — e repetir antes de autorizar falha igual, cobrando.
 */
it('o 620 de MG vira estado acionavel com a URL do portal', function () {
    $raw = [
        'code' => 620,
        'uf' => 'MG',
        'errors' => ['É necessário, ao menos uma vez, realizar um acesso manual no portal da SEFAZ / MG '
            .'(https://cdt.fazenda.mg.gov.br) e autorizar o acesso ao sistema com este login GOV.BR.'],
    ];

    $bloco = (new CndEstadualFonte)->normalizar($raw, 'erro_participante')['cnd_estadual'];

    expect($bloco['status'])->toBe('AUTORIZACAO_PENDENTE')
        ->and($bloco['url_autorizacao'])->toBe('https://cdt.fazenda.mg.gov.br')
        // O texto da origem viaja junto: é ele que diz ONDE autorizar.
        ->and($bloco['detalhe_origem'])->toContain('cdt.fazenda.mg.gov.br');
});

it('a fonte declara o diagnostico para o card explicar o 620', function () {
    $fonte = new CndEstadualFonte;

    expect($fonte)->toBeInstanceOf(App\Services\Consultas\Contracts\FonteComDiagnostico::class);

    $d = $fonte->diagnosticoDe(620, ['errors' => ['... acesso manual no portal ... gov.br ... autorizar ...']]);

    expect($d['responsavel'])->toBe('usuario')
        ->and($d['rotulo'])->toContain('Autorização pendente');
});

it('620 que nao fala de autorizacao nao vira estado acionavel', function () {
    // O mesmo 620 cobre "o órgão recusou e não muda tão cedo". Mandar "vá autorizar" a quem tem
    // outro problema é o erro-espelho do que esta feature conserta.
    $saida = (new CndEstadualFonte)->normalizar(
        ['code' => 620, 'uf' => 'MG', 'errors' => ['Contribuinte não encontrado na base da SEFAZ.']],
        'erro_participante',
    );

    // A base devolve bloco NENHUM nesse caminho — que é o certo: sem bloco não há veredito falso,
    // e o `_fontes_erro` do job é quem conta que a fonte pedida não produziu resultado.
    expect($saida)->toBe([])
        ->and($saida['cnd_estadual']['status'] ?? null)->not->toBe('AUTORIZACAO_PENDENTE');
});

it('PE medida envia credencial e sem ela fica indisponivel sem alterar UF fora da lista', function () {
    config(['consultas.cnd_estadual.ufs_cobertas' => ['MG', 'PE', 'RJ'],
        'consultas.cnd_estadual.ufs_govbr' => ['MG', 'PE'],
        'consultas.certificado_a1.ativo' => false]);
    $fonte = new CndEstadualFonte;
    $alvo = ['cnpj' => '04648053000174', 'documento' => '04648053000174', 'uf' => 'PE'];
    expect($fonte->params($alvo))->toHaveKeys(['login_cpf', 'login_senha'])
        ->and($fonte->params($alvo)['cnpj'])->toBe('04648053000174')
        ->and($fonte->aplicavelPara($alvo))->toBeTrue();
    expect($fonte->params(array_replace($alvo, ['uf' => 'RJ'])))->not->toHaveKey('login_cpf');
    config(['consultas.govbr.login_cpf' => '', 'consultas.govbr.login_senha' => '']);
    expect($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo))->toContain('SEFAZ-PE')->toContain('não está configurada');
});
