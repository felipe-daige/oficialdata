<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaPbFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazPbCertidaoProvider;
use App\Services\Consultas\SefazPb\CertidaoPbDocumento;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    config()->set('rpa.token', 'teste');
    config()->set('rpa.sefaz_pb.base_url', 'http://rpa-pb.test');
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

function pdfPbReal(): string
{
    return file_get_contents(base_path('tests/Fixtures/SefazPb/regular-original.pdf'));
}

function envelopePb(string $pdf): array
{
    return ['estado' => 'SUCESSO', 'posts_atf' => 1, 'origem_respondeu' => true,
        'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)];
}

it('confere original PB REGULAR preservando escopo prazo e ressalvas próprios', function () {
    $pdf = pdfPbReal();
    expect(hash('sha256', $pdf))->toBe('6f23ad92da1742243e427b26943ea7513934ff0dbba530ce5647345c4142a450');
    Http::fake(['rpa-pb.test/sefaz-pb/certidao' => Http::response(envelopePb($pdf))]);
    $r = app(SefazPbCertidaoProvider::class)->consultar('', ['documento' => '63112970000107']);
    expect($r->status)->toBe('sucesso')->and($r->billable)->toBeFalse()->and($r->price)->toBe(0.0)
        ->and($r->raw['situacao_origem'])->toBe('REGULAR')
        ->and($r->raw['certidao_codigo'])->toBe('5F2A.1F69.9DEA.35DA')
        ->and($r->raw['data_emissao'])->toBe('2026-11-02')->and($r->raw['data_validade'])->toBe('2027-01-01')
        ->and($r->raw['validade_calculada'])->toBeTrue()->and($r->raw['sem_inscricao_ativa'])->toBeTrue()
        ->and(base64_decode($r->raw['certidao_pdf_base64']))->toBe($pdf);
    $bloco = (new CndEstadualDiretaPbFonte)->normalizar($r->raw)['cnd_estadual'];
    expect($bloco['mensagem'])->toContain('REGULAR')->toContain('definitivamente')->toContain('transporte metropolitano')
        ->toContain('cartão CPF/CNPJ')->not->toContain('nada consta na Receita Estadual')
        ->and($bloco['escopo'])->toBe('debitos_fiscais_administrativos_definitivos_e_divida_ativa')
        ->and($bloco['situacao_origem'])->toBe('REGULAR');
    Http::assertSentCount(1);
});

it('não aceita outro alvo situação irregular escopo incompleto ressalva ausente ou prazo desconhecido', function () {
    $t = file_get_contents(base_path('tests/Fixtures/SefazPb/regular-original.txt'));
    foreach ([str_replace('REGULAR', 'IRREGULAR', $t), str_replace('63.112.970/0001-07', '44.230.464/0001-60', $t),
        str_replace('definitivamente', 'provisoriamente', $t), str_replace('60 (sessenta)', '90 (noventa)', $t),
        str_replace('02/11/2026', '31/02/2026', $t), str_replace('Inválida para licitação', 'Ressalva removida', $t),
        str_replace('apresentação conjunta', 'exibição simples', $t), 'Em processamento', 'Restrita ao contribuinte'] as $texto) {
        expect(CertidaoPbDocumento::deTexto($texto, '63112970000107'))->toBeNull();
    }
    expect((new CndEstadualDiretaPbFonte)->normalizar(['situacao' => 'NEGATIVA']))->toBe([]);
});

it('recusa HTML hash divergente contagem inválida e PDF de outro órgão sem fallback', function () {
    foreach ([envelopePb('<html>erro</html>'), [...envelopePb(pdfPbReal()), 'sha256' => 'divergente'],
        [...envelopePb(pdfPbReal()), 'posts_atf' => 2], envelopePb(file_get_contents(base_path('tests/Fixtures/SefazAp/negativa-original.pdf')))] as $env) {
        Http::fake(['rpa-pb.test/sefaz-pb/certidao' => Http::response($env)]);
        $r = app(SefazPbCertidaoProvider::class)->consultar('', ['documento' => '63112970000107']);
        expect($r->status)->toBe('retry')->and($r->raw['situacao'] ?? null)->toBeNull();
        Http::assertSentCount(1);
    }
});

it('aceita transporte do terceiro autorizado mas rejeita PDF próprio para ele', function () {
    Http::fake(['rpa-pb.test/sefaz-pb/certidao' => Http::response(envelopePb(pdfPbReal()))]);
    expect(app(SefazPbCertidaoProvider::class)->consultar('', ['documento' => '44230464000160'])->status)->toBe('retry');
    Http::assertSentCount(1);
});

it('confere o segundo original PB para o terceiro e recusa entrega ao próprio', function () {
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazPb/regular-brasil-salomao.pdf'));
    expect(hash('sha256', $pdf))->toBe('b037b37919a49909015a70b47f83b9458f6da8806c5dba7a8e708e0d4f2002f1');
    Http::fake(['rpa-pb.test/sefaz-pb/certidao' => Http::response(envelopePb($pdf))]);
    $provider = app(SefazPbCertidaoProvider::class);
    $r = $provider->consultar('', ['documento' => '44230464000160']);
    expect($r->status)->toBe('sucesso')->and($r->raw['documento'])->toBe('44230464000160')
        ->and($r->raw['situacao_origem'])->toBe('REGULAR');
    expect($provider->consultar('', ['documento' => '63112970000107'])->status)->toBe('retry');
    Http::assertSentCount(2);
});

it('preserva chave preço gate UF e nenhum envio com serviço vazio ou alvo não autorizado', function () {
    $vendida = new CndEstadualFonte;
    $resolver = app(CaminhoDiretoResolver::class);
    $alvo = ['uf' => 'PB', 'cnpj' => '63112970000107'];
    expect($resolver->efetiva($vendida, $alvo))->toBeInstanceOf(CndEstadualFonte::class);
    config()->set('advocacia.fontes_publicas_liberadas', [CndEstadualDiretaPbFonte::GATE]);
    $fonte = $resolver->efetiva($vendida, $alvo);
    expect($fonte)->toBeInstanceOf(CndEstadualDiretaPbFonte::class)->toBeInstanceOf(FonteNaoIdempotente::class)
        ->and($fonte->chave())->toBe('cnd_estadual')->and($fonte->custoCreditos())->toBe($vendida->custoCreditos())
        ->and($resolver->efetiva($vendida, ['uf' => 'AP', 'cnpj' => $alvo['cnpj']]))->toBeInstanceOf(CndEstadualFonte::class);
    config()->set('rpa.sefaz_pb.base_url', '');
    expect($resolver->efetiva($vendida, $alvo))->toBeInstanceOf(CndEstadualFonte::class)
        ->and(app(SefazPbCertidaoProvider::class)->consultar('', ['documento' => $alvo['cnpj']])->status)->toBe('retry');
    // Desde 08/12/2026 qualquer CNPJ numérico segue para o robô; CPF, CNPJ alfanumérico e lixo não.
    foreach (['12345678909', 'AA112970000107', '123'] as $doc) {
        expect(app(SefazPbCertidaoProvider::class)->consultar('', ['documento' => $doc])->status)->toBe('fatal');
    }
    Http::assertNothingSent();
});

it('job PB não repete falha ambígua ou captcha e não abre pendência automática', function (bool $timeout) {
    config()->set('advocacia.fontes_publicas_liberadas', [CndEstadualDiretaPbFonte::GATE]);
    config()->set('consultas.retry.auto.cooldown_segundos', 0);
    $pedidos = 0;
    Http::fake(['rpa-pb.test/sefaz-pb/certidao' => function () use (&$pedidos, $timeout) {
        $pedidos++;
        if ($timeout) {
            throw new \Illuminate\Http\Client\ConnectionException('Resposta perdida');
        }

        return Http::response(['estado' => 'FALHA', 'codigo' => 'CAPTCHA_HUMANO_NECESSARIO']);
    }]);
    [$lote, $participante, $user] = montarLoteParticipante();
    \App\Jobs\ProcessarConsultaJob::dispatchSync(loteId: $lote, alvoTipo: 'participante',
        alvoId: $participante, userId: $user, tabId: 'pb-teste', consultasIncluidas: ['cnd_estadual'],
        alvo: ['documento' => '63112970000107', 'cnpj' => '63112970000107', 'uf' => 'PB'],
        etapas: ['Preparando consulta', 'Certidão estadual']);
    expect($pedidos)->toBe(1)->and(\App\Models\ConsultaPendencia::where('fonte', 'cnd_estadual')->count())->toBe(0);
})->with(['captcha' => false, 'timeout' => true]);

it('entregas duplicadas do mesmo job PB conservam a intenção mesmo sem resposta cacheável', function () {
    config()->set('advocacia.fontes_publicas_liberadas', [CndEstadualDiretaPbFonte::GATE]);
    Http::fake(['rpa-pb.test/sefaz-pb/certidao' => Http::response(['estado' => 'FALHA', 'codigo' => 'RESULTADO_INDETERMINADO_SEM_REPETICAO'])]);
    [$lote, $participante, $user] = montarLoteParticipante();
    for ($i = 0; $i < 2; $i++) {
        \App\Jobs\ProcessarConsultaJob::dispatchSync(loteId: $lote, alvoTipo: 'participante',
            alvoId: $participante, userId: $user, tabId: 'pb-intencao-estavel', consultasIncluidas: ['cnd_estadual'],
            alvo: ['documento' => '63112970000107', 'cnpj' => '63112970000107', 'uf' => 'PB'],
            etapas: ['Preparando consulta', 'Certidão estadual']);
    }
    $ids = Http::recorded()->map(fn ($par) => $par[0]['pedido_id'])->all();
    expect($ids)->toHaveCount(2)->and(\Illuminate\Support\Str::isUuid($ids[0]))->toBeTrue()
        ->and(array_unique($ids))->toHaveCount(1);
});
