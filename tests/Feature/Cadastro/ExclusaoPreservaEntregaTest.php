<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\EfdImportacao;
use App\Models\EfdNota;
use App\Models\Participante;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Excluir um cadastro NÃO destrói o que foi pago e entregue.
 *
 * Regra decidida em 2026-09-07, depois de medir o acervo real: 7.287 movimentações acumuladas
 * varredura a varredura e um vínculo processo↔parte que é "quem achou primeiro" (`??=` em
 * `PersistenciaProcessos::gravarUm`), não posse. Processo ADORMECE; resultado de consulta paga
 * fica órfão mas legível por `alvo_documento`.
 *
 * Spec: docs/produtos/monitoramento-processos/exclusao-do-cadastro.md
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->clienteId = donoTeste($this->user->id);
    $this->participante = Participante::create([
        'user_id' => $this->user->id,
        'cliente_id' => $this->clienteId,
        'documento' => '13305697000150',
        'razao_social' => 'CONTRAPARTE LTDA',
    ]);
});

function processoDo(int $userId, array $extra = []): Processo
{
    $numero = $extra['numero_cnj'] ?? '00419136220068260224';
    unset($extra['numero_cnj']);

    return Processo::create(array_merge([
        'user_id' => $userId,
        'numero_cnj' => $numero,
        'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => '8.26',
        'classe' => 'Execução Fiscal',
    ], $extra));
}

it('arquiva os processos do participante em vez de apagar, com a linha do tempo intacta', function () {
    $processo = processoDo($this->user->id, [
        'participante_id' => $this->participante->id,
        'monitorado' => true,
        'proxima_varredura_em' => now()->addDay(),
    ]);
    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => now()->subDays(3)->toDateString(),
        'texto' => 'Juntada de petição',
        'hash' => ProcessoMovimentacao::hashDe('2026-09-01', 'juntada'.$processo->id),
    ]);

    $this->actingAs($this->user)
        ->deleteJson("/app/participante/{$this->participante->id}")
        ->assertOk()
        ->assertJson(['success' => true, 'processos_arquivados' => 1]);

    // O cadastro morreu...
    expect(Participante::find($this->participante->id))->toBeNull();

    // ...o processo NÃO.
    $vivo = Processo::comArquivados()->find($processo->id);
    expect($vivo)->not->toBeNull()
        ->and($vivo->arquivado_em)->not->toBeNull()
        ->and($vivo->participante_id)->toBeNull()   // nullOnDelete
        ->and($vivo->monitorado)->toBeFalse()       // para de cobrar
        ->and($vivo->proxima_varredura_em)->toBeNull();

    // A linha do tempo paga continua lá — é o motivo de não apagar.
    expect(ProcessoMovimentacao::where('processo_id', $processo->id)->count())->toBe(1);
});

it('esconde o arquivado do acervo e só o mostra sob pedido explícito', function () {
    $processo = processoDo($this->user->id, ['participante_id' => $this->participante->id]);

    $this->actingAs($this->user)->deleteJson("/app/participante/{$this->participante->id}")->assertOk();

    // O scope global é o que faz a dormência valer sem cada leitura repetir a regra.
    expect(Processo::find($processo->id))->toBeNull()
        ->and(Processo::comArquivados()->find($processo->id))->not->toBeNull()
        ->and(Processo::somenteArquivados()->count())->toBe(1);
});

it('deixa o processo dormente achável pelo firstOrNew da varredura, sem colidir na unique', function () {
    $processo = processoDo($this->user->id, ['participante_id' => $this->participante->id]);
    $processo->arquivar();

    // 🔴 Sem `comArquivados()` isto tentaria INSERT e estouraria a unique (user_id, numero_cnj):
    // é exatamente o que `PersistenciaProcessos::gravarUm` faz a cada varredura.
    $achado = Processo::comArquivados()->firstOrNew([
        'user_id' => $this->user->id,
        'numero_cnj' => $processo->numero_cnj,
    ]);

    expect($achado->exists)->toBeTrue()->and($achado->id)->toBe($processo->id);

    // Reencontrado por uma busca viva, volta ao acervo com o histórico que tinha.
    $achado->arquivado_em = null;
    $achado->save();
    expect(Processo::find($processo->id))->not->toBeNull();
});

