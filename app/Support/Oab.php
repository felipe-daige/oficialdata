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
 * `completa()` preserva complemento explícito N/A/B/S no cadastro e DJEN. `de()` mantém
 * somente inscrições sem letra para portais cuja grafia complementar não foi homologada.
 * Não inferir N quando a inscrição não declara complemento.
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
        public readonly string $complemento = '',
    ) {}

    /** `SC14290`, `14290/SC`, `OAB/SC 14.290`, `sc014290`… → a OAB, ou `null` se não for uma. */
    public static function de(?string $valor): ?self
    {
        $oab = self::completa($valor);

        return $oab?->complemento === '' ? $oab : null;
    }

    /** Inscrição completa: complemento explícito N/A/B/S, sem presumir letra para registros antigos. */
    public static function completa(?string $valor): ?self
    {
        $limpo = strtoupper(preg_replace('/[\s.\/\-]+/', '', (string) $valor) ?? '');
        $limpo = preg_replace('/^OAB/', '', $limpo) ?? '';

        if (! preg_match('/^(?:([A-Z]{2})(\d{1,7})([NABS]?)|(\d{1,7})([NABS]?)([A-Z]{2}))$/', $limpo, $m)) {
            return null;
        }

        $uf = ($m[1] ?? '') !== '' ? $m[1] : $m[6];
        $numero = ltrim(($m[2] ?? '') !== '' ? $m[2] : $m[4], '0');
        $complemento = ($m[1] ?? '') !== '' ? ($m[3] ?? '') : ($m[5] ?? '');

        if ($numero === '' || ! in_array($uf, self::UFS, true)) {
            return null;
        }

        return new self($numero, $uf, $complemento);
    }

    public function paraEsaj(): string
    {
        if ($this->complemento !== '') {
            throw new \LogicException('Grafia OAB com complemento não homologada no e-SAJ.');
        }

        return $this->numero.$this->uf;
    }

    /** DJEN: UF + número, sem zeros — `SP117177` é superconjunto de `117177` (medido 2026-09-29). */
    public function paraDjen(): string
    {
        return $this->uf.$this->numero.$this->complemento;
    }

    public function paraEproc(): string
    {
        if ($this->complemento !== '') {
            throw new \LogicException('Grafia OAB com complemento não homologada no eproc.');
        }

        return $this->uf.str_pad($this->numero, 6, '0', STR_PAD_LEFT);
    }
}
