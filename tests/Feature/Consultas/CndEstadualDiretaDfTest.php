<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaDfFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazDfCertidaoProvider;
use App\Services\Consultas\SefazDf\CertidaoDfDocumento;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    config()->set('rpa.token', 'teste');
    config()->set('rpa.sefaz_df.base_url', 'http://rpa-df.test');
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

function envelopeDfLocal(string $pdf): array
{
    return ['estado' => 'SUCESSO', 'posts' => 1, 'relatorios' => 1,
        'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)];
}

it('DF confere original identidade datas explícitas finalidade e dívida ativa', function () {
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazDf/negativa-original.pdf'));
    Http::fake(['rpa-df.test/sefaz-df/certidao' => Http::response(envelopeDfLocal($pdf))]);
    $r = app(SefazDfCertidaoProvider::class)->consultar('', ['documento' => '63112970000107']);
    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.0)
        ->and($r->raw['certidao_codigo'])->toBe('321200823012026')
        ->and($r->raw['data_emissao'])->toBe('2026-11-03')
        ->and($r->raw['data_validade'])->toBe('2027-02-01')
        ->and($r->raw['validade_calculada'])->toBeFalse()
        ->and($r->raw['sem_inscricao_ativa'])->toBeTrue()
        ->and($r->raw['observacao_origem'])->toContain('CNPJ não cadastrado no Distrito Federal')
        ->and($r->raw['escopo'])->toContain('inclusive_divida_ativa');
    Http::assertSentCount(1);
});

it('DF aceita negativa sem ressalva cadastral mesmo com NAO CADASTRADO em outros campos', function () {
    $texto = file_get_contents(base_path('tests/Fixtures/SefazDf/negativa-com-inscricao.txt'));
    $dados = CertidaoDfDocumento::deTexto($texto, '63112970000107');

    expect($dados)->not->toBeNull()
        ->and($dados['sem_inscricao_ativa'])->toBeFalse()
        ->and($dados['certidao_codigo'])->toBe('999999999992026')
        ->and($dados['data_emissao'])->toBe('2026-12-16')
        ->and($dados['data_validade'])->toBe('2027-03-16')
        ->and($dados['observacao_origem'])->not->toContain('não cadastrado');

    $bloco = (new CndEstadualDiretaDfFonte)->normalizar($dados)['cnd_estadual'];
    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['mensagem'])->toContain('Junto ao GDF', 'ressalva de cobrança futura')
        ->and($bloco['mensagem'])->not->toContain('não cadastrado');
});

it('DF aceita contribuinte cadastrado com a cidade entre o CNPJ e os rótulos', function () {
    $texto = file_get_contents(base_path('tests/Fixtures/SefazDf/negativa-contribuinte-cidade.txt'));
    $dados = CertidaoDfDocumento::deTexto($texto, '63112970000107');

    expect($dados)->not->toBeNull()
        ->and($dados['situacao'])->toBe('NEGATIVA')
        ->and($dados['sem_inscricao_ativa'])->toBeFalse()
        ->and($dados['data_validade'])->toBe('2027-03-16');

    // A cidade não pode virar curinga: CNPJ com rótulo, dígitos ou outro CNPJ continuam recusados.
    foreach ([str_replace('PLANO PILOTO', 'CNPJ: 12', $texto), str_replace('PLANO PILOTO', '44.230.464/0001-60', $texto),
        str_replace('63.112.970/0001-07', '44.230.464/0001-60', $texto)] as $invalido) {
        expect(CertidaoDfDocumento::deTexto($invalido, '63112970000107'))->toBeNull();
    }
});

it('DF sem ressalva cadastral ainda exige o CNPJ na coluna, número e negativa inequívoca', function () {
    $texto = file_get_contents(base_path('tests/Fixtures/SefazDf/negativa-com-inscricao.txt'));

    foreach ([str_replace('63.112.970/0001-07', '', $texto).' 63.112.970/0001-07',
        str_replace('999999999992026', '', $texto), $texto.' POSITIVA'] as $invalido) {
        expect(CertidaoDfDocumento::deTexto($invalido, '63112970000107'))->toBeNull();
    }
});

