<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\ResultadoDetalhePresenter;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Card da participação societária (dump da RFB), conferido em PDF renderizado em 2026-08-20.
 *
 * A fonte vendia desde a estreia caindo no renderizador genérico `blocoConsultaPublica`, que monta
 * UMA linha por registro concatenando só as chaves presentes no seu mapa de rótulos e **descarta o
 * resto sem avisar**. Medido no lote 347: a linha saía com `Qualificação: 49` — o código cru — e o
 * `qualificacao_descricao: "Sócio-Administrador"`, gravado ao lado, ia para o lixo junto com nome
 * fantasia, situação cadastral, porte, capital, CNAE e quadro societário. O cliente pagava a
 * consulta e via a empresa sem saber sequer se ela está ativa.
 *
 * @param  array<string,mixed>  $payload
 */
function cardParticipacaoSocietaria(array $payload): array
{
    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 1.0,
        'fontes_selecionadas' => ['participacao_societaria'],
    ]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => null, 'cliente_id' => null, 'status' => 'sucesso',
        'resultado_dados' => ['participacao_societaria' => $payload],
    ]);

    $blocos = app(ResultadoDetalhePresenter::class)->blocos($resultado, ['participacao_societaria']);

    return collect($blocos)->firstWhere('chave', 'participacao_societaria') ?? [];
}

/** @return array<string,mixed> */
function empresaAchada(array $sobrepor = []): array
{
    return array_merge([
        'cnpj_basico' => '63112970',
        'cnpj' => '63112970000107',
        'qualificacao' => '49',
        'qualificacao_descricao' => 'Sócio-Administrador',
        'data_entrada' => '2025-10-09',
        'razao_social' => 'F. D. D. SERVICOS LTDA',
        'nome_fantasia' => 'AIVRA',
        'situacao_cadastral' => 'ATIVA',
        'natureza_juridica' => 'Sociedade Empresária Limitada',
        'porte' => 'MICRO EMPRESA',
        'capital_social' => 1000,
        'data_inicio_atividade' => '2025-10-09',
        'matriz_filial' => 'matriz',
        'cnae_principal' => '6203-1/00 — Desenvolvimento e licenciamento de programas de computador',
        'uf' => 'MS',
        'municipio' => 'DOURADOS',
        'endereco' => 'AVENIDA MARCELINO PIRES, 6385, SALA 7 — VILA SAO FRANCISCO, DOURADOS/MS, CEP 79833-001',
        'socios' => [
            ['nome' => 'FELIPE DEVECCHI DAIGE', 'cpf_cnpj' => '***036521**', 'qualificacao' => 'Sócio-Administrador'],
        ],
        'total_socios' => 1,
        'detalhada' => true,
    ], $sobrepor);
}

/** @return array<string,mixed> */
function payloadPositivo(array $sobrepor = []): array
{
    return array_merge([
        'status' => 'Positiva',
        'nada_consta' => false,
        'total_registros' => 1,
        'total_ativas' => 1,
        'total_encerradas' => 0,
        'competencia' => '2026-07',
        'confianca' => 'INDICIO',
        'participacoes' => [empresaAchada()],
        'encerradas' => [],
        'detalhadas' => 1,
        'mensagem' => '1 participação(ões) no quadro atual (competência 2026-07).',
    ], $sobrepor);
}

function linhasDaLista(array $card, string $titulo): array
{
    return collect($card['listas'] ?? [])->firstWhere('titulo', $titulo)['linhas'] ?? [];
}

test('a qualificação sai por extenso, não como o código cru da Receita', function () {
    $linha = linhasDaLista(cardParticipacaoSocietaria(payloadPositivo()), 'Participações ativas')[0] ?? '';

    expect($linha)->toContain('Sócio-Administrador')
        ->and($linha)->not->toContain('Qualificação: 49')
        // A data de entrada vem colada no vínculo — "sócio desde quando" é uma informação só.
        ->and($linha)->toContain('desde 09/10/2025');
});

test('o código cru aparece quando a descrição não veio — esconder o vínculo é pior', function () {
    $payload = payloadPositivo(['participacoes' => [empresaAchada(['qualificacao_descricao' => null])]]);
    $linha = linhasDaLista(cardParticipacaoSocietaria($payload), 'Participações ativas')[0] ?? '';

    expect($linha)->toContain('Qualificação 49');
});

