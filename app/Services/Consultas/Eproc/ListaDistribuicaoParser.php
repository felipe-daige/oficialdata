<?php

namespace App\Services\Consultas\Eproc;

/**
 * Lê a "Lista de Distribuição" pública do eproc (`processo_distribuicao_listar`).
 *
 * Medido no TJSP em 2026-10-02: 11.271 linhas num dia, numa página só. Colunas por POSIÇÃO fixa
 * (checkbox · número · classe · assunto · partes · localidade · órgão · data), e a célula de partes
 * vem como `<b>Autor</b><br/>NOME - <b>PAPEL</b><br/>…X<br/><b>Réu</b><br/>NOME - <b>PAPEL</b>`.
 * Só o NOME vem — sem CPF/CNPJ.
 */
class ListaDistribuicaoParser
{
    /** "Lista de Processos (11.271 registros)" — o total que a origem declara, ou null. */
    public function totalDeclarado(string $html): ?int
    {
        return preg_match('/Lista de Processos \(([\d.]+) registros?\)/u', $html, $m)
            ? (int) str_replace('.', '', $m[1])
            : null;
    }

    /** A página veio com "nenhum registro" — lista vazia LEGÍTIMA (fim de semana, feriado). */
    public function vazia(string $html): bool
    {
        return (bool) preg_match('/infraLabelTabelaNenhumRegistro|Nenhum registro encontrado/u', $html);
    }

    /**
     * @return list<array{numero_cnj: string, classe: ?string, assunto: ?string, localidade: ?string, orgao: ?string, distribuido_em: ?string, partes: list<array{polo: string, papel: ?string, nome: string}>}>
     */
    public function linhas(string $html): array
    {
        preg_match_all('/<tr class="infraTr(?:Clara|Escura)"[^>]*>(.*?)<\/tr>/si', $html, $trs);

        $linhas = [];
        foreach ($trs[1] as $tr) {
            preg_match_all('/<td[^>]*>(.*?)(?=<td|<\/tr>|$)/si', $tr, $tds);
            $c = $tds[1];

            if (count($c) < 8) {
                continue;
            }

            $numero = preg_replace('/\D/', '', $this->texto($c[1])) ?? '';

            if (strlen($numero) !== 20) {
                continue;
            }

            $data = $this->texto($c[7]);

            $linhas[] = [
                'numero_cnj' => $numero,
                'classe' => $this->ouNull($this->texto($c[2])),
                'assunto' => $this->ouNull($this->texto($c[3])),
                'localidade' => $this->ouNull($this->texto($c[5])),
                'orgao' => $this->ouNull($this->texto($c[6])),
                'distribuido_em' => preg_match('/^(\d{2})\/(\d{2})\/(\d{4})\s+(\d{2}:\d{2}:\d{2})/', $data, $d)
                    ? "{$d[3]}-{$d[2]}-{$d[1]} {$d[4]}" : null,
                'partes' => $this->partes($c[4]),
            ];
        }

        return $linhas;
    }

    /** @return list<array{polo: string, papel: ?string, nome: string}> */
    public function partes(string $celula): array
    {
        // Os dois lados são separados pelo "X"; antes dele é o polo ativo.
        $lados = preg_split('/<br\s*\/?>\s*X\s*<br\s*\/?>/i', $celula, 2) ?: [$celula];
        $partes = [];

        foreach ($lados as $i => $lado) {
            $polo = $i === 0 ? 'ativo' : 'passivo';
            // Cada parte: "NOME - <b>PAPEL</b>". O rótulo do polo ("<b>Autor</b>") vem sozinho na linha.
            preg_match_all('/([^<>]+?)\s+-\s*<b>([^<]*)<\/b>/u', $lado, $m, PREG_SET_ORDER);

            foreach ($m as $p) {
                $nome = $this->texto($p[1]);

                if ($nome !== '') {
                    $partes[] = ['polo' => $polo, 'papel' => $this->ouNull($this->texto($p[2])), 'nome' => $nome];
                }
            }
        }

        return $partes;
    }

    private function texto(string $html): string
    {
        $t = html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>/i', ' ', $html) ?? $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $t)) ?? $t);
    }

    private function ouNull(string $v): ?string
    {
        return $v === '' ? null : mb_substr($v, 0, 255);
    }
}
