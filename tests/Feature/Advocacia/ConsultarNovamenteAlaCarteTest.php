<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\User;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * "Consultar novamente" no lote À LA CARTE abre a TELA de consulta já preenchida (2026-10-14).
 *
 * O modal anterior refazia TODAS as fontes, em todos os alvos, a preço cheio e com os parâmetros
 * congelados. No lote 930 isso significava pagar R$ 4,90 para repetir a consulta em MS — a UF
 * errada — sem poder corrigir o lugar nem desmarcar as fontes que já tinham dado certo. E o uso
 * real é outro: de 68 voltas ao mesmo alvo em 45 dias, 34 foram para fontes DIFERENTES.
 *
 * Agora o botão leva à tela com os mesmos alvos e fontes marcados e os dados do lote como
 * sugestão editável. Quem decide o que roda, o preço e o lugar é a tela — a mesma de toda
 * consulta. O lote de PLANO (legado) segue com o modal da escada.
 */

/**
 * Liga os gates que fazem `chavesDisponiveis()` devolver as fontes pagas — o container de teste
 * neutraliza os toggles de produção.
 *
 * @param  list<string>  $publicas  chaves a liberar em `fontes_publicas_liberadas`
 * @param  list<string>  $pf  chaves a liberar para alvo PF
 */
function ligarFontesPagas(array $publicas = [], array $pf = []): void
{
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok-teste');
    config()->set('advocacia.preco_fonte_default', 1.00);
    if ($publicas !== []) {
        config()->set('advocacia.fontes_publicas_liberadas', array_values(array_unique(array_merge(
            (array) config('advocacia.fontes_publicas_liberadas', []), $publicas,
        ))));
    }
    if ($pf !== []) {
        config()->set('advocacia.fontes_pf_liberadas', array_values(array_unique(array_merge(
            (array) config('advocacia.fontes_pf_liberadas', []), $pf,
        ))));
    }
}

/**
 * @param  array<string, mixed>  $contexto  `_alvo_contexto` gravado no resultado
 * @param  array<string, mixed>  $dados  demais blocos do resultado (ex.: `endereco` da Receita)
 * @return array{0: ConsultaLote, 1: Participante, 2: User}
 */
function montarLoteFontes(array $fontes, string $documento = '19131243000197', array $contexto = [], array $dados = []): array
{
    $user = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => $documento, 'razao_social' => 'PART', 'uf' => 'SP',
        'municipio' => 'SAO PAULO',
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null,
        'fontes_selecionadas' => $fontes,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => count($fontes), 'tab_id' => 't',
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'user_id' => $user->id,
        'status' => 'sucesso',
        'consultado_em' => now(),
        'resultado_dados' => array_filter([
            'razao_social' => 'PART',
            '_alvo_contexto' => $contexto ?: null,
        ]) + $dados,
    ]);

    return [$lote, $participante, $user];
}

/** Abre a tela do lote e devolve o array `reconsultaTudo` que o botão consome. */
function reconsultaTudoDoLote(User $user, ConsultaLote $lote): ?array
{
    $capturado = null;
    test()->actingAs($user)->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertViewHas('reconsultaTudo', function ($r) use (&$capturado) {
            $capturado = $r;

            return true;
        });

    return $capturado;
}

/** Segue o link do botão e devolve o `prefill` que a tela de consulta recebeu. */
function prefillDaReconsulta(User $user, array $reconsulta): array
{
    $capturado = null;
    test()->actingAs($user)->get($reconsulta['url'])
        ->assertOk()
        ->assertViewHas('prefill', function ($p) use (&$capturado) {
            $capturado = $p;

            return true;
        });

    return $capturado;
}

it('lote à la carte leva o "Consultar novamente" para a TELA, com alvos, fontes e o lote de origem', function () {
    ligarFontesPagas();
    [$lote, $p, $user] = montarLoteFontes(['cnd_federal', 'crf_fgts']);

    $r = reconsultaTudoDoLote($user, $lote);

    expect($r['modo'])->toBe('tela')
        ->and($r['fontes'])->toBe(['cnd_federal', 'crf_fgts'])
        ->and($r['participante_ids'])->toBe([$p->id])
        // Sem preço na tela do lote: quem cota é a tela de consulta, com o que o usuário marcar.
        ->and($r)->not->toHaveKey('custo_total_reais');
    expect(urldecode($r['url']))->toContain('fonte=cnd_federal,crf_fgts')
        ->toContain('alvo=participante:'.$p->id)
        ->toContain('reconsulta='.$lote->id);

    // Link para a tela, não modal. Pelo href: o rótulo é quebrado em spans no celular.
    test()->actingAs($user)->get("/app/consulta/lote/{$lote->id}")
        ->assertSee('reconsulta='.$lote->id, false)
        ->assertDontSee("modal-reconsulta-{$lote->id}");
});

