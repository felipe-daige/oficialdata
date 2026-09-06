<?php

use App\Models\ConsultaResultado;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use Illuminate\Support\Facades\DB;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

it('faz upsert e merge no escopo participante', function () {
    [$loteId, $participanteId] = montarLoteParticipante();

    $p = new PersistenciaCnpj;
    $p->gravar($loteId, 'participante', $participanteId, new ResultadoFonte('cadastro', ['razao_social' => 'X', 'consultas_realizadas' => ['situacao_cadastral']], 'sucesso'));
    $p->gravar($loteId, 'participante', $participanteId, new ResultadoFonte('cnd_federal', ['cnd_federal' => ['status' => 'REGULAR'], 'consultas_realizadas' => ['cnd_federal']], 'sucesso'));

    $r = ConsultaResultado::where('consulta_lote_id', $loteId)->where('participante_id', $participanteId)->firstOrFail();
    expect($r->resultado_dados['razao_social'])->toBe('X');
    expect($r->resultado_dados['cnd_federal']['status'])->toBe('REGULAR');
    expect($r->resultado_dados['consultas_realizadas'])->toContain('situacao_cadastral')->toContain('cnd_federal');
    expect($r->status)->toBe('sucesso');
    expect(ConsultaResultado::count())->toBe(1);
});

it('não deixa desfecho bom (612 nada consta) sobrescrever error_message da fonte que falhou', function () {
    // Lote 264: antecedentes_pf falhou (608) e gravou error_message; depois mandado_prisao voltou
    // 612 "nada consta" (status não-sucesso, mas COM bloco). Antes, a mensagem do 612 apagava a do
    // 608 e a linha exibia o texto da fonte que dera certo.
    [$loteId, $participanteId] = montarLoteParticipante();
    $p = new PersistenciaCnpj;

    // 608: sem bloco, só mensagem → descreve a falha da linha.
    $p->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        'antecedentes_pf', [], 'erro_participante', 0, 'Dados não conferem com o CPF informado.',
    ));
    // 612 nada consta: status não-sucesso MAS com bloco persistível + mensagem própria.
    $p->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        'mandado_prisao',
        ['mandado_prisao' => ['status' => 'Negativa', 'nada_consta' => true], 'consultas_realizadas' => ['mandado_prisao']],
        'nao_encontrado', 0, 'Nenhum mandado vigente encontrado.',
    ));

    $r = ConsultaResultado::where('consulta_lote_id', $loteId)->where('participante_id', $participanteId)->firstOrFail();
    expect($r->resultado_dados['mandado_prisao']['status'])->toBe('Negativa')
        ->and($r->error_message)->toBe('Dados não conferem com o CPF informado.');
});

it('persiste nenhum resultado como resposta entregue, não como erro', function () {
    [$loteId, $participanteId] = montarLoteParticipante();

    (new PersistenciaCnpj)->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        'busca_cpf_por_nome',
        [
            'busca_cpf_por_nome' => [
                'status' => 'Negativa',
                'status_consulta' => 'NAO_ENCONTRADO',
                'nada_consta' => true,
                'mensagem' => 'Nenhum CPF foi localizado para este nome.',
            ],
            'consultas_realizadas' => ['busca_cpf_por_nome'],
        ],
        'nao_encontrado',
        1.00,
    ));

    $resultado = ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail();

    expect($resultado->status)->toBe(ConsultaResultado::STATUS_SUCESSO)
        ->and($resultado->temRespostaSemResultado())->toBeTrue()
        ->and($resultado->getMensagemExibivel())->toBe('Nenhum CPF foi localizado para este nome.');
});

it('mantém como erro um bloco de falha que não entregou resposta', function () {
    [$loteId, $participanteId] = montarLoteParticipante();

    (new PersistenciaCnpj)->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        'busca_cpf_por_nome',
        [
            'busca_cpf_por_nome' => [
                'status' => 'NAO_CONSULTADA',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => 'A consulta não pôde ser concluída.',
            ],
            'consultas_realizadas' => ['busca_cpf_por_nome'],
        ],
        'retry',
        1.00,
    ));

    $resultado = ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail();

    expect($resultado->status)->toBe(ConsultaResultado::STATUS_ERRO)
        ->and($resultado->temRespostaSemResultado())->toBeFalse()
        ->and($resultado->getMensagemExibivel())->toBe('A consulta não pôde ser concluída.');
});

