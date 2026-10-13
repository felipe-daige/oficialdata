<?php

namespace App\Services\Consultas;

use App\Support\Documento;

/**
 * Os CPFs/CNPJs que as fontes de um resultado NOMEARAM — gente que não é o alvo.
 *
 * 🔴 **É peça única de propósito, e a razão é dinheiro e LGPD, não estética.** Duas telas fazem
 * perguntas diferentes sobre exatamente a mesma lista:
 *
 * 1. o detalhe da consulta pergunta *"esse documento já é gente minha?"* para acender o selo
 *    ({@see ResultadoDetalhePresenter::carregarCruzamento()});
 * 2. o `resolverAlvo` pergunta *"esse documento veio mesmo desta consulta?"* antes de criar um
 *    cadastro com a finalidade que o LOTE declarou.
 *
 * A segunda é um guard de segurança. Se as duas listas divergirem, a porta aceita um documento que
 * a tela nunca ofereceu — e o cadastro nasce carimbado com uma finalidade de LGPD declarada para
 * outra coisa. Por isso a lista mora aqui, e não em cada chamador.
 *
 * ⚠️ **O ALVO do resultado não entra.** Ele não é achado da consulta: é quem foi consultado, já
 * está no cadastro por construção, e incluí-lo faria o selo escrever "seu participante FULANO" ao
 * lado do nome do próprio FULANO.
 */
final class DocumentosNomeados
{
    /**
     * @param  array<string,mixed>  $dados  o `resultado_dados` (jsonb por fonte)
     * @return list<string> documentos normalizados (só dígitos/alfanumérico do CNPJ), sem repetição
     */
    public static function de(array $dados): array
    {
        $docs = [
            // A origem nomeia UMA pessoa: o titular da linha.
            $dados['titular_telefone']['titular_documento'] ?? null,
        ];

        // 🔴 TODOS os candidatos da busca por nome, não um "documento" no singular — `mapearSucesso`
        // da `BuscaCpfPorNomeFonte` devolve `candidatos`, e chave nenhuma chamada `documento`.
        // Homônimo é o caso NORMAL desta fonte: o selo numa das linhas é justamente o que desempata
        // a escolha, e sem os CPFs aqui ele não acendia em nenhuma delas.
        foreach ((array) ($dados['busca_cpf_por_nome']['candidatos'] ?? []) as $candidato) {
            $docs[] = $candidato['cpf'] ?? null;
        }

        foreach ((array) ($dados['titular_email']['candidatos'] ?? []) as $candidato) {
            $docs[] = $candidato['documento'] ?? null;
        }

        foreach ((array) ($dados['investigativa_cpf']['parentes'] ?? []) as $parente) {
            $docs[] = $parente['cpf'] ?? null;
        }

        // A placa nomeia o dono de hoje e, quando diverge (leasing, alienação fiduciária), quem
        // está com o carro. Em fraude à execução o adquirente é PARTE — é gente que se guarda.
        $docs[] = $dados['confirmacao_veicular']['proprietario_documento'] ?? null;
        $docs[] = $dados['confirmacao_veicular']['possuidor_documento'] ?? null;

        return array_values(array_unique(array_filter(array_map(
            fn ($d) => Documento::normalizar((string) ($d ?? '')) ?: null,
            $docs,
        ))));
    }

    /** Este documento foi nomeado por este resultado? Guard de quem cria cadastro a partir dele. */
    public static function contem(array $dados, string $documento): bool
    {
        $doc = Documento::normalizar($documento);

        return $doc !== '' && in_array($doc, self::de($dados), true);
    }

    /**
     * O que a consulta sabe do documento nomeado além do nome: as colunas da ficha e a proveniência.
     *
     * 🔴 **Lido do `resultado_dados`, nunca do corpo do POST** — pela mesma razão da finalidade:
     * o endereço de um terceiro só entra no cadastro se foi a consulta que o devolveu.
     *
     * O endereço da linha telefônica vai para as colunas de endereço mesmo podendo ser antigo:
     * endereço onde a pessoa já morou continua sendo onde citar, oficiar e procurar bem. A
     * `descoberta` registra de onde ele veio, e é ela que separa o indício do cadastral.
     *
     * @return array{colunas: array<string, string>, descoberta: array<string, mixed>}|null
     */
    public static function ficha(array $dados, string $documento): ?array
    {
        $doc = Documento::normalizar($documento);

        if ($doc === '' || $doc === null) {
            return null;
        }

        $telefone = (array) ($dados['titular_telefone'] ?? []);

        if (Documento::normalizar((string) ($telefone['titular_documento'] ?? '')) === $doc) {
            return [
                'colunas' => array_filter([
                    'endereco' => self::texto($telefone['logradouro'] ?? null),
                    'numero' => self::texto($telefone['numero'] ?? null),
                    'complemento' => self::texto($telefone['complemento'] ?? null),
                    'bairro' => self::texto($telefone['bairro'] ?? null),
                    'municipio' => self::texto($telefone['municipio'] ?? null, 100),
                    'uf' => self::uf($telefone['uf'] ?? null),
                    'cep' => self::cep($telefone['cep'] ?? null),
                    'telefone' => self::texto(preg_replace('/\D/', '', (string) ($telefone['telefone'] ?? '')), 20),
                ]),
                'descoberta' => ['fonte' => 'titular_telefone', 'indicio' => self::texto($telefone['telefone'] ?? null)],
            ];
        }

        $veiculo = (array) ($dados['confirmacao_veicular'] ?? []);

        foreach (['proprietario_documento', 'possuidor_documento'] as $campo) {
            if (Documento::normalizar((string) ($veiculo[$campo] ?? '')) === $doc) {
                return [
                    'colunas' => [],
                    'descoberta' => ['fonte' => 'confirmacao_veicular', 'indicio' => self::texto($veiculo['placa'] ?? null)],
                ];
            }
        }

        return null;
    }

    private static function texto(mixed $valor, int $max = 255): ?string
    {
        $limpo = trim((string) ($valor ?? ''));

        return $limpo === '' ? null : mb_substr($limpo, 0, $max);
    }

    private static function uf(mixed $valor): ?string
    {
        $uf = strtoupper(trim((string) ($valor ?? '')));

        return preg_match('/^[A-Z]{2}$/', $uf) ? $uf : null;
    }

    private static function cep(mixed $valor): ?string
    {
        $cep = preg_replace('/\D/', '', (string) ($valor ?? ''));

        return strlen($cep) === 8 ? $cep : null;
    }
}
