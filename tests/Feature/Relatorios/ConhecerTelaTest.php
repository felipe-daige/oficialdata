<?php

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Relatorios\Conhecer\ResultadoConhecer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/apoio-conhecer.php';

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

// A página de espera e de resultado do Conhecer. Nada aqui consulta origem.

beforeEach(function () {
    Http::preventStrayRequests();
    config()->set(['consultas.ofac_sancoes_provider' => 'listas_publicas', 'relatorios.liberado_para' => 'ninguem', 'relatorios.conhecer.liberado_para' => 'ninguem']);
    Storage::fake('local');
});

function ctlDados(RelatorioPedido $pedido): array
{
    Cache::flush();

    return test()->actingAs($pedido->user)->getJson("/app/relatorios/{$pedido->id}/resultado")->assertOk()->json();
}

/** Grava um PDF como comprovante da fonte e devolve o caminho dele. */
function ctlProva(RelatorioPedido $pedido, string $fonte, ?string $caminho = null): string
{
    $caminho ??= "comprovantes/{$pedido->user_id}/{$fonte}.pdf";
    Storage::disk('local')->put($caminho, app('dompdf.wrapper')->loadHTML('<p>Certidão</p>')->output());
    $linha = ConsultaResultado::whereIn('consulta_lote_id', $pedido->todosLotes())->first();
    $dados = $linha->resultado_dados;
    $dados[$fonte]['comprovante_arquivo'] = $caminho;
    $linha->update(['resultado_dados' => $dados]);

    return $caminho;
}

/** Um pedido no meio do caminho: `$fontes` é chave => bloco já respondido, ou null para a que ainda corre. */
function ctlAndamento(string $etapa, array $fontes, array $comp = [], bool $comCadastro = true): RelatorioPedido
{
    $pedido = crePedido('PJ');
    $prontas = array_filter($fontes, fn ($b) => $b !== null);
    $cadastro = $comCadastro ? array_intersect_key(GerarRelatorioJob::dadosDosLotes($pedido->todosLotes()), ['razao_social' => 0, 'situacao_cadastral' => 0]) : [];
    $lote = ConsultaLote::find($pedido->lotesDa('principal')[0]);
    $lote->update(['status' => 'processando', 'fontes_selecionadas' => array_keys($fontes)]);
    $lote->resultados()->first()->update(['status' => 'processando', 'resultado_dados' => $prontas + $cadastro
        + ['_fontes_meta' => array_map(fn () => ['status' => 'sucesso', 'em' => now()->toIso8601String()], $prontas)]]);
    $pedido->update(['status' => 'processando', 'etapa' => $etapa, 'composicao' => $comp + ['opcoes' => $pedido->composicao['opcoes'], 'principal' => ['SP' => array_keys($fontes)]]]);

    return $pedido->fresh();
}

function ctlParte(array $dados, string $chave): array
{
    return collect($dados['espera']['partes'])->firstWhere('chave', $chave);
}

it('só a conta que pediu abre a página e os comprovantes', function () {
    $pedido = crePedido();
    ctlProva($pedido, 'cndt');
    $rotas = ["/app/relatorios/{$pedido->id}/resultado", "/app/relatorios/{$pedido->id}/comprovante/cndt"];
    foreach ($rotas as $rota) {
        $this->get($rota)->assertRedirect();
    }
    foreach ($rotas as $rota) {
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get($rota)->assertNotFound();
        $this->actingAs($pedido->user)->get($rota)->assertOk();
    }
});

it('pedido que não é Conhecer não tem esta página', function () {
    config()->set('relatorios.liberado_para', 'todos');
    $pedido = crePedido();
    ctlProva($pedido, 'cndt');
    $pedido->update(['composicao' => array_replace($pedido->composicao, ['opcoes' => []])]);

    $this->actingAs($pedido->user)->get("/app/relatorios/{$pedido->id}/resultado")->assertNotFound();
    $this->actingAs($pedido->user)->get("/app/relatorios/{$pedido->id}/comprovante/cndt")->assertNotFound();
});

