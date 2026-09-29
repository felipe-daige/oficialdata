<?php

use App\Services\Consultas\Fontes\Advocacia\CeatTrtDiretaFonte;
use App\Services\Consultas\PjeCertidoes\CeatPjeDocumento;
use App\Services\Consultas\PjeCertidoes\CeatRpaDocumento;
use App\Services\Consultas\Providers\CeatDiretaProvider;
use App\Services\Consultas\Providers\CeatRpaProvider;
use App\Services\Rpa\RpaClient;

/**
 * CEAT física dos TRTs 5, 7, 11 e 18 pelo nó `rpa-ceat`. Texto REAL devolvido pelo robô
 * (`pdftotext -layout`, espaços colapsados) das certidões emitidas em 2026-09-29: negativa do CNPJ
 * da casa e positiva do Banco do Brasil (recortada; co-réus pessoas físicas anonimizados no TRT7,
 * requerente mascarado no TRT18).
 */
function textoCeatRpa(string $nome): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/PjeCertidoes/rpa_{$nome}.txt"));
}

function configCeatRpa(array $trts = [5, 7, 11, 18]): void
{
    config()->set('consultas.providers.ceat_rpa', [
        'trts' => $trts, 'custo_voucher_aws' => 0.008, 'custo_recaptcha' => 0.015, 'custo_captcha_imagem' => 0.004,
    ]);
    config()->set('rpa.ceat', ['base_url' => 'http://rpa-ceat:3000', 'timeout' => 600]);
    config()->set('rpa.token', 't');
    config()->set('rpa.proxy_residencial', [
        'ativo' => true, 'host' => 'res.proxy.test', 'porta' => 12321, 'usuario' => 'u', 'senha' => 's',
        'tipo' => 'http', 'pais' => 'country-br', 'sessao_ttl' => 'lifetime-30m',
    ]);
    config()->set('consultas.providers.pje_certidoes.trts_ceat_oficial', [4, 6, 9, 10, 12, 13, 14, 16, 17, 19, 20, 23, 24]);
}

/** Provider com o robô fingido devolvendo `$resposta`; guarda o que foi pedido. */
function providerCeatRpa(array $resposta, ?array &$pedido = null): CeatRpaProvider
{
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldReceive('ceatEmitir')->andReturnUsing(function (...$args) use ($resposta, &$pedido) {
        $pedido = $args;

        return $resposta;
    });

    return new CeatRpaProvider($rpa);
}

beforeEach(fn () => configCeatRpa());

it('TRT5: negativa e positiva reais — número, código, validade, total declarado e varas', function () {
    $neg = CeatRpaDocumento::de(5, textoCeatRpa('trt5_negativa'));
    $pos = CeatRpaDocumento::de(5, textoCeatRpa('trt5_positiva'));

    expect($neg->ehCertidao())->toBeTrue()
        ->and($neg->veredito())->toBe(CeatPjeDocumento::NEGATIVA)
        ->and($neg->numero())->toBe('286020/2026')
        ->and($neg->codigo())->toBe('99926092902537588550')
        ->and($neg->validade())->toBe('29/10/2026')
        ->and($neg->documento())->toBe('63112970000107')
        ->and($neg->processosPorVara())->toBe([])
        ->and($pos->veredito())->toBe(CeatPjeDocumento::POSITIVA)
        ->and($pos->totalDeclarado())->toBe(2910)
        ->and($pos->documento())->toBe('00000000000191')
        ->and($pos->processosPorVara()[0]['vara'])->toBe('1ª Vara do Trabalho de Salvador')
        ->and($pos->processosPorVara()[0]['processos'][0])->toBe('0000888-92.2026.5.05.0001')
        ->and($pos->processosPorNome())->toBe(0);
});

