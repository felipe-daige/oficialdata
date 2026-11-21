<?php

namespace App\Support\Monitoramento;

use App\Services\Consultas\Contracts\Fonte;

/**
 * Que documento (CPF = PF, CNPJ = PJ) uma fonte devolve na busca POR DOCUMENTO.
 *
 * `aceitaPessoa()` diz o que a fonte recebe; não diz o que a origem devolve. No e-SAJ de 1º grau
 * do TJCE o formulário aceita CPF e responde vazio para pessoa física com processo (medido em
 * 13/11/2026), enquanto o PJe de 1º grau do mesmo tribunal devolve. A janela de cobertura
 * agrupa por sistema ("e-SAJ 1ª e 2ª"), então sem esta ressalva o selo prometia CPF onde ele
 * não volta.
 *
 * Só tira o que foi MEDIDO como falha (`varredura_judicial.fontes.{chave}.pessoas_sem_retorno`).
 * `pessoas` da varredura é o que está PROVADO; tipo ainda não provado não é falha e não vira
 * ressalva.
 */
final class PessoasPorDocumento
{
    /** @return list<string> PF/PJ */
    public static function da(Fonte $fonte): array
    {
        $semRetorno = array_map('strtoupper', (array) config('varredura_judicial.fontes.'.$fonte->chave().'.pessoas_sem_retorno', []));

        return array_values(array_diff(array_map('strtoupper', $fonte->aceitaPessoa()), $semRetorno));
    }

    /**
     * Ressalva do selo de um sistema: "1ª só CNPJ" para o grau que atende menos documentos que o
     * tribunal inteiro. Nula quando todo grau do selo atende o mesmo que o tribunal.
     *
     * @param  array<int, list<string>>  $porGrau  grau => PF/PJ devolvidos por este sistema
     * @param  list<string>  $doTribunal  PF/PJ que o tribunal atende somando todos os sistemas
     */
    public static function nota(array $porGrau, array $doTribunal): ?string
    {
        ksort($porGrau);
        $partes = [];

        foreach ($porGrau as $grau => $pessoas) {
            $pessoas = array_values(array_unique($pessoas));
            if ($pessoas === [] || array_diff($doTribunal, $pessoas) === []) {
                continue;
            }

            sort($pessoas);
            $partes[] = $grau.'ª só '.implode(' / ', array_map(fn (string $t) => $t === 'PF' ? 'CPF' : 'CNPJ', $pessoas));
        }

        return $partes === [] ? null : implode(' · ', $partes);
    }
}
