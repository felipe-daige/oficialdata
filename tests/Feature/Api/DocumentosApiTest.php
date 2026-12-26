<?php

use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/* API de documentos do ONR para parceiro isento (docs/plataforma/api/relatorios.md, "Documentos").
 * Nenhuma chamada paga: cartório, fontes e catálogo falsos. */

/** @return array{0: Account, 1: User, 2: string} */
function contaDocumentos(bool $isenta = true, bool $listada = true): array
{
    $owner = User::factory()->create(['credits' => 0]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'Ficha', ['consultas:todas'])['texto'];
    if ($listada) {
        config(['api.relatorios.contas' => [...config('api.relatorios.contas'), $conta->id]]);
    }
    if ($isenta) {
        config(['api.relatorios.isentas' => [...config('api.relatorios.isentas'), $conta->id]]);
    }

    return [$conta, $owner, $texto];
}

function hDocumentos(string $t): array
{
    return ['Authorization' => 'Bearer '.$t, 'Accept' => 'application/json'];
}

function corpoMatriculaDoc(array $s = []): array
{
    return array_replace_recursive(['imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS'],
        'solicitante' => ['documento' => '11144477735', 'nome' => 'MARIA DA SILVA']], $s);
}

function corpoPreviaDoc(array $s = []): array
{
    return array_replace(['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'uf' => 'SP', 'finalidade' => 'Inventário do pai dela'], $s);
}

/** Fontes falsas: emolumento por fonte e o motivo de venda travada (null = vende). */
function fontesDocFalsas(float $matricula = 44.10, float $certidao = 77.00, ?string $bloqueio = null): void
{
    $m = Mockery::mock(RegistradoresMatriculaFonte::class);
    $m->shouldReceive('contextoPedido')->andReturn(['preco' => ['emolumento' => $matricula]]);
    $m->shouldReceive('motivoVendaBloqueada')->andReturn($bloqueio);
    $c = Mockery::mock(RegistradoresCertidaoFonte::class);
    $c->shouldReceive('contextoPedido')->andReturn(['preco' => ['emolumento' => $certidao]]);
    $c->shouldReceive('motivoVendaBloqueada')->andReturn($bloqueio);
    $p = Mockery::mock(PesquisaPreviaBensFonte::class);
    $p->shouldReceive('motivoVendaBloqueada')->andReturn($bloqueio);
    $mapa = ['registradores_matricula_direta' => app(RegistradoresMatriculaDiretaFonte::class), 'registradores_matricula' => $m, 'registradores_certidao' => $c, 'pesquisa_previa_bens' => $p];
    $registry = Mockery::mock(FonteRegistry::class)->makePartial();
    $registry->shouldReceive('get')->andReturnUsing(fn (string $chave) => $mapa[$chave] ?? null);
    app()->instance(FonteRegistry::class, $registry);
}

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    config(['rpa.onr.cobertura_por_uf.SP.valor' => 7.62, 'api.relatorios.contas' => [], 'api.relatorios.isentas' => [],
        'api.relatorios.isentas_teto_dia' => 500]);
    // O catálogo fica com o registro de verdade (a matriz e o job leem as fontes reais); só a disponibilidade é forçada.
    // O preço e a trava de venda saem das fontes falsas, que a `DocumentosApi` pede ao registro do container.
    $cat = Mockery::mock(CatalogoFontesAvulsas::class, [app(FonteRegistry::class)])->makePartial();
    $cat->shouldReceive('chavesDisponiveis')->andReturn(['pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao']);
    app()->instance(CatalogoFontesAvulsas::class, $cat);
    fontesDocFalsas();
});

