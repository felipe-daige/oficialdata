<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaSeFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazSeCertidaoProvider;
use App\Services\Consultas\SefazSe\CertidaoSeDocumento;
use Illuminate\Support\Facades\Http;

function textoNegativaSe(): string
{
    return 'Certidão Negativa de Débitos Estaduais N. 719570 / 2026 '
        .'Identificação do Solicitante: 63.112.970/0001-07 '
        .'Certificamos que, até a presente data, não existem débitos contra o portador do Cadastro de Pessoa Jurídica '
        .'63.112.970/0001-07 referente a impostos, taxas ou multas administrativas, ressalvado à Fazenda Pública o direito de '
        .'cobrar quaisquer dívidas que venham a ser apuradas. Informamos ainda que o portador do documento '
        .'63.112.970/0001-07 não está inscrito no Cadastro de Contribuintes do Estado de Sergipe. '
        .'Certidão emitida via Internet nos termos da portaria Nº 283 de 15/02/2001, válida por 30 (trinta) dias a partir da data da emissão. '
        .'A presente certidão emitida em 05/11/2026 às 02:25:22, válida até 05/12/2026 deve ser conferida na Internet. '
        .'Autenticação: 20261105HLQMWJ';
}

it('SE confere família negativa não cadastrada, identidade e datas sem inventar razão social ou PGE', function () {
    $r = CertidaoSeDocumento::deTexto(textoNegativaSe(), '63112970000107');
    expect($r)->not->toBeNull()
        ->and($r['certidao_codigo'])->toBe('20261105HLQMWJ')
        ->and($r['data_emissao'])->toBe('2026-11-05')
        ->and($r['data_validade'])->toBe('2026-12-05')
        ->and($r['validade_calculada'])->toBeFalse()
        ->and($r['razao_social_no_pdf'])->toBeFalse()
        ->and($r['nao_inscrito_cadastro_estadual'])->toBeTrue();
});

it('SE rejeita original com alvo, cobertura, data ou autenticação divergentes', function (string $de, string $para) {
    expect(CertidaoSeDocumento::deTexto(str_replace($de, $para, textoNegativaSe()), '63112970000107'))->toBeNull();
})->with([
    ['63.112.970/0001-07', '44.230.464/0002-00'],
    ['impostos, taxas ou multas administrativas', 'dívida ativa'],
    ['05/12/2026', '06/12/2026'],
    ['20261105HLQMWJ', '20261104HLQMWJ'],
    ['05/11/2026', '31/11/2026'],
]);

it('SE API não usa revenda nem aceita outro alvo e gate público continua fechado', function () {
    Http::fake();
    config(['advocacia.fontes_publicas_liberadas' => [], 'rpa.sefaz_se.base_url' => 'http://se.test']);
    $f = app(CndEstadualDiretaSeFonte::class);
    expect($f->pronta())->toBeFalse();
    $api = app(CaminhoDiretoResolver::class)->efetiva(app(CndEstadualFonte::class), ['canal' => 'api', 'uf' => 'SE', 'documento' => '63112970000107']);
    expect($api->provider())->toBe('sefaz_se_certidao')->and($api->pronta())->toBeFalse();
    $r = app(SefazSeCertidaoProvider::class)->consultar('', ['documento' => '44230464000200', 'pedido_id' => '12345678-1234-4234-8234-123456789012', 'responsavel_api_id' => '42']);
    expect($r->status)->toBe('fatal');
    Http::assertNothingSent();
});

it('SE hash divergente é recusado antes do arquivamento', function () {
    $r = app(SefazSeCertidaoProvider::class)->conferirEntrega(['estado' => 'SUCESSO', 'pdf_base64' => base64_encode('%PDF-1.7 teste'), 'sha256' => str_repeat('0', 64)], '63112970000107', 42);
    expect($r->status)->toBe('retry');
});
