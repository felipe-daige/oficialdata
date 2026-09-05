<?php

use App\Services\Consultas\CertidaoRegistro;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CguCncAgentePublicoFonte;
use App\Services\Consultas\Fontes\Advocacia\CguCncFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_pf_liberadas', []);
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

/** `data[0]` do contrato do painel (2026-07-29), sanitizado. */
function cncData(array $override = []): array
{
    return array_replace([
        'bases_dados_consultas' => [
            ['nome' => 'CEIS', 'situacao' => 'Nada Consta', 'url_detalhes' => 'https://exemplo/ceis'],
            ['nome' => 'CNEP', 'situacao' => 'Nada Consta', 'url_detalhes' => 'https://exemplo/cnep'],
            ['nome' => 'CEPIM', 'situacao' => 'Nada Consta', 'url_detalhes' => 'https://exemplo/cepim'],
            ['nome' => 'CGU-PJ', 'situacao' => 'Nada Consta', 'url_detalhes' => 'https://exemplo/cgupj'],
        ],
        'codigo_controle' => '11111111111111111111',
        'conseguiu_emitir_certidao_negativa' => true,
        'consultado' => 'EMPRESA EXEMPLO LTDA',
        'cpf_cnpj' => '12.345.678/9012-34',
        'data_validade' => '11/11/2026',
        'datahora_emissao' => '16/12/2022 20:38:24',
        'mensagem' => 'Certidão emitida.',
        'site_receipt' => 'https://exemplo/recibo.pdf',
    ], $override);
}

test('a CNC fica registrada mas gated ate a validacao publica, e PF depende de gate proprio', function () {
    $registry = app(FonteRegistry::class);

    expect($registry->get('cgu_cnc'))->not->toBeNull()
        ->and($registry->get('cgu_cnc')->pronta())->toBeFalse()
        ->and($registry->get('cgu_cnc')->slug())->toBe('cgu/cnc-tipo1')
        // A origem aceita CPF, mas a execução nasce PJ-only até o smoke PF.
        ->and($registry->get('cgu_cnc')->aceitaPessoa())->toBe(['PJ']);

    config()->set('advocacia.fontes_publicas_liberadas', ['cgu_cnc']);
    expect($registry->get('cgu_cnc')->pronta())->toBeTrue();

    config()->set('advocacia.fontes_pf_liberadas', ['cgu_cnc']);
    expect($registry->get('cgu_cnc')->aceitaPessoa())->toBe(['PF', 'PJ']);
});

test('envia exatamente um documento, conforme o tipo do alvo', function () {
    expect((new CguCncFonte)->params(['tipo_pessoa' => 'PJ', 'documento' => '12.345.678/9012-34']))
        ->toBe(['cnpj' => '12345678901234'])
        ->and((new CguCncFonte)->params(['tipo_pessoa' => 'PF', 'documento' => '111.444.777-35']))
        ->toBe(['cpf' => '11144477735']);
});

test('200 com todas as bases limpas emite certidao Negativa e preserva as bases', function () {
    $bloco = (new CguCncFonte)->normalizar(['data' => [cncData()]])['cgu_cnc'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['certidao_codigo'])->toBe('11111111111111111111')
        ->and($bloco['data_validade'])->toBe('11/11/2026')
        ->and($bloco['conseguiu_emitir'])->toBeTrue()
        ->and($bloco['nome'])->toBe('EMPRESA EXEMPLO LTDA')
        ->and($bloco['total_bases'])->toBe(4)
        ->and($bloco['bases_com_apontamento'])->toBe([])
        ->and($bloco['bases_consultadas'][0])
        ->toBe(['nome' => 'CEIS', 'situacao' => 'Nada Consta', 'url_detalhes' => 'https://exemplo/ceis'])
        ->and($bloco['comprovante'])->toBe('https://exemplo/recibo.pdf');
});

test('a data de emissao sai do datahora (o parse BR nao aceita a hora junto)', function () {
    $bloco = (new CguCncFonte)->normalizar(['data' => [cncData()]])['cgu_cnc'];

    // Sem o recorte, DataBr::parse devolveria null e o CertidaoRegistro gravaria "emitida hoje".
    expect($bloco['emissao_data'])->toBe('16/12/2022')
        ->and($bloco['datahora_emissao'])->toBe('16/12/2022 20:38:24')
        ->and(App\Support\DataBr::parse($bloco['emissao_data'])?->format('Y-m-d'))->toBe('2022-12-16');
});

test('UMA base com apontamento torna a certidao Positiva e diz qual acusou', function () {
    $data = cncData();
    $data['bases_dados_consultas'][1]['situacao'] = 'Consta 1 registro';
    $data['conseguiu_emitir_certidao_negativa'] = false;

    $bloco = (new CguCncFonte)->normalizar(['data' => [$data]])['cgu_cnc'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['bases_com_apontamento'])->toBe(['CNEP'])
        ->and($bloco['total_bases'])->toBe(4);
});

