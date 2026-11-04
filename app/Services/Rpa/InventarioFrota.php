<?php

namespace App\Services\Rpa;

use Illuminate\Support\Facades\Storage;

/**
 * Lê o inventário da FROTA (contêineres e scripts soltos), gravado pelo host.
 *
 * 🔴 **Por que não é o Laravel que colhe:** o `app-1` não tem o socket do Docker montado, de
 * propósito — um contêiner de aplicação que fala com o Docker é dono da máquina. Então quem
 * enxerga contêiner é o host, por `scripts/rpa/rpa-frota-inventario.sh` (somente leitura:
 * `docker ps`, `docker inspect` e um `md5sum` dentro do `rpa-1`), e o resultado chega aqui pelo
 * volume compartilhado, como o {@see InventarioChromes} já fazia.
 *
 * Arquivo ausente significa **sem prova**, nunca "frota em ordem": é o {@see AuditorFrota} que
 * carimba a diferença.
 */
class InventarioFrota
{
    public const ARQUIVO = 'rpa/inventario/frota.json';

    /** O script roda de hora em hora; 3 h sem gravar = timer parado. */
    public const ATRASO_MINUTOS = 180;

    /**
     * 🔴 `servicos_compose` e `repo` viajam NO INVENTÁRIO, e não são lidos do disco pelo Laravel:
     * o `app-1` não monta `docker-compose.yml` nem `docker/rpa/{ferramentas,src,testes}`, então
     * lê-los de lá acusava 33 scripts "fora do repositório" e os 10 contêineres "fora do compose"
     * de uma vez. Ver {@see AuditorFrota}.
     *
     * @return array{gerado_em?: ?string, atrasado?: bool, conteineres?: list<array>, scripts?: list<array>, servicos_compose?: list<string>, repo?: array<string, string>}
     */
    public function ler(): array
    {
        try {
            $disco = Storage::disk('local');
            $dados = $disco->exists(self::ARQUIVO) ? json_decode((string) $disco->get(self::ARQUIVO), true) : null;
        } catch (\Throwable) {
            $dados = null;
        }

        if (! is_array($dados) || $dados === []) {
            return [];
        }

        $gerado = is_string($dados['gerado_em'] ?? null) ? $dados['gerado_em'] : null;

        return [
            'gerado_em' => $gerado,
            'atrasado' => $gerado === null || now()->timestamp - (strtotime($gerado) ?: 0) > self::ATRASO_MINUTOS * 60,
            'conteineres' => array_values((array) ($dados['conteineres'] ?? [])),
            'scripts' => array_values((array) ($dados['scripts'] ?? [])),
            'servicos_compose' => array_values(array_map('strval', (array) ($dados['servicos_compose'] ?? []))),
            'repo' => array_map('strval', (array) ($dados['repo'] ?? [])),
        ];
    }
}
