<?php

use App\Services\Captcha\RecaptchaV2Cascata;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CertidaoMptDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoMptFonte;
use App\Services\Consultas\Mpt\CertidaoMptDocumento;
use App\Services\Consultas\Providers\MptCertidoesProvider;
use Illuminate\Support\Facades\Http;

/**
 * Caminho direto da certidão do MPT (site de cada PRT). HTML REAL emitido em 2026-09-28, logo
 * trocado por um pixel: negativa da PRT2 para o CNPJ da casa, e positiva da PRT1 para a Petrobras
 * (954 procedimentos na origem; a fixture guarda as 5 primeiras linhas da tabela e o resto intacto).
 */
function htmlMpt(): string
{
    return (string) file_get_contents(base_path('tests/Fixtures/Mpt/negativa_pj.html'));
}

function htmlMptPositiva(): string
{
    return (string) file_get_contents(base_path('tests/Fixtures/Mpt/positiva_pj_prt1.html'));
}

function captchaMptFalso(?string $token = 'tok-captcha'): RecaptchaV2Cascata
{
    return new class($token) extends RecaptchaV2Cascata
    {
        public array $pedidos = [];

        public function __construct(private ?string $token) {}

        public function resolver(string $siteKey, string $pageUrl, ?array $solvers = null, ?int $tetoSegundos = null): ?string
        {
            $this->pedidos[] = compact('siteKey', 'pageUrl');

            return $this->token;
        }
    };
}

function paginaPrtFalsa(): string
{
    return '<form id="extratoCertidaonegForm"><input type="hidden" id="tokenProcedimento" name="d65edcec2c5bde60c19d784a703b37af" value="1"/></form>';
}

beforeEach(function () {
    config()->set('services.twocaptcha.key', 'k');
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_mpt_direta']);
});

it('documento: negativa real da PRT2 com código, emissão, regional e o CNPJ pesquisado', function () {
    $doc = CertidaoMptDocumento::deHtml(htmlMpt());

    expect($doc->ehCertidao())->toBeTrue()
        ->and($doc->veredito())->toBe(CertidaoMptDocumento::NEGATIVA)
        ->and($doc->codigo())->toBe('3327062916abaa16312389')
        ->and($doc->emissao())->toBe('28/09/2026')
        ->and($doc->prt())->toBe(2)
        ->and($doc->documento())->toBe('63112970000107')
        ->and($doc->procedimentos())->toBe([]);
});

it('🔴 documento: a frase-modelo "foram encontrados os procedimentos" NÃO é positiva — sem resultado lido, null', function () {
    // O cabeçalho das DUAS certidões diz "foram encontrados os procedimentos abaixo relacionados".
    $semResultado = str_replace('NADA FOI ENCONTRADO COM O PAR&Acirc;METRO APRESENTADO', '', htmlMpt());

    expect(CertidaoMptDocumento::deHtml($semResultado)->veredito())->toBeNull()
        ->and(CertidaoMptDocumento::deHtml('<html>erro</html>')->veredito())->toBeNull();
});

it('documento: positiva real ("CERTIDÃO DE FEITOS", sem NEGATIVA) lista cada procedimento pelas colunas', function () {
    $doc = CertidaoMptDocumento::deHtml(htmlMptPositiva());

    // As partes vêm separadas por `</br>`: sem tratá-lo, os nomes saíam colados.
    expect($doc->ehCertidao())->toBeTrue()
        ->and($doc->veredito())->toBe(CertidaoMptDocumento::POSITIVA)
        ->and($doc->prt())->toBe(1)
        ->and($doc->documento())->toBe('33000167000101')
        ->and($doc->codigo())->toBe('2273188796abaaab31b7fc')
        ->and($doc->procedimentos())->toHaveCount(5)
        ->and($doc->procedimentos()[0])->toBe('NF 001322.2026.01.004/3 · autuado em 2026 · ATIVO · polo passivo: PETROLEO BRASILEIRO S.A (PETROBRAS); SONDA PROCWORK INFORMATICA LTDA')
        ->and($doc->procedimentos()[2])->toContain('ARQUIVADO');
});

