<?php

use App\Models\AccountMember;
use App\Models\BemEncontrado;
use App\Models\Cliente;
use App\Models\ConsultaKit;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Consultas\FecharLoteService;
use App\Services\Patrimonio\PatrimonioService;
use App\Support\Bem;
use Database\Seeders\ConsultaKitSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Busca de Bens — F1 (docs/produtos/busca-de-bens/README.md).
 *
 * O que estes testes protegem, em ordem de gravidade:
 * 1. nenhuma fonte promove vínculo a "proprietário" (a tela venderia propriedade inexistente);
 * 2. ausência é ausência NA BASE, nunca "não tem bens";
 * 3. reconsultar o mesmo alvo não duplica patrimônio;
 * 4. confiança nunca é rebaixada por uma consulta posterior mais fraca.
 */
function alvoComResultado(array $resultadoDados, string $documento = '19131243000197'): array
{
    // `is_admin` porque a tela está em janela fechada (App\Support\BuscaBens): quem não é admin
    // recebe a vitrine "em breve", e todo assert de dossiê deste arquivo é sobre a tela REAL.
    // A trava do gate tem testes próprios no fim do arquivo.
    $user = User::factory()->create(['is_admin' => true]);
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => $documento,
        'razao_social' => 'ALVO PATRIMONIAL',
        'uf' => 'SP',
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => null,
        'fontes_selecionadas' => array_keys($resultadoDados),
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 1,
        'tab_id' => 't',
    ]);
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => 'sucesso',
        'consultado_em' => now(),
        'resultado_dados' => $resultadoDados,
    ]);

    return [$user, $participante, $resultado];
}

// ─────────────────────────────────────────────── extração por fonte

it('Pesquisa Prévia da ONR vira imóvel COM MATRÍCULA — nunca urbano — com vínculo indeterminado e confiança de indício', function () {
    $bens = app(PatrimonioService::class)->extrair([
        'pesquisa_previa_bens' => [
            'status' => 'Positiva',
            'status_consulta' => 'SUCESSO',
            'protocolo' => 'PB260800060888',
            'pesquisa_slug' => 'pesquisa-123',
            'uf' => 'SP',
            'imoveis' => [
                [
                    'matricula' => '173267',
                    'cartorio' => '4º RI de São Paulo',
                    'cns' => '113498',
                    'uf' => 'SP',
                    'acervo_incompleto' => false,
                ],
                // A mesma matrícula pode existir em outra serventia: CNS faz parte da identidade.
                [
                    'matricula' => '173267',
                    'cartorio' => '1º RI de Santos',
                    'cns' => '999999',
                    'uf' => 'SP',
                    'acervo_incompleto' => true,
                ],
            ],
        ],
    ]);

    expect($bens)->toHaveCount(2)
        ->and(collect($bens)->pluck('identificador')->all())->toBe(['113498/173267', '999999/173267']);

    foreach ($bens as $bem) {
        // 🔴 O registro de imóveis NÃO separa zona: matricula a fazenda e o apartamento na mesma
        // serventia, e o contrato do PNB não devolve campo de zona nenhum. Carimbar "urbano" aqui
        // era a tela concluindo o que a fonte calou (722 linhas em produção, corrigidas em
        // 2026-08-29 por `bens:reclassificar-imoveis`).
        expect($bem['tipo'])->toBe(Bem::TIPO_IMOVEL_MATRICULADO)
            ->and($bem['tipo'])->not->toBe(Bem::TIPO_IMOVEL_URBANO)
            // O Indicador Pessoal não diz a que título o documento aparece na matrícula.
            ->and($bem['vinculo'])->toBe(Bem::VINCULO_INDETERMINADO)
            ->and($bem['confianca'])->toBe(Bem::CONFIANCA_INDICIO)
            ->and($bem['confianca'])->not->toBe(Bem::CONFIANCA_CONFIRMADO)
            ->and($bem['detalhes']['protocolo'])->toBe('PB260800060888');
    }
});

it('imovel urbano localizado encadeia visualizacao e inteiro teor como prova registral', function () {
    $this->seed(ConsultaKitSeeder::class);
    [$user, $participante, $resultado] = alvoComResultado([
        'pesquisa_previa_bens' => [
            'status' => 'Positiva',
            'status_consulta' => 'SUCESSO',
            'protocolo' => 'PB260800060888',
            'uf' => 'SP',
            'imoveis' => [[
                'matricula' => '173267',
                'cartorio' => '4º RI de São Paulo',
                'cns' => '113498',
                'uf' => 'SP',
            ]],
        ],
    ]);

    app(PatrimonioService::class)->persistir($resultado);

    $cobertura = app(PatrimonioService::class)
        ->coberturaDoAlvo($user->id, 'participante', $participante->documento);

    expect($cobertura)->not->toBeNull()
        ->and($cobertura['consultadas'])->toBe(['pesquisa_previa_bens'])
        ->and($cobertura['completa'])->toBeTrue();

    $this->actingAs($user)->get("/app/bens/participante/{$participante->id}")
        ->assertOk()
        ->assertSee('Matrícula 173267', false)
        // Rótulo REAL das ofertas (`OfertasPatrimonio::catalogo`). O texto antigo ("Visualizar a
        // matrícula" / "Pedir certidão de inteiro teor") nunca chegou a existir na tela — o teste
        // vinha vermelho desde antes da reforma de 2026-08-25.
        ->assertSee('Visualização da matrícula', false)
        ->assertSee('Certidão de inteiro teor', false)
        ->assertSee('fonte=registradores_matricula', false)
        ->assertSee('fonte=registradores_certidao', false);
});

it('o acervo mostra todos os possiveis imoveis, empresas e documentos registrais em maos', function () {
    $this->seed(ConsultaKitSeeder::class);

    $imoveis = collect(range(1, 18))->map(fn (int $n) => [
        'matricula' => (string) (62071 + $n),
        'cartorio' => 'DOURADOS - REGISTRO DE IMÓVEIS DA 1° CIRCUNSCRIÇÃO',
        'cns' => '062661',
        'uf' => 'MS',
    ])->all();

    [$user, $participante, $resultado] = alvoComResultado([
        'pesquisa_previa_bens' => [
            'status' => 'Positiva',
            'status_consulta' => 'SUCESSO',
            'total_registros' => 18,
            'imoveis' => $imoveis,
            'comprovante_arquivo' => 'comprovantes/1/pesquisa-previa.pdf',
        ],
        'participacao_societaria' => [
            'status' => 'Positiva',
            'participacoes' => [[
                'cnpj' => '45675379000178',
                'razao_social' => 'DEVECCHI & CAMPOS LTDA',
                'qualificacao_descricao' => 'Sócio-Administrador',
            ]],
            'encerradas' => [],
        ],
    ]);
    $participante->update(['razao_social' => 'LUCIA']);
    app(PatrimonioService::class)->persistir($resultado);

    $loteDocumento = ConsultaLote::create([
        'user_id' => $user->id,
        'fontes_selecionadas' => ['registradores_matricula', 'registradores_certidao'],
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 44,
        'tab_id' => 'matricula-em-maos',
    ]);
    $resultadoDocumento = ConsultaResultado::create([
        'consulta_lote_id' => $loteDocumento->id,
        'participante_id' => $participante->id,
        'status' => 'sucesso',
        'consultado_em' => now(),
        'resultado_dados' => [
            '_alvo_contexto' => [
                'imovel_uf' => 'MS',
                'imovel_municipio' => 'DOURADOS',
                'imovel_cartorio' => '1',
                'imovel_matricula' => '62089',
            ],
            'registradores_matricula' => [
                'status_consulta' => 'SUCESSO',
                'identificadores' => ['matricula' => '62089', 'numero_pedido' => 'VM030359656'],
                'comprovante_arquivo' => "comprovantes/{$user->id}/matricula-62089.pdf",
            ],
            'registradores_certidao' => [
                'status_consulta' => 'SUCESSO',
                'identificadores' => ['matricula' => '62089', 'numero_pedido' => 'P26080439871D'],
                'comprovante_arquivo' => "comprovantes/{$user->id}/inteiro-teor-62089.pdf",
            ],
        ],
    ]);

    $documentos = app(PatrimonioService::class)->documentosRegistrais($user->id);
    $alvoChave = 'participante:'.$participante->documento;
    expect($documentos[$alvoChave]['matriculas']['62089'][0]['titulo'])->toBe('Visualização da matrícula')
        ->and($documentos[$alvoChave]['matriculas']['62089'][1]['titulo'])->toBe('Certidão de inteiro teor')
        ->and($documentos[$alvoChave]['matriculas']['62089'][1]['fe_publica'])->toBeTrue()
        ->and($documentos[$alvoChave]['relatorios'][0]['titulo'])->toBe('Relatório da Pesquisa Nacional de Bens');

    // O acervo é TABELA (uma linha por bem); o rótulo "Documentos em mãos" é do dossiê, onde o
    // documento tem bloco próprio. Aqui ele é coluna — o que precisa aparecer é o documento em si.
    $indice = $this->actingAs($user)->get('/app/bens')->assertOk()
        ->assertSee('18 possíveis imóveis', false)
        ->assertSee('DEVECCHI &amp; CAMPOS LTDA', false)
        ->assertSee('Visualização da matrícula', false)
        ->assertSee('Certidão de inteiro teor', false)
        ->assertSee('Documento oficial com fé pública', false)
        ->assertSee('Relatório da busca', false)
        ->assertSee(route('app.consulta.comprovante', [
            'resultado' => $resultadoDocumento->id,
            'fonte' => 'registradores_matricula',
        ]).'?preview=1', false);

    // Fechado, o alvo mostra 5 linhas e oferece o resto na faixa. O que passou da prévia continua
    // no HTML (só escondido por style): esconder de verdade quebraria o filtro, o Ctrl+F e este
    // próprio loop, que é a garantia de que nenhum achado pago some da tela.
    $indice->assertSee('Ver os outros', false)
        ->assertSee('Mostrar só os 5 primeiros', false);

    foreach ($imoveis as $imovel) {
        $indice->assertSee('Matrícula '.$imovel['matricula'], false);
    }

    // 🔴 No DOSSIÊ a contagem não repete o nome do tipo: o `h2` do grupo já diz "Imóvel com
    // matrícula", e "Imóvel com matrícula · 18 possíveis imóveis" imprimia a mesma palavra duas
    // vezes na mesma linha. O índice (`/app/bens`) continua com a forma longa — lá a contagem
    // aparece sem cabeçalho de tipo ao lado.
    $this->actingAs($user)->get("/app/bens/participante/{$participante->id}")
        ->assertOk()
        ->assertSee('18 possíveis', false)
        ->assertSee('Documentos em mãos', false)
        ->assertSee('Visualização da matrícula', false)
        ->assertSee('Certidão de inteiro teor', false);
});

