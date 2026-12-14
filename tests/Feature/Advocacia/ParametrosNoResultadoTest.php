<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\ResultadoDetalhePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * O card mostra O QUE FOI PEDIDO, ao lado do que voltou.
 *
 * Responde três perguntas que antes só o banco respondia: o pedido saiu com o dado certo? de qual
 * imóvel/pessoa é esta falha? o que redigito para pedir de novo? No `605` do lote #354 nenhuma
 * delas tinha resposta na tela.
 *
 * 🔴 A fonte dos valores é `advocacia.requisitos_alvo`/`requisitos_pf` + `_alvo_contexto` — nunca
 * `Fonte::params()`, que carrega credencial do portal (ONR, GOV.BR) e vazaria a senha da conta da
 * empresa num card que também é export e PDF.
 */
uses(RefreshDatabase::class);

function resultadoComContexto(array $contexto, array $dadosExtra = []): ConsultaResultado
{
    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 28.0, 'fontes_selecionadas' => ['registradores_matricula'],
    ]);
    $cliente = Cliente::create([
        'user_id' => $user->id, 'documento' => '11444777000161', 'razao_social' => 'ALVO LTDA', 'ativo' => true,
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => 'erro',
        'resultado_dados' => array_merge(['_alvo_contexto' => $contexto], $dadosExtra),
        'consultado_em' => now(),
    ]);
}

function blocoDe(ConsultaResultado $r, string $chave): array
{
    $p = app(ResultadoDetalhePresenter::class);

    return collect($p->blocos($r, $p->esperadasDoPlano([$chave])))->firstWhere('chave', $chave) ?? [];
}

it('mostra os parâmetros do imóvel no card de FALHA — onde mais importam', function () {
    $r = resultadoComContexto([
        'documento' => '01540022838',
        'imovel_matricula' => '10142',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'Dourados',
        'imovel_uf' => 'MS',
    ], ['_fontes_erro' => ['registradores_matricula' => [
        'origem' => 'integracao', 'status' => 'retry', 'codigo' => 605, 'tentativas' => 0,
    ]]]);

    expect(blocoDe($r, 'registradores_matricula')['parametros'])->toBe([
        ['label' => 'Nº da matrícula (ou CNM)', 'valor' => '10142'],
        // Inteiro do contrato vira endereço legível: "1" sozinho não é lugar nenhum.
        ['label' => 'Cartório (nº do RI)', 'valor' => '1º RI'],
        ['label' => 'Município do cartório', 'valor' => 'Dourados'],
        ['label' => 'UF do cartório', 'valor' => 'MS'],
    ]);
});

it('cada fonte mostra os SEUS parâmetros, não o contexto inteiro', function () {
    $contexto = [
        'documento' => '01540022838', 'nome' => 'Lucia', 'birthdate' => '1980-04-09', 'uf' => 'MS',
        'imovel_matricula' => '10142', 'imovel_cartorio' => '1',
        'imovel_municipio' => 'Dourados', 'imovel_uf' => 'MS',
    ];
    $p = app(ResultadoDetalhePresenter::class);
    $metodo = new ReflectionMethod($p, 'comParametros');
    $metodo->setAccessible(true);

    $rotulos = fn (string $chave) => array_column(
        $metodo->invoke($p, ['chave' => $chave], $chave, ['_alvo_contexto' => $contexto])['parametros'] ?? [],
        'label',
    );

    // A matrícula não é "consultada com" o nome nem o nascimento: o alvo dela é o IMÓVEL.
    expect($rotulos('registradores_matricula'))->not->toContain('Nome completo')
        ->and($rotulos('cadastro_pf'))->toBe(['Nascimento'])
        ->and($rotulos('antecedentes_pf'))->toContain('Nome completo', 'Nascimento');
});

it('inclui os campos de ESCOPO — "onde consultar" é escolha do usuário', function () {
    $p = app(ResultadoDetalhePresenter::class);
    $metodo = new ReflectionMethod($p, 'comParametros');
    $metodo->setAccessible(true);

    $contexto = ['_alvo_contexto' => ['uf' => 'RJ', 'municipio' => 'Niterói']];
    $par = fn (string $chave) => array_map(
        fn ($x) => $x['label'].'='.$x['valor'],
        $metodo->invoke($p, ['chave' => $chave], $chave, $contexto)['parametros'] ?? [],
    );

    // 🔴 `uf`/`municipio` não são requisito de fonte nenhuma (`EscopoConsulta`), mas são campos do
    // formulário e MUDAM o resultado: é como se pede a CND Estadual de um estado onde o alvo não
    // tem sede. Ficariam de fora de uma leitura que só olhasse `requisitos_*`.
    expect($par('cnd_estadual'))->toBe(['UF da consulta=RJ'])
        ->and($par('cnd_municipal'))->toBe(['UF da consulta=RJ', 'Município da consulta=Niterói']);
});