test('sem apontamento mas sem emissao confirmada NAO vira Positiva nem Negativa', function () {
    $bloco = (new CguCncFonte)->normalizar([
        'data' => [cncData(['conseguiu_emitir_certidao_negativa' => false])],
    ])['cgu_cnc'];

    // A origem pode ter falhado ao emitir: afirmar qualquer veredito seria inventar resultado.
    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['bases_com_apontamento'])->toBe([]);
});

test('611 é INDETERMINADO e preserva a mensagem acionavel da origem', function () {
    $bloco = (new CguCncFonte)->normalizar([
        'code' => 611,
        'code_message' => 'Os dados estão incompletos no site ou aplicativo de origem e não puderam ser retornados.',
        'errors' => ['Os dados não podem ser exibidos. Entre em contato.'],
        'data' => [],
        'site_receipts' => ['https://exemplo/recibo-611.html'],
    ], 'indeterminado')['cgu_cnc'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['mensagem'])->toContain('Os dados não podem ser exibidos')
        // 611 é billable e devolve comprovante — tem que ser arquivado do mesmo jeito.
        ->and($bloco['comprovante'])->toBe('https://exemplo/recibo-611.html');
});

test('612 é NAO_ENCONTRADA — nunca "nada consta", que nesta fonte vem dentro do 200', function () {
    $bloco = (new CguCncFonte)->normalizar([
        'code' => 612,
        'code_message' => 'A consulta não retornou dados no site ou aplicativo de origem no qual a automação foi executada.',
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'data' => [],
        'site_receipts' => ['https://exemplo/recibo-612.html'],
    ], 'nao_encontrado')['cgu_cnc'];

    expect($bloco['status'])->toBe('NAO_ENCONTRADA')
        ->and($bloco['status'])->not->toBe('Negativa')
        ->and($bloco['comprovante'])->toBe('https://exemplo/recibo-612.html');
});

test('a CNC de agente publico é PF por CONTRATO da origem, nao por gate nosso', function () {
    $fonte = new CguCncAgentePublicoFonte;

    // `cgu/cnc-tipo2` só publica `cpf`, e como OBRIGATÓRIO — não é fonte PJ esperando smoke PF.
    expect($fonte->slug())->toBe('cgu/cnc-tipo2')
        ->and($fonte->aceitaPessoa())->toBe(['PF']);

    // Liberar o gate de PF não muda nada aqui (ela nunca dependeu dele)...
    config()->set('advocacia.fontes_pf_liberadas', ['cgu_cnc_agente_publico']);
    expect($fonte->aceitaPessoa())->toBe(['PF']);

    // ...e liberar a fonte publicamente também não a torna PJ.
    config()->set('advocacia.fontes_publicas_liberadas', ['cgu_cnc_agente_publico']);
    expect($fonte->pronta())->toBeTrue()
        ->and($fonte->aceitaPessoa())->toBe(['PF']);
});

test('alvo PJ nao chega ao provider da CNC de agente publico (nao queima 606 billable)', function () {
    $fonte = new CguCncAgentePublicoFonte;
    $pj = ['tipo_pessoa' => 'PJ', 'documento' => '63112970000107'];

    expect($fonte->aplicavelPara($pj))->toBeFalse()
        ->and($fonte->params($pj))->toBe(['cpf' => ''])
        ->and($fonte->aplicavelPara(['tipo_pessoa' => 'PF', 'documento' => '084.036.521-78']))->toBeTrue()
        ->and($fonte->params(['tipo_pessoa' => 'PF', 'documento' => '084.036.521-78']))
        ->toBe(['cpf' => '08403652178']);
});

test('as duas emissoes da CNC compartilham a normalizacao', function () {
    $bloco = (new CguCncAgentePublicoFonte)->normalizar(['data' => [cncData([
        'bases_dados_consultas' => [
            ['nome' => 'ePAD', 'situacao' => 'Nada Consta'],
            ['nome' => 'CGU-PAD', 'situacao' => 'Consta 1 registro'],
        ],
        'conseguiu_emitir_certidao_negativa' => false,
    ])]])['cgu_cnc_agente_publico'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['bases_com_apontamento'])->toBe(['CGU-PAD'])
        ->and($bloco['total_bases'])->toBe(2)
        ->and($bloco['emissao_data'])->toBe('16/12/2022');
});

test('status sem certidao emitida nao gera registro canonico em certidoes', function () {
    $registro = new CertidaoRegistro;

    foreach (['INDETERMINADO', 'NAO_ENCONTRADA'] as $status) {
        expect($registro->registrar('cgu_cnc', ['status' => $status], 1, 'participante', 1, '12345678901234', 1))
            ->toBeNull();
    }
});
