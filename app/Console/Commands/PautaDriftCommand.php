<?php

namespace App\Console\Commands;

use App\Models\ConsultaKit;
use App\Models\ConsultaPergunta;
use App\Services\Advocacia\CatalogoPautas;
use App\Services\Advocacia\CatalogoPerguntas;
use App\Support\Consultas\Pauta;
use Illuminate\Console\Command;

/**
 * Avisa quando um kit nascido de pauta ficou atrás (ou à frente) da pauta de hoje, e quando a
 * cobertura declarada de uma pergunta já não vale.
 *
 * Kit tem preço fechado: o snapshot de `fontes` nunca se move sozinho. Este comando SÓ LÊ — não
 * corrige, não grava, não toca em preço — e sai 0 sempre: é aviso, não gate.
 */
class PautaDriftCommand extends Command
{
    protected $signature = 'pauta:drift';

    protected $description = 'Avisa os kits cujo snapshot de fontes divergiu da pauta de origem e as coberturas declaradas que venceram (somente leitura)';

    public function handle(CatalogoPautas $pautas, CatalogoPerguntas $perguntas): int
    {
        $kits = ConsultaKit::whereNotNull('pauta_id')->with('pauta')->orderBy('id')->get();
        $avisos = 0;

        foreach ($kits as $kit) {
            $pauta = $kit->pauta ? $pautas->de($kit->pauta->chave) : null;
            if ($pauta === null) {
                $this->warn("Kit {$kit->nome} (#{$kit->id}): a pauta de origem saiu do ar ou foi desativada.");
                $avisos++;

                continue;
            }

            $snapshot = array_values((array) $kit->fontes);
            [$hoje, $tipoAlvo] = $this->conjuntoDeHoje($pautas, $pauta, $snapshot);
            $faltam = array_values(array_diff($hoje, $snapshot));
            $sobram = array_values(array_diff($snapshot, $hoje));
            if ($faltam === [] && $sobram === []) {
                continue;
            }

            $partes = [];
            if ($faltam !== []) {
                $partes[] = 'a pauta tem e o kit não: '.implode(', ', $faltam);
            }
            if ($sobram !== []) {
                $partes[] = 'o kit tem e a pauta não: '.implode(', ', $sobram);
            }
            $alvo = $tipoAlvo !== null ? ", alvo {$tipoAlvo}" : '';
            $this->line("Kit {$kit->nome} (#{$kit->id}, pauta {$pauta->chave}{$alvo}): ".implode(' | ', $partes));
            $avisos++;
        }

        $avisos += $this->coberturaVencida($perguntas);

        $this->info($avisos === 0
            ? 'Nenhum kit atrás da pauta e nenhuma cobertura vencida.'
            : "{$avisos} aviso(s). Nada foi alterado; reedite o kit com recongelar para aceitar, ou limpe a cobertura em /app/admin/perguntas.");

        return self::SUCCESS;
    }

    /**
     * Conjunto da pauta HOJE, para comparar com o snapshot.
     *
     * O kit não guarda o tipo de alvo com que foi congelado, e pauta sem `tipo_pessoa` tem um
     * conjunto por tipo — então compara-se com o MAIS PRÓXIMO do snapshot e o aviso diz qual. Sem
     * isto, todo kit de pauta sem tipo acusaria drift para sempre, e aviso que sempre dispara
     * ninguém lê.
     *
     * @param  list<string>  $snapshot
     * @return array{0: list<string>, 1: ?string}
     */
    private function conjuntoDeHoje(CatalogoPautas $pautas, Pauta $pauta, array $snapshot): array
    {
        if ($pauta->tipoPessoa !== null) {
            return [$pautas->fontesDoKit($pauta, $pauta->tipoPessoa), null];
        }

        $melhor = null;
        foreach (['PF', 'PJ'] as $tipo) {
            $fontes = $pautas->fontesDoKit($pauta, $tipo);
            $distancia = count(array_diff($fontes, $snapshot)) + count(array_diff($snapshot, $fontes));
            if ($melhor === null || $distancia < $melhor[2]) {
                $melhor = [$fontes, $tipo, $distancia];
            }
        }

        return [$melhor[0], $melhor[1]];
    }

    /**
     * Pergunta que DECLARA `sem_entrega` e cuja fonte voltou a entregar. A cobertura gravada na tela
     * é de mão única: `semEntrega()` já para de devolvê-la (certo), mas a linha do banco segue
     * dizendo que não entregamos, e é ela que a tela admin mostra. Só aviso — quem limpa é a tela.
     */
    private function coberturaVencida(CatalogoPerguntas $perguntas): int
    {
        $avisos = 0;
        foreach (ConsultaPergunta::where('cobertura', 'sem_entrega')->orderBy('chave')->get() as $linha) {
            $fontes = array_values((array) $linha->fontes);
            if ($fontes === []) {
                continue;
            }
            foreach (['PF', 'PJ'] as $tipo) {
                $entregam = array_keys($perguntas->estadoDasQueEntregam($fontes, $tipo, null));
                if ($entregam === []) {
                    continue;
                }
                $this->warn("Pergunta {$linha->chave}: a cobertura gravada diz sem_entrega, mas "
                    .implode(', ', $entregam)." entrega em {$tipo}. Limpe a cobertura em /app/admin/perguntas.");
                $avisos++;
                break;
            }
        }

        return $avisos;
    }
}