it('o dossie imprime a FICHA da empresa, nao so a razao social — o jsonb da fonte nao pode morrer no banco', function () {
    $this->seed(ConsultaKitSeeder::class);

    // Payload REAL da `participacao_societaria` (dump da RFB + ficha grátis da minhareceita).
    [$user, $participante, $resultado] = alvoComResultado([
        'participacao_societaria' => [
            'status' => 'Positiva',
            'competencia' => '2026-07',
            'participacoes' => [[
                'cnpj' => '63112970000107',
                'cnpj_basico' => '63112970',
                'razao_social' => 'F. D. D. SERVICOS LTDA',
                'nome_fantasia' => 'AIVRA',
                'qualificacao' => '49',
                'qualificacao_descricao' => 'Sócio-Administrador',
                'data_entrada' => '2025-10-09',
                'faixa_etaria' => '21 a 30 anos',
                'situacao_cadastral' => 'ATIVA',
                'natureza_juridica' => 'Sociedade Empresária Limitada',
                'porte' => 'MICRO EMPRESA',
                'capital_social' => 1000,
                'data_inicio_atividade' => '2025-10-09',
                'matriz_filial' => 'matriz',
                'cnae_principal' => '6203-1/00 - Desenvolvimento e licenciamento de programas de computador',
                'endereco' => 'AVENIDA MARCELINO PIRES, 6385, SALA 7 · VILA SAO FRANCISCO, DOURADOS/MS, CEP 79833-001',
                'uf' => 'MS',
                'municipio' => 'DOURADOS',
                'total_socios' => 2,
                'simples_nacional' => false,
                'mei' => false,
                'socios' => [
                    ['nome' => 'FELIPE DEVECCHI DAIGE', 'qualificacao' => 'Sócio-Administrador', 'cpf_cnpj' => '***036521**', 'tipo' => 'PF'],
                    ['nome' => 'MARIA CAMPOS', 'qualificacao' => 'Sócia', 'cpf_cnpj' => '***112233**', 'tipo' => 'PF'],
                ],
            ]],
            'encerradas' => [],
        ],
    ]);

    app(PatrimonioService::class)->persistir($resultado);

    // O alvo do dossiê é um dos dois sócios — é assim que a fonte devolve, e é o caso em que a
    // pergunta "quem MAIS está no quadro" precisa de resposta visual.
    $participante->update(['razao_social' => 'FELIPE DEVECCHI DAIGE']);

    $bem = BemEncontrado::where('participante_id', $participante->id)->firstOrFail();

    // 🔴 O que a fonte trouxe tem de CHEGAR ao `detalhes`. O quadro societário da empresa e os
    // dois booleanos do Simples vinham na MESMA resposta e eram descartados na projeção.
    expect($bem->detalhes['socios'][0]['nome'])->toBe('FELIPE DEVECCHI DAIGE')
        ->and($bem->detalhes['simples_nacional'])->toBeFalse()
        ->and($bem->detalhes['matriz_filial'])->toBe('matriz');

    $this->actingAs($user)->get("/app/bens/participante/{$participante->id}")
        ->assertOk()
        // A linha (razão social + cargo + CNPJ) era TUDO que a tela mostrava até 2026-08-25.
        ->assertSee('F. D. D. SERVICOS LTDA', false)
        // A ficha da empresa — o que decide se vale penhorar a cota.
        ->assertSee('Situação cadastral', false)
        ->assertSee('ATIVA', false)
        ->assertSee('Capital social', false)
        ->assertSee('R$'."\u{A0}".'1.000,00', false)
        ->assertSee('MICRO EMPRESA', false)
        ->assertSee('Sociedade Empresária Limitada', false)
        ->assertSee('AIVRA', false)
        ->assertSee('AVENIDA MARCELINO PIRES', false)
        // Datas ISO da RFB saem em pt-BR, nunca cruas.
        ->assertSee('Entrada na sociedade', false)
        ->assertSee('09/10/2025', false)
        ->assertSee('Competência da base', false)
        ->assertSee('07/2026', false)
        // 🔴 Quem MAIS está no quadro: sócio oculto, cônjuge, laranja repetido.
        ->assertSee('Quadro societário', false)
        ->assertSee('MARIA CAMPOS - Sócia', false)
        // 🔴 O sócio que É o alvo sai marcado: sem isso, ler "quem MAIS está no quadro" obriga a
        // conferir nome a nome contra o título da página.
        ->assertSee('FELIPE DEVECCHI DAIGE - Sócio-Administrador', false)
        // A borda do chip é a marca do alvo dentro do quadro, e o chip do outro sócio é neutro.
        // 🔴 Afirma o TOKEN, não o hex: até 2026-09-04 este teste travava em `#bfdbfe`, que o
        // trabalho de dark mode trocou por variável de tema em `_detalhes.blade.php`. Teste preso
        // ao valor da cor quebra a cada mudança de paleta sem que nada do produto tenha mudado —
        // e o par (alvo x não-alvo) prova mais do que a cor sozinha provava.
        ->assertSee('var(--ui-tint-action-border)', false)
        ->assertSee('var(--ui-border-soft)', false)
        // Situação cadastral vira SELO colorido: cota de empresa baixada não sustenta penhora, e
        // a diferença saía em cinza do mesmo tamanho do nome fantasia.
        ->assertSee('background-color: #047857', false)
        // `false` é resposta, não ausência: "não é do Simples" é dado do dossiê.
        ->assertSee('Simples Nacional', false)
        ->assertSee('Não', false)
        // Código cru da RFB não vira coluna de dossiê jurídico — a descrição já diz o cargo.
        ->assertDontSee('>49<', false);
});

it('SPU vira imovel da Uniao com vinculo OCUPANTE — nunca proprietario', function () {
    $bens = app(PatrimonioService::class)->extrair([
        'spu_dados_imoveis' => [
            'status_consulta' => 'SUCESSO',
            'identificadores' => ['rip' => '7107 0100500-92'],
            'dados' => [
                'tipo_ocupacao' => 'OCUPACAO',
                'area_terreno_uniao' => '64.802,58',
                'endereco' => 'AV BEIRA MAR, S/N',
            ],
            'imoveis' => [
                ['numero_rip' => '7107 0100500-92', 'endereco' => 'AV BEIRA MAR, S/N'],
                ['numero_rip' => '7107 0100501-38', 'endereco' => 'RUA DO PORTO, 100'],
            ],
        ],
    ]);

    expect($bens)->toHaveCount(2);

    // 🔴 O invariante do produto: a SPU cadastra quem OCUPA área da União. O dono é a União.
    // Se este expect cair, a tela passou a afirmar propriedade que a fonte não afirmou.
    foreach ($bens as $bem) {
        expect($bem['tipo'])->toBe(Bem::TIPO_IMOVEL_UNIAO)
            ->and($bem['vinculo'])->toBe(Bem::VINCULO_OCUPANTE)
            ->and($bem['vinculo'])->not->toBe(Bem::VINCULO_PROPRIETARIO)
            ->and($bem['confianca'])->toBe(Bem::CONFIANCA_REGISTRO_OFICIAL);
    }

    // A área de `dados` descreve o imóvel PRINCIPAL. Espalhá-la pela relação atribuiria a metragem
    // de um terreno a todos os outros.
    $porRip = collect($bens)->keyBy('identificador');
    expect((float) $porRip['7107 0100500-92']['medida_valor'])->toBe(64802.58)
        ->and($porRip['7107 0100500-92']['medida_tipo'])->toBe(Bem::MEDIDA_AREA_M2)
        ->and($porRip['7107 0100501-38']['medida_valor'])->toBeNull();
});

it('SIGEF vira imovel rural com vinculo DETENTOR, e nada consta nao gera bem', function () {
    $serviço = app(PatrimonioService::class);

    $comParcela = $serviço->extrair([
        'sigef_parcelas' => [
            'status' => 'Positiva',
            'nada_consta' => false,
            'parcelas' => [[
                'codigo_parcela' => 'abc-123',
                'nome_area' => 'FAZENDA BOA VISTA',
                'municipio' => 'Sorriso',
                'uf' => 'MT',
                'area' => 1250.5,
            ]],
        ],
    ]);

    expect($comParcela)->toHaveCount(1)
        ->and($comParcela[0]['tipo'])->toBe(Bem::TIPO_IMOVEL_RURAL)
        // Certificação do INCRA georreferencia e identifica o detentor — não titula.
        ->and($comParcela[0]['vinculo'])->toBe(Bem::VINCULO_DETENTOR)
        ->and($comParcela[0]['uf'])->toBe('MT')
        ->and($comParcela[0]['medida_tipo'])->toBe(Bem::MEDIDA_AREA_HA)
        ->and((float) $comParcela[0]['medida_valor'])->toBe(1250.5);

    // 612 do SIGEF = nada consta. Zero bens, e nenhuma linha "sem bens" inventada.
    expect($serviço->extrair([
        'sigef_parcelas' => ['status' => 'Negativa', 'nada_consta' => true, 'parcelas' => []],
    ]))->toBe([]);
});

// 🔴 O teste acima usa `nome_area` e `area` — campos que o SIGEF **não manda**. Foi exatamente
// assim que o defeito sobreviveu: dado fictício passou, dado real gravaria descrição vazia. Os
// nomes abaixo são os confirmados na doc pública em 2026-08-15.
it('SIGEF: os campos REAIS da origem preenchem descricao e area', function () {
    $bens = app(PatrimonioService::class)->extrair([
        'sigef_parcelas' => [
            'status' => 'Positiva',
            'nada_consta' => false,
            'parcelas' => [[
                'codigo_parcela' => '11111111-2222-3333-4444-555555555555',
                'nome' => 'FAZENDA SANTA HELENA',
                'area_ha' => 3480.75,
                'matricula' => '12345',
                'cns' => '12.345-6',
                'detentor' => 'FULANO DE TAL',
            ]],
        ],
    ]);

    expect($bens)->toHaveCount(1)
        // Antes: null, porque `nome` não estava na lista de candidatos a descrição.
        ->and($bens[0]['descricao'])->toBe('FAZENDA SANTA HELENA')
        ->and($bens[0]['identificador'])->toBe('11111111-2222-3333-4444-555555555555')
        ->and((float) $bens[0]['medida_valor'])->toBe(3480.75)
        // matrícula e CNS sobrevivem em `detalhes` — são a ponte para o cartório.
        ->and($bens[0]['detalhes'])->toHaveKeys(['matricula', 'cns']);
});

it('INPI vira marca por titular e BCB vira credito sem valor', function () {
    $bens = app(PatrimonioService::class)->extrair([
        'inpi_marcas_titular' => [
            'status' => 'Positiva',
            'nada_consta' => false,
            'registros' => [['numero' => '900123456', 'marca' => 'OFICIALDATA', 'classe' => '42']],
        ],
        'bcb_valores_receber' => [
            'status' => 'Positiva',
            'possui_valores_receber' => true,
        ],
    ]);

    $porTipo = collect($bens)->keyBy('tipo');

    expect($porTipo[Bem::TIPO_MARCA]['identificador'])->toBe('900123456')
        ->and($porTipo[Bem::TIPO_MARCA]['vinculo'])->toBe(Bem::VINCULO_TITULAR);

    // O SVR confirma a EXISTÊNCIA e nada mais: sem valor, sem instituição. Prometer cifra aqui
    // seria inventar número em tela paga.
    expect($porTipo[Bem::TIPO_CREDITO]['identificador'])->toBe('')
        ->and($porTipo[Bem::TIPO_CREDITO]['medida_valor'])->toBeNull()
        ->and($porTipo[Bem::TIPO_CREDITO]['medida_tipo'])->toBeNull();

    // Sem valores a receber não existe bem — "não possui" não é patrimônio.
    expect(app(PatrimonioService::class)->extrair([
        'bcb_valores_receber' => ['status' => 'Negativa', 'possui_valores_receber' => false],
    ]))->toBe([]);
});

it('fonte que falhou ou ficou indisponivel nao gera bem', function () {
    $serviço = app(PatrimonioService::class);

    expect($serviço->extrair([
        'spu_dados_imoveis' => [
            'status_consulta' => 'INDETERMINADO',
            'mensagem' => 'origem fora do ar',
            'identificadores' => ['rip' => '7107 0100500-92'],
        ],
    ]))->toBe([]);

    expect($serviço->extrair([
        'sigef_parcelas' => ['status' => 'INDISPONIVEL', 'parcelas' => [['codigo_parcela' => 'x']]],
    ]))->toBe([]);

    // Certidão da SPU sem código de controle é falha de emissão, não patrimônio.
    expect($serviço->extrair([
        'spu_certidao_imoveis' => ['status' => 'INDETERMINADO', 'rip' => '7107 0100500-92'],
    ]))->toBe([]);
});

it('ficha e certidao da SPU descrevendo o mesmo RIP viram UM bem, com o dado mais completo', function () {
    $bens = app(PatrimonioService::class)->extrair([
        'spu_dados_imoveis' => [
            'status_consulta' => 'SUCESSO',
            'identificadores' => ['rip' => '7107 0100500-92'],
            'dados' => ['area_terreno_uniao' => 400.0],
            'imoveis' => [],
        ],
        'spu_certidao_imoveis' => [
            'status' => 'Negativa',
            'rip' => '7107 0100500-92',
            'uf' => 'SP',
            'municipio' => 'Santos',
            'endereco' => 'AV BEIRA MAR, S/N, Santos/SP',
        ],
    ]);

    // Duas linhas para o mesmo imóvel inflariam o patrimônio do alvo — num produto de execução,
    // esse é o defeito caro.
    expect($bens)->toHaveCount(1)
        ->and($bens[0]['identificador'])->toBe('7107 0100500-92')
        ->and($bens[0]['uf'])->toBe('SP')          // veio da certidão
        ->and((float) $bens[0]['medida_valor'])->toBe(400.0); // veio da ficha
});

// ─────────────────────────────────────────────── persistência

it('reconsultar o mesmo alvo atualiza o bem em vez de duplicar', function () {
    $dados = [
        'spu_dados_imoveis' => [
            'status_consulta' => 'SUCESSO',
            'identificadores' => ['rip' => '7107 0100500-92'],
            'dados' => ['endereco' => 'AV BEIRA MAR'],
            'imoveis' => [],
        ],
    ];

    [$user, $participante, $resultado] = alvoComResultado($dados);
    $serviço = app(PatrimonioService::class);

    expect($serviço->persistir($resultado))->toBe(1);

    // Segunda busca do MESMO alvo, lote novo — é o caminho real de "buscar de novo".
    $lote2 = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'fontes_selecionadas' => ['spu_dados_imoveis'],
        'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1,
        'creditos_cobrados' => 1, 'tab_id' => 't2',
    ]);
    $resultado2 = ConsultaResultado::create([
        'consulta_lote_id' => $lote2->id,
        'participante_id' => $participante->id,
        'status' => 'sucesso',
        'consultado_em' => now(),
        'resultado_dados' => $dados,
    ]);
    $serviço->persistir($resultado2);

    expect(BemEncontrado::doUsuario($user->id)->count())->toBe(1)
        ->and(BemEncontrado::first()->consulta_lote_id)->toBe($lote2->id);
});

