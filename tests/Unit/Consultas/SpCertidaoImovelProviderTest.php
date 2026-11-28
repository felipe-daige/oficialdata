<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\PrefeituraSp\CertidaoImovelSpDocumento;
use App\Services\Consultas\Providers\SpCertidaoImovelProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Certidão de IPTU de SP pela rota do robô (aba viva entre captchas). Medido em 27/11/2026 com
 * emissão real (nº 0002665489-2026): captcha do formulário de 4 caracteres, desafio da F5 de 6, e o
 * PDF por download. A fixture é o `pdftotext -layout` daquele PDF.
 */
beforeEach(function () {
    RateLimiter::clear('sp-iptu-certidao');
    config()->set('rpa.sp_iptu', ['timeout' => 120, 'tentativas_form' => 3, 'tentativas_f5' => 3, 'max_por_hora' => 20]);
});

function spTexto(): string
{
    return file_get_contents(base_path('tests/Fixtures/PrefeituraImovel/sp_certidao.txt'));
}

function spPendente(string $tipo): array
{
    return ['estado' => 'CAPTCHA_PENDENTE', 'sessao' => 's1', 'tipo' => $tipo, 'imagemBase64' => base64_encode('img-'.$tipo), 'tamanhoEsperado' => $tipo === 'f5' ? 6 : 4];
}

function spSucesso(?string $texto = null): array
{
    return ['estado' => 'SUCESSO', 'pdfBase64' => base64_encode('%PDF-1.4 certidao'), 'texto' => $texto ?? spTexto()];
}

/**
 * Robô falso: a 1ª resposta vem de `spIptuCertidao`, as seguintes de `spIptuResponder`, na ordem.
 *
 * @param  list<array<string, mixed>>  $respostas
 */
function spRobo(array $respostas, ?array &$chamadas = null): RpaClient
{
    $chamadas = [];

    return new class($respostas, $chamadas) extends RpaClient
    {
        private mixed $chamadas;

        public function __construct(private array $respostas, array &$chamadas)
        {
            $this->chamadas = &$chamadas;
        }

        public function spIptuCertidao(string $sql): array
        {
            $this->chamadas[] = ['abrir', $sql];

            return array_shift($this->respostas) ?? ['estado' => 'FALHA', 'codigo' => 'SEM_RESPOSTA'];
        }

        public function spIptuResponder(string $sessao, string $resposta): array
        {
            $this->chamadas[] = ['responder', $resposta];

            return array_shift($this->respostas) ?? ['estado' => 'FALHA', 'codigo' => 'SEM_RESPOSTA'];
        }
    };
}

/** @param list<?string> $leituras */
function spSolver(array $leituras, ?array &$opcoes = null): TwoCaptcha
{
    $opcoes = [];

    return new class($leituras, $opcoes) extends TwoCaptcha
    {
        private mixed $opcoes;

        public function __construct(private array $leituras, array &$opcoes)
        {
            $this->opcoes = &$opcoes;
        }

        public function resolverImagem(string $base64, array $opcoes = []): ?string
        {
            $this->opcoes[] = $opcoes;

            return array_shift($this->leituras);
        }
    };
}

function spParams(): array
{
    return ['inscricao' => '00107103931', 'inscricao_informada' => '001.071.0393-1', 'municipio' => 'São Paulo', 'uf' => 'SP', 'sistema' => 'sp_certidao_anonima'];
}

it('form, F5 e PDF: entrega Negativa', function () {
    $robo = spRobo([spPendente('form'), spPendente('f5'), spSucesso()], $chamadas);
    $provider = new SpCertidaoImovelProvider($robo, spSolver(['t3ym', '5uebem'], $opcoes));

    $resposta = $provider->consultar('sp/certidao-imovel', spParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0)
        ->and($resposta->raw['emitida'])->toBeTrue()
        ->and($resposta->raw['status'])->toBe('Negativa')
        ->and($resposta->raw['numero_certidao'])->toBe('0002665489-2026')
        ->and($resposta->raw['codigo_autenticidade'])->toBe('1D47EF2D')
        ->and($resposta->raw['emissao_data'])->toBe('27/11/2026')
        ->and($resposta->raw['data_validade'])->toBe('26/05/2027')
        ->and($resposta->raw['inscricao'])->toBe('001.071.0393-1')
        ->and(base64_decode($resposta->raw['certidao_pdf_base64']))->toStartWith('%PDF')
        ->and($chamadas)->toBe([['abrir', '00107103931'], ['responder', 't3ym'], ['responder', '5uebem']])
        ->and($opcoes)->toBe([
            ['case' => true, 'min' => 4, 'max' => 4],
            ['case' => true, 'min' => 6, 'max' => 6],
        ]);
});

it('PDF de outro SQL não é entregue', function () {
    $texto = str_replace('001.071.0393-1', '999.999.9999-9', spTexto());
    $provider = new SpCertidaoImovelProvider(spRobo([spPendente('form'), spSucesso($texto)]), spSolver(['abcd']));

    $resposta = $provider->consultar('sp/certidao-imovel', spParams());

    expect($resposta->status)->toBe('retry')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->raw)->not->toHaveKey('certidao_pdf_base64');
});

