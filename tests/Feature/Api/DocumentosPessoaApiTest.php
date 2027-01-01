<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\DocumentosPessoaApi;
use App\Services\Consultas\FonteRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/* Consultas avulsas de pessoa para parceiro isento (docs/plataforma/api/relatorios.md, "Consultas avulsas de pessoa").
 * Nenhuma chamada paga: a disponibilidade e o preço saem de um catálogo falso; o registro de fontes é o de verdade. */

/** Todas as chaves que as 6 consultas podem pedir, em qualquer estado. */
function chavesPessoaTodas(): array
{
    $tj = (array) config('relatorios.tj');
    $chaves = ['cndt', 'certidao_trf', 'cnd_federal', 'cadastro_quod', ...(array) config('relatorios.composicao.protestos'), ...config('relatorios.composicao.dividas.PJ'), ...config('relatorios.composicao.sancoes.PJ')];
    foreach ($tj as $uf) {
        $chaves = [...$chaves, ...(array) ($uf['processos'] ?? []), ...(array) ($uf['certidoes']['civel'] ?? [])];
    }
    foreach ((array) config('relatorios.trf_processos') as $lista) {
        $chaves = [...$chaves, ...(array) $lista];
    }

    return array_values(array_unique($chaves));
}

/** Catálogo falso: o que está no ar, o preço do Gratuito (4,90; processos 3,90) e o custo (1,00). */
function catalogoPessoa(?array $disponiveis = null, array $precos = []): void
{
    $disponiveis ??= chavesPessoaTodas();
    // O CPF de cada fonte com ramo PF abre por env em produção; aqui, o das fontes no ar.
    config(['advocacia.fontes_pf_liberadas' => $disponiveis]);
    $processos = array_merge(...array_map(fn ($uf) => (array) ($uf['processos'] ?? []), array_values((array) config('relatorios.tj'))),
        ...array_values((array) config('relatorios.trf_processos')));
    $cat = Mockery::mock(CatalogoFontesAvulsas::class, [app(FonteRegistry::class)])->makePartial();
    $cat->shouldReceive('chavesDisponiveis')->andReturn($disponiveis);
    $cat->shouldReceive('precoGratuitoDe')->andReturnUsing(fn (string $c) => $precos[$c] ?? (in_array($c, $processos, true) ? 3.90 : 4.90));
    $cat->shouldReceive('custoDe')->andReturn(1.00);
    app()->instance(CatalogoFontesAvulsas::class, $cat);
}

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    catalogoPessoa();
});

it('cada consulta monta as chaves do estado e do tipo', function () {
    // Processos é a busca nacional (13/12/2026): o teste dela fica abaixo, com as fontes da busca.
    $api = app(DocumentosPessoaApi::class);

    expect($api->chaves('certidao-trabalhista', 'PJ', 'SP'))->toBe(['cndt'])
        ->and($api->chaves('certidao-justica-federal', 'PF', 'SP'))->toBe(['certidao_trf'])
        ->and($api->chaves('certidao-justica-federal', 'PF', ''))->toBe(['certidao_trf'])
        ->and($api->chaves('protestos', 'PF', 'SP'))->toBe(['protestos'])
        ->and($api->chaves('debitos-federais', 'PJ', 'SP'))->toBe(['cnd_federal'])
        ->and(DocumentosPessoaApi::DOCS)->toBe(['certidao-trabalhista', 'certidao-civel-tj', 'certidao-justica-federal', 'protestos', 'debitos-federais', 'dividas', 'sancoes', 'processos', 'endereco-recente', 'contatos-enderecos', 'endereco-completo', 'cpf-pelo-nome', 'empresas-socio', 'ambiental', 'trabalho-escravo', 'terras-sigef', 'score-negativacoes', 'renda-estimada'])
        ->and($api->chaves('endereco-recente', 'PF', ''))->toBe(['cadastro_quod'])->and($api->chaves('endereco-recente', 'PJ', ''))->toBe(['cadastro_quod'])
        ->and(DocumentosPessoaApi::ehPessoa('protestos'))->toBeTrue()
        ->and(DocumentosPessoaApi::ehPessoa('matricula'))->toBeFalse();
});

it('rural por pessoa: ambiental, trabalho escravo e terras do SIGEF, nacionais e só com a fonte no ar', function () {
    // 25/12/2026: só caminho nosso. Os débitos do Ibama (revenda) entram quando estiverem no ar.
    catalogoPessoa([...chavesPessoaTodas(), 'ambiental_documento', 'sit_trabalho_escravo', 'sigef_parcelas'], ['ambiental_documento' => 2.99, 'sit_trabalho_escravo' => 2.99, 'sigef_parcelas' => 2.99]);
    $api = app(DocumentosPessoaApi::class);

    foreach (['PF', 'PJ'] as $tipo) {
        expect($api->chaves('ambiental', $tipo, ''))->toBe(['ambiental_documento'])
            ->and($api->chaves('trabalho-escravo', $tipo, ''))->toBe(['sit_trabalho_escravo'])
            ->and($api->chaves('terras-sigef', $tipo, ''))->toBe(['sigef_parcelas']);
    }
    expect(DocumentosPessoaApi::semEstado('ambiental'))->toBeTrue()
        ->and(DocumentosPessoaApi::semEstado('trabalho-escravo'))->toBeTrue()
        ->and(DocumentosPessoaApi::semEstado('terras-sigef'))->toBeTrue()
        ->and($api->preco(['ambiental_documento'], 'ambiental')['total'])->toBe(2.99);

    catalogoPessoa([...chavesPessoaTodas(), 'ambiental_documento', 'ibama_debitos']);
    expect(app(DocumentosPessoaApi::class)->chaves('ambiental', 'PJ', ''))->toBe(['ambiental_documento', 'ibama_debitos'])
        ->and(app(DocumentosPessoaApi::class)->chaves('terras-sigef', 'PJ', ''))->toBe([]);
});

it('protestos é só a consulta com datas: preço único, e sem ela no ar não vende', function () {
    // Felipe, 13/12/2026: o resumo (sem datas) não entra nem de reserva; o preço já paga a consulta com datas.
    catalogoPessoa(null);
    expect(app(DocumentosPessoaApi::class)->chaves('protestos', 'PF', 'SP'))->toBe(['protestos']);

    catalogoPessoa(array_values(array_diff(chavesPessoaTodas(), ['protestos'])));
    expect(app(DocumentosPessoaApi::class)->chaves('protestos', 'PF', 'SP'))->toBe([]);
});

it('cível do TJ no CPF só entra quando sai com nome e nascimento', function () {
    $civel = (array) config('relatorios.tj.MG.certidoes.civel');
    $chave = $civel[0];
    config(["advocacia.requisitos_alvo.{$chave}" => [], "advocacia.requisitos_pf.{$chave}" => ['birthdate'], "advocacia.requisitos_pf_alternativos.{$chave}" => []]);
    expect(app(DocumentosPessoaApi::class)->chaves('certidao-civel-tj', 'PF', 'MG'))->toContain($chave);

    config(["advocacia.requisitos_pf.{$chave}" => ['nome_mae']]);
    $api = app(DocumentosPessoaApi::class);
    expect($api->chaves('certidao-civel-tj', 'PF', 'MG'))->not->toContain($chave)
        ->and($api->chaves('certidao-civel-tj', 'PJ', 'MG'))->toContain($chave);
});

it('preço é a soma do Gratuito, sem cartório, com piso no custo', function () {
    $p = app(DocumentosPessoaApi::class)->preco(['a', 'b', 'c', 'd']);

    expect($p['total'])->toBe(19.6)->and($p['taxa'])->toBe(19.6)->and($p['nosso'])->toBe(19.6)->and($p['desconto_sobre'])->toBe(19.6)
        ->and($p['emolumento'])->toBe(0.0)->and($p['execucao'])->toBe(0.0)->and($p['piso'])->toBe(4.0)
        ->and($p['por_chave'])->toBe(['a' => 4.9, 'b' => 4.9, 'c' => 4.9, 'd' => 4.9]);
});

it('o mapa lê as fontes no ar uma vez, e fora dele a leitura é sempre nova', function () {
    $leituras = 0;
    $noAr = chavesPessoaTodas();
    // Catálogo próprio: no do `beforeEach` a expectativa antiga responderia primeiro.
    $cat = Mockery::mock(CatalogoFontesAvulsas::class, [app(FonteRegistry::class)])->makePartial();
    app()->instance(CatalogoFontesAvulsas::class, $cat);
    $cat->shouldReceive('precoGratuitoDe')->andReturn(4.90);
    $cat->shouldReceive('chavesDisponiveis')->andReturnUsing(function () use (&$leituras, &$noAr) {
        $leituras++;

        return $noAr;
    });
    $api = app(DocumentosPessoaApi::class);
    $api->mapa();
    // Uma do mapa, e as das composições que ele usa, que guardam a delas.
    expect($leituras)->toBeGreaterThan(0)->toBeLessThanOrEqual(5);

    $noAr = array_values(array_diff($noAr, ['cndt']));
    expect($api->chaves('certidao-trabalhista', 'PF', 'SP'))->toBe([]);
});

it('o mapa publica o preço por estado e tipo, e null onde não vende', function () {
    $mapa = app(DocumentosPessoaApi::class)->mapa();
    expect(array_keys($mapa))->toBe(DocumentosPessoaApi::DOCS)
        ->and(array_keys($mapa['protestos']))->toBe(App\Services\Relatorios\ComposicaoEssencial::UFS)
        ->and($mapa['certidao-trabalhista']['SP'])->toBe(['PF' => 4.9, 'PJ' => 4.9]);

    catalogoPessoa(array_values(array_diff(chavesPessoaTodas(), ['cndt'])));
    expect(app(DocumentosPessoaApi::class)->mapa()['certidao-trabalhista']['SP'])->toBe(['PF' => null, 'PJ' => null]);
});

/* Rota: orçar, pedir, acompanhar e baixar. */

