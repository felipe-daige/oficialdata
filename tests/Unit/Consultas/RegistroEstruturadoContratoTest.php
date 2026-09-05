<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\ResultadoDetalhePresenter;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Contrato da LINHA DE LISTA do detalhe do resultado.
 *
 * `_registro-estruturado.blade.php` só monta a grade (rótulo em cima, valor embaixo, uma coluna
 * no celular) quando a linha traz ao menos DOIS trechos `Rótulo: valor` separados por ' · '.
 * Linha sem rótulo cai no ramo de texto corrido — foi o que o lote 464 mostrou: a participação
 * societária saiu como um parágrafo único de catorze dados colados dentro do card.
 *
 * O guard vale para QUALQUER fonte: registro com três ou mais dados na mesma linha precisa sair
 * rotulado, senão a tela volta a despejar frase.
 *
 * @param  array<string,mixed>  $dados
 * @return array<int,array<string,mixed>>
 */
function blocosDoResultado(array $dados): array
{
    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 1.0,
        'fontes_selecionadas' => array_keys($dados),
    ]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => null, 'cliente_id' => null, 'status' => 'sucesso',
        'resultado_dados' => $dados,
    ]);

    return app(ResultadoDetalhePresenter::class)->blocos($resultado, array_keys($dados));
}

/** Quantos trechos `Rótulo: valor` a linha tem. */
function camposRotulados(string $linha): int
{
    return count(array_filter(
        preg_split('/\s+·\s+/u', $linha) ?: [],
        fn (string $trecho) => preg_match('/^[^:]{1,60}:\s*.+$/u', $trecho) === 1,
    ));
}

/** Toda linha com 3+ trechos precisa estar rotulada; linha curta pode ser um valor só. */
function conferirLinhasEstruturadas(array $blocos): void
{
    foreach ($blocos as $bloco) {
        foreach (($bloco['listas'] ?? []) as $lista) {
            foreach ($lista['linhas'] as $linha) {
                $trechos = count(preg_split('/\s+·\s+/u', $linha) ?: []);

                if ($trechos < 3) {
                    continue;
                }

                expect(camposRotulados($linha))->toBeGreaterThanOrEqual(
                    2,
                    "Linha sem rótulo em «{$bloco['chave']} / {$lista['titulo']}»: {$linha}",
                );
            }
        }
    }
}

it('participação societária sai rotulada campo a campo', function () {
    conferirLinhasEstruturadas(blocosDoResultado(['participacao_societaria' => [
        'status' => 'Positiva',
        'participacoes' => [[
            'cnpj' => '34555480000179', 'razao_social' => 'FERNANDO & CASSIA LANCHONETE LTDA',
            'qualificacao_descricao' => 'Sócio-Administrador', 'data_entrada' => '2019-08-15',
            'situacao_cadastral' => 'INAPTA', 'matriz_filial' => 'matriz', 'porte' => 'MICRO EMPRESA',
            'natureza_juridica' => 'Sociedade Empresária Limitada', 'capital_social' => 5000,
            'cnae_principal' => '5611-2/03 — Lanchonetes', 'municipio' => 'SAO PAULO', 'uf' => 'SP',
            'socios' => [
                ['nome' => 'CASSIA CRISTINE MARTINS', 'qualificacao' => 'Sócio-Administrador', 'cpf_cnpj' => '***408638**'],
                ['nome' => 'FERNANDO JOAQUIM MARTINS NETO', 'qualificacao' => 'Sócio-Administrador', 'cpf_cnpj' => '***374038**'],
            ],
            'total_socios' => 2, 'detalhada' => true,
        ]],
        'encerradas' => [], 'total_registros' => 1, 'detalhadas' => 1,
    ]]));
});

it('mandado de prisão sai rotulado', function () {
    conferirLinhasEstruturadas(blocosDoResultado(['mandado_prisao' => [
        'status' => 'Positiva',
        'registros' => [[
            'mandado' => '0001234-55.2024.8.26.0000', 'processo' => '1234567-89.2024.8.26.0100',
            'situacao' => 'Vigente', 'tribunal' => 'TJSP', 'especie_prisao' => 'Preventiva',
            'validade_data' => '2030-01-01',
        ]],
    ]]));
});

it('pessoas achadas por nome saem rotuladas', function () {
    conferirLinhasEstruturadas(blocosDoResultado(['busca_cpf_por_nome' => [
        'status' => 'Positiva',
        'candidatos' => [[
            'nome' => 'JOAO DA SILVA', 'cpf_formatado' => '529.982.247-25',
            'nascimento' => '01/01/1980', 'sexo' => 'M',
        ]],
    ]]));
});

it('parentes e telefones da investigativa saem rotulados', function () {
    conferirLinhasEstruturadas(blocosDoResultado(['investigativa_cpf' => [
        'status' => 'Positiva',
        'parentes' => [['nome' => 'ANDRE DEVECCHI', 'cpf' => '00485656108', 'parentesco' => 'FILHA(O)']],
        'telefones' => [['numero' => '6733334444', 'tipo' => 'comercial', 'operadora' => 'VIVO']],
    ]]));
});
