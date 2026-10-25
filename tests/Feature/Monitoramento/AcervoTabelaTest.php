<?php

use App\Jobs\VarrerProcessosJob;
use App\Models\Cliente;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\ProcessoPasta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * Lista do acervo em tabela (2026-10-25): uma linha por processo, faixas de recência clicáveis e
 * avisos ditos uma vez no topo em vez de repetidos em cada processo.
 *
 * Spec: docs/produtos/monitoramento-processos/acervo-por-cliente.md#lista-em-tabela--25102026
 */
beforeEach(function () {
    gratuitoPorVerificacao();
    Bus::fake([VarrerProcessosJob::class]);
    $this->user = User::factory()->create();
});

function tabelaAcervoProcesso(User $user, string $numero, array $extra = []): Processo
{
    return Processo::create($extra + [
        'user_id' => $user->id,
        'numero_cnj' => $numero,
        'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => Processo::tribunalDoNumero($numero),
        'monitorado' => true,
    ]);
}

function tabelaAcervoMov(Processo $p, string $texto, int $diasAtras, string $tier = ProcessoMovimentacao::TIER_RELEVANTE): void
{
    $data = now('America/Sao_Paulo')->subDays($diasAtras)->toDateString();
    ProcessoMovimentacao::create([
        'processo_id' => $p->id,
        'data' => $data,
        'texto' => $texto,
        'hash' => ProcessoMovimentacao::hashDe($data, $texto.$p->id),
        'tier' => $tier,
        'detectada_em' => now()->subDays(400),
    ]);
}

test('a lista é uma tabela com texto limpo e etiqueta do tipo', function () {
    $p = tabelaAcervoProcesso($this->user, '10083157920198260019', [
        'classe' => '[CÍVEL] EXECUÇÃO FISCAL (1116)',
        'assunto' => 'DIREITO TRIBUTÁRIO (14) - Impostos (5916) - ICMS/ Imposto sobre Circulação de Mercadorias (5946',
    ]);
    tabelaAcervoMov($p, 'Conclusos para decisão', 3);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('class="acervo-tabela', false)
        ->assertDontSee('processo-previa__vinculo', false)
        ->assertSee('Execução Fiscal')
        ->assertSee('· ICMS', false)
        ->assertDontSee('>[CÍVEL] EXECUÇÃO FISCAL', false)
        ->assertSee('acervo-tag--ambar', false)
        ->assertSee('Aguardando decisão')
        ->assertSee('há 3 dias')
        ->assertSee('data-copiar-cnj="'.$p->numero_formatado.'"', false)
        // Todos monitorados: dito uma vez no topo, em vez do selo em cada cartão.
        ->assertSee('Todos monitorados')
        // Densidade não existe mais na lista.
        ->assertDontSee('aria-label="Densidade da lista"', false);
});

test('faixas de recência contam o recorte e filtram pela data da linha', function () {
    $recente = tabelaAcervoProcesso($this->user, '10083157920198260019');
    tabelaAcervoMov($recente, 'Juntada de petição', 5);
    $meses = tabelaAcervoProcesso($this->user, '50012345620208130024');
    tabelaAcervoMov($meses, 'Juntada de petição', 90);
    // Ruído recente NÃO tira o processo de "parado": a linha mostra o ato relevante, de 300 dias.
    $parado = tabelaAcervoProcesso($this->user, '00012345620208260100');
    tabelaAcervoMov($parado, 'Decisão interlocutória', 300);
    tabelaAcervoMov($parado, 'Certidão de não consulta ao teor da informação', 2, ProcessoMovimentacao::TIER_RUIDO);
    $sem = tabelaAcervoProcesso($this->user, '00098765420208260100');

    $html = $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')->assertOk()->getContent();
    expect($html)->toContain('Todos <strong>4</strong>')
        ->toContain('Mexeram em 30 dias <strong>1</strong>')
        ->toContain('1 a 6 meses <strong>1</strong>')
        ->toContain('Parados há mais de 6 meses <strong>1</strong>')
        ->toContain('Sem movimentação <strong>1</strong>');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&recencia=parado')
        ->assertOk()
        ->assertSee($parado->numero_formatado)
        ->assertDontSee($recente->numero_formatado)
        ->assertDontSee($meses->numero_formatado)
        ->assertDontSee($sem->numero_formatado)
        // As outras pílulas continuam contando o recorte inteiro.
        ->assertSee('Mexeram em 30 dias <strong>1</strong>', false)
        ->assertSee('name="recencia" value="parado"', false);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&recencia=sem')
        ->assertOk()
        ->assertSee($sem->numero_formatado)
        ->assertDontSee($parado->numero_formatado);

    // Valor desconhecido não filtra.
    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&recencia=xyz')
        ->assertOk()
        ->assertSee($recente->numero_formatado)
        ->assertSee($parado->numero_formatado);
});