it('DF recusa outro alvo órgão escopo finalidade situação e data inválida', function () {
    $t = file_get_contents(base_path('tests/Fixtures/SefazDf/negativa-real.txt'));
    foreach ([str_replace('63.112.970/0001-07', '44.230.464/0001-60', $t),
        str_replace('DISTRITO FEDERAL', 'OUTRO ORGAO', $t), str_replace('Junto ao GDF', 'Licitação', $t),
        str_replace('inclusive os relativos à Divida Ativa', 'sem cobertura adicional', $t),
        str_replace('NEGATIVA', 'POSITIVA', $t), str_replace('03/11/2026', '31/02/2026', $t),
        str_replace('01 de fevereiro de 2027', '31 de fevereiro de 2027', $t)] as $texto) {
        expect(CertidaoDfDocumento::deTexto($texto, '63112970000107'))->toBeNull();
    }
});

it('DF libera nova tentativa só com confirmação explícita de zero envios', function (array $envelope, bool $podeTentar) {
    Http::fake(['rpa-df.test/sefaz-df/certidao' => Http::response($envelope)]);

    $r = app(SefazDfCertidaoProvider::class)->consultar('', ['documento' => '63112970000107',
        'pedido_id' => '886313e1-3b8a-5372-9b90-0c9aee199e5d']);

    expect($r->status)->toBe('retry')
        ->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0)
        ->and($r->semRetentativa)->toBe(! $podeTentar)
        ->and($r->mensagem)->toContain($podeTentar ? 'Nenhum pedido foi enviado' : 'confira a operação');
    Http::assertSentCount(1);
})->with([
    'sem envio' => [['estado' => 'FALHA', 'codigo' => 'DF_NADA_ENVIADO', 'posts' => 0], true],
    'recusa da origem' => [['estado' => 'FALHA', 'codigo' => 'ORIGEM_DF_RECUSOU_PEDIDO', 'posts' => 1], false],
    'código divergente' => [['estado' => 'FALHA', 'codigo' => 'DF_NADA_ENVIADO', 'posts' => 1], false],
    'contagem ausente' => [['estado' => 'FALHA', 'codigo' => 'DF_NADA_ENVIADO'], false],
    'contagem textual' => [['estado' => 'FALHA', 'codigo' => 'DF_NADA_ENVIADO', 'posts' => '0'], false],
    'reserva preservada' => [['estado' => 'FALHA', 'codigo' => 'ATO_DF_NAO_CONFERIDO_SEM_REPETICAO', 'posts' => 0], false],
    'versão anterior' => [['estado' => 'FALHA', 'codigo' => 'VERIFICACAO_NATIVA_NAO_CONCLUIDA'], false],
]);

it('DF não aceita HTML hash divergente nem contagem adicional e não repete transporte', function () {
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazDf/negativa-original.pdf'));
    foreach ([envelopeDfLocal('<html>erro</html>'), [...envelopeDfLocal($pdf), 'sha256' => 'errado'],
        [...envelopeDfLocal($pdf), 'posts' => 2], [...envelopeDfLocal($pdf), 'relatorios' => 2],
        ['estado' => 'FALHA', 'codigo' => 'VERIFICACAO_NATIVA_NAO_CONCLUIDA']] as $envelope) {
        Http::fake(['rpa-df.test/sefaz-df/certidao' => Http::response($envelope)]);
        $resposta = app(SefazDfCertidaoProvider::class)->consultar('', ['documento' => '63112970000107']);
        expect($resposta->status)->toBe('retry')->and($resposta->semRetentativa)->toBeTrue();
        Http::assertSentCount(1);
    }
});

it('DF gate fechado e URL vazia não abrem executor nem enviam ao nó genérico', function () {
    Http::fake();
    $fonte = new CndEstadualDiretaDfFonte;
    expect($fonte)->toBeInstanceOf(FonteNaoIdempotente::class)->and($fonte->pronta())->toBeFalse();
    $resolver = app(CaminhoDiretoResolver::class);
    expect($resolver->efetiva(new CndEstadualFonte, ['uf' => 'DF', 'documento' => '63112970000107']))->toBeInstanceOf(CndEstadualFonte::class);
    config()->set('rpa.sefaz_df.base_url', '');
    expect(app(SefazDfCertidaoProvider::class)->consultar('', ['documento' => '63112970000107'])->status)->toBe('retry');
    Http::assertNothingSent();
});
