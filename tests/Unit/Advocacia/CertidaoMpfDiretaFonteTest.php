<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CertidaoMpfDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoMpfFonte;
use App\Services\Consultas\Mpf\CertidaoMpfDocumento;
use App\Services\Consultas\Providers\RpaMpfProvider;
use App\Services\Rpa\RpaClient;

/**
 * Caminho direto da certidão do MPF (Sala de Atendimento ao Cidadão). Os textos são o
 * `pdftotext -layout` dos PDFs REAIS emitidos pelo robô em 2026-09-28, com a normalização que o
 * robô aplica: positiva da Petrobras (5 procedimentos) e negativa PF com nome, CPF e selo trocados.
 */
function textoMpf(string $arquivo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/Mpf/{$arquivo}"));
}

function rpaMpfFalso(array $resposta): RpaClient
{
    return new class($resposta) extends RpaClient
    {
        public array $chamadas = [];

        public function __construct(private array $resposta) {}

        public function configurado(): bool
        {
            return true;
        }

        public function mpfCertidao(string $documento): array
        {
            $this->chamadas[] = $documento;

            return $this->resposta;
        }
    };
}

beforeEach(function () {
    config()->set('rpa.token', 'test-token');
    config()->set('rpa.mpf.base_url', 'http://rpa-cjf:3000');
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_mpf_direta']);
});

it('documento: negativa PF com selo, emissão, validade e o CPF que o MPF certificou', function () {
    $doc = CertidaoMpfDocumento::deTexto(textoMpf('negativa_pf.txt'));

    expect($doc->veredito())->toBe(CertidaoMpfDocumento::NEGATIVA)
        ->and($doc->selo())->toBe('0A1B2C3D4E5F60718293A4B5C6D7E8F9')
        ->and($doc->emissao())->toBe('28/09/2026')
        ->and($doc->validadeDias())->toBe(30)
        ->and($doc->documento())->toBe('52998224725')
        ->and($doc->nome())->toBe('FULANO DE TAL DA SILVA')
        ->and($doc->procedimentos())->toBe([]);
});

it('documento: positiva lista TODOS os procedimentos com etiqueta e ofício, sem o cabeçalho repetido', function () {
    $doc = CertidaoMpfDocumento::deTexto(textoMpf('positiva_pj.txt'));

    expect($doc->veredito())->toBe(CertidaoMpfDocumento::POSITIVA)
        ->and($doc->documento())->toBe('33000167000101')
        ->and($doc->selo())->toBe('FCFCBA99C5E6B5EF7A664A9B3DBB6E5C')
        ->and($doc->procedimentos())->toBe([
            '1.34.001.008335/2021-65 · PRM-NITEROI/GABPRM3-SMB - SOLANGE MARIA BRAGA',
            '1.30.001.001398/2021-30 · PR-RJ/GABPR14-DAP - DANIEL DE ALCANTARA PRAZERES',
            '1.30.001.000096/2026-59 · PRM-S.P.ALDEIA/SJUR/PRM-RJ - SETOR JURIDICO DA PRM/SAO PEDRO DA ALDEIA',
            '1.30.001.000102/2026-78 · PR-RJ/GABPR11-JMCP - JOSE MARIA DE CASTRO PANOEIRO',
            '1.30.001.000067/2026-97 · PR-RJ/GABPR11-JMCP - JOSE MARIA DE CASTRO PANOEIRO',
        ]);
});

it('🔴 documento: "CONSTA" solto ou "certidão será negativa" do rodapé não decidem veredito', function () {
    // As observações falam em "certidão será negativa" nas DUAS; sem a frase ordenada, nada casa.
    $semFrase = preg_replace('/que:\s*NADA CONSTA/u', 'que: [ilegível]', textoMpf('negativa_pf.txt'));

    expect(CertidaoMpfDocumento::deTexto((string) $semFrase)->veredito())->toBeNull()
        ->and(CertidaoMpfDocumento::deTexto('')->veredito())->toBeNull();
});

it('provider: sucesso leva veredito, selo, procedimentos e o PDF do volume', function () {
    $rpa = rpaMpfFalso([
        'estado' => 'SUCESSO', 'selo' => 'fcfcba99c5e6b5ef7a664a9b3dbb6e5c',
        'arquivo' => 'rpa/mpf/mpf-33000167000101-1.pdf', 'texto' => textoMpf('positiva_pj.txt'),
    ]);

    $r = (new RpaMpfProvider($rpa))->consultar('mpf/certidao', ['documento' => '33.000.167/0001-01']);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($rpa->chamadas)->toBe(['33000167000101'])
        ->and($d['veredito'])->toBe(CertidaoMpfDocumento::POSITIVA)
        ->and($d['procedimentos'])->toHaveCount(5)
        ->and($d['arquivo_rpa'])->toBe('rpa/mpf/mpf-33000167000101-1.pdf');
});

