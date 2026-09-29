<?php

namespace App\Services\Consultas\PjeCertidoes;

use Carbon\CarbonImmutable;

/**
 * CEAT dos TRTs que saem pelo nó `rpa-ceat` (5, 7, 11, 18), lida do TEXTO que o robô extrai com
 * `pdftotext -layout` (espaços colapsados, quebras de linha preservadas). Cada TRT imprime o seu
 * modelo; o contrato devolvido é o mesmo das outras estratégias da `ceat_trt_direta`.
 *
 * Medido em 2026-09-29 com certidões REAIS (negativa = CNPJ da casa, positiva = Banco do Brasil),
 * fixtures `tests/Fixtures/PjeCertidoes/rpa_trt*.txt`:
 *
 *   - TRT5: título "CERTIDÃO NEGATIVA|POSITIVA"; positiva declara "CONSTA(M) 2910 processo(s)" e
 *     lista `vara` + `número (NOME)(DOC)` — sem DOC na linha = achado só pelo nome (homônimo).
 *   - TRT7: só o acervo FÍSICO (SPT-1/SPT-2), sem título de veredito: "NÃO HÁ processo(s)" /
 *     "HÁ 3205 processo(s)". A tabela quebra o número CNJ em duas linhas ("0176200-" … "19.1989…"),
 *     às vezes com a quebra de página no meio — as metades se casam pela ordem.
 *   - TRT11: título "CERTIDÃO NEGATIVA|POSITIVA"; validade por extenso ("29 de outubro de 2026").
 *   - TRT18: DUAS certidões juntadas (1ª instância + originárias da 2ª), sem número; cada uma com o
 *     próprio código de controle. Negativa só com TODAS negativas. Validade: 30 dias da emissão.
 */
final class CeatRpaDocumento
{
    private const CNJ = '\d{7}-\d{2}\.\d{4}\.5\.\d{2}\.\d{4}';

    private const MESES = ['janeiro' => 1, 'fevereiro' => 2, 'março' => 3, 'marco' => 3, 'abril' => 4, 'maio' => 5, 'junho' => 6,
        'julho' => 7, 'agosto' => 8, 'setembro' => 9, 'outubro' => 10, 'novembro' => 11, 'dezembro' => 12];

    private string $plano;

    private function __construct(private int $trt, private string $texto)
    {
        $this->plano = (string) preg_replace('/\s+/u', ' ', $texto);
    }

    public static function de(int $trt, string $texto): self
    {
        return new self($trt, str_replace("\f", "\n", $texto));
    }

    public function trt(): int
    {
        return $this->trt;
    }

    /** O texto é uma CEAT deste TRT (e não a página de erro, o desafio anti-robô…). */
    public function ehCertidao(): bool
    {
        return (bool) preg_match('/TRIBUNAL REGIONAL DO TRABALHO (DA )?'.$this->trt.'ª REGI/iu', $this->plano)
            && (bool) preg_match('/Certifica-se/iu', $this->plano);
    }

    public function veredito(): ?string
    {
        return match ($this->trt) {
            7 => match (true) {
                (bool) preg_match('/N[ÃA]O H[ÁA] processo/u', $this->plano) => CeatPjeDocumento::NEGATIVA,
                (bool) preg_match('/\bH[ÁA] \d+ processo/u', $this->plano) => CeatPjeDocumento::POSITIVA,
                default => null,
            },
            18 => $this->vereditoDasSecoes(),
            default => match (true) {
                (bool) preg_match('/CERTID[ÃA]O NEGATIVA/u', $this->plano) && ! preg_match('/CERTID[ÃA]O POSITIVA/u', $this->plano) => CeatPjeDocumento::NEGATIVA,
                (bool) preg_match('/CERTID[ÃA]O POSITIVA/u', $this->plano) => CeatPjeDocumento::POSITIVA,
                default => null,
            },
        };
    }

    /** TRT18: uma seção por instância. Positiva se QUALQUER uma for; negativa só com todas. */
    private function vereditoDasSecoes(): ?string
    {
        preg_match_all('/CERTID[ÃA]O (NEGATIVA|POSITIVA) DE A[ÇC][ÕO]ES TRABALHISTAS/u', $this->plano, $m);
        $secoes = $m[1];

        return match (true) {
            $secoes === [] => null,
            in_array('POSITIVA', $secoes, true) => CeatPjeDocumento::POSITIVA,
            default => CeatPjeDocumento::NEGATIVA,
        };
    }