/** @return array{0: App\Models\Account, 1: App\Models\User, 2: string} */
function contaPessoaDoc(): array
{
    $owner = App\Models\User::factory()->create(['credits' => 0, 'name' => 'Parceira Fulana Beltrana']);
    $conta = app(App\Services\Accounts\AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();
    $texto = app(App\Services\Api\TokenApiService::class)->emitir($conta, $owner, 'Ficha', ['consultas:todas'])['texto'];
    config(['api.relatorios.contas' => [...config('api.relatorios.contas', []), $conta->id],
        'api.relatorios.isentas' => [...config('api.relatorios.isentas', []), $conta->id]]);

    return [$conta, $owner, $texto];
}

function hPessoaDoc(string $t): array
{
    return ['Authorization' => 'Bearer '.$t, 'Accept' => 'application/json'];
}

function corpoPessoaDoc(array $s = []): array
{
    return array_replace(['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'uf' => 'SP', 'nascimento' => '1980-05-10'], $s);
}

/** Lote de consulta de pessoa já aberto, com o que cada fonte deixou. */
function lotePessoaDoc(App\Models\User $owner, string $doc, array $porChave, array $blocos, array $metas, string $status = App\Models\ConsultaLote::STATUS_CONCLUIDO): App\Models\ConsultaLote
{
    $lote = App\Models\ConsultaLote::create(['user_id' => $owner->id, 'status' => $status, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'origem' => App\Models\ConsultaLote::ORIGEM_PARCEIRO, 'tab_id' => 'doc-ficha-'.random_int(1, 999999), 'fontes_selecionadas' => array_keys($porChave),
        'resultado_resumo' => ['documento_parceiro' => ['referencia' => 'ficha-p', 'doc' => $doc, 'pessoa' => true, 'chaves' => array_keys($porChave),
            'preco' => ['total' => round(array_sum($porChave), 2), 'por_chave' => $porChave]]]]);
    $cliente = App\Models\Cliente::create(['user_id' => $owner->id, 'tipo_pessoa' => 'PF', 'documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'ativo' => true]);
    App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'cliente_id' => $cliente->id, 'alvo_tipo' => 'cliente',
        'resultado_dados' => $blocos + ['_fontes_meta' => $metas], 'status' => App\Models\ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now()]);

    return $lote;
}

it('orça a consulta de pessoa pelo preço do Gratuito, sem cartório', function () {
    [, $owner, $t] = contaPessoaDoc();
    $this->postJson('/v1/orcamento/documento/certidao-trabalhista', corpoPessoaDoc(), hPessoaDoc($t))->assertOk()
        ->assertJsonPath('data.0.total', 4.9)->assertJsonPath('data.0.emolumento', 0.0)->assertJsonPath('data.0.piso', 1.0)
        ->assertJsonPath('data.0.liberado', true)->assertJsonPath('data.0.motivo', null);
    expect(App\Models\ConsultaLote::count())->toBe(0);
});

it('consulta sem fonte no ar para o tipo ou o estado não vende', function () {
    catalogoPessoa(array_values(array_diff(chavesPessoaTodas(), ['cndt'])));
    [, , $t] = contaPessoaDoc();
    $this->postJson('/v1/orcamento/documento/certidao-trabalhista', corpoPessoaDoc(), hPessoaDoc($t))->assertOk()
        ->assertJsonPath('data.0.liberado', false)->assertJsonPath('data.0.motivo', 'Esta consulta não está disponível para este CPF ou CNPJ neste estado.');
});

it('CPF sem nascimento é recusado quando a consulta pede, antes do Pix', function () {
    Bus::fake();
    config(['advocacia.requisitos_pf.cndt' => ['birthdate']]);
    [, , $t] = contaPessoaDoc();
    $semData = corpoPessoaDoc(['nascimento' => null]);

    $this->postJson('/v1/orcamento/documento/certidao-trabalhista', $semData, hPessoaDoc($t))->assertOk()
        ->assertJsonPath('data.0.liberado', false)->assertJsonPath('data.0.motivo', 'Informe a data de nascimento.');
    $this->postJson('/v1/documentos/certidao-trabalhista', $semData + ['referencia' => 'ficha-1', 'emolumento_max' => 0], hPessoaDoc($t))
        ->assertStatus(422)->assertJsonPath('errors.0', 'Informe a data de nascimento.');
    // CNPJ não tem nascimento: a mesma consulta segue.
    $this->postJson('/v1/orcamento/documento/certidao-trabalhista', corpoPessoaDoc(['documento' => '11222333000181', 'nascimento' => null]), hPessoaDoc($t))
        ->assertOk()->assertJsonPath('data.0.liberado', true);
    expect(App\Models\ConsultaLote::count())->toBe(0);
});

it('pede: lote a R$ 0, sem débito, com as chaves, o nascimento e o preço por chave', function () {
    Bus::fake();
    [, $owner, $t] = contaPessoaDoc();
    $protocolo = $this->postJson('/v1/documentos/certidao-trabalhista', corpoPessoaDoc(['referencia' => 'ficha-1', 'emolumento_max' => 0]), hPessoaDoc($t))
        ->assertStatus(202)->assertJsonPath('header.price', 0.0)->assertJsonPath('data.0.status', 'processando')->json('data.0.protocolo');

    $lote = App\Models\ConsultaLote::findOrFail((int) $protocolo);
    expect($lote->origem)->toBe(App\Models\ConsultaLote::ORIGEM_PARCEIRO)->and((float) $lote->creditos_cobrados)->toBe(0.0)
        ->and($lote->fontes_selecionadas)->toBe(['cndt'])
        ->and(data_get($lote->resultado_resumo, 'documento_parceiro.pessoa'))->toBeTrue()
        ->and(data_get($lote->resultado_resumo, 'documento_parceiro.doc'))->toBe('certidao-trabalhista')
        ->and((float) data_get($lote->resultado_resumo, 'documento_parceiro.preco.total'))->toBe(4.9)
        ->and((float) data_get($lote->resultado_resumo, 'documento_parceiro.preco.por_chave.cndt'))->toBe(4.9)
        ->and(app(App\Services\SaldoService::class)->getBalance($owner->fresh()))->toEqual(0.0);
    Bus::assertBatched(fn ($batch) => $batch->queue() === 'parceiro' && data_get($batch->jobs->first(), 'alvo.birthdate') === '1980-05-10'
        && data_get($batch->jobs->first(), 'alvo.uf') === 'SP' && data_get($batch->jobs->first(), 'alvo.cpf') === '11144477735');
});

it('mesma referência devolve o mesmo protocolo', function () {
    Bus::fake();
    [, , $t] = contaPessoaDoc();
    $corpo = corpoPessoaDoc(['referencia' => 'ficha-7', 'emolumento_max' => 0]);
    $a = $this->postJson('/v1/documentos/protestos', $corpo, hPessoaDoc($t))->assertStatus(202)->json('data.0.protocolo');
    $b = $this->postJson('/v1/documentos/protestos', $corpo, hPessoaDoc($t))->assertStatus(202)->json('data.0.protocolo');

    expect($b)->toBe($a)->and(App\Models\ConsultaLote::count())->toBe(1);
});

it('processando enquanto o lote não fechou', function () {
    [, $owner, $t] = contaPessoaDoc();
    $lote = lotePessoaDoc($owner, 'certidao-trabalhista', ['cndt' => 4.9], [], [], App\Models\ConsultaLote::STATUS_PROCESSANDO);

    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()
        ->assertJsonPath('data.0.status', 'processando')->assertJsonPath('data.0.documento_url', null)->assertJsonPath('data.0.devolvido', 0.0);
});

it('pronto parcial devolve a parte que falhou e entrega o PDF do lote, sem a conta parceira', function () {
    [, $owner, $t] = contaPessoaDoc();
    $lote = lotePessoaDoc($owner, 'processos', ['tjmg_eproc_primeiro_grau' => 3.9, 'trf6_eproc_processos' => 3.9],
        ['tjmg_eproc_primeiro_grau' => ['processos' => [], 'total' => 0]],
        ['tjmg_eproc_primeiro_grau' => ['status' => 'sucesso'], 'trf6_eproc_processos' => ['status' => 'fatal', 'billable' => false]]);

    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()
        ->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.devolvido', 3.9)->assertJsonPath('data.0.em_conferencia', false)
        ->assertJsonPath('data.0.documento_url', "/v1/documentos/{$lote->id}/arquivo");
    $pdf = $this->get('/v1/documentos/'.$lote->id.'/arquivo', hPessoaDoc($t))->assertOk()->streamedContent();
    expect($pdf)->toStartWith('%PDF-');

    $arquivo = tempnam(sys_get_temp_dir(), 'pessoa');
    file_put_contents($arquivo, $pdf);
    $texto = (string) shell_exec('pdftotext '.escapeshellarg($arquivo).' - 2>/dev/null');
    unlink($arquivo);
    expect($texto)->toContain('MARIA DA SILVA')->toContain('OficialData')->toContain('/v/lote-')
        ->not->toContain('Ficha do Imóvel')->not->toContain('Parceira Fulana Beltrana');
    // Gerado uma vez: a segunda leitura não refaz o PDF.
    expect(data_get($lote->fresh()->resultado_resumo, 'documento_parceiro.arquivo'))->toBe("comprovantes/{$owner->id}/consulta-pessoa-{$lote->id}.pdf");
});

it('pronto devolve resultado.pessoas com a pessoa e o tema de cada fonte (página Pessoas da Ficha)', function () {
    [, $owner, $t] = contaPessoaDoc();
    $lote = lotePessoaDoc($owner, 'processos', ['tjmg_eproc_primeiro_grau' => 3.9, 'trf6_eproc_processos' => 3.9],
        ['tjmg_eproc_primeiro_grau' => ['status' => 'Positiva', 'processos' => [['processo' => '50012345620268130024', 'classe' => 'Execução de Título Extrajudicial', 'distribuicao' => '03/03/2023']], 'total' => 1]],
        ['tjmg_eproc_primeiro_grau' => ['status' => 'sucesso'], 'trf6_eproc_processos' => ['status' => 'fatal', 'billable' => false]]);

    $pessoa = $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->json('data.0.resultado.pessoas.0');

    expect($pessoa)->toMatchArray(['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'tipo_pessoa' => 'PF', 'papel' => 'pessoa', 'origem' => 'informado'])
        ->and(collect($pessoa['fontes'])->map(fn ($f) => [$f['chave'], $f['tema']])->all())
        ->toEqualCanonicalizing([['tjmg_eproc_primeiro_grau', 'processos'], ['trf6_eproc_processos', 'processos']])
        ->and($pessoa['processos'][0])->toMatchArray(['numero' => '50012345620268130024', 'classe' => 'Execução de Título Extrajudicial']);
});

it('processando não traz resultado', function () {
    [, $owner, $t] = contaPessoaDoc();
    $lote = lotePessoaDoc($owner, 'certidao-trabalhista', ['cndt' => 4.9], [], [], App\Models\ConsultaLote::STATUS_PROCESSANDO);

    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.resultado', null);
});

it('certidão única entrega a própria certidão', function () {
    [, $owner, $t] = contaPessoaDoc();
    $caminho = "comprovantes/{$owner->id}/cndt.pdf";
    Storage::disk('local')->put($caminho, '%PDF-1.4 cndt');
    $lote = lotePessoaDoc($owner, 'certidao-trabalhista', ['cndt' => 4.9],
        ['cndt' => ['comprovante_arquivo' => $caminho, 'status_consulta' => 'NEGATIVA']], ['cndt' => ['status' => 'sucesso']]);

    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.devolvido', 0.0);
    expect($this->get('/v1/documentos/'.$lote->id.'/arquivo', hPessoaDoc($t))->assertOk()->streamedContent())->toBe('%PDF-1.4 cndt');
});

it('nada entregue devolve tudo, sem conferência e sem arquivo', function () {
    [, $owner, $t] = contaPessoaDoc();
    $lote = lotePessoaDoc($owner, 'processos', ['tjmg_eproc_primeiro_grau' => 3.9, 'trf6_eproc_processos' => 3.9], [],
        ['tjmg_eproc_primeiro_grau' => ['status' => 'fatal'], 'trf6_eproc_processos' => ['status' => 'fatal']]);

    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()
        ->assertJsonPath('data.0.status', 'falhou')->assertJsonPath('data.0.devolvido', 7.8)->assertJsonPath('data.0.em_conferencia', false)
        ->assertJsonPath('data.0.motivo', 'As fontes não responderam. O valor volta inteiro.');
    $this->get('/v1/documentos/'.$lote->id.'/arquivo', hPessoaDoc($t))->assertNotFound();
});

it('slug fora da lista dá 404 na rota', function () {
    [, , $t] = contaPessoaDoc();
    $this->postJson('/v1/orcamento/documento/certidao-qualquer', corpoPessoaDoc(), hPessoaDoc($t))->assertNotFound();
    $this->postJson('/v1/documentos/certidao-qualquer', corpoPessoaDoc(['referencia' => 'x', 'emolumento_max' => 0]), hPessoaDoc($t))->assertNotFound();
});

it('opcoes publica o preço de cada consulta de pessoa por estado e tipo', function () {
    catalogoPessoa(array_values(array_diff(chavesPessoaTodas(), ['cnd_federal'])));
    [, , $t] = contaPessoaDoc();
    $this->getJson('/v1/relatorios/opcoes', hPessoaDoc($t))->assertOk()
        ->assertJsonPath('data.0.consultas_pessoa.certidao-trabalhista.SP.PF', 4.9)
        ->assertJsonPath('data.0.consultas_pessoa.debitos-federais.SP.PJ', null)
        ->assertJsonPath('data.0.consultas_pessoa.protestos.MG.PJ', 4.9);
});

it('opcoes não cai se o mapa das consultas de pessoa falhar', function () {
    $pessoa = Mockery::mock(DocumentosPessoaApi::class);
    $pessoa->shouldReceive('mapa')->andThrow(new RuntimeException('catálogo fora'));
    app()->instance(DocumentosPessoaApi::class, $pessoa);
    [, , $t] = contaPessoaDoc();

    $this->getJson('/v1/relatorios/opcoes', hPessoaDoc($t))->assertOk()
        ->assertJsonPath('data.0.consultas_pessoa', [])->assertJsonStructure(['data' => [['cidades_iptu', 'escritura_ufs']]]);
});

/* Revisão final (13/12/2026): o que o motor da OficialData devolve não conta como entregue. */

it('certidão em duas etapas que falhou não conta como entregue: devolve e não entrega o recibo da etapa 1', function () {
    [, $owner, $t] = contaPessoaDoc();
    $recibo = "comprovantes/{$owner->id}/recibo-trf.pdf";
    Storage::disk('local')->put($recibo, '%PDF-1.4 recibo');
    // O bloco que `CertidaoPedidoService::falhar()` grava: etapa 1 foi `sucesso`, o pedido morreu depois.
    $lote = lotePessoaDoc($owner, 'certidao-justica-federal', ['certidao_trf' => 4.9],
        ['certidao_trf' => ['status_consulta' => 'INDISPONIVEL', 'comprovante_arquivo' => $recibo, 'mensagem' => 'O pedido não foi concluído e o valor já voltou integralmente para o seu saldo.']],
        ['certidao_trf' => ['status' => 'sucesso']]);
    App\Models\CertidaoPedido::create(['user_id' => $owner->id, 'consulta_lote_id' => $lote->id, 'tipo' => 'certidao_trf', 'estado' => App\Models\CertidaoPedido::FALHOU,
        'alvo_tipo' => 'cliente', 'alvo_documento' => '11144477735', 'erro' => 'prazo vencido', 'concluido_em' => now()]);

    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()
        ->assertJsonPath('data.0.status', 'falhou')->assertJsonPath('data.0.devolvido', 4.9)->assertJsonPath('data.0.documento_url', null);
});

it('recusa da origem (CJF), autorização pendente e fonte no livro de erros contam como não entregues', function () {
    [, $owner, $t] = contaPessoaDoc();
    $lote = lotePessoaDoc($owner, 'processos', ['tjmg_eproc_primeiro_grau' => 3.9, 'trf6_eproc_processos' => 3.9, 'certidao_trf' => 3.9, 'cndt' => 3.9],
        ['tjmg_eproc_primeiro_grau' => ['processos' => [], 'total' => 0],
            'trf6_eproc_processos' => ['status' => 'AUTORIZACAO_PENDENTE', 'mensagem' => 'Autorize uma vez o acesso'],
            'certidao_trf' => ['status' => 'INDETERMINADO', 'status_consulta' => 'INDISPONIVEL', 'mensagem' => 'Não foi possível gerar a certidão.'],
            'cndt' => ['status' => 'INDETERMINADO', 'mensagem' => 'parcial']],
        ['tjmg_eproc_primeiro_grau' => ['status' => 'sucesso'], 'trf6_eproc_processos' => ['status' => 'sucesso'], 'certidao_trf' => ['status' => 'sucesso'],
            'cndt' => ['status' => 'sucesso']]);
    $r = App\Models\ConsultaResultado::where('consulta_lote_id', $lote->id)->firstOrFail();
    $r->update(['resultado_dados' => array_merge((array) $r->resultado_dados, ['_fontes_erro' => ['cndt' => ['origem' => 'integracao', 'status' => 'retry']]])]);

    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()
        ->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.devolvido', 11.7);
});

it('fonte que saiu do ar entre o orçamento e o pedido volta no devolvido', function () {
    Bus::fake();
    [, $owner, $t] = contaPessoaDoc();
    $protocolo = $this->postJson('/v1/documentos/certidao-trabalhista', corpoPessoaDoc(['referencia' => 'ficha-cot', 'emolumento_max' => 0, 'preco_cotado' => 9.8]), hPessoaDoc($t))
        ->assertStatus(202)->json('data.0.protocolo');
    $lote = App\Models\ConsultaLote::findOrFail((int) $protocolo);
    $lote->update(['status' => App\Models\ConsultaLote::STATUS_CONCLUIDO]);
    $cliente = App\Models\Cliente::firstOrCreate(['user_id' => $owner->id, 'documento' => '11144477735'], ['tipo_pessoa' => 'PF', 'nome' => 'MARIA DA SILVA', 'ativo' => true]);
    $caminho = "comprovantes/{$owner->id}/cndt-cot.pdf";
    Storage::disk('local')->put($caminho, '%PDF-1.4 cndt');
    App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'cliente_id' => $cliente->id, 'alvo_tipo' => 'cliente', 'status' => App\Models\ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(), 'resultado_dados' => ['cndt' => ['comprovante_arquivo' => $caminho, 'status_consulta' => 'NEGATIVA'], '_fontes_meta' => ['cndt' => ['status' => 'sucesso']]]]);

    // Cotado 9,80 (duas fontes); o lote abriu só com a de 4,90: a outra metade volta.
    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()
        ->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.preco', 9.8)->assertJsonPath('data.0.devolvido', 4.9);
});

it('PDF do lote que não sai depois de 3 tentativas encerra com tudo devolvido', function () {
    [, $owner, $t] = contaPessoaDoc();
    $lote = lotePessoaDoc($owner, 'processos', ['tjmg_eproc_primeiro_grau' => 3.9], ['tjmg_eproc_primeiro_grau' => ['processos' => [], 'total' => 0]],
        ['tjmg_eproc_primeiro_grau' => ['status' => 'sucesso']]);
    $this->mock(App\Services\ConsultaReportService::class)->shouldReceive('gerarPdf')->times(3)->andThrow(new RuntimeException('dompdf sem memória'));

    foreach ([1, 2, 3] as $vez) {
        $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'processando');
    }
    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()
        ->assertJsonPath('data.0.status', 'falhou')->assertJsonPath('data.0.devolvido', 3.9);
});

it('leitura concorrente aguarda a terceira tentativa de montar o PDF', function () {
    [, $owner, $t] = contaPessoaDoc();
    $lote = lotePessoaDoc($owner, 'processos', ['tjmg_eproc_primeiro_grau' => 3.9], ['tjmg_eproc_primeiro_grau' => ['processos' => [], 'total' => 0]],
        ['tjmg_eproc_primeiro_grau' => ['status' => 'sucesso']]);
    $resumo = $lote->resultado_resumo;
    data_set($resumo, 'documento_parceiro.pdf_tentativas', 2);
    $lote->update(['resultado_resumo' => $resumo]);

    $pdf = Mockery::mock(Barryvdh\DomPDF\PDF::class);
    $pdf->shouldReceive('output')->once()->andReturn('%PDF-1.4 consulta');
    $this->mock(App\Services\ConsultaReportService::class)->shouldReceive('gerarPdf')->once()
        ->andReturnUsing(function () use ($lote, $pdf) {
            expect(app(DocumentosPessoaApi::class)->situacao($lote->fresh()))
                ->toMatchArray(['status' => 'processando', 'devolvido' => 0.0]);

            return $pdf;
        });

    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'pronto');
    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'pronto');
    expect(data_get($lote->fresh()->resultado_resumo, 'documento_parceiro.pdf_tentativas'))->toBe(3);
});

