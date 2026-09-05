<?php

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\FecharLoteService;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use App\Services\PrivCpfDataService;
use Illuminate\Support\Facades\DB;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * 🔴 Consulta paga que descobre identidade tem de ENSINAR o perfil durável do CPF.
 *
 * `investigativa_cpf` devolve nascimento, filiação e título eleitoral, e nada disso era colhido: o
 * usuário pagava a ficha, via a data na tela, e a fonte seguinte ainda pedia "informe a data de
 * nascimento" — o card da `Ficha da pessoa`, no canvas, insistia num campo cuja resposta já estava
 * no acervo dele.
 */
function loteAlvoPf(string $cpf = '52998224725'): array
{
    $user = User::factory()->create();
    $clienteId = DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'razao_social' => 'EMP', 'documento' => '00000000000100',
        'is_empresa_propria' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $participanteId = DB::table('participantes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $clienteId, 'documento' => $cpf, 'razao_social' => 'FULANO',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $loteId = DB::table('consulta_lotes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $clienteId, 'status' => 'processando',
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-test',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$loteId, $participanteId, $user->id, $cpf];
}

it('colhe nascimento, filiação e título da ficha investigativa paga', function () {
    [$loteId, $participanteId, , $cpf] = loteAlvoPf();

    app(PersistenciaCnpj::class)->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        'investigativa_cpf',
        ['investigativa_cpf' => [
            'status' => 'Positiva',
            // A origem escreve a data em `d/m/Y` — é o parse que já derrubou um "Risco crítico"
            // falso quando lido como `m/d/Y`.
            'nascimento' => '02/11/1978',
            'mae' => 'Maria da Silva',
            'pai' => 'José da Silva',
            'titulo_eleitoral' => '1234.5678.9012',
        ]],
        'sucesso',
        5,
    ));

    app(FecharLoteService::class)->fechar($loteId, resumo: []);

    $perfil = app(PrivCpfDataService::class)->identidadeConhecida($cpf);
    expect($perfil['birthdate'])->toBe('1978-11-02');
    expect($perfil['nome_mae'])->toBe('Maria da Silva');
    expect($perfil['nome_pai'])->toBe('José da Silva');
    expect($perfil['titulo_eleitoral'])->toBe('123456789012');
});

it('não sobrescreve o que o usuário já corrigiu na mão', function () {
    // A origem investigativa não tem fé pública. `lembrarIdentidade()` é "novo vence" porque nasceu
    // servindo input do usuário; deixar a fonte derrubar um `nome_mae` corrigido devolveria o `608`
    // FATURADO que a correção existia para evitar.
    [$loteId, $participanteId, , $cpf] = loteAlvoPf();

    app(PrivCpfDataService::class)->lembrarIdentidade($cpf, [
        'birthdate' => '1978-11-02', 'nome_mae' => 'Maria da Silva Correta',
    ]);

    app(PersistenciaCnpj::class)->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        'investigativa_cpf',
        ['investigativa_cpf' => [
            'status' => 'Positiva',
            'nascimento' => '01/01/1950',
            'mae' => 'Maria Errada',
            'pai' => 'José da Silva',
        ]],
        'sucesso',
        5,
    ));

    app(FecharLoteService::class)->fechar($loteId, resumo: []);

    $perfil = app(PrivCpfDataService::class)->identidadeConhecida($cpf);
    expect($perfil['birthdate'])->toBe('1978-11-02');
    expect($perfil['nome_mae'])->toBe('Maria da Silva Correta');
    // O buraco, esse, é preenchido: o pai não estava guardado.
    expect($perfil['nome_pai'])->toBe('José da Silva');
});

it('não guarda a data de nascimento do PARENTE no perfil do titular', function () {
    // `ObitoParentescosFonte` devolve `data_nascimento` na raiz (o titular) E dentro de cada linha
    // de `registros` (parentes, que são terceiros). Confundir os dois gravaria a data da mãe no
    // perfil do filho.
    [$loteId, $participanteId, , $cpf] = loteAlvoPf();

    app(PersistenciaCnpj::class)->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        'obito_parentescos',
        ['obito_parentescos' => [
            'status' => 'Positiva',
            'data_nascimento' => '02/11/1978',
            'registros' => [
                ['papel' => 'Mãe', 'nome' => 'Maria', 'data_nascimento' => '10/03/1945'],
            ],
        ]],
        'sucesso',
        2,
    ));

    app(FecharLoteService::class)->fechar($loteId, resumo: []);

    expect(app(PrivCpfDataService::class)->identidadeConhecida($cpf)['birthdate'])->toBe('1978-11-02');
});

it('alvo PJ não ganha perfil PF', function () {
    [$loteId, $participanteId] = montarLoteParticipante(); // documento de 14 dígitos

    app(PersistenciaCnpj::class)->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        'investigativa_cpf',
        ['investigativa_cpf' => ['status' => 'Positiva', 'nascimento' => '02/11/1978']],
        'sucesso',
        5,
    ));

    app(FecharLoteService::class)->fechar($loteId, resumo: []);

    expect(DB::table('priv_cpf_cadastro')->count())->toBe(0);
});

it('data podre da origem não entra no perfil', function () {
    // Dado fora da janela civil guardado aqui viraria `608` FATURADO na próxima fonte que o
    // reusasse — é o mesmo motivo pelo qual o prefill filtra o que já está gravado.
    [$loteId, $participanteId, , $cpf] = loteAlvoPf();

    app(PersistenciaCnpj::class)->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        'investigativa_cpf',
        ['investigativa_cpf' => ['status' => 'Positiva', 'nascimento' => '31/02/1978']],
        'sucesso',
        5,
    ));

    app(FecharLoteService::class)->fechar($loteId, resumo: []);

    expect(app(PrivCpfDataService::class)->identidadeConhecida($cpf))->not->toHaveKey('birthdate');
});

it('lote fecha normalmente mesmo se a colheita falhar', function () {
    // A colheita é derivada, como o score e os bens: não pode desfazer estorno nem derrubar o
    // fechamento. Um bloco com forma inesperada (escalar onde se espera mapa) prova o try/catch.
    [$loteId, $participanteId] = loteAlvoPf();

    app(PersistenciaCnpj::class)->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        'investigativa_cpf',
        ['investigativa_cpf' => 'texto solto'],
        'sucesso',
        5,
    ));

    app(FecharLoteService::class)->fechar($loteId, resumo: []);

    expect(ConsultaLote::find($loteId)->status)->toBe('concluido');
});
