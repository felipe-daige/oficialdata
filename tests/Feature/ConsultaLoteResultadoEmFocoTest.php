<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\SaldoTransacao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/** A página do lote existe para mostrar o resultado, sem resumos agregados antes da tabela. */
function loteComResultado(User $user, array $dados = []): ConsultaLote
{
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '12345678000199',
        'razao_social' => 'Fornecedor Final',
        'uf' => 'SP',
    ]);

    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => (MonitoramentoPlano::porCodigo('gratuito') ?? MonitoramentoPlano::firstOrFail())->id,
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'processado_em' => now(),
        'tab_id' => 'tab-foco-1',
    ]);

    $lote->participantes()->attach([$participante->id]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => $dados ?: [
            'situacao_cadastral' => 'ATIVA',
            'cnd_federal' => ['status' => 'regular'],
        ],
        'consultado_em' => now(),
    ]);

    return $lote;
}

it('abre diretamente nos resultados sem resumo operacional nem análise agregada', function () {
    $user = User::factory()->create();
    $lote = loteComResultado($user);

    $html = actingAs($user)->get("/app/consulta/lote/{$lote->id}")->assertOk()->getContent();

    expect($html)->not->toContain('Resumo Operacional')
        ->and($html)->not->toContain('Análise da Consulta')
        ->and($html)->not->toContain('Resultado Consolidado')
        ->and($html)->not->toContain('Total do lote')
        ->and($html)->not->toContain('Documentos consultados')
        ->and($html)->not->toContain('>#'.$lote->id.'<')
        ->and($html)->toContain('id="consulta-lote-resultados"');
});

it('leva a contagem de sinalização para o cabeçalho dos resultados', function () {
    $user = User::factory()->create();

    // `situacao_cadastral` irregular gera parecer — é o que fazia o tile "Com Sinalização" contar.
    $lote = loteComResultado($user, [
        'situacao_cadastral' => 'BAIXADA',
        'cnd_federal' => ['status' => 'positiva'],
    ]);

    actingAs($user)
        ->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertSee('com sinalização');
});

it('trata nenhum resultado como desfecho válido, sem badge de erro', function () {
    $user = User::factory()->create();
    $lote = loteComResultado($user, [
        'busca_cpf_por_nome' => [
            'status' => 'Negativa',
            'status_consulta' => 'NAO_ENCONTRADO',
            'nada_consta' => true,
            'mensagem' => 'Nenhum CPF foi localizado para este nome.',
        ],
        'consultas_realizadas' => ['busca_cpf_por_nome'],
    ]);

    // Retrocompatibilidade: linhas gravadas antes da correção podiam carregar `erro` mesmo com
    // uma resposta terminal de nada-consta dentro do bloco.
    $lote->update(['creditos_cobrados' => 1.00]);
    $lote->resultados()->update(['status' => ConsultaResultado::STATUS_ERRO]);
    SaldoTransacao::create([
        'user_id' => $user->id,
        'amount' => 1.00,
        'balance_after' => (float) $user->credits,
        'type' => 'consulta_refund',
        'description' => 'Estorno legado da consulta',
        'source_type' => ConsultaLote::class,
        'source_id' => $lote->id,
    ]);

    $response = actingAs($user)
        ->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertSee('Nenhuma correspondência encontrada')
        ->assertSee('Esse desfecho não é uma falha do sistema.')
        ->assertSee('Nenhum resultado')
        ->assertSee('Situação da busca')
        ->assertSee(\App\Support\Dinheiro::brl(1.00).' foi devolvido ao seu saldo.')
        ->assertDontSee('NAO_ENCONTRADO');

    // A rede recolhida tem o vocabulário de todos os estados; o resultado visível é o escopo.
    $document = new \DOMDocument;
    @$document->loadHTML($response->getContent());
    $resultados = $document->getElementById('consulta-lote-resultados');
    expect($resultados)->not->toBeNull()
        ->and($resultados->textContent)->not->toContain('Não concluída');
});

it('explica falha real e mostra o estorno confirmado no ledger', function () {
    $user = User::factory()->create();
    $lote = loteComResultado($user, [
        'busca_cpf_por_nome' => [
            'status' => 'NAO_CONSULTADA',
            'status_consulta' => 'INDISPONIVEL',
            'mensagem' => 'A consulta não pôde ser concluída.',
        ],
        'consultas_realizadas' => ['busca_cpf_por_nome'],
    ]);

    $lote->update(['creditos_cobrados' => 1.00]);
    $lote->resultados()->update(['status' => ConsultaResultado::STATUS_ERRO]);
    SaldoTransacao::create([
        'user_id' => $user->id,
        'amount' => 1.00,
        'balance_after' => (float) $user->credits,
        'type' => 'consulta_refund',
        'description' => 'Estorno da consulta',
        'source_type' => ConsultaLote::class,
        'source_id' => $lote->id,
    ]);

    actingAs($user)
        ->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertSee('Não foi possível concluir esta consulta')
        ->assertSee('Isso é diferente de concluir a busca sem localizar correspondências.')
        ->assertSee(\App\Support\Dinheiro::brl(1.00).' foi devolvido ao seu saldo.')
        ->assertSee('Não concluída')
        ->assertSee('A consulta não pôde ser concluída.');
});

it('mantém o gancho de scroll para a lista de resultados', function () {
    $user = User::factory()->create();
    $lote = loteComResultado($user);

    $html = actingAs($user)->get("/app/consulta/lote/{$lote->id}")->assertOk()->getContent();

    expect($html)->toContain('id="consulta-lote-resultados"')
        // A guarda de "só rola se precisar" mede o card antes de mexer no scroll.
        ->and($html)->toContain('getBoundingClientRect')
        // E a posição salva da paginação chega por parâmetro — ler o sessionStorage dentro da
        // função dava sempre null, porque o restore roda antes e apaga a chave.
        ->and($html)->toContain('var tinhaScrollSalvo = restorePaginationScroll();')
        ->and($html)->toContain('scrollAteResultados(tinhaScrollSalvo);');
});

it('exibe cards somente de fontes com resposta ou tentativa registrada para o alvo', function (array $dados, bool $exibir) {
    $user = User::factory()->create();
    $lote = loteComResultado($user, ['situacao_cadastral' => 'ATIVA'] + $dados);
    $lote->update(['plano_id' => null, 'fontes_selecionadas' => ['cadastro', 'cndt']]);

    $resposta = actingAs($user)->get("/app/consulta/lote/{$lote->id}")->assertOk();
    $resposta->assertViewHas('resultados', function ($resultados) use ($exibir) {
        $resultado = $resultados->first();

        expect(collect($resultado['detalhe_blocos'])->contains('chave', 'cndt'))->toBe($exibir)
            ->and(collect($resultado['certidoes'])->contains('chave', 'cndt'))->toBe($exibir);

        return true;
    });

    expect(str_contains($resposta->getContent(), 'data-fonte-chave="cndt"'))->toBe($exibir);
})->with([
    'não consultada' => [[], false],
    'excluída para o alvo' => [['_fontes_excluidas' => ['cndt' => ['motivo' => 'incompativel_tipo']]], false],
    'resposta recebida' => [['cndt' => ['status' => 'Regular']], true],
    'falha real' => [['_fontes_erro' => ['cndt' => 'integracao']], true],
    'aguardando emissão' => [['cndt' => ['status_consulta' => 'EM_EMISSAO', 'status' => 'Em andamento']], true],
]);