it('falha ao gravar o PDF conta como tentativa, sem anunciar arquivo pronto', function () {
    [, $owner, $t] = contaPessoaDoc();
    $lote = lotePessoaDoc($owner, 'processos', ['tjmg_eproc_primeiro_grau' => 3.9], ['tjmg_eproc_primeiro_grau' => ['processos' => [], 'total' => 0]],
        ['tjmg_eproc_primeiro_grau' => ['status' => 'sucesso']]);
    $pdf = Mockery::mock(Barryvdh\DomPDF\PDF::class);
    $pdf->shouldReceive('output')->once()->andReturn('%PDF-1.4 consulta');
    $this->mock(App\Services\ConsultaReportService::class)->shouldReceive('gerarPdf')->once()->andReturn($pdf);
    $disco = Mockery::mock(Illuminate\Filesystem\FilesystemAdapter::class);
    $disco->shouldReceive('put')->with("comprovantes/{$owner->id}/consulta-pessoa-{$lote->id}.pdf", '%PDF-1.4 consulta')->once()->andReturnFalse();
    Storage::shouldReceive('disk')->with('local')->andReturn($disco);

    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()
        ->assertJsonPath('data.0.status', 'processando')->assertJsonPath('data.0.documento_url', null);
    expect(data_get($lote->fresh()->resultado_resumo, 'documento_parceiro.pdf_tentativas'))->toBe(1)
        ->and(data_get($lote->fresh()->resultado_resumo, 'documento_parceiro.arquivo'))->toBeNull();
});

it('certidão única cujo arquivo da origem não é PDF entrega o PDF do lote', function () {
    [, $owner, $t] = contaPessoaDoc();
    $caminho = "comprovantes/{$owner->id}/cndt.html";
    Storage::disk('local')->put($caminho, '<html>cndt</html>');
    $lote = lotePessoaDoc($owner, 'certidao-trabalhista', ['cndt' => 4.9],
        ['cndt' => ['comprovante_arquivo' => $caminho, 'status_consulta' => 'NEGATIVA']], ['cndt' => ['status' => 'sucesso']]);

    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'pronto');
    expect($this->get('/v1/documentos/'.$lote->id.'/arquivo', hPessoaDoc($t))->assertOk()->streamedContent())->toStartWith('%PDF-');
});

it('pedido de pessoa sem emolumento_max é aceito, como o guia diz', function () {
    Bus::fake();
    [, , $t] = contaPessoaDoc();
    $this->postJson('/v1/documentos/certidao-trabalhista', corpoPessoaDoc(['referencia' => 'ficha-sem-emol']), hPessoaDoc($t))->assertStatus(202);
});

/* Marca da Ficha (Felipe, 13/12/2026): o PDF que vai ao cliente da Ficha sai com a marca dela. */

it('pedido com marca ficha guarda a marca e o número do pedido da Ficha para conta autorizada', function () {
    Bus::fake();
    [$conta, , $t] = contaPessoaDoc();
    config(['api.relatorios.marca_ficha' => [$conta->id]]);
    $protocolo = $this->postJson('/v1/documentos/certidao-trabalhista', corpoPessoaDoc(['referencia' => 'ficha-77', 'marca' => 'ficha']), hPessoaDoc($t))
        ->assertStatus(202)->json('data.0.protocolo');
    $dp = data_get(App\Models\ConsultaLote::findOrFail((int) $protocolo)->resultado_resumo, 'documento_parceiro');
    expect($dp['marca'])->toBe('ficha')->and($dp['ficha_pedido'])->toBe(77);
    $this->postJson('/v1/documentos/certidao-trabalhista', corpoPessoaDoc(['referencia' => 'ficha-78', 'marca' => 'outra']), hPessoaDoc($t))->assertStatus(422);
});

