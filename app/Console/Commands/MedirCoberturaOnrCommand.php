<?php

namespace App\Console\Commands;

use App\Services\Consultas\Cartorio\CoberturaOnr;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Support\Uf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Remede a cobertura do ONR/RI Digital e regrava o snapshot que a vitrine e o /app/status exibem
 * (`CoberturaOnr::arquivo()`).
 *
 *   php artisan onr:medir-cobertura
 *   php artisan onr:medir-cobertura --uf=SP --uf=AP --servico=certidao
 *
 * Sem custo: a lista sai da página PÚBLICA de taxas, a mesma cascata da cotação (2 requisições por
 * UF por serviço, ~4 s cada) — não há consulta paga nem crédito envolvido. A pausa entre as UFs é
 * de propósito: o portal é do ONR e não precisa levar 108 requisições em rajada.
 *
 * Mede os DOIS serviços porque eles cobrem municípios diferentes: em 2026-08-14 a certidão de
 * inteiro teor alcançava 257 municípios (17 UFs) que não oferecem visualização de matrícula — no
 * Amapá, 14 dos 15. Tratar as duas como uma só era o que fazia o autocomplete esconder município
 * vendável e a mensagem de erro negar que ele existisse.
 *
 * O comando IMPRIME o diff contra o snapshot anterior. Cobertura que encolhe é notícia: município
 * que sai do portal continuava sendo prometido na vitrine até alguém reparar.
 */
class MedirCoberturaOnrCommand extends Command
{
    protected $signature = 'onr:medir-cobertura'
        .' {--uf=* : limita a medição a estas UFs (padrão: as 27)}'
        .' {--servico= : matricula|certidao (padrão: os dois)}'
        .' {--pausa=700 : milissegundos entre requisições ao portal}';

    protected $description = 'Remede a cobertura pública do ONR (municípios com cartório, por serviço) e regrava o snapshot da vitrine';

