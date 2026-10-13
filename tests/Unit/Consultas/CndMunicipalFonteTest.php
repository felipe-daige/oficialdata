<?php

use App\Services\Consultas\Fontes\CndMunicipalFonte;

it('normaliza nome de cidade (acento/espacos)', function () {
    expect(CndMunicipalFonte::normalizarCidade('RIO DE JANEIRO'))->toBe('rio-de-janeiro');
    expect(CndMunicipalFonte::normalizarCidade('São Paulo'))->toBe('sao-paulo');
    expect(CndMunicipalFonte::normalizarCidade('SAO LUIS'))->toBe('sao-luis');
    expect(CndMunicipalFonte::normalizarCidade(''))->toBe('');
});

it('resolve slug por UF+cidade do mapa e aplica só quando coberto', function () {
    $f = new CndMunicipalFonte;
    expect($f->chave())->toBe('cnd_municipal');
    expect($f->fornece())->toBe(['cnd_municipal']);

    // coberto (mapa): Rio de Janeiro → pref/rj/rio-janeiro/cnd (slug ≠ nome!)
    $rj = ['uf' => 'RJ', 'municipio' => 'RIO DE JANEIRO', 'cnpj' => '19131243000197'];
    expect($f->aplicavelPara($rj))->toBeTrue();
    expect($f->slugPara($rj))->toBe('pref/rj/rio-janeiro/cnd');

    // não coberto: cidade fora do mapa
    $x = ['uf' => 'SP', 'municipio' => 'ITAQUAQUECETUBA', 'cnpj' => '19131243000197'];
    expect($f->aplicavelPara($x))->toBeFalse();
    expect($f->motivoIndisponivel($x))->toContain('ITAQUAQUECETUBA');

    // sem município
    expect($f->aplicavelPara(['uf' => 'SP', 'cnpj' => '1']))->toBeFalse();
});

it('município requer_im: sem IM no perfil → não aplicável (pula a chamada billable)', function () {
    $f = new CndMunicipalFonte;
    $rp = ['uf' => 'SP', 'municipio' => 'RIBEIRAO PRETO', 'cnpj' => '56786908000127'];

    // Sem IM → não consulta (evita 606 billable), com motivo acionável.
    expect($f->aplicavelPara($rp))->toBeFalse();
    expect($f->motivoIndisponivel($rp))->toContain('inscrição municipal');

    // Com IM → volta a ser aplicável.
    $rpComIm = $rp + ['inscricao_municipal' => '990141600'];
    expect($f->aplicavelPara($rpComIm))->toBeTrue();
});

it('params envia inscricao_municipal SÓ em município requer_im', function () {
    $f = new CndMunicipalFonte;
    $im = '990141600';

    // requer_im (Ribeirão Preto) com IM → manda.
    $rp = $f->params(['uf' => 'SP', 'municipio' => 'RIBEIRAO PRETO', 'cnpj' => '56786908000127', 'inscricao_municipal' => $im]);
    expect($rp['inscricao_municipal'])->toBe($im);

    // NÃO requer_im (Goiânia roda por CNPJ) mesmo com IM no alvo → NÃO manda (evita 607).
    $go = $f->params(['uf' => 'GO', 'municipio' => 'GOIANIA', 'cnpj' => '56786908000127', 'inscricao_municipal' => $im]);
    expect($go)->not->toHaveKey('inscricao_municipal');
});

it('normaliza sucesso da CND Municipal', function () {
    $out = (new CndMunicipalFonte)->normalizar([
        'data' => [['tipo' => 'Negativa', 'uf' => 'RJ', 'municipio' => 'Rio de Janeiro', 'validade_data' => '01/12/2026']],
    ], 'sucesso');
    expect($out['cnd_municipal']['status'])->toBe('Negativa');
    expect($out['consultas_realizadas'])->toContain('cnd_municipal');

    $ind = (new CndMunicipalFonte)->normalizar(['_motivo' => 'x'], 'nao_aplicavel');
    expect($ind['cnd_municipal']['status'])->toBe('INDISPONIVEL');
});

