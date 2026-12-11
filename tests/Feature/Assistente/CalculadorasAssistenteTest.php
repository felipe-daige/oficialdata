<?php

use App\Models\CalculoAtualizacao;
use App\Models\CalculoCustoProcesso;
use App\Models\User;
use App\Services\Assistente\CalculadorasAssistente;
use App\Services\Assistente\HistoricoConversa;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;

uses(DatabaseTransactions::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->adminCalculadora = User::factory()->create(['is_admin' => true]);
    $this->conversaCalculadora = app(HistoricoConversa::class)->abrir($this->adminCalculadora);
});

it('renderiza os quatro editores oficiais no cartão sem criar cálculo ou consultar provedor', function () {
    $antes = [CalculoAtualizacao::count(), CalculoCustoProcesso::count()];
    $fixtures = [];
    foreach (CalculadorasAssistente::TIPOS as $tipo => $titulo) {
        $response = $this->actingAs($this->adminCalculadora)->get('/app/assistente/calculos/'.$this->conversaCalculadora->id.'/'.$tipo);
        $response->assertOk()->assertSee('editor-config', false)->assertSee('assistente-calculo-editor.js', false);
        $fixtures[$tipo] = $response->getContent();
    }
    $fixtures['chat'] = view('autenticado.layouts.app', ['initialView' => 'autenticado.assistente.index',
        'conversaId' => $this->conversaCalculadora->id, 'conversaTitulo' => 'Cálculos', 'atorNome' => 'Revisão',
        'mensagensHoje' => 0, 'mensagensTeto' => 40, 'mensagens' => [['id' => 1, 'papel' => 'assistente', 'texto' => 'Preencha e confira o cálculo.',
            'resultados' => [['resultado' => app(CalculadorasAssistente::class)->preparar($this->conversaCalculadora, ['calculadora' => 'custo'])]]]]])->render();
    file_put_contents('/tmp/assistente-calculos-fixtures.json', json_encode($fixtures));
    expect([CalculoAtualizacao::count(), CalculoCustoProcesso::count()])->toBe($antes);
    Http::assertNothingSent();
});

it('preserva campos do formulário ao aplicar alteração parcial por mensagem e recusa sobrescrita antiga', function () {
    $service = app(CalculadorasAssistente::class);
    $estado = ['editor' => 'custo', 'etapa' => '2', 'dados' => ['duracao_meses' => 12,
        'itens' => [['descricao' => 'Viagem', 'valor_unit_cents' => 30000]]]];
    $base = '/app/assistente/calculos/'.$this->conversaCalculadora->id.'/custo';
    $r = $this->actingAs($this->adminCalculadora)->postJson($base, ['estado' => $estado, 'revisao' => 0])->assertOk()->json();
    $result = $service->preparar($this->conversaCalculadora, ['calculadora' => 'custo', 'dados_json' => '{"duracao_meses":18,"user_id":999,"salvoId":123}']);
    $atual = $service->ler($this->conversaCalculadora, 'custo');
    expect($atual['estado']['dados']['duracao_meses'])->toBe(18)
        ->and($atual['estado']['dados']['itens'])->toBe($estado['dados']['itens'])
        ->and($atual['estado']['dados'])->not->toHaveKeys(['user_id', 'salvoId'])
        ->and($result['tipo'])->toBe('calculadora');
    $this->postJson($base, ['estado' => $estado, 'revisao' => $r['revisao']])->assertConflict();
});

it('nega editor e escrita de conversa alheia, encerrada e usuário sem acesso', function () {
    $base = '/app/assistente/calculos/'.$this->conversaCalculadora->id.'/custo';
    $outro = User::factory()->create(['is_admin' => true]);
    $this->actingAs($outro)->getJson($base)->assertForbidden();
    $this->postJson($base, ['estado' => ['dados' => []], 'revisao' => 0])->assertForbidden();
    $this->conversaCalculadora->update(['encerrada_em' => now()]);
    $this->actingAs($this->adminCalculadora)->getJson($base)->assertForbidden();
    $cliente = User::factory()->create(['is_admin' => false]);
    $this->actingAs($cliente)->postJson('/app/assistente/calculos/preparar', ['conversa_id' => $this->conversaCalculadora->id, 'calculadora' => 'custo'])->assertForbidden();
});

it('mantém respostas jurídicas ao corrigir uma data e recusa a calculadora tributária', function () {
    $s = app(CalculadorasAssistente::class);
    $s->preparar($this->conversaCalculadora, ['calculadora' => 'atualizacao', 'dados_json' => '{"valor_cents":100000,"data_base":"2025-01-01"}']);
    $s->preparar($this->conversaCalculadora, ['calculadora' => 'atualizacao', 'dados_json' => '{"data_base":"2025-02-01"}']);
    $r = $s->ler($this->conversaCalculadora, 'atualizacao')['estado']['dados']['respostas_assistente']['respostas'];
    expect($r)->toMatchArray(['valor_cents' => 100000, 'data_base' => '2025-02-01']);
    // O simulador de regimes tributários saiu com a área fiscal (10/12/2026).
    $this->actingAs($this->adminCalculadora)->postJson('/app/assistente/calculos/preparar',
        ['conversa_id' => $this->conversaCalculadora->id, 'calculadora' => 'tributario'])->assertUnprocessable();
    $this->getJson('/app/assistente/calculos/'.$this->conversaCalculadora->id.'/inexistente')->assertNotFound();
    Http::assertNothingSent();
});