it('orça documento próprio para a Ficha sem somar o custo da revenda', function ($doc, $seletor, $taxa, $total) {
    config(['consultas.registradores.direta.protocolo.'.$seletor => true]);
    [, , $t] = contaDocumentos();
    $this->postJson('/v1/orcamento/documento/'.$doc, corpoMatriculaDoc(), hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.execucao', 0.0)->assertJsonPath('data.0.nosso', $taxa)
        ->assertJsonPath('data.0.desconto_sobre', $taxa)->assertJsonPath('data.0.total', $total);
})->with([['matricula', 'matricula', 29.9, 74.0], ['inteiro-teor', 'certidao', 39.9, 116.9]]);

it('orça a matrícula pelo preço do Gratuito, com o cartório separado', function () {
    [, $owner, $t] = contaDocumentos();
    $this->postJson('/v1/orcamento/documento/matricula', corpoMatriculaDoc(), hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.taxa', 29.9)->assertJsonPath('data.0.execucao', 0.48)->assertJsonPath('data.0.nosso', 30.38)
        ->assertJsonPath('data.0.emolumento', 44.1)->assertJsonPath('data.0.total', 74.48)
        ->assertJsonPath('data.0.desconto_sobre', 29.9)->assertJsonPath('data.0.piso', 14.9)->assertJsonPath('data.0.liberado', true);
    expect(ConsultaLote::count())->toBe(0)->and(app(SaldoService::class)->getBalance($owner->fresh()))->toEqual(0.0);
});

it('orça o inteiro teor com a taxa de certidão', function () {
    [, , $t] = contaDocumentos();
    $this->postJson('/v1/orcamento/documento/inteiro-teor', corpoMatriculaDoc(), hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.taxa', 39.9)->assertJsonPath('data.0.emolumento', 77.0)->assertJsonPath('data.0.total', 117.38)
        ->assertJsonPath('data.0.piso', 19.9);
});

it('orça a pesquisa prévia pelo valor do estado', function () {
    [, , $t] = contaDocumentos();
    $this->postJson('/v1/orcamento/documento/pesquisa-previa', corpoPreviaDoc(), hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.taxa', 29.9)->assertJsonPath('data.0.execucao', 0.0)->assertJsonPath('data.0.emolumento', 7.62)
        ->assertJsonPath('data.0.total', 37.52)->assertJsonPath('data.0.piso', 9.9);
});

it('não muda o preço se a conta parceira tiver plano', function () {
    [, $owner, $t] = contaDocumentos();
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $plano = App\Models\SubscriptionPlan::where('codigo', 'escritorio')->firstOrFail();
    App\Models\AccountSubscription::create(['user_id' => $owner->id, 'subscription_plan_id' => $plano->id, 'status' => App\Models\AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal', 'creditos_inclusos_saldo' => 0, 'saldo_mensal_contratado' => 0, 'asaas_subscription_id' => 'sub_doc', 'iniciada_em' => now(), 'renova_em' => now()->addMonth()]);
    // Pela conta dela, o Escritório pagaria a taxa do degrau (3,90): a API de documentos ignora o plano.
    expect(App\Support\Consultas\PrecoOnr::condicao('registradores_matricula', ['user_id' => $owner->id])['taxa'])->toBe(3.9);

    $this->postJson('/v1/orcamento/documento/matricula', corpoMatriculaDoc(), hDocumentos($t))->assertOk()->assertJsonPath('data.0.total', 74.48);
});

it('conta listada mas não isenta recebe 403', function () {
    [, , $t] = contaDocumentos(isenta: false);
    $this->postJson('/v1/orcamento/documento/matricula', corpoMatriculaDoc(), hDocumentos($t))->assertForbidden();
});

it('trava de venda da fonte vira liberado false com o motivo', function () {
    fontesDocFalsas(bloqueio: 'Caixa do cartório baixo.');
    [, , $t] = contaDocumentos();
    $this->postJson('/v1/orcamento/documento/matricula', corpoMatriculaDoc(), hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.liberado', false)->assertJsonPath('data.0.motivo', 'Caixa do cartório baixo.');
});

it('abre um lote a R$ 0, sem débito, com a referência e o preço da matrícula própria', function () {
    config(['consultas.registradores.direta.protocolo.matricula' => true]);
    Bus::fake();
    [, $owner, $t] = contaDocumentos();
    $protocolo = $this->postJson('/v1/documentos/matricula', corpoMatriculaDoc(['referencia' => 'ficha-1', 'emolumento_max' => 44.10]), hDocumentos($t))
        ->assertStatus(202)->assertJsonPath('header.price', 0.0)->assertJsonPath('header.billable', false)
        ->assertJsonPath('data.0.referencia', 'ficha-1')->assertJsonPath('data.0.status', 'processando')->json('data.0.protocolo');

    $lote = ConsultaLote::findOrFail((int) $protocolo);
    expect(ConsultaLote::count())->toBe(1)->and($lote->origem)->toBe(ConsultaLote::ORIGEM_PARCEIRO)->and((float) $lote->creditos_cobrados)->toBe(0.0)
        ->and($lote->user_id)->toBe($owner->id)->and($lote->fontes_selecionadas)->toBe(['registradores_matricula'])
        ->and(data_get($lote->resultado_resumo, 'documento_parceiro.referencia'))->toBe('ficha-1')
        ->and((float) data_get($lote->resultado_resumo, 'documento_parceiro.preco.total'))->toBe(74.0)
        ->and((float) data_get($lote->resultado_resumo, 'documento_parceiro.preco.execucao'))->toBe(0.0)
        ->and((float) data_get($lote->resultado_resumo, 'documento_parceiro.preco.emolumento'))->toBe(44.1)
        ->and(app(SaldoService::class)->getBalance($owner->fresh()))->toEqual(0.0);
    Bus::assertBatched(fn ($batch) => $batch->jobs->count() === 1);
});

it('mesma referência devolve o mesmo protocolo', function () {
    Bus::fake();
    [, , $t] = contaDocumentos();
    $corpo = corpoMatriculaDoc(['referencia' => 'ficha-7', 'emolumento_max' => 77.00]);
    $a = $this->postJson('/v1/documentos/inteiro-teor', $corpo, hDocumentos($t))->assertStatus(202)->json('data.0.protocolo');
    $b = $this->postJson('/v1/documentos/inteiro-teor', $corpo, hDocumentos($t))->assertStatus(202)->json('data.0.protocolo');

    expect($b)->toBe($a)->and(ConsultaLote::count())->toBe(1);
});

it('pesquisa prévia abre o lote da pessoa no estado, ligado à prévia', function () {
    Bus::fake();
    [, , $t] = contaDocumentos();
    $protocolo = $this->postJson('/v1/documentos/pesquisa-previa', corpoPreviaDoc(['referencia' => 'ficha-3', 'emolumento_max' => 7.62]), hDocumentos($t))
        ->assertStatus(202)->json('data.0.protocolo');

    expect(ConsultaLote::findOrFail((int) $protocolo)->fontes_selecionadas)->toBe(['pesquisa_previa_bens']);
    Bus::assertBatched(fn ($batch) => data_get($batch->jobs->first(), 'alvo.referencia_id') === (int) $protocolo
        && data_get($batch->jobs->first(), 'alvo.uf') === 'SP');
});

it('recusa se o cartório subiu depois do Pix', function () {
    Bus::fake();
    [, , $t] = contaDocumentos();
    $this->postJson('/v1/documentos/matricula', corpoMatriculaDoc(['referencia' => 'ficha-1', 'emolumento_max' => 40]), hDocumentos($t))
        ->assertStatus(422)->assertJsonPath('errors.0', fn ($m) => str_contains($m, 'subiu'));
    expect(ConsultaLote::count())->toBe(0);
});

it('o teto do dia soma relatórios e documentos', function () {
    Bus::fake();
    [, $owner, $t] = contaDocumentos();
    config(['api.relatorios.isentas_teto_dia' => 100]);
    ConsultaLote::create(['user_id' => $owner->id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'origem' => ConsultaLote::ORIGEM_PARCEIRO, 'tab_id' => 'doc-ficha-0', 'resultado_resumo' => ['documento_parceiro' => ['preco' => ['emolumento' => 60.0]]]]);

    $this->postJson('/v1/documentos/matricula', corpoMatriculaDoc(['referencia' => 'ficha-1', 'emolumento_max' => 44.10]), hDocumentos($t))
        ->assertStatus(202)->assertJsonPath('data.0.espera', 'cartorio');
    Bus::assertNothingBatched();
    expect(app(App\Services\Api\CartorioIsentoHoje::class)->valor(App\Models\Account::where('owner_user_id', $owner->id)->firstOrFail()))->toBe(60.0);
});

it('o fechamento preserva documento_parceiro', function () {
    [, $owner] = contaDocumentos();
    $lote = ConsultaLote::create(['user_id' => $owner->id, 'status' => ConsultaLote::STATUS_PROCESSANDO, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'origem' => ConsultaLote::ORIGEM_PARCEIRO, 'fontes_selecionadas' => ['registradores_matricula'],
        'resultado_resumo' => ['documento_parceiro' => ['referencia' => 'ficha-1', 'preco' => ['total' => 74.48]]]]);

    app(App\Services\Consultas\FecharLoteService::class)->fechar($lote->id, ['engine' => 'laravel', 'modo' => 'documento']);

    expect(data_get($lote->fresh()->resultado_resumo, 'documento_parceiro.referencia'))->toBe('ficha-1');
});

/** Lote de documento já fechado, com o bloco que a fonte deixou. */
function loteDocumento(User $owner, string $chave, array $bloco, array $meta = [], string $status = ConsultaLote::STATUS_CONCLUIDO): ConsultaLote
{
    $lote = ConsultaLote::create(['user_id' => $owner->id, 'status' => $status, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'origem' => ConsultaLote::ORIGEM_PARCEIRO, 'tab_id' => 'doc-ficha-'.random_int(1, 999999), 'fontes_selecionadas' => [$chave],
        'resultado_resumo' => ['documento_parceiro' => ['referencia' => 'ficha-1', 'chave' => $chave, 'preco' => ['taxa' => 29.9, 'execucao' => 0.48, 'emolumento' => 44.1, 'total' => 74.48]]]]);
    $cliente = App\Models\Cliente::create(['user_id' => $owner->id, 'tipo_pessoa' => 'PF', 'documento' => '111444777'.random_int(10, 99), 'nome' => 'MARIA', 'ativo' => true]);
    App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'cliente_id' => $cliente->id, 'alvo_tipo' => 'cliente',
        'resultado_dados' => [$chave => $bloco, '_fontes_meta' => $meta ? [$chave => $meta] : []], 'status' => App\Models\ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now()]);

    return $lote;
}

it('processando enquanto o lote não fechou', function () {
    [, $owner, $t] = contaDocumentos();
    $lote = loteDocumento($owner, 'registradores_matricula', [], status: ConsultaLote::STATUS_PROCESSANDO);

    $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.status', 'processando')->assertJsonPath('data.0.documento_url', null)->assertJsonPath('data.0.devolvido', 0.0);
});

it('inteiro teor em emissão segue processando, com o prazo do cartório', function () {
    [, $owner, $t] = contaDocumentos();
    $lote = loteDocumento($owner, 'registradores_certidao', ['status_consulta' => 'EM_EMISSAO']);

    $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.status', 'processando')->assertJsonPath('data.0.prazo', 'Até 4 horas úteis, conforme o cartório.');
});

it('pronto com o comprovante arquivado, e o arquivo baixa sem cobrar', function () {
    [, $owner, $t] = contaDocumentos();
    $caminho = "comprovantes/{$owner->id}/previa.pdf";
    Storage::disk('local')->put($caminho, '%PDF-1.4 previa');
    $lote = loteDocumento($owner, 'pesquisa_previa_bens', ['comprovante_arquivo' => $caminho, 'status_consulta' => 'CONCLUIDO']);

    $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.documento_url', "/v1/documentos/{$lote->id}/arquivo");
    expect($this->get('/v1/documentos/'.$lote->id.'/arquivo', hDocumentos($t))->assertOk()->streamedContent())->toBe('%PDF-1.4 previa');
});

it('matrícula pronta sai pelo mesmo corte do requerente da API de consultas', function () {
    [, $owner, $t] = contaDocumentos();
    $caminho = "comprovantes/{$owner->id}/matricula.pdf";
    Storage::disk('local')->put($caminho, '%PDF-1.4 matricula');
    $lote = loteDocumento($owner, 'registradores_matricula', ['comprovante_arquivo' => $caminho]);
    $corte = Mockery::mock(App\Services\Consultas\Cartorio\DocumentoSemRequerente::class);
    $cortado = tempnam(sys_get_temp_dir(), 'doc');
    file_put_contents($cortado, '%PDF-1.4 sem requerente');
    $corte->shouldReceive('resposta')->once()->withArgs(fn ($original) => str_ends_with($original, 'matricula.pdf'))
        ->andReturn(new Symfony\Component\HttpFoundation\BinaryFileResponse($cortado));
    app()->instance(App\Services\Consultas\Cartorio\DocumentoSemRequerente::class, $corte);

    $r = $this->get('/v1/documentos/'.$lote->id.'/arquivo', hDocumentos($t))->assertOk();
    expect($r->baseResponse->getFile()->getContent())->toBe('%PDF-1.4 sem requerente');
});

/* Leitura inclusa (15/12/2026): o parceiro pede `leitura: true`; o PDF sai na hora e a leitura vem depois. Sem IA aqui. */

function loteComLeitura(User $owner, bool $leitura = true): ConsultaLote
{
    $caminho = "comprovantes/{$owner->id}/matricula-lida.pdf";
    Storage::disk('local')->put($caminho, '%PDF-1.4 matricula lida');
    $lote = loteDocumento($owner, 'registradores_matricula', ['comprovante_arquivo' => $caminho]);
    $lote->update(['resultado_resumo' => array_replace_recursive((array) $lote->resultado_resumo, ['documento_parceiro' => ['leitura' => $leitura]])]);

    return $lote;
}

it('o pedido com leitura guarda o aviso no lote; sem o campo, ou em documento que não é matrícula, não guarda', function () {
    Bus::fake();
    [, , $t] = contaDocumentos();
    $extra = fn (string $ref) => ['referencia' => $ref, 'emolumento_max' => 77.0];

    $this->postJson('/v1/documentos/matricula', corpoMatriculaDoc($extra('ficha-1') + ['leitura' => true]), hDocumentos($t))->assertStatus(202);
    $this->postJson('/v1/documentos/matricula', corpoMatriculaDoc($extra('ficha-2')), hDocumentos($t))->assertStatus(202);
    $this->postJson('/v1/documentos/inteiro-teor', corpoMatriculaDoc($extra('ficha-3') + ['leitura' => true]), hDocumentos($t))->assertStatus(202);

    expect(ConsultaLote::orderBy('id')->get()->map(fn ($l) => data_get($l->resultado_resumo, 'documento_parceiro.leitura'))->all())->toBe([true, null, true]);
});

it('pronto com leitura: o PDF sai na hora, a leitura é pedida uma vez só, a R$ 0, e aparece como lendo', function () {
    Queue::fake();
    [, $owner, $t] = contaDocumentos();
    $lote = loteComLeitura($owner);

    foreach ([1, 2] as $vez) {
        $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk()
            ->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.leitura.estado', 'lendo');
    }

    Queue::assertPushedOn('parceiro', App\Jobs\LerMatriculaJob::class);
    Queue::assertPushed(App\Jobs\LerMatriculaJob::class, 1);
    $linha = App\Models\MatriculaLeitura::sole();
    expect($linha->origem)->toBe('documento')->and((float) $linha->valor_cobrado)->toBe(0.0)->and((float) $owner->fresh()->credits)->toBe(0.0);
});

it('leitura concluída sai com donos, ônus, alertas e a ressalva, sem trecho nem caminho de arquivo', function () {
    Queue::fake();
    [, $owner, $t] = contaDocumentos();
    $lote = loteComLeitura($owner);
    $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk();
    App\Models\MatriculaLeitura::sole()->update(['status' => 'concluida', 'alertas' => [['codigo' => 'alienacao_fiduciaria', 'nivel' => 'amarelo', 'texto' => 'Alienação em vigor.', 'atos' => ['R.5']]],
        'leitura' => ['documento' => ['emitido_em' => '2026-10-19', 'validade_dias' => 30, 'trecho' => 'SEGREDO'],
            'imovel' => ['matricula' => '555', 'endereco' => 'Rua A, 10', 'trecho' => 'SEGREDO'],
            'proprietarios_atuais' => [['nome' => 'MARIA PRADO', 'documento' => '11144477735', 'fracao' => '50%', 'ato' => 'R.4', 'falecido' => false, 'estado_civil' => 'casada',
                'regime_bens' => 'comunhão parcial', 'conjuge' => ['nome' => 'JOAO PRADO', 'documento' => null, 'trecho' => 'SEGREDO'], 'trecho' => 'SEGREDO']],
            'cadeia' => [['ato' => 'R.2'], ['ato' => 'R.4']],
            'onus_vigentes' => [['ato' => 'Av.5', 'tipo' => 'penhora', 'credor' => 'BANCO X', 'valor' => 'R$ 86.400,00', 'data' => '02/03/2024', 'trecho' => 'SEGREDO']],
            'onus_cancelados' => [['ato' => 'R.3', 'tipo' => 'hipoteca', 'credor' => 'BANCO Y', 'ato_cancelamento' => 'Av.4', 'trecho' => 'SEGREDO']]]]);

    $l = $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk()->json('data.0.leitura');

    expect($l['estado'])->toBe('concluida')
        ->and($l['documento'])->toBe(['emitido_em' => '2026-10-19', 'validade_dias' => 30])
        ->and($l['donos'][0])->toMatchArray(['nome' => 'MARIA PRADO', 'documento' => '11144477735', 'fracao' => '50%', 'estado_civil' => 'casada', 'regime_bens' => 'comunhão parcial', 'ato' => 'R.4'])
        ->and($l['donos'][0]['conjuge'])->toBe(['nome' => 'JOAO PRADO', 'documento' => null])
        ->and($l['onus_vigentes'][0])->toMatchArray(['tipo' => 'Penhora', 'credor' => 'BANCO X', 'valor' => 'R$ 86.400,00', 'ato' => 'Av.5'])
        ->and($l['onus_cancelados'][0])->toMatchArray(['tipo' => 'Hipoteca', 'ato_cancelamento' => 'Av.4'])
        ->and($l['transmissoes'])->toBe(2)->and($l['alertas'][0]['texto'])->toBe('Alienação em vigor.')
        ->and($l['ressalva'])->toContain('fé pública')
        // O trecho de cada ato sai em `atos` desde 16/12/2026; o caminho do arquivo, nunca.
        ->and(json_encode(array_diff_key($l, ['atos' => 1])))->not->toContain('SEGREDO')
        ->and(json_encode($l))->not->toContain('comprovantes');
});

it('leitura concluída traz quem já foi dono, uma vez cada, sem repetir o dono de hoje', function () {
    Queue::fake();
    [, $owner, $t] = contaDocumentos();
    $lote = loteComLeitura($owner);
    $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk();
    $joana = ['nome' => 'JOANA PRADO', 'documento' => '52998224725'];
    $banco = ['nome' => 'BANCO EXEMPLO', 'documento' => null];
    App\Models\MatriculaLeitura::sole()->update(['status' => 'concluida', 'alertas' => [], 'leitura' => ['imovel' => ['matricula' => '555'],
        'proprietarios_atuais' => [['nome' => 'Banco Exemplo', 'documento' => '11222333000181', 'ato' => 'R.-7/555']],
        'cadeia' => [
            ['ato' => 'R.-1/555', 'data' => '17/01/2013', 'transmitentes' => [$banco], 'adquirentes' => [$joana], 'trecho' => 'SEGREDO'],
            ['ato' => 'R.-3/555', 'data' => '10/02/2015', 'transmitentes' => [$joana], 'adquirentes' => [], 'trecho' => 'SEGREDO'],
            ['ato' => 'R.-5/555', 'data' => '14/11/2024', 'transmitentes' => [$joana, ['nome' => null, 'documento' => null]], 'adquirentes' => [], 'trecho' => 'SEGREDO'],
        ], 'onus_vigentes' => [], 'onus_cancelados' => []]]);

    $l = $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk()->json('data.0.leitura');

    expect($l['donos_anteriores'])->toBe([['nome' => 'JOANA PRADO', 'documento' => '52998224725', 'ate' => '14/11/2024', 'ato' => 'R.-5/555']])
        ->and(json_encode(array_diff_key($l, ['atos' => 1])))->not->toContain('SEGREDO');
});

it('documento ilegível ou leitura que falhou: indisponível, sem pedir de novo, e o PDF continua pronto', function (string $status) {
    Queue::fake();
    [, $owner, $t] = contaDocumentos();
    $lote = loteComLeitura($owner);
    $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk();
    App\Models\MatriculaLeitura::sole()->update(['status' => $status, 'motivo' => 'detalhe técnico']);

    $r = $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk()->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.leitura', ['estado' => 'indisponivel']);
    expect($r->getContent())->not->toContain('detalhe técnico');
    Queue::assertPushedOn('parceiro', App\Jobs\LerMatriculaJob::class);
    Queue::assertPushed(App\Jobs\LerMatriculaJob::class, 1);
})->with(['ilegivel', 'falhou']);

it('sem pedir a leitura, nada é lido e o campo vem nulo', function () {
    Queue::fake();
    [, $owner, $t] = contaDocumentos();
    $lote = loteComLeitura($owner, false);

    $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk()->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.leitura', null);
    Queue::assertNothingPushed();
});

/* "Já tenho a matrícula" (15/12/2026): o PDF que o cliente da Ficha enviou, lido pela mesma IA, sem cartório. */

function anexoLeitura(User $owner, string $bytes = '%PDF-1.4 matricula do cliente'): string
{
    $token = (string) Illuminate\Support\Str::uuid();
    Storage::disk('local')->put("anexos-onr/{$owner->id}/{$token}.pdf", $bytes);
    Storage::disk('local')->put("anexos-onr/{$owner->id}/{$token}.json", json_encode(['nome' => 'matricula.pdf', 'sha256' => hash('sha256', $bytes), 'tamanho' => strlen($bytes), 'ext' => 'pdf']));

    return $token;
}

it('pede a leitura do PDF enviado: uma leitura a R$ 0, e o mesmo pedido devolve o mesmo protocolo', function () {
    Queue::fake();
    [, $owner, $t] = contaDocumentos();
    $anexo = anexoLeitura($owner);

    $a = $this->postJson('/v1/documentos/leitura-matricula', ['anexo' => $anexo, 'referencia' => 'ficha-1'], hDocumentos($t))->assertStatus(202)
        ->assertJsonPath('data.0.status', 'processando')->assertJsonPath('data.0.documento_url', null)->json('data.0.protocolo');
    $b = $this->postJson('/v1/documentos/leitura-matricula', ['anexo' => $anexo, 'referencia' => 'ficha-1'], hDocumentos($t))->assertStatus(202)->json('data.0.protocolo');

    $linha = App\Models\MatriculaLeitura::sole();
    expect($a)->toBe($b)->and($a)->toBe((string) $linha->id)->and($linha->origem)->toBe('documento')->and((float) $linha->valor_cobrado)->toBe(0.0)
        ->and($linha->arquivo_path)->toStartWith("comprovantes/{$owner->id}/");
    Queue::assertPushedOn('parceiro', App\Jobs\LerMatriculaJob::class);
    Queue::assertPushed(App\Jobs\LerMatriculaJob::class, 1);
});

it('acompanha: pronto com a leitura e o PDF; ilegível falha com tudo devolvido; leitura de outra conta é 404', function () {
    Queue::fake();
    [, $owner, $t] = contaDocumentos();
    $id = $this->postJson('/v1/documentos/leitura-matricula', ['anexo' => anexoLeitura($owner), 'referencia' => 'ficha-2'], hDocumentos($t))->json('data.0.protocolo');
    $linha = App\Models\MatriculaLeitura::sole();

    $linha->update(['status' => 'concluida', 'alertas' => [], 'leitura' => ['imovel' => ['matricula' => '777'], 'proprietarios_atuais' => [['nome' => 'ANA', 'documento' => null, 'trecho' => 'x']],
        'cadeia' => [], 'onus_vigentes' => [], 'onus_cancelados' => []]]);
    $this->getJson("/v1/documentos/leitura-matricula/{$id}", hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.leitura.estado', 'concluida')->assertJsonPath('data.0.leitura.donos.0.nome', 'ANA')
        ->assertJsonPath('data.0.documento_url', "/v1/documentos/leitura-matricula/{$id}/arquivo");
    expect($this->get("/v1/documentos/leitura-matricula/{$id}/arquivo", hDocumentos($t))->assertOk()->streamedContent())->toBe('%PDF-1.4 matricula do cliente');

    $linha->update(['status' => 'ilegivel', 'motivo' => 'detalhe técnico']);
    $r = $this->getJson("/v1/documentos/leitura-matricula/{$id}", hDocumentos($t))->assertOk()->assertJsonPath('data.0.status', 'falhou');
    expect($r->json('data.0.devolvido'))->toEqual($r->json('data.0.preco'))->and($r->json('data.0.preco'))->toBeGreaterThan(0)
        ->and($r->getContent())->not->toContain('detalhe técnico');

    [, , $outro] = contaDocumentos();
    app('auth')->forgetGuards(); // o teste guarda o login da primeira conta entre as requisições
    $this->getJson("/v1/documentos/leitura-matricula/{$id}", hDocumentos($outro))->assertNotFound();
    $this->get("/v1/documentos/leitura-matricula/{$id}/arquivo", hDocumentos($outro))->assertNotFound();
});

/* Prazo dos PDFs que o cliente envia (15/12/2026): o original em 30 dias, a cópia lida e a explicação em 6 meses. */

function anexoAntigo(User $owner, int $dias, string $bytes = '%PDF-1.4 antigo'): string
{
    $token = (string) Illuminate\Support\Str::uuid();
    Storage::disk('local')->put("anexos-onr/{$owner->id}/{$token}.pdf", $bytes);
    Storage::disk('local')->put("anexos-onr/{$owner->id}/{$token}.json", json_encode(['nome' => 'a.pdf', 'sha256' => hash('sha256', $bytes),
        'tamanho' => strlen($bytes), 'ext' => 'pdf', 'enviado_em' => now()->subDays($dias)->toIso8601String()]));

    return $token;
}

it('apaga o PDF enviado depois de 30 dias, menos o que um pedido em andamento ainda usa', function () {
    $owner = User::factory()->create();
    $novo = anexoAntigo($owner, 29);
    $velho = anexoAntigo($owner, 31);
    $emUso = anexoAntigo($owner, 40);
    $pedidoMorto = anexoAntigo($owner, 40);
    $pedido = fn (string $estado, string $token, int $diasParado) => DB::table('certidao_pedidos')->insert(['user_id' => $owner->id, 'alvo_tipo' => 'imovel',
        'alvo_documento' => 'x', 'tipo' => 'cartorio', 'estado' => $estado, 'alvo_contexto' => json_encode(['titulo' => ['arquivo' => "anexos-onr/{$owner->id}/{$token}.pdf"]]),
        'created_at' => now()->subDays($diasParado), 'updated_at' => now()->subDays($diasParado)]);
    $pedido('ep_enviando', $emUso, 40);
    $pedido('ep_cancelada', $pedidoMorto, 35);

    $this->artisan('anexos:apagar-vencidos')->assertSuccessful();

    $existe = fn (string $t) => Storage::disk('local')->exists("anexos-onr/{$owner->id}/{$t}.pdf") || Storage::disk('local')->exists("anexos-onr/{$owner->id}/{$t}.json");
    expect($existe($novo))->toBeTrue()->and($existe($emUso))->toBeTrue()
        ->and($existe($velho))->toBeFalse()->and($existe($pedidoMorto))->toBeFalse();
});

it('depois de 6 meses apaga a cópia lida e a explicação; a API diz expirado e o mesmo PDF pode ser lido de novo', function () {
    Queue::fake();
    [, $owner, $t] = contaDocumentos();
    $anexo = anexoLeitura($owner);
    $id = $this->postJson('/v1/documentos/leitura-matricula', ['anexo' => $anexo, 'referencia' => 'ficha-9'], hDocumentos($t))->json('data.0.protocolo');
    $linha = App\Models\MatriculaLeitura::sole();
    $linha->update(['status' => 'concluida', 'alertas' => [['codigo' => 'x', 'texto' => 'y']], 'leitura' => ['proprietarios_atuais' => [['nome' => 'ANA', 'documento' => '52998224725']]]]);
    $copia = $linha->arquivo_path;
    // Leitura de matrícula comprada no cartório (não é PDF do cliente) não entra no prazo.
    Storage::disk('local')->put("comprovantes/{$owner->id}/matricula-comprada.pdf", '%PDF comprada');
    $comprada = App\Models\MatriculaLeitura::create(['account_id' => $linha->account_id, 'user_id' => $owner->id, 'arquivo_path' => "comprovantes/{$owner->id}/matricula-comprada.pdf",
        'arquivo_sha256' => hash('sha256', '%PDF comprada'), 'status' => 'concluida', 'leitura' => ['a' => 1], 'origem' => 'documento', 'valor_cobrado' => 0]);
    App\Models\MatriculaLeitura::query()->update(['created_at' => now()->subMonths(6)->subDay()]);

    $this->artisan('anexos:apagar-vencidos')->assertSuccessful();

    $linha->refresh();
    expect(Storage::disk('local')->exists($copia))->toBeFalse()
        ->and($linha->status)->toBe('apagada')->and($linha->leitura)->toBeNull()->and($linha->alertas)->toBeNull()
        ->and($comprada->fresh()->status)->toBe('concluida')->and(Storage::disk('local')->exists($comprada->arquivo_path))->toBeTrue();
    $r = $this->getJson("/v1/documentos/leitura-matricula/{$id}", hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.status', 'expirado')->assertJsonPath('data.0.documento_url', null)->assertJsonPath('data.0.devolvido', 0.0);
    expect($r->getContent())->not->toContain('ANA')->not->toContain('52998224725');
    $this->get("/v1/documentos/leitura-matricula/{$id}/arquivo", hDocumentos($t))->assertNotFound();

    // O cliente manda o mesmo PDF de novo: lê outra vez, no mesmo protocolo.
    $this->postJson('/v1/documentos/leitura-matricula', ['anexo' => anexoLeitura($owner), 'referencia' => 'ficha-10'], hDocumentos($t))->assertStatus(202)
        ->assertJsonPath('data.0.protocolo', $id)->assertJsonPath('data.0.status', 'processando');
    expect($linha->fresh()->status)->toBe('pendente');
    Queue::assertPushed(App\Jobs\LerMatriculaJob::class, 2);
});

it('anexo que não é da conta, não é PDF ou não existe é recusado sem ler nada', function () {
    Queue::fake();
    [, $owner, $t] = contaDocumentos();
    $alheio = anexoLeitura(User::factory()->create());

    $this->postJson('/v1/documentos/leitura-matricula', ['anexo' => $alheio, 'referencia' => 'ficha-3'], hDocumentos($t))->assertStatus(422);
    $this->postJson('/v1/documentos/leitura-matricula', ['anexo' => (string) Illuminate\Support\Str::uuid(), 'referencia' => 'ficha-4'], hDocumentos($t))->assertStatus(422);
    $this->postJson('/v1/documentos/leitura-matricula', ['anexo' => 'nao-e-uuid', 'referencia' => 'ficha-5'], hDocumentos($t))->assertStatus(422);
    expect(App\Models\MatriculaLeitura::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('falhou sem cobrança do cartório devolve tudo', function () {
    [, $owner, $t] = contaDocumentos();
    $lote = loteDocumento($owner, 'registradores_matricula', ['mensagem' => 'Matrícula não encontrada no cartório.'], ['billable' => false, 'status' => 'fatal']);

    $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.status', 'falhou')->assertJsonPath('data.0.em_conferencia', false)
        ->assertJsonPath('data.0.devolvido', 74.48)->assertJsonPath('data.0.motivo', 'Matrícula não encontrada no cartório.');
    $this->get('/v1/documentos/'.$lote->id.'/arquivo', hDocumentos($t))->assertNotFound();
});

it('falhou com sinal de cobrança fica em conferência', function () {
    [, $owner, $t] = contaDocumentos();
    $lote = loteDocumento($owner, 'registradores_matricula', [], ['billable' => false, 'status' => 'fatal']);
    App\Models\ProvedorCusto::create(['provedor' => 'onr', 'slug' => 'visualizacao', 'fonte_chave' => 'registradores_matricula', 'custo_reais' => 44.10,
        'billable' => true, 'consulta_lote_id' => $lote->id, 'created_at' => now()]);

    $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.status', 'falhou')->assertJsonPath('data.0.em_conferencia', true)->assertJsonPath('data.0.devolvido', 0.0);
});

it('protocolo de outra conta ou lote que não é documento dá 404', function () {
    [, $owner, $t] = contaDocumentos();
    $outro = User::factory()->create();
    $alheio = loteDocumento($outro, 'registradores_matricula', []);
    $daTela = ConsultaLote::create(['user_id' => $owner->id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1, 'creditos_cobrados' => 0]);

    $this->getJson('/v1/documentos/'.$alheio->id, hDocumentos($t))->assertNotFound();
    $this->getJson('/v1/documentos/'.$daTela->id, hDocumentos($t))->assertNotFound();
});

it('quem pede só é exigido no pedido, não no orçamento', function () {
    Bus::fake();
    [, , $t] = contaDocumentos();
    $semSolicitante = array_diff_key(corpoMatriculaDoc(), ['solicitante' => 1]);

    $this->postJson('/v1/orcamento/documento/matricula', $semSolicitante, hDocumentos($t))->assertOk()->assertJsonPath('data.0.total', 74.48);
    $this->postJson('/v1/documentos/matricula', $semSolicitante + ['referencia' => 'ficha-1', 'emolumento_max' => 44.10], hDocumentos($t))->assertStatus(422);
    expect(ConsultaLote::count())->toBe(0);
});

/* Certidão de IPTU (07/12/2026): prefeitura, não cartório. Preço fechado de R$ 7,90, sem emolumento. */

function iptuDoc(): void
{
    config(['consultas.cnd_imovel_municipal.municipios' => ['es:vila-velha' => ['nome' => 'Vila Velha', 'uf' => 'ES', 'base_url' => 'https://tributos.vilavelha.teste', 'sistema' => 'tributos_web']],
        'advocacia.fontes_publicas_liberadas' => [...(array) config('advocacia.fontes_publicas_liberadas'), 'cnd_imovel_municipal']]);
    $registry = app(FonteRegistry::class);
    $real = $registry->get('cnd_imovel_municipal') ?? new App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte;
    $outro = Mockery::mock(FonteRegistry::class)->makePartial();
    $outro->shouldReceive('get')->andReturnUsing(fn (string $chave) => $chave === 'cnd_imovel_municipal' ? $real : $registry->get($chave));
    app()->instance(FonteRegistry::class, $outro);
    $cat = Mockery::mock(CatalogoFontesAvulsas::class, [app(FonteRegistry::class)])->makePartial();
    $cat->shouldReceive('chavesDisponiveis')->andReturn(['cnd_imovel_municipal']);
    app()->instance(CatalogoFontesAvulsas::class, $cat);
}

function corpoIptuDoc(array $s = []): array
{
    return array_replace_recursive(['imovel' => ['prefeitura' => 'es:vila-velha', 'inscricao' => '01.02.0003.0004.001'],
        'proprietario' => ['documento' => '11144477735', 'nome' => 'MARIA DA SILVA']], $s);
}

it('orça a certidão de IPTU a preço fechado, sem cartório e sem desconto', function () {
    iptuDoc();
    [, , $t] = contaDocumentos();
    $this->postJson('/v1/orcamento/documento/certidao-iptu', corpoIptuDoc(), hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.taxa', 7.9)->assertJsonPath('data.0.execucao', 0.0)->assertJsonPath('data.0.nosso', 7.9)
        ->assertJsonPath('data.0.emolumento', 0.0)->assertJsonPath('data.0.total', 7.9)
        ->assertJsonPath('data.0.desconto_sobre', 0.0)->assertJsonPath('data.0.liberado', true);
    expect(ConsultaLote::count())->toBe(0);
});

it('IPTU de cidade fora da lista ou sem inscrição é recusado na porta', function (array $corpo) {
    iptuDoc();
    [, , $t] = contaDocumentos();
    $this->postJson('/v1/orcamento/documento/certidao-iptu', $corpo, hDocumentos($t))->assertStatus(422);
})->with([
    'cidade fora' => [corpoIptuDoc(['imovel' => ['prefeitura' => 'sp:sao-paulo']])],
    'sem inscrição' => [corpoIptuDoc(['imovel' => ['inscricao' => '']])],
    'sem proprietário' => [array_diff_key(corpoIptuDoc(), ['proprietario' => 1])],
]);

it('pede a certidão de IPTU: lote a R$ 0 na prefeitura, com a inscrição e o proprietário', function () {
    Bus::fake();
    iptuDoc();
    [, $owner, $t] = contaDocumentos();
    $protocolo = $this->postJson('/v1/documentos/certidao-iptu', corpoIptuDoc(['referencia' => 'ficha-9', 'emolumento_max' => 0]), hDocumentos($t))
        ->assertStatus(202)->assertJsonPath('data.0.status', 'processando')->json('data.0.protocolo');

    $lote = ConsultaLote::findOrFail((int) $protocolo);
    expect($lote->fontes_selecionadas)->toBe(['cnd_imovel_municipal'])->and((float) $lote->creditos_cobrados)->toBe(0.0)
        ->and((float) data_get($lote->resultado_resumo, 'documento_parceiro.preco.total'))->toBe(7.9)
        ->and(app(SaldoService::class)->getBalance($owner->fresh()))->toEqual(0.0);
    $fonte = app(FonteRegistry::class)->get('cnd_imovel_municipal');
    $alvo = Bus::batched(fn () => true)[0]->jobs->first()->alvo ?? null;
    expect($alvo)->not->toBeNull()->and($fonte->params($alvo))->toMatchArray(['municipio' => 'Vila Velha', 'uf' => 'ES', 'documento_proprietario' => '11144477735']);
});

it('IPTU que a prefeitura não emitiu devolve tudo, sem conferência', function (array $bloco, array $meta) {
    iptuDoc();
    [, $owner, $t] = contaDocumentos();
    $lote = loteDocumento($owner, 'cnd_imovel_municipal', $bloco, $meta);

    $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.status', 'falhou')->assertJsonPath('data.0.em_conferencia', false)
        ->assertJsonPath('data.0.devolvido', 74.48)->assertJsonPath('data.0.motivo', $bloco['mensagem']);
})->with([
    'inscrição desconhecida' => [['status' => 'NAO_ENCONTRADA', 'mensagem' => 'A prefeitura não encontrou imóvel com esta inscrição.'], ['billable' => true, 'status' => 'nao_encontrado']],
    'respondeu sem o PDF' => [['status' => 'INDETERMINADO', 'emitida' => false, 'mensagem' => 'A prefeitura não emitiu a certidão.'], ['billable' => true, 'status' => 'sucesso']],
]);

it('IPTU pronto baixa o PDF da prefeitura como veio', function () {
    iptuDoc();
    [, $owner, $t] = contaDocumentos();
    $caminho = "comprovantes/{$owner->id}/iptu.pdf";
    Storage::disk('local')->put($caminho, '%PDF-1.4 iptu');
    $lote = loteDocumento($owner, 'cnd_imovel_municipal', ['status' => 'Negativa', 'emitida' => true, 'comprovante_arquivo' => $caminho]);

    $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk()->assertJsonPath('data.0.status', 'pronto');
    expect($this->get('/v1/documentos/'.$lote->id.'/arquivo', hDocumentos($t))->assertOk()->streamedContent())->toBe('%PDF-1.4 iptu');
});

/* CIB do imóvel (22/12/2026): Receita, não cartório. Preço fechado de R$ 4,90, sem emolumento. */

function cibDoc(bool $liberada = true): void
{
    if ($liberada) {
        config(['advocacia.fontes_publicas_liberadas' => [...(array) config('advocacia.fontes_publicas_liberadas'), 'cib_imovel']]);
    }
    $registry = app(FonteRegistry::class);
    $real = new App\Services\Consultas\Fontes\Advocacia\CibImovelFonte;
    $outro = Mockery::mock(FonteRegistry::class)->makePartial();
    $outro->shouldReceive('get')->andReturnUsing(fn (string $chave) => $chave === 'cib_imovel' ? $real : $registry->get($chave));
    app()->instance(FonteRegistry::class, $outro);
    $cat = Mockery::mock(CatalogoFontesAvulsas::class, [app(FonteRegistry::class)])->makePartial();
    $cat->shouldReceive('chavesDisponiveis')->andReturn($liberada ? ['cib_imovel'] : []);
    app()->instance(CatalogoFontesAvulsas::class, $cat);
}

function corpoCibDoc(array $imovel = ['cib' => 'vq9gcfq-1'], array $s = []): array
{
    return array_replace(['imovel' => $imovel, 'solicitante' => ['documento' => '11144477735', 'nome' => 'MARIA DA SILVA']], $s);
}

it('orça o CIB a R$ 4,90 fechado, sem cartório e sem desconto', function () {
    cibDoc();
    [, , $t] = contaDocumentos();
    $this->postJson('/v1/orcamento/documento/cib', corpoCibDoc(), hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.taxa', 4.9)->assertJsonPath('data.0.emolumento', 0.0)->assertJsonPath('data.0.total', 4.9)
        ->assertJsonPath('data.0.desconto_sobre', 0.0)->assertJsonPath('data.0.liberado', true);
    expect(ConsultaLote::count())->toBe(0);
});

it('CIB sem código e sem inscrição completa é recusado com a frase', function (array $imovel) {
    cibDoc();
    [, , $t] = contaDocumentos();
    $this->postJson('/v1/orcamento/documento/cib', corpoCibDoc($imovel), hDocumentos($t))->assertStatus(422)
        ->assertJsonFragment(['Informe o CIB ou a cidade, a UF e a inscrição do IPTU.']);
})->with([
    'vazio' => [[]],
    'CIB curto' => [['cib' => '123']],
    'sem UF' => [['municipio' => 'Dourados', 'inscricao' => '1000']],
]);

it('com a fonte fechada o CIB não está à venda', function () {
    cibDoc(liberada: false);
    [, , $t] = contaDocumentos();
    $this->postJson('/v1/orcamento/documento/cib', corpoCibDoc(), hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.liberado', false)->assertJsonPath('data.0.motivo', 'Este documento não está à venda agora.');
});

it('pede o CIB pela inscrição: lote a R$ 0 com quem pede, e a fonte recebe cidade, UF e inscrição', function () {
    Bus::fake();
    cibDoc();
    [, $owner, $t] = contaDocumentos();
    $corpo = corpoCibDoc(['municipio' => ' Dourados ', 'uf' => 'MS', 'inscricao' => '01.02.003'], ['referencia' => 'ficha-cib-1', 'emolumento_max' => 0]);
    $protocolo = $this->postJson('/v1/documentos/cib', $corpo, hDocumentos($t))->assertStatus(202)->json('data.0.protocolo');
    $outra = $this->postJson('/v1/documentos/cib', $corpo, hDocumentos($t))->assertStatus(202)->json('data.0.protocolo');

    $lote = ConsultaLote::findOrFail((int) $protocolo);
    expect($outra)->toBe($protocolo)->and(ConsultaLote::count())->toBe(1)
        ->and($lote->fontes_selecionadas)->toBe(['cib_imovel'])->and((float) $lote->creditos_cobrados)->toBe(0.0)
        ->and((float) data_get($lote->resultado_resumo, 'documento_parceiro.preco.total'))->toBe(4.9)
        ->and(app(SaldoService::class)->getBalance($owner->fresh()))->toEqual(0.0);
    $alvo = Bus::batched(fn () => true)[0]->jobs->first()->alvo ?? null;
    expect($alvo)->not->toBeNull()
        ->and((new App\Services\Consultas\Fontes\Advocacia\CibImovelFonte)->params($alvo))->toBe(['municipio' => 'Dourados', 'uf' => 'MS', 'inscricao' => '01.02.003'])
        ->and($alvo['documento'])->toBe('11144477735');
});

it('CIB sem solicitante válido usa a pessoa da conta ou o documento padrão, na fila parceira', function (?string $cpf, ?string $cnpj, string $esperado) {
    Bus::fake();
    cibDoc();
    [, $owner, $t] = contaDocumentos();
    $owner->update(compact('cpf', 'cnpj'));
    config(['api.relatorios.cib_documento_padrao' => '00000000000191']);

    $corpo = ['imovel' => ['cib' => 'VQ9GCFQ1'], 'referencia' => 'ficha-cib-2', 'emolumento_max' => 0];
    if ($cnpj !== null) {
        $corpo['solicitante'] = ['documento' => 'invalido', 'nome' => 'Outro nome'];
    }
    $this->postJson('/v1/documentos/cib', $corpo, hDocumentos($t))->assertStatus(202);

    Bus::assertBatched(fn ($batch) => $batch->queue() === 'parceiro' && $batch->jobs->first()->alvo['documento'] === $esperado);
})->with([
    ['52998224725', null, '52998224725'],
    [null, '11222333000181', '11222333000181'],
    [null, null, '00000000000191'],
]);

it('matrícula continua exigindo quem pede mesmo com CPF na conta', function () {
    Bus::fake();
    [, $owner, $t] = contaDocumentos();
    $owner->update(['cpf' => '52998224725']);
    $corpo = corpoMatriculaDoc(['referencia' => 'ficha-mat', 'emolumento_max' => 50]);
    unset($corpo['solicitante']);
    $this->postJson('/v1/documentos/matricula', $corpo, hDocumentos($t))->assertStatus(422);
    expect(ConsultaLote::count())->toBe(0);
});

it('CIB sem cadastro na origem fica pronto com o comprovante, sem devolver, e diz que não achou', function () {
    cibDoc();
    [, $owner, $t] = contaDocumentos();
    $caminho = "comprovantes/{$owner->id}/cib.pdf";
    Storage::disk('local')->put($caminho, '%PDF-1.4 cib');
    $lote = loteDocumento($owner, 'cib_imovel', ['status_consulta' => 'NAO_ENCONTRADO', 'mensagem' => 'A prefeitura ainda não enviou este imóvel ao CIB.',
        'comprovante_arquivo' => $caminho], ['billable' => false, 'status' => 'nao_encontrado']);

    $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.devolvido', 0.0)
        ->assertJsonPath('data.0.resultado.encontrado', false)
        ->assertJsonPath('data.0.resultado.mensagem', 'A prefeitura ainda não enviou este imóvel ao CIB.')
        ->assertJsonPath('data.0.resultado.aviso_dono', 'O CIB não mostra o dono. Para saber quem é o dono, peça a matrícula.');
});

it('CIB pronto devolve o cadastro com área não informada nula', function () {
    cibDoc();
    [, $owner, $t] = contaDocumentos();
    $caminho = "comprovantes/{$owner->id}/cib-ok.pdf";
    Storage::disk('local')->put($caminho, '%PDF-1.4 cib');
    $lote = loteDocumento($owner, 'cib_imovel', ['status_consulta' => 'SUCESSO', 'cib' => 'VQ9GCFQ-1', 'situacao' => 'Ativa', 'area_construida' => 100.0,
        'comprovante_arquivo' => $caminho], ['billable' => false, 'status' => 'sucesso']);

    $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.resultado.encontrado', true)
        ->assertJsonPath('data.0.resultado.cib', 'VQ9GCFQ-1')->assertJsonPath('data.0.resultado.situacao', 'Ativa')
        ->assertJsonPath('data.0.resultado.area_construida', 100)->assertJsonPath('data.0.resultado.area_terreno', null)
        ->assertJsonPath('data.0.documento_url', "/v1/documentos/{$lote->id}/arquivo");
});

it('CIB que falhou sem arquivo devolve tudo, sem conferência', function () {
    cibDoc();
    [, $owner, $t] = contaDocumentos();
    $lote = loteDocumento($owner, 'cib_imovel', [], ['billable' => false, 'status' => 'fatal']);

    $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.status', 'falhou')->assertJsonPath('data.0.em_conferencia', false)
        ->assertJsonPath('data.0.devolvido', 74.48)->assertJsonPath('data.0.motivo', 'A Receita não respondeu à consulta do CIB.');
});

/* Mapa da propriedade rural (24/12/2026): bases públicas pelo CAR, sem cartório, preço fechado; a Ficha não paga. */

const CAR_MAPA_DOC = 'BA-2917359-78A2C7F33650417A8E3E2D852A491FFE';

/** O registro e o catálogo falsos do `beforeEach` não têm o mapa; a fonte é a real (aberta em produção desde #829). */
function mapaDoc(bool $liberada = true): void
{
    $registry = app(FonteRegistry::class);
    $real = new App\Services\Consultas\Fontes\Advocacia\MapaPropriedadeFonte;
    $outro = Mockery::mock(FonteRegistry::class)->makePartial();
    $outro->shouldReceive('get')->andReturnUsing(fn (string $chave) => $chave === 'mapa_propriedade' ? $real : $registry->get($chave));
    app()->instance(FonteRegistry::class, $outro);
    $cat = Mockery::mock(CatalogoFontesAvulsas::class, [app(FonteRegistry::class)])->makePartial();
    $cat->shouldReceive('chavesDisponiveis')->andReturn($liberada ? ['mapa_propriedade'] : []);
    app()->instance(CatalogoFontesAvulsas::class, $cat);
}

it('orça o mapa da propriedade a R$ 4,90 fechado e recusa CAR fora do formato', function () {
    mapaDoc();
    [, , $t] = contaDocumentos();
    $this->postJson('/v1/orcamento/documento/mapa-propriedade', ['imovel' => ['car' => ' ba-2917359-78a2c7f33650417a8e3e2d852a491ffe ']], hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.motivo', null)->assertJsonPath('data.0.total', 4.9)->assertJsonPath('data.0.emolumento', 0.0)->assertJsonPath('data.0.liberado', true);
    $this->postJson('/v1/orcamento/documento/mapa-propriedade', ['imovel' => ['car' => 'BA-123']], hDocumentos($t))->assertStatus(422)
        ->assertJsonFragment(['Confira o número do CAR: UF, código do município e o código do imóvel, como BA-2917359-1E24...']);
    expect(ConsultaLote::count())->toBe(0);
});

it('com o mapa fora do catálogo ele não está à venda', function () {
    mapaDoc(liberada: false);
    [, , $t] = contaDocumentos();
    $this->postJson('/v1/orcamento/documento/mapa-propriedade', ['imovel' => ['car' => CAR_MAPA_DOC]], hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.liberado', false)->assertJsonPath('data.0.motivo', 'Este documento não está à venda agora.');
});

it('pede o mapa: lote a R$ 0 na fila parceira, com o CAR normalizado e a UF dele', function () {
    Bus::fake();
    mapaDoc();
    [, $owner, $t] = contaDocumentos();
    $owner->update(['cpf' => '52998224725']);
    config(['api.relatorios.fila' => 'parceiro']);
    $corpo = ['imovel' => ['car' => strtolower(CAR_MAPA_DOC)], 'referencia' => 'ficha-mapa-1', 'emolumento_max' => 0];
    $protocolo = $this->postJson('/v1/documentos/mapa-propriedade', $corpo, hDocumentos($t))->assertStatus(202)->json('data.0.protocolo');
    $this->postJson('/v1/documentos/mapa-propriedade', $corpo, hDocumentos($t))->assertStatus(202)->assertJsonPath('data.0.protocolo', $protocolo);

    $lote = ConsultaLote::findOrFail((int) $protocolo);
    expect(ConsultaLote::count())->toBe(1)->and($lote->fontes_selecionadas)->toBe(['mapa_propriedade'])
        ->and((float) $lote->creditos_cobrados)->toBe(0.0)
        ->and((float) data_get($lote->resultado_resumo, 'documento_parceiro.preco.total'))->toBe(4.9)
        ->and(app(SaldoService::class)->getBalance($owner->fresh()))->toEqual(0.0);
    Bus::assertBatched(fn ($batch) => $batch->queue() === 'parceiro'
        && (new App\Services\Consultas\Fontes\Advocacia\MapaPropriedadeFonte)->params($batch->jobs->first()->alvo) === ['car' => CAR_MAPA_DOC]
        && $batch->jobs->first()->alvo['uf'] === 'BA' && $batch->jobs->first()->alvo['documento'] === '52998224725');
});

it('mapa pronto devolve o resumo por tema e o PDF; sem PDF, falha e devolve tudo', function () {
    [, $owner, $t] = contaDocumentos();
    $caminho = "comprovantes/{$owner->id}/mapa.pdf";
    Storage::disk('local')->put($caminho, '%PDF-1.4 mapa');
    $lote = loteDocumento($owner, 'mapa_propriedade', ['status_consulta' => 'SUCESSO', 'identificadores' => ['car' => CAR_MAPA_DOC],
        'imovel' => ['car' => CAR_MAPA_DOC, 'municipio' => 'Jaborandi', 'area_sicar_ha' => 5534.2, 'area_calculada_ha' => 5531.9, 'resolucao_estimativa_ha' => 23.06,
            'geometria' => ['type' => 'Polygon', 'coordinates' => [[[-45.837883049, -13.89767363], [-45.76468, -13.97635], [-45.79825, -14.0022], [-45.837883049, -13.89767363]]]]],
        'parcial' => false,
        'temas' => [
            'credito' => ['total' => 1, 'valor_total' => 2929995, 'a_vencer' => 0, 'faltantes' => [], 'omitidas' => 0, 'camadas_selecionadas' => ['x'],
                'feicoes' => [['banco' => 'BCO DO BRASIL S.A.', 'valor' => 2929995, 'vencimento' => '2021-07-15', 'geometria' => ['type' => 'Polygon', 'coordinates' => []]]]],
            'prodes' => ['total' => 2, 'faltantes' => [], 'recortes' => [2008 => ['area_estimativa_ha' => 553.4, 'percentual_estimativa' => 10]], 'feicoes' => [
                ['ano' => 2008, 'geometria' => ['type' => 'Polygon', 'coordinates' => [[[-45.8, -13.9], [-45.79, -13.9], [-45.79, -13.91], [-45.8, -13.9]]]]],
                ['ano' => 2012, 'geometria' => ['type' => 'MultiPolygon', 'coordinates' => [[[[-45.81, -13.95], [-45.8, -13.95], [-45.8, -13.96], [-45.81, -13.95]]]]]]]],
            'sigef' => ['total' => 1, 'faltantes' => [], 'feicoes' => [['matricula' => '7590', 'cns' => '00.756-7', 'nome' => 'Fazenda Jatobá VII']]],
            'tema_inventado' => ['total' => 9],
        ],
        'pessoas' => ['total' => 0, 'lista' => [], 'faltantes' => [], 'omitidas' => 0],
        'resumo' => ['Embargo' => 'nenhum', 'Crédito rural com recurso público' => 'sim (2 operação(ões))'], 'comprovante_arquivo' => $caminho],
        ['billable' => false, 'status' => 'sucesso']);

    $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.devolvido', 0.0)
        ->assertJsonPath('data.0.resultado.car', CAR_MAPA_DOC)->assertJsonPath('data.0.resultado.area_ha', 5534.2)
        ->assertJsonPath('data.0.resultado.resumo.1', ['tema' => 'Crédito rural com recurso público', 'texto' => 'sim (2 operação(ões))'])
        ->assertJsonPath('data.0.documento_url', "/v1/documentos/{$lote->id}/arquivo");

    // A tela do parceiro: contorno arredondado, só as manchas depois de 2008 e os temas sem geometria.
    Http::fake([
        'justicaabertaapi.cnj.jus.br/v1/api/serventias/007567/localizacao' => Http::response(['cidade' => ['uf' => 'BA', 'nome' => 'Coribe']]),
        'justicaabertaapi.cnj.jus.br/v1/api/serventias/007567' => Http::response(['denominacao_fantasia' => 'SERVENTIA EXTRAJUDICIAL DE OFICIO ÚNICO', 'atribuicoes' => 'Registro de Imóveis']),
    ]);
    $r = $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->json('data.0.resultado');
    expect($r['uf'])->toBe('BA')->and($r['municipio'])->toBe('Jaborandi')->and($r['resolucao_ha'])->toBe(23.06)
        ->and($r['contorno'][0])->toBe([-45.83788, -13.89767])->and($r['manchas'])->toHaveCount(1)
        ->and($r['manchas'][0][0])->toBe([-45.81, -13.95])
        ->and(array_keys($r['temas']))->toEqualCanonicalizing(['credito', 'prodes', 'sigef'])
        // A parcela do SIGEF leva o cartório do CNS (sem a linha no catálogo, sem número).
        ->and($r['temas']['sigef']['itens'][0]['cartorio'])->toBe(['cns' => '00.756-7', 'nome' => 'Ofício único de Coribe', 'cidade' => 'Coribe', 'uf' => 'BA', 'cartorio' => null])
        ->and($r['temas']['credito'])->toMatchArray(['total' => 1, 'valor_total' => 2929995, 'a_vencer' => 0])
        ->and($r['temas']['credito'])->not->toHaveKey('camadas_selecionadas')
        ->and($r['temas']['credito']['itens'][0])->toBe(['banco' => 'BCO DO BRASIL S.A.', 'valor' => 2929995, 'vencimento' => '2021-07-15'])
        ->and($r['temas']['prodes']['recortes'][2008]['area_estimativa_ha'])->toBe(553.4)
        ->and($r['pessoas'])->toBe(['total' => 0, 'faltantes' => [], 'lista' => []]);

    $falhou = loteDocumento($owner, 'mapa_propriedade', ['status_consulta' => 'INDETERMINADO', 'mensagem' => ''], ['billable' => false, 'status' => 'indeterminado']);
    $this->getJson('/v1/documentos/'.$falhou->id, hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.status', 'falhou')->assertJsonPath('data.0.em_conferencia', false)
        ->assertJsonPath('data.0.devolvido', 74.48)->assertJsonPath('data.0.motivo', 'Os órgãos públicos não responderam ao mapa da propriedade.');
});

/* CCIR do Incra (25/12/2026): robô próprio pelo código do imóvel, sede e titular; sem cartório, preço fechado. */

/** A vendida real e a direta com a fila do atendente falsa (viva ou parada), no registro e no catálogo do teste. */
function ccirDoc(bool $vivo = true, bool $liberada = true): void
{
    $fila = new class($vivo) extends App\Services\Consultas\Incra\CcirFila
    {
        public function __construct(private bool $vivo) {}

        public function atendenteVivo(): bool
        {
            return $this->vivo;
        }
    };
    $vendida = new App\Services\Consultas\Fontes\Advocacia\SncrCcirFonte;
    $direta = new App\Services\Consultas\Fontes\Advocacia\SncrCcirDiretaFonte($fila);
    $registry = app(FonteRegistry::class);
    $outro = Mockery::mock(FonteRegistry::class)->makePartial();
    $outro->shouldReceive('get')->andReturnUsing(fn (string $chave) => match ($chave) {
        'sncr_ccir' => $vendida, 'sncr_ccir_direta' => $direta, default => $registry->get($chave),
    });
    $outro->shouldReceive('bloqueioHumano')->andReturn(false);
    app()->instance(FonteRegistry::class, $outro);
    $cat = Mockery::mock(CatalogoFontesAvulsas::class, [app(FonteRegistry::class)])->makePartial();
    $cat->shouldReceive('chavesDisponiveis')->andReturn($liberada ? ['sncr_ccir'] : []);
    app()->instance(CatalogoFontesAvulsas::class, $cat);
    config(['advocacia.fontes_publicas_liberadas' => ['sncr_ccir_direta']]);
}

function corpoCcirDoc(array $s = []): array
{
    return array_replace_recursive(['imovel' => ['codigo' => '908.070.000.175-6', 'uf' => 'MS', 'municipio' => 'Sonora'],
        'titular' => ['documento' => '11144477735', 'nome' => 'JOSE DA SILVA']], $s);
}

it('orça o CCIR a R$ 4,90 fechado com o robô vivo; parado ou sem código válido, não vende', function () {
    ccirDoc();
    [, , $t] = contaDocumentos();
    $this->postJson('/v1/orcamento/documento/ccir', corpoCcirDoc(), hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.motivo', null)->assertJsonPath('data.0.total', 4.9)->assertJsonPath('data.0.emolumento', 0.0)->assertJsonPath('data.0.liberado', true);
    $this->postJson('/v1/orcamento/documento/ccir', corpoCcirDoc(['imovel' => ['codigo' => '123']]), hDocumentos($t))->assertStatus(422)
        ->assertJsonFragment(['Confira o código do imóvel no Incra: 13 números, como 908.070.000.175-6.']);
    $this->postJson('/v1/orcamento/documento/ccir', ['imovel' => ['codigo' => '9080700001756', 'uf' => 'MS', 'municipio' => 'Sonora']], hDocumentos($t))
        ->assertStatus(422)->assertJsonValidationErrors('titular.documento');

    ccirDoc(vivo: false);
    $this->postJson('/v1/orcamento/documento/ccir', corpoCcirDoc(), hDocumentos($t))->assertOk()->assertJsonPath('data.0.liberado', false);
    expect(ConsultaLote::count())->toBe(0);
});

it('titular PJ sem natureza: busca no cadastro da Receita; com ela, usa a que veio', function () {
    ccirDoc();
    Http::fake(['*' => Http::response(['cnpj' => '11222333000181', 'razao_social' => 'AGRO EXEMPLO', 'natureza_juridica' => 'Sociedade Anônima Fechada'])]);
    [$conta] = contaDocumentos();
    $api = app(App\Services\Api\DocumentosApi::class);

    $alvo = $api->alvo($conta, 'ccir', corpoCcirDoc(['titular' => ['documento' => '11.222.333/0001-81']]));
    expect($alvo['natureza_juridica'])->toBe('Sociedade Anônima Fechada')->and($alvo['cnpj'])->toBe('11222333000181')
        ->and($alvo['codigo_imovel'])->toBe('9080700001756')->and($alvo['uf_sede'])->toBe('MS');

    $alvo = $api->alvo($conta, 'ccir', corpoCcirDoc(['titular' => ['documento' => '11222333000181', 'natureza' => '2062 - Sociedade Empresária Limitada']]));
    expect((new App\Services\Consultas\Fontes\Advocacia\SncrCcirDiretaFonte)->params($alvo)['natureza_juridica'])->toBe('Sociedade Empresária Limitada');
});

it('pede o CCIR: lote a R$ 0 na fila parceira, com o titular como pessoa e o imóvel no alvo', function () {
    Bus::fake();
    ccirDoc();
    [, $owner, $t] = contaDocumentos();
    config(['api.relatorios.fila' => 'parceiro']);
    $corpo = corpoCcirDoc(['referencia' => 'ficha-ccir-1', 'emolumento_max' => 0]);
    $protocolo = $this->postJson('/v1/documentos/ccir', $corpo, hDocumentos($t))->assertStatus(202)->json('data.0.protocolo');
    $this->postJson('/v1/documentos/ccir', $corpo, hDocumentos($t))->assertStatus(202)->assertJsonPath('data.0.protocolo', $protocolo);

    $lote = ConsultaLote::findOrFail((int) $protocolo);
    expect(ConsultaLote::count())->toBe(1)->and($lote->fontes_selecionadas)->toBe(['sncr_ccir'])
        ->and((float) $lote->creditos_cobrados)->toBe(0.0)
        ->and((float) data_get($lote->resultado_resumo, 'documento_parceiro.preco.total'))->toBe(4.9)
        ->and(app(SaldoService::class)->getBalance($owner->fresh()))->toEqual(0.0);
    Bus::assertBatched(fn ($batch) => $batch->queue() === 'parceiro'
        && (new App\Services\Consultas\Fontes\Advocacia\SncrCcirFonte)->params($batch->jobs->first()->alvo) === ['codigo_imovel' => '9080700001756',
            'uf_sede' => 'MS', 'municipio_sede' => 'Sonora', 'cpf_titular' => '11144477735', 'natureza_juridica' => 'Produtor Rural (Pessoa Física)']
        && $batch->jobs->first()->alvo['uf'] === 'MS' && $batch->jobs->first()->alvo['documento'] === '11144477735');
});

it('CCIR pronto devolve o imóvel, as matrículas e o PDF do Incra; recusa falha e devolve tudo', function () {
    [, $owner, $t] = contaDocumentos();
    // O Incra imprime o CNS sem o zero: a consulta à serventia vai com 6 dígitos.
    $serventia = Mockery::mock(App\Services\Consultas\Cartorio\ServentiaPorCns::class);
    $serventia->shouldReceive('resolver')->with('012345')->andReturn(['cns' => '01.234-5', 'nome' => 'Registro de Imóveis de Sonora', 'cidade' => 'Sonora', 'uf' => 'MS', 'cartorio' => 1]);
    app()->instance(App\Services\Consultas\Cartorio\ServentiaPorCns::class, $serventia);
    $caminho = "comprovantes/{$owner->id}/ccir.pdf";
    Storage::disk('local')->put($caminho, '%PDF-1.4 ccir');
    $lote = loteDocumento($owner, 'sncr_ccir', [], ['billable' => false, 'status' => 'sucesso']);
    App\Models\ConsultaResultado::where('consulta_lote_id', $lote->id)->update(['resultado_dados' => ['sncr_ccir_direta' => ['status_consulta' => 'SUCESSO',
        'identificadores' => ['codigo_imovel' => '908.070.000.175-6', 'numero_ccir' => '12345678901'],
        'dados' => ['denominacao_imovel' => 'Fazenda Exemplo', 'municipio_sede' => 'SONORA', 'uf' => 'MS', 'area_total_ha' => '15.979,5893',
            'situacao_ccir' => 'CCIR Quitado', 'registros' => [['cartorio_uf_municipio' => 'MS/SONORA', 'cns_oficio' => '12345', 'matricula' => '515',
                'data_registro' => '24/07/2012', 'area' => '1.195,3791', 'registro' => 'R-0']],
            'titulares' => [['cpf_cnpj' => '11.222.333/0001-81', 'nome' => 'AGRO EXEMPLO', 'condicao' => 'Proprietario', 'detencao_percentual' => '100,00']]],
        'comprovante_arquivo' => $caminho]]]);

    $this->getJson('/v1/documentos/'.$lote->id, hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.devolvido', 0.0)
        ->assertJsonPath('data.0.resultado.numero_ccir', '12345678901')->assertJsonPath('data.0.resultado.area_total_ha', '15.979,5893')
        ->assertJsonPath('data.0.resultado.matriculas.0', ['local' => 'MS/SONORA', 'cns' => '12345', 'matricula' => '515', 'data_registro' => '24/07/2012', 'area_ha' => '1.195,3791',
            'cartorio' => ['cns' => '01.234-5', 'nome' => 'Registro de Imóveis de Sonora', 'cidade' => 'Sonora', 'uf' => 'MS', 'cartorio' => 1]])
        ->assertJsonPath('data.0.resultado.titulares.0', ['nome' => 'AGRO EXEMPLO', 'condicao' => 'Proprietario', 'percentual' => '100,00'])
        ->assertJsonPath('data.0.documento_url', "/v1/documentos/{$lote->id}/arquivo");

    $falhou = loteDocumento($owner, 'sncr_ccir', [], ['billable' => false, 'status' => 'fatal']);
    App\Models\ConsultaResultado::where('consulta_lote_id', $falhou->id)->update(['resultado_dados' => ['sncr_ccir_direta' => ['status_consulta' => 'FALHA',
        'mensagem' => 'O Incra não emitiu o CCIR: "Dados informados divergentes com o cadastro." Nada foi cobrado.'],
        '_fontes_meta' => ['sncr_ccir_direta' => ['billable' => false, 'status' => 'fatal']]]]);
    $this->getJson('/v1/documentos/'.$falhou->id, hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.status', 'falhou')->assertJsonPath('data.0.em_conferencia', false)->assertJsonPath('data.0.devolvido', 74.48)
        ->assertJsonPath('data.0.motivo', 'O Incra não emitiu o CCIR: "Dados informados divergentes com o cadastro." Nada foi cobrado.');
});

it('o teto libera na ordem no dia de SP e avisa por janela', function () {
    Bus::fake();
    \Illuminate\Support\Facades\Notification::fake();
    $admin = User::factory()->create(['is_admin' => true]);
    [$conta, , $t] = contaDocumentos();
    $this->travelTo(now('America/Sao_Paulo')->setTime(19, 30)->utc());
    config(['api.relatorios.isentas_teto_dia' => 50, 'api.relatorios.fila' => 'parceiro']);
    $teto = app(App\Services\Api\TetoCartorioParceiro::class);
    foreach ([1, 2, 3] as $i) {
        $id = $this->postJson('/v1/documentos/matricula', corpoMatriculaDoc(['referencia' => 'fila-'.$i, 'emolumento_max' => 44.10]), hDocumentos($t))
            ->assertStatus(202)->json('data.0.protocolo');
        $this->getJson("/v1/documentos/{$id}", hDocumentos($t))->assertJsonPath('data.0.espera', $i === 1 ? null : 'cartorio');
        $this->travel(1)->seconds();
    }
    Bus::assertBatchCount(1);
    $avisos = fn () => \Illuminate\Support\Facades\Notification::sent($admin, App\Notifications\TetoParceiroAdmin::class)->pluck('tipo')->all();
    expect($avisos())->toBe(['consumo', 'fila']);
    $this->travel(121)->minutes();
    $this->artisan('parceiro:retomar-teto')->assertSuccessful();
    $this->artisan('parceiro:retomar-teto')->assertSuccessful();
    expect($avisos())->toBe(['consumo', 'fila', 'demora']);
    $this->travel(61)->minutes();
    $this->artisan('parceiro:retomar-teto')->assertSuccessful();
    expect($avisos())->toBe(['consumo', 'fila', 'demora', 'demora']);
    $this->travel(2)->hours();
    $this->artisan('parceiro:retomar-teto')->assertSuccessful();
    Bus::assertBatchCount(2);
    expect($teto->liberadoHoje($conta))->toBe(44.1)
        ->and(ConsultaLote::where('tab_id', 'doc-fila-2')->first()->resultado_resumo)->not->toHaveKey('espera_teto')
        ->and(ConsultaLote::where('tab_id', 'doc-fila-3')->first()->resultado_resumo)->toHaveKey('espera_teto');
    $this->artisan('parceiro:liberar-teto 200')->assertSuccessful();
    $this->artisan('parceiro:retomar-teto')->assertSuccessful();
    Bus::assertBatchCount(3);
    $liberado = ConsultaLote::where('tab_id', 'doc-fila-3')->firstOrFail();
    Bus::assertBatched(fn ($batch) => $batch->jobs->first()->loteId === $liberado->id && $batch->queue() === 'parceiro');
    expect($teto->liberadoHoje($conta))->toBe(88.2);
    $this->travel(1)->day();
    expect($teto->cabe($conta, 100))->toBeFalse();
});