it('quem perdeu o acesso continua abrindo o que pagou, sem poder pedir outro', function () {
    $pedido = crePedido();
    Storage::disk('local')->put('relatorios/x.pdf', '%PDF-1.4');
    $pedido->update(['arquivo_path' => 'relatorios/x.pdf']);
    $pedido->user->update(['is_admin' => false]);

    $this->actingAs($pedido->user->fresh())->get("/app/relatorios/{$pedido->id}/resultado")->assertOk()->assertSee('Conhecer Empresa');
    $this->get("/app/relatorios/{$pedido->id}/baixar")->assertOk();
    $this->postJson('/app/relatorios', ['tipo' => 'conhecer', 'relacao' => 'cliente', 'documento' => '00000000000191',
        'finalidade' => 'Cliente novo da empresa', 'preco_confirmado' => 39])->assertForbidden();
});

it('Meus Pedidos leva ao resultado mesmo com o portão fechado', function () {
    config()->set('relatorios.liberado_para', 'todos');
    $pedido = crePedido();

    $this->actingAs($pedido->user)->get('/app/relatorios/historico?estudio=1')->assertOk()
        ->assertSee("/app/relatorios/{$pedido->id}/resultado?estudio=1", false)->assertDontSee('data-conhecer="PJ"', false);
});

it('comprovante só da fonte do pedido, que respondeu e tem arquivo da conta', function () {
    $pedido = crePedido('PJ', ['cadin_nacional' => null, '_fontes_erro' => ['cadin_nacional' => ['origem' => 'provedor', 'status' => 'erro']]]);
    ctlProva($pedido, 'cndt');
    ctlProva($pedido, 'cnib_consulta');
    ctlProva($pedido, 'ceis', 'comprovantes/'.($pedido->user_id + 1).'/ceis.pdf');
    $ver = fn (string $fonte) => $this->actingAs($pedido->user)->get("/app/relatorios/{$pedido->id}/comprovante/{$fonte}");

    $resposta = $ver('cndt')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($resposta->headers->get('Cache-Control'))->toContain('no-store')->and($resposta->headers->get('Content-Disposition'))->not->toContain('comprovantes/')
        ->and($resposta->getContent())->toStartWith('%PDF');
    // Fora do pedido, sem arquivo, arquivo de outra conta e fonte que não respondeu.
    foreach (['cnib_consulta', 'cnep', 'ceis', 'cadin_nacional', 'nao_existe'] as $fonte) {
        $ver($fonte)->assertNotFound();
    }
    $pedido->update(['status' => 'processando']);
    $ver('cndt')->assertNotFound();
});

it('a tela diz quais fontes têm comprovante e nunca o caminho do arquivo', function () {
    $pedido = crePedido();
    ctlProva($pedido, 'cndt');
    $pedido->update(['arquivo_path' => 'relatorios/'.$pedido->user_id.'/segredo.pdf', 'erro' => 'SQLSTATE interno']);
    $html = $this->actingAs($pedido->user)->get("/app/relatorios/{$pedido->id}/resultado")->assertOk()->getContent();
    $dados = ctlDados($pedido);
    $fontes = array_column($dados['resultado']['fontes'], 'comprovante_url', 'chave');

    expect($fontes['cndt'])->toBe("/app/relatorios/{$pedido->id}/comprovante/cndt")->and($fontes['cnep'])->toBeNull()
        ->and($dados['pdf']['baixar'])->toBe("/app/relatorios/{$pedido->id}/baixar");
    foreach ([$html, json_encode($dados, JSON_UNESCAPED_SLASHES)] as $saida) {
        expect(str_replace('\/', '/', $saida))->not->toContain('comprovantes/'.$pedido->user_id)->not->toContain('segredo.pdf')->not->toContain('SQLSTATE')
            ->not->toContain('comprovante_arquivo');
    }
});