it('code 606 (prefeitura exige inscrição municipal) vira INDISPONIVEL, não erro', function () {
    // Prefeitura coberta pelo InfoSimples mas cujo endpoint pede inscricao_municipal (que não
    // temos) → code 606. Deve degradar pra INDISPONIVEL com motivo honesto, e NÃO devolver
    // blob vazio (que viraria _fontes_erro/erro vermelho). Repro: Ribeirão Preto/SP, lote 258.
    $out = (new CndMunicipalFonte)->normalizar([
        'code' => 606,
        'code_message' => "Parâmetros obrigatórios não foram enviados. O parâmetro 'inscricao_municipal' é obrigatório.",
    ], 'fatal');

    expect($out)->not->toBeEmpty();
    expect($out['cnd_municipal']['status'])->toBe('INDISPONIVEL');
    expect($out['cnd_municipal']['mensagem'])->toContain('inscrição municipal');
    expect($out['consultas_realizadas'])->toContain('cnd_municipal');
});

it('fatal que não é 606 continua sem bloco (blob vazio → _fontes_erro)', function () {
    // Outros fatais (601/607/…) seguem o comportamento base: nada persistido, marcado como
    // erro de integração pelo job. Só o 606 municipal é reinterpretado como cobertura.
    $out = (new CndMunicipalFonte)->normalizar(['code' => 607, 'code_message' => 'x'], 'fatal');
    expect($out)->toBe([]);
});

it('colhe a inscrição municipal da resposta da CND (para gravar no perfil)', function () {
    $f = new CndMunicipalFonte;

    // Dialeto direto
    $a = $f->normalizar(['data' => [[
        'tipo' => 'Negativa', 'uf' => 'GO', 'municipio' => 'Goiânia',
        'inscricao_municipal' => '123456-7',
    ]]], 'sucesso')['cnd_municipal'];
    expect($a['inscricao_municipal'])->toBe('123456-7');

    // Dialeto normalizado
    $b = $f->normalizar(['data' => [[
        'tipo' => 'Negativa', 'normalizado_inscricao_municipal' => '990141600',
    ]]], 'sucesso')['cnd_municipal'];
    expect($b['inscricao_municipal'])->toBe('990141600');

    // Ausente → null (não quebra)
    $c = $f->normalizar(['data' => [['tipo' => 'Negativa']]], 'sucesso')['cnd_municipal'];
    expect($c['inscricao_municipal'])->toBeNull();

    // Fallback genérico `inscricao` NÃO é colhido (poderia ser IE/protocolo e envenenar o perfil).
    $d = $f->normalizar(['data' => [['tipo' => 'Negativa', 'inscricao' => 'AMBIGUO-999']]], 'sucesso')['cnd_municipal'];
    expect($d['inscricao_municipal'])->toBeNull();
});

it('coalesce dialetos de campo por prefeitura (validado e2e 2026-07-11)', function () {
    $f = new CndMunicipalFonte;

    // Dialeto Chapadão do Sul/MS: data_emissao + validade + codigo_controle_certidao + endereco.uf
    $chapadao = $f->normalizar(['data' => [[
        'conseguiu_emitir_certidao_negativa' => true,
        'codigo_controle_certidao' => 'E91C58468E493404',
        'data_emissao' => '10/07/2026',
        'validade' => '09/08/2026',
        'endereco' => ['cidade' => 'CHAPADÃO DO SUL', 'uf' => 'MS'],
    ]]], 'sucesso')['cnd_municipal'];
    expect($chapadao['status'])->toBe('Negativa');
    expect($chapadao['certidao_codigo'])->toBe('E91C58468E493404');
    expect($chapadao['emissao_data'])->toBe('10/07/2026');
    expect($chapadao['data_validade'])->toBe('09/08/2026');
    expect($chapadao['uf'])->toBe('MS');
    expect($chapadao['municipio'])->toBe('CHAPADÃO DO SUL');

    // Dialeto Goiânia/GO: emissao_data + validade_data + numero_certidao (sem endereço)
    $goiania = $f->normalizar(['data' => [[
        'conseguiu_emitir_certidao_negativa' => false,
        'numero_certidao' => '1.675.240-9',
        'emissao_data' => '10/07/2026',
        'validade_data' => '07/10/2026',
    ]]], 'sucesso')['cnd_municipal'];
    expect($goiania['status'])->toBe('Positiva');
    expect($goiania['certidao_codigo'])->toBe('1.675.240-9');
    expect($goiania['emissao_data'])->toBe('10/07/2026');
    expect($goiania['data_validade'])->toBe('07/10/2026');
});

