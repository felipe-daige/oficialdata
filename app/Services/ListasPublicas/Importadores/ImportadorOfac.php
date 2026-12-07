<?php

namespace App\Services\ListasPublicas\Importadores;

/**
 * SDN List da OFAC (Tesouro dos EUA), pelos três CSVs legados do Sanctions List Service:
 * `SDN.CSV` (registro), `ALT.CSV` (apelidos "a.k.a.") e `ADD.CSV` (endereços).
 *
 * Os CSVs não têm cabeçalho e marcam vazio com `-0-`. O último byte do SDN é um `\x1A` de fim de
 * arquivo, que vira uma linha sem `ent_num` e é descartada.
 *
 * `dados` repete o envelope da revenda (`url`, `name`, `address`, `type`, `program`, `list`):
 * o apelido casa, mas o resultado mostra o nome principal do registro.
 */
class ImportadorOfac implements ImportadorLista
{
    public function lista(): string
    {
        return 'ofac';
    }

    public function versao(array $arquivos): ?string
    {
        return null;
    }

    public function linhas(array $arquivos): iterable
    {
        $enderecos = $this->enderecos($arquivos['ADD.CSV'] ?? null);
        $principais = [];

        foreach ($this->csv($arquivos['SDN.CSV']) as $c) {
            $ent = trim((string) ($c[0] ?? ''));
            $nome = self::valor($c[1] ?? null);

            if (! ctype_digit($ent) || $nome === null) {
                continue;
            }

            $dados = [
                'url' => 'https://sanctionssearch.ofac.treas.gov/Details.aspx?id='.$ent,
                'name' => $nome,
                'address' => $enderecos[$ent] ?? null,
                'type' => self::tipo(self::valor($c[2] ?? null)),
                'program' => self::valor($c[3] ?? null),
                'list' => 'SDN',
                'remarks' => self::valor($c[11] ?? null),
            ];
            $principais[$ent] = $dados;

            yield ['origem_id' => $ent, 'nome' => $nome, 'documento' => null, 'dados' => $dados];
        }

        if (! isset($arquivos['ALT.CSV'])) {
            return;
        }

        foreach ($this->csv($arquivos['ALT.CSV']) as $c) {
            $ent = trim((string) ($c[0] ?? ''));
            $apelido = self::valor($c[3] ?? null);

            if ($apelido === null || ! isset($principais[$ent])) {
                continue;
            }

            yield ['origem_id' => $ent, 'nome' => $apelido, 'documento' => null,
                'dados' => $principais[$ent] + ['alias' => $apelido]];
        }
    }

    /** @return array<string,string> primeiro endereço de cada `ent_num` */
    private function enderecos(?string $arquivo): array
    {
        if ($arquivo === null) {
            return [];
        }

        $mapa = [];

        foreach ($this->csv($arquivo) as $c) {
            $ent = trim((string) ($c[0] ?? ''));

            if (! ctype_digit($ent) || isset($mapa[$ent])) {
                continue;
            }

            $partes = array_filter([self::valor($c[2] ?? null), self::valor($c[3] ?? null), self::valor($c[4] ?? null)]);

            if ($partes !== []) {
                $mapa[$ent] = implode(', ', $partes);
            }
        }

        return $mapa;
    }

    /** @return \Generator<int, list<string|null>> */
    private function csv(string $arquivo): \Generator
    {
        $f = fopen($arquivo, 'rb') ?: throw new \RuntimeException("Não abriu {$arquivo}.");

        try {
            while (($c = fgetcsv($f, 0, ',', '"', '')) !== false) {
                yield array_map(fn ($v) => $v === null ? null : self::utf8($v), $c);
            }
        } finally {
            fclose($f);
        }
    }

    private static function valor(?string $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' || $v === '-0-' ? null : $v;
    }

    private static function tipo(?string $tipo): string
    {
        return match (strtolower((string) $tipo)) {
            'individual' => 'Individual',
            'vessel' => 'Vessel',
            'aircraft' => 'Aircraft',
            default => 'Entity',
        };
    }

    private static function utf8(string $v): string
    {
        return mb_check_encoding($v, 'UTF-8') ? $v : mb_convert_encoding($v, 'UTF-8', 'Windows-1252');
    }
}
