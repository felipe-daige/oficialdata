<?php

use App\Models\CalculoAtualizacao;
use App\Models\CalculoCustoProcesso;
use App\Models\Cliente;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

function rascunhoHttp(string $editor = 'sentenca', array $dados = []): array
{
    return ['tipo' => $editor === 'custo' ? 'custo' : 'atualizacao', 'chave' => (string) Str::uuid(), 'revisao' => 0,
        'rascunho' => ['editor' => $editor, 'etapa' => $editor === 'custo' ? '2' : 'condenacao', 'dados' => $dados ?: ['parte_autora' => 'Maria']]];
}

it('guarda respostas incompletas e retoma o rascunho no assistente e na listagem', function () {
    $dados = rascunhoHttp('sentenca', ['parte_autora' => 'Maria', 'respostas_assistente' => ['versao' => 1, 'fluxo' => 'sentenca', 'respostas' => ['reu' => 'particular']]]);
    $id = $this->actingAs(User::factory()->create())->postJson('/app/calculos/rascunho', $dados)->assertOk()->assertJsonPath('revisao', 1)->json('id');
    $modelo = CalculoAtualizacao::findOrFail($id);
    expect($modelo->titulo)->toStartWith('Cumprimento de sentença')->and($modelo->rascunho['etapa'])->toBe('condenacao')->and($modelo->lancamentos)->toHaveCount(0);
    $this->get('/app/atualizacao-judicial/'.$id, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('calc-assistente')->assertSee('Maria');
    $this->get('/app/calculos', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Rascunho')->assertSee('Continuar');
});

it('retry idêntico não duplica e aba antiga não sobrescreve versão nova', function () {
    $usuario = User::factory()->create();
    $dados = rascunhoHttp('custo', ['titulo' => 'Meu custo', 'itens' => []]);
    $primeiro = $this->actingAs($usuario)->postJson('/app/calculos/rascunho', $dados)->assertOk()->json();
    $this->postJson('/app/calculos/rascunho', $dados)->assertOk()->assertJsonPath('id', $primeiro['id'])->assertJsonPath('revisao', 1);
    expect(CalculoCustoProcesso::doUsuario($usuario->id)->count())->toBe(1);
    $dados['id'] = $primeiro['id'];
    $dados['revisao'] = 1;
    $dados['rascunho']['dados']['titulo'] = 'Alterado';
    $this->postJson('/app/calculos/rascunho', $dados)->assertOk()->assertJsonPath('revisao', 2);
    $this->postJson('/app/calculos/rascunho', $dados)->assertOk()->assertJsonPath('revisao', 2);
    $dados['rascunho']['dados']['titulo'] = 'Aba antiga';
    $this->postJson('/app/calculos/rascunho', $dados)->assertConflict();
    expect(CalculoCustoProcesso::find($primeiro['id'])->titulo)->toBe('Alterado');
});

it('protege leitura escrita e vínculo de cliente entre contas', function () {
    $dono = User::factory()->create();
    $dados = rascunhoHttp();
    $id = $this->actingAs($dono)->postJson('/app/calculos/rascunho', $dados)->assertOk()->json('id');
    $this->actingAs(User::factory()->create());
    $dados['id'] = $id;
    $dados['revisao'] = 1;
    $this->postJson('/app/calculos/rascunho', $dados)->assertNotFound();
    $this->get('/app/atualizacao-judicial/'.$id)->assertNotFound();
    $cliente = Cliente::create(['user_id' => $dono->id, 'nome' => 'Cliente alheio', 'tipo_pessoa' => 'PF', 'documento' => '12345678901']);
    $this->postJson('/app/calculos/rascunho', rascunhoHttp('custo', ['cliente_id' => $cliente->id]))->assertUnprocessable()->assertJsonValidationErrors('rascunho.dados.cliente_id');
});

it('conclui no mesmo registro recalcula total e volta a rascunho ao editar', function () {
    $dados = rascunhoHttp('custo', ['duracao_meses' => 12, 'itens' => []]);
    $salvo = $this->actingAs(User::factory()->create())->postJson('/app/calculos/rascunho', $dados)->assertOk()->json();
    $corpo = ['automatico' => true, 'revisao' => 1, 'titulo' => 'Custo do processo', 'duracao_meses' => 12, 'dias_uteis_mes' => 21, 'semanas_mes' => 4.33,
        'total_cents' => 999999, 'itens' => [['categoria' => 'outros', 'descricao' => 'Perícia', 'tipo' => 'avulso', 'quantidade' => 1, 'valor_unit_cents' => 98765]]];
    $this->putJson('/app/custo-processo/'.$salvo['id'], $corpo)->assertOk()->assertJsonPath('revisao', 2)->assertJsonMissingPath('redirect');
    $modelo = CalculoCustoProcesso::find($salvo['id']);
    expect($modelo->rascunho)->toBeNull()->and($modelo->total_cents)->toBe(98765)->and($modelo->itens)->toHaveCount(1);
    $dados['id'] = $modelo->id;
    $dados['revisao'] = 2;
    $dados['rascunho']['dados']['titulo'] = 'Revisando custo';
    $this->postJson('/app/calculos/rascunho', $dados)->assertOk()->assertJsonPath('revisao', 3);
    $this->get('/app/calculos', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Rascunho')->assertDontSee('987,65');
    $this->get('/app/custo-processo/'.$modelo->id, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('data-etapa-salva="2"', false);
    $this->putJson('/app/custo-processo/'.$modelo->id, $corpo)->assertConflict();
});

it('não conclui cálculo vazio ou inválido', function () {
    $id = $this->actingAs(User::factory()->create())->postJson('/app/calculos/rascunho', rascunhoHttp('custo'))->assertOk()->json('id');
    $this->putJson('/app/custo-processo/'.$id, ['automatico' => true, 'revisao' => 1, 'titulo' => 'Custo', 'duracao_meses' => 12, 'dias_uteis_mes' => 21, 'semanas_mes' => 4.33, 'itens' => []])->assertUnprocessable();
    $this->putJson('/app/custo-processo/'.$id, ['automatico' => true, 'revisao' => 1, 'titulo' => 'Custo', 'duracao_meses' => -2])->assertUnprocessable();
    expect(CalculoCustoProcesso::find($id)->rascunho)->not->toBeNull()->and(CalculoCustoProcesso::find($id)->revisao)->toBe(1);
});

it('abrir calculadora não cria rascunho', function () {
    $usuario = User::factory()->create();
    foreach (['/app/custo-processo/novo', '/app/atualizacao-judicial/novo', '/app/atualizacao-judicial/novo?fluxo=sentenca', '/app/atualizacao-judicial/novo?fluxo=atualizacao'] as $url) {
        $this->actingAs($usuario)->get($url, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
    }
    expect(CalculoAtualizacao::doUsuario($usuario->id)->count())->toBe(0)->and(CalculoCustoProcesso::doUsuario($usuario->id)->count())->toBe(0);
});

it('exige autenticação e restringe editor ao tipo', function () {
    $this->postJson('/app/calculos/rascunho', rascunhoHttp())->assertUnauthorized();
    $dados = rascunhoHttp('sentenca');
    $dados['tipo'] = 'custo';
    $this->actingAs(User::factory()->create())->postJson('/app/calculos/rascunho', $dados)->assertUnprocessable();
});

it('conclui atualização no mesmo registro e usa somente a entrada validada pelo motor', function (string $editor) {
    $dados = rascunhoHttp($editor);
    $id = $this->actingAs(User::factory()->create())->postJson('/app/calculos/rascunho', $dados)->assertOk()->json('id');
    $this->mock(App\Services\Correcao\MemoriaAtualizacao::class)->shouldReceive('deEntrada')->once()->andReturn(['linhas' => [['valor_original_cents' => 10000]]]);
    $corpo = ['automatico' => true, 'revisao' => 1, 'titulo' => 'Meu cálculo', 'regime' => 'ipca_puro',
        'data_correcao' => '2024-12-31', 'lancamentos' => [['tipo' => 'debito', 'descricao' => 'Valor', 'valor_cents' => 10000, 'data' => '2024-01-01']]];
    if ($editor !== 'avancado') {
        $corpo['respostas_assistente'] = ['versao' => 1, 'fluxo' => $editor, 'etapa' => 'resultado', 'respostas' => [
            'valor_cents' => 10000, 'data_base' => '2024-01-01', 'data_calculo' => '2024-12-31', 'indice' => 'ipca', 'juros' => 'nao',
            'reu' => 'particular', 'caso' => 'outro', 'sentenca_fixou' => true, 'juros_taxa_mensal' => 0, 'virada_legal' => false,
        ]];
        $corpo['lancamentos'][0]['valor_cents'] = 999999;
    }
    $this->putJson('/app/atualizacao-judicial/'.$id, $corpo)->assertOk()->assertJsonPath('revisao', 2)->assertJsonMissingPath('redirect');
    $modelo = CalculoAtualizacao::find($id);
    expect($modelo->rascunho)->toBeNull()->and($modelo->lancamentos)->toHaveCount(1)->and($modelo->lancamentos->first()->valor_cents)->toBe(10000);
    if ($editor !== 'avancado') {
        expect($modelo->respostas_assistente['fluxo'])->toBe($editor);
    }
})->with(['atualizacao', 'sentenca']);

it('conclui assistente associado e retorna à ficha com o mesmo cálculo reaberto', function (string $fluxo) {
    $usuario = User::factory()->create();
    $processo = App\Models\Processo::create([
        'user_id' => $usuario->id, 'numero_cnj' => '10018942920198260357',
        'numero_formatado' => '1001894-29.2019.8.26.0357', 'tribunal' => '8.26',
    ]);
    $this->actingAs($usuario)->get('/app/atualizacao-judicial/novo?fluxo='.$fluxo.'&processo='.$processo->id, ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('data-calculo-retorno', false);
    $corpo = ['titulo' => 'Cálculo associado '.$fluxo, 'numero_processo' => $processo->numero_formatado,
        'respostas_assistente' => ['versao' => 1, 'fluxo' => $fluxo, 'etapa' => 'resultado', 'respostas' => [
            'valor_cents' => 10000, 'data_base' => '2024-01-01', 'data_calculo' => '2024-01-02',
            'indice' => 'ipca', 'juros' => 'nao', 'reu' => 'particular', 'caso' => 'outro',
            'sentenca_fixou' => true, 'juros_taxa_mensal' => 0, 'virada_legal' => false,
        ]]];
    $id = $this->postJson('/app/calculos/rascunho', rascunhoHttp($fluxo, $corpo))->assertOk()->json('id');
    $this->putJson('/app/atualizacao-judicial/'.$id, $corpo + ['automatico' => true, 'revisao' => 1])->assertOk();
    expect(CalculoAtualizacao::findOrFail($id)->rascunho)->toBeNull();
    $this->get('/app/processos/'.$processo->id, ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee($corpo['titulo'])->assertSee('/app/atualizacao-judicial/'.$id, false);
    $this->get('/app/atualizacao-judicial/'.$id, ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('calc-assistente')->assertSee('/app/processos/'.$processo->id, false);
})->with(['atualizacao', 'sentenca']);

it('recusa criar rascunho de editor retirado', function () {
    $this->actingAs(User::factory()->create())->postJson('/app/calculos/rascunho', rascunhoHttp('avancado'))
        ->assertUnprocessable()->assertJsonValidationErrors('rascunho.editor');
});