it('parceiro isento sem autorização de marca só pode pedir com a marca padrão', function () {
    Bus::fake();
    [, , $t] = contaPessoaDoc();
    config(['api.relatorios.marca_ficha' => []]);

    $corpo = corpoPessoaDoc(['referencia' => 'ficha-77']);
    $this->postJson('/v1/documentos/protestos', $corpo + ['marca' => 'ficha'], hPessoaDoc($t))->assertStatus(422);
    expect(App\Models\ConsultaLote::count())->toBe(0);

    $protocolo = $this->postJson('/v1/documentos/protestos', $corpo, hPessoaDoc($t))->assertStatus(202)->json('data.0.protocolo');
    $lote = App\Models\ConsultaLote::findOrFail((int) $protocolo);
    expect(data_get($lote->resultado_resumo, 'documento_parceiro.marca'))->toBeNull();
});

it('PDF do lote com marca ficha: nome da Ficha, número do pedido dela, sem capa e sem score da OficialData', function () {
    [, $owner, $t] = contaPessoaDoc();
    $lote = lotePessoaDoc($owner, 'processos', ['tjmg_eproc_primeiro_grau' => 3.9], ['tjmg_eproc_primeiro_grau' => ['processos' => [], 'total' => 0]],
        ['tjmg_eproc_primeiro_grau' => ['status' => 'sucesso']]);
    $lote->update(['resultado_resumo' => array_replace_recursive((array) $lote->resultado_resumo, ['documento_parceiro' => ['marca' => 'ficha', 'ficha_pedido' => 77]])]);

    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'pronto');
    $arquivo = tempnam(sys_get_temp_dir(), 'pessoa');
    file_put_contents($arquivo, $this->get('/v1/documentos/'.$lote->id.'/arquivo', hPessoaDoc($t))->assertOk()->streamedContent());
    $texto = (string) shell_exec('pdftotext '.escapeshellarg($arquivo).' - 2>/dev/null');
    unlink($arquivo);
    expect($texto)->toContain('Ficha do Imóvel')->toContain('Pedido #77')->toContain('PROCESSOS NA JUSTIÇA')->toContain('Maria da Silva')
        ->toContain('/v/rel-')
        ->not->toContain('Relatório de consulta ·')->not->toContain('Consultas e monitoramento')->not->toContain('Score de risco')
        ->not->toContain('Responsável pela emissão: OficialData');
});

/* Laudo com a marca da imobiliária (15/12/2026). */

it('marca_cliente vai guardada no pedido, com a logo em arquivo, e só junto da marca da Ficha', function () {
    Bus::fake();
    [$conta, , $t] = contaPessoaDoc();
    config(['api.relatorios.marca_ficha' => [$conta->id]]);
    $img = imagecreatetruecolor(40, 20);
    ob_start();
    imagepng($img);
    $marca = ['nome' => 'Casa Alta', 'contato' => 'CRECI 1-J', 'logo' => base64_encode((string) ob_get_clean())];

    $protocolo = $this->postJson('/v1/documentos/protestos', corpoPessoaDoc(['referencia' => 'ficha-90', 'marca' => 'ficha', 'marca_cliente' => $marca]), hPessoaDoc($t))->assertStatus(202)->json('data.0.protocolo');
    $guardada = data_get(App\Models\ConsultaLote::findOrFail((int) $protocolo)->resultado_resumo, 'documento_parceiro.marca_cliente');
    expect($guardada)->toMatchArray(['nome' => 'Casa Alta', 'contato' => 'CRECI 1-J'])->and($guardada['logo'])->toStartWith('relatorios/marcas/');
    Storage::disk('local')->assertExists($guardada['logo']);

    $this->postJson('/v1/documentos/protestos', corpoPessoaDoc(['referencia' => 'ficha-91', 'marca_cliente' => $marca]), hPessoaDoc($t))->assertStatus(422);
    $this->postJson('/v1/documentos/protestos', corpoPessoaDoc(['referencia' => 'ficha-92', 'marca' => 'ficha', 'marca_cliente' => ['nome' => 'X', 'logo' => base64_encode('<svg/>')]]), hPessoaDoc($t))->assertStatus(422);
    expect(App\Models\ConsultaLote::count())->toBe(1);
});

it('certidão única na Ficha: laudo na frente; se o original não puder ser juntado, sai o original', function () {
    [, $owner, $t] = contaPessoaDoc();
    $caminho = "comprovantes/{$owner->id}/cndt.pdf";
    $lote = lotePessoaDoc($owner, 'certidao-trabalhista', ['cndt' => 4.9],
        ['cndt' => ['comprovante_arquivo' => $caminho, 'status' => 'Negativa']], ['cndt' => ['status' => 'sucesso']]);
    $lote->update(['resultado_resumo' => array_replace_recursive((array) $lote->resultado_resumo, ['documento_parceiro' => ['marca' => 'ficha', 'ficha_pedido' => 77]])]);

    // Arquivo que o `pdfunite` não lê: a 1ª leitura segue processando e a 2ª entrega o original, sem devolver nada.
    Storage::disk('local')->put($caminho, '%PDF-1.4 cndt');
    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'processando');
    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.devolvido', 0.0);
    expect($this->get('/v1/documentos/'.$lote->id.'/arquivo', hPessoaDoc($t))->assertOk()->streamedContent())->toBe('%PDF-1.4 cndt');

    // Original de verdade: um PDF só, com as duas partes.
    $resumo = (array) $lote->fresh()->resultado_resumo;
    unset($resumo['documento_parceiro']['original_so']);
    $lote->fresh()->update(['resultado_resumo' => $resumo]);
    Storage::disk('local')->put($caminho, Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>CERTIDAO ORIGINAL</p>')->output());
    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'pronto');
    $pdf = $this->get('/v1/documentos/'.$lote->id.'/arquivo', hPessoaDoc($t))->assertOk()->streamedContent();
    expect(App\Support\Reports\AnexosPdf::contar($pdf))->toBe(2);
});

it('laudo que quebra não custa a certidão: sai o original, sem devolver o pedido', function () {
    [, $owner, $t] = contaPessoaDoc();
    $caminho = "comprovantes/{$owner->id}/cndt.pdf";
    Storage::disk('local')->put($caminho, '%PDF-1.4 cndt');
    $lote = lotePessoaDoc($owner, 'certidao-trabalhista', ['cndt' => 4.9],
        ['cndt' => ['comprovante_arquivo' => $caminho, 'status' => 'Negativa']], ['cndt' => ['status' => 'sucesso']]);
    $lote->update(['resultado_resumo' => array_replace_recursive((array) $lote->resultado_resumo, ['documento_parceiro' => ['marca' => 'ficha', 'ficha_pedido' => 77]])]);
    $this->mock(App\Services\Relatorios\LaudoPessoaPdf::class)->shouldReceive('gerar')->times(3)->andThrow(new RuntimeException('dompdf sem memória'));

    foreach ([1, 2, 3] as $_) {
        $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'processando');
    }
    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.devolvido', 0.0);
    expect($this->get('/v1/documentos/'.$lote->id.'/arquivo', hPessoaDoc($t))->assertOk()->streamedContent())->toBe('%PDF-1.4 cndt');
});

/* Processos = busca nacional (Felipe, 13/12/2026): os tribunais da busca processual nacional, sem estado, R$ 4,90 fechado. */

const NACIONAL_PESSOA = ['tjsp_esaj_primeiro_grau', 'tjmg_eproc_primeiro_grau', 'tjrj_eproc_primeiro_grau', 'trf4_processos_primeiro_grau'];

function nacionalPessoa(array $fontes = NACIONAL_PESSOA): void
{
    $spec = Mockery::mock(App\Services\Api\EspecificacaoBuscaProcessualNacional::class)->makePartial();
    $spec->shouldReceive('fontesPara')->andReturn($fontes);
    app()->instance(App\Services\Api\EspecificacaoBuscaProcessualNacional::class, $spec);
}

it('processos é a busca nacional: as mesmas fontes em qualquer estado e sem estado', function () {
    nacionalPessoa();
    $api = app(DocumentosPessoaApi::class);

    expect($api->chaves('processos', 'PJ', 'SP'))->toBe(NACIONAL_PESSOA)
        ->and($api->chaves('processos', 'PJ', 'AC'))->toBe(NACIONAL_PESSOA)
        ->and($api->chaves('processos', 'PJ', ''))->toBe(NACIONAL_PESSOA);
});

it('processos tem preço fechado de R$ 4,90, rateado entre os tribunais para devolver o que falhar', function () {
    nacionalPessoa();
    $p = app(DocumentosPessoaApi::class)->preco(NACIONAL_PESSOA, 'processos');

    expect($p['total'])->toBe(4.9)->and($p['desconto_sobre'])->toBe(4.9)->and($p['piso'])->toBe(4.0)
        ->and(round(array_sum($p['por_chave']), 2))->toBe(4.9)->and(array_keys($p['por_chave']))->toBe(NACIONAL_PESSOA)
        ->and(min($p['por_chave']))->toBeGreaterThan(1.2);
    expect(app(DocumentosPessoaApi::class)->mapa()['processos']['AC'])->toBe(['PF' => 4.9, 'PJ' => 4.9]);
});

/* Justiça do Trabalho (15/12/2026): a CEAT por região fica fora do catálogo da tela (`FonteForaDoCatalogo`), e o filtro a
 * cortava: a página da Ficha prometia os TRTs e o pedido não os consultava. */

it('processos inclui a Justiça do Trabalho, que fica fora do catálogo da tela', function () {
    config(['services.twocaptcha.key' => 'x', 'advocacia.fontes_publicas_liberadas' => [...(array) config('advocacia.fontes_publicas_liberadas'), 'ceat_trt_digital_direta']]);
    $fontes = [...NACIONAL_PESSOA, 'ceat_trt_digital_nacional_trt2', 'ceat_trt_digital_nacional_trt15'];
    nacionalPessoa($fontes);
    $api = app(DocumentosPessoaApi::class);
    expect($api->chaves('processos', 'PJ', ''))->toBe($fontes)
        ->and($api->chaves('processos', 'PF', ''))->toContain('ceat_trt_digital_nacional_trt2', 'ceat_trt_digital_nacional_trt15');

    // Sem o captcha a fonte não está pronta: não entra, e ninguém paga por ela.
    config(['services.twocaptcha.key' => '']);
    expect($api->chaves('processos', 'PJ', ''))->toBe(NACIONAL_PESSOA);
});

it('o rateio do preço fechado divide o centavo que sobra, sem pesar numa fonte só', function () {
    $chaves = array_map(fn ($n) => 'fonte_'.$n, range(1, 100));
    $porChave = app(DocumentosPessoaApi::class)->preco($chaves, 'processos')['por_chave'];

    expect(round(array_sum($porChave), 2))->toBe(4.9)->and(max($porChave))->toBe(0.05)->and(min($porChave))->toBe(0.04);
});

it('processos: todo tribunal da busca nacional entra no tema processos, com os processos achados', function () {
    [, $owner, $t] = contaPessoaDoc();
    $lote = lotePessoaDoc($owner, 'processos', ['pdpj_processos_tjrs' => 2.45, 'ceat_trt_digital_nacional_trt2' => 2.45],
        ['pdpj_processos_tjrs' => ['status' => 'Positiva', 'processos' => [['processo' => '50012345620268210001', 'classe' => 'Procedimento Comum Cível']], 'total' => 1],
            'ceat_trt_digital_nacional_trt2' => ['status' => 'Positiva', 'registros' => [['processo' => '10001234520245020001', 'vara' => '1ª Vara do Trabalho']], 'total_registros' => 1]],
        ['pdpj_processos_tjrs' => ['status' => 'sucesso'], 'ceat_trt_digital_nacional_trt2' => ['status' => 'sucesso']]);

    $pessoa = $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->json('data.0.resultado.pessoas.0');

    expect(collect($pessoa['fontes'])->pluck('tema')->unique()->all())->toBe(['processos'])
        ->and(collect($pessoa['processos'])->pluck('numero')->all())->toEqualCanonicalizing(['50012345620268210001', '10001234520245020001']);
});