it('fonte: positiva real diz quantos procedimentos e lista cada um', function () {
    $bloco = (new CertidaoMptDiretaFonte)->normalizar(['data' => [[
        'veredito' => CertidaoMptDocumento::POSITIVA,
        'prt' => 1,
        'procedimentos' => CertidaoMptDocumento::deHtml(htmlMptPositiva())->procedimentos(),
        'documento_certidao' => '33000167000101',
        'documento_consultado' => '33000167000101',
    ]]])['certidao_mpt_direta'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['procedimentos'])->toHaveCount(5)
        ->and($bloco['mensagem'])->toContain('1ª Região')
        ->and($bloco['mensagem'])->toContain('5 procedimentos');
});

it('provider: GET da PRT da UF, captcha comprado, POST com o CSRF e o documento mascarado, PDF gerado', function () {
    Http::fake([
        'www.prt2.mpt.mp.br/servicos/certidao-positiva-negativa?task=*' => Http::response(htmlMpt()),
        'www.prt2.mpt.mp.br/servicos/certidao-positiva-negativa' => Http::response(paginaPrtFalsa()),
    ]);
    $captcha = captchaMptFalso();

    $r = (new MptCertidoesProvider($captcha))->consultar('mpt-certidoes/emitir', ['documento' => '63112970000107', 'uf' => 'sp']);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($d['veredito'])->toBe(CertidaoMptDocumento::NEGATIVA)
        ->and($d['prt'])->toBe(2)
        ->and(base64_decode($d['comprovante_bytes_base64']))->toStartWith('%PDF')
        ->and($captcha->pedidos)->toBe([['siteKey' => MptCertidoesProvider::SITEKEY, 'pageUrl' => 'https://www.prt2.mpt.mp.br/servicos/certidao-positiva-negativa']]);

    Http::assertSent(fn ($req) => $req->method() === 'POST'
        && $req['d65edcec2c5bde60c19d784a703b37af'] === '1'
        && $req['codin_criterio_certidao'] === 'CNPJ'
        && $req['cnpj'] === '63.112.970/0001-07'
        && $req['g-recaptcha-response'] === 'tok-captcha');
});

it('provider: PRT com caminho próprio (PRT8 atende o Amapá)', function () {
    expect(MptCertidoesProvider::paginaDaPrt(MptCertidoesProvider::PRT_POR_UF['AP']))
        ->toBe('https://www.prt8.mpt.mp.br/servicos/certidaoneg')
        ->and(MptCertidoesProvider::paginaDaPrt(17))->toBe('https://www.prt17.mpt.mp.br/servicos/certidao-positiva-negativa-2');
});

it('provider: captcha não resolvido é retry e não chega a enviar o formulário', function () {
    Http::fake(['*' => Http::response(paginaPrtFalsa())]);

    $r = (new MptCertidoesProvider(captchaMptFalso(null)))->consultar('mpt-certidoes/emitir', ['documento' => '63112970000107', 'uf' => 'SP']);

    expect($r->status)->toBe('retry');
    Http::assertNotSent(fn ($req) => $req->method() === 'POST');
});

it('provider: captcha recusado pela PRT é retry, nunca veredito', function () {
    Http::fake([
        '*?task=*' => Http::response('<html>Erro na validacao do recaptcha, clique na caixa: Nao sou um robo</html>'),
        '*' => Http::response(paginaPrtFalsa()),
    ]);

    $r = (new MptCertidoesProvider(captchaMptFalso()))->consultar('mpt-certidoes/emitir', ['documento' => '63112970000107', 'uf' => 'SP']);

    expect($r->status)->toBe('retry');
});

it('provider: sem UF que indique PRT, ou com DV errado, é fatal sem tocar a rede', function () {
    Http::fake();

    $semUf = (new MptCertidoesProvider(captchaMptFalso()))->consultar('mpt-certidoes/emitir', ['documento' => '63112970000107', 'uf' => '']);
    $dvErrado = (new MptCertidoesProvider(captchaMptFalso()))->consultar('mpt-certidoes/emitir', ['documento' => '63112970000100', 'uf' => 'SP']);

    expect($semUf->status)->toBe('fatal')->and($dvErrado->status)->toBe('fatal');
    Http::assertNothingSent();
});