test('sem cliente vira um aviso só, com vínculo em lote do recorte', function () {
    $pasta = ProcessoPasta::paraNome($this->user->id, 'Lista colada', null);
    $a = tabelaAcervoProcesso($this->user, '10083157920198260019');
    $b = tabelaAcervoProcesso($this->user, '50012345620208130024');
    $fora = tabelaAcervoProcesso($this->user, '00012345620208260100');
    $pasta->processos()->attach([$a->id, $b->id]);

    $html = $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&pasta='.$pasta->id)
        ->assertOk()
        ->assertSee('Nenhum tem cliente vinculado')
        ->assertDontSee('Sem cliente vinculado</span>', false)
        ->getContent();

    preg_match('/data-vincular-recorte="([^"]+)"/', $html, $m);
    $recorte = json_decode(html_entity_decode($m[1]), true);
    expect($recorte)->toMatchArray(['grupo' => 'sem-cliente', 'pasta' => $pasta->id])
        ->and(substr_count($html, 'data-vincular-parte='))->toBe(2);

    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'tipo_pessoa' => 'PJ',
        'documento' => '02558157000162', 'nome' => 'Cliente da lista',
    ]);
    $this->actingAs($this->user)->postJson('/app/processos/vincular-parte', [
        'recorte' => $recorte,
        'cliente_id' => $cliente->id,
    ])->assertOk()->assertJson(['ok' => true, 'vinculados' => 2]);

    expect($a->fresh()->cliente_id)->toBe($cliente->id)
        ->and($b->fresh()->cliente_id)->toBe($cliente->id)
        ->and($fora->fresh()->cliente_id)->toBeNull();
});

test('não monitorado mantém seleção, preço de monitorar e a contagem no topo', function () {
    $p = tabelaAcervoProcesso($this->user, '10083157920198260019', ['monitorado' => false]);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('data-selecionar-processo="'.$p->numero_cnj.'"', false)
        ->assertSee('data-monitorar="'.$p->numero_cnj.'"', false)
        ->assertSee('id="check-todos-processos"', false)
        ->assertSee('1 sem monitoramento');
});

test('modo por cliente continua sem a tabela', function () {
    tabelaAcervoProcesso($this->user, '10083157920198260019');

    $this->actingAs($this->user)->get('/app/processos/acervo')
        ->assertOk()
        ->assertDontSee('class="acervo-tabela', false)
        ->assertDontSee('acervo-faixas', false);
});

// ── Por cliente (2026-10-25) ─────────────────────────────────────────────────

function tabelaAcervoCliente(User $user, string $nome, string $documento): Cliente
{
    return Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => $documento, 'razao_social' => $nome]);
}