it('pedido de processos não pede estado e roda em fatias encadeadas na fila da busca nacional', function () {
    Bus::fake();
    nacionalPessoa();
    [, , $t] = contaPessoaDoc();
    $this->postJson('/v1/orcamento/documento/processos', array_diff_key(corpoPessoaDoc(['documento' => '11222333000181']), ['uf' => 1]), hPessoaDoc($t))
        ->assertOk()->assertJsonPath('data.0.total', 4.9);
    $protocolo = $this->postJson('/v1/documentos/processos', array_diff_key(corpoPessoaDoc(['documento' => '11222333000181', 'referencia' => 'ficha-nac']), ['uf' => 1]), hPessoaDoc($t))
        ->assertStatus(202)->json('data.0.protocolo');

    $lote = App\Models\ConsultaLote::findOrFail((int) $protocolo);
    expect((float) data_get($lote->resultado_resumo, 'documento_parceiro.preco.total'))->toBe(4.9)
        ->and($fatias = (int) data_get($lote->resultado_resumo, 'cadeia_fatias'))->toBeGreaterThan(count(App\Services\Api\BuscaNacional\FatiasBuscaNacional::de(NACIONAL_PESSOA)) - 1);
    Bus::assertBatched(fn ($batch) => $batch->queue() === config('api.busca_nacional.fila') && $batch->jobs->count() === 1
        && is_array($batch->jobs->first()) && count($batch->jobs->first()) === $fatias
        && array_diff(NACIONAL_PESSOA, collect($batch->jobs->first())->flatMap(fn ($j) => $j->somenteFontes)->all()) === []
        && collect($batch->jobs->first())->every(fn ($j) => $j->fatia !== null && $j->alvo['documento_oficial'] === false));
    // O lote fatiado ganha a janela da busca nacional, não os 20 minutos de um lote comum.
    expect(app(App\Services\Consultas\DesfechoLoteResolver::class)->janelaMinutosDe($lote))->toBeGreaterThanOrEqual((int) config('api.busca_nacional.janela_lote_minutos'));
    // As outras consultas seguem pedindo o estado.
    $this->postJson('/v1/orcamento/documento/certidao-trabalhista', array_diff_key(corpoPessoaDoc(), ['uf' => 1]), hPessoaDoc($t))->assertStatus(422);
});

it('opcoes publica os tribunais da busca nacional para a página de processos', function () {
    [, , $t] = contaPessoaDoc();
    $cobertura = Mockery::mock(App\Services\Api\BuscaNacional\CoberturaBuscaNacional::class);
    $cobertura->shouldReceive('montar')->andReturn(['tipos' => ['PF' => ['tribunais' => 2], 'PJ' => ['tribunais' => 3]], 'linhas' => [
        ['uf' => 'SP', 'estado' => 'São Paulo', 'tribunal' => 'TJSP', 'esfera' => 'estadual', 'PJ' => '1º e 2º grau', 'PF' => '1º e 2º grau', 'fora' => false],
        ['uf' => 'RS', 'estado' => 'Rio Grande do Sul', 'tribunal' => 'TRF4', 'esfera' => 'federal', 'PJ' => '1º grau', 'PF' => null, 'fora' => false],
        ['uf' => 'PR', 'estado' => 'Paraná', 'tribunal' => 'TJPR', 'esfera' => 'estadual', 'PJ' => null, 'PF' => null, 'fora' => true],
    ]]);
    app()->instance(App\Services\Api\BuscaNacional\CoberturaBuscaNacional::class, $cobertura);

    $this->getJson('/v1/relatorios/opcoes', hPessoaDoc($t))->assertOk()
        ->assertJsonPath('data.0.consultas_pessoa_tribunais.PF', 2)->assertJsonPath('data.0.consultas_pessoa_tribunais.PJ', 3)
        ->assertJsonPath('data.0.consultas_pessoa_tribunais.linhas', [
            ['uf' => 'SP', 'estado' => 'São Paulo', 'tribunal' => 'TJSP', 'pf' => true, 'pj' => true],
            ['uf' => 'RS', 'estado' => 'Rio Grande do Sul', 'tribunal' => 'TRF4', 'pf' => false, 'pj' => true],
        ]);
});

/* O laudo de novo, com a marca da imobiliária (16/12/2026): botão "Gerar com a minha marca" da Ficha. */

function pdfTextoPessoaDoc(string $pdf): string
{
    $arquivo = tempnam(sys_get_temp_dir(), 'pessoa');
    file_put_contents($arquivo, $pdf);
    $texto = (string) shell_exec('pdftotext '.escapeshellarg($arquivo).' - 2>/dev/null');
    unlink($arquivo);

    return $texto;
}

it('remonta o laudo entregue com a marca da imobiliária, sem cobrar e sem trocar o PDF entregue', function () {
    [$conta, $owner, $t] = contaPessoaDoc();
    config(['api.relatorios.marca_ficha' => [$conta->id]]);
    $lote = lotePessoaDoc($owner, 'processos', ['tjmg_eproc_primeiro_grau' => 3.9], ['tjmg_eproc_primeiro_grau' => ['processos' => [], 'total' => 0]],
        ['tjmg_eproc_primeiro_grau' => ['status' => 'sucesso']]);
    $lote->update(['resultado_resumo' => array_replace_recursive((array) $lote->resultado_resumo, ['documento_parceiro' => ['marca' => 'ficha', 'ficha_pedido' => 77]])]);
    $saldo = (float) $owner->fresh()->credits;
    $corpo = ['marca_cliente' => ['nome' => 'Casa Alta Imóveis', 'contato' => 'CRECI 1-J']];

    $marcado = pdfTextoPessoaDoc($this->post('/v1/documentos/'.$lote->id.'/marca', $corpo, hPessoaDoc($t))->assertOk()->streamedContent());
    expect($marcado)->toContain('Casa Alta Imóveis')->toContain('Conferido pela')->toContain('Pedido #77')->toContain('Preparado para você por Casa Alta Imóveis');
    // O entregue continua só da Ficha, e a segunda chamada devolve o mesmo arquivo.
    expect(pdfTextoPessoaDoc($this->get('/v1/documentos/'.$lote->id.'/arquivo', hPessoaDoc($t))->assertOk()->streamedContent()))->not->toContain('Casa Alta');
    $arquivos = Illuminate\Support\Facades\Storage::disk('local')->files("comprovantes/{$owner->id}");
    $this->post('/v1/documentos/'.$lote->id.'/marca', $corpo, hPessoaDoc($t))->assertOk();
    expect(Illuminate\Support\Facades\Storage::disk('local')->files("comprovantes/{$owner->id}"))->toBe($arquivos)
        ->and((float) $owner->fresh()->credits)->toBe($saldo);
});

it('laudo com marca: só para a conta da Ficha, só com laudo da Ficha e com o nome da marca', function () {
    [$conta, $owner, $t] = contaPessoaDoc();
    $lote = lotePessoaDoc($owner, 'processos', ['tjmg_eproc_primeiro_grau' => 3.9], ['tjmg_eproc_primeiro_grau' => ['processos' => [], 'total' => 0]],
        ['tjmg_eproc_primeiro_grau' => ['status' => 'sucesso']]);
    $corpo = ['marca_cliente' => ['nome' => 'Casa Alta Imóveis']];

    config(['api.relatorios.marca_ficha' => []]);
    $this->postJson('/v1/documentos/'.$lote->id.'/marca', $corpo, hPessoaDoc($t))->assertStatus(422);
    config(['api.relatorios.marca_ficha' => [$conta->id]]);
    // Pedido sem a marca da Ficha não tem laudo para marcar.
    $this->postJson('/v1/documentos/'.$lote->id.'/marca', $corpo, hPessoaDoc($t))->assertStatus(409);
    $this->postJson('/v1/documentos/'.$lote->id.'/marca', ['marca_cliente' => ['contato' => 'x']], hPessoaDoc($t))->assertStatus(422);
    $this->postJson('/v1/documentos/999999/marca', $corpo, hPessoaDoc($t))->assertNotFound();
});