it('consulta posterior mais fraca nao rebaixa a confianca ja conquistada', function () {
    [$user, $participante, $resultado] = alvoComResultado([
        'spu_dados_imoveis' => [
            'status_consulta' => 'SUCESSO',
            'identificadores' => ['rip' => 'RIP-1'],
            'dados' => [],
            'imoveis' => [],
        ],
    ]);
    app(PatrimonioService::class)->persistir($resultado);

    // Simula o que a F3 fará: a matrícula CONFIRMA o bem.
    BemEncontrado::query()->update([
        'confianca' => Bem::CONFIANCA_CONFIRMADO,
        'vinculo' => Bem::VINCULO_PROPRIETARIO,
    ]);

    // Rodar a SPU de novo depois disso não pode desfazer a confirmação — senão a ORDEM das
    // consultas mudaria o veredito exibido.
    app(PatrimonioService::class)->persistir($resultado->fresh());

    $bem = BemEncontrado::first();
    expect($bem->confianca)->toBe(Bem::CONFIANCA_CONFIRMADO)
        ->and($bem->vinculo)->toBe(Bem::VINCULO_PROPRIETARIO);
});

it('fechar o lote projeta os bens automaticamente', function () {
    [$user, $participante, $resultado] = alvoComResultado([
        'spu_dados_imoveis' => [
            'status_consulta' => 'SUCESSO',
            'identificadores' => ['rip' => 'RIP-9'],
            'dados' => [],
            'imoveis' => [],
        ],
    ]);

    app(FecharLoteService::class)->persistirScores($resultado->consulta_lote_id);

    expect(BemEncontrado::doUsuario($user->id)->count())->toBe(1)
        ->and(BemEncontrado::first()->participante_id)->toBe($participante->id);
});

it('bens de clientes e participantes com o mesmo documento nao se misturam', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id, 'nome' => 'CLIENTE', 'documento' => '19131243000197',
    ]);
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '19131243000197', 'razao_social' => 'MESMO DOC',
    ]);

    $dados = ['bcb_valores_receber' => ['status' => 'Positiva', 'possui_valores_receber' => true]];
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'fontes_selecionadas' => ['bcb_valores_receber'],
        'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 2,
        'creditos_cobrados' => 2, 'tab_id' => 't',
    ]);
    $serviço = app(PatrimonioService::class);

    foreach ([['participante_id' => $participante->id], ['cliente_id' => $cliente->id]] as $escopo) {
        $serviço->persistir(ConsultaResultado::create($escopo + [
            'consulta_lote_id' => $lote->id,
            'status' => 'sucesso',
            'consultado_em' => now(),
            'resultado_dados' => $dados,
        ]));
    }

    // O mesmo CNPJ pode ser cliente E participante do usuário — `alvo_tipo` está na unique
    // justamente para as duas carteiras não colapsarem numa linha só.
    expect(BemEncontrado::doUsuario($user->id)->count())->toBe(2);
});

// ─────────────────────────────────────────────── cobertura e tela

it('cobertura acusa fonte ausente e paginacao parcial', function () {
    $cobertura = app(PatrimonioService::class)->cobertura([
        'spu_dados_imoveis' => ['status_consulta' => 'SUCESSO', 'imoveis' => []],
        'inpi_marcas_titular' => [
            'status' => 'Positiva', 'registros' => [], 'tem_mais_paginas' => true,
        ],
    ]);

    expect($cobertura['consultadas'])->toContain('spu_dados_imoveis', 'inpi_marcas_titular')
        // Fonte que não rodou não pode ser lida como "nada consta" — é o falso nada consta.
        ->and($cobertura['nao_consultadas'])->toHaveKeys(['sigef_parcelas', 'bcb_valores_receber'])
        // Página 1 só: a lista PARECE completa sem este aviso.
        ->and($cobertura['paginacao_parcial'])->toBe(['inpi_marcas_titular'])
        ->and($cobertura['completa'])->toBeFalse();
});

// 🔴 Regressão de 2026-08-15: `cobertura()` estava escrita, testada e NUNCA CHAMADA. O dossiê só
// exibia a cobertura estática do controller, e engolia os dois avisos que dependem do resultado.
// Medido na Petrobras: 20 marcas exibidas de 1.022. Estes testes existem para isso não voltar.

it('coberturaDoAlvo devolve null quando o alvo nunca foi buscado', function () {
    [$user, $participante] = alvoComResultado([]);

    // Alvo de OUTRO documento: existe na carteira, mas nunca passou por fonte do kit.
    $outro = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '11222333000181',
        'razao_social' => 'SEM BUSCA',
    ]);

    expect(app(PatrimonioService::class)->coberturaDoAlvo($user->id, 'participante', '11222333000181'))
        ->toBeNull()
        ->and($outro->documento)->not->toBeEmpty();
});

it('coberturaDoAlvo acha o resultado do alvo e acusa a relacao truncada', function () {
    [$user, $participante] = alvoComResultado([
        'inpi_marcas_titular' => [
            'status' => 'Positiva',
            'registros' => [],
            'total_registros' => 1022,
            'tem_mais_paginas' => true,
        ],
    ]);

    $real = app(PatrimonioService::class)
        ->coberturaDoAlvo($user->id, 'participante', $participante->documento);

    expect($real)->not->toBeNull()
        ->and($real['paginacao_parcial'])->toBe(['inpi_marcas_titular'])
        ->and($real['completa'])->toBeFalse();
});

it('o dossie AVISA que a relacao veio truncada — 20 de 1022 nao pode parecer o total', function () {
    $this->seed(ConsultaKitSeeder::class);
    [$user, $participante] = alvoComResultado([
        'inpi_marcas_titular' => [
            'status' => 'Positiva',
            'registros' => [],
            'total_registros' => 1022,
            'tem_mais_paginas' => true,
        ],
    ]);

    $this->actingAs($user)->get("/app/bens/participante/{$participante->id}")
        ->assertOk()
        ->assertSee('Esta busca não trouxe tudo', false)
        // ⚠️ "Relação parcial", não "truncada na primeira página": o segundo texto oferece a
        // expansão paga, e o INPI **não** é `FontePaginada` — só o TJSP é. Prometer a compra da
        // página 2 aqui venderia botão inexistente (corrigido em 2026-08-15).
        ->assertSee('Relação parcial', false)
        // O slug cru na tela é vazamento de implementação: o usuário lê o nome da fonte.
        ->assertSee('INPI: Marcas por titular', false);

    // 🔴 O slug cru é vazamento de implementação NO TEXTO — mas é obrigatório como `value` do
    // checkbox do painel "Ampliar a busca", que é o que o checkout de `/app/consultas` lê. A
    // asserção olha o texto VISÍVEL (tags removidas), não o HTML: `assertDontSee` sobre o corpo
    // inteiro passou a reprovar o atributo junto com a frase, que são coisas opostas.
    $visivel = strip_tags((string) $this->actingAs($user)
        ->get("/app/bens/participante/{$participante->id}")->getContent());

    expect($visivel)->not->toContain('inpi_marcas_titular');
});

it('o dossie separa "a base nao tem" de "a base nao respondeu"', function () {
    $this->seed(ConsultaKitSeeder::class);
    [$user, $participante] = alvoComResultado([
        'inpi_marcas_titular' => ['status' => 'Negativa', 'registros' => [], 'nada_consta' => true],
    ]);

    // Três das quatro fontes do kit nunca rodaram para este documento. Sem o aviso, "nenhum bem
    // localizado" seria lido como "não tem bens" — a frase que o produto não pode dizer.
    //
    // 🔴 SEM BEM na tela, a base nunca consultada fica no alarme, junto da fonte que falhou: é aqui
    // que a leitura errada nasce. Com bens, ela sai do amarelo e vira linha do painel "Ampliar a
    // busca" (teste abaixo) — escopo não é defeito, e amarelo gasto à toa é amarelo que ninguém lê.
    //
    // ⚠️ A lista é "nunca consultada para este DOCUMENTO", não "fora do último lote" (2026-08-25):
    // fonte paga num lote anterior não pode reaparecer aqui como se nunca tivesse rodado.
    $this->actingAs($user)->get("/app/bens/participante/{$participante->id}")
        ->assertOk()
        ->assertSee('Esta busca não trouxe tudo', false)
        ->assertSee('Bases nunca consultadas para este documento', false)
        ->assertSee('SPU: Imóveis da União do titular', false)
        ->assertSee('ausência de', false)
        ->assertSee('Nenhum bem localizado nas bases consultadas', false);
});

it('base nunca consultada desce para o painel de ampliar quando o dossie TEM bens', function () {
    $this->seed(ConsultaKitSeeder::class);
    [$user, $participante, $resultado] = alvoComResultado([
        'inpi_marcas_titular' => [
            'status' => 'Positiva',
            'status_consulta' => 'SUCESSO',
            'registros' => [['marca' => 'ORION', 'processo' => '923456789', 'situacao' => 'Registro concedido']],
        ],
    ]);

    app(PatrimonioService::class)->persistir($resultado);

    // O alarme é da BUSCA que deu errado; aqui nenhuma deu. As bases nunca consultadas continuam
    // DECLARADAS — mudou o tom (e ganharam preço e checkbox), não a declaração.
    $this->actingAs($user)->get("/app/bens/participante/{$participante->id}")
        ->assertOk()
        ->assertDontSee('Esta busca não trouxe tudo', false)
        ->assertSee('Ampliar a busca', false)
        ->assertSee('SPU: Imóveis da União do titular', false)
        // Marcada por padrão: é o que ainda não rodou para este documento.
        ->assertSee('value="spu_dados_imoveis"', false)
        // E o INPI, que JÁ rodou, aparece desmarcado e datado em vez de ser revendido.
        ->assertSee('Já consultada', false);
});

it('o indice e acervo e delega novas buscas ao canvas; o dossie preserva os limites', function () {
    $this->seed(ConsultaKitSeeder::class);
    [$user, $participante] = alvoComResultado([]);

    $indice = $this->actingAs($user)->get('/app/bens');
    $indice->assertOk()
        ->assertSee('Patrimônio localizado', false)
        ->assertSee('Nova investigação', false)
        ->assertSee('href="/app/investigacao"', false)
        // O índice não é um segundo checkout nem uma vitrine do roadmap. Ele só consolida achados.
        ->assertDontSee('Levantar um alvo', false)
        ->assertDontSee('Em construção — o que a busca vai alcançar', false)
        ->assertDontSee('Onde alcança — por estado', false);

    $dossie = $this->actingAs($user)->get("/app/bens/participante/{$participante->id}");
    $dossie->assertOk()
        // No resultado individual os limites continuam sendo parte da conclusão — e desde
        // 2026-08-25 aparecem TAMBÉM sem bem nenhum, porque é nesta tela que se compra.
        ->assertSee('O que este levantamento não alcança', false)
        ->assertSee('Veículos', false)
        ->assertSee('Pesquisa Nacional de Bens', false)
        ->assertDontSee('imóvel urbano por CPF/CNPJ não têm base pública', false)
        // 🔴 Sem NENHUMA busca no acervo, "nenhum bem localizado nas bases consultadas" atribuiria
        // um resultado a bases que nunca rodaram. "Não procuramos" e "não achamos" são frases
        // diferentes, e a segunda nunca pode sair vestida da primeira.
        ->assertSee('Nenhuma busca patrimonial foi feita para este documento ainda', false)
        ->assertDontSee('Nenhum bem localizado nas bases consultadas', false)
        ->assertDontSee('não tem bens', false);
});

it('o kit busca-de-bens vende so fontes de DESCOBERTA por CPF/CNPJ', function () {
    $this->seed(ConsultaKitSeeder::class);

    $kit = ConsultaKit::where('slug', 'busca-de-bens')->firstOrFail();

    expect($kit->fontes)->toBe(PatrimonioService::FONTES_DESCOBERTA)
        // Aprofundamento exige identificador do bem; num kit rodaria sem ele e o cliente pagaria
        // por nada.
        ->and($kit->fontes)->not->toContain('registradores_matricula')
        ->and($kit->fontes)->not->toContain('car_imovel')
        // A certidão devolve a MESMA lista de imóveis da ficha: cobrar as duas é cobrar 2× a
        // mesma descoberta.
        ->and($kit->fontes)->not->toContain('spu_certidao_imoveis');
});

it('o painel aceita ?kit= e pre-marca as fontes do kit', function () {
    $this->seed(ConsultaKitSeeder::class);
    $user = User::factory()->create();

    $resposta = $this->actingAs($user)->get('/app/consultas?kit=busca-de-bens');

    $resposta->assertOk();
    foreach (PatrimonioService::FONTES_DESCOBERTA as $fonte) {
        $resposta->assertSee($fonte, false);
    }
});

// ─────────────────────── SIGEF: descoberta → detalhe (cadeia até a matrícula, 2026-08-15)

