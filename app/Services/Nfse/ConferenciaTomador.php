<?php

namespace App\Services\Nfse;

use App\Services\Consultas\Providers\MinhaReceitaProvider;
use App\Support\Documento;

/**
 * Confere o tomador da nota na Receita antes de emitir (grátis, minhareceita).
 *
 * Nasceu do caso da nota nº 1 (08/12/2026): o cliente pagou com o CNPJ de uma filial baixada desde
 * 2007, e nota para estabelecimento extinto não serve para o financeiro dele. Quando a filial não
 * está ativa, sugere a matriz (raiz + 0001), que é para onde a nota acabou indo.
 *
 * CPF não tem consulta pública gratuita: só confere os dígitos.
 */
class ConferenciaTomador
{
    public function __construct(private MinhaReceitaProvider $receita) {}

    /**
     * @return array{documento: string, tipo: ?string, valido: bool, razao_social: ?string, situacao: ?string,
     *               ativa: ?bool, endereco: ?array<string, ?string>, matriz_sugerida: ?string, aviso: ?string}
     */
    public function conferir(string $documento): array
    {
        $doc = Documento::normalizar($documento);
        $base = [
            'documento' => $doc,
            'tipo' => Documento::ehCnpj($doc) ? 'cnpj' : (Documento::ehCpf($doc) ? 'cpf' : null),
            'valido' => Documento::valido($doc),
            'razao_social' => null,
            'situacao' => null,
            'ativa' => null,
            'endereco' => null,
            'matriz_sugerida' => null,
            'aviso' => null,
        ];

        if (! $base['valido']) {
            return ['aviso' => 'CPF ou CNPJ inválido.'] + $base;
        }

        if ($base['tipo'] !== 'cnpj') {
            return $base;
        }

        $resposta = $this->receita->consultar('cadastro', ['cnpj' => $doc, 'reserva' => false]);

        if ($resposta->status !== 'sucesso') {
            return ['aviso' => 'Não deu para conferir na Receita agora. Confira o CNPJ antes de emitir.'] + $base;
        }

        $raw = $resposta->raw;
        $situacao = $raw['descricao_situacao_cadastral'] ?? null;
        $ativa = $situacao === null ? null : mb_strtoupper((string) $situacao) === 'ATIVA';
        $filial = substr($doc, 8, 4) !== '0001';
        $matriz = $ativa === false && $filial ? self::matrizDe($doc) : null;

        return [
            'razao_social' => $raw['razao_social'] ?? null,
            'situacao' => $situacao,
            'ativa' => $ativa,
            'endereco' => [
                'logradouro' => trim(($raw['descricao_tipo_de_logradouro'] ?? '').' '.($raw['logradouro'] ?? '')) ?: null,
                'numero' => $raw['numero'] ?? null,
                'complemento' => $raw['complemento'] ?? null,
                'bairro' => $raw['bairro'] ?? null,
                'cep' => $raw['cep'] ?? null,
                'municipio' => $raw['municipio'] ?? null,
                'uf' => $raw['uf'] ?? null,
            ],
            'matriz_sugerida' => $matriz,
            'aviso' => $ativa === false
                ? 'CNPJ '.mb_strtolower((string) $situacao).' na Receita: a nota não serve para o cliente.'
                    .($matriz ? ' Sugestão: emitir para a matriz.' : '')
                : null,
        ] + $base;
    }

    /** CNPJ da matriz (raiz + 0001) com os dígitos verificadores. */
    public static function matrizDe(string $cnpj): string
    {
        $base = substr(Documento::normalizar($cnpj), 0, 8).'0001';
        foreach ([[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]] as $pesos) {
            $soma = 0;
            foreach ($pesos as $i => $peso) {
                $soma += (int) $base[$i] * $peso;
            }
            $resto = $soma % 11;
            $base .= $resto < 2 ? '0' : (string) (11 - $resto);
        }

        return $base;
    }
}