it('o rótulo de "uf" respeita a origem do campo naquela fonte', function () {
    // `uf` tem dois sentidos: escopo (onde consultar) e identidade PF (domicílio, requisito do
    // MPT). Chamar de "UF da consulta" um campo que a fonte pediu como domicílio diria que o
    // usuário escolheu consultar ali — e o contrário esconderia a escolha que ele fez.
    expect(\App\Support\EscopoConsulta::rotulo('uf'))->toBe('UF da consulta')
        ->and(\App\Support\EscopoConsulta::rotulo('municipio'))->toBe('Município da consulta')
        ->and(\App\Support\EscopoConsulta::rotulo('imovel_matricula'))->toBeNull();
});

it('data sai no formato em que foi digitada', function () {
    $p = app(ResultadoDetalhePresenter::class);
    $metodo = new ReflectionMethod($p, 'comParametros');
    $metodo->setAccessible(true);

    $bloco = $metodo->invoke($p, ['chave' => 'cadastro_pf'], 'cadastro_pf', [
        '_alvo_contexto' => ['birthdate' => '1980-04-09'],
    ]);

    expect($bloco['parametros'][0]['valor'])->toBe('09/04/1980');
});

it('NUNCA expõe credencial — a fonte dos valores é o contexto, não os params do provedor', function () {
    // Defesa de contrato: mesmo que uma credencial acabe no contexto por engano, ela não é campo de
    // requisito e por isso não tem como ser renderizada.
    $r = resultadoComContexto([
        'imovel_matricula' => '10142', 'imovel_cartorio' => '1',
        'imovel_municipio' => 'Dourados', 'imovel_uf' => 'MS',
        'senha' => 'segredo-do-portal', 'email' => 'conta@exemplo.com', 'token' => 'abc123',
    ], ['_fontes_erro' => ['registradores_matricula' => [
        'origem' => 'integracao', 'status' => 'retry', 'codigo' => 605, 'tentativas' => 0,
    ]]]);

    $json = json_encode(blocoDe($r, 'registradores_matricula'));

    expect($json)->not->toContain('segredo-do-portal')
        ->not->toContain('conta@exemplo.com')
        ->not->toContain('abc123');
});

it('lote antigo não inventa parâmetro — e EXPLICA a ausência', function () {
    $r = resultadoComContexto(['documento' => '01540022838', 'tipo_pessoa' => 'PF'],
        ['_fontes_erro' => ['registradores_matricula' => [
            'origem' => 'integracao', 'status' => 'retry', 'codigo' => 605, 'tentativas' => 0,
        ]]]);

    $bloco = blocoDe($r, 'registradores_matricula');

    // 🔴 Omitir em silêncio deixa quem olha sem saber se é defeito da tela ou dado que nunca
    // existiu — dúvida que vai direto para o suporte. Foi a queixa no lote #354.
    expect($bloco)->not->toHaveKey('parametros')
        ->and($bloco['parametros_ausentes'])->toContain('não ficou guardado nesta consulta');
});

it('fonte que não endereça por parâmetro não ganha bloco nem nota', function () {
    // A maioria consulta só pelo CPF/CNPJ do alvo: não há requisito declarado, então não há o que
    // mostrar nem o que explicar. A nota de ausência não pode virar ruído em todo card do produto.
    $r = resultadoComContexto(['documento' => '11444777000161'], [
        'cndt' => ['status' => 'Negativa'],
    ]);

    $bloco = blocoDe($r, 'cndt');

    expect($bloco)->not->toHaveKey('parametros')
        ->and($bloco)->not->toHaveKey('parametros_ausentes');
});

it('requisito só de PF não acusa ausência no alvo PJ', function () {
    // A CND Federal pede a data de nascimento só para CPF. No CNPJ ela sai só pelo documento, e a
    // nota "não ficou guardado nesta consulta" aparecia num lote do mesmo dia (lote 947, 2026-10-14).
    $r = resultadoComContexto(['documento' => '11444777000161', 'tipo_pessoa' => 'PJ'], [
        'cnd_federal' => ['status' => 'INDETERMINADO'],
    ]);

    $bloco = blocoDe($r, 'cnd_federal');

    expect($bloco)->not->toBe([])
        ->and($bloco)->not->toHaveKey('parametros')
        ->and($bloco)->not->toHaveKey('parametros_ausentes');
});

it('a tela renderiza o bloco "Dados usados na consulta" (era "Consultado com")', function () {
    $r = resultadoComContexto([
        'documento' => '01540022838',
        'imovel_matricula' => '10142', 'imovel_cartorio' => '1',
        'imovel_municipio' => 'Dourados', 'imovel_uf' => 'MS',
    ], ['_fontes_erro' => ['registradores_matricula' => [
        'origem' => 'integracao', 'status' => 'retry', 'codigo' => 605, 'tentativas' => 0,
    ]]]);

    $html = $this->actingAs($r->lote->user)
        ->get(route('app.consulta.lote.show', ['id' => $r->consulta_lote_id]))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('Dados usados na consulta')
        ->toContain('Nº da matrícula (ou CNM)')
        ->toContain('10142')
        ->toContain('1º RI');
});
