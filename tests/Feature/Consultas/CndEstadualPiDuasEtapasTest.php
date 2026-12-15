<?php

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualPiFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Support\CertidaoBadge;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * CND estadual do PIAUÍ em DUAS etapas, pela InfoSimples (contrato colado do painel em 19/10/2026):
 *   etapa 1 `sefaz/pi/certidao-debitos` só SOLICITA ("a emissão não é em tempo real");
 *   etapa 2 `sefaz/pi/visualizar-cert` (`cnpj`|`cpf` + `tipo_certidao` = `cnd`) devolve a certidão.
 *
 * 🔴 Lote 1015 (18/10/2026): só a etapa 1 rodava. O cliente pagou, a origem respondeu "Operação
 * realizada com sucesso" e o card ficou sem veredito para sempre.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('consultas.infosimples_teste_cnpjs', []);
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual', CndEstadualPiFonte::GATE]);
});

it('etapa 1 solicita e deixa o card em andamento, correlacionado pela UF', function () {
    $fonte = new CndEstadualPiFonte;
    $alvo = ['documento' => '04648053000174', 'cnpj' => '04648053000174', 'uf' => 'PI', 'tipo_pessoa' => 'PJ'];

    $bloco = $fonte->normalizar(['data' => [['mensagem' => 'Operação realizada com sucesso']]], 'sucesso')['cnd_estadual'];

    expect($fonte)->toBeInstanceOf(FonteDuasEtapas::class)
        ->and($fonte->chave())->toBe('cnd_estadual')
        ->and($fonte->slugPara($alvo))->toBe('sefaz/pi/certidao-debitos')
        ->and($bloco['status'])->toBe(CertidaoBadge::STATUS_EM_ANDAMENTO)
        ->and($bloco['uf'])->toBe('PI')
        ->and($fonte->extrairCorrelacao(['mensagem' => 'Operação realizada com sucesso']))->toBe(['uf' => 'PI', 'tipo_certidao' => 'cnd'])
        ->and($fonte->slugObter($alvo))->toBe('sefaz/pi/visualizar-cert')
        ->and($fonte->paramsObter(['documento' => '04648053000174'], ['uf' => 'PI', 'tipo_certidao' => 'cnd']))
        ->toBe(['cnpj' => '04648053000174', 'tipo_certidao' => 'cnd'])
        ->and($fonte->paramsObter(['documento' => '12345678909'], ['uf' => 'PI', 'tipo_certidao' => 'cnd']))
        ->toBe(['cpf' => '12345678909', 'tipo_certidao' => 'cnd']);
});

it('etapa 2: negativa entrega; recusa sem documento não acusa; sem resposta ainda espera', function () {
    $fonte = new CndEstadualPiFonte;

    $negativa = $fonte->mapearObter([
        'autenticidade' => 'ABCDEF', 'certidao_codigo' => '123456', 'conseguiu_emitir_certidao_negativa' => true,
        'emissao_data' => '19/10/2026', 'validade_data' => '18/12/2026', 'mensagem' => 'Certidão emitida',
        'site_receipt' => 'https://x/cert.pdf',
    ]);
    $recusa = $fonte->mapearObter(['conseguiu_emitir_certidao_negativa' => false, 'mensagem' => 'Existem débitos']);
    $ainda = $fonte->mapearObter([]);

    expect($negativa['pronta'])->toBeTrue()
        ->and($negativa['bloco'])->toMatchArray([
            'status' => 'Negativa', 'uf' => 'PI', 'certidao_codigo' => '123456', 'autenticacao' => 'ABCDEF',
            'emissao_data' => '19/10/2026', 'data_validade' => '18/12/2026', 'comprovante' => 'https://x/cert.pdf',
        ])
        ->and($recusa['pronta'])->toBeTrue()
        ->and($recusa['bloco']['status'])->toBe('INDETERMINADO')
        ->and($recusa['bloco']['mensagem'])->toContain('Existem débitos')
        ->and($ainda['pronta'])->toBeFalse();
});

