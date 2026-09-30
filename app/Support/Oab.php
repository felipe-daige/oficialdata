<?php

namespace App\Support;

/**
 * Inscrição na OAB como critério de busca — o terceiro eixo, ao lado do número CNJ e do CPF/CNPJ.
 *
 * Cada portal quer uma grafia, e errar a grafia não dá erro: dá "nenhum registro", que é o pior
 * desfecho possível (parece carteira vazia). Medido em 2026-09-29:
 *
 * | família | grafia | prova |
 * |---|---|---|
 * | e-SAJ (`cbPesquisa=NUMOAB`) | número + UF — `117177SP` | TJSP, TJCE, TJAC, TJAL |
 * | eproc (`txtStrOAB`) | UF + número com zeros até 6 dígitos — `SC014290` | TJSC: `SC14290` = nenhum registro, `SC014290` = 1.000 processos |
 *
 * A grafia do eproc é a que o `infraValidarOAB` do próprio formulário produz antes do submit.
 *
 * ⚠️ Inscrição SUPLEMENTAR com letra (`240188N`, que aparece no DJEN) fica de fora: a grafia que os
 * portais aceitam para ela não foi medida, e chutar produziria "nenhum registro" calado.
 *
 * Detalhe: `docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md`.
 */
final class Oab
{
    private const UFS = [
        'AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE',
        'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO',
    ];

    private function __construct(
        public readonly string $numero,
        public readonly string $uf,
    ) {}

    /** `SC14290`, `14290/SC`, `OAB/SC 14.290`, `sc014290`… → a OAB, ou `null` se não for uma. */
    public static function de(?string $valor): ?self
    {
        $limpo = strtoupper(preg_replace('/[\s.\/\-]+/', '', (string) $valor) ?? '');
        $limpo = preg_replace('/^OAB/', '', $limpo) ?? '';

        if (! preg_match('/^(?:([A-Z]{2})(\d{1,7})|(\d{1,7})([A-Z]{2}))$/', $limpo, $m)) {
            return null;
        }

        $uf = ($m[1] ?? '') !== '' ? $m[1] : $m[4];
        $numero = ltrim(($m[2] ?? '') !== '' ? $m[2] : $m[3], '0');

        if ($numero === '' || ! in_array($uf, self::UFS, true)) {
            return null;
        }

        return new self($numero, $uf);
    }

    public function paraEsaj(): string
    {
        return $this->numero.$this->uf;
    }

    /** DJEN: UF + número, sem zeros — `SP117177` é superconjunto de `117177` (medido 2026-09-29). */
    public function paraDjen(): string
    {
        return $this->uf.$this->numero;
    }

    public function paraEproc(): string
    {
        return $this->uf.str_pad($this->numero, 6, '0', STR_PAD_LEFT);
    }
}