it('o resultado da tela é o mesmo do motor, com a fonte de cada achado', function (string $tipo) {
    $pedido = crePedido($tipo, ['tjsp_esaj_primeiro_grau' => ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1, 'registros' => [
        ['processo' => '1000001-11.2024.8.26.0100', 'classe' => 'Execução de Título Extrajudicial', 'distribuicao' => '05/02/2024']]]],
        $tipo === 'PF' ? [] : ['listas_socios' => ['achados' => [['nome' => 'MARIA SOUZA', 'lista' => 'pep', 'dados' => ['nome' => 'MARIA SOUZA', 'funcao' => 'Vereadora']]], 'sem_resposta' => [], 'nao_procurados' => []]]);
    $r = ctlDados($pedido)['resultado'];
    $motor = app(ResultadoConhecer::class)->montar($pedido);
    $achados = array_column($r['achados'], null, 'chave');

    expect($r['resposta'])->toBe($motor['resposta'])->and($r['totais'])->toBe($motor['totais'])->and($r['partes'])->toBe($motor['partes'])
        ->and($achados['tjsp_esaj_primeiro_grau:0'])->toMatchArray(['fonte' => 'tjsp_esaj_primeiro_grau', 'parte' => 'processos'])
        // Marca com arquivo vai por endereço: embutida, cada tribunal pesaria no resultado inteiro.
        ->and(array_filter($r['fontes'], fn ($f) => ! str_starts_with($f['marca'], 'data:image/svg') && ! is_file(public_path($f['marca']))))->toBe([])
        ->and(array_column($r['fontes'], 'marca', 'chave')['tjsp_esaj_primeiro_grau'])->toStartWith('/images/orgaos/');
    if ($tipo === 'PJ') {
        expect($achados['socio:0'])->toMatchArray(['fonte' => 'pep_cgu', 'parte' => 'integridade']);
    }
})->with(['PJ', 'PF']);

it('a pergunta acende só com a última resposta dela', function () {
    $limpo = ['status' => 'Negativa', 'nada_consta' => true];
    $d = ctlDados(ctlAndamento('principal', ['pgfn_devedores' => $limpo, 'cadin_nacional' => null, 'cndt' => null]));

    expect($d['estado'])->toBe('espera')->and($d['resultado'])->toBeNull()
        ->and(ctlParte($d, 'identidade'))->toMatchArray(['estado' => 'pronta', 'tom' => 'ok', 'feitas' => 1, 'total' => 1])
        ->and(ctlParte($d, 'dividas'))->toMatchArray(['estado' => 'lendo', 'tom' => null, 'resposta' => null, 'feitas' => 1, 'total' => 2])
        ->and(ctlParte($d, 'trabalhista'))->toMatchArray(['feitas' => 0, 'total' => 1])
        ->and(ctlParte($d, 'vinculos')['estado'])->toBe('fila')
        ->and($d['espera']['chegou'])->toMatchArray(['chave' => 'pgfn_devedores', 'rotulo' => 'Nada Consta', 'visual' => 'ok'])
        ->and($d['espera']['feitas'])->toBe(2);

    $d = ctlDados(ctlAndamento('principal', ['pgfn_devedores' => $limpo, 'cadin_nacional' => $limpo, 'cndt' => null]));
    expect(ctlParte($d, 'dividas'))->toMatchArray(['estado' => 'pronta', 'tom' => 'ok', 'resposta' => 'Nada Consta', 'feitas' => 2])
        ->and(ctlParte($d, 'trabalhista')['estado'])->toBe('lendo');

    // Sem o cadastro no lote, a primeira pergunta ainda não tem a resposta final.
    $d = ctlDados(ctlAndamento('principal', ['cndt' => null], [], false));
    expect(ctlParte($d, 'identidade'))->toMatchArray(['estado' => 'lendo', 'tom' => null, 'feitas' => 0]);
});

it('sócios e listas só ficam prontos quando a base local termina', function () {
    $limpo = ['status' => 'Negativa', 'nada_consta' => true];
    $d = ctlDados(ctlAndamento('montagem', ['ceis' => $limpo], ['processos' => []]));
    expect(ctlParte($d, 'integridade'))->toMatchArray(['estado' => 'lendo', 'feitas' => 1, 'total' => 4])
        ->and(ctlParte($d, 'vinculos')['estado'])->toBe('lendo');

    $modelo = crePedido()->composicao;
    $d = ctlDados(ctlAndamento('montagem', ['ceis' => $limpo], ['processos' => []] + array_intersect_key($modelo, ['listas' => 0, 'cadeia' => 0, 'listas_socios' => 0])));
    expect(ctlParte($d, 'integridade'))->toMatchArray(['estado' => 'pronta', 'feitas' => 4])
        ->and(ctlParte($d, 'vinculos'))->toMatchArray(['estado' => 'pronta', 'tom' => 'ok']);
});