test('município com a origem fora do ar fica INDISPONIVEL sem cobrar, e reabre pelo config', function () {
    $f = new CndMunicipalFonte;
    $alvo = ['uf' => 'SP', 'municipio' => 'GUARULHOS'];

    // Guarulhos está mapeada, mas a origem estava pausada no snapshot de 2026-07-29. Sem este
    // gate a chamada sai, falha e o usuário vê erro — com ele, a fonte nem chega ao provider.
    config()->set('consultas.cnd_municipal.slugs_indisponiveis', ['pref/sp/guarulhos/cnd']);
    expect($f->aplicavelPara($alvo))->toBeFalse();

    // Município vizinho, no ar, segue consultável — o gate é por slug, não por UF.
    expect($f->aplicavelPara(['uf' => 'SP', 'municipio' => 'CAMPINAS']))->toBeTrue();

    // Reabrir = tirar do config (env, sem deploy).
    config()->set('consultas.cnd_municipal.slugs_indisponiveis', []);
    expect($f->aplicavelPara($alvo))->toBeTrue();
});

test('coberturaPorUf lista os municípios para a vitrine, sem alias e marcando quem está fora do ar', function () {
    config()->set('consultas.cnd_municipal.slugs_indisponiveis', ['pref/sp/guarulhos/cnd']);

    $cobertura = CndMunicipalFonte::coberturaPorUf();

    expect($cobertura)->toHaveKey('SP');

    $sp = collect($cobertura['SP']);
    $nomes = $sp->pluck('cidade')->all();

    // Dedup por SLUG: o mapa tem aliases (`sp:sao-bernardo` e `sp:sao-bernardo-do-campo` apontam
    // pro MESMO endpoint) — a vitrine não pode mostrar a cidade duas vezes.
    expect(count($nomes))->toBe(count(array_unique($nomes)))
        // Prefere o rótulo por extenso e acentuado, não o slug cru.
        ->and($nomes)->toContain('São Bernardo do Campo')
        ->and($nomes)->not->toContain('sao-bernardo');

    // TRÊS estados distintos: fora do ar (origem), exige IM (prefeitura) e disponível.
    expect($sp->firstWhere('cidade', 'Guarulhos')['estado'])->toBe('fora_do_ar')
        ->and($sp->firstWhere('cidade', 'Guarulhos')['disponivel'])->toBeFalse()
        // Ribeirão Preto está no mapa e a origem responde, mas exige inscrição municipal: mostrar
        // como "disponível" faria o usuário selecionar e receber INDISPONIVEL sem entender por quê.
        ->and($sp->firstWhere('cidade', 'Ribeirão Preto')['estado'])->toBe('requer_im')
        ->and($sp->firstWhere('cidade', 'Ribeirão Preto')['disponivel'])->toBeFalse()
        ->and($sp->firstWhere('cidade', 'Campinas')['estado'])->toBe('disponivel')
        ->and($sp->firstWhere('cidade', 'Campinas')['disponivel'])->toBeTrue();

    // Toda cidade listada como disponível tem de ser de fato consultável — a vitrine não pode
    // prometer cobertura que o aplicavelPara nega.
    $f = new CndMunicipalFonte;
    foreach ($cobertura as $uf => $cidades) {
        foreach ($cidades as $c) {
            if ($c['disponivel']) {
                expect($f->aplicavelPara(['uf' => $uf, 'municipio' => $c['cidade']]))
                    ->toBeTrue("{$c['cidade']}/{$uf} aparece na vitrine mas não é consultável");
            }
        }
    }
});

