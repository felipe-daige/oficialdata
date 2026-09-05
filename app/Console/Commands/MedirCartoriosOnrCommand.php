<?php

namespace App\Console\Commands;

use App\Services\Consultas\Cartorio\CoberturaOnr;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Support\Uf;
use Illuminate\Console\Command;

/**
 * Mede o rol NOMINAL de cartórios por município, na cascata pública do ONR, e grava o snapshot que
 * a Busca de Bens exibe (`CoberturaOnr::arquivoCartorios()`).
 *
 *   php artisan onr:medir-cartorios --uf=AP
 *   php artisan onr:medir-cartorios                 # as 27, serial (~2 h)
 *
 * Sem custo: é leitura de dropdown na página de taxas, o mesmo caminho do `onr:medir-cobertura`.
 * Nenhum `btnConsultar`, nenhum preço, nenhum pedido.
 *
 * 🔴 **A gravação é por UF, sob `flock`.** A varredura inteira leva horas em série, então rodar
 * três processos com fatias diferentes de UFs é o normal — e três processos gravando o mesmo
 * arquivo sem trava perdem o trabalho um do outro. Cada UF que termina é gravada na hora: matar o
 * comando no meio custa a UF em curso, não a varredura.
 *
 * 🔴 A data é POR UF (`ufs.SP.medido_em`), não global: a varredura é fatiada por natureza, e uma
 * data única carimbaria como recém-medido o estado que foi lido há três semanas.
 */
class MedirCartoriosOnrCommand extends Command
{
    protected $signature = 'onr:medir-cartorios'
        .' {--uf=* : limita a medição a estas UFs (padrão: as 27)}'
        .' {--servico=certidao : matricula|certidao (padrão: certidao, que alcança mais municípios)}'
        .' {--pausa=500 : milissegundos entre municípios}';

    protected $description = 'Mede os cartórios de registro de imóveis por município no portal do ONR e regrava o snapshot nominal';

    public function handle(CotacaoRiDigital $cotacao): int
    {
        $servico = (string) $this->option('servico');
        if (! isset(CoberturaOnr::SERVICOS[$servico])) {
            $this->error('--servico aceita: '.implode(', ', array_keys(CoberturaOnr::SERVICOS)));

            return self::FAILURE;
        }

        try {
            $ufs = $this->ufsPedidas();
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $pausa = max(0, (int) $this->option('pausa')) * 1000;

        foreach ($ufs as $uf) {
            $this->info("Medindo {$uf}…");
            $inicio = microtime(true);

            $mapa = $cotacao->cartoriosPorUf($uf, CoberturaOnr::SERVICOS[$servico], $pausa);

            // UF vazia NÃO entra: portal fora do ar por um minuto apagaria o estado inteiro do
            // painel, e o snapshot é o que a tela promete.
            if ($mapa === []) {
                $this->warn("  {$uf}: nada devolvido — mantendo a medição anterior");

                continue;
            }

            $this->gravarUf($uf, $servico, $mapa);

            $this->line(sprintf(
                '  %s %4d municípios · %4d cartórios · %.0fs',
                $uf,
                count($mapa),
                array_sum(array_map('count', $mapa)),
                microtime(true) - $inicio,
            ));
        }

        $resumo = CoberturaOnr::resumoCartorios();
        $this->newLine();
        $this->info(sprintf(
            'Snapshot: %d UFs · %d municípios · %d cartórios (%s)',
            $resumo['ufs'],
            $resumo['municipios'],
            $resumo['cartorios'],
            CoberturaOnr::arquivoCartorios(),
        ));

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function ufsPedidas(): array
    {
        $pedidas = array_values(array_filter(array_map('strtoupper', (array) $this->option('uf'))));

        $invalidas = array_diff($pedidas, Uf::TODAS);
        if ($invalidas !== []) {
            throw new \InvalidArgumentException('UF inexistente: '.implode(', ', $invalidas));
        }

        return $pedidas !== [] ? $pedidas : Uf::TODAS;
    }

    /**
     * `var_export` em sintaxe CURTA. O nativo emite `array ( … )`, que o Pint reescreve inteiro na
     * primeira passada — e um arquivo gerado que o formatador reescreve vira diff de 3,5 mil linhas
     * a cada medição, escondendo a mudança real de cobertura.
     */
    private function exportar(mixed $valor, int $nivel = 0): string
    {
        if (! is_array($valor)) {
            return var_export($valor, true);
        }

        $recuo = str_repeat('    ', $nivel + 1);
        $lista = array_is_list($valor);
        $linhas = [];

        foreach ($valor as $chave => $item) {
            $linhas[] = $recuo
                .($lista ? '' : var_export($chave, true).' => ')
                .$this->exportar($item, $nivel + 1)
                .',';
        }

        return $linhas === []
            ? '[]'
            : "[\n".implode("\n", $linhas)."\n".str_repeat('    ', $nivel).']';
    }

    /**
     * Lê, funde e regrava sob trava exclusiva — a janela entre ler e escrever é onde o trabalho de
     * um processo irmão sumiria.
     *
     * @param  array<string, list<string>>  $mapa
     */
    private function gravarUf(string $uf, string $servico, array $mapa): void
    {
        $arquivo = CoberturaOnr::arquivoCartorios();
        if (! is_dir(dirname($arquivo))) {
            mkdir(dirname($arquivo), 0775, true);
        }

        // A trava mora no tmp, não ao lado do snapshot: `dados/` é versionado, e um `.lock` órfão
        // no diretório do código vira ruído no `git status` e no code review.
        $trava = fopen(sys_get_temp_dir().'/onr-cartorios.lock', 'c');
        if ($trava === false) {
            throw new \RuntimeException('não consegui abrir a trava da gravação do snapshot');
        }

        try {
            flock($trava, LOCK_EX);

            $atual = is_file($arquivo) ? (array) require $arquivo : [];
            $ufs = (array) ($atual['ufs'] ?? []);
            // Data no fuso operacional: o Laravel roda em UTC, e uma varredura das 22h em São
            // Paulo se carimbaria com o dia SEGUINTE na tela de quem a leu.
            $ufs[$uf] = ['medido_em' => now()->timezone('America/Sao_Paulo')->toDateString(), 'municipios' => $mapa];
            ksort($ufs);

            $php = "<?php\n\n"
                ."// GERADO por `php artisan onr:medir-cartorios` — não editar à mão.\n"
                ."// Rol nominal de cartórios por município, como o dropdown `ddlCartorio` do portal\n"
                ."// do ONR devolve (\"01º RI - MACAPÁ - AP\"). A data é POR UF: a varredura é fatiada.\n\n"
                .'return '.$this->exportar(['servico' => $servico, 'ufs' => $ufs]).";\n";

            file_put_contents($arquivo, $php);
        } finally {
            flock($trava, LOCK_UN);
            fclose($trava);
        }
    }
}
