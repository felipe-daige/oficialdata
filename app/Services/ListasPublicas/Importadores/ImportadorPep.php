<?php

namespace App\Services\ListasPublicas\Importadores;

use RuntimeException;
use ZipArchive;

/**
 * Pessoas Expostas Politicamente, do Portal da Transparência (CGU): um zip por mês com
 * `{AAAAMM}_PEP.csv`, separado por `;`, em Latin-1.
 *
 * O CPF vem mascarado (`***.999.999-**`): o motor guarda só os 6 dígitos do meio, que sozinhos não
 * identificam ninguém. `origem_id` junta os 6 dígitos ao número da linha, porque a mesma pessoa
 * aparece uma vez por função.
 */
class ImportadorPep implements ImportadorLista
{
    private const COLUNAS = [
        'CPF', 'Nome_PEP', 'Sigla_Função', 'Descrição_Função', 'Nível_Função', 'Nome_Órgão',
        'Data_Início_Exercício', 'Data_Fim_Exercício', 'Data_Fim_Carência',
    ];

    public function lista(): string
    {
        return 'pep';
    }

    public function versao(array $arquivos): ?string
    {
        $nome = $this->csvDoZip($arquivos['pep.zip']);

        return substr($nome, 0, 4).'-'.substr($nome, 4, 2);
    }

    public function linhas(array $arquivos): iterable
    {
        $zip = $arquivos['pep.zip'];
        $competencia = $this->versao($arquivos);
        $f = fopen('zip://'.$zip.'#'.$this->csvDoZip($zip), 'rb')
            ?: throw new RuntimeException('Não abriu o CSV do zip da PEP.');

        try {
            if ($this->registro($f) !== self::COLUNAS) {
                throw new RuntimeException('A PEP veio com cabeçalho diferente: formato novo?');
            }

            for ($numero = 2; ($c = $this->registro($f)) !== null; $numero++) {
                if (count($c) !== count(self::COLUNAS)) {
                    continue;
                }

                [$cpf, $nome, , $funcao, , $orgao, $inicio, $fim, $fimCarencia] = $c;
                $nome = (string) preg_replace('/^\(CUMULATIVAMENTE\)\s*/iu', '', $nome);

                // Só os 6 dígitos do meio: máscara em outra posição casaria com o CPF errado.
                if (! preg_match('/^\*{3}\.\d{3}\.\d{3}-\*{2}$/', $cpf) || $nome === '') {
                    continue;
                }

                $digitos = (string) preg_replace('/\D/', '', $cpf);

                yield [
                    'origem_id' => $digitos.'-'.$numero,
                    'nome' => $nome,
                    'documento' => $cpf,
                    'dados' => [
                        'cpf_mascarado' => $cpf,
                        'nome' => $nome,
                        'funcao' => $funcao ?: null,
                        'orgao' => $orgao ?: null,
                        'inicio' => self::data($inicio),
                        'fim' => self::data($fim),
                        'fim_carencia' => self::data($fimCarencia),
                        'competencia' => $competencia,
                    ],
                ];
            }
        } finally {
            fclose($f);
        }
    }

    /** Nome do CSV dentro do zip, que é quem diz a competência. */
    private function csvDoZip(string $arquivo): string
    {
        $zip = new ZipArchive;

        if ($zip->open($arquivo) !== true) {
            throw new RuntimeException('O arquivo da PEP não é um zip legível: download truncado?');
        }

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $nome = (string) $zip->getNameIndex($i);

                if (preg_match('/^\d{6}_PEP\.csv$/', $nome)) {
                    return $nome;
                }
            }
        } finally {
            $zip->close();
        }

        throw new RuntimeException('O zip da PEP não tem o CSV {AAAAMM}_PEP.csv.');
    }

    /**
     * @param  resource  $f
     * @return list<string>|null campos em UTF-8 e sem espaço nas pontas; null no fim do arquivo
     */
    private function registro($f): ?array
    {
        $c = fgetcsv($f, 0, ';', '"', '');

        return $c === false ? null : array_map(
            fn (?string $v) => trim(mb_convert_encoding((string) $v, 'UTF-8', 'ISO-8859-1')),
            $c,
        );
    }

    /** `dd/mm/aaaa` para `aaaa-mm-dd`; "Não informada" e vazio viram null. */
    private static function data(string $v): ?string
    {
        return preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $v, $m) ? "{$m[3]}-{$m[2]}-{$m[1]}" : null;
    }
}
