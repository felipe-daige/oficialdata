<?php

use App\Services\Consultas\FonteRegistry;
use App\Support\Api\FaixaPrecoApi;
use App\Support\Consultas\MargemOnrResolver;

// Este arquivo grava no banco (usuário, assinatura) e não tinha transação: a linha sobrevivia ao
// teste e aparecia nos testes seguintes da mesma rodada.
uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

/**
 * Documento oficial como PARÂMETRO (§3.4 e §3.5 da spec): o cliente pede, paga R$ 0,10 e recebe
 * `documento_url`. Sem o parâmetro não se arquiva nada — nem bytes, nem armazenamento da conta.
 */
it('soma a taxa quando o cliente pede o documento oficial', function () {
    $assinante = usuarioNoPlano('integrador');

    // A taxa do documento é R$ 0,10 nos DOIS degraus: ela não acompanha a assinatura.
    expect(FaixaPrecoApi::precoDe('certidao_tjmg_civel', comDocumento: true, userId: $assinante->id))->toBe(0.29)
        ->and(FaixaPrecoApi::precoDe('certidao_tjmg_civel', comDocumento: true))->toBe(0.43);

    // 🔴 A `cnd_estadual` precisa do ALVO desde 10/11/2026: a faixa dela é por UF
    // (`api.faixa_por_uf_chaves`), então a taxa soma sobre faixas diferentes. Antes esta asserção
    // ia sem alvo e valia R$ 0,29 porque a chave tinha atalho de faixa própria; hoje, sem UF, vale
    // o pior caminho. A taxa continua sendo R$ 0,10 nos dois casos, que é o que o teste guarda.
    expect(FaixaPrecoApi::precoDe('cnd_estadual', comDocumento: true, userId: $assinante->id, alvo: ['uf' => 'MG']))->toBe(0.29)
        ->and(FaixaPrecoApi::precoDe('cnd_estadual', comDocumento: true, alvo: ['uf' => 'MG']))->toBe(0.43)
        ->and(FaixaPrecoApi::precoDe('cnd_estadual', comDocumento: true, userId: $assinante->id, alvo: ['uf' => 'AC']))->toBe(0.49)
        ->and(FaixaPrecoApi::precoDe('cnd_estadual', comDocumento: true, alvo: ['uf' => 'AC']))->toBe(0.76);
});

it('nao cobra documento em fonte que a origem nao documenta', function () {
    // `protestos` é `FonteSemComprovanteDaOrigem`: o PDF é comprovante nosso e vai incluso.
    expect(FaixaPrecoApi::precoDe('protestos', comDocumento: true))->toBe(4.49);
});

it('nao cobra documento em fonte de emolumento, onde o pdf e a compra', function () {
    expect(FaixaPrecoApi::taxaDoDocumento('registradores_certidao'))->toBe(0.0)
        ->and(FaixaPrecoApi::taxaDoDocumento('registradores_matricula'))->toBe(0.0);
});

it('nao arquiva documento oficial pedido pela api sem o parametro', function () {
    $fonte = app(FonteRegistry::class)->get('certidao_tjmg_civel');
    $api = ['canal' => MargemOnrResolver::CANAL_API];

    expect(FaixaPrecoApi::arquivaDocumento($api, $fonte))->toBeFalse()
        ->and(FaixaPrecoApi::arquivaDocumento($api + ['documento_oficial' => true], $fonte))->toBeTrue();
});

/**
 * 🔴 O gate do §3.4 tem de valer na fonte que a API REALMENTE roda, não só na do registro.
 *
 * A CND estadual pelo canal API não executa `CndEstadualFonte`: o `CaminhoDiretoResolver` devolve o
 * DECORATOR `CndEstadualApiFonte` por cima dela. Decorator não herda interface do embrulhado, então
 * o `instanceof FonteDocumentoOficialDaOrigem` dava `false` ali e o gate não valia — medido em
 * produção em 09/11/2026, protocolo 1098: `200` com `documento_url` numa chamada SEM
 * `documento_oficial`. Entregava o PDF da SEFAZ de graça e tornava a taxa de R$ 0,10 inalcançável.
 *
 * O teste usa o decorator de verdade, pelo resolver, porque é ele que roda em produção; um dublê
 * marcado à mão passaria sem exercitar nada.
 */
it('o gate do documento sobrevive ao decorator que a API roda de fato', function () {
    $alvo = [
        'tipo' => 'cliente', 'id' => 1, 'documento' => '63112970000107', 'tipo_pessoa' => 'PJ',
        'uf' => 'MG', 'canal' => MargemOnrResolver::CANAL_API,
    ];

    $efetiva = app(App\Services\Consultas\CaminhoDiretoResolver::class)
        ->efetiva(new App\Services\Consultas\Fontes\CndEstadualFonte, $alvo);

    // A premissa do teste: a instância efetiva NÃO é a do registro, e não carrega o marcador.
    expect($efetiva)->not->toBeInstanceOf(App\Services\Consultas\Contracts\FonteDocumentoOficialDaOrigem::class);

    expect(FaixaPrecoApi::arquivaDocumento($alvo, $efetiva))->toBeFalse()
        ->and(FaixaPrecoApi::arquivaDocumento($alvo + ['documento_oficial' => true], $efetiva))->toBeTrue();
});