it('provider: documento recusado pela origem é fatal, sem cobrar, e a origem respondeu', function () {
    $r = (new RpaMpfProvider(rpaMpfFalso([
        'estado' => 'SUCESSO', 'selo' => null, 'documento_recusado' => true, 'mensagem' => 'CPF/CNPJ inexistente/inválido',
    ])))->consultar('mpf/certidao', ['documento' => '52998224725']);

    expect($r->status)->toBe('fatal')
        ->and($r->origemRespondeu)->toBeTrue()
        ->and($r->mensagem)->toContain('CPF/CNPJ inexistente/inválido')
        ->and($r->mensagem)->toContain('Nada foi cobrado');
});

it('provider: Turnstile que não liberou é retry — ninguém resolve esse captcha à mão', function () {
    $r = (new RpaMpfProvider(rpaMpfFalso([
        'estado' => 'FALHA', 'codigo' => 'DESAFIO_ANTIBOT', 'mensagem' => 'O Turnstile do MPF não liberou o token.', 'recuperavel' => true,
    ])))->consultar('mpf/certidao', ['documento' => '33000167000101']);

    expect($r->status)->toBe('retry');
});

it('fonte: negativa com validade de 30 dias lida do documento', function () {
    $raw = (new RpaMpfProvider(rpaMpfFalso([
        'estado' => 'SUCESSO', 'arquivo' => 'rpa/mpf/x.pdf', 'texto' => textoMpf('negativa_pf.txt'),
    ])))->consultar('mpf/certidao', ['documento' => '52998224725'])->raw;

    $bloco = (new CertidaoMpfDiretaFonte)->normalizar($raw)['certidao_mpf_direta'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['certidao_codigo'])->toBe('0A1B2C3D4E5F60718293A4B5C6D7E8F9')
        ->and($bloco['emissao_data'])->toBe('28/09/2026')
        ->and($bloco['data_validade'])->toBe('28/10/2026')
        ->and($bloco['arquivo_rpa'])->toBe('rpa/mpf/x.pdf')
        ->and((new CertidaoMpfDiretaFonte)->arquivoDoRpa($bloco))->toBe('rpa/mpf/x.pdf');
});

it('fonte: positiva diz quantos procedimentos e lista cada um', function () {
    $raw = (new RpaMpfProvider(rpaMpfFalso([
        'estado' => 'SUCESSO', 'arquivo' => 'rpa/mpf/x.pdf', 'texto' => textoMpf('positiva_pj.txt'),
    ])))->consultar('mpf/certidao', ['documento' => '33000167000101'])->raw;

    $bloco = (new CertidaoMpfDiretaFonte)->normalizar($raw)['certidao_mpf_direta'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['procedimentos'])->toHaveCount(5)
        ->and($bloco['mensagem'])->toContain('CONSTAM 5 procedimentos extrajudiciais');
});

it('🔴 fonte: certidão em nome de OUTRO documento é INDETERMINADO, nunca o veredito dela', function () {
    $raw = (new RpaMpfProvider(rpaMpfFalso([
        'estado' => 'SUCESSO', 'arquivo' => 'rpa/mpf/x.pdf', 'texto' => textoMpf('negativa_pf.txt'),
    ])))->consultar('mpf/certidao', ['documento' => '11144477735'])->raw;

    $bloco = (new CertidaoMpfDiretaFonte)->normalizar($raw)['certidao_mpf_direta'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco)->not->toHaveKey('certidao_codigo');
});

it('fonte: preço é o da chave vendida, não zero', function () {
    config()->set('consultas.fontes.certidao_mpf', 1.5);

    expect((new CertidaoMpfDiretaFonte)->custoCreditos())->toBe(1.5);
});

it('resolver: liberada troca a vendida pela direta; fora da lista a revenda segue', function () {
    $vendida = app(FonteRegistry::class)->get('certidao_mpf');
    $alvo = ['documento' => '33000167000101'];

    expect($vendida)->toBeInstanceOf(CertidaoMpfFonte::class)
        ->and(app(CaminhoDiretoResolver::class)->efetiva($vendida, $alvo))->toBeInstanceOf(CertidaoMpfDiretaFonte::class);

    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect(app(CaminhoDiretoResolver::class)->efetiva($vendida, $alvo))->toBe($vendida);
});

it('resolver: sem token do RPA a direta não fica pronta', function () {
    config()->set('rpa.token', '');

    expect((new CertidaoMpfDiretaFonte)->pronta())->toBeFalse();
});