    public function numero(): ?string
    {
        $re = match ($this->trt) {
            5 => '/Certid[ãa]o n[°º]:\s*(\d+\/\d{4})/u',
            7 => '/CERTID[ÃA]O N[ºo°]:\s*(\d+)/u',
            11 => '/Certid[ãa]o n\.:\s*(\d+)/u',
            default => null, // TRT18 não numera: só o código de controle
        };

        return $re !== null && preg_match($re, $this->plano, $m) ? $m[1] : null;
    }

    public function codigo(): ?string
    {
        if ($this->trt === 18) {
            preg_match_all('/c[óo]digo de controle:\s*([A-Za-z0-9]+)/u', $this->plano, $m);

            return $m[1] !== [] ? implode(' / ', array_unique($m[1])) : null;
        }

        $re = match ($this->trt) {
            5 => '/C[óo]digo de autenticidade:\s*(\d+)/u',
            7 => '/C[ÓO]DIGO DE VALIDA[ÇC][ÃA]O:\s*([0-9A-F]+)/u',
            11 => '/C[óo]digo de autentica[çc][ãa]o:\s*([A-Za-z0-9]+)/u',
            default => null,
        };

        return $re !== null && preg_match($re, $this->plano, $m) ? $m[1] : null;
    }

    public function emissao(): ?string
    {
        $re = match ($this->trt) {
            5, 11 => '/Expedi[çc][ãa]o:\s*(\d{2}\/\d{2}\/\d{4})/u',
            7 => '/DATA EMISS[ÃA]O:\s*(\d{2}\/\d{2}\/\d{4})/u',
            18 => '/certid[ãa]o emitida em:\s*(\d{2}\/\d{2}\/\d{4})/u',
            default => null,
        };

        return $re !== null && preg_match($re, $this->plano, $m) ? $m[1] : null;
    }

    public function validade(): ?string
    {
        return match ($this->trt) {
            5 => preg_match('/V[áa]lida at[ée]\s*(\d{2}\/\d{2}\/\d{4})/u', $this->plano, $m) ? $m[1] : null,
            7 => preg_match('/VALIDA AT[ÉE]:\s*(\d{2}\/\d{2}\/\d{4})/u', $this->plano, $m) ? $m[1] : null,
            11 => preg_match('/V[áa]lida at[ée]:\s*(\d{1,2}) de (\p{L}+) de (\d{4})/u', $this->plano, $m)
                && isset(self::MESES[mb_strtolower($m[2])])
                    ? sprintf('%02d/%02d/%04d', (int) $m[1], self::MESES[mb_strtolower($m[2])], (int) $m[3])
                    : null,
            // "Válida por 30 dias após sua emissão" — a data não é impressa.
            18 => ($e = $this->emissao()) !== null && preg_match('/V[áa]lida por (\d+) dias/u', $this->plano, $m)
                ? CarbonImmutable::createFromFormat('!d/m/Y', $e)->addDays((int) $m[1])->format('d/m/Y')
                : null,
            default => null,
        };
    }

    /** Documento que a certidão DIZ ter pesquisado (só dígitos). */
    public function documento(): ?string
    {
        $re = match ($this->trt) {
            11 => '/CPF\/CNPJ sob o n[º°]\s*([\d.\/-]{11,18})/u',
            default => '/(?:CNPJ|CPF) sob o n[º°]\s*([\d.\/-]{11,18})/u',
        };

        return preg_match($re, $this->plano, $m) ? (preg_replace('/\D/', '', $m[1]) ?: null) : null;
    }

    /** Total que a certidão DECLARA (TRT5 e TRT7); nos demais, a contagem da lista. */
    public function totalDeclarado(): ?int
    {
        return match ($this->trt) {
            5 => preg_match('/CONSTA\(M\)\s*(\d+)\s*processo/u', $this->plano, $m) ? (int) $m[1] : null,
            7 => preg_match('/\bH[ÁA] (\d+) processo/u', $this->plano, $m) ? (int) $m[1] : null,
            default => null,
        };
    }

    public function acervo(): string
    {
        return $this->trt === 7 ? 'fisico' : 'fisico_eletronico';
    }

