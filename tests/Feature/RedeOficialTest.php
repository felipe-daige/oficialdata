<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\RedeOficialPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

function loteRedeTeste(User $user, array $dados = [], string $status = 'processando'): array
{
    $lote = ConsultaLote::create(['user_id' => $user->id, 'fontes_selecionadas' => ['cnd_federal', 'cndt'], 'status' => $status, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'rede-teste']);
    $linha = ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_tipo' => 'participante', 'alvo_documento' => '00000000000191', 'status' => 'pendente', 'resultado_dados' => array_replace_recursive([
        '_alvo_contexto' => ['nome' => 'Alvo privado', 'documento' => '00000000000191'],
        '_rede_execucao' => ['tab_id' => 'rede-teste', 'iniciado_em' => now()->subMinutes(4)->toIso8601String(), 'ativa' => 'cndt', 'ativa_em' => now()->subSeconds(20)->toIso8601String(), 'fontes' => [
            ['chave' => 'cnd_federal', 'executada' => 'cnd_federal_direta', 'nome' => 'CND Federal', 'atributos' => ['cnd_federal_direta']],
            ['chave' => 'cndt', 'executada' => 'cndt', 'nome' => 'CNDT', 'atributos' => ['cndt']],
        ]],
        '_fontes_meta' => ['cnd_federal_direta' => ['status' => 'sucesso', 'em' => now()->subMinute()->toIso8601String()]],
        'cnd_federal_direta' => ['status' => 'irregular', 'status_consulta' => 'POSITIVA'],
    ], $dados)]);

    return [$lote, $linha];
}

it('preserva ordem real inicio e resposta recebida mesmo com pendencia fiscal', function () {
    [$lote, $linha] = loteRedeTeste(User::factory()->create());
    $rede = app(RedeOficialPresenter::class)->snapshot($lote);
    expect($rede['alvos'][0]['documento'])->toBe('00.000.000/0001-91');
    expect($rede['alvos'][0]['fontes'][0])->toMatchArray(['ordem' => 1, 'estado' => 'recebida', 'label' => 'Resposta recebida']);
    expect($rede['alvos'][0]['fontes'][1])->toMatchArray(['ordem' => 2, 'estado' => 'processando']);
    expect($rede['iniciado_em'])->toBe($linha->resultado_dados['_rede_execucao']['iniciado_em']);
    expect($rede['encerrado_em'])->toBeNull();
});

it('separa emissao falha e exclusao sem inventar regularidade', function () {
    [$lote] = loteRedeTeste(User::factory()->create(), [
        'cnd_federal_direta' => ['status_consulta' => 'EM_EMISSAO'],
        '_fontes_meta' => ['cndt' => ['status' => 'retry', 'em' => now()->toIso8601String()]],
    ], 'finalizado');
    $fontes = app(RedeOficialPresenter::class)->snapshot($lote)['alvos'][0]['fontes'];
    expect($fontes[0]['estado'])->toBe('em_emissao');
    expect($fontes[0]['desfecho'])->toBeNull();
    expect($fontes[1]['estado'])->toBe('falha');
    expect(app(RedeOficialPresenter::class)->snapshot($lote)['encerrado_em'])->not->toBeNull();
});

it('reconsulta descarta atividade antiga sem apagar respostas persistidas', function () {
    [$lote] = loteRedeTeste(User::factory()->create());
    $lote->update(['tab_id' => 'nova-execucao']);
    $rede = app(RedeOficialPresenter::class)->snapshot($lote);
    expect(collect($rede['alvos'][0]['fontes'])->contains('estado', 'processando'))->toBeFalse();
    expect(collect($rede['alvos'][0]['fontes'])->firstWhere('chave', 'cnd_federal')['estado'])->toBe('recebida');
});

it('status e resposta recusam outra conta e resultado de outro lote', function () {
    $user = User::factory()->create();
    [$lote, $row] = loteRedeTeste($user);
    [$outro, $rowOutro] = loteRedeTeste(User::factory()->create());
    actingAs($user)->getJson("/app/consulta/lote/{$lote->id}/status")->assertOk()->assertJsonPath('rede.alvos.0.nome', 'Alvo privado');
    actingAs($user)->getJson("/app/consulta/lote/{$outro->id}/status")->assertNotFound();
    actingAs($user)->getJson("/app/consulta/lote/{$outro->id}/status?resposta_id={$rowOutro->id}&fonte=cnd_federal")->assertNotFound();
    actingAs($user)->getJson("/app/consulta/lote/{$lote->id}/status?resposta_id={$rowOutro->id}&fonte=cnd_federal")->assertNotFound();
    actingAs($user)->getJson("/app/consulta/lote/{$lote->id}/status?resposta_id={$row->id}&fonte=fonte_inventada")->assertNotFound();
    actingAs($user)->getJson("/app/consulta/lote/{$lote->id}/status?resposta_id={$row->id}&fonte=cnd_federal")->assertOk()->assertJsonPath('success', true);
});

it('mostra fontes simultaneas sem inventar uma sequencia de requisicoes', function () {
    [$lote] = loteRedeTeste(User::factory()->create(), [
        '_rede_execucao' => ['ativa' => null, 'ativas' => ['cnd_federal', 'cndt']],
        '_fontes_meta' => ['cnd_federal_direta' => ['em' => now()->subMinute()->toIso8601String()]],
    ]);
    $fontes = app(RedeOficialPresenter::class)->snapshot($lote)['alvos'][0]['fontes'];
    expect($fontes[0])->toMatchArray(['estado' => 'processando', 'label' => 'Em consulta paralela']);
    expect($fontes[1])->toMatchArray(['estado' => 'processando', 'label' => 'Em consulta paralela']);
});

it('destaca o desfecho da entrega sem confundir com regularidade fiscal', function () {
    [$lote, $row] = loteRedeTeste(User::factory()->create(), [], 'finalizado');
    $fontes = app(RedeOficialPresenter::class)->snapshot($lote)['alvos'][0]['fontes'];
    expect($fontes[0])->toMatchArray(['estado' => 'recebida', 'desfecho' => 'sucesso']);
    expect($fontes[1])->toMatchArray(['estado' => 'falha', 'desfecho' => 'erro']);
    $dados = $row->resultado_dados;
    $dados['_fontes_meta']['cndt'] = ['status' => 'indeterminado', 'em' => now()->toIso8601String()];
    $dados['cndt'] = ['status_consulta' => 'INDETERMINADO'];
    $row->update(['resultado_dados' => $dados]);
    $fontes = app(RedeOficialPresenter::class)->snapshot($lote)['alvos'][0]['fontes'];
    expect($fontes[1])->toMatchArray(['estado' => 'recebida', 'desfecho' => 'indeterminado', 'label' => 'Resposta indeterminada']);
    $dados['_fontes_meta']['cndt']['status'] = 'erro_participante';
    $dados['cndt'] = ['status_consulta' => 'ERRO_DADOS'];
    $row->update(['resultado_dados' => $dados]);
    $fontes = app(RedeOficialPresenter::class)->snapshot($lote)['alvos'][0]['fontes'];
    expect($fontes[1])->toMatchArray(['estado' => 'recebida', 'desfecho' => 'erro', 'label' => 'Resposta com erro']);
});