it('🔴 TRT5: linha de processo SEM o documento do réu vai para o grupo de possível homônimo', function () {
    $texto = str_replace(
        '0000562-35.2026.5.05.0001 (BANCO DO BRASIL SA)(00000000000191)',
        '0000562-35.2026.5.05.0001 (BANCO DO BRASIL SA)',
        textoCeatRpa('trt5_positiva'),
    );
    $doc = CeatRpaDocumento::de(5, $texto);

    expect($doc->processosPorNome())->toBe(1)
        ->and(collect($doc->processosPorVara())->firstWhere('vara', 'Só pelo nome — possível homônimo')['processos'])
        ->toBe(['0000562-35.2026.5.05.0001']);
});

it('TRT7: só o acervo FÍSICO; "NÃO HÁ" é negativa, "HÁ 3205" é positiva, e o número quebrado em duas linhas é remontado', function () {
    $neg = CeatRpaDocumento::de(7, textoCeatRpa('trt7_negativa'));
    $pos = CeatRpaDocumento::de(7, textoCeatRpa('trt7_positiva'));
    $numeros = $pos->processosPorVara()[0]['processos'];

    expect($neg->veredito())->toBe(CeatPjeDocumento::NEGATIVA)
        ->and($neg->acervo())->toBe('fisico')
        ->and($neg->numero())->toBe('61676')
        ->and($neg->codigo())->toBe('CA48658BE0')
        ->and($neg->validade())->toBe('29/10/2026')
        ->and($neg->documento())->toBe('63112970000107')
        ->and($pos->veredito())->toBe(CeatPjeDocumento::POSITIVA)
        ->and($pos->totalDeclarado())->toBe(3205)
        ->and($numeros[0])->toBe('0001647-63.2012.5.07.0010')
        // "0058100-" antes da quebra de página, "57.2007.5.07.0009" depois do cabeçalho.
        ->and($numeros[1])->toBe('0058100-57.2007.5.07.0009')
        ->and($numeros)->toContain('0124600-13.2004.5.07.0009');
});

it('TRT11: negativa real — validade por extenso vira data', function () {
    $neg = CeatRpaDocumento::de(11, textoCeatRpa('trt11_negativa'));

    expect($neg->ehCertidao())->toBeTrue()
        ->and($neg->veredito())->toBe(CeatPjeDocumento::NEGATIVA)
        ->and($neg->numero())->toBe('709779')
        ->and($neg->codigo())->toBe('NksYfuARLW')
        ->and($neg->emissao())->toBe('10/09/2026')
        ->and($neg->validade())->toBe('10/10/2026')
        ->and($neg->documento())->toBe('63112970000107');
});

it('TRT18: dois graus juntados — negativa só com os dois negativos; positiva lista por instância; validade = emissão + 30', function () {
    $neg = CeatRpaDocumento::de(18, textoCeatRpa('trt18_negativa'));
    $pos = CeatRpaDocumento::de(18, textoCeatRpa('trt18_positiva'));
    $umPositivo = preg_replace('/CERTIDÃO NEGATIVA DE AÇÕES TRABALHISTAS DE COMPETÊNCIA/u', 'CERTIDÃO POSITIVA DE AÇÕES TRABALHISTAS DE COMPETÊNCIA', textoCeatRpa('trt18_negativa'), 1);

    expect($neg->veredito())->toBe(CeatPjeDocumento::NEGATIVA)
        ->and($neg->numero())->toBeNull()
        ->and($neg->codigo())->toContain(' / ')
        ->and($neg->validade())->toBe('29/10/2026')
        ->and($neg->documento())->toBe('63112970000107')
        ->and($pos->veredito())->toBe(CeatPjeDocumento::POSITIVA)
        ->and(array_column($pos->processosPorVara(), 'vara'))->toBe(['1ª instância', '2ª instância (competência originária)'])
        ->and($pos->processosPorVara()[0]['processos'][0])->toBe('0045300-13.1994.5.18.0052')
        ->and(CeatRpaDocumento::de(18, $umPositivo)->veredito())->toBe(CeatPjeDocumento::POSITIVA);
});