    /**
     * Processos por vara/grupo, na ordem da certidão, sem repetir número. No TRT5 os achados SÓ
     * pelo nome (linha sem o documento) vão num grupo à parte, rotulado como possível homônimo.
     *
     * @return list<array{vara: string, processos: list<string>}>
     */
    public function processosPorVara(): array
    {
        return match ($this->trt) {
            5 => $this->gruposTrt5(),
            7 => $this->grupoUnico('', $this->numerosTrt7()),
            18 => $this->gruposTrt18(),
            default => $this->grupoUnico('', $this->numerosSoltos($this->texto)),
        };
    }

    public function processosPorNome(): int
    {
        foreach ($this->processosPorVara() as $g) {
            if (str_contains($g['vara'], 'homônimo')) {
                return count($g['processos']);
            }
        }

        return 0;
    }

    /** @return list<array{vara: string, processos: list<string>}> */
    private function gruposTrt5(): array
    {
        $grupos = [];
        $homonimos = [];
        $vistos = [];
        $vara = '';

        foreach (explode("\n", $this->texto) as $linha) {
            $linha = trim($linha);

            if (preg_match('/^('.self::CNJ.')\s*(.*)$/u', $linha, $m)) {
                if (isset($vistos[$m[1]])) {
                    continue;
                }
                $vistos[$m[1]] = true;

                // "(BANCO DO BRASIL SA)(00000000000191)" — o 2º parêntese é o documento do réu.
                if (preg_match('/\(\d{11,14}\)\s*$/', $m[2])) {
                    $grupos[$vara][] = $m[1];
                } else {
                    $homonimos[] = $m[1];
                }

                continue;
            }

            // O modelo imprime o órgão na linha de cima de cada número.
            if ($linha !== '') {
                $vara = $linha;
            }
        }

        $saida = [];
        foreach ($grupos as $nome => $lista) {
            $saida[] = ['vara' => (string) $nome, 'processos' => $lista];
        }
        if ($homonimos !== []) {
            $saida[] = ['vara' => 'Só pelo nome — possível homônimo', 'processos' => $homonimos];
        }

        return $saida;
    }

    /**
     * TRT7: a tabela quebra o número em "NNNNNNN-" e "DD.AAAA.5.07.OOOO" (às vezes com cabeçalho de
     * página no meio); número inteiro numa linha só também acontece. Casa as metades pela ORDEM.
     *
     * @return list<string>
     */
    private function numerosTrt7(): array
    {
        preg_match_all('/(?<![\d.])(\d{7})-(?:(\d{2}\.\d{4}\.5\.07\.\d{4})|(?=\s))|(?<![\d-])(\d{2}\.\d{4}\.5\.07\.\d{4})/u', $this->texto, $m, PREG_SET_ORDER);

        $numeros = [];
        $pendentes = [];
        foreach ($m as $casamento) {
            if (($casamento[1] ?? '') !== '' && ($casamento[2] ?? '') !== '') {
                $numeros[] = $casamento[1].'-'.$casamento[2];
            } elseif (($casamento[1] ?? '') !== '') {
                $pendentes[] = $casamento[1];
            } elseif (($casamento[3] ?? '') !== '' && $pendentes !== []) {
                $numeros[] = array_shift($pendentes).'-'.$casamento[3];
            }
        }

        return array_values(array_unique($numeros));
    }

    /** @return list<array{vara: string, processos: list<string>}> */
    private function gruposTrt18(): array
    {
        $partes = preg_split('/(?=CERTID[ÃA]O (?:NEGATIVA|POSITIVA) DE A[ÇC][ÕO]ES TRABALHISTAS)/u', $this->texto) ?: [];
        $saida = [];

        foreach ($partes as $parte) {
            if (! preg_match('/CERTID[ÃA]O POSITIVA DE A[ÇC][ÕO]ES TRABALHISTAS(.{0,80}?)(\d)ª\s*INST[ÂA]NCIA/su', $parte, $m)) {
                continue;
            }
            $lista = $this->numerosSoltos($parte);
            if ($lista !== []) {
                $saida[] = ['vara' => $m[2] === '1' ? '1ª instância' : '2ª instância (competência originária)', 'processos' => $lista];
            }
        }

        return $saida;
    }

    /** @return list<string> */
    private function numerosSoltos(string $texto): array
    {
        preg_match_all('/'.self::CNJ.'/u', $texto, $m);

        return array_values(array_unique($m[0]));
    }

    /**
     * @param  list<string>  $lista
     * @return list<array{vara: string, processos: list<string>}>
     */
    private function grupoUnico(string $vara, array $lista): array
    {
        return $lista === [] ? [] : [['vara' => $vara, 'processos' => $lista]];
    }
}