it('pedido que falhou diz o motivo e o que voltou, sem texto interno', function (string $erro, string $motivo) {
    $pedido = crePedido();
    $pedido->update(['status' => 'falhou', 'erro' => $erro, 'estornado_em' => now()]);

    expect(ctlDados($pedido))->toMatchArray(['estado' => 'falhou', 'resultado' => null, 'falha' => ['motivo' => $motivo, 'devolvido' => 'R$ 39,00', 'isento' => false]]);
})->with([
    ['A Receita Federal não devolveu este CNPJ. Confira o número; o valor foi devolvido ao seu saldo.', 'A Receita Federal não encontrou este CNPJ. Confira o número.'],
    ['SQLSTATE[23505] duplicate key', 'Não conseguimos montar este relatório.'],
]);

it('sem a data de nascimento a página pede e o envio retoma o pedido', function () {
    Illuminate\Support\Facades\Bus::fake();
    $pedido = crePedido('PF');
    $pedido->update(['status' => 'aguardando_dados', 'etapa' => 'identificacao']);
    $d = ctlDados($pedido);

    expect($d['estado'])->toBe('nascimento')->and($d['nascimento']['aviso'])->toBe('A Receita Federal não confirmou a data de nascimento.');
    $this->actingAs($pedido->user)->postJson($d['nascimento']['url'], ['nascimento' => '1980-08-07'])->assertOk();
    expect(ctlDados($pedido->fresh())['estado'])->toBe('espera');
});

it('pedido antigo ou com dado que faltou abre sem quebrar', function () {
    $pedido = crePedido();
    $pedido->update(['composicao' => ['opcoes' => ['modelo' => 'conhecer']], 'dados_identificacao' => null, 'achados' => null]);
    expect(ctlDados($pedido)['estado'])->toBe('pronto');

    $this->mock(ResultadoConhecer::class, fn ($m) => $m->shouldReceive('montar')->andThrow(new RuntimeException('segredo')));
    $resposta = $this->actingAs($pedido->user)->get("/app/relatorios/{$pedido->id}/resultado")->assertOk()->assertDontSee('segredo');
    expect(ctlDados($pedido)['resultado'])->toBeNull();
});

it('nome com marcação entra na página como texto', function () {
    $pedido = crePedido('PJ', [], [], ['nome' => '</script><img src=x onerror=alert(1)>']);

    $this->actingAs($pedido->user)->get("/app/relatorios/{$pedido->id}/resultado")->assertOk()
        ->assertDontSee('<img src=x', false)->assertDontSee('</script><img', false);
});

it('o total da espera é o mesmo do resultado, com a fonte que estava fora do ar', function (string $etapa) {
    $pedido = crePedido('PJ', [], ['indisponiveis' => ['tcu_contas_irregulares', 'credito_score_pj']]);
    $total = ctlDados($pedido)['resultado']['totais']['total'];
    $pedido->update(['status' => 'processando', 'etapa' => $etapa]);

    expect(ctlDados($pedido->fresh())['espera']['total'])->toBe($total);
})->with(['processos', 'montagem']);

it('antes de a etapa gravar a lista, a espera já conta as fontes que ela vai pedir', function () {
    // Como a etapa grava: as fontes de processos e as que estavam fora do ar.
    $composicao = app(App\Services\Relatorios\Conhecer\ComposicaoConhecer::class);
    $pedido = crePedido('PJ', [], ['processos' => ['BR' => $composicao->processos('SP', 'PJ')], 'indisponiveis' => $composicao->indisponiveis()]);
    $total = ctlDados($pedido)['resultado']['totais']['total'];
    $pedido->update(['status' => 'processando', 'etapa' => 'principal', 'composicao' => array_diff_key($pedido->composicao, array_flip(['processos', 'indisponiveis', 'listas', 'listas_socios', 'cadeia']))]);

    expect(ctlDados($pedido->fresh())['espera']['total'])->toBe($total);
});

