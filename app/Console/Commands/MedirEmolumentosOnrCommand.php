<?php

namespace App\Console\Commands;

use App\Services\Consultas\Cartorio\CoberturaOnr;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Services\Consultas\Cartorio\EmolumentosOnr;
use App\Support\Uf;
use Illuminate\Console\Command;

/**
 * Cota visualização de matrícula e certidão de inteiro teor em CADA município do snapshot de
 * cartórios e grava os emolumentos (`EmolumentosOnr::arquivo()`), de onde sai o piso nacional que o
 * "a partir de" das telas anuncia.
 *
 *   php artisan onr:medir-emolumentos --uf=MS
 *   php artisan onr:medir-emolumentos                 # as 27, serial (~2 h)
 *
 * Sem custo: é a tabela PÚBLICA de taxas do RI Digital, sem login e sem pedido — a mesma cotação
 * que o checkout faz, e que fica no cache de 168 h que ele lê.
 *
 * Mede o 1º cartório de cada município: a tabela de emolumentos é estadual e o que varia dentro da
 * UF é o ISS municipal, igual para os RIs da mesma cidade (conferido em São Paulo capital: 4º, 14º e
 * 18º RI, R$ 96,28 os três).
 *
 * 🔴 Gravação por UF sob `flock`, como o `onr:medir-cartorios`: fatiar em processos paralelos é o
 * normal, e matar no meio custa a UF em curso, não a varredura.
 */
class MedirEmolumentosOnrCommand extends Command
{
    protected $signature = 'onr:medir-emolumentos'
        .' {--uf=* : limita a medição a estas UFs (padrão: as 27)}'
        .' {--pausa=300 : milissegundos entre municípios}';

    protected $description = 'Mede o emolumento de visualização e inteiro teor em cada município (tabela pública do RI Digital)';

    public function handle(CotacaoRiDigital $cotacao): int
    {
        $pedidas = array_values(array_filter(array_map('strtoupper', (array) $this->option('uf'))));
        $invalidas = array_diff($pedidas, Uf::TODAS);
        if ($invalidas !== []) {
            $this->error('UF inexistente: '.implode(', ', $invalidas));

            return self::FAILURE;
        }

        $pausa = max(0, (int) $this->option('pausa')) * 1000;

        foreach ($pedidas !== [] ? $pedidas : Uf::TODAS as $uf) {
            $municipios = CoberturaOnr::cartoriosDaUf($uf);
            if ($municipios === []) {
                $this->warn("{$uf}: sem snapshot de cartórios — rode onr:medir-cartorios --uf={$uf}");

                continue;
            }

            $inicio = microtime(true);
            $medidos = [];

            foreach ($municipios as $municipio => $rotulos) {
                $numero = null;
                foreach ((array) $rotulos as $rotulo) {
                    if (preg_match('/^\s*0*(\d+)\s*º/u', (string) $rotulo, $m) === 1 && (int) $m[1] > 0) {
                        $numero = (int) $m[1];
                        break;
                    }
                }
                if ($numero === null) {
                    continue;
                }

                $linha = [];
                foreach (EmolumentosOnr::SERVICOS as $chave => $s) {
                    $valor = $cotacao->emolumento($uf, (string) $municipio, $numero, $s['servico'], $s['tipo']);
                    $linha[$chave] = $valor === null ? null : round($valor, 2);
                }

                $medidos[(string) $municipio] = $linha;

                if ($pausa > 0) {
                    usleep($pausa);
                }
            }

            if ($medidos === []) {
                $this->warn("{$uf}: nada medido — mantendo a medição anterior");

                continue;
            }

            $this->gravarUf($uf, $medidos);

            $vis = array_filter(array_column($medidos, 'visualizacao'));
            $cer = array_filter(array_column($medidos, 'certidao'));
            $this->line(sprintf(
                '%s %4d municípios · visualização %s–%s · inteiro teor %s–%s · %.0fs',
                $uf,
                count($medidos),
                $vis ? number_format(min($vis), 2, ',', '.') : '—',
                $vis ? number_format(max($vis), 2, ',', '.') : '—',
                $cer ? number_format(min($cer), 2, ',', '.') : '—',
                $cer ? number_format(max($cer), 2, ',', '.') : '—',
                microtime(true) - $inicio,
            ));
        }

        foreach (['visualizacao', 'certidao'] as $servico) {
            $piso = EmolumentosOnr::piso($servico);
            $this->info($piso === null
                ? "Piso {$servico}: sem medição"
                : sprintf('Piso %s: R$ %s em %s/%s (%d municípios medidos)', $servico,
                    number_format($piso['valor'], 2, ',', '.'), $piso['municipio'], $piso['uf'], $piso['municipios_medidos']));
        }

        return self::SUCCESS;
    }

    /** @param  array<string, array<string, ?float>>  $medidos */
    private function gravarUf(string $uf, array $medidos): void
    {
        $arquivo = EmolumentosOnr::arquivo();
        $trava = fopen(sys_get_temp_dir().'/onr-emolumentos.lock', 'c');
        if ($trava === false) {
            throw new \RuntimeException('não consegui abrir a trava da gravação do snapshot');
        }

        try {
            flock($trava, LOCK_EX);

            $atual = is_file($arquivo) ? (array) require $arquivo : [];
            $ufs = (array) ($atual['ufs'] ?? []);
            $ufs[$uf] = [
                'medido_em' => now()->timezone('America/Sao_Paulo')->toDateString(),
                'municipios' => $medidos,
            ];
            ksort($ufs);

            $php = "<?php\n\n"
                ."// GERADO por `php artisan onr:medir-emolumentos` — não editar à mão.\n"
                ."// Emolumento (R\$, sem margem) de visualização e inteiro teor no 1º RI de cada município,\n"
                ."// pela tabela pública do RI Digital. null = o serviço não é atendido ali. Data POR UF.\n\n"
                .'return '.$this->exportar(['ufs' => $ufs]).";\n";

            file_put_contents($arquivo, $php);
        } finally {
            flock($trava, LOCK_UN);
            fclose($trava);
        }
    }

    /** `var_export` em sintaxe curta, pelo mesmo motivo do `onr:medir-cartorios` (Pint). */
    private function exportar(mixed $valor, int $nivel = 0): string
    {
        if (! is_array($valor)) {
            return var_export($valor, true);
        }

        $recuo = str_repeat('    ', $nivel + 1);
        $lista = array_is_list($valor);
        $linhas = [];

        foreach ($valor as $chave => $item) {
            $linhas[] = $recuo.($lista ? '' : var_export($chave, true).' => ').$this->exportar($item, $nivel + 1).',';
        }

        return $linhas === [] ? '[]' : "[\n".implode("\n", $linhas)."\n".str_repeat('    ', $nivel).']';
    }
}