test('carteira ordena por quem mexeu por ultimo, com sem cliente no fim', function () {
    $antigo = tabelaAcervoCliente($this->user, 'Antiga Comércio Ltda', '02558157000162');
    $recente = tabelaAcervoCliente($this->user, 'Recente Indústria S/A', '11222333000181');
    $p1 = tabelaAcervoProcesso($this->user, '10083157920198260019', ['cliente_id' => $antigo->id]);
    tabelaAcervoMov($p1, 'Juntada de petição', 300);
    $p2 = tabelaAcervoProcesso($this->user, '50012345620208130024', ['cliente_id' => $recente->id, 'tribunal' => '8.13']);
    tabelaAcervoMov($p2, 'Conclusos para decisão', 3);
    $orfao = tabelaAcervoProcesso($this->user, '00012345620208260100');
    tabelaAcervoMov($orfao, 'Publicação expedida', 1);

    $grupos = $this->actingAs($this->user)->get('/app/processos/acervo')->assertOk()->viewData('grupos');

    expect(array_column($grupos, 'nome'))->toBe(['Recente Indústria S/A', 'Antiga Comércio Ltda', 'Sem cliente vinculado'])
        ->and($grupos[0])->toMatchArray(['recentes' => 1, 'tribunais' => ['TJMG']])
        ->and($grupos[0]['ultima']['tipo']['rotulo'])->toBe('Aguardando decisão')
        ->and($grupos[1]['recentes'])->toBe(0);

    $this->actingAs($this->user)->get('/app/processos/acervo')
        ->assertSee('class="acervo-carteira__linha', false)
        ->assertSee('parado há 10 meses')
        ->assertSee('data-vincular-recorte', false);
});

test('grupo do cliente mostra a outra parte e o papel do cliente', function () {
    $cliente = tabelaAcervoCliente($this->user, 'Bunge Alimentos S.A.', '84046101000193');
    $p = tabelaAcervoProcesso($this->user, '10083157920198260019', [
        'cliente_id' => $cliente->id,
        'polos' => ['exeqte' => 'ESTADO DE MATO GROSSO DO SUL', 'exectdo' => 'BUNGE ALIMENTOS S/A Advogado: Fulano de Tal'],
    ]);
    tabelaAcervoMov($p, 'Conclusos para decisão', 3);
    $semPolos = tabelaAcervoProcesso($this->user, '50012345620208130024', ['cliente_id' => $cliente->id]);
    tabelaAcervoMov($semPolos, 'Juntada de petição', 400);

    $this->actingAs($this->user)->get('/app/processos/grupo?alvo=cliente:'.$cliente->id)
        ->assertOk()
        ->assertSee('>Contra<', false)
        ->assertSee('Estado de Mato Grosso do Sul')
        ->assertSee('o cliente é executado')
        ->assertDontSee('Fulano de Tal')
        // Sem polos não repete o próprio cliente na coluna.
        ->assertDontSee('>Bunge Alimentos S.A.</span>', false)
        ->assertSee('Mexeram em 30 dias <strong>1</strong>', false)
        ->assertSee('Parados há mais de 6 meses <strong>1</strong>', false);

    $this->actingAs($this->user)->get('/app/processos/grupo?alvo=cliente:'.$cliente->id.'&recencia=parado')
        ->assertOk()
        ->assertSee($semPolos->numero_formatado)
        ->assertDontSee($p->numero_formatado);
});

test('buscar em todo o acervo abre fechado e diz os filtros ativos no resumo', function () {
    tabelaAcervoProcesso($this->user, '10083157920198260019');

    $html = $this->actingAs($this->user)->get('/app/processos/acervo?filtro=monitorados&grau=1')->assertOk()->getContent();
    expect($html)->toContain('<details class="acervo-busca-geral mb-4">', '2 filtros: Só monitorados · 1º grau')
        ->not->toContain('<details class="acervo-busca-geral mb-4" open');

    $this->actingAs($this->user)->get('/app/processos/acervo')->assertOk()
        ->assertSee('cliente, parte, número, classe ou assunto')
        ->assertDontSee('acervo-busca-geral__ativos', false);
});