it('só PI e só liberada; o resolver troca a vendida apenas para alvo do Piauí', function () {
    $resolver = app(CaminhoDiretoResolver::class);
    $vendida = new CndEstadualFonte;
    $pi = ['documento' => '04648053000174', 'cnpj' => '04648053000174', 'uf' => 'PI', 'tipo_pessoa' => 'PJ'];

    expect($resolver->efetiva($vendida, $pi))->toBeInstanceOf(CndEstadualPiFonte::class)
        ->and($resolver->efetiva($vendida, ['uf' => 'SC'] + $pi))->toBe($vendida);

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual']);
    expect($resolver->efetiva($vendida, $pi))->toBe($vendida);
});

it('verificar(): pedido anterior do PI conclui pela revenda mesmo com o caminho próprio aberto', function () {
    config()->set('advocacia.fontes_publicas_liberadas', [
        'cnd_estadual', CndEstadualPiFonte::GATE, \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaPiFonte::GATE,
    ]);
    config()->set('rpa.sefaz_pi.base_url', 'http://rpa-pi.test:3032');
    Storage::fake('local');
    $user = User::factory()->create();
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1]);
    $cid = \DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'documento' => '04648053000174', 'nome' => 'BEM VINDO', 'razao_social' => 'BEM VINDO',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'cliente_id' => $cid, 'status' => 'sucesso',
        'resultado_dados' => ['cnd_estadual' => ['status' => CertidaoBadge::STATUS_EM_ANDAMENTO, 'uf' => 'PI']],
    ]);
    $pedido = CertidaoPedido::create([
        'user_id' => $user->id, 'cliente_id' => $cid, 'alvo_tipo' => 'cliente',
        'alvo_documento' => '04648053000174', 'tipo' => 'cnd_estadual',
        'slug_obter' => 'sefaz/pi/visualizar-cert', 'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['uf' => 'PI', 'tipo_certidao' => 'cnd'],
        'consulta_lote_id' => $lote->id, 'solicitado_em' => now(),
    ]);

    Http::fake(function ($request) {
        if (str_contains($request->url(), 'sefaz/pi/visualizar-cert')) {
            return Http::response(['code' => 200, 'code_message' => 'ok', 'errors' => [], 'header' => ['billable' => true, 'price' => '0.28'], 'data' => [[
                'autenticidade' => 'ABCDEF', 'certidao_codigo' => '123456', 'conseguiu_emitir_certidao_negativa' => true,
                'emissao_data' => '19/10/2026', 'validade_data' => '18/12/2026', 'mensagem' => 'Certidão emitida',
                'site_receipt' => 'https://x/cert.pdf',
            ]]], 200);
        }

        return Http::response('%PDF-1.4 fake', 200, ['Content-Type' => 'application/pdf']);
    });

    app(CertidaoPedidoService::class)->verificar($pedido);

    Http::assertSent(fn ($r) => str_contains($r->url(), 'sefaz/pi/visualizar-cert')
        && $r['tipo_certidao'] === 'cnd' && $r['cnpj'] === '04648053000174');
    expect($resultado->fresh()->resultado_dados['cnd_estadual']['status'])->toBe('Negativa')
        ->and($pedido->fresh()->estado)->not->toBe(CertidaoPedido::SOLICITADA);
});

it('e2e: alvo PI solicita pela InfoSimples e abre pedido de 2 etapas sob cnd_estadual', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    Http::fake([
        'api.infosimples.com/api/v2/consultas/sefaz/pi/certidao-debitos' => Http::response([
            'code' => 200, 'code_message' => 'ok', 'errors' => [], 'header' => ['billable' => true, 'price' => '0.24'],
            'data' => [['mensagem' => 'Operação realizada com sucesso']],
        ]),
        '*' => Http::response('', 500),
    ]);

    \App\Jobs\ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-cnd-estadual-pi',
        consultasIncluidas: ['cnd_estadual'],
        alvo: ['cnpj' => '04648053000174', 'documento' => '04648053000174', 'municipio' => 'Teresina', 'uf' => 'PI'],
        etapas: ['Preparando consulta', 'Certidões'],
    );

    $bloco = ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail()->resultado_dados['cnd_estadual'];
    $pedido = CertidaoPedido::where('consulta_lote_id', $loteId)->firstOrFail();

    expect($bloco['status'])->toBe(CertidaoBadge::STATUS_EM_ANDAMENTO)
        ->and($pedido->tipo)->toBe('cnd_estadual')
        ->and($pedido->slug_obter)->toBe('sefaz/pi/visualizar-cert')
        ->and($pedido->correlacao)->toBe(['uf' => 'PI', 'tipo_certidao' => 'cnd']);
});