it('fonte pausada continua no link: quem trava a venda é a tela, não a oferta', function () {
    // A oferta não chama a matriz de aplicabilidade no render da página do lote. A tela de
    // consulta desabilita o card da fonte parada e não a marca (`cb.disabled`).
    ligarFontesPagas();
    config()->set('consultas.fontes_pausadas', ['cnd_federal']);
    [$lote, , $user] = montarLoteFontes(['cnd_federal']);

    $r = reconsultaTudoDoLote($user, $lote);

    expect($r['modo'])->toBe('tela')
        ->and(urldecode($r['url']))->toContain('fonte=cnd_federal');
});

it('a tela abre com a identidade PF do lote, sem re-pedir ao usuário', function () {
    ligarFontesPagas(['certidao_stj'], ['certidao_stj']);
    [$lote, $p, $user] = montarLoteFontes(
        ['certidao_stj'],
        '11144477735',
        ['documento' => '11144477735', 'tipo_pessoa' => 'PF', 'nome' => 'FULANO DE TAL',
            'birthdate' => '1980-05-02', 'nome_mae' => 'MARIA DE TAL'],
    );

    $prefill = prefillDaReconsulta($user, reconsultaTudoDoLote($user, $lote));

    expect($prefill['reconsulta']['lote_id'])->toBe($lote->id);
    expect($prefill['alvos'])->toHaveCount(1);
    expect($prefill['alvos'][0]['id'])->toBe($p->id);
    expect($prefill['alvos'][0]['dadosPf'])->toMatchArray([
        'nome' => 'FULANO DE TAL', 'birthdate' => '1980-05-02', 'nome_mae' => 'MARIA DE TAL',
    ]);
});

it('alvo PJ leva o requisito do contexto (ano) — sem ele a fonte voltaria pedindo o campo', function () {
    ligarFontesPagas(['ibama_autuacoes']);
    [$lote, , $user] = montarLoteFontes(
        ['ibama_autuacoes'],
        '19131243000197',
        ['documento' => '19131243000197', 'tipo_pessoa' => 'PJ', 'ano' => '2025', 'nome' => 'PART'],
    );

    $prefill = prefillDaReconsulta($user, reconsultaTudoDoLote($user, $lote));

    expect($prefill['alvos'][0]['dadosPf'])->toMatchArray(['ano' => '2025'])
        // A razão social não vira campo do card de PJ.
        ->and($prefill['alvos'][0]['dadosPf'])->not->toHaveKey('nome');
});

it('🔴 lote só com fontes do domicílio fiscal volta para a SEDE, não para o lugar errado (lote 930)', function () {
    // SINTEGRA e CND Estadual valem para o domicílio fiscal da empresa. No lote 930 o campo de UF
    // veio vazio, a CND Municipal exigiu município e entrou a cidade da empresa do PRÓPRIO usuário
    // (MS/Dourados) num CNPJ de Itajaí/SC. Repetir isso na reconsulta seria um laço de erro.
    ligarFontesPagas();
    [$lote, , $user] = montarLoteFontes(
        ['cnd_estadual', 'sintegra'],
        '26427482000154',
        ['documento' => '26427482000154', 'tipo_pessoa' => 'PJ', 'uf' => 'MS', 'municipio' => 'Dourados'],
        ['endereco' => ['uf' => 'SC', 'municipio' => 'ITAJAI']],
    );

    $prefill = prefillDaReconsulta($user, reconsultaTudoDoLote($user, $lote));

    expect($prefill['alvos'][0]['dadosPf'])->not->toHaveKey('uf')
        ->and($prefill['alvos'][0]['dadosPf'])->not->toHaveKey('municipio');
});

it('🔴 fonte descartada por cobertura ou dado volta no link — o lugar novo pode cobri-la (lote 930→947)', function () {
    // Em Dourados/MS a CND Municipal saiu de `fontes_selecionadas` por falta de cobertura e ficou
    // só em `_fontes_excluidas`. A reconsulta voltou para a sede (Itajaí/SC, coberta), mas sem a
    // fonte: o 947 rodou sem CND Municipal. Quem decide se ela roda agora é a tela.
    ligarFontesPagas();
    [$lote, , $user] = montarLoteFontes(
        ['cnd_estadual', 'sintegra'],
        '26427482000154',
        ['documento' => '26427482000154', 'tipo_pessoa' => 'PJ', 'uf' => 'MS', 'municipio' => 'Dourados'],
        [
            'endereco' => ['uf' => 'SC', 'municipio' => 'ITAJAI'],
            '_fontes_excluidas' => [
                'cnd_municipal' => ['motivo' => 'fora_de_cobertura', 'detalhe' => 'Dourados/MS', 'campos' => []],
                'certidao_tjsp' => ['motivo' => 'falta_dado', 'detalhe' => 'falta UF', 'campos' => ['uf']],
                // Fonte só de PF num CNPJ não vira aplicável em lugar nenhum: não volta.
                'cadastro_pf' => ['motivo' => 'incompativel_tipo', 'detalhe' => 'só CPF', 'campos' => []],
            ],
        ],
    );

    $r = reconsultaTudoDoLote($user, $lote);

    expect($r['fontes'])->toBe(['cnd_estadual', 'sintegra', 'certidao_tjsp', 'cnd_municipal'])
        ->and(urldecode($r['url']))->toContain('fonte=cnd_estadual,sintegra,certidao_tjsp,cnd_municipal');
});