it('coalesce os dialetos de Belo Horizonte e Ribeirão Preto (contratos colados em 2026-08-20)', function () {
    $f = new CndMunicipalFonte;

    // BH/MG: `data_validade` (não `validade_data`), `data_emissao` em ISO, e DOIS candidatos a
    // número (`numero_certidao` + `codigo_controle_certidao`). Antes deste coalesce a validade
    // caía null — e `cnd_municipal` não tem regra em `certidoes.validade_default_dias`, então a
    // certidão era gravada sem `valida_ate` e ficava fora dos alertas de vencimento.
    $bh = $f->normalizar(['data' => [[
        'conseguiu_emitir_certidao_negativa' => true,
        'cnpj' => '12.345.678/9012-34',
        'codigo_controle_certidao' => '1111111111',
        'numero_certidao' => '1234567',
        'data_emissao' => '2026-08-20',
        'data_validade' => '18/11/2026',
        'normalizado_datahora_emissao' => '20/08/2026 11:11:11',
    ]]], 'sucesso')['cnd_municipal'];

    expect($bh['status'])->toBe('Negativa')
        ->and($bh['data_validade'])->toBe('18/11/2026')
        ->and($bh['certidao_codigo'])->toBe('1234567');

    // Ribeirão Preto/SP: `codigo_controle` SEM o sufixo `_certidao`, e a origem não publica
    // validade nenhuma — null aqui é legítimo, não regressão.
    $rp = $f->normalizar(['data' => [[
        'conseguiu_emitir_certidao_negativa' => true,
        'codigo_controle' => '11111111111111111111',
        'cpf_cnpj' => '12.345.678/9012-34',
        'data_emissao' => '20/08/2026',
        'inscricao_municipal' => '990141600',
        'situacao_cadastral' => 'ATIVA',
    ]]], 'sucesso')['cnd_municipal'];

    expect($rp['status'])->toBe('Negativa')
        ->and($rp['certidao_codigo'])->toBe('11111111111111111111')
        ->and($rp['emissao_data'])->toBe('20/08/2026')
        ->and($rp['data_validade'])->toBeNull()
        ->and($rp['inscricao_municipal'])->toBe('990141600');
});

it('São Paulo capital (CTM) cabe no contrato-padrão da CND Municipal', function () {
    $f = new CndMunicipalFonte;

    // O CTM não é slug `/cnd`, mas o `data[0]` é o shape canônico de certidão — é o que torna a
    // entrada de São Paulo capital um wiring de config, sem classe nova. Contrato do painel,
    // 2026-08-20: params `cnpj` OU `cpf`, SEM `inscricao_municipal`.
    $ctm = $f->normalizar(['data' => [[
        'certidao_codigo' => '1111111 - 1111',
        'conseguiu_emitir_certidao_negativa' => true,
        'emissao_data' => '20/08/2026',
        'validade_data' => '18/11/2026',
        'mensagem' => 'Exemplo de texto',
    ]]], 'sucesso')['cnd_municipal'];

    expect($ctm['status'])->toBe('Negativa')
        ->and($ctm['certidao_codigo'])->toBe('1111111 - 1111')
        ->and($ctm['emissao_data'])->toBe('20/08/2026')
        ->and($ctm['data_validade'])->toBe('18/11/2026');
});

it('PF só roda nos municípios cujo contrato traz `cpf` (whitelist por slug)', function () {
    $f = new CndMunicipalFonte;

    // Liberação de venda para PF é gate de produto (env), independente da cobertura por município.
    config()->set('advocacia.fontes_pf_liberadas', ['cnd_municipal']);
    expect($f->aceitaPessoa())->toContain('PF');

    config()->set('consultas.cnd_municipal.slugs_pf', ['pref/mg/belo-horizonte/cnd']);

    $bhPf = ['tipo_pessoa' => 'PF', 'uf' => 'MG', 'municipio' => 'BELO HORIZONTE', 'cpf' => '11144477735'];
    expect($f->aplicavelPara($bhPf))->toBeTrue()
        ->and($f->params($bhPf))->toHaveKey('cpf')
        ->and($f->params($bhPf)['cpf'])->toBe('11144477735');

    // Município atendido para CNPJ, mas sem contrato colado para CPF: cala em vez de arriscar o
    // 606/607 billable — e o motivo diz exatamente isso, sem culpar o cadastro do usuário.
    $campinasPf = ['tipo_pessoa' => 'PF', 'uf' => 'SP', 'municipio' => 'CAMPINAS', 'cpf' => '11144477735'];
    expect($f->aplicavelPara($campinasPf))->toBeFalse()
        ->and($f->motivoIndisponivel($campinasPf))->toContain('não foi verificada para CPF');

    // O mesmo município segue normal para CNPJ — a whitelist é só do ramo PF.
    expect($f->aplicavelPara(['uf' => 'SP', 'municipio' => 'CAMPINAS', 'cnpj' => '19131243000197']))->toBeTrue();

    // Gate de venda desligado → nem aparece para PF, mesmo com o município na whitelist.
    config()->set('advocacia.fontes_pf_liberadas', []);
    expect($f->aceitaPessoa())->toBe(['PJ']);
});