test('a linha da empresa carrega a ficha inteira que a consulta trouxe', function () {
    $linha = linhasDaLista(cardParticipacaoSocietaria(payloadPositivo()), 'Participações ativas')[0] ?? '';

    // 🔴 Rotulada campo a campo: é o que faz `_registro-estruturado` montar a grade em vez de
    // despejar um parágrafo de catorze dados dentro do card (lote 464).
    expect($linha)->toContain('Empresa: F. D. D. SERVICOS LTDA (AIVRA)')
        ->and($linha)->toContain('CNPJ: 63.112.970/0001-07')
        ->and($linha)->toContain('Situação cadastral: ATIVA')
        // Caixa baixa vinda da minhareceita lia como erro de digitação ao lado de "ATIVA".
        ->and($linha)->toContain('Estabelecimento: Matriz')
        ->and($linha)->toContain('Porte: MICRO EMPRESA')
        ->and($linha)->toContain('Capital social: R$')
        ->and($linha)->toContain('CNAE principal: 6203-1/00')
        ->and($linha)->toContain('DOURADOS/MS');
});

test('a linha rotulada tem campos suficientes para virar grade na tela', function () {
    $linha = linhasDaLista(cardParticipacaoSocietaria(payloadPositivo()), 'Participações ativas')[0] ?? '';

    // O partial só monta a grade com DOIS ou mais trechos `Rótulo: valor` separados por ' · '.
    $rotulados = array_filter(
        preg_split('/\s+·\s+/u', $linha) ?: [],
        fn (string $trecho) => preg_match('/^[^:]{1,60}:\s*.+$/u', $trecho) === 1,
    );

    expect(count($rotulados))->toBeGreaterThanOrEqual(2);
});

test('o quadro societário vira lista própria — um sócio por linha', function () {
    $linhas = linhasDaLista(cardParticipacaoSocietaria(payloadPositivo()), 'Quadro societário das empresas');

    expect($linhas)->toHaveCount(1)
        ->and($linhas[0])->toContain('Sócio: FELIPE DEVECCHI DAIGE')
        ->and($linhas[0])->toContain('Empresa: F. D. D. SERVICOS LTDA')
        ->and($linhas[0])->toContain('Qualificação: Sócio-Administrador')
        ->and($linhas[0])->toContain('CPF/CNPJ: ***036521**');
});

test('quadro cortado pelo teto declara o tamanho real, em vez de passar por completo', function () {
    $payload = payloadPositivo(['participacoes' => [empresaAchada([
        'socios' => [['nome' => 'FELIPE DEVECCHI DAIGE', 'qualificacao' => 'Sócio-Administrador']],
        'total_socios' => 9,
    ])]]);

    expect(linhasDaLista(cardParticipacaoSocietaria($payload), 'Quadro societário das empresas')[0] ?? '')
        ->toContain('Quadro societário: mostrando 1 de 9');
});

test('a participação encerrada sai em lista separada, com a competência do diff', function () {
    $payload = payloadPositivo([
        'total_encerradas' => 1,
        'encerradas' => [empresaAchada([
            'cnpj' => '19131243000197',
            'razao_social' => 'EMPRESA QUE SAIU LTDA',
            'nome_fantasia' => null,
            'saida_detectada_em' => '2026-05',
        ])],
    ]);

    $card = cardParticipacaoSocietaria($payload);

    expect(linhasDaLista($card, 'Participações encerradas')[0] ?? '')
        ->toContain('Saída detectada: 05/2026')
        // Patrimônio de hoje não se mistura com história: a ativa segue na sua própria lista.
        ->and(linhasDaLista($card, 'Participações ativas'))->toHaveCount(1);
});

test('o card não recebe badge — achar a empresa do alvo não é irregularidade', function () {
    $card = cardParticipacaoSocietaria(payloadPositivo());

    // 🔴 `CertidaoBadge` lê `status: "Positiva"` como dívida: o que o cliente pagou para descobrir
    // sairia carimbado "Irregular" em vermelho. Mesmo motivo do `bcb_valores_receber`.
    expect($card['badge'] ?? null)->toBeNull();
});