it('reconsulta só falhas do mesmo alvo pelo rateio original e nunca volta à busca inteira', function () {
    Bus::fake();
    nacionalPessoa();
    [, $owner, $t] = contaPessoaDoc();
    [$ok, $erro] = NACIONAL_PESSOA;
    $lote = lotePessoaDoc($owner, 'processos', [$ok => 0.06, $erro => 0.05, 'fora' => 0.05],
        [$ok => ['status' => 'Negativa', 'processos' => []]], [$ok => ['status' => 'sucesso'], $erro => ['status' => 'erro']]);
    $dados = corpoPessoaDoc(['reconsultar' => substr($lote->tab_id, 4)]);
    $url = '/v1/orcamento/documento/processos';
    $this->postJson($url, $dados, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.total', 0.05)->assertJsonPath('data.0.fontes', [$erro]);
    $this->postJson($url, $dados + ['fontes' => [$ok]], hPessoaDoc($t))->assertStatus(422);
    $this->postJson($url, ['documento' => '11222333000181'] + $dados, hPessoaDoc($t))->assertStatus(422);
    $this->postJson($url, ['reconsultar' => 'inexistente'] + $dados, hPessoaDoc($t))->assertStatus(422);
    $id = $this->postJson('/v1/documentos/processos', $dados + ['referencia' => 'nova', 'fontes' => [$ok, $erro]], hPessoaDoc($t))->assertStatus(202)->json('data.0.protocolo');
    $dp = App\Models\ConsultaLote::findOrFail($id)->resultado_resumo['documento_parceiro'];
    expect($dp['chaves'])->toBe([$erro])->and($dp['preco']['por_chave'])->toBe([$erro => 0.05]);
});

it('orça e abre o lote avulso com as fontes do tema e do tipo de pessoa', function (string $doc, string $tipo) {
    Bus::fake();
    [, , $token] = contaPessoaDoc();
    $dados = corpoPessoaDoc($tipo === 'PJ' ? ['documento' => '11222333000181', 'nascimento' => null] : []);
    unset($dados['uf']);
    $chaves = config("relatorios.composicao.{$doc}.{$tipo}");
    $this->postJson('/v1/orcamento/documento/'.$doc, $dados, hPessoaDoc($token))->assertOk()->assertJsonPath('data.0.liberado', true);
    $id = $this->postJson('/v1/documentos/'.$doc, $dados + ['referencia' => 'avulsa', 'emolumento_max' => 0], hPessoaDoc($token))
        ->assertStatus(202)->json('data.0.protocolo');
    $lote = App\Models\ConsultaLote::findOrFail($id);
    expect($lote->fontes_selecionadas)->toBe($chaves)
        ->and((float) data_get($lote->resultado_resumo, 'documento_parceiro.preco.total'))->toBe(round(count($chaves) * 4.9, 2));
})->with(['dividas', 'sancoes'])->with(['PF', 'PJ']);

it('aceita protestos e certidão federal sem UF desde o orçamento e mantém a UF da certidão estadual', function () {
    Bus::fake();
    [, , $token] = contaPessoaDoc();
    $dados = corpoPessoaDoc();
    unset($dados['uf']);
    $this->postJson('/v1/orcamento/documento/protestos', $dados, hPessoaDoc($token))->assertOk()->assertJsonPath('data.0.liberado', true);
    $this->postJson('/v1/orcamento/documento/certidao-justica-federal', $dados, hPessoaDoc($token))->assertOk()->assertJsonPath('data.0.liberado', true);
    $this->postJson('/v1/documentos/certidao-justica-federal', $dados + ['referencia' => 'cjf-sem-uf'], hPessoaDoc($token))->assertStatus(202);
    $this->postJson('/v1/documentos/protestos', $dados + ['referencia' => 'sem-uf'], hPessoaDoc($token))->assertStatus(202);
    $this->postJson('/v1/orcamento/documento/certidao-civel-tj', $dados, hPessoaDoc($token))->assertStatus(422);
});

/* Endereço mais recente (17/12/2026): só a Quod, com o motivo de quem pede gravado no lote. */

it('endereço mais recente: orça sem estado nem nascimento e só abre com o motivo', function () {
    Bus::fake();
    [, , $t] = contaPessoaDoc();
    $dados = ['documento' => '11144477735', 'nome' => 'MARIA DA SILVA'];
    $this->postJson('/v1/orcamento/documento/endereco-recente', $dados, hPessoaDoc($t))->assertOk()
        ->assertJsonPath('data.0.liberado', true)->assertJsonPath('data.0.total', 4.9);

    $this->postJson('/v1/documentos/endereco-recente', $dados + ['referencia' => 'ficha-1'], hPessoaDoc($t))->assertStatus(422);
    $this->postJson('/v1/documentos/endereco-recente', $dados + ['referencia' => 'ficha-1', 'finalidade' => 'curto'], hPessoaDoc($t))->assertStatus(422);
    expect(App\Models\ConsultaLote::count())->toBe(0);

    $id = $this->postJson('/v1/documentos/endereco-recente', $dados + ['referencia' => 'ficha-1', 'finalidade' => 'Localizar o dono do imóvel para proposta'], hPessoaDoc($t))
        ->assertStatus(202)->json('data.0.protocolo');
    $lote = App\Models\ConsultaLote::findOrFail($id);
    expect($lote->fontes_selecionadas)->toBe(['cadastro_quod'])->and($lote->sensivel_finalidade)->toBe('Localizar o dono do imóvel para proposta');
});

it('endereço mais recente: devolve os campos, sem apontamento na pessoa e sem o nome da base', function () {
    [, $owner, $t] = contaPessoaDoc();
    $lote = lotePessoaDoc($owner, 'endereco-recente', ['cadastro_quod' => 9.90], ['cadastro_quod' => ['status' => 'Positiva', 'nada_consta' => false, 'nome' => 'JOAQUIM PEREIRA LOPES',
        'registros' => [['tipo' => 'Endereço', 'contato' => 'RUA VELHA, 1 - CENTRO - CAMPINAS/SP - CEP 13010-000', 'visto_em' => '02/03/2020'],
            ['tipo' => 'Endereço', 'contato' => 'RUA DAS FLORES, 120 - CENTRO - SANTOS/SP - CEP 11010-000', 'visto_em' => '12/11/2026']], 'total_registros' => 2]],
        ['cadastro_quod' => ['status' => 'sucesso']]);

    $r = $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.devolvido', 0.0)->json('data.0.resultado');

    expect($r['endereco'])->toMatchArray(['situacao' => 'achou', 'total' => 2, 'nome_confere' => false])
        ->and($r['endereco']['principal'])->toMatchArray(['rua' => 'Rua das Flores, 120', 'cidade' => 'Santos/SP', 'visto_em' => '12/11/2026'])
        ->and($r['pessoas'][0])->toMatchArray(['documento' => '11144477735', 'fontes' => []])
        ->and($r)->not->toHaveKey('tribunais')->and(json_encode($r))->not->toContain('JOAQUIM');
});

it('endereço mais recente: sem cadastro é resposta e se cobra; resposta sem conclusão devolve', function () {
    [, $owner, $t] = contaPessoaDoc();
    $sem = lotePessoaDoc($owner, 'endereco-recente', ['cadastro_quod' => 9.90], ['cadastro_quod' => ['status' => 'Negativa', 'nada_consta' => true, 'registros' => []]], ['cadastro_quod' => ['status' => 'sucesso']]);
    $this->getJson('/v1/documentos/'.$sem->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.devolvido', 0.0)
        ->assertJsonPath('data.0.resultado.endereco.situacao', 'sem_cadastro');

    App\Models\ConsultaResultado::where('consulta_lote_id', $sem->id)->update(['resultado_dados' => json_encode(['cadastro_quod' => ['status' => 'INDETERMINADO', 'mensagem' => 'x'], '_fontes_meta' => ['cadastro_quod' => ['status' => 'sucesso']]])]);
    $this->getJson('/v1/documentos/'.$sem->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'falhou')->assertJsonPath('data.0.devolvido', 9.9);
});

/* Base de localização (18/12/2026): contatos e endereços, as duas juntas e CPF pelo nome. Só conta liberada, sem parentes. */

const LOCALIZACAO_FONTES = ['contatos-enderecos' => ['investigativa_cpf'], 'endereco-completo' => ['investigativa_cpf', 'cadastro_quod'], 'cpf-pelo-nome' => ['busca_cpf_por_nome']];

function ligarLocalizacao(?App\Models\Account $conta = null): void
{
    config(['telegram.ponte.ativa' => true, 'telegram.skynet.comandos.cpf' => true, 'telegram.skynet.comandos.nome' => true]);
    catalogoPessoa(null, ['investigativa_cpf' => 19.90, 'cadastro_quod' => 9.90, 'busca_cpf_por_nome' => 9.90]);
    $conta?->forceFill(['fontes_sensiveis_liberadas' => array_fill_keys(['investigativa_cpf', 'busca_cpf_por_nome'], ['em' => now()->toIso8601String(), 'por' => 1])])->save();
}

/** Em produção a API roda fora do console, e ali o catálogo barra fonte liberada por conta quando não há pessoa logada. */
function comoNoServidor(): void
{
    (new ReflectionProperty(Illuminate\Foundation\Application::class, 'isRunningInConsole'))->setValue(app(), false);
}

function corpoLocalizacao(string $doc): array
{
    return $doc === 'cpf-pelo-nome' ? ['nome' => 'JOSE PEREIRA LIMA'] : ['documento' => '11144477735', 'nome' => 'MARIA DA SILVA'];
}

it('localizar pessoa: sem a fonte liberada na conta não orça, não abre e não aparece nas opções', function (string $doc) {
    Bus::fake();
    [$conta, , $t] = contaPessoaDoc();
    ligarLocalizacao();
    $dados = corpoLocalizacao($doc);
    $this->postJson('/v1/orcamento/documento/'.$doc, $dados, hPessoaDoc($t))->assertStatus(422)->assertJsonPath('errors.0', 'Esta consulta não está liberada para esta conta.');
    $this->postJson('/v1/documentos/'.$doc, $dados + ['referencia' => 'f-1', 'finalidade' => 'Localizar o dono do imóvel'], hPessoaDoc($t))->assertStatus(422);
    expect(App\Models\ConsultaLote::count())->toBe(0)
        ->and($this->getJson('/v1/relatorios/opcoes', hPessoaDoc($t))->assertOk()->json('data.0.consultas_pessoa.'.$doc.'.SP'))->toBe(['PF' => null, 'PJ' => null]);

    ligarLocalizacao($conta);
    expect($this->getJson('/v1/relatorios/opcoes', hPessoaDoc($t))->assertOk()->json('data.0.consultas_pessoa.'.$doc.'.SP.PF'))->toBeGreaterThan(9.0);
})->with(['contatos-enderecos', 'endereco-completo', 'cpf-pelo-nome']);

it('localizar pessoa: conta liberada paga R$ 19,90, R$ 24,90 e R$ 9,90, com a parte de cada base', function (string $doc, float $total, array $partes) {
    Bus::fake();
    [$conta, , $t] = contaPessoaDoc();
    ligarLocalizacao($conta);
    comoNoServidor();
    $dados = corpoLocalizacao($doc);
    $this->postJson('/v1/orcamento/documento/'.$doc, $dados, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.liberado', true)->assertJsonPath('data.0.total', $total);
    $this->postJson('/v1/documentos/'.$doc, $dados + ['referencia' => 'f-1'], hPessoaDoc($t))->assertStatus(422)->assertJsonValidationErrors('finalidade');

    $id = $this->postJson('/v1/documentos/'.$doc, $dados + ['referencia' => 'f-1', 'finalidade' => 'Localizar o dono do imóvel'], hPessoaDoc($t))->assertStatus(202)->json('data.0.protocolo');
    $lote = App\Models\ConsultaLote::findOrFail($id);
    expect($lote->fontes_selecionadas)->toBe(LOCALIZACAO_FONTES[$doc])->and($lote->sensivel_finalidade)->toBe('Localizar o dono do imóvel')
        ->and(data_get($lote->resultado_resumo, 'documento_parceiro.preco.por_chave'))->toEqual($partes)
        // Sem a marca da Ficha o PDF seria o genérico do lote, com parentes.
        ->and(data_get($lote->resultado_resumo, 'documento_parceiro.marca'))->toBe('ficha');
})->with([
    ['contatos-enderecos', 19.9, ['investigativa_cpf' => 19.90]],
    ['endereco-completo', 24.9, ['investigativa_cpf' => 16.63, 'cadastro_quod' => 8.27]],
    ['cpf-pelo-nome', 9.9, ['busca_cpf_por_nome' => 9.90]],
]);

it('localizar pessoa: só CPF nas de localização, e CPF pelo nome pede nome completo e nenhum documento', function () {
    [$conta, , $t] = contaPessoaDoc();
    ligarLocalizacao($conta);
    foreach (['contatos-enderecos', 'endereco-completo'] as $doc) {
        $this->postJson('/v1/orcamento/documento/'.$doc, ['documento' => '11222333000181', 'nome' => 'ACME LTDA'], hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.liberado', false);
    }
    $this->postJson('/v1/orcamento/documento/cpf-pelo-nome', ['nome' => 'MARIA'], hPessoaDoc($t))->assertStatus(422)->assertJsonPath('errors.0', 'Escreva o nome completo da pessoa.');
    $this->postJson('/v1/orcamento/documento/cpf-pelo-nome', corpoPessoaDoc(), hPessoaDoc($t))->assertStatus(422)->assertJsonValidationErrors('documento');
});

it('localizar pessoa: base fora do ar tira a consulta inteira da venda', function () {
    [$conta, , $t] = contaPessoaDoc();
    ligarLocalizacao($conta);
    config(['telegram.skynet.comandos.cpf' => false]);
    $this->postJson('/v1/orcamento/documento/endereco-completo', corpoLocalizacao('endereco-completo'), hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.liberado', false);
});

it('CPF pelo nome: o lote leva o nome procurado e o documento da casa, e não cadastra ninguém com o nome procurado', function () {
    Bus::fake();
    [$conta, $owner, $t] = contaPessoaDoc();
    ligarLocalizacao($conta);
    $this->postJson('/v1/documentos/cpf-pelo-nome', ['nome' => 'JOSE PEREIRA LIMA', 'referencia' => 'f-1', 'finalidade' => 'Achar o dono do imóvel'], hPessoaDoc($t))->assertStatus(202);

    Bus::assertBatched(function ($lote) {
        $job = $lote->jobs->flatten()->first();

        return $job->alvo['nome_busca'] === 'JOSE PEREIRA LIMA' && $job->alvo['documento'] === '63112970000107';
    });
    expect(App\Models\Cliente::where('user_id', $owner->id)->pluck('nome')->merge(App\Models\Participante::where('user_id', $owner->id)->pluck('razao_social'))->implode(' '))->not->toContain('PEREIRA');
});

function loteLocalizacao(App\Models\User $owner, string $doc, array $blocos, array $porChave): App\Models\ConsultaLote
{
    $lote = lotePessoaDoc($owner, $doc, $porChave, $blocos, array_map(fn () => ['status' => 'sucesso'], $blocos));
    $resumo = $lote->resultado_resumo;
    $resumo['documento_parceiro'] += ['marca' => 'ficha', 'ficha_pedido' => 7];
    $lote->update(['resultado_resumo' => $resumo]);

    return $lote;
}

const BLOCO_LOCALIZACAO = ['status' => 'Positiva', 'nome' => 'MARIA DA SILVA', 'mae' => 'MAE SEGREDO', 'pis' => '12345678900', 'enderecos' => ['AV BRASIL, 900 - CENTRO, SANTOS-SP 11010000'],
    'telefones' => [['numero' => '11988887777', 'tipo' => 'proprietario']], 'emails' => ['maria@exemplo.com'], 'parentes' => [['nome' => 'FILHO SEGREDO', 'cpf' => '52998224725']]];

it('localizar pessoa: a resposta traz endereços, telefones e e-mails, e nenhum parente', function () {
    [$conta, $owner, $t] = contaPessoaDoc();
    ligarLocalizacao($conta);
    $lote = loteLocalizacao($owner, 'contatos-enderecos', ['investigativa_cpf' => BLOCO_LOCALIZACAO], ['investigativa_cpf' => 19.90]);
    $r = $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.devolvido', 0.0);

    expect($r->json('data.0.resultado.endereco'))->toMatchArray(['situacao' => 'sem_data', 'principal' => null, 'total' => 1, 'emails' => ['maria@exemplo.com'], 'bases' => ['localizacao'], 'faltou' => []])
        ->and($r->getContent())->not->toContain('SEGREDO')->not->toContain('12345678900')->not->toContain('52998224725')->not->toContain('parente')
        ->and($r->json('data.0.resultado'))->not->toHaveKey('tribunais');
});

it('localizar pessoa: sem o laudo não sai o PDF genérico, que traz parentes; o pedido volta', function () {
    [$conta, $owner, $t] = contaPessoaDoc();
    ligarLocalizacao($conta);
    $this->mock(App\Services\Relatorios\LaudoPessoaPdf::class)->shouldReceive('gerar')->andThrow(new RuntimeException('laudo quebrado'));
    $this->mock(App\Services\ConsultaReportService::class)->shouldNotReceive('gerarPdf');
    $lote = loteLocalizacao($owner, 'contatos-enderecos', ['investigativa_cpf' => BLOCO_LOCALIZACAO], ['investigativa_cpf' => 19.90]);
    foreach (range(1, DocumentosPessoaApi::TENTATIVAS_PDF) as $i) {
        $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'processando');
    }
    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'falhou')->assertJsonPath('data.0.devolvido', 19.9);
});

it('localização completa: base que falhou volta pela parte dela, e o resultado diz qual faltou', function () {
    [$conta, $owner, $t] = contaPessoaDoc();
    ligarLocalizacao($conta);
    $lote = loteLocalizacao($owner, 'endereco-completo', ['investigativa_cpf' => BLOCO_LOCALIZACAO], ['investigativa_cpf' => 16.63, 'cadastro_quod' => 8.27]);
    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.devolvido', 8.27)
        ->assertJsonPath('data.0.resultado.endereco.faltou', ['quod']);
});

it('CPF pelo nome: devolve os candidatos e nenhuma pessoa consultada', function () {
    [$conta, $owner, $t] = contaPessoaDoc();
    ligarLocalizacao($conta);
    $lote = loteLocalizacao($owner, 'cpf-pelo-nome', ['busca_cpf_por_nome' => ['status' => 'Positiva', 'total_origem' => 1,
        'candidatos' => [['cpf' => '52998224725', 'nome' => 'JOSE PEREIRA LIMA', 'nascimento' => '01/01/1990', 'sexo' => 'M - MASCULINO']]]], ['busca_cpf_por_nome' => 9.90]);
    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.resultado.pessoas', [])
        ->assertJsonPath('data.0.resultado.candidatos.lista.0', ['nome' => 'Jose Pereira Lima', 'cpf' => '529.982.247-25', 'nascimento' => '01/01/1990', 'sexo' => 'Masculino']);
});

it('empresas do sócio para CPF e CNPJ têm preço fechado sem UF ou nascimento', function () {
    catalogoPessoa(['participacao_societaria']);
    [, , $token] = contaPessoaDoc();
    $api = app(DocumentosPessoaApi::class);
    foreach (['PF' => '11144477735', 'PJ' => '11222333000181'] as $tipo => $doc) {
        expect($api->chaves('empresas-socio', $tipo, ''))->toBe(['participacao_societaria']);
        $this->postJson('/v1/orcamento/documento/empresas-socio', ['documento' => $doc, 'nome' => 'Ana Lima'], hPessoaDoc($token))->assertOk()->assertJsonPath('data.0.total', 2.9)->assertJsonPath('data.0.desconto_sobre', 0.0)->assertJsonPath('data.0.liberado', true);
    }
});

it('empresas do sócio restringe os campos da API e do PDF ao vínculo consultado', function ($doc, $confianca, $rotulo) {
    [, $owner, $t] = contaPessoaDoc();
    $empresa = ['cnpj' => '11222333000181', 'razao_social' => 'Empresa Aurora', 'qualificacao_descricao' => 'Administrador', 'data_entrada' => '2010-10-15',
        'municipio' => 'Santos', 'uf' => 'SP', 'situacao_cadastral' => 'Ativa', 'socios' => [['nome' => 'SEGREDO']], 'nome_socio' => 'SEGREDO'];
    $lote = loteLocalizacao($owner, 'empresas-socio', ['participacao_societaria' => ['status' => 'Positiva', 'competencia' => '2026-10', 'participacoes' => [$empresa],
        'encerradas' => [['cnpj' => '04252011000110', 'saida_detectada_em' => '2026-09']]]], ['participacao_societaria' => 2.9]);
    if ($doc === 'PJ') {
        App\Models\ConsultaResultado::where('consulta_lote_id', $lote->id)->first()->cliente->update(['tipo_pessoa' => 'PJ', 'documento' => '04252011000110']);
    }
    $r = $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'pronto')
        ->assertJsonPath('data.0.resultado.empresas.confianca', $confianca)->assertJsonPath('data.0.resultado.pessoas.0.consultada', false)
        ->assertJsonPath('data.0.resultado.pessoas.0.fontes', [])->assertJsonPath('data.0.resultado.empresas.ativas.0.razao_social', 'Empresa Aurora');
    expect($r->getContent())->not->toContain('SEGREDO');
    $pdf = Storage::disk('local')->get("comprovantes/{$owner->id}/consulta-pessoa-{$lote->id}.pdf");
    expect(str_contains($pdf, file_get_contents(public_path('images/orgaos/pdf/receita-federal.jpg'))))->toBeTrue();
    $texto = pdfTextoPessoaDoc($pdf);
    expect($texto)->toContain('Empresa Aurora', $rotulo, '10/2026', '09/2026', 'Empresa não detalhada')->not->toContain('SEGREDO');
})->with([['PF', 'INDICIO', 'Possível vínculo'], ['PJ', 'EXATO', 'Vínculo exato']]);

it('empresas do sócio cobra sem vínculo e devolve com base indisponível', function ($status, $devolvido) {
    [, $owner, $t] = contaPessoaDoc();
    $lote = loteLocalizacao($owner, 'empresas-socio', ['participacao_societaria' => ['status' => $status, 'competencia' => '2026-10', 'participacoes' => [], 'encerradas' => []]], ['participacao_societaria' => 2.9]);
    $r = $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.devolvido', $devolvido);
    if (! $devolvido) {
        $r->assertJsonPath('data.0.resultado.empresas.situacao', 'nada')->assertJsonPath('data.0.status', 'pronto');
        $pdf = Storage::disk('local')->get("comprovantes/{$owner->id}/consulta-pessoa-{$lote->id}.pdf");
        expect(pdfTextoPessoaDoc($pdf))->toContain('Nenhum vínculo')->not->toContain('Possível vínculo', 'Vínculo exato');
    } else {
        $r->assertJsonPath('data.0.status', 'falhou');
    }
})->with([['Negativa', 0.0], ['INDISPONIVEL', 2.9]]);

it('entrega à Ficha o segundo grau do TRF1 pelo PDPJ com a ressalva da relação no resultado e no PDF', function (bool $parcial) {
    [, $owner, $t] = contaPessoaDoc();
    $chave = 'pdpj_processos_trf1_g2';
    $bloco = app(FonteRegistry::class)->get($chave)->normalizar(['data' => [[
        'processos' => [['processo' => '5000001-11.2026.4.01.3400', 'grau' => 2, 'graus' => [2], 'sistema_origem' => 'PDPJ']],
        'total_encontrado' => 1, 'relacao_parcial' => $parcial,
    ]]]);
    $lote = lotePessoaDoc($owner, 'processos', [$chave => 0.10], $bloco, [$chave => ['status' => 'sucesso']]);
    $lote->update(['resultado_resumo' => array_replace_recursive((array) $lote->resultado_resumo, ['documento_parceiro' => ['marca' => 'ficha']])]);

    $r = $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()
        ->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.devolvido', 0.0)
        ->assertJsonPath('data.0.resultado.tribunais.0.sigla', 'TRF1')
        ->assertJsonPath('data.0.resultado.tribunais.0.grau', 2)
        ->assertJsonPath('data.0.resultado.tribunais.0.n', 1)
        ->json('data.0.resultado.pessoas.0');
    expect($r['fontes'][0]['rotulo'])->toContain('TRF1', 'PDPJ', '2º grau')
        ->and($r['processos'][0]['tribunal'])->toBe($r['fontes'][0]['rotulo'])
        ->and(str_contains($r['fontes'][0]['status_texto'], 'parcial'))->toBe($parcial);

    $pdf = $this->get('/v1/documentos/'.$lote->id.'/arquivo', hPessoaDoc($t))->assertOk()->streamedContent();
    $arquivo = tempnam(sys_get_temp_dir(), 'trf1-teste-');
    try {
        file_put_contents($arquivo, $pdf);
        $texto = preg_replace('/\s+/u', ' ', (string) shell_exec('pdftotext '.escapeshellarg($arquivo).' - 2>/dev/null'));
        expect($texto)->toContain('TRF1', 'PDPJ', '2º grau')
            ->and(str_contains($texto, 'parcial'))->toBe($parcial);
    } finally {
        unlink($arquivo);
    }
})->with(['parcial' => true, 'sem corte' => false]);

it('devolve apenas a parcela da reserva do TRF1 sem resposta e mantém o primeiro grau da Ficha', function () {
    [, $owner, $t] = contaPessoaDoc();
    $g1 = 'trf1_pje_primeiro_grau';
    $g2 = 'pdpj_processos_trf1_g2';
    $lote = lotePessoaDoc($owner, 'processos', [$g1 => 0.10, $g2 => 0.10],
        [$g1 => ['status' => 'Negativa', 'nada_consta' => true, 'registros' => []]],
        [$g1 => ['status' => 'nao_encontrado'], $g2 => ['status' => 'retry', 'billable' => false]]);

    $dados = $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()
        ->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.devolvido', 0.1)
        ->json('data.0.resultado.tribunais');
    expect(array_column($dados, 'estado', 'grau'))->toMatchArray([1 => 'nada', 2 => 'falhou']);
});

it('distingue a lista de 30 da Ficha do total de processos confirmados no TRF1', function () {
    [, $owner, $t] = contaPessoaDoc();
    $chave = 'pdpj_processos_trf1_g2';
    $itens = array_map(fn (int $i) => ['processo' => sprintf('5%06d-11.2026.4.01.3400', $i), 'grau' => 2], range(1, 35));
    $bloco = app(FonteRegistry::class)->get($chave)->normalizar(['data' => [[
        'processos' => $itens, 'total_encontrado' => 35, 'relacao_parcial' => true,
    ]]]);
    $lote = lotePessoaDoc($owner, 'processos', [$chave => 0.10], $bloco, [$chave => ['status' => 'sucesso']]);
    $lote->update(['resultado_resumo' => array_replace_recursive((array) $lote->resultado_resumo, ['documento_parceiro' => ['marca' => 'ficha']])]);

    $r = $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()
        ->assertJsonPath('data.0.resultado.tribunais.0.n', 35)
        ->json('data.0.resultado.pessoas.0');
    expect($r['processos'])->toHaveCount(30)
        ->and($r['fontes'][0]['status_texto'])->toContain('parcial', '30 de 35');
});

it('andamentos pede a montagem local em lote e reconhece o PDF de pessoa pronto', function () {
    [, $owner, $t] = contaPessoaDoc();
    $lote = lotePessoaDoc($owner, 'processos', ['tjmg_eproc_primeiro_grau' => 3.9],
        ['tjmg_eproc_primeiro_grau' => ['processos' => [], 'total' => 0]],
        ['tjmg_eproc_primeiro_grau' => ['status' => 'sucesso']]);
    \Illuminate\Support\Facades\Queue::fake();
    $ler = fn () => $this->postJson('/v1/andamentos', ['documentos' => [$lote->id]], hPessoaDoc($t))->assertOk();
    $ler()->assertJsonPath("data.0.documentos.{$lote->id}.status", 'processando');
    \Illuminate\Support\Facades\Queue::assertPushed(App\Jobs\PrepararPdfPessoaParceiroJob::class, 1);
    (new App\Jobs\PrepararPdfPessoaParceiroJob($lote->id))->handle(app(App\Services\Api\DocumentosPessoaApi::class));
    $get = $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($t))->assertOk()->assertJsonPath('data.0.status', 'pronto');
    $ler()->assertJsonPath("data.0.documentos.{$lote->id}.status", $get->json('data.0.status'));
    \Illuminate\Support\Facades\Queue::assertPushed(App\Jobs\PrepararPdfPessoaParceiroJob::class, 1);
});

/* Capacidade financeira (29/12/2026): score com cada negativação e renda estimada. */

function catalogoCreditoPessoa(): void
{
    catalogoPessoa([...chavesPessoaTodas(), 'credito_score_pf', 'credito_score_pj', 'renda_presumida'],
        ['credito_score_pf' => 9.90, 'credito_score_pj' => 9.90, 'renda_presumida' => 2.99]);
}

/** O pedido real sempre leva a marca da Ficha: o laudo é o único PDF destas consultas. */
function loteCreditoPessoa(App\Models\User $owner, string $doc, string $chave, float $preco, array $bloco): App\Models\ConsultaLote
{
    $lote = lotePessoaDoc($owner, $doc, [$chave => $preco], [$chave => $bloco], [$chave => ['status' => 'sucesso']]);
    $lote->update(['resultado_resumo' => array_replace_recursive((array) $lote->resultado_resumo, ['documento_parceiro' => ['marca' => 'ficha', 'ficha_pedido' => 9]])]);

    return $lote;
}

function scoreComDivida(): array
{
    return ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 2, 'valor_total' => 'R$ 1.250,00', 'score' => 312, 'score_faixa' => 'Baixo', 'protestos_informados' => 0,
        'registros' => [['informante' => 'BANCO EXEMPLO', 'data_debito' => '10/03/2026', 'data_disponibilizacao' => '20/04/2026', 'uf' => 'RS', 'valor' => 'R$ 900,00', 'praca' => 'INTERNO']]];
}

