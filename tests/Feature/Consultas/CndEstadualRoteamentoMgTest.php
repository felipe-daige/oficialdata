<?php

use App\Jobs\ProcessarConsultaJob;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMgFonte;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * CND Estadual é UMA fonte para quem compra e DOIS caminhos de execução: o provedor (InfoSimples)
 * e a emissão direta no CDT da SEFAZ-MG, com certificado A1. Quem escolhe é a UF do alvo, no
 * `ProcessarConsultaJob`.
 *
 * 🔴 O que estes testes protegem é dinheiro do cliente. MG **vende e não entrega** pelo provedor:
 * o GOV.BR devolve `620` FATURADO (R$ 0,40 saíram do bolso do cliente no lote 433, 2026-08-28) e o
 * certificado esbarra na cifra de params deles (`604`). Se o roteamento não trocar a instância, a
 * consulta volta a queimar aquele `620`.
 */
function fakeCdtSefazMg(): void
{
    Http::fake([
        'cdt.fazenda.mg.gov.br/api/consultar/*' => Http::response([
            'codigoAutenticidade' => 'ABC123',
            'dataEmissao' => '28/08/2026',
            'dataValidade' => '26/11/2026',
            'situacao' => 'Negativa',
            'identificacao' => '17155730000164',
            'tipoIdentificacao' => 'CNPJ',
            'nomeIdentificacao' => 'EMPRESA DE MINAS LTDA',
            'inscricaoEstadual' => '-',
            'debitos' => [],
            'certidao' => [
                'nomeArquivo' => 'cdt.pdf',
                'tipoArquivo' => 'application/pdf',
                'conteudo' => base64_encode('%PDF-1.4 certidao'),
            ],
        ]),
        'acesso.fazenda.mg.gov.br/realms/extranet/protocol/openid-connect/auth*' => Http::response(
            '<a href="/realms/extranet/broker/certificate/login?tab_id=T1">Certificado Digital</a>'
        ),
        'acesso.fazenda.mg.gov.br/realms/extranet/broker/certificate/login*' => Http::response('', 302, [
            'Location' => 'https://cdt.fazenda.mg.gov.br/#code=CODE-1',
        ]),
        'acesso.fazenda.mg.gov.br/realms/extranet/protocol/openid-connect/token' => Http::response([
            'access_token' => 'TOKEN', 'expires_in' => 300,
        ]),
        '*' => Http::response('', 500),
    ]);
}

/**
 * O `.pfx` de sistema, e um serviço de certificado que não depende de OpenSSL. O login em si tem
 * teste próprio (`SefazMgSessaoTest`) — aqui o que está sob prova é o ROTEAMENTO.
 */
function prepararCertificadoSefazMg(): void
{
    config()->set('consultas.certificado_a1.caminho', 'certificados/sistema/teste.pfx');
    config()->set('consultas.certificado_a1.senha', 'segredo');

    Storage::fake('local');
    Storage::disk('local')->put('certificados/sistema/teste.pfx', 'pfx');

    app()->bind(App\Services\Clearance\CertificadoDigitalService::class, fn () => new class extends App\Services\Clearance\CertificadoDigitalService
    {
        public function pemParaMtls(string $conteudo, string $senha): ?string
        {
            return "-----BEGIN CERTIFICATE-----\nx\n-----END CERTIFICATE-----\n";
        }
    });
}

it('o alvo de MG é roteado para a SEFAZ e não queima o 620 do provedor', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('consultas.infosimples_teste_cnpjs', []);
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual', 'cnd_estadual_direta_mg']);

    prepararCertificadoSefazMg();
    fakeCdtSefazMg();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-cnd-estadual-mg',
        consultasIncluidas: ['cnd_estadual'],
        alvo: ['cnpj' => '17155730000164', 'documento' => '17155730000164', 'municipio' => 'Belo Horizonte', 'uf' => 'MG'],
        etapas: ['Preparando consulta', 'Certidões'],
    );

    Http::assertSent(fn ($r) => str_contains($r->url(), 'cdt.fazenda.mg.gov.br/api/consultar'));
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'api.infosimples.com'));
});

it('sem liberação de produto o roteamento não acontece', function () {
    $fonte = new CndEstadualDiretaMgFonte;
    prepararCertificadoSefazMg();

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual']);

    // 🔴 `aplicavelPara` sozinho não basta aqui, diferente da municipal: a `cnd_estadual` do
    // provedor EXISTE para MG. Trocar por um caminho não liberado esconderia o produto vendido
    // atrás de uma fonte que ainda não passou pelo gate.
    expect($fonte->aplicavelPara(['documento' => '17155730000164', 'uf' => 'MG']))->toBeTrue()
        ->and($fonte->pronta())->toBeFalse();
});

it('alvo de outra UF continua indo pelo provedor', function () {
    prepararCertificadoSefazMg();
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual', 'cnd_estadual_direta_mg']);

    expect((new CndEstadualDiretaMgFonte)->aplicavelPara(['documento' => '17155730000164', 'uf' => 'SP']))
        ->toBeFalse();
});