it('SIGEF detalhe ENRIQUECE a mesma parcela — municipio e uf que a descoberta nao tem', function () {
    $uuid = '11111111-2222-3333-4444-555555555555';
    [$user, $participante] = alvoComResultado([
        // A descoberta traz matrícula e CNS, mas NÃO traz município nem UF — e sem os dois o
        // registradores/matric/pedido não sai. É exatamente o buraco que o detalhe fecha.
        'sigef_parcelas' => [
            'status' => 'Positiva', 'nada_consta' => false,
            // 🔴 A matrícula SUJA da descoberta entra de propósito: era ela que faltava no payload
            // do teste antigo, e é ela que no empate de confiança sobrescrevia a limpa do detalhe.
            'parcelas' => [[
                'codigo_parcela' => $uuid, 'nome' => 'FAZENDA SANTA HELENA', 'area_ha' => 3480.75,
                'matricula' => '4528 (1 de 12)', 'cns' => '06.354-5',
            ]],
        ],
        'sigef_detalhes_parcela' => [
            'status' => 'Positiva', 'nada_consta' => false,
            'codigo_parcela' => $uuid,
            'denominacao' => 'FAZENDA SANTA HELENA',
            'municipio' => 'Caeté', 'uf' => 'MG',
            'cartorio' => 'Serviço de Registro de Imóveis de Caeté-MG',
            'matricula' => '99999',
            'registro_situacao' => 'Não confirmado',
            'registro_confirmado' => false,
        ],
    ]);

    app(PatrimonioService::class)->persistir(
        \App\Models\ConsultaResultado::where('participante_id', $participante->id)->firstOrFail()
    );

    $bens = BemEncontrado::doUsuario($user->id)->get();

    // UMA linha: mesmo `codigo_parcela` = mesmo bem. Duas seria a fazenda contada em dobro.
    expect($bens)->toHaveCount(1)
        ->and($bens[0]->uf)->toBe('MG')
        ->and($bens[0]->municipio)->toBe('Caeté')
        // A limpa do DETALHE vence a suja da descoberta, mesmo com a mesma confiança.
        ->and($bens[0]->detalhes['matricula'])->toBe('99999')
        // 🔴 A matrícula nunca viaja sem a situação: "Não confirmado" é o que evita gastar
        // emolumento num documento que pode não corresponder à parcela.
        ->and($bens[0]->detalhes['registro_confirmado'])->toBeFalse()
        ->and($bens[0]->detalhes['registro_situacao'])->toBe('Não confirmado')
        // Ler o registro no INCRA não é ler a matrícula: confiança NÃO sobe.
        ->and($bens[0]->confianca)->toBe(Bem::CONFIANCA_REGISTRO_OFICIAL);
});

it('o dossie oferece o detalhe da parcela so em imovel RURAL', function () {
    $this->seed(ConsultaKitSeeder::class);
    [$user, $participante] = alvoComResultado([
        'sigef_parcelas' => [
            'status' => 'Positiva', 'nada_consta' => false,
            'parcelas' => [['codigo_parcela' => 'uuid-1', 'nome' => 'FAZENDA X', 'area_ha' => 10]],
        ],
    ]);

    app(PatrimonioService::class)->persistir(
        \App\Models\ConsultaResultado::where('participante_id', $participante->id)->firstOrFail()
    );

    $this->actingAs($user)->get("/app/bens/participante/{$participante->id}")
        ->assertOk()
        ->assertSee('Onde a fazenda está registrada', false);
});

// ───────── A tela diz o que a busca entrega (gaps achados pelo smoke real de 2026-08-15)

it('o dossie MOSTRA o bloco registral — sem ele o aprofundamento pago some da tela', function () {
    $this->seed(ConsultaKitSeeder::class);
    // Payload REAL do smoke: parcela da Fazenda Rio Corrente, registro NÃO confirmado.
    [$user, $participante] = alvoComResultado([
        'sigef_detalhes_parcela' => [
            'status' => 'Positiva', 'nada_consta' => false,
            'codigo_parcela' => 'dca4a53a-236c-439e-aaa6-d2bb66a5e179',
            'denominacao' => 'Fazenda Rio Corrente - GLEBA A',
            'cartorio' => '1º Serviço Registral de Imóveis, Títulos e Documentos',
            'municipio' => 'Itiquira', 'uf' => 'MT',
            'matricula' => '4528', 'cns' => '06.354-5',
            'registro_situacao' => 'Não confirmado',
            'registro_confirmado' => false,
        ],
    ]);

    app(PatrimonioService::class)->persistir(
        ConsultaResultado::where('participante_id', $participante->id)->firstOrFail()
    );

    $this->actingAs($user)->get("/app/bens/participante/{$participante->id}")
        ->assertOk()
        ->assertSee('Matrícula 4528', false)
        ->assertSee('1º Serviço Registral', false)
        // 🔴 O aviso é o que a chamada paga compra. Número de matrícula solto lê-se como
        // "é só pedir", e pedir sem checar é apostar o emolumento.
        ->assertSee('Registro não confirmado pelo INCRA', false)
        // 🔴 O aprofundamento que JÁ foi comprado some. Filtrar oferta só por TIPO fazia o dossiê
        // vender de novo o detalhe da parcela com o cartório impresso duas linhas acima — achado
        // no render de 2026-08-15, que os assertSee não pegavam.
        ->assertDontSee('Onde a fazenda está registrada', false)
        // O passo SEGUINTE continua ofertado: é outro documento, e ainda não foi comprado.
        // 🔴 O título NOMEIA a matrícula e a ressalva vai para o BOTÃO — quem age lê o botão, e o
        // aviso acima é parágrafo. Até 2026-09-05 as duas coisas viviam na mesma string
        // ("Ver a matrícula 4528 assim mesmo"), que virava o TÍTULO da oferta no canvas e deixava
        // o CTA de lá genérico justamente no caso em que o clique aposta emolumento.
        ->assertSee('Visualização da matrícula 4528', false)
        ->assertSee('Cotar assim mesmo', false)
        ->assertSee('O INCRA não confirma este registro', false)
        ->assertSee('o emolumento não volta', false)
        // 🔴 O link leva matrícula, UF, município e o ORDINAL do cartório derivado de "1º Serviço
        // Registral...". Sem isso o usuário redigita o que a tela acabou de imprimir, e errar o
        // número do RI protocola no cartório errado — emolumento pago que não estorna.
        ->assertSee('imovel_matricula=4528', false)
        ->assertSee('imovel_cartorio=1', false)
        ->assertSee('imovel_municipio=Itiquira', false)
        ->assertSee('imovel_uf=MT', false);
});

it('nao chuta o numero do cartorio quando o nome nao traz ordinal', function () {
    $this->seed(ConsultaKitSeeder::class);
    [$user, $participante] = alvoComResultado([
        'sigef_detalhes_parcela' => [
            'status' => 'Positiva', 'nada_consta' => false,
            'codigo_parcela' => 'uuid-x', 'denominacao' => 'Fazenda Y',
            // Grafia real do painel: sem "1º" no começo.
            'cartorio' => 'Serviço de Registro de Imóveis de Caeté-MG',
            'municipio' => 'Caeté', 'uf' => 'MG', 'matricula' => '77777',
            'registro_situacao' => 'Confirmado', 'registro_confirmado' => true,
        ],
    ]);

    app(PatrimonioService::class)->persistir(
        ConsultaResultado::where('participante_id', $participante->id)->firstOrFail()
    );

    $r = $this->actingAs($user)->get("/app/bens/participante/{$participante->id}");

    // Matrícula e município viajam; o cartório NÃO — chutar 1 num município com vários RIs
    // protocola no errado, e emolumento pago não volta. Campo em branco, usuário escolhe.
    $r->assertOk()
        ->assertSee('imovel_matricula=77777', false)
        ->assertDontSee('imovel_cartorio=', false)
        // Registro confirmado não ganha ressalva: aviso onde a origem não acusou é ruído.
        ->assertDontSee('assim mesmo', false);
});

it('informa a expansão paga do SIGEF sem prometer páginas acima do limite da origem', function () {
    $this->seed(ConsultaKitSeeder::class);
    // 🔴 TODAS as fontes do kit respondem. Antes o teste mandava só o SIGEF, e as outras caíam em
    // `nao_consultadas` — o banner abria por ESSE caminho e mascarava o defeito de o
    // `truncada_sem_expansao` não contar para `$temRessalva`. Com todas respondendo, só a relação
    // truncada pode abrir o aviso: é o caso real do alvo de 94 parcelas.
    // (2026-08-18: o kit passou a cinco fontes com a societária do dump da RFB — §11.6.)
    [$user, $participante] = alvoComResultado([
        'spu_dados_imoveis' => ['status_consulta' => 'NAO_ENCONTRADO'],
        'inpi_marcas_titular' => ['status' => 'Negativa', 'nada_consta' => true, 'registros' => []],
        'bcb_valores_receber' => ['status' => 'Negativa', 'possui_valores_receber' => false],
        'participacao_societaria' => [
            'status' => 'Negativa', 'nada_consta' => true,
            'participacoes' => [], 'encerradas' => [],
        ],
        'sigef_parcelas' => [
            'status' => 'Positiva', 'nada_consta' => false,
            'total_registros' => 94, 'pagina_atual' => 1, 'total_paginas' => 10,
            'tem_mais_paginas' => true,
            'parcelas' => [['codigo_parcela' => 'uuid-1', 'nome' => 'Fazenda X', 'area_ha' => 175.66]],
        ],
    ]);

    $r = $this->actingAs($user)->get("/app/bens/participante/{$participante->id}");

    $r->assertOk()
        ->assertSee('Esta busca não trouxe tudo', false)
        ->assertSee('Relação truncada na primeira página', false)
        ->assertSee('INCRA/SIGEF: Parcelas por titular', false)
        // Nenhuma fonte ficou de fora: se este aviso aparecer, o banner abriu pelo motivo errado.
        ->assertDontSee('Fonte que não respondeu nesta busca', false)
        // `pagina` e o teto de 5 páginas foram confirmados na página oficial em 2026-08-30.
        ->assertSee('limite técnico da origem', false)
        ->assertDontSee('as demais são consulta paga à parte', false);
});

// ───────── Achados do code review de 2026-08-15 (4 HIGH): travas para não voltarem

it('a oferta do detalhe leva o codigo da parcela — sem ele a fonte reprova e nunca executa', function () {
    $this->seed(ConsultaKitSeeder::class);
    $uuid = 'dca4a53a-236c-439e-aaa6-d2bb66a5e179';
    [$user, $participante] = alvoComResultado([
        'sigef_parcelas' => [
            'status' => 'Positiva', 'nada_consta' => false,
            'parcelas' => [['codigo_parcela' => $uuid, 'nome' => 'FAZENDA X', 'area_ha' => 10]],
        ],
    ]);

    app(PatrimonioService::class)->persistir(
        ConsultaResultado::where('participante_id', $participante->id)->firstOrFail()
    );

    // 🔴 `SigefDetalhesParcelaFonte::aplicavelPara()` exige `parcela_codigo`. Sem o param na URL o
    // clique cai em INDISPONIVEL — oferta que cobra a atenção do usuário e não roda.
    $this->actingAs($user)->get("/app/bens/participante/{$participante->id}")
        ->assertOk()
        ->assertSee('parcela_codigo='.$uuid, false);

    // E o painel precisa aceitar o param, senão ele morre no caminho.
    $this->actingAs($user)
        ->followingRedirects()->get('/app/consultas?fonte=sigef_detalhes_parcela&documento='.$participante->documento.'&parcela_codigo='.$uuid)
        ->assertOk()
        ->assertSee($uuid, false);
});

// ───────── SIGEF → CCIR: o encadeamento que existia no catálogo e não tinha porta

/** Liga a `sncr_ccir` para a vitrine: sem isto ela é fonte em manutenção e a oferta não sai. */
function ccirVendavel(): void
{
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    config()->set('advocacia.fontes_publicas_liberadas', array_values(array_unique(array_merge(
        (array) config('advocacia.fontes_publicas_liberadas', []),
        ['sncr_ccir'],
    ))));
}

/** @return array{0: App\Models\User, 1: App\Models\Participante} */
function fazendaComDetalheDaParcela(?string $codigoImovel = '904.123.456.789-0'): array
{
    $uuid = 'dca4a53a-236c-439e-aaa6-d2bb66a5e179';

    [$user, $participante] = alvoComResultado([
        'sigef_parcelas' => [
            'status' => 'Positiva', 'nada_consta' => false,
            'parcelas' => [['codigo_parcela' => $uuid, 'nome' => 'FAZENDA SANTA HELENA', 'area_ha' => 3480.75]],
        ],
        'sigef_detalhes_parcela' => array_filter([
            'status' => 'Positiva', 'nada_consta' => false,
            'codigo_parcela' => $uuid,
            'denominacao' => 'FAZENDA SANTA HELENA',
            // Município e UF do CARTÓRIO — é o que o SIGEF publica (`registro.municipio_uf`).
            'municipio' => 'Caeté', 'uf' => 'MG',
            'cartorio' => '1º Serviço Registral',
            'matricula' => '99999',
            'codigo_imovel' => $codigoImovel,
            'registro_situacao' => 'Confirmado',
            'registro_confirmado' => true,
        ], fn ($v) => $v !== null),
    ]);

    app(PatrimonioService::class)->persistir(
        ConsultaResultado::where('participante_id', $participante->id)->firstOrFail()
    );

    return [$user, $participante];
}