it('preserva o resultado da consulta paga, legível pelo documento do alvo', function () {
    $lote = ConsultaLote::create([
        'user_id' => $this->user->id,
        'status' => 'concluido',
        'total_participantes' => 1,
    ]);
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $this->participante->id,
        'alvo_tipo' => 'participante',
        'alvo_documento' => '13305697000150',
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['cnd_federal' => ['status' => 'Negativa']],
    ]);

    $this->actingAs($this->user)->deleteJson("/app/participante/{$this->participante->id}")->assertOk();

    // A cobrança continua no ledger; a entrega tem de continuar existindo.
    $sobrevivente = ConsultaResultado::find($resultado->id);
    expect($sobrevivente)->not->toBeNull()
        ->and($sobrevivente->participante_id)->toBeNull()
        ->and($sobrevivente->alvo_documento)->toBe('13305697000150')
        ->and($sobrevivente->resultado_dados['cnd_federal']['status'])->toBe('Negativa');

    expect(ConsultaResultado::orfaos()->count())->toBe(1);
});

it('exclui cliente sem processo nenhum sem confundir contagem zero com recusa', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id,
        'tipo_pessoa' => 'PJ',
        // ⚠️ Documento DIFERENTE do participante do beforeEach: o trigger
        // `clientes_identidade_exclusiva_merge` consolida os dois e apaga o participante.
        'documento' => '11444777000161',
        'razao_social' => 'PASTA VAZIA',
    ]);

    // 🔴 Regressão: enquanto o veredito da transação FOI a contagem, `0` processos caía no ramo
    // de recusa — 422 na tela sobre um cliente que já tinha sido apagado no commit.
    $this->actingAs($this->user)
        ->deleteJson("/app/cliente/{$cliente->id}")
        ->assertOk()
        ->assertJson(['success' => true, 'processos_arquivados' => 0]);

    expect(Cliente::find($cliente->id))->toBeNull();
});

it('arquiva os processos da pasta ao excluir o cliente', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id,
        'tipo_pessoa' => 'PJ',
        // ⚠️ Documento DIFERENTE do participante do beforeEach: o trigger
        // `clientes_identidade_exclusiva_merge` consolida os dois e apaga o participante.
        'documento' => '11444777000242',
        'razao_social' => 'PASTA COM ACERVO',
    ]);
    $processo = processoDo($this->user->id, [
        'numero_cnj' => '00419136220068260225',
        'cliente_id' => $cliente->id,
    ]);

    $this->actingAs($this->user)
        ->deleteJson("/app/cliente/{$cliente->id}")
        ->assertOk()
        ->assertJson(['processos_arquivados' => 1]);

    expect(Processo::comArquivados()->find($processo->id)->arquivado_em)->not->toBeNull();
});

it('leva a importacao EFD junto com as notas, sem deixar resumo declarando nota que nao existe', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id,
        'tipo_pessoa' => 'PJ',
        // ⚠️ Documento DIFERENTE do participante do beforeEach: o trigger
        // `clientes_identidade_exclusiva_merge` consolida os dois e apaga o participante.
        'documento' => '11444777000323',
        'razao_social' => 'EMPRESA GERIDA',
    ]);
    $importacao = EfdImportacao::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'tipo_efd' => 'EFD ICMS/IPI',
        'status' => 'concluido',
        // É este número que ficava mentindo: a tela lia o total do resumo com zero nota no banco.
        'resumo_final' => ['notas_mercadorias' => ['total' => 1]],
    ]);
    EfdNota::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'participante_id' => $this->participante->id,
        'importacao_id' => $importacao->id,
        'chave_acesso' => str_repeat('7', 44),
        'modelo' => '55', 'numero' => 1, 'serie' => '0', 'data_emissao' => '2026-01-15',
        'tipo_operacao' => 'entrada', 'valor_total' => 500, 'valor_desconto' => 0,
        'origem_arquivo' => 'fiscal', 'metadados' => [],
    ]);

    $this->actingAs($this->user)->deleteJson("/app/cliente/{$cliente->id}")->assertOk();

    // O acervo fiscal é escrita DA EMPRESA, não compra: segue a empresa, inteiro.
    expect(EfdNota::where('importacao_id', $importacao->id)->count())->toBe(0)
        ->and(EfdImportacao::find($importacao->id))->toBeNull();
});