/** Brasil todo com os tribunais respondendo: `$prontos` já responderam, o resto ainda corre. */
function ctlBrasil(array $prontos): RelatorioPedido
{
    $limpo = ['status' => 'Negativa', 'nada_consta' => true];
    $tribunais = ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau', 'tjmg_pje_primeiro_grau', 'trf6_eproc_primeiro_grau'];
    $base = crePedido('PJ')->composicao;
    $pedido = ctlAndamento('processos', array_fill_keys(CRE_FONTES['PJ'], $limpo) + $prontos + array_fill_keys($tribunais, null),
        ['principal' => ['SP' => CRE_FONTES['PJ']], 'processos' => ['BR' => $tribunais]] + array_intersect_key($base, array_flip(['listas', 'listas_socios', 'cadeia', 'listas_versoes'])));
    $pedido->update(['lotes' => $pedido->lotes + ['processos' => $pedido->lotesDa('principal')]]);

    return $pedido->fresh();
}

function ctlPrevia(RelatorioPedido $pedido): array
{
    Cache::flush();

    return test()->actingAs($pedido->user)->getJson("/app/relatorios/{$pedido->id}/resultado?previa=1")->assertOk()->json();
}

it('conta tribunais, e um só conta quando todos os sistemas dele responderam', function () {
    $limpo = ['status' => 'Negativa', 'nada_consta' => true];
    $espera = ctlDados(ctlBrasil(['tjsp_esaj_primeiro_grau' => $limpo, 'tjmg_pje_primeiro_grau' => $limpo]))['espera'];

    expect($espera['tribunais'])->toBe(['feitas' => 1, 'total' => 3])->and($espera['previa'])->toBeTrue()->and($espera)->not->toHaveKey('respondidas')
        ->and(ctlParte(['espera' => $espera], 'processos'))->toMatchArray(['feitas' => 1, 'total' => 3])
        ->and(ctlParte(['espera' => $espera], 'processos')['resposta'] ?? '')->not->toContain('Nada', 'Nenhum');
});

it('a prévia mostra o que já saiu e nunca diz que não há processo', function () {
    $limpo = ['status' => 'Negativa', 'nada_consta' => true];
    $pedido = ctlBrasil(['tjsp_esaj_primeiro_grau' => $limpo, 'tjmg_pje_primeiro_grau' => $limpo]);
    ctlProva($pedido, 'cndt');
    $d = ctlPrevia($pedido);

    expect($d['estado'])->toBe('espera')->and($d['pdf'])->toBeNull()
        ->and($d['resultado']['resposta']['rotulo'])->toBe('Ainda Procurando Processos')
        ->and(collect($d['resultado']['partes'])->firstWhere('chave', 'processos'))->toMatchArray(['tom' => 'sem', 'resposta' => 'Procurando, 1 de 3'])
        ->and(collect($d['resultado']['partes'])->firstWhere('chave', 'dividas')['tom'])->toBe('ok')
        ->and(array_filter(array_column($d['resultado']['fontes'], 'comprovante_url')))->toBe([])
        ->and(ctlDados($pedido)['resultado'])->toBeNull();
});

it('a prévia com o primeiro tribunal ainda respondendo não quebra nem acusa falta', function () {
    $r = ctlPrevia(ctlBrasil([]))['resultado'];

    expect($r['resposta']['rotulo'])->toBe('Ainda Procurando Processos')
        ->and(collect($r['partes'])->firstWhere('chave', 'processos')['resposta'])->toBe('Procurando, 0 de 3');
});

it('achado grave aparece na prévia, com os tribunais ainda respondendo', function () {
    $pedido = ctlBrasil([]);
    $linha = ConsultaResultado::whereIn('consulta_lote_id', $pedido->todosLotes())->first();
    $linha->update(['resultado_dados' => ['situacao_cadastral' => 'BAIXADA'] + $linha->resultado_dados]);
    $pedido->update(['dados_identificacao' => ['situacao' => 'BAIXADA'] + $pedido->dados_identificacao]);

    expect(ctlPrevia($pedido->fresh())['resultado']['resposta']['rotulo'])->toBe('Restrição Encontrada');
});

it('antes de os tribunais começarem não há prévia', function () {
    $d = ctlPrevia(ctlAndamento('principal', ['cndt' => null]));

    expect($d['resultado'])->toBeNull()->and($d['espera']['previa'])->toBeFalse();
});

