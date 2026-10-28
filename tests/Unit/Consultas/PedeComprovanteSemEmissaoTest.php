<?php

use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\FonteRegistry;
use App\Support\Monitoramento\RenovacaoCertidao;

// Classifica, nunca executa: nenhum teste aqui chama provedor.

function blocoIndeterminadoSemDocumento(): array
{
    return ['status' => 'INDETERMINADO', 'certidao_codigo' => null, 'data_validade' => null];
}

it('certidao de duas etapas nao pede comprovante de sem emissao: o INDETERMINADO dela e o pedido estornado', function () {
    // Pré-condição: a chave usada é, de fato, de duas etapas e emite certidão (senão o teste
    // passaria por outro motivo).
    expect(app(FonteRegistry::class)->get('certidao_tjsp_civel'))->toBeInstanceOf(FonteDuasEtapas::class)
        ->and(RenovacaoCertidao::fonteEmiteCertidao('certidao_tjsp_civel'))->toBeTrue();

    expect(ComprovanteArquivador::pedeComprovanteSemEmissao('certidao_tjsp_civel', blocoIndeterminadoSemDocumento(), 'indeterminado'))
        ->toBeFalse();
});

it('certidao de uma etapa com a origem respondendo e sem documento pede o comprovante', function () {
    expect(app(FonteRegistry::class)->get('cnd_federal'))->not->toBeInstanceOf(FonteDuasEtapas::class)
        ->and(RenovacaoCertidao::fonteEmiteCertidao('cnd_federal'))->toBeTrue();

    expect(ComprovanteArquivador::pedeComprovanteSemEmissao('cnd_federal', blocoIndeterminadoSemDocumento(), 'indeterminado'))
        ->toBeTrue();
});