it('fonte: negativa com código, regional e comprovante; sem validade declarada', function () {
    Http::fake([
        '*?task=*' => Http::response(htmlMpt()),
        '*' => Http::response(paginaPrtFalsa()),
    ]);
    $raw = (new MptCertidoesProvider(captchaMptFalso()))->consultar('mpt-certidoes/emitir', ['documento' => '63112970000107', 'uf' => 'SP'])->raw;

    $bloco = (new CertidaoMptDiretaFonte)->normalizar($raw)['certidao_mpt_direta'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['certidao_codigo'])->toBe('3327062916abaa16312389')
        ->and($bloco['emissao_data'])->toBe('28/09/2026')
        ->and($bloco['data_validade'])->toBeNull()
        ->and($bloco['mensagem'])->toContain('2ª Região')
        ->and($bloco['comprovante_bytes_base64'])->not->toBeNull();
});

it('🔴 fonte: certidão em nome de OUTRO documento é INDETERMINADO', function () {
    $bloco = (new CertidaoMptDiretaFonte)->normalizar(['data' => [[
        'veredito' => CertidaoMptDocumento::NEGATIVA,
        'documento_certidao' => '63112970000107',
        'documento_consultado' => '33000167000101',
    ]]])['certidao_mpt_direta'];

    expect($bloco['status'])->toBe('INDETERMINADO')->and($bloco)->not->toHaveKey('certidao_codigo');
});

it('fonte: UF da sede escolhe a PRT; sem UF, não se aplica', function () {
    $f = new CertidaoMptDiretaFonte;

    expect($f->params(['documento' => '63112970000107', 'uf' => 'ms']))->toBe(['documento' => '63112970000107', 'uf' => 'MS'])
        ->and($f->aplicavelPara(['documento' => '63112970000107', 'uf' => 'MS']))->toBeTrue()
        ->and($f->aplicavelPara(['documento' => '63112970000107']))->toBeFalse()
        ->and($f->aplicavelPara(['documento' => '63112970000107', 'uf' => 'XX']))->toBeFalse();
});

it('fonte: preço é o da chave vendida, não zero', function () {
    config()->set('consultas.fontes.certidao_mpt', 1.5);

    expect((new CertidaoMptDiretaFonte)->custoCreditos())->toBe(1.5);
});

it('resolver: liberada troca a vendida pela direta; fora da lista, ou sem solver com chave, a revenda segue', function () {
    $vendida = app(FonteRegistry::class)->get('certidao_mpt');
    $alvo = ['documento' => '63112970000107', 'uf' => 'SP'];

    expect($vendida)->toBeInstanceOf(CertidaoMptFonte::class)
        ->and(app(CaminhoDiretoResolver::class)->efetiva($vendida, $alvo))->toBeInstanceOf(CertidaoMptDiretaFonte::class);

    config()->set('services.twocaptcha.key', '');
    config()->set('services.capsolver.key', '');
    expect(app(CaminhoDiretoResolver::class)->efetiva($vendida, $alvo))->toBe($vendida);

    config()->set('services.twocaptcha.key', 'k');
    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect(app(CaminhoDiretoResolver::class)->efetiva($vendida, $alvo))->toBe($vendida);
});

it('provider: certidão acima do teto de linhas sai SEM anexo, com o veredito intacto', function () {
    $linha = '<tr style="text-align: center;"><td>2026</td><td>NF</td><td>000001.2026.01.000/1</td><td>X</br></br></td><td>ATIVO</td></tr>';
    $grande = str_replace('</table>', str_repeat($linha, MptCertidoesProvider::LIMITE_LINHAS_PDF + 1).'</table>', htmlMptPositiva());
    Http::fake([
        '*?task=*' => Http::response($grande),
        '*' => Http::response(paginaPrtFalsa()),
    ]);

    $r = (new MptCertidoesProvider(captchaMptFalso()))->consultar('mpt-certidoes/emitir', ['documento' => '33000167000101', 'uf' => 'RJ']);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')
        ->and($d['veredito'])->toBe(CertidaoMptDocumento::POSITIVA)
        ->and($d['procedimentos'])->toHaveCount(MptCertidoesProvider::LIMITE_LINHAS_PDF + 6)
        ->and($d['comprovante_bytes_base64'])->toBeNull()
        ->and(ini_get('memory_limit'))->not->toBe('768M');
});