it('o detalhe da parcela grava o codigo do imovel no SNCR e e ele que abre o CCIR', function () {
    $this->seed(ConsultaKitSeeder::class);
    ccirVendavel();

    [$user, $participante] = fazendaComDetalheDaParcela();

    // 🔴 O código do imóvel é OUTRO identificador (nem `codigo_parcela`, nem matrícula) e só o
    // detalhe pago o publica. Enquanto ele não era persistido, a `sncr_ccir` ficava no catálogo
    // sem nenhuma porta de entrada.
    expect(BemEncontrado::doUsuario($user->id)->firstOrFail()->detalhes['codigo_imovel'])
        ->toBe('904.123.456.789-0');

    $this->actingAs($user)->get("/app/bens/participante/{$participante->id}")
        ->assertOk()
        ->assertSee('fonte=sncr_ccir', false)
        ->assertSee('codigo_imovel=904.123.456.789-0', false)
        ->assertSee('uf_sede=MG', false)
        // 🔴 O município NÃO viaja: o do bem é o do cartório, o do CCIR é o da sede do imóvel.
        // Prefill errado aqui vira `606`, que é faturado.
        ->assertDontSee('municipio_sede=', false);

    // E o painel precisa aceitar os params, senão o prefill morre no caminho.
    $this->actingAs($user)
        ->followingRedirects()->get('/app/consultas?fonte=sncr_ccir&documento='.$participante->documento
            .'&codigo_imovel=904.123.456.789-0&uf_sede=MG')
        ->assertOk()
        ->assertSee('904.123.456.789-0', false);
});

it('sem o codigo do imovel no SNCR o dossie nao oferece o CCIR', function () {
    $this->seed(ConsultaKitSeeder::class);
    ccirVendavel();

    [$user, $participante] = fazendaComDetalheDaParcela(null);

    // A fonte está vendável e o bem é rural: o que falta é o identificador. Oferecer assim abriria
    // o painel com o campo obrigatório em branco — e o usuário não tem de onde tirá-lo.
    $this->actingAs($user)->get("/app/bens/participante/{$participante->id}")
        ->assertOk()
        ->assertDontSee('fonte=sncr_ccir', false);
});

it('CCIR em manutencao nao vira botao no dossie, mesmo com o codigo do imovel na mao', function () {
    $this->seed(ConsultaKitSeeder::class);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    config()->set('advocacia.fontes_publicas_liberadas', array_values(array_filter(
        (array) config('advocacia.fontes_publicas_liberadas', []),
        fn (string $chave) => $chave !== 'sncr_ccir',
    )));

    [$user, $participante] = fazendaComDetalheDaParcela();

    $this->actingAs($user)->get("/app/bens/participante/{$participante->id}")
        ->assertOk()
        ->assertDontSee('fonte=sncr_ccir', false);
});

it('reprocessar o kit nao apaga o que o aprofundamento pago trouxe', function () {
    $uuid = 'uuid-persistente';
    [$user, $participante, $primeiro] = alvoComResultado([
        'sigef_detalhes_parcela' => [
            'status' => 'Positiva', 'nada_consta' => false,
            'codigo_parcela' => $uuid, 'denominacao' => 'FAZENDA Z',
            'cartorio' => '1º Serviço Registral', 'municipio' => 'Itiquira', 'uf' => 'MT',
            'matricula' => '4528', 'registro_situacao' => 'Não confirmado', 'registro_confirmado' => false,
        ],
    ]);
    app(PatrimonioService::class)->persistir($primeiro);

    // Rodar o KIT de novo depois: só a descoberta, sem cartório. Lote NOVO — há unique em
    // (consulta_lote_id, participante_id), e reconsulta é outro lote de verdade.
    $outroLote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null,
        'fontes_selecionadas' => ['sigef_parcelas'],
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 1, 'tab_id' => 't2',
    ]);
    $segundo = ConsultaResultado::create([
        'consulta_lote_id' => $outroLote->id,
        'participante_id' => $participante->id,
        'status' => 'sucesso',
        'consultado_em' => now(),
        'resultado_dados' => ['sigef_parcelas' => [
            'status' => 'Positiva', 'nada_consta' => false,
            'parcelas' => [['codigo_parcela' => $uuid, 'nome' => 'FAZENDA Z', 'area_ha' => 5]],
        ]],
    ]);
    app(PatrimonioService::class)->persistir($segundo);

    $bem = BemEncontrado::doUsuario($user->id)->firstOrFail();

    // 🔴 Sem a fusão, `detalhes` era sobrescrito: o cartório sumia, `registro()` voltava null e o
    // guard `ja_entregue_se` parava de suprimir — o dossiê VENDIA de novo o aprofundamento pago.
    expect($bem->detalhes['cartorio'])->toBe('1º Serviço Registral')
        ->and($bem->detalhes['matricula'])->toBe('4528')
        ->and($bem->detalhes['registro_confirmado'])->toBeFalse();
});

// ───────── Janela de abertura: admin vê o produto, o resto vê "em breve"

it('quem nao e admin recebe a vitrine em breve, nao o dossie', function () {
    $this->seed(ConsultaKitSeeder::class);
    $user = User::factory()->create(['is_admin' => false]);

    $this->actingAs($user)->get('/app/bens')
        ->assertOk()
        ->assertSee('Em breve', false)
        ->assertSee('O que vai rastrear', false)
        // A carteira e o preço do kit são da tela real: vazar qualquer um deles aqui é anunciar
        // um produto que a conta não consegue executar.
        ->assertDontSee('Alvos já levantados', false)
        ->assertDontSee('por alvo', false);
});

it('o dossie de um alvo tambem fecha para quem nao e admin', function () {
    [$user, $participante] = alvoComResultado([
        'bcb_valores_receber' => ['status' => 'Positiva', 'possui_valores_receber' => true],
    ]);
    $user->forceFill(['is_admin' => false])->save();

    $this->actingAs($user)->get("/app/bens/participante/{$participante->id}")
        ->assertOk()
        ->assertSee('O que vai rastrear', false)
        ->assertDontSee('ALVO PATRIMONIAL', false);
});

it('BUSCA_BENS_ACERVO_PUBLICO abre o acervo para todo mundo sem tocar em codigo', function () {
    // ⚠️ São TRÊS janelas desde 2026-08-30, não uma. O acervo `/app/bens` deixou de seguir
    // `busca_bens.publica` (que hoje governa só o canvas `/app/investigacao`, ABERTO) e passou a
    // ter chave própria — as duas telas têm prontidão diferente, e um gate só abriria a segunda
    // junto com a primeira sem ninguém decidir isso.
    $this->seed(ConsultaKitSeeder::class);
    config(['busca_bens.acervo_publico' => true]);
    $user = User::factory()->create(['is_admin' => false]);

    $this->actingAs($user)->get('/app/bens')
        ->assertOk()
        ->assertDontSee('O que vai rastrear', false);
});

it('abrir o CANVAS nao abre o acervo junto — as janelas sao independentes', function () {
    // 🔴 A regressão que este teste existe para pegar: em 2026-08-30 o canvas foi liberado ao
    // público e, com o gate único de antes, `/app/bens` teria aberto no mesmo instante — uma tela
    // que, para conta nova, abre VAZIA. Vender o produto pela pior tela dele.
    $this->seed(ConsultaKitSeeder::class);
    config(['busca_bens.publica' => true, 'busca_bens.acervo_publico' => false]);
    $user = User::factory()->create(['is_admin' => false]);

    $this->actingAs($user)->get('/app/bens')
        ->assertOk()
        ->assertSee('O que vai rastrear', false);
});

it('o selo Breve nao aparece para quem ja acessa o acervo real', function () {
    $this->seed(ConsultaKitSeeder::class);
    config(['busca_bens.acervo_publico' => false]);
    $admin = User::factory()->create(['is_admin' => true]);

    $html = $this->actingAs($admin)->get('/app/bens')->assertOk()->getContent();

    // A tela e o menu precisam dizer a mesma coisa. Mostrar "Breve" ao lado de uma tela funcional
    // fazia a demonstração parecer uma promessa, não um produto que já pode ser usado.
    expect($html)->toContain('href="/app/bens"')
        ->and(preg_match('/href="\/app\/bens".{0,900}?Breve/s', $html))->toBe(0);
    // E o admin continua caindo no dossiê real, não na vitrine.
    expect($html)->not->toContain('O que vai rastrear');
});

it('o selo Breve SOME do menu quando a janela daquela tela abre', function () {
    // O outro lado da regra acima, e o que faltava: hardcodado, o selo continuaria dizendo "Breve"
    // no dia seguinte à abertura — mentir para o cliente sobre uma tela que já abre e já cobra.
    $this->seed(ConsultaKitSeeder::class);
    config(['busca_bens.acervo_publico' => true]);
    $user = User::factory()->create(['is_admin' => false]);

    $html = $this->actingAs($user)->get('/app/bens')->assertOk()->getContent();

    expect($html)->toContain('href="/app/bens"')
        ->and(preg_match('/href="\/app\/bens".{0,900}?Breve/s', $html))->toBe(0);
});

it('o gate le o ATOR, nao o dono da conta — colaborador comum na conta de um admin nao entra', function () {
    // 🔴 `ResolveAccountContext` faz `Auth::setUser($owner)` em rota de conta. Lendo `auth()->user()`
    // o gate liberaria a tela para QUALQUER colaborador de uma conta cujo dono é admin.
    $dono = User::factory()->create(['is_admin' => true]);
    $conta = app(AccountService::class)->ensureForOwner($dono)->account;
    $colaborador = User::factory()->create(['is_admin' => false]);
    AccountMember::create([
        'account_id' => $conta->id,
        'user_id' => $colaborador->id,
        'papel' => AccountMember::PAPEL_OPERADOR,
        'permissoes' => array_fill_keys(AccountMember::MODULOS, true),
        'entrou_em' => now(),
    ]);

    $this->actingAs($colaborador)->get('/app/bens')
        ->assertOk()
        ->assertSee('O que vai rastrear', false);
});

it('o admin que opera a conta de um cliente continua vendo a tela real', function () {
    $this->seed(ConsultaKitSeeder::class);
    $dono = User::factory()->create(['is_admin' => false]);
    $conta = app(AccountService::class)->ensureForOwner($dono)->account;
    $admin = User::factory()->create(['is_admin' => true]);
    AccountMember::create([
        'account_id' => $conta->id,
        'user_id' => $admin->id,
        'papel' => AccountMember::PAPEL_OPERADOR,
        'permissoes' => array_fill_keys(AccountMember::MODULOS, true),
        'entrou_em' => now(),
    ]);

    $this->actingAs($admin)->get('/app/bens')
        ->assertOk()
        ->assertDontSee('O que vai rastrear', false);
});

/**
 * A cobertura saiu do acervo e permanece no checkout, antes do débito. A pergunta "o meu estado
 * entra?" continua com duas respostas: achar o imóvel é por UF; tirar o documento é por município.
 */
it('o painel de Consultas preserva as duas coberturas do ONR antes da compra', function () {
    $user = User::factory()->create(['is_admin' => true]);
    donoTeste($user->id);

    // Os painéis de cobertura vêm sob demanda (`/app/consultas/cobertura/{painel}`), não embutidos
    // na página: a tela os busca quando o usuário abre o modal.
    $this->actingAs($user)->get('/app/consultas')->assertOk();
    $r = $this->get('/app/consultas/cobertura/previa');

    $r->assertOk()
        ->assertSee('cobertura-previa-modal', false)
        ->assertSee('A prévia é por estado, não por município', false);
    $this->get('/app/consultas/cobertura/onr')->assertOk()
        ->assertSee('cobertura-registro-imoveis-modal', false)
        ->assertSee('O município é o do cartório, não o do imóvel', false);

    // As UFs medidas aparecem — inclusive as que a lista ANTIGA de 10 estados deixava de fora.
    foreach (['SP', 'BA', 'PA', 'AM'] as $uf) {
        $r->assertSee('>'.$uf.'</span>', false);
    }
});

it('o checkout avisa que visualizacao e inteiro teor têm coberturas diferentes', function () {
    $user = User::factory()->create(['is_admin' => true]);
    donoTeste($user->id);

    $this->actingAs($user)->get('/app/consultas/cobertura/onr')
        ->assertOk()
        ->assertSee('<strong class="text-gray-800">Visualização</strong>', false)
        ->assertSee('<strong class="text-gray-800">certidão de inteiro teor</strong>', false)
        ->assertSee('troque a aba antes de concluir que o município está fora', false);
});

/**
 * O painel de estados da prévia — a resposta para "e o meu município?".
 *
 * 🔴 A prévia se pede por ESTADO (`IDEstado`) e a origem não publica lista de municípios do
 * serviço: medido em 2026-08-19, no serviço 6 da página pública de taxas a cascata para no
 * `ddlEstadoPP`, sem `ddlCidade`. Emprestar os municípios do OUTRO serviço (matrícula/certidão)
 * anunciaria cobertura que este nunca provou ter. Por isso a tela DIZ que município não é escolha,
 * em vez de listar município nenhum.
 */