it('a espera diz que está demorando só depois de uma hora de trabalho', function () {
    $pedido = ctlAndamento('principal', ['cndt' => null]);
    expect(ctlDados($pedido)['espera']['demora'])->toBeFalse();
    $pedido->forceFill(['created_at' => now()->subMinutes(61)])->save();
    expect(ctlDados($pedido)['espera']['demora'])->toBeTrue();
    // O tempo em que o pedido esperou a data de nascimento não conta.
    $pedido->update(['etapa_iniciada_em' => now(), 'dados_identificacao' => ['nascimento_informado' => true] + (array) $pedido->dados_identificacao]);
    expect(ctlDados($pedido)['espera']['demora'])->toBeFalse();
});

it('a espera lê os lotes uma vez e o cache dura mais que o intervalo da tela', function () {
    $pedido = ctlAndamento('principal', ['cndt' => null]);
    Cache::flush();
    $leituras = 0;
    Illuminate\Support\Facades\DB::listen(function ($q) use (&$leituras) {
        $leituras += (int) str_contains($q->sql, 'from "consulta_resultados"');
    });
    $ver = fn () => $this->actingAs($pedido->user)->getJson("/app/relatorios/{$pedido->id}/resultado")->assertOk();
    $ver();
    // Duas da trilha, comum a todos os relatórios, e uma da tela.
    expect($leituras)->toBe(3);
    $this->travel(4)->seconds();
    $ver();
    expect($leituras)->toBe(3);
});

it('abre na gaveta o mesmo processo do relatório, com o mesmo lado e sem CPF de terceiro', function () {
    $pedido = crePedido('PJ', ['tjsp_esaj_primeiro_grau' => ['status' => 'Positiva', 'nada_consta' => false, 'registros' => [[
        'processo' => '0000001-11.2026.8.26.0100', 'classe' => 'Execução de Título Extrajudicial', 'valor' => 'R$ 1.500,00',
        'assunto' => 'Cheque de 529.982.247-25', 'partes' => 'Exequente: EMPRESA IMAGINARIA; Executado: ALFA COMERCIO LTDA',
    ]]], 'tcu_cnp' => ['status' => 'Positiva', 'nada_consta' => false, 'registros' => [['processo' => '001.002/2026-0']]]]);
    $carteira = App\Models\Processo::create(['user_id' => $pedido->user_id, 'numero_cnj' => '00000011120268260100', 'monitorado' => true]);
    $dados = ctlDados($pedido);
    $achados = collect($dados['resultado']['achados']);
    $achado = $achados->firstWhere('processo', true);

    expect($achados->where('processo', true))->toHaveCount(1)->and($achado['lado'])->toBe('cobrada');
    $resposta = $this->getJson($dados['gaveta_processo'].'?chave='.urlencode($achado['chave']))->assertOk()
        ->assertJsonPath('item.lado', 're')->assertJsonPath('item.cnj', '00000011120268260100')
        ->assertJsonPath('item.valor', 1500)->assertJsonPath('item.contrapartes', ['EMPRESA IMAGINARIA'])
        ->assertJsonPath('item.carteira.id', $carteira->id)->assertJsonPath('item.url', null)
        ->assertJsonPath('acompanhamento', null)->assertDontSee('529.982.247-25');
    expect($resposta->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    foreach (['tcu_cnp', 'nada', ''] as $chave) {
        $this->getJson($dados['gaveta_processo'].'?chave='.$chave)->assertNotFound();
    }
    // O PDF lê o motor direto: o campo da tela não chega a ele.
    expect(json_encode(app(ResultadoConhecer::class)->montar($pedido)['achados']))->not->toContain('"processo":true');

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->getJson($dados['gaveta_processo'].'?chave='.urlencode($achado['chave']))->assertNotFound();
});

it('sem acesso a Processos o relatório continua com a gaveta antiga', function () {
    $pedido = crePedido('PJ', ['tjsp_esaj_primeiro_grau' => ['status' => 'Positiva', 'nada_consta' => false,
        'registros' => [['processo' => '0000001-11.2026.8.26.0100', 'classe' => 'Monitória']]]]);
    $pedido->user->update(['is_admin' => false]);
    $pedido = $pedido->fresh();
    $dados = ctlDados($pedido);

    expect($dados)->not->toHaveKey('gaveta_processo')
        ->and(array_filter(array_column($dados['resultado']['achados'], 'processo')))->toBe([]);
    $this->getJson("/app/relatorios/{$pedido->id}/gaveta-processo?chave=x")->assertForbidden();
});