it('score sai para CPF e CNPJ, renda só para CPF, sem estado, pelo preço do Gratuito', function () {
    catalogoCreditoPessoa();
    $api = app(DocumentosPessoaApi::class);
    expect($api->chaves('score-negativacoes', 'PF', ''))->toBe(['credito_score_pf'])->and($api->chaves('score-negativacoes', 'PJ', ''))->toBe(['credito_score_pj'])
        ->and($api->chaves('renda-estimada', 'PF', ''))->toBe(['renda_presumida'])->and($api->chaves('renda-estimada', 'PJ', ''))->toBe([])
        ->and($api->mapa()['score-negativacoes']['RS'])->toBe(['PF' => 9.9, 'PJ' => 9.9])
        ->and($api->mapa()['renda-estimada']['RS'])->toBe(['PF' => 2.99, 'PJ' => null]);
});

it('capacidade financeira exige o motivo no pedido e o grava no lote', function (string $doc) {
    Bus::fake();
    catalogoCreditoPessoa();
    [, , $t] = contaPessoaDoc();
    $corpo = ['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'referencia' => 'ficha-9', 'emolumento_max' => 0];
    $this->postJson('/v1/documentos/'.$doc, $corpo, hPessoaDoc($t))->assertStatus(422);
    expect(App\Models\ConsultaLote::count())->toBe(0);
    $this->postJson('/v1/documentos/'.$doc, $corpo + ['finalidade' => 'Análise de crédito para locação'], hPessoaDoc($t))->assertStatus(202);
    expect(App\Models\ConsultaLote::sole()->sensivel_finalidade)->toBe('Análise de crédito para locação');
})->with(['score-negativacoes', 'renda-estimada']);

it('entrega cada negativação em campos, sem apontamento no cartão nem dado que não vendemos', function () {
    [, $owner] = contaPessoaDoc();
    $lote = loteCreditoPessoa($owner, 'score-negativacoes', 'credito_score_pf', 9.90, scoreComDivida());
    $s = app(DocumentosPessoaApi::class)->situacao($lote);
    expect($s['status'])->toBe('pronto')->and($s['devolvido'])->toBe(0.0)
        ->and($s['resultado']['credito'])->toMatchArray(['tipo' => 'score', 'situacao' => 'consta', 'score' => 312, 'faixa' => 'Baixo', 'total' => 2, 'valor_total' => 'R$ 1.250,00'])
        ->and($s['resultado']['credito']['dividas'])->toBe([['informante' => 'BANCO EXEMPLO', 'data' => '10/03/2026', 'incluida_em' => '20/04/2026', 'uf' => 'RS', 'valor' => 'R$ 900,00']])
        ->and($s['resultado']['pessoas'][0]['consultada'])->toBeFalse();
});

it('sem renda na base se cobra; resposta sem conclusão volta inteira', function () {
    [, $owner] = contaPessoaDoc();
    $api = app(DocumentosPessoaApi::class);
    $vazia = loteCreditoPessoa($owner, 'renda-estimada', 'renda_presumida', 2.99, ['status' => 'Negativa', 'nada_consta' => true]);
    expect($api->situacao($vazia))->toMatchArray(['status' => 'pronto', 'devolvido' => 0.0])
        ->and($api->situacao($vazia->fresh())['resultado']['credito'])->toMatchArray(['tipo' => 'renda', 'situacao' => 'nada', 'renda' => null]);
    App\Models\Cliente::query()->update(['documento' => '52998224725']);
    $lote = loteCreditoPessoa($owner, 'score-negativacoes', 'credito_score_pf', 9.90, ['status' => 'INDETERMINADO', 'score' => 500]);
    expect($api->situacao($lote))->toMatchArray(['status' => 'falhou', 'devolvido' => 9.9]);
});

it('libera o crédito completo só para a conta indicada e mantém catálogo e escopos públicos', function () {
    [$ficha, , $token] = contaPessoaDoc();
    [, , $outro] = contaPessoaDoc();
    $slug = DocumentosPessoaApi::CREDITO_COMPLETO;
    $catalogo = app(\App\Services\Api\CatalogoApisProprias::class);
    $rota = '/v1/orcamento/documento/'.$slug;
    $this->postJson($rota, corpoPessoaDoc(), hPessoaDoc($token))->assertForbidden();
    config(['api.relatorios.credito_completo_contas' => [$ficha->id], 'advocacia.fontes_em_manutencao' => []]);
    app('auth')->forgetGuards();
    $this->postJson($rota, corpoPessoaDoc(), hPessoaDoc($outro))->assertForbidden();
    $this->postJson('/v1/documentos/'.$slug, corpoPessoaDoc(), hPessoaDoc($outro))->assertForbidden();
    app('auth')->forgetGuards();

    $fonte = Mockery::mock(\App\Services\Consultas\Contracts\Fonte::class);
    $fonte->shouldReceive('pronta')->andReturnTrue();
    $registry = Mockery::mock(FonteRegistry::class)->makePartial();
    $todas = ['credito_score_pf', 'credito_score_pj', 'serasa', 'quod_restritivo_acoes', 'protestos'];
    foreach ($todas as $chave) {
        $registry->shouldReceive('get')->with($chave)->andReturn($fonte);
        $registry->shouldReceive('indisponivel')->with($chave)->andReturnFalse();
    }
    $registry->shouldReceive('aceitaTipo')->andReturnTrue();
    app()->instance(FonteRegistry::class, $registry);
    $cat = app(CatalogoFontesAvulsas::class);
    $cat->shouldReceive('aceitaTipo')->andReturnTrue();
    $cat->shouldReceive('precoDe')->andReturnUsing(fn (string $c) => match ($c) {
        'serasa' => 9.90, 'quod_restritivo_acoes' => 2.99, default => 4.90,
    });

    // Com a mesma lista de fontes, pedir não acrescenta nada ao catálogo público.
    $abertas = $catalogo->abertasNaVitrine();
    foreach (['11144477735', '11222333000181'] as $documento) {
        $this->postJson($rota, corpoPessoaDoc(['documento' => $documento]), hPessoaDoc($token))
            ->assertOk()->assertJsonPath('data.0.liberado', true)->assertJsonPath('data.0.total', 22.69);
    }
    expect($catalogo->abertasNaVitrine())->toBe($abertas)
        ->and($catalogo->porSlug($slug))->toBeNull()
        ->and(app(\App\Support\Api\EscoposApi::class)->emissivel('consultas:'.$slug))->toBeFalse()
        ->and(DocumentosPessoaApi::DOCS)->not->toContain($slug);
});

it('entrega crédito completo com PDF e devolve somente as bases que falharam', function () {
    [$ficha, $dono, $token] = contaPessoaDoc();
    config(['api.relatorios.credito_completo_contas' => [$ficha->id]]);
    $lote = lotePessoaDoc($dono, DocumentosPessoaApi::CREDITO_COMPLETO,
        ['credito_score_pf' => 9.90, 'serasa' => 9.90, 'quod_restritivo_acoes' => 2.99, 'protestos' => 4.90],
        ['credito_score_pf' => scoreComDivida(), 'serasa' => scoreComDivida(), 'quod_restritivo_acoes' => ['status' => 'INDETERMINADO'],
            'protestos' => ['status' => 'Positiva', 'total_registros' => 1, 'valor_total' => 'R$ 100,00']],
        array_fill_keys(['credito_score_pf', 'serasa', 'quod_restritivo_acoes', 'protestos'], ['status' => 'sucesso']));
    $resumo = $lote->resultado_resumo;
    $resumo['documento_parceiro']['marca'] = 'ficha';
    $lote->update(['resultado_resumo' => $resumo]);

    $this->getJson('/v1/documentos/'.$lote->id, hPessoaDoc($token))->assertOk()
        ->assertJsonPath('data.0.status', 'pronto')
        ->assertJsonPath('data.0.devolvido', 2.99)
        ->assertJsonPath('data.0.resultado.credito.total', 900.0)
        ->assertJsonPath('data.0.resultado.credito.protestos.valor', 100.0)
        ->assertJsonPath('data.0.resultado.credito.bases.2.respondeu', false)
        ->assertJsonPath('data.0.documento_url', "/v1/documentos/{$lote->id}/arquivo");
    $this->get('/v1/documentos/'.$lote->id.'/arquivo', hPessoaDoc($token))->assertOk();
});
