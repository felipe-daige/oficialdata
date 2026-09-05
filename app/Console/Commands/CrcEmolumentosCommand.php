<?php

namespace App\Console\Commands;

use App\Support\Consultas\EmolumentoCrc;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Confere a tabela de emolumentos da certidão de óbito contra a origem.
 *
 * 🔴 Existe porque a tabela de custas de cada estado muda por resolução, tipicamente em 1º de
 * janeiro, e número velho aqui **não dá erro**: vende abaixo do custo, calado, e a diferença sai do
 * nosso caixa. É a mesma armadilha da UFEMG na certidão florestal.
 *
 * A leitura da origem é OPT-IN (`CRC_CONSULTA_PRECO_PUBLICO`), e isso é decisão consciente: o termo
 * de uso do portal veda "acessar por método diferente da interface", e essa vedação não distingue
 * tabela de preço de consulta de dado. Desligado — que é o padrão — o comando imprime a tabela
 * local e a data da medição, e o operador confere a olho no portal uma vez por ano.
 */
class CrcEmolumentosCommand extends Command
{
    protected $signature = 'crc:emolumentos {--verificar : consulta a origem e mostra o que divergiu}';

    protected $description = 'Tabela de emolumentos da certidão de óbito por UF (e conferência opcional contra a origem)';

    public function handle(): int
    {
        $tabela = (array) config('crc.emolumentos_uf', []);
        if ($tabela === []) {
            $this->error('Tabela vazia — `certidao_obito` fica indisponível até haver emolumento.');

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Tabela local: %d UFs, medida em %s. Busca: R$ %s. Piso de margem: R$ %s.',
            count($tabela),
            (string) config('crc.emolumentos_medidos_em', '?'),
            number_format((float) config('crc.busca_reais', 0), 2, ',', '.'),
            number_format((float) config('crc.margem_piso_reais', 0), 2, ',', '.'),
        ));

        if (! $this->option('verificar')) {
            $this->linhaTabela($tabela);
            $this->comment('Para conferir contra a origem: --verificar (exige CRC_CONSULTA_PRECO_PUBLICO=true).');

            return self::SUCCESS;
        }

        if (! config('crc.consulta_preco_publico', false)) {
            $this->warn('Conferência automática DESLIGADA (CRC_CONSULTA_PRECO_PUBLICO=false).');
            $this->line('Confira a olho em https://www.registrocivil.org.br e atualize config/crc.php.');

            return self::SUCCESS;
        }

        $divergiu = 0;
        foreach ($tabela as $uf => $local) {
            $origem = $this->emolumentoNaOrigem((string) $uf);
            if ($origem === null) {
                $this->warn(sprintf('%s: origem não respondeu — tabela local mantida.', $uf));

                continue;
            }

            if (abs($origem - (float) $local) >= 0.01) {
                $divergiu++;
                $this->line(sprintf(
                    '<fg=yellow>%s</> local R$ %s → origem R$ %s',
                    $uf,
                    number_format((float) $local, 2, ',', '.'),
                    number_format($origem, 2, ',', '.'),
                ));
            }
        }

        // 🔴 O comando NÃO reescreve o config sozinho. Preço é dinheiro: a mudança entra por commit,
        // com a data da medição atualizada, para o histórico dizer desde quando cobramos o quê.
        $this->info($divergiu === 0
            ? 'Nenhuma divergência. Tabela em dia.'
            : sprintf('%d UF(s) divergiram — atualize config/crc.php e a data da medição.', $divergiu));

        return self::SUCCESS;
    }

    /** `null` = origem muda ou resposta fora do formato. Nunca 0: zero viraria fonte indisponível. */
    private function emolumentoNaOrigem(string $uf): ?float
    {
        $uf = EmolumentoCrc::normalizar($uf);
        if ($uf === null) {
            return null;
        }

        try {
            $resposta = Http::timeout(20)
                ->acceptJson()
                ->post(rtrim((string) config('crc.api_base'), '/').'/valores/certidao/uf', ['uf' => $uf]);
        } catch (\Throwable) {
            return null;
        }

        if (! $resposta->successful()) {
            return null;
        }

        // A origem devolve `[{"valor":"45,96"}]` — vírgula decimal, string, dentro de lista.
        $valor = data_get($resposta->json(), '0.valor');
        if (! is_string($valor) && ! is_numeric($valor)) {
            return null;
        }

        $numero = (float) str_replace(',', '.', str_replace('.', '', (string) $valor));

        return $numero > 0 ? round($numero, 2) : null;
    }

    private function linhaTabela(array $tabela): void
    {
        asort($tabela);
        $linhas = [];
        foreach ($tabela as $uf => $valor) {
            $linhas[] = [$uf, 'R$ '.number_format((float) $valor, 2, ',', '.')];
        }
        $this->table(['UF', 'Emolumento'], $linhas);
    }
}