it('texto que não é CEAT do TRT pedido não é certidão', function () {
    expect(CeatRpaDocumento::de(5, '<html>Human Verification</html>')->ehCertidao())->toBeFalse()
        ->and(CeatRpaDocumento::de(7, textoCeatRpa('trt5_negativa'))->ehCertidao())->toBeFalse();
});

it('roteador: 5, 7, 11 e 18 vão ao nó; fora da lista a revenda segue; 5 exige o residencial e 11 o ISP', function () {
    foreach ([5, 7, 11, 18] as $trt) {
        expect(CeatDiretaProvider::estrategia($trt))->toBe('rpa');
    }
    expect(CeatDiretaProvider::pronta(7))->toBeTrue()
        ->and(CeatDiretaProvider::pronta(5))->toBeTrue();

    config()->set('rpa.proxy_isp', ['ativo' => true, 'host' => 'isp.proxy.test', 'porta' => 12323, 'usuario' => 'u', 'senha' => 's', 'tipo' => 'http']);
    config()->set('rpa.proxy_residencial.ativo', false);
    // TRT5 só pelo residencial (bloqueia IP de fora do Brasil); TRT11 pelo ISP.
    expect(CeatDiretaProvider::pronta(5))->toBeFalse()
        ->and(CeatDiretaProvider::pronta(11))->toBeTrue()
        ->and(CeatDiretaProvider::pronta(7))->toBeTrue()
        ->and(CeatDiretaProvider::pronta(18))->toBeTrue();

    config()->set('rpa.proxy_isp.ativo', false);
    expect(CeatDiretaProvider::pronta(11))->toBeFalse();

    configCeatRpa([5, 7, 18]);
    expect(CeatDiretaProvider::estrategia(11))->toBeNull();

    config()->set('rpa.ceat.base_url', '');
    expect(CeatDiretaProvider::pronta(7))->toBeFalse();
});

it('🔴 fonte: o TRT18 só se aplica com o REQUERENTE (dono da conta), e ele vai nos params', function () {
    $fonte = new CeatTrtDiretaFonte;
    $alvo = ['documento' => '63112970000107', 'uf' => 'GO', 'municipio' => 'Goiânia'];

    expect($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->aplicavelPara($alvo + ['nome_solicitante' => 'Fulano de Tal', 'cpf_solicitante' => '123']))->toBeFalse();

    $comRequerente = $alvo + ['nome_solicitante' => 'Fulano de Tal', 'cpf_solicitante' => '529.982.247-25'];
    expect($fonte->aplicavelPara($comRequerente))->toBeTrue()
        ->and($fonte->params($comRequerente))->toMatchArray(['trt' => 18, 'nome_solicitante' => 'Fulano de Tal', 'cpf_solicitante' => '52998224725'])
        ->and($fonte->aplicavelPara(['documento' => '63112970000107', 'uf' => 'CE', 'municipio' => 'Fortaleza']))->toBeTrue();
});

it('provider: sucesso vira o data[0] comum, lê e APAGA o PDF do volume, e soma o custo dos vouchers', function () {
    $relativo = 'rpa/ceat/ceat-trt5-teste-'.uniqid().'.pdf';
    @mkdir(storage_path('app/rpa/ceat'), 0775, true);
    file_put_contents(storage_path('app/'.$relativo), '%PDF-1.4 falso');

    $r = providerCeatRpa(['estado' => 'SUCESSO', 'trt' => 5, 'arquivo' => $relativo, 'texto' => textoCeatRpa('trt5_positiva'), 'vouchers' => 2, 'tentativas' => 1], $pedido)
        ->consultar('ceat-rpa/emitir', ['trt' => 5, 'documento' => '00.000.000/0001-91']);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')
        ->and($pedido)->toBe([5, '00000000000191', null, null])
        ->and($d['veredito'])->toBe(CeatPjeDocumento::POSITIVA)
        ->and($d['total_declarado'])->toBe(2910)
        ->and($d['acervo'])->toBe('fisico_eletronico')
        ->and($d['documento_certidao'])->toBe($d['documento_consultado'])
        ->and(base64_decode($d['comprovante_bytes_base64']))->toBe('%PDF-1.4 falso')
        ->and(is_file(storage_path('app/'.$relativo)))->toBeFalse()
        ->and($r->price)->toBe(0.016);
});

