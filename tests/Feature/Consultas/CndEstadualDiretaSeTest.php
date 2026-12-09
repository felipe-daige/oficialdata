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

function textoNegativaSePf(): string
{
    // Modelo PF medido em 09/12/2026 (CPF do dono); aqui com CPF de teste válido.
    return 'Certidão Negativa de Débitos Estaduais N. 795055 / 2026 '
        .'Identificação do Solicitante: 529.982.247-25 '
        .'Certificamos que, até a presente data, não existem débitos contra o portador do Cadastro de Pessoa Física '
        .'529.982.247-25 referente a impostos, taxas ou multas administrativas, ressalvado à Fazenda Pública o direito de '
        .'cobrar quaisquer dívidas que venham a ser apuradas. '
        .'Certidão emitida via Internet nos termos da portaria Nº 283 de 15/02/2001, válida por 30 (trinta) dias a partir da data da emissão. '
        .'A presente certidão emitida em 09/12/2026 às 12:07:46, válida até 08/01/2027 deve ser conferida na Internet '
        .'no endereço www.sefaz.se.gov.br pelo agente recebedor. Aracaju, 9 de Dezembro de 2026 Autenticação: 20261209OKCSWS';
}

it('SE lê a negativa de CPF, sem a frase de não inscrito', function () {
    $r = CertidaoSeDocumento::deTexto(textoNegativaSePf(), '52998224725');
    expect($r)->not->toBeNull()
        ->and($r['tipo_consulta'])->toBe('cpf')
        ->and($r['situacao'])->toBe('NEGATIVA')
        ->and($r['numero_certidao'])->toBe('795055/2026')
        ->and($r['data_validade'])->toBe('2027-01-08')
        ->and($r['nao_inscrito_cadastro_estadual'])->toBeFalse();
    expect(CertidaoSeDocumento::deTexto(textoNegativaSePf(), '11144477735'))->toBeNull();
    expect(CertidaoSeDocumento::deTexto(str_replace('Certidão Negativa', 'Certidão Positiva', textoNegativaSePf()), '52998224725'))->toBeNull();
});

it('SE aberta: gate, CNPJ e CPF de qualquer titular, sempre pelo robô próprio', function () {
    config(['rpa.sefaz_se.base_url' => 'http://se.test']);
    $f = app(CndEstadualDiretaSeFonte::class);
    expect($f->pronta())->toBeTrue()
        ->and($f->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and($f->aplicavelPara(['uf' => 'SE', 'documento' => '44230464000160']))->toBeTrue()
        ->and($f->aplicavelPara(['uf' => 'SE', 'documento' => '52998224725']))->toBeTrue()
        ->and($f->aplicavelPara(['uf' => 'SE', 'documento' => '44230464000161']))->toBeFalse()
        ->and($f->aplicavelPara(['uf' => 'SP', 'documento' => '44230464000160']))->toBeFalse();
    $tela = app(CaminhoDiretoResolver::class)->efetiva(app(CndEstadualFonte::class), ['uf' => 'SE', 'documento' => '44230464000160']);
    expect($tela->provider())->toBe('sefaz_se_certidao');
    $api = app(CaminhoDiretoResolver::class)->efetiva(app(CndEstadualFonte::class), ['canal' => 'api', 'uf' => 'SE', 'documento' => '44230464000160']);
    expect($api->provider())->toBe('sefaz_se_certidao')->and($api->pronta())->toBeTrue();
});

it('SE sem pedido vinculado não chama o robô; recusa da origem vira falha sem cobrança com a mensagem', function () {
    config(['rpa.sefaz_se.base_url' => 'http://se.test']);
    Http::fake(['se.test/*' => Http::response(['estado' => 'FALHA', 'codigo' => 'SE_NAO_EMITIU', 'origem_respondeu' => true,
        'mensagem_origem' => 'Não foi possível emitir a certidão negativa.'])]);
    $p = app(SefazSeCertidaoProvider::class);
    expect($p->consultar('', ['documento' => '44230464000160', 'pedido_id' => 'x', 'responsavel_api_id' => '42'])->status)->toBe('fatal');
    Http::assertNothingSent();
    $r = $p->consultar('', ['documento' => '44230464000160', 'pedido_id' => '12345678-1234-4234-8234-123456789012', 'responsavel_api_id' => '42']);
    expect($r->status)->toBe('fatal')->and($r->billable)->toBeFalse()->and($r->origemRespondeu)->toBeTrue()
        ->and($r->mensagem)->toContain('Não foi possível emitir a certidão negativa.');
    Http::assertSent(fn ($q) => $q['documento'] === '44230464000160' && $q['responsavel_id'] === '42' && str_ends_with($q->url(), '/sefaz-se/certidao'));
});

it('SE hash divergente é recusado antes do arquivamento', function () {
    $r = app(SefazSeCertidaoProvider::class)->conferirEntrega(['estado' => 'SUCESSO', 'pdf_base64' => base64_encode('%PDF-1.7 teste'), 'sha256' => str_repeat('0', 64)], '63112970000107', 42);
    expect($r->status)->toBe('retry');
});
