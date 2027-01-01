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

it('acompanha cada UF e sua resposta mesmo depois de encerrar o primeiro lote', function () {
    $user = User::factory()->create();
    $lotes = [];
    $rows = [];
    foreach (['SP', 'MG'] as $uf) {
        [$lote, $row] = loteRedeTeste($user, [], $uf === 'SP' ? 'finalizado' : 'processando');
        $lote->update(['fontes_selecionadas' => ['cnd_estadual'], 'resultado_resumo' => ['cnd_multiuf' => ['grupo' => 'grupo-teste', 'uf' => $uf, 'linhas' => []]]]);
        $real = $uf === 'MG' ? 'cnd_estadual_direta_mg' : 'cnd_estadual';
        $row->update(['resultado_dados' => [
            '_rede_execucao' => ['tab_id' => $lote->tab_id, 'ativa' => 'cnd_estadual', 'ativa_em' => now()->toIso8601String(),
                'fontes' => [['chave' => 'cadastro', 'nome' => 'Dados cadastrais', 'atributos' => ['situacao_cadastral']], ['chave' => 'cnd_estadual', 'executada' => $real, 'nome' => 'CND Estadual (SEFAZ)', 'atributos' => ['cnd_estadual']]]],
            '_alvo_contexto' => ['nome' => 'Alvo de teste', 'uf' => 'RJ'],
            '_fontes_meta' => $uf === 'SP' ? [$real => ['status' => 'sucesso', 'em' => now()->toIso8601String()]] : [],
            'cnd_estadual' => $uf === 'SP' ? ['status' => 'regular', 'uf' => 'SP'] : [],
            'situacao_cadastral' => 'ATIVA',
        ]]);
        $lotes[] = $lote;
        $rows[] = $row;
    }
    // Mesmo identificador de grupo em outra conta não permite mesclar seus dados.
    [$alheio] = loteRedeTeste(User::factory()->create());
    $alheio->update(['resultado_resumo' => ['cnd_multiuf' => ['grupo' => 'grupo-teste', 'uf' => 'AC']]]);
    $rede = app(RedeOficialPresenter::class)->snapshot($lotes[0]);
    expect($rede['status'])->toBe('processando')->and($rede['encerrado_em'])->toBeNull()
        ->and($rede['total_alvos'])->toBe(1);
    expect(array_column($rede['alvos'][0]['fontes'], 'chave'))->toBe(['cadastro', 'cnd_estadual:SP', 'cnd_estadual:MG'])
        // Cada lote registra a própria ordem (1, 2); na rede unida a numeração não se repete.
        ->and(array_column($rede['alvos'][0]['fontes'], 'ordem'))->toBe([1, 2, 3]);
    $fontes = array_values(array_filter($rede['alvos'][0]['fontes'], fn ($f) => $f['chave'] !== 'cadastro'));
    expect(array_column($fontes, 'chave'))->toBe(['cnd_estadual:SP', 'cnd_estadual:MG'])
        ->and($fontes[0]['estado'])->toBe('recebida')->and($fontes[1]['estado'])->toBe('processando')
        ->and($fontes[0]['marca'])->toBe(\App\Support\Consultas\MarcaCnd::para('cnd_estadual', ['uf' => 'SP']))
        ->and($fontes[1]['marca'])->toBe(\App\Support\Consultas\MarcaCnd::para('cnd_estadual', ['uf' => 'MG']));
    actingAs($user)->getJson($fontes[0]['resposta_url'])->assertOk()->assertJsonPath('success', true);
    actingAs($user)->getJson('/app/consulta/lote/'.$lotes[0]->id.'/status')->assertOk()->assertJsonPath('rede.status', 'processando');
    $lotes[1]->update(['status' => 'finalizado', 'processado_em' => now()]);
    expect(app(RedeOficialPresenter::class)->snapshot($lotes[0])['status'])->toBe('finalizado');
    $dados = $rows[1]->resultado_dados;
    $dados['cnd_estadual'] = ['status' => 'regular', 'uf' => 'MG'];
    $dados['_fontes_meta']['cnd_estadual_direta_mg'] = ['status' => 'sucesso', 'em' => now()->toIso8601String()];
    $rows[1]->update(['resultado_dados' => $dados, 'status' => 'sucesso']);
    actingAs($user)->get('/app/consulta/lote/'.$lotes[0]->id, ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('CND Estadual · SP · São Paulo')->assertSee('CND Estadual · MG · Minas Gerais')
        ->assertDontSee('id="cnd-multiuf-painel"', false);
    $html = actingAs($user)->get('/app/consulta/lote/'.$lotes[0]->id, ['X-Requested-With' => 'XMLHttpRequest'])->getContent();
    expect(preg_match_all('/<div[^>]*data-fonte-chave="cadastro"/', $html))->toBe(1);
});

it('preserva na rede a mesma marca institucional do catalogo', function () {
    [$lote] = loteRedeTeste(User::factory()->create());
    $fonte = app(RedeOficialPresenter::class)->snapshot($lote)['alvos'][0]['fontes'][1];
    expect($fonte['marca'])->toBe(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->marcaOrgao('cndt'))
        ->and($fonte['marca']['logo'])->not->toBeNull();
});

function cadastroSalvoRede(User $user, string $documento = '00000000000191', int $dias = 2): ConsultaResultado
{
    $lote = ConsultaLote::create(['user_id' => $user->id, 'fontes_selecionadas' => ['cadastro'], 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0]);

    return ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_tipo' => 'participante', 'alvo_documento' => $documento,
        'consultado_em' => now()->subDays($dias), 'status' => 'sucesso', 'resultado_dados' => [
            '_fontes_meta' => ['cadastro' => ['status' => 'sucesso']],
            'razao_social' => 'Cadastro salvo de teste', 'situacao_cadastral' => 'ATIVA', 'porte' => 'Porte do cadastro salvo',
        ]]);
}