it('o checkout abre o painel de estados da prévia e avisa que município não é escolha', function () {
    $user = User::factory()->create(['is_admin' => true]);
    donoTeste($user->id);

    $r = $this->actingAs($user)->get('/app/consultas/cobertura/previa');

    $r->assertOk()
        ->assertSee('cobertura-previa-modal', false)
        ->assertSee('<strong>A prévia é por estado, não por município.</strong>', false)
        // O painel lista o estado por extenso e o que foi medido nele.
        ->assertSee('Rio de Janeiro', false)
        ->assertSee('cartórios integrados', false);
});

it('o painel da prévia mostra o emolumento por UF, e UF sem preço na origem não vira grátis', function () {
    $user = User::factory()->create(['is_admin' => true]);
    donoTeste($user->id);

    // O RJ é o extremo caro da tabela medida; o MA voltou 0,00 da origem — 0 é DESCONHECIDO, e
    // exibir "R$ 0,00" prometeria busca sem emolumento num estado que cobra.
    expect((float) config('rpa.onr.cobertura_por_uf.MA.valor'))->toBe(0.0);

    $html = $this->actingAs($user)->get('/app/consultas/cobertura/previa')
        ->assertOk()
        ->assertSee(\App\Support\Dinheiro::brl(config('rpa.onr.cobertura_por_uf.RJ.valor')), false)
        ->assertSee('preço a confirmar', false)
        ->getContent();

    // A linha do MA diz "a confirmar", não "R$ 0,00". O assert é na LINHA (o chip de saldo da
    // topbar também imprime R$ 0,00 na página, e um `assertDontSee` global falharia por ele).
    expect($html)->toMatch('/Maranhão.{0,1500}preço a confirmar/su');
});

/**
 * Rol de cartórios por UF — vem sob demanda, e o rótulo viaja com o dado.
 *
 * 🔴 A lista é a cascata do ONR no serviço de CERTIDÃO (quem atende o documento no município), não
 * o rol dos integrados ao PNB — que a origem não publica. O payload carrega essa ressalva porque
 * quem consome JSON não lê o blade.
 */
it('devolve os cartórios de uma UF com o rótulo da fonte, e recusa UF inexistente', function () {
    $user = User::factory()->create(['is_admin' => true]);
    donoTeste($user->id);

    $r = $this->actingAs($user)->getJson('/app/bens/cartorios/ap');

    $r->assertOk()
        ->assertJsonStructure(['uf', 'nome', 'medido_em', 'municipios', 'total_municipios', 'total_cartorios', 'fonte'])
        ->assertJsonPath('uf', 'AP')
        ->assertJsonPath('nome', 'Amapá');

    expect($r->json('fonte'))->toContain('PNB');

    $this->actingAs($user)->getJson('/app/bens/cartorios/XX')->assertStatus(422);
});

it('o rol de cartórios respeita a janela fechada da tela', function () {
    // Não-admin recebe a vitrine "em breve" na tela; o endpoint tem de fechar junto, senão o dado
    // sai por baixo da porta que a tela mantém trancada.
    $user = User::factory()->create(['is_admin' => false]);
    donoTeste($user->id);

    $this->actingAs($user)->getJson('/app/bens/cartorios/AP')->assertStatus(403);
});

// ─────────────────────── Ampliar a busca: a recomendação à la carte (2026-08-25)
//
// O dossiê deixou de vender o KIT fechado ("Buscar de novo · R$ 3,60") e passou a oferecer cada
// porta de descoberta separadamente, com o que já foi pago desmarcado e a Pesquisa Prévia do ONR
// escolhida por estado. O que estes testes prendem:
//
// 1. base já paga NUNCA nasce marcada — nem quando foi paga num lote anterior;
// 2. a UF da prévia NUNCA vem escolhida — ela é a UF da busca, não a do cadastro do alvo;
// 3. UF sem emolumento medido não é vendida (zero não é grátis, é desconhecido).

/** Segundo lote para o MESMO alvo — é o que separa "nunca rodou" de "rodou noutra compra". */
function maisUmResultado(User $user, Participante $participante, array $resultadoDados): ConsultaResultado
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => null,
        'fontes_selecionadas' => array_keys($resultadoDados),
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 1,
        'tab_id' => 't2',
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => 'sucesso',
        'consultado_em' => now()->subDay(),
        'resultado_dados' => $resultadoDados,
    ]);
}

it('a recomendacao lembra do LOTE ANTERIOR — base ja paga nao volta marcada', function () {
    // Lote 1 (ontem): SPU. Lote 2 (hoje): INPI. Nenhuma das duas pode ser recomendada de novo.
    [$user, $participante] = alvoComResultado([
        'inpi_marcas_titular' => ['status' => 'Negativa', 'status_consulta' => 'SUCESSO', 'registros' => []],
    ]);
    maisUmResultado($user, $participante, [
        'spu_dados_imoveis' => ['status' => 'Negativa', 'status_consulta' => 'SUCESSO', 'lista_imoveis' => []],
    ]);

    $rec = app(\App\Services\Patrimonio\RecomendacoesBusca::class)
        ->paraAlvo($user->id, 'participante', $participante->documento, 'PJ');

    $porChave = collect($rec['fontes'])->keyBy('chave');

    expect($porChave['inpi_marcas_titular']['ja_consultada'])->toBeTrue()
        ->and($porChave['inpi_marcas_titular']['recomendada'])->toBeFalse()
        // 🔴 O caso que motivou a mudança: o lote MAIS RECENTE não trouxe a SPU, e a cobertura da
        // última busca a chamaria de "fora desta busca". Ela foi paga ontem.
        ->and($porChave['spu_dados_imoveis']['ja_consultada'])->toBeTrue()
        ->and($porChave['spu_dados_imoveis']['recomendada'])->toBeFalse()
        // As que nunca rodaram continuam sendo a oferta — quando dá para comprá-las. O ambiente
        // de teste neutraliza os toggles das fontes InfoSimples, então a asserção é a REGRA
        // (nunca consultada + vendável = recomendada), não a disponibilidade de hoje.
        ->and($porChave['sigef_parcelas']['ja_consultada'])->toBeFalse()
        ->and($porChave['sigef_parcelas']['recomendada'])->toBe($porChave['sigef_parcelas']['selecionavel'])
        ->and($porChave['bcb_valores_receber']['ja_consultada'])->toBeFalse()
        ->and($porChave['bcb_valores_receber']['recomendada'])->toBe($porChave['bcb_valores_receber']['selecionavel']);

    // 🔴 O que não pode acontecer nunca: base já paga entrando na conta do botão de compra.
    expect(collect($rec['fontes'])->where('ja_consultada', true)->where('recomendada', true))->toBeEmpty()
        ->and($rec['total_recomendado'])
        ->toBe(round(collect($rec['fontes'])->where('recomendada', true)->sum('preco'), 2));
});

it('fonte que FALHOU volta para a recomendacao; NAO_ENCONTRADO nao volta', function () {
    [$user, $participante] = alvoComResultado([
        // A origem respondeu "não há cadastro": consulta concluída e paga.
        'bcb_valores_receber' => ['status_consulta' => 'NAO_ENCONTRADO', 'nada_consta' => true],
        // A origem não respondeu: nada foi entregue, e a base precisa mesmo voltar à oferta.
        'inpi_marcas_titular' => ['status_consulta' => 'ERRO', 'mensagem' => 'A origem não respondeu.'],
    ]);

    $porChave = collect(app(\App\Services\Patrimonio\RecomendacoesBusca::class)
        ->paraAlvo($user->id, 'participante', $participante->documento, 'PJ')['fontes'])->keyBy('chave');

    expect($porChave['bcb_valores_receber']['ja_consultada'])->toBeTrue()
        ->and($porChave['bcb_valores_receber']['recomendada'])->toBeFalse()
        ->and($porChave['inpi_marcas_titular']['ja_consultada'])->toBeFalse()
        ->and($porChave['inpi_marcas_titular']['recomendada'])
        ->toBe($porChave['inpi_marcas_titular']['selecionavel']);
});

it('a pesquisa por estado entra com as selecionáveis antes das fontes em manutenção', function () {
    [$user, $participante] = alvoComResultado([]);
    $rec = app(\App\Services\Patrimonio\RecomendacoesBusca::class)
        ->paraAlvo($user->id, 'participante', $participante->documento, 'PJ');

    $rec['fontes'][0]['selecionavel'] = false;
    $rec['fontes'][0]['recomendada'] = false;
    $rec['fontes'][1]['selecionavel'] = true;
    $rec['previa']['selecionavel'] = true;
    $rec['previa']['ufs'] = [['uf' => 'SP', 'ja_buscada' => false, 'nome' => 'São Paulo', 'preco' => 9.52]];
    $this->view('autenticado.bens._recomendacoes', ['recomendacoes' => $rec])
        ->assertSeeInOrder(['value="'.$rec['fontes'][1]['chave'].'"', 'id="bensPreviaUf"', 'value="'.$rec['fontes'][0]['chave'].'"'], false);
});

it('o dossie oferece a Pesquisa Previa por ESTADO e nunca escolhe a UF pelo usuario', function () {
    // A prévia só fica pronta com os robôs ligados (`rpa.ativo`, do `.env` de produção). A tela só é
    // desenhada: o app-test não alcança robô nenhum.
    config()->set('rpa.ativo', true);
    [$user, $participante] = alvoComResultado([
        'inpi_marcas_titular' => ['status' => 'Negativa', 'status_consulta' => 'SUCESSO', 'registros' => []],
    ]);

    // O cadastro do alvo é de SP (ver `alvoComResultado`). A prévia roda por estado, e o imóvel
    // pode estar em qualquer outro — responder pelo usuário protocola no estado errado, e
    // emolumento pago no ONR não volta.
    $resposta = $this->actingAs($user)->get("/app/bens/participante/{$participante->id}");

    $resposta->assertOk()
        ->assertSee('Ampliar a busca', false)
        // Na tela o nome é "serviço de registro de imóveis", sem ONR (12/11/2026).
        ->assertSee('Pesquisa de matrículas por CPF/CNPJ (serviço de registro de imóveis)', false)
        ->assertSee('Nunca feita para este documento', false)
        ->assertSee('Escolha o estado', false);

    // Nenhuma opção do seletor pode vir marcada — nem a UF da ficha (que aqui é SP). A asserção
    // recorta o PRÓPRIO seletor: `selected` aparece em outros pontos do layout, e varrer a
    // página inteira testaria outra coisa.
    $html = (string) $resposta->getContent();
    $seletor = substr($html, (int) strpos($html, 'id="bensPreviaUf"'));
    $seletor = substr($seletor, 0, (int) strpos($seletor, '</select>'));

    expect($seletor)->toContain('value="SP"')
        ->and($seletor)->toContain('value="RJ"')
        ->and($seletor)->not->toContain('selected');
});

it('UF ja pesquisada sai do seletor e vira historico — a previa cobra por estado', function () {
    [$user, $participante] = alvoComResultado([
        'pesquisa_previa_bens' => [
            'status' => 'Positiva',
            'status_consulta' => 'SUCESSO',
            'uf' => 'MS',
            'total_registros' => 18,
            'imoveis' => [],
        ],
    ]);

    $rec = app(\App\Services\Patrimonio\RecomendacoesBusca::class)
        ->paraAlvo($user->id, 'participante', $participante->documento, 'PJ');

    $ufs = collect($rec['previa']['ufs']);

    expect($rec['previa']['nunca_buscada'])->toBeFalse()
        ->and($rec['previa']['historico'])->toHaveCount(1)
        ->and($rec['previa']['historico'][0]['uf'])->toBe('MS')
        ->and($rec['previa']['historico'][0]['registros'])->toBe(18)
        ->and($ufs->firstWhere('uf', 'MS')['ja_buscada'])->toBeTrue()
        ->and($ufs->firstWhere('uf', 'SP')['ja_buscada'])->toBeFalse();

    // Na tela, MS sai do seletor (não se revende o estado já varrido) e aparece nomeado no histórico.
    $this->actingAs($user)->get("/app/bens/participante/{$participante->id}")
        ->assertOk()
        ->assertSee('Já pesquisado:', false)
        ->assertSee('Mato Grosso do Sul', false)
        ->assertDontSee('Nunca feita para este documento', false);
});

it('UF sem emolumento medido nao entra na venda — zero nao e gratis, e desconhecido', function () {
    $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get('pesquisa_previa_bens');
    $precos = $fonte->precosPorUf(['documento' => '19131243000197']);

    $semPreco = collect((array) config('rpa.onr.cobertura_por_uf', []))
        ->filter(fn ($dado) => (float) ($dado['valor'] ?? 0) <= 0)
        ->keys();

    expect($precos)->not->toBeEmpty();

    foreach ($semPreco as $uf) {
        expect($precos)->not->toHaveKey($uf);
    }

    // E o preço de cada UF é o MESMO que o checkout cobraria: uma fórmula só, na fonte.
    foreach (array_slice(array_keys($precos), 0, 3) as $uf) {
        expect($precos[$uf])->toBe($fonte->precoPara(['documento' => '19131243000197', 'uf' => $uf]));
    }
});