it('São Paulo capital entra pelo mapa e roda por CNPJ e por CPF', function () {
    $f = new CndMunicipalFonte;

    // A capital é o único município do mapa cujo slug não termina em `/cnd` — a certidão
    // mobiliária paulistana é a CTM. O contrato não pede inscrição municipal.
    $pj = ['uf' => 'SP', 'municipio' => 'SÃO PAULO', 'cnpj' => '02558157000162'];
    expect($f->slugPara($pj))->toBe('pref/sp/sao-paulo/ctm')
        ->and($f->aplicavelPara($pj))->toBeTrue()
        ->and($f->params($pj))->not->toHaveKey('inscricao_municipal');

    config()->set('advocacia.fontes_pf_liberadas', ['cnd_municipal']);
    $pf = ['tipo_pessoa' => 'PF', 'uf' => 'SP', 'municipio' => 'SAO PAULO', 'cpf' => '11144477735'];
    expect($f->aplicavelPara($pf))->toBeTrue()
        ->and($f->params($pf)['cpf'])->toBe('11144477735');

    // A capital aparece na vitrine de cobertura como qualquer outro município disponível.
    // Rótulo acentuado: a vitrine não pode anunciar "Sao Paulo".
    $sp = collect(CndMunicipalFonte::coberturaPorUf()['SP']);
    expect($sp->firstWhere('cidade', 'São Paulo')['estado'])->toBe('disponivel')
        ->and($sp->pluck('cidade'))->not->toContain('Sao Paulo');
});

it('recusa de emissão da CTM não vira "Positiva" (smoke pago 2026-08-22)', function () {
    $f = new CndMunicipalFonte;

    // Resposta REAL da CTM paulistana: `false` + recusa de emissão. Traduzir para Positiva
    // acusaria de irregular um contribuinte que pode estar limpo.
    $recusa = $f->normalizar(['data' => [[
        'conseguiu_emitir_certidao_negativa' => false,
        'mensagem' => 'Não é possível emitir uma nova certidão mobiliária pois existe uma solicitação de análise de débitos aberta.',
    ]]], 'sucesso')['cnd_municipal'];
    expect($recusa['status'])->toBe('INDETERMINADO')
        ->and($recusa['mensagem'])->toContain('solicitação de análise');

    // Quando a origem AFIRMA o débito, o veredito negativo continua valendo.
    $comDebito = $f->normalizar(['data' => [[
        'conseguiu_emitir_certidao_negativa' => false,
        'mensagem' => 'Constam débitos inscritos em dívida ativa para o contribuinte.',
    ]]], 'sucesso')['cnd_municipal'];
    expect($comDebito['status'])->toBe('Positiva');

    // Sem mensagem nenhuma, nada muda — não inventar indeterminação onde a origem só disse não.
    $mudo = $f->normalizar(['data' => [['conseguiu_emitir_certidao_negativa' => false]]], 'sucesso')['cnd_municipal'];
    expect($mudo['status'])->toBe('Positiva');

    // Emitiu: Negativa, sempre.
    $ok = $f->normalizar(['data' => [['conseguiu_emitir_certidao_negativa' => true, 'mensagem' => 'Certidão emitida.']]], 'sucesso')['cnd_municipal'];
    expect($ok['status'])->toBe('Negativa');
});