test('o card entregue usa acento teal mesmo sem badge ou status_consulta', function () {
    $card = cardParticipacaoSocietaria(payloadPositivo());

    $html = view('autenticado.consulta.partials.detalhe-blocos', [
        'blocos' => [$card],
        'resumo' => null,
        'certidoes' => [],
        'cabecalho' => [],
    ])->render();

    expect($card['badge'] ?? null)->toBeNull()
        ->and($card['status_consulta'] ?? null)->toBeNull()
        ->and($html)->toContain('border-left: 3px solid #0f766e');
});

test('o acento não pinta indisponibilidade como entrega nem espera como falha', function () {
    $render = function (string $status): string {
        $card = cardParticipacaoSocietaria(payloadPositivo());
        $card['status_consulta'] = $status;

        return view('autenticado.consulta.partials.detalhe-blocos', [
            'blocos' => [$card], 'resumo' => null, 'certidoes' => [], 'cabecalho' => [],
        ])->render();
    };

    expect($render('INDISPONIVEL'))->toContain('border-left: 3px solid #9ca3af')
        ->and($render('EM_EMISSAO'))->toContain('border-left: 3px solid #d97706');
});

test('o card declara competência, confiança e o corte de fichas', function () {
    $card = cardParticipacaoSocietaria(payloadPositivo([
        'total_registros' => 3, 'detalhadas' => 1,
        'participacoes' => [empresaAchada(), empresaAchada(['cnpj' => '19131243000197', 'detalhada' => false])],
    ]));

    $itens = collect($card['itens'] ?? [])->pluck('valor', 'label');

    expect($itens['Competência da base (Receita Federal)'] ?? null)->toBe('07/2026')
        ->and($itens['Grau de confiança'] ?? '')->toContain('Indício')
        // Só aparece quando FALTA ficha; dizer "1 de 1" em toda consulta seria ruído.
        ->and($itens['Empresas com ficha completa'] ?? null)->toBe('1 de 2')
        ->and($card['nota'] ?? '')->toContain('INDÍCIO')
        ->and($card['nota'] ?? '')->toContain('junta comercial');
});

test('sem corte de ficha, a linha do corte não aparece', function () {
    $itens = collect(cardParticipacaoSocietaria(payloadPositivo())['itens'] ?? [])->pluck('valor', 'label');

    expect($itens->has('Empresas com ficha completa'))->toBeFalse();
});

/**
 * Chip da fita (coluna "Fontes" do lote). A fonte não fala o vocabulário `status_consulta` da
 * InfoSimples, então caía no `default` do strip e saía CINZA CLARO (#9ca3af) — a cor de "não sei se
 * rodou". Uma consulta paga, concluída e com empresa achada aparecia igual a uma que nunca
 * aconteceu.
 */
function chipParticipacao(array $payload): array
{
    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 1.0,
        'fontes_selecionadas' => ['participacao_societaria'],
    ]);
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => null, 'cliente_id' => null, 'status' => 'sucesso',
        'resultado_dados' => ['participacao_societaria' => $payload],
    ]);

    $strip = app(ResultadoDetalhePresenter::class)->certidoes($resultado, ['participacao_societaria']);

    return collect($strip)->firstWhere('chave', 'participacao_societaria') ?? [];
}

test('o chip fica verde no achado e âmbar na ausência — nunca no cinza de "não rodou"', function () {
    $achou = chipParticipacao(payloadPositivo());
    $vazio = chipParticipacao(payloadPositivo([
        'status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0,
        'total_ativas' => 0, 'participacoes' => [], 'detalhadas' => 0,
    ]));

    expect($achou['hex'])->toBe('#047857')
        ->and($achou['label'])->toBe('1 participação')
        // Ausência é âmbar, nunca vermelho: não ter empresa não é irregularidade de ninguém.
        ->and($vazio['hex'])->toBe('#b45309')
        ->and($vazio['label'])->toBe('Nenhuma participação')
        ->and($achou['sigla'])->toBe('SOCIET-RFB')
        // Fonte de dado não afirma regularidade: fica fora da contagem de risco.
        ->and($achou['estado'])->toBe('neutro');
});