it('o painel de consultas aceita ?uf= e ja abre no estado escolhido no dossie', function () {
    $user = User::factory()->create();

    // Sem este prefill, o dossiê recomendava "pesquisar em SP" e o checkout abria pedindo o estado
    // de novo — reescolher errado protocola a pesquisa na UF errada.
    $this->actingAs($user)
        ->followingRedirects()->get('/app/consultas?fonte=pesquisa_previa_bens&documento=19131243000197&uf=SP')
        ->assertOk()
        // `@json` num atributo de aspas simples sai como JSON cru, sem entidades.
        ->assertSee('"imovel":{"uf":"SP"}', false);
});

// ─────────────────────── A rede do alvo no dossiê (2026-08-25)
//
// O dossiê respondia só "o que este documento TEM". A outra metade da pergunta de execução é "com
// QUEM ele se liga" — sócio que responde solidariamente, empresa em que ele está no quadro, pessoa
// que divide a sociedade, telefone e endereço para citação. O que estes testes prendem:
//
// 1. o próprio alvo nunca aparece na sua lista de relacionados;
// 2. segundo grau SEMPRE diz por onde passa — sócio da empresa do alvo não é sócio do alvo;
// 3. a ficha do cadastro se completa com o que a RFB já publicou, e nunca é sobrescrita por ela.

/** Resultado de consulta com ficha cadastral + QSA, que é o que alimenta a rede. */
function resultadoCadastralDoAlvo(User $user, Cliente $cliente, array $dados): ConsultaResultado
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => null,
        'fontes_selecionadas' => array_keys($dados),
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'rede',
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => 'sucesso',
        'consultado_em' => now(),
        'resultado_dados' => $dados,
    ]);
}

it('o dossie lista as pessoas e os contatos ligados ao documento', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $empresa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197',
        'razao_social' => 'ALVO COM REDE LTDA',
    ]);

    resultadoCadastralDoAlvo($user, $empresa, [
        'razao_social' => 'ALVO COM REDE LTDA',
        'situacao_cadastral' => 'ATIVA',
        'telefone_1' => '6733345566',
        'qsa' => [
            ['nome' => 'MARIA DA SILVA', 'tipo' => 'PF', 'cpf_cnpj' => '***456789**', 'qualificacao' => 'Sócio-Administrador'],
            ['nome' => 'JOAO PEREIRA', 'tipo' => 'PF', 'cpf_cnpj' => '***112233**', 'qualificacao' => 'Sócio'],
        ],
    ]);

    $rel = app(\App\Services\Patrimonio\RelacoesDoAlvo::class)->paraAlvo($user->id, '19131243000197');

    // 🔴 A raiz fora da própria lista. `$rede['raiz']` é o DOCUMENTO e o nó tem id `pj_...`:
    // comparar os dois fazia o alvo aparecer como relacionado dele mesmo.
    expect(collect($rel['empresas'])->pluck('documento'))->not->toContain('19131243000197')
        ->and(collect($rel['pessoas'])->pluck('nome')->all())
        ->toEqualCanonicalizing(['MARIA DA SILVA', 'JOAO PEREIRA'])
        ->and(collect($rel['contatos'])->pluck('valor'))->toContain('(67) 3334-5566');

    // Sócio direto não leva "por meio de": ele liga na raiz.
    expect(collect($rel['pessoas'])->pluck('via')->filter())->toBeEmpty();

    $this->actingAs($user)->get("/app/bens/cliente/{$empresa->id}")
        ->assertOk()
        ->assertSee('Rede deste documento', false)
        ->assertSee('Pessoas ligadas a este documento', false)
        ->assertSee('MARIA DA SILVA', false)
        ->assertSee('JOAO PEREIRA', false)
        ->assertSee('Contatos e endereços', false)
        ->assertSee('(67) 3334-5566', false)
        // A ficha do alvo abre o dossiê — antes o leitor voltava a /app/consultas só para
        // conferir situação cadastral do mesmo CNPJ.
        ->assertSee('Ficha cadastral', false);
});

it('segundo grau NUNCA aparece como vinculo direto — a linha diz por onde passa', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $pessoa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PF',
        'documento' => '01540022838',
        'nome' => 'PESSOA INVESTIGADA',
    ]);
    $empresa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197',
        'razao_social' => 'EMPRESA DA PESSOA LTDA',
    ]);

    // A empresa tem DOIS sócios; só um é o alvo. O outro é o segundo grau.
    resultadoCadastralDoAlvo($user, $empresa, [
        'razao_social' => 'EMPRESA DA PESSOA LTDA',
        'qsa' => [
            ['nome' => 'PESSOA INVESTIGADA', 'tipo' => 'PF', 'cpf_cnpj' => '***400228**', 'qualificacao' => 'Sócio-Administrador'],
            ['nome' => 'TERCEIRO NAO INVESTIGADO', 'tipo' => 'PF', 'cpf_cnpj' => '***112233**', 'qualificacao' => 'Sócio'],
        ],
    ]);

    // A empresa entra na rede da PESSOA pelo bem de tipo `empresa` que a consulta societária
    // projeta — o mesmo caminho de produção (`PatrimonioService::persistir`).
    $societaria = resultadoCadastralDoAlvo($user, $pessoa, [
        'participacao_societaria' => [
            'status_consulta' => 'SUCESSO',
            'competencia' => '07/2026',
            'participacoes' => [[
                'cnpj' => '19131243000197',
                'cnpj_basico' => '19131243',
                'razao_social' => 'EMPRESA DA PESSOA LTDA',
                'qualificacao_descricao' => 'Sócio-Administrador',
                'data_entrada' => '16/03/2022',
                'situacao_cadastral' => 'ATIVA',
            ]],
            'encerradas' => [],
        ],
    ]);
    app(PatrimonioService::class)->persistir($societaria);

    $rel = app(\App\Services\Patrimonio\RelacoesDoAlvo::class)->paraAlvo($user->id, '01540022838');

    $empresaLinha = collect($rel['empresas'])->firstWhere('documento', '19131243000197');
    $terceiro = collect($rel['pessoas'])->firstWhere('nome', 'TERCEIRO NAO INVESTIGADO');

    expect($empresaLinha)->not->toBeNull()
        // Vínculo direto: nada de "por meio de".
        ->and($empresaLinha['via'])->toBeNull()
        ->and($empresaLinha['qualificacao'])->toBe('Sócio-Administrador')
        // 🔴 O grafo cola a qualificação no rótulo do nó ("EMPRESA X · Sócio-Administrador")
        // porque no canvas o nó é uma caixa só; aqui ela tem coluna própria.
        ->and($empresaLinha['nome'])->toBe('EMPRESA DA PESSOA LTDA')
        // A linha vira porta para o dossiê do relacionado quando ele é cadastro do usuário.
        ->and($empresaLinha['alvo'])->toBe(['tipo' => 'cliente', 'id' => $empresa->id]);

    // 🔴 O que não pode faltar: o terceiro é sócio da EMPRESA, não da pessoa investigada. Sem esta
    // frase a lista transforma contexto em acusação — e é ela que decide quem entra numa petição.
    expect($terceiro)->not->toBeNull()
        ->and($terceiro['nivel'])->toBe(2)
        ->and($terceiro['via'])->toBe('EMPRESA DA PESSOA LTDA');

    $this->actingAs($user)->get("/app/bens/cliente/{$pessoa->id}")
        ->assertOk()
        ->assertSee('Empresas ligadas a este documento', false)
        ->assertSee('EMPRESA DA PESSOA LTDA', false)
        ->assertSee('por meio de EMPRESA DA PESSOA LTDA', false);
});

it('a ficha do dossie completa o cadastro local com a RFB, sem sobrescrever', function () {
    $base = [
        'itens' => [
            ['label' => 'Porte', 'valor' => 'DEMAIS'],
        ],
        'situacao' => null,
    ];

    $completa = \App\Support\FichaCadastralAlvo::completar($base, [
        'itens' => [
            // Já existe no cadastro local: o que o usuário mantém vence uma versão de cache que
            // pode estar mais velha.
            'Porte' => 'MICRO EMPRESA',
            'Capital social' => 'R$ 5.000,00',
            'CNAE principal' => '8230001 — Organização de feiras',
        ],
        'situacao' => 'ATIVA',
    ]);

    $porLabel = collect($completa['itens'])->pluck('valor', 'label');

    expect($porLabel['Porte'])->toBe('DEMAIS')
        ->and($porLabel['Capital social'])->toBe('R$ 5.000,00')
        ->and($porLabel['CNAE principal'])->toBe('8230001 — Organização de feiras')
        ->and($completa['situacao'])->toBe('ATIVA');
});

it('o dossie nao desenha o botao de consultar cadastro — o JS dele nao carrega ali', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $empresa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197',
        'razao_social' => 'EMPRESA SEM FICHA LTDA',
    ]);

    // 🔴 `data-ficha-consultar-cadastro` é ligado pelo `consulta-fontes.js`, que só carrega no
    // painel de consultas. Sem o gate por `editavel`, o dossiê ganhava um "Consultar cadastro ·
    // GRÁTIS" que não fazia nada ao ser clicado. Mesmo motivo do formulário de IE/IM.
    $this->actingAs($user)->get("/app/bens/cliente/{$empresa->id}")
        ->assertOk()
        ->assertSee('Ficha cadastral', false)
        ->assertDontSee('data-ficha-consultar-cadastro', false)
        ->assertDontSee('data-ficha-inscricoes', false);
});

it('a ficha de uma PESSOA nao diz "sem dados da Receita" quando o perfil de CPF ja sabe', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $pessoa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PF',
        'documento' => '01540022838',
        'nome' => 'PESSOA COM CADASTRO PF',
    ]);

    // O que a `cadastro_pf` paga deixou no perfil durável por CPF.
    app(\App\Services\PrivCpfDataService::class)->lembrarIdentidade('01540022838', [
        'nome' => 'PESSOA COM CADASTRO PF',
        'birthdate' => '1959-04-10',
        'uf' => 'MS',
    ]);

    $this->actingAs($user)->get("/app/bens/cliente/{$pessoa->id}")
        ->assertOk()
        ->assertSee('Nascimento', false)
        ->assertSee('10/04/1959', false)
        // 🔴 A frase que o dossiê não pode exibir tendo o dado em mãos: era o mesmo defeito do
        // lado PJ, com a rede logo abaixo mostrando o que a ficha dizia não ter.
        ->assertDontSee('Cadastro ainda sem dados da Receita para este documento', false);
});

it('separa no dump da RFB a cota do cargo, e a saída segue o papel que acabou', function () {
    // Qualificação 05 (Administrador) e 10 (Diretor) NÃO são sócios: a Receita publica os três na
    // mesma lista, e só a descrição separa. Ver docs/produtos/investigacao/README.md §1.1.
    $bens = collect(app(PatrimonioService::class)->extrair(['participacao_societaria' => [
        'status' => 'Positiva',
        'competencia' => '2026-07',
        'participacoes' => [
            ['cnpj' => '63112970000107', 'razao_social' => 'ADMINISTRADA LTDA',
                'qualificacao' => '05', 'qualificacao_descricao' => 'Administrador', 'data_entrada' => '2024-01-16'],
            ['cnpj' => '19131243000197', 'razao_social' => 'COM COTA LTDA',
                'qualificacao' => '49', 'qualificacao_descricao' => 'Sócio-Administrador', 'data_entrada' => '2022-03-10'],
        ],
        'encerradas' => [
            ['cnpj' => '06970798000180', 'razao_social' => 'SAIU LTDA',
                'qualificacao_descricao' => 'Diretor', 'saida_detectada_em' => '2026-05'],
        ],
    ]]))->keyBy('identificador');

    expect($bens['63112970000107']['vinculo'])->toBe(Bem::VINCULO_ADMINISTRADOR)
        ->and($bens['19131243000197']['vinculo'])->toBe(Bem::VINCULO_SOCIO)
        ->and($bens['06970798000180']['vinculo'])->toBe(Bem::VINCULO_EX_ADMINISTRADOR);
});

/*
|--------------------------------------------------------------------------
| Zona e domínio do imóvel — o que o registro NÃO diz (2026-08-29)
|--------------------------------------------------------------------------
|
| O registro de imóveis matricula a fazenda e o apartamento na mesma serventia, e o contrato do PNB
| não devolve campo de zona. Estes testes prendem as três consequências: a projeção não inventa
| zona, o INCRA pode provar a de UM imóvel pelo cruzamento de matrícula, e quem leu a matrícula
| pode declarar — sem que a declaração se passe por resposta de origem.
*/

it('não inventa zona no imóvel da prévia — nem urbana, nem rural', function () {
    [$user, $participante, $resultado] = alvoComResultado([
        'pesquisa_previa_bens' => [
            'uf' => 'MS',
            'imoveis' => [['matricula' => '11216', 'cns' => '062661', 'cartorio' => 'DOURADOS - 1º RI']],
        ],
    ]);

    app(PatrimonioService::class)->persistir($resultado);

    $bem = BemEncontrado::where('user_id', $user->id)->firstOrFail();
    $cls = $bem->classificacao();

    expect($bem->tipo)->toBe(Bem::TIPO_IMOVEL_MATRICULADO)
        ->and($cls['zona'])->toBeNull()
        ->and($cls['dominio'])->toBeNull()
        ->and($cls['origem'])->toBeNull();

    // E a TELA diz a ausência, em vez de calar — calar faz o leitor assumir urbano.
    $this->actingAs($user)->get("/app/bens/participante/{$participante->id}")
        ->assertOk()
        ->assertSee('Zona não informada')
        ->assertDontSee('Imóvel urbano');
});