it('abre cartão pela ferramenta do modelo e não calcula nem salva sem clique', function () {
    config(['cache.default' => 'array', 'services.openai.key' => 'fake', 'services.openai.base_url' => 'https://api.openai.com/v1']);
    Http::fake(['api.openai.com/*' => Http::sequence()
        ->push(['status' => 'completed', 'output' => [['type' => 'function_call', 'name' => 'preparar_calculo', 'call_id' => 'calc1',
            'arguments' => json_encode(['calculadora' => 'atualizacao', 'dados_json' => '{"valor_cents":100000,"data_base":"2025-01-01"}'])]]])
        ->push(['status' => 'completed', 'output' => [['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => 'Confira o período no cartão.']]]]])]);
    $origem = new \App\Services\Assistente\ContextoTurno($this->adminCalculadora, $this->adminCalculadora, $this->conversaCalculadora);
    $antes = CalculoAtualizacao::count();
    $r = app(\App\Services\Assistente\ConversaAssistente::class)->responder($origem, 'Atualize R$ 1.000 desde janeiro de 2025.');
    expect($r['resultados'][0]['resultado'])->toMatchArray(['tipo' => 'calculadora', 'calculadora' => 'atualizacao'])
        ->and(CalculoAtualizacao::count())->toBe($antes);
    Http::assertSentCount(2);
});

it('recusa estruturas inválidas antes de trocar o rascunho', function () {
    $s = app(CalculadorasAssistente::class);
    expect(fn () => $s->preparar($this->conversaCalculadora, ['calculadora' => 'custo', 'dados_json' => '{"itens":"inválido"}']))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
    expect($s->ler($this->conversaCalculadora, 'custo')['revisao'])->toBe(0);
});

it('calcula e salva pelos contratos oficiais com centavos preservados', function () {
    $custo = ['titulo' => 'Custo de teste', 'duracao_meses' => 3, 'dias_uteis_mes' => 21, 'semanas_mes' => 4.33,
        'itens' => [['categoria' => 'judicial', 'descricao' => 'Custas', 'tipo' => 'avulso', 'quantidade' => 2, 'valor_unit_cents' => 15000, 'reembolsavel' => true]]];
    $atualizacao = ['titulo' => 'Atualização de teste', 'respostas_assistente' => ['versao' => 1, 'fluxo' => 'atualizacao', 'respostas' => [
        'valor_cents' => 100000, 'data_base' => '2026-01-01', 'data_calculo' => '2026-11-01', 'indice' => 'nenhum', 'juros' => 'nao', 'pagamento' => 'unico']]];
    $sentenca = ['titulo' => 'Sentença de teste', 'respostas_assistente' => ['versao' => 1, 'fluxo' => 'sentenca', 'respostas' => [
        'reu' => 'particular', 'data_calculo' => '2026-11-01', 'sentenca_fixou' => true, 'indice' => 'nenhum', 'juros_taxa_mensal' => 0, 'virada_legal' => false,
        'sucumbencia' => 'nao', 'intimado_523' => false, 'custas_base_523' => true,
        'verbas' => [['descricao' => 'Condenação', 'natureza' => 'principal', 'situacao' => 'devido', 'valor_cents' => 100000, 'data_correcao' => '2026-01-01', 'data_juros' => '2026-01-01']]]]];
    $fixtures = json_decode(file_get_contents('/tmp/assistente-calculos-fixtures.json'), true);
    foreach (['custo' => $custo, 'atualizacao' => $atualizacao, 'sentenca' => $sentenca] as $tipo => $dados) {
        $base = $tipo === 'custo' ? '/app/custo-processo' : '/app/atualizacao-judicial';
        $previa = $this->actingAs($this->adminCalculadora)->postJson($base.'/previa', $dados)->assertOk()->json();
        expect($previa['memoria'][$tipo === 'custo' ? 'total_cents' : 'total_devido_cents'])->toBe($tipo === 'custo' ? 30000 : 100000);
        $salvo = $this->postJson($base, $dados)->assertOk()->json();
        expect($salvo['id'])->toBeInt();
        $fixtures['previas'][$tipo] = $previa;
        $fixtures['entradas'][$tipo] = $dados;
    }
    file_put_contents('/tmp/assistente-calculos-fixtures.json', json_encode($fixtures));
    Http::assertNothingSent();
});