it('grava no escopo cliente (cliente_id setado, participante_id nulo)', function () {
    [$loteId, , $userId] = montarLoteParticipante();
    $clienteId = DB::table('clientes')->where('user_id', $userId)->value('id');

    (new PersistenciaCnpj)->gravar($loteId, 'cliente', $clienteId, new ResultadoFonte('cadastro', ['razao_social' => 'EMP'], 'sucesso'));

    $r = ConsultaResultado::where('consulta_lote_id', $loteId)->where('cliente_id', $clienteId)->firstOrFail();
    expect($r->participante_id)->toBeNull();
    expect($r->cliente_id)->toBe($clienteId);
    expect($r->resultado_dados['razao_social'])->toBe('EMP');
});

/**
 * 🔴 Lote #568 (2026-09-04): a CNDT falhou, virou pendência e foi entregue no dia seguinte pelo
 * reprocessamento. A certidão apareceu na tela — e ao lado dela sobreviveu o texto "a landing não
 * trouxe o botão Emitir Certidão", porque nada limpava `error_message` na entrega.
 * `publicErrorUi()` desenha o erro só de o campo não ser nulo, então o cliente lia a falha junto
 * com o resultado dela.
 */
it('limpa o error_message quando a última fonte em erro entrega', function () {
    [$loteId, $participanteId] = montarLoteParticipante();
    $p = new PersistenciaCnpj;

    // 1ª passada: a fonte falha sem bloco — a linha passa a descrever a falha.
    $p->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        'cndt', [], 'fatal', 0, 'a landing não trouxe o botão "Emitir Certidão"',
    ));
    $p->marcarErroFonte($loteId, 'participante', $participanteId, 'cndt', 'integracao', 'fatal', 500);

    $r = ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail();
    expect($r->error_message)->toContain('Emitir Certidão');

    // 2ª passada: a MESMA fonte entrega (o reprocessamento da pendência).
    $p->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        'cndt',
        ['cndt' => ['status' => 'Negativa', 'certidao_codigo' => '74662872/2026'], 'consultas_realizadas' => ['cndt']],
        'sucesso',
    ));

    $r->refresh();
    expect($r->resultado_dados['cndt']['status'])->toBe('Negativa')
        ->and($r->resultado_dados)->not->toHaveKey('_fontes_erro')
        ->and($r->error_message)->toBeNull()
        ->and($r->status)->toBe('sucesso');
});

/**
 * A contrapartida: enquanto SOBRA fonte em erro, a mensagem fica. O campo é um só para a linha
 * inteira e não guarda quem o escreveu — apagá-lo na entrega de OUTRA fonte esconderia falha viva.
 */
it('preserva o error_message enquanto outra fonte continua em erro', function () {
    [$loteId, $participanteId] = montarLoteParticipante();
    $p = new PersistenciaCnpj;

    $p->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        'antecedentes_pf', [], 'fatal', 0, 'A origem recusou os parâmetros.',
    ));
    $p->marcarErroFonte($loteId, 'participante', $participanteId, 'antecedentes_pf', 'integracao', 'fatal', 608);
    $p->marcarErroFonte($loteId, 'participante', $participanteId, 'cndt', 'integracao', 'retry', 500);

    // A CNDT entrega, mas o antecedentes segue quebrado.
    $p->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        'cndt', ['cndt' => ['status' => 'Negativa'], 'consultas_realizadas' => ['cndt']], 'sucesso',
    ));

    $r = ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail();
    expect($r->resultado_dados['_fontes_erro'])->toHaveKey('antecedentes_pf')
        ->and($r->resultado_dados['_fontes_erro'])->not->toHaveKey('cndt')
        ->and($r->error_message)->toBe('A origem recusou os parâmetros.');
});
