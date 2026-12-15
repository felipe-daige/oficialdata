<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaPiFonte;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualPiFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazPiCertidaoProvider;
use App\Services\Consultas\SefazPi\CertidaoPiDocumento;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

const CNPJ_CASA_PI = '63112970000107';
const PEDIDO_ORIGEM_PI = '2600010035024812';

it('lê a negativa original, o alvo, os números e as datas impressas', function () {
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazPi/negativa.pdf'));
    $dados = CertidaoPiDocumento::dePdf($pdf, CNPJ_CASA_PI);

    expect($dados)->toMatchArray([
        'situacao' => 'NEGATIVA',
        'identidade_pdf_conferida' => true,
        'certidao_codigo' => '2600010235024804',
        'autenticacao' => '629181CE-4E22-4306-BDC7-FF19F47DE3E1',
        'data_emissao' => '2026-12-10',
        'data_validade' => '2027-02-08',
        'validade_calculada' => false,
    ]);
});

it('reconhece positivas mesmo sem todos os campos e mantém texto ilegível indeterminado', function () {
    $texto = ' CPF/CNPJ: 63.112.970/0001-07 VÁLIDA ATÉ 31/02/2027';
    $positiva = CertidaoPiDocumento::deTexto('CERTIDÃO POSITIVA DE DÉBITOS'.$texto, CNPJ_CASA_PI);

    expect($positiva)->toMatchArray(['situacao' => 'POSITIVA', 'autenticacao' => null, 'data_validade' => null])
        ->and(CertidaoPiDocumento::deTexto('CERTIDÃO POSITIVA COM EFEITOS DE NEGATIVA'.$texto, CNPJ_CASA_PI)['situacao'])
        ->toBe('POSITIVA COM EFEITOS DE NEGATIVA')
        ->and(CertidaoPiDocumento::deTexto('', CNPJ_CASA_PI)['situacao'])->toBe('INDETERMINADO');
});

it('arquiva os bytes originais e recusa PDF de outro alvo ou com hash divergente', function () {
    Storage::fake('local');
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazPi/negativa.pdf'));
    $resposta = [
        'estado' => 'SUCESSO', 'formato_original' => 'PDF', 'pdf_tipo' => 'ORIGINAL',
        'id' => PEDIDO_ORIGEM_PI, 'tipoSolicitacao' => 'AUTOMÁTICA',
        'reemissao_vigente' => true, 'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf),
    ];
    $provider = app(SefazPiCertidaoProvider::class);
    $r = $provider->conferirEntrega($resposta, CNPJ_CASA_PI, 1);
    $bloco = (new CndEstadualDiretaPiFonte)->normalizar($r->raw)['cnd_estadual'];

    expect($r->status)->toBe('sucesso')
        ->and($bloco['status'])->toBe('Negativa')
        ->and($bloco['numero_solicitacao'])->toBe(PEDIDO_ORIGEM_PI)
        ->and($bloco['reemissao_vigente'])->toBeTrue()
        ->and($bloco['autenticacao'])->toBe('629181CE-4E22-4306-BDC7-FF19F47DE3E1')
        ->and(Storage::disk('local')->get($bloco['comprovante_arquivo']))->toBe($pdf)
        ->and($provider->conferirEntrega($resposta, '11222333000181', 1)->status)->toBe('fatal')
        ->and($provider->conferirEntrega(array_replace($resposta, ['sha256' => str_repeat('0', 64)]), CNPJ_CASA_PI, 1)->status)
        ->toBe('fatal');
});

it('usa o host dedicado para emissão e recuperação e torna pedido em análise fatal sem cobrança', function () {
    config(['rpa.sefaz_pi.base_url' => 'http://rpa-pi.test:3032', 'rpa.base_url' => 'http://rpa-principal.test',
        'rpa.token' => str_repeat('t', 32)]);
    Http::fake([
        'http://rpa-pi.test:3032/sefaz-pi/certidao' => Http::response([
            'estado' => 'FALHA', 'codigo' => 'NAO_EMITIU_AUTOMATICA', 'id' => PEDIDO_ORIGEM_PI,
        ]),
        'http://rpa-pi.test:3032/sefaz-pi/recuperar' => Http::response(['estado' => 'FALHA']),
    ]);
    Http::preventStrayRequests();
    $provider = app(SefazPiCertidaoProvider::class);
    $id = (string) Str::uuid();

    expect($provider->consultar('', ['documento' => '63112970000108', 'pedido_id' => $id, 'responsavel_api_id' => '1'])->status)
        ->toBe('fatal');
    Http::assertNothingSent();

    $r = $provider->consultar('', ['documento' => CNPJ_CASA_PI, 'pedido_id' => $id, 'responsavel_api_id' => '1']);
    expect($r->status)->toBe('fatal')
        ->and($r->billable)->toBeFalse()
        ->and($r->semRetentativa)->toBeTrue()
        ->and($r->mensagem)->toBe('O pedido nº '.PEDIDO_ORIGEM_PI.' ficou em análise na SEFAZ-PI.');
    app(RpaClient::class)->sefazPiCertidao(CNPJ_CASA_PI, $id, '1', recuperar: true);

    foreach (['certidao', 'recuperar'] as $rota) {
        Http::assertSent(fn ($req) => $req->url() === 'http://rpa-pi.test:3032/sefaz-pi/'.$rota
            && $req['pedido_id'] === $id && $req['documento'] === CNPJ_CASA_PI && $req['responsavel_id'] === '1');
    }
    Http::assertSentCount(2);
});

it('mantém a revenda em duas etapas na web enquanto o gate está fechado e prioriza o robô ao abrir', function () {
    config(['advocacia.fontes_publicas_liberadas' => [CndEstadualPiFonte::GATE], 'consultas.infosimples_ativo' => true,
        'consultas.infosimples_token' => 'somente-teste', 'rpa.sefaz_pi.base_url' => 'http://rpa-pi.test:3032']);
    $alvo = ['uf' => 'PI', 'documento' => CNPJ_CASA_PI, 'cnpj' => CNPJ_CASA_PI, 'tipo' => 'PJ'];
    $resolver = app(CaminhoDiretoResolver::class);
    $generica = new CndEstadualFonte;

    expect($resolver->efetiva($generica, $alvo))->toBeInstanceOf(CndEstadualPiFonte::class)
        ->and($resolver->efetiva($generica, $alvo + ['canal' => 'api'])->pronta())->toBeFalse();

    config(['advocacia.fontes_publicas_liberadas' => [CndEstadualPiFonte::GATE, CndEstadualDiretaPiFonte::GATE]]);
    expect($resolver->efetiva($generica, $alvo))->toBeInstanceOf(CndEstadualDiretaPiFonte::class)
        ->and($resolver->efetiva($generica, $alvo + ['canal' => 'api'])->pronta())->toBeTrue();
});