it('mostra cadastro salvo uma vez junto das UFs sem reconsultar nem contar como entrega nova', function () {
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    $user = User::factory()->create();
    cadastroSalvoRede($user);
    $lotes = [];
    foreach (['SP', 'MG'] as $uf) {
        [$lote, $row] = loteRedeTeste($user, [], 'finalizado');
        $lote->update(['fontes_selecionadas' => ['cnd_estadual'], 'resultado_resumo' => ['cnd_multiuf' => ['grupo' => 'cadastro-reuso', 'uf' => $uf]]]);
        $row->update(['status' => 'sucesso', 'resultado_dados' => [
            '_alvo_contexto' => ['nome' => 'Alvo de teste', 'documento' => '00000000000191'],
            '_fontes_meta' => ['cnd_estadual' => ['status' => 'sucesso']], 'cnd_estadual' => ['status' => 'regular', 'uf' => $uf],
        ]]);
        $lotes[] = $lote;
    }
    $antes = ConsultaResultado::count();
    $html = actingAs($user)->get('/app/consulta/lote/'.$lotes[0]->id, ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('Dados salvos em')->assertSee('Porte do cadastro salvo')->assertSee('2 de 2', false)->getContent();
    expect(preg_match_all('/<div[^>]*data-fonte-chave="cadastro"/', $html))->toBe(1)
        ->and(ConsultaResultado::count())->toBe($antes);
    $fontes = app(RedeOficialPresenter::class)->snapshot($lotes[0])['alvos'][0]['fontes'];
    expect(array_column($fontes, 'chave'))->toBe(['cnd_estadual:SP', 'cnd_estadual:MG']);
    \Illuminate\Support\Facades\Http::assertNothingSent();
});

it('reuso cadastral respeita conta documento e data do lote sem aproveitar cadastro futuro', function () {
    $user = User::factory()->create();
    $antigo = cadastroSalvoRede($user);
    cadastroSalvoRede(User::factory()->create(), dias: 1);
    cadastroSalvoRede($user, documento: '11222333000181', dias: 1);
    cadastroSalvoRede($user, dias: -1);
    $presenter = app(\App\Services\Consultas\ResultadoDetalhePresenter::class);
    $salvo = $presenter->cadastroSalvo($user->id, '00.000.000/0001-91', now());
    expect($salvo['reaproveitado'])->toBeTrue()
        ->and($salvo['nota'])->toContain($antigo->consultado_em->timezone('America/Sao_Paulo')->format('d/m/Y H:i'))
        ->and($presenter->cadastroSalvo($user->id, '22333444000181', now()))->toBeNull()
        ->and($presenter->cadastroSalvo($user->id, '12345678901', now()))->toBeNull();
});

it('cadastro da execucao atual prevalece sobre o salvo', function () {
    $user = User::factory()->create();
    cadastroSalvoRede($user);
    [$lote, $row] = loteRedeTeste($user, [], 'finalizado');
    $lote->update(['fontes_selecionadas' => ['cadastro', 'cnd_estadual']]);
    $dados = $row->resultado_dados;
    $dados['porte'] = 'Porte atualizado na seleção';
    $dados['situacao_cadastral'] = 'ATIVA';
    $row->update(['resultado_dados' => $dados]);
    actingAs($user)->get('/app/consulta/lote/'.$lote->id, ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('Porte atualizado na seleção')->assertDontSee('Porte do cadastro salvo')->assertDontSee('Dados salvos em');
});

it('falha da atualizacao cadastral nao impede exibir as CNDs do grupo', function () {
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    $user = User::factory()->create();
    $cliente = \App\Models\Cliente::forceCreate(['user_id' => $user->id, 'documento' => '00000000000191', 'nome' => 'Alvo de teste']);
    [$principal, $falha] = loteRedeTeste($user, [], 'finalizado');
    $principal->update(['fontes_selecionadas' => ['cadastro'], 'resultado_resumo' => ['cnd_multiuf' => ['grupo' => 'receita-falhou', 'uf' => 'outras']]]);
    $falha->update(['alvo_tipo' => 'cliente', 'cliente_id' => $cliente->id, 'status' => 'erro', 'resultado_dados' => ['_fontes_erro' => ['cadastro' => ['status' => 'fatal', 'mensagem' => 'Origem indisponível']]]]);
    foreach (['SP', 'MG'] as $uf) {
        [$lote, $row] = loteRedeTeste($user, [], 'finalizado');
        $lote->update(['fontes_selecionadas' => ['cnd_estadual'], 'resultado_resumo' => ['cnd_multiuf' => ['grupo' => 'receita-falhou', 'uf' => $uf]]]);
        $row->update(['alvo_tipo' => 'cliente', 'cliente_id' => $cliente->id, 'status' => 'sucesso', 'resultado_dados' => ['cnd_estadual' => ['status' => 'regular', 'uf' => $uf]]]);
    }
    actingAs($user)->get('/app/consulta/lote/'.$principal->id, ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('CND Estadual · SP · São Paulo')->assertSee('CND Estadual · MG · Minas Gerais');
    \Illuminate\Support\Facades\Http::assertNothingSent();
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

it('fonte que ainda vai ser repetida fica na fila, e so vira falha quando o lote encerra', function () {
    $dados = [
        '_rede_execucao' => ['ativa' => null, 'retentar' => ['cndt']],
        '_fontes_meta' => ['cndt' => ['status' => 'retry', 'em' => now()->toIso8601String()]],
    ];
    [$aberto] = loteRedeTeste(User::factory()->create(), $dados);
    expect(app(RedeOficialPresenter::class)->snapshot($aberto)['alvos'][0]['fontes'][1])
        ->toMatchArray(['estado' => 'espera', 'desfecho' => null, 'label' => 'Aguardando nova tentativa']);
    [$encerrado] = loteRedeTeste(User::factory()->create(), $dados, 'finalizado');
    expect(app(RedeOficialPresenter::class)->snapshot($encerrado)['alvos'][0]['fontes'][1])
        ->toMatchArray(['estado' => 'falha', 'desfecho' => 'erro']);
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

it('expõe veredito e o bloco do documento arquivado sem inventar nos que não têm', function () {
    // 20/11/2026: o cartão da Clara mostra o veredito e o PDF de cada fonte a partir deste retrato.
    // Só o comprovante ARQUIVADO vira documento: a URL da origem expira.
    [$lote] = loteRedeTeste(User::factory()->create(), ['cnd_federal_direta' => ['comprovante_arquivo' => 'comprovantes/1/x.pdf']]);
    $fontes = app(RedeOficialPresenter::class)->snapshot($lote)['alvos'][0]['fontes'];

    expect($fontes[0])->toMatchArray(['veredito' => 'irregular', 'documento' => 'cnd_federal_direta'])
        ->and($fontes[1])->toMatchArray(['veredito' => null, 'documento' => null]);
});

it('marca a familia do Estudio em cada fonte da rede', function () {
    [$lote] = loteRedeTeste(User::factory()->create(), ['_rede_execucao' => ['ativa' => 'protestos', 'fontes' => [
        ['chave' => 'protestos', 'executada' => 'protestos', 'nome' => 'Protestos', 'atributos' => ['protestos']],
        ['chave' => 'cnd_federal', 'executada' => 'cnd_federal_direta', 'nome' => 'CND Federal', 'atributos' => ['cnd_federal_direta']],
    ]]]);
    $lote->update(['fontes_selecionadas' => ['protestos', 'cnd_federal']]);

    $fontes = app(RedeOficialPresenter::class)->snapshot($lote)['alvos'][0]['fontes'];

    expect(array_column($fontes, 'familia', 'chave'))->toBe(['protestos' => 'dividas', 'cnd_federal' => 'certidoes']);
});