it('lugar escolhido para TRIBUNAL volta como estava — e UF e município viajam juntos', function () {
    // Certidão do TJSP para empresa de outro estado é escolha deliberada (846/847 em produção).
    // O modal anterior mandava a UF sem o município: sairia em "SP + ITAJAI", lugar nenhum.
    ligarFontesPagas();
    [$lote, , $user] = montarLoteFontes(
        ['certidao_tjsp', 'cnd_estadual'],
        '26427482000154',
        ['documento' => '26427482000154', 'tipo_pessoa' => 'PJ', 'uf' => 'SP', 'municipio' => 'Campinas'],
        ['endereco' => ['uf' => 'SC', 'municipio' => 'ITAJAI']],
    );

    $prefill = prefillDaReconsulta($user, reconsultaTudoDoLote($user, $lote));

    expect($prefill['alvos'][0]['dadosPf'])->toMatchArray(['uf' => 'SP', 'municipio' => 'Campinas']);
});

it('lugar igual à sede da Receita não volta como escolha — a tela sugere a sede de novo', function () {
    ligarFontesPagas();
    [$lote, , $user] = montarLoteFontes(
        ['cnd_estadual'],
        '26427482000154',
        ['documento' => '26427482000154', 'tipo_pessoa' => 'PJ', 'uf' => 'SC', 'municipio' => 'ITAJAI'],
        ['endereco' => ['uf' => 'SC', 'municipio' => 'ITAJAI']],
    );

    $prefill = prefillDaReconsulta($user, reconsultaTudoDoLote($user, $lote));

    expect($prefill['alvos'][0]['dadosPf'])->not->toHaveKey('uf')
        ->and($prefill['alvos'][0]['dadosPf'])->not->toHaveKey('municipio')
        // O cadastro vai no alvo, que é de onde a tela pré-preenche "Onde consultar".
        ->and($prefill['alvos'][0]['uf'])->toBe('SP')
        ->and($prefill['alvos'][0]['municipio'])->toBe('SAO PAULO');
});

it('lote de outra conta não preenche nada', function () {
    ligarFontesPagas(['ibama_autuacoes']);
    [$loteAlheio] = montarLoteFontes(
        ['ibama_autuacoes'],
        '19131243000197',
        ['documento' => '19131243000197', 'tipo_pessoa' => 'PJ', 'ano' => '2025'],
    );
    [, $p, $user] = montarLoteFontes(['ibama_autuacoes']);

    $prefill = prefillDaReconsulta($user, [
        'url' => "/app/consultas?fonte=ibama_autuacoes&alvo=participante:{$p->id}&reconsulta={$loteAlheio->id}",
    ]);

    expect($prefill['reconsulta'])->toBeNull()
        ->and($prefill['alvos'][0]['dadosPf'])->toBe([]);
});

it('credencial no contexto nunca chega à tela', function () {
    ligarFontesPagas(['ibama_autuacoes']);
    [$lote, , $user] = montarLoteFontes(
        ['ibama_autuacoes'],
        '19131243000197',
        ['documento' => '19131243000197', 'tipo_pessoa' => 'PJ', 'ano' => '2025',
            'senha' => 'sup3r-secreta', 'login_cpf' => '11144477735', 'login_senha' => 'outra-senha'],
    );

    $serializado = json_encode(prefillDaReconsulta($user, reconsultaTudoDoLote($user, $lote)));

    expect($serializado)->not->toContain('sup3r-secreta')
        ->and($serializado)->not->toContain('outra-senha')
        ->and($serializado)->not->toContain('11144477735');
});

it('lote de PLANO segue no modo plano, com a escada intacta', function () {
    ligarFontesPagas();
    $user = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'PART', 'uf' => 'SP',
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => MonitoramentoPlano::porCodigo('compliance')->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 5, 'tab_id' => 't',
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $participante->id,
        'user_id' => $user->id, 'status' => 'sucesso', 'consultado_em' => now(),
        'resultado_dados' => ['razao_social' => 'PART'],
    ]);

    $r = reconsultaTudoDoLote($user, $lote);

    expect($r['modo'])->toBe('plano');
    expect($r['planos'])->not->toBeEmpty();
    expect($r)->not->toHaveKey('fontes');
});