/** Alvo de São Bernardo com o requerente que o `SolicitanteConta` injeta no job. */
function alvoSaoBernardo(array $extra = []): array
{
    return array_merge([
        'uf' => 'SP', 'municipio' => 'SAO BERNARDO DO CAMPO', 'cnpj' => '58071614000144',
        'cpf_solicitante' => '11144477735', 'nome_solicitante' => 'Rodrigo Teste',
        'email_solicitante' => 'rodrigo@exemplo.com', 'telefone_solicitante' => '11999998888',
    ], $extra);
}

it('São Bernardo (lote #815): sem IM pede a inscrição na tela e não chama', function () {
    config()->set('consultas.cnd_municipal.slugs_indisponiveis', []);
    config()->set('consultas.cnd_municipal.requer_im', ['sp:sao-bernardo-do-campo']);
    config()->set('consultas.cnd_municipal.requer_requerente', ['pref/sp/sao-bernardo/cnd']);
    $f = new CndMunicipalFonte;

    expect($f->aplicavelPara(alvoSaoBernardo()))->toBeFalse();
    expect($f->entradaPendente(alvoSaoBernardo())['campo'])->toBe('inscricao_municipal');
    expect($f->motivoIndisponivel(alvoSaoBernardo()))->toContain('Informe a inscrição municipal');
});

it('São Bernardo com IM manda `inscricao` e os quatro dados do requerente', function () {
    config()->set('consultas.cnd_municipal.slugs_indisponiveis', []);
    config()->set('consultas.cnd_municipal.requer_im', ['sp:sao-bernardo-do-campo']);
    config()->set('consultas.cnd_municipal.requer_requerente', ['pref/sp/sao-bernardo/cnd']);
    config()->set('consultas.cnd_municipal.param_im', ['pref/sp/sao-bernardo/cnd' => 'inscricao']);
    $f = new CndMunicipalFonte;
    $alvo = alvoSaoBernardo(['inscricao_municipal' => '123456']);

    expect($f->aplicavelPara($alvo))->toBeTrue();
    expect($f->entradaPendente($alvo))->toBeNull();
    expect($f->slugPara($alvo))->toBe('pref/sp/sao-bernardo/cnd');

    $p = $f->params($alvo);
    expect($p['inscricao'])->toBe('123456');
    expect($p)->not->toHaveKey('inscricao_municipal');
    expect($p['requerente_cpf'])->toBe('11144477735');
    expect($p['requerente_nome'])->toBe('Rodrigo Teste');
    expect($p['requerente_email'])->toBe('rodrigo@exemplo.com');
    expect($p['requerente_telefone'])->toBe('11999998888');
});

it('São Bernardo sem telefone do requerente não chama e diz o que falta no perfil', function () {
    config()->set('consultas.cnd_municipal.slugs_indisponiveis', []);
    config()->set('consultas.cnd_municipal.requer_im', ['sp:sao-bernardo-do-campo']);
    config()->set('consultas.cnd_municipal.requer_requerente', ['pref/sp/sao-bernardo/cnd']);
    $f = new CndMunicipalFonte;
    $alvo = alvoSaoBernardo(['inscricao_municipal' => '123456', 'telefone_solicitante' => '']);

    expect($f->aplicavelPara($alvo))->toBeFalse();
    expect($f->entradaPendente($alvo))->toBeNull(); // falta do perfil da conta, não do alvo
    expect($f->motivoIndisponivel($alvo))->toContain('telefone');
});

it('município sem requerente não recebe params requerente_*', function () {
    config()->set('consultas.cnd_municipal.requer_im', ['sp:ribeirao-preto']);
    $p = (new CndMunicipalFonte)->params([
        'uf' => 'SP', 'municipio' => 'RIBEIRAO PRETO', 'cnpj' => '19131243000197', 'inscricao_municipal' => '99',
        'cpf_solicitante' => '11144477735',
    ]);

    expect($p['inscricao_municipal'])->toBe('99');
    expect(array_filter(array_keys($p), fn ($k) => str_starts_with($k, 'requerente_')))->toBe([]);
});