it('arquivo que não é PDF não é entregue', function () {
    $sucesso = ['estado' => 'SUCESSO', 'pdfBase64' => base64_encode('<html>erro</html>'), 'texto' => spTexto()];
    $provider = new SpCertidaoImovelProvider(spRobo([spPendente('form'), $sucesso]), spSolver(['abcd']));

    expect($provider->consultar('sp/certidao-imovel', spParams())->status)->toBe('retry');
});

it('situação que não é REGULAR fica indeterminada', function () {
    $texto = str_replace("é:\nREGULAR.", "é:\nIRREGULAR.", spTexto());
    $provider = new SpCertidaoImovelProvider(spRobo([spPendente('form'), spSucesso($texto)]), spSolver(['abcd']));

    $resposta = $provider->consultar('sp/certidao-imovel', spParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['status'])->toBeNull();
});

it('leitura do solver de tamanho errado não é enviada', function () {
    $robo = spRobo([spPendente('form')], $chamadas);
    $provider = new SpCertidaoImovelProvider($robo, spSolver(['abc']));

    $resposta = $provider->consultar('sp/certidao-imovel', spParams());

    expect($resposta->status)->toBe('retry')
        ->and($chamadas)->toBe([['abrir', '00107103931']]);
});

it('solver sem leitura é retry sem responder', function () {
    $robo = spRobo([spPendente('form')], $chamadas);
    $provider = new SpCertidaoImovelProvider($robo, spSolver([null]));

    expect($provider->consultar('sp/certidao-imovel', spParams())->status)->toBe('retry')
        ->and($chamadas)->toBe([['abrir', '00107103931']]);
});

it('teto de captchas do formulário', function () {
    $robo = spRobo(array_fill(0, 6, spPendente('form')), $chamadas);
    $provider = new SpCertidaoImovelProvider($robo, spSolver(array_fill(0, 6, 'abcd')));

    $resposta = $provider->consultar('sp/certidao-imovel', spParams());

    expect($resposta->status)->toBe('retry')
        ->and(collect($chamadas)->where(0, 'responder')->count())->toBe(3);
});

it('teto de desafios da F5', function () {
    $robo = spRobo([spPendente('form'), ...array_fill(0, 6, spPendente('f5'))], $chamadas);
    $provider = new SpCertidaoImovelProvider($robo, spSolver(['abcd', ...array_fill(0, 6, 'abcdef')]));

    $resposta = $provider->consultar('sp/certidao-imovel', spParams());

    expect($resposta->status)->toBe('retry')
        ->and(collect($chamadas)->where(0, 'responder')->count())->toBe(4);
});

it('sessão vencida ou robô fora do ar é retry', function () {
    $vencida = new SpCertidaoImovelProvider(spRobo([spPendente('form'), ['estado' => 'FALHA', 'codigo' => 'SESSAO_EXPIRADA']]), spSolver(['abcd']));
    $foraDoAr = new SpCertidaoImovelProvider(spRobo([['estado' => 'FALHA', 'codigo' => 'RPA_INALCANCAVEL']]), spSolver([]));

    expect($vencida->consultar('sp/certidao-imovel', spParams())->status)->toBe('retry')
        ->and($foraDoAr->consultar('sp/certidao-imovel', spParams())->status)->toBe('retry');
});

it('diálogo da prefeitura: inscrição desconhecida é não encontrada, o resto é retry', function () {
    $naoAchou = new SpCertidaoImovelProvider(spRobo([spPendente('form'), ['estado' => 'VAZIO', 'mensagem' => 'Contribuinte não encontrado']]), spSolver(['abcd']));
    $outro = new SpCertidaoImovelProvider(spRobo([spPendente('form'), ['estado' => 'VAZIO', 'mensagem' => 'Erro qualquer']]), spSolver(['abcd']));

    $a = $naoAchou->consultar('sp/certidao-imovel', spParams());
    $b = $outro->consultar('sp/certidao-imovel', spParams());

    expect($a->status)->toBe('nao_encontrado')
        ->and($a->raw['mensagem'])->toContain('não encontrado')
        ->and($b->status)->toBe('retry')
        ->and($b->mensagem)->toContain('Erro qualquer')
        ->and($b->mensagem)->not->toContain('—');
});

it('teto por hora não chama o robô', function () {
    for ($i = 0; $i < 20; $i++) {
        RateLimiter::hit('sp-iptu-certidao', 3600);
    }

    $robo = spRobo([spPendente('form')], $chamadas);
    $resposta = (new SpCertidaoImovelProvider($robo, spSolver(['abcd'])))->consultar('sp/certidao-imovel', spParams());

    expect($resposta->status)->toBe('retry')
        ->and($chamadas)->toBe([]);
});

it('CertidaoImovelSpDocumento lê os campos', function () {
    $doc = CertidaoImovelSpDocumento::deTexto(spTexto());

    expect($doc->numero())->toBe('0002665489-2026')
        ->and($doc->sql())->toBe('00107103931')
        ->and($doc->emissao())->toBe('27/11/2026')
        ->and($doc->validade())->toBe('26/05/2027')
        ->and($doc->codigoAutenticidade())->toBe('1D47EF2D')
        ->and($doc->situacao())->toBe('REGULAR');
});