it('🔴 provider: TRT18 manda o requerente; sem ele é fatal e o robô nem é chamado', function () {
    $pedido = null;
    $sem = providerCeatRpa(['estado' => 'SUCESSO'], $pedido)->consultar('x', ['trt' => 18, 'documento' => '63112970000107']);
    expect($sem->status)->toBe('fatal')->and($pedido)->toBeNull();

    providerCeatRpa(['estado' => 'SUCESSO', 'texto' => textoCeatRpa('trt18_negativa'), 'arquivo' => null], $pedido)
        ->consultar('x', ['trt' => 18, 'documento' => '63112970000107', 'nome_solicitante' => 'Fulano de Tal', 'cpf_solicitante' => '529.982.247-25']);
    expect($pedido)->toBe([18, '63112970000107', 'Fulano de Tal', '52998224725']);
});

it('provider: falha do robô é retry sem cobrar; documento recusado é fatal com a origem tendo falado', function () {
    $falha = providerCeatRpa(['estado' => 'FALHA', 'codigo' => 'DESAFIO_ANTIBOT', 'vouchers' => 5])->consultar('x', ['trt' => 5, 'documento' => '63112970000107']);
    $recusa = providerCeatRpa(['estado' => 'SUCESSO', 'documento_recusado' => true, 'mensagem' => 'CNPJ inválido'])->consultar('x', ['trt' => 7, 'documento' => '63112970000107']);

    expect($falha->status)->toBe('retry')
        ->and($falha->billable)->toBeFalse()
        ->and($falha->price)->toBe(0.04)
        ->and($recusa->status)->toBe('fatal')
        ->and($recusa->origemRespondeu)->toBeTrue();
});

it('🔴 fonte: certidão emitida para OUTRO documento não vira resultado (foi o que a máscara do TRT11 fez)', function () {
    $texto = str_replace('63.112.970/0001-07', '31.129.700/0010-76', textoCeatRpa('trt11_negativa'));
    $r = providerCeatRpa(['estado' => 'SUCESSO', 'texto' => $texto, 'arquivo' => null])->consultar('x', ['trt' => 11, 'documento' => '63112970000107']);
    $bloco = (new CeatTrtDiretaFonte)->normalizar($r->raw)['ceat_trt_direta'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['mensagem'])->toContain('outro documento');
});

it('painel do admin (CaminhosCeat): diz por onde cada TRT sai com as MESMAS regras do resolver', function () {
    config()->set('services.twocaptcha.key', 'k');
    config()->set('advocacia.fontes_publicas_liberadas', ['ceat_trt_direta']);
    configCeatRpa([7, 18]);
    $linha = fn (int $trt) => collect(\App\Support\Consultas\CaminhosCeat::tabela())->firstWhere('trt', $trt);

    expect($linha(7)['fisica'])->toMatchArray(['caminho' => 'direto', 'via' => 'rpa'])
        ->and($linha(18)['fisica']['nota'])->toContain('dono da conta')
        ->and($linha(5)['fisica']['caminho'])->toBe('revenda')
        ->and($linha(5)['fisica']['nota'])->toContain('CEAT_RPA_TRTS')
        ->and($linha(22)['fisica']['caminho'])->toBe('nenhum')
        ->and($linha(7)['digital']['caminho'])->toBe('revenda'); // a digital não está liberada aqui

    // Tirar a liberação da direta derruba o painel junto — ele não tem lista própria.
    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect($linha(7)['fisica']['caminho'])->toBe('revenda');
});