it('o INCRA prova a zona do imóvel do ONR quando a matrícula é a mesma', function () {
    // Duas fontes, um só imóvel: a prévia acha a matrícula 500 no CNS 111; o detalhe da parcela
    // aponta a MESMA matrícula naquele cartório. Só aí a zona deixa de ser desconhecida.
    [$user, $participante, $resultado] = alvoComResultado([
        'pesquisa_previa_bens' => [
            'uf' => 'MS',
            'imoveis' => [['matricula' => '500', 'cns' => '111', 'cartorio' => 'DOURADOS - 1º RI']],
        ],
        'sigef_detalhes_parcela' => [
            'codigo_parcela' => 'PARC-1',
            'uf' => 'MS',
            'municipio' => 'Dourados',
            'cartorio' => 'DOURADOS - 1º RI',
            'matricula' => '500',
            'cns' => '111',
        ],
    ]);

    app(PatrimonioService::class)->persistir($resultado);

    $doOnr = BemEncontrado::where('user_id', $user->id)
        ->where('tipo', Bem::TIPO_IMOVEL_MATRICULADO)->firstOrFail();

    expect($doOnr->classificacao()['zona'])->toBe(Bem::ZONA_RURAL)
        // 🔴 O TIPO não muda: ele entra na chave de dedup, e promovê-lo faria a reprocessagem
        // seguinte recriar a linha `imovel_matriculado` e listar o mesmo imóvel duas vezes.
        ->and($doOnr->tipo)->toBe(Bem::TIPO_IMOVEL_MATRICULADO)
        ->and($doOnr->classificacao()['origem'])->toBe('sigef_detalhes_parcela');

    // Reprocessar não duplica nem apaga o carimbo.
    app(PatrimonioService::class)->persistir($resultado->fresh());

    expect(BemEncontrado::where('user_id', $user->id)->where('tipo', Bem::TIPO_IMOVEL_MATRICULADO)->count())->toBe(1)
        ->and($doOnr->fresh()->classificacao()['zona'])->toBe(Bem::ZONA_RURAL);
});

it('grava a classificação que o usuário leu na matrícula, e ela vence a inferência', function () {
    [$user, $participante, $resultado] = alvoComResultado([
        'pesquisa_previa_bens' => [
            'uf' => 'SP',
            'imoveis' => [['matricula' => '900', 'cns' => '222', 'cartorio' => '1º RI']],
        ],
    ]);
    app(PatrimonioService::class)->persistir($resultado);
    $bem = BemEncontrado::where('user_id', $user->id)->firstOrFail();

    // Simula o que o INCRA teria dito, para provar a PRECEDÊNCIA.
    $bem->detalhes = array_merge((array) $bem->detalhes, [
        'zona' => Bem::ZONA_RURAL,
        'zona_origem' => 'sigef_detalhes_parcela',
    ]);
    $bem->save();

    $this->actingAs($user)
        ->postJson("/app/bens/bem/{$bem->id}/classificacao", [
            'zona' => Bem::ZONA_URBANA,
            'dominio' => Bem::DOMINIO_UNIAO,
        ])
        ->assertOk()
        ->assertJsonPath('classificacao.zona', Bem::ZONA_URBANA)
        ->assertJsonPath('classificacao.dominio', Bem::DOMINIO_UNIAO)
        // A origem anda colada no valor: declaração nunca se passa por resposta de base oficial.
        ->assertJsonPath('classificacao.origem', Bem::CLASSIFICACAO_ORIGEM_USUARIO)
        ->assertJsonPath('classificacao.origem_rotulo', 'Informado por você');

    // 🔴 Zona e domínio são eixos SEPARADOS: "urbana" e "União" convivem (terreno de marinha na
    // orla é urbano). Um select de três valores teria apagado um ao gravar o outro.
    expect($bem->fresh()->classificacao()['zona'])->toBe(Bem::ZONA_URBANA)
        ->and($bem->fresh()->classificacao()['dominio'])->toBe(Bem::DOMINIO_UNIAO);

    // Vazio APAGA a declaração e devolve a palavra ao INCRA — errar o clique não vira carimbo eterno.
    $this->actingAs($user)
        ->postJson("/app/bens/bem/{$bem->id}/classificacao", ['zona' => '', 'dominio' => ''])
        ->assertOk()
        ->assertJsonPath('classificacao.zona', Bem::ZONA_RURAL)
        ->assertJsonPath('classificacao.origem', 'sigef_detalhes_parcela');
});

it('a classificação declarada sobrevive a uma nova consulta da mesma fonte', function () {
    // A declaração mora em chave ANINHADA justamente por isto: `persistir()` funde os detalhes que
    // a origem devolve por cima dos existentes, e um campo solto seria apagado no próximo lote.
    [$user, $participante, $resultado] = alvoComResultado([
        'pesquisa_previa_bens' => [
            'uf' => 'SP',
            'imoveis' => [['matricula' => '901', 'cns' => '223', 'cartorio' => '1º RI']],
        ],
    ]);
    app(PatrimonioService::class)->persistir($resultado);
    $bem = BemEncontrado::where('user_id', $user->id)->firstOrFail();

    $this->actingAs($user)->postJson("/app/bens/bem/{$bem->id}/classificacao", ['zona' => Bem::ZONA_RURAL])->assertOk();

    app(PatrimonioService::class)->persistir($resultado->fresh());

    expect($bem->fresh()->classificacao()['zona'])->toBe(Bem::ZONA_RURAL)
        ->and($bem->fresh()->classificacao()['origem'])->toBe(Bem::CLASSIFICACAO_ORIGEM_USUARIO);
});

it('recusa classificar bem de outra conta, valor fora do vocabulário e bem que não é imóvel', function () {
    [$user, $participante, $resultado] = alvoComResultado([
        'inpi_marcas_titular' => [
            'status' => 'Positiva',
            'nada_consta' => false,
            'registros' => [['numero' => '900000001', 'marca' => 'ALVO', 'classe' => '42']],
        ],
    ]);
    app(PatrimonioService::class)->persistir($resultado);
    $marca = BemEncontrado::where('user_id', $user->id)->where('tipo', Bem::TIPO_MARCA)->firstOrFail();

    // Marca não tem zona.
    $this->actingAs($user)
        ->postJson("/app/bens/bem/{$marca->id}/classificacao", ['zona' => Bem::ZONA_RURAL])
        ->assertStatus(422);

    // Vocabulário fechado: string livre não vira rótulo.
    $this->actingAs($user)
        ->postJson("/app/bens/bem/{$marca->id}/classificacao", ['zona' => 'praia'])
        ->assertStatus(422);

    // 🔴 Escopo de conta no WHERE: id de outro usuário é 404, nunca 200.
    $intruso = User::factory()->create(['is_admin' => true]);
    $this->actingAs($intruso)
        ->postJson("/app/bens/bem/{$marca->id}/classificacao", ['zona' => Bem::ZONA_RURAL])
        ->assertNotFound();
});

/**
 * 🔴 HIERARQUIA DO DOSSIÊ (2026-09-05).
 *
 * O que estes três testes travam é a diferença entre uma tela que RESPONDE e uma que despeja: o
 * resumo antes da prova, o campo que distingue no título da linha, e a loja depois do achado. Cada
 * um deles nasceu de uma medição na tela real do CNPJ 14.972.350/0001-24 — 3.424px e 1.627 palavras
 * para dizer "dez glebas da mesma fazenda".
 */
it('o dossie ABRE pela resposta: quantidade, area somada e local, antes de qualquer lista', function () {
    [$user, $participante, $resultado] = alvoComResultado([
        'sigef_parcelas' => [
            'status' => 'Positiva',
            'nada_consta' => false,
            'parcelas' => [
                ['codigo_parcela' => 'p-1', 'nome' => 'Fazenda Rio Corrente - GLEBA A', 'municipio' => 'Itiquira', 'uf' => 'MT', 'area' => 100.5, 'matricula' => '4528 (1 de 12)'],
                ['codigo_parcela' => 'p-2', 'nome' => 'Fazenda Rio Corrente - GLEBA B', 'municipio' => 'Itiquira', 'uf' => 'MT', 'area' => 200.25, 'matricula' => '4528 (2 de 12)'],
            ],
        ],
    ]);
    app(PatrimonioService::class)->persistir($resultado);

    $html = $this->actingAs($user)->get("/app/bens/participante/{$participante->id}")
        ->assertOk()
        // A frase que a tela não dizia: total de bens, área somada e onde.
        ->assertSee('imóveis rurais', false)
        // Duas casas no TOTAL — as quatro do hectare são do registro individual, não da soma.
        ->assertSee('300,75 ha', false)
        ->assertSee('Itiquira/MT', false)
        // O "de 12" da origem é a prova aritmética do truncamento, e sobe para o resumo.
        ->assertSee('de 12 que a origem numera', false)
        ->getContent();

    // O bem individual mantém as quatro casas do INCRA: arredondar o registro divergiria da certidão.
    expect($html)->toContain('200,2500 ha');
});

it('o titulo da linha e o campo que DISTINGUE — matricula repetida sobe para o cabecalho', function () {
    [$user, $participante, $resultado] = alvoComResultado([
        'sigef_parcelas' => [
            'status' => 'Positiva',
            'nada_consta' => false,
            'parcelas' => [
                ['codigo_parcela' => 'p-1', 'nome' => 'Fazenda Rio Corrente - GLEBA A', 'municipio' => 'Itiquira', 'uf' => 'MT', 'area' => 100.5, 'matricula' => '4528 (1 de 12)'],
                ['codigo_parcela' => 'p-2', 'nome' => 'Fazenda Rio Corrente - GLEBA B', 'municipio' => 'Itiquira', 'uf' => 'MT', 'area' => 200.25, 'matricula' => '4528 (2 de 12)'],
            ],
        ],
    ]);
    app(PatrimonioService::class)->persistir($resultado);

    $html = $this->actingAs($user)->get("/app/bens/participante/{$participante->id}")
        ->assertOk()->getContent();

    // A matrícula é a MESMA nas duas linhas: aparece UMA vez, no cabeçalho do grupo, e limpa do
    // ordinal da origem. Antes, "Matrícula 4528 (1 de 12)" e "(2 de 12)" eram dois títulos
    // diferentes para o mesmo registro, e a gleba — o único campo que variava — virava subtítulo.
    // Rótulo e valor agora ocupam células distintas; verifica o texto lido, sem depender da tag.
    $texto = preg_replace('/\s+/u', ' ', strip_tags($html));

    expect(substr_count($texto, 'Matrícula 4528'))->toBe(1)
        ->and($html)->not->toContain('4528 (1 de 12)')
        ->and($html)->not->toContain('4528 (2 de 12)')
        // O prefixo comum também é repetição: sai das linhas e vai para a meta do grupo.
        ->and(substr_count($html, 'Fazenda Rio Corrente'))->toBe(1)
        ->and($html)->toContain('GLEBA A')
        ->and($html)->toContain('GLEBA B');
});

it('a loja fica DEPOIS do achado — e so abre sozinha quando nao ha bem nenhum', function () {
    [$user, $participante, $resultado] = alvoComResultado([
        'sigef_parcelas' => [
            'status' => 'Positiva',
            'nada_consta' => false,
            'parcelas' => [
                ['codigo_parcela' => 'p-1', 'nome' => 'Fazenda Boa Vista', 'municipio' => 'Sorriso', 'uf' => 'MT', 'area' => 100.5],
            ],
        ],
    ]);
    app(PatrimonioService::class)->persistir($resultado);

    $comBem = $this->actingAs($user)->get("/app/bens/participante/{$participante->id}")
        ->assertOk()->getContent();

    // 🔴 Ordem no HTML: o grupo de bens vem ANTES do painel de compra. Com a loja em cima, quem
    // abria o dossiê para ver o que o alvo tem encontrava primeiro uma vitrine de seis itens — e
    // no celular a primeira tela inteira não continha um único bem.
    // A gaveta ABERTA é `<details id="bensAmpliar" ... open>`; casar a tag inteira, e não a lista de
    // classes, mantém o teste vivo quando o estilo mudar.
    $lojaAberta = '/<details[^>]*id="bensAmpliar"[^>]*\bopen\b/';

    expect(strpos($comBem, 'Fazenda Boa Vista'))->toBeLessThan(strpos($comBem, 'id="bensAmpliar"'))
        // Fechada: existe, mas é pedida.
        ->and($comBem)->toContain('id="bensAmpliar"')
        ->and($comBem)->not->toMatch($lojaAberta);

    // Sem NENHUM bem a loja é a única ação da tela, e abre.
    $vazio = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '11222333000181',
        'razao_social' => 'SEM BUSCA',
        'uf' => 'SP',
    ]);

    $semBem = $this->actingAs($user)->get("/app/bens/participante/{$vazio->id}")
        ->assertOk()->getContent();

    expect($semBem)->toMatch($lojaAberta);
});