    public function handle(CotacaoRiDigital $cotacao): int
    {
        $servicos = $this->servicosPedidos();
        if ($servicos === []) {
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
        $anterior = CoberturaOnr::dados();
        $novo = $anterior['servicos'];

        foreach ($servicos as $servico) {
            $this->info("Medindo {$servico} em ".count($ufs).' UF(s)…');

            foreach ($ufs as $uf) {
                // Mede, não relê medição velha: a entrada de `municipios()` vive uma semana, e o
                // ponto do comando é justamente saber o que o portal diz AGORA.
                Cache::forget(CotacaoRiDigital::chaveCacheMunicipios($uf, CoberturaOnr::SERVICOS[$servico]));

                $lista = $cotacao->municipios($uf, CoberturaOnr::SERVICOS[$servico]);

                $lista = $this->semRegistrosDeTeste($lista, $uf, $servico);

                // Lista vazia NÃO entra no snapshot: portal fora do ar por um minuto apagaria uma
                // UF inteira da vitrine, e o arquivo é o que a tela promete.
                if ($lista === []) {
                    $this->warn("  {$uf}: nada devolvido — mantendo a medição anterior");
                } else {
                    $novo[$servico][$uf] = $lista;
                }

                $this->line(sprintf('  %s %4d entradas', $uf, count($lista)));
                usleep($pausa);
            }
        }

        ksort($novo);
        foreach ($novo as &$porUf) {
            ksort($porUf);
        }
        unset($porUf);

        // A data só avança quando a medição cobriu TUDO. Carimbar hoje depois de `--uf=SP` diria ao
        // painel que as outras 26 UFs foram conferidas agora — é exatamente a promessa sem lastro
        // que o `medido_em` existe para impedir.
        $completa = count($servicos) === count(CoberturaOnr::SERVICOS) && count($ufs) === count(Uf::TODAS);
        $medidoEm = $completa ? now()->toDateString() : ($anterior['medido_em'] ?: now()->toDateString());

        if (! $completa) {
            $this->warn('Medição parcial: o snapshot mantém a data '.$medidoEm.' — só a medição completa avança o `medido_em`.');
        }

        $this->gravar($novo, $medidoEm);
        $this->diff($anterior['servicos'], $novo);

        $this->newLine();
        $this->info('Snapshot regravado em '.CoberturaOnr::arquivo());

        return self::SUCCESS;
    }

    /**
     * Marcas dos registros de TESTE do próprio portal do ONR.
     *
     * 🔴 Medido em 2026-08-30: a remedição trouxe `ZX TESTE GO` (Goiás) e `ZX_BOLETO MUP` (São
     * Paulo) — em AMBOS os serviços. São entradas do ambiente de teste deles vazando na lista
     * pública de serventias, e sem este filtro elas apareciam no autocomplete de município como se
     * fossem comarca de verdade. Quem escolhesse uma pagaria a cotação de um cartório que não
     * existe, e emolumento não estorna.
     *
     * O casamento é ANCORADO no início e exige separador (`^ZX[\s_]`): nenhum município brasileiro
     * começa assim, e ancorar impede que um "Zé" ou "Zortéa" qualquer seja engolido por acidente.
     * Marca nova do portal vai APARECER no diff do comando como entrada nova — que é o ponto de o
     * comando imprimir o diff — em vez de sumir num filtro largo demais.
     */
    private const MARCAS_DE_TESTE = '/^ZX[\s_]/i';

    /**
     * Tira os registros de teste e DIZ quais tirou.
     *
     * Silêncio aqui seria o mesmo defeito do filtro largo: no dia em que o portal renomear a marca,
     * ninguém saberia que a lista passou a carregar lixo de novo.
     *
     * @param  list<string>  $lista
     * @return list<string>
     */
    private function semRegistrosDeTeste(array $lista, string $uf, string $servico): array
    {
        $limpa = array_values(array_filter(
            $lista,
            fn (string $nome) => preg_match(self::MARCAS_DE_TESTE, trim($nome)) !== 1,
        ));

        foreach (array_diff($lista, $limpa) as $descartado) {
            $this->warn("  {$uf}/{$servico}: descartado registro de teste do portal — {$descartado}");
        }

        return $limpa;
    }

    /** @return list<string> */
    private function servicosPedidos(): array
    {
        $pedido = (string) ($this->option('servico') ?? '');

        if ($pedido === '') {
            return array_keys(CoberturaOnr::SERVICOS);
        }

        return isset(CoberturaOnr::SERVICOS[$pedido]) ? [$pedido] : [];
    }

    /**
     * @return list<string>
     *
     * @throws \InvalidArgumentException UF inexistente — sem isto, `--uf=XX` imprimia "nada
     *                                   devolvido", que é a MESMA saída do portal fora do ar, e o
     *                                   operador ia procurar problema na origem em vez do typo.
     */
    private function ufsPedidas(): array
    {
        $pedidas = array_values(array_filter(array_map('strtoupper', (array) $this->option('uf'))));

        $invalidas = array_diff($pedidas, Uf::TODAS);
        if ($invalidas !== []) {
            throw new \InvalidArgumentException('UF inexistente: '.implode(', ', $invalidas));
        }

        return $pedidas !== [] ? $pedidas : Uf::TODAS;
    }

    /** @param  array<string, array<string, list<string>>>  $servicos */
    private function gravar(array $servicos, string $medidoEm): void
    {
        $arquivo = CoberturaOnr::arquivo();
        if (! is_dir(dirname($arquivo))) {
            mkdir(dirname($arquivo), 0775, true);
        }

        $php = "<?php\n\n"
            ."// GERADO por `php artisan onr:medir-cobertura` — não editar à mão.\n"
            ."// Entradas como o portal do ONR devolve, inclusive as que descem a nível de\n"
            ."// circunscrição (\"NITERÓI - 14º REGISTRO DE IMÓVEIS…\"): quem exibe é a\n"
            ."// CoberturaOnr, que reduz a município. Snapshot cru para o diff da próxima medição\n"
            ."// ser honesto.\n\n"
            .'return '.var_export(['medido_em' => $medidoEm, 'servicos' => $servicos], true).";\n";

        file_put_contents($arquivo, $php);
    }

    /**
     * @param  array<string, array<string, list<string>>>  $antes
     * @param  array<string, array<string, list<string>>>  $depois
     */
    private function diff(array $antes, array $depois): void
    {
        if ($antes === []) {
            $this->newLine();
            $this->info('Primeira medição — sem snapshot anterior para comparar.');

            return;
        }

        foreach ($depois as $servico => $porUf) {
            foreach ($porUf as $uf => $lista) {
                $antigo = (array) ($antes[$servico][$uf] ?? []);
                $entraram = array_diff($lista, $antigo);
                $sairam = array_diff($antigo, $lista);

                if ($entraram === [] && $sairam === []) {
                    continue;
                }

                $this->newLine();
                $this->line("  <fg=cyan>{$servico}/{$uf}</>");
                foreach ($entraram as $nome) {
                    $this->line("    <fg=green>+ {$nome}</>");
                }
                // Saída é o caso que dói: a vitrine continuava prometendo até alguém reparar.
                foreach ($sairam as $nome) {
                    $this->line("    <fg=red>- {$nome}</>");
                }
            }
        }
    }
}