it('arquiva sempre na tela e sempre no que nao tem taxa de documento', function () {
    $registry = app(FonteRegistry::class);
    $api = ['canal' => MargemOnrResolver::CANAL_API];

    expect(FaixaPrecoApi::arquivaDocumento([], $registry->get('certidao_tjmg_civel')))->toBeTrue()
        // Emolumento: o arquivo é a compra, o parâmetro não se aplica.
        ->and(FaixaPrecoApi::arquivaDocumento($api, $registry->get('registradores_certidao')))->toBeTrue()
        // Comprovante nosso: vai incluso, então não há o que condicionar.
        ->and(FaixaPrecoApi::arquivaDocumento($api, $registry->get('protestos')))->toBeTrue();
});

it('descarta o documento ja arquivado quando ele nao foi comprado', function () {
    $bloco = [
        'status' => 'Negativa',
        'comprovante_arquivo' => 'comprovantes/7/cndt-123.pdf',
        'comprovante_consulta_arquivo' => 'comprovantes/7/cndt-com-abertura.pdf',
        'comprovante_arquivado_em' => '2026-11-09T10:00:00-03:00',
        'arquivo_path' => 'comprovantes/7/cndt-123.pdf',
        'arquivo_rpa' => 'rpa/cndt/123.pdf',
        'comprovante_sintetico' => true,
        'comprovante' => 'https://origem/doc.pdf',
        'comprovante_bytes_base64' => 'JVBERi0=',
    ];

    [$limpo, $arquivos] = FaixaPrecoApi::semDocumento($bloco);

    // `arquivo_rpa` sobrevive: é ponteiro interno de reconciliação, nunca vai na resposta, e sem
    // ele a reexecução do job pediria o documento de novo na origem.
    expect($limpo)->toBe(['status' => 'Negativa', 'arquivo_rpa' => 'rpa/cndt/123.pdf'])
        // O arquivo já gravado tem de SAIR DO DISCO: a conta não paga armazenamento por documento
        // que ninguém comprou.
        ->and($arquivos)->toBe(['comprovantes/7/cndt-123.pdf', 'comprovantes/7/cndt-com-abertura.pdf']);
});

it('nao mexe no bloco quando o documento foi comprado', function () {
    $bloco = ['status' => 'Negativa', 'comprovante_arquivo' => 'comprovantes/7/x.pdf'];

    expect(FaixaPrecoApi::semDocumento($bloco, descartar: false))->toBe([$bloco, []]);
});

/*
 * 🔴 O parâmetro que decide se há PDF tem de estar na DOC de toda API em que ele decide (07/12/2026).
 * Até então só as 27 da CND estadual por UF o publicavam: IPTU, CNDT, CND estadual unificada, CND
 * municipal, TJMG e TRF6 arquivavam só com `documento_oficial`, mas a página não o citava. Um cliente
 * de IPTU consultou sete vezes, recebeu sete certidões emitidas e nenhum PDF, e repetiu a consulta
 * achando que não tinha resposta. Contrato em vez de lista: o grupo sai da fonte, então API nova de
 * certidão da origem já nasce cobrada por este teste.
 */
it('toda API cuja fonte entrega o documento da origem publica documento_oficial e documento_url', function () {
    $registro = app(FonteRegistry::class);
    $doGrupo = [];
    $faltando = [];

    foreach (app(\App\Services\Api\CatalogoApisProprias::class)->todas() as $spec) {
        $chave = $spec->chaveFonte();
        if ($chave === null || ! $registro->get($chave) instanceof \App\Services\Consultas\Contracts\FonteDocumentoOficialDaOrigem) {
            continue;
        }

        $doGrupo[] = $spec->slug();
        if (! in_array('documento_oficial', array_column($spec->parametros(), 'nome'), true)) {
            $faltando[] = "{$spec->slug()}: parâmetro documento_oficial";
        }
        if (! in_array('documento_url', array_column($spec->camposResposta(), 'caminho'), true)) {
            $faltando[] = "{$spec->slug()}: campo documento_url";
        }
    }

    expect($doGrupo)->toContain('certidao-iptu', 'cndt', 'cnd-estadual', 'cnd-municipal-direta', 'certidao-tjmg-civel')
        ->and($faltando)->toBe([]);
});

it('API fora do grupo do documento da origem não publica documento_oficial', function () {
    $registro = app(FonteRegistry::class);
    $indevidos = [];

    foreach (app(\App\Services\Api\CatalogoApisProprias::class)->todas() as $spec) {
        $chave = $spec->chaveFonte();
        if ($chave !== null && $registro->get($chave) instanceof \App\Services\Consultas\Contracts\FonteDocumentoOficialDaOrigem) {
            continue;
        }
        if (in_array('documento_oficial', array_column($spec->parametros(), 'nome'), true)) {
            $indevidos[] = $spec->slug();
        }
    }

    expect($indevidos)->toBe([]);
});
