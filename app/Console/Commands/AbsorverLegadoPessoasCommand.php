<?php

namespace App\Console\Commands;

use App\Support\Documento;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Preenche `pessoas` e o `pessoa_id` das linhas dependentes com o que já existia antes dos
 * gatilhos de `database/sql/pessoa_legado.sql`, que só cuidam das gravações novas.
 *
 * Usa as mesmas funções dos gatilhos, então chega ao mesmo resultado que eles. Reaplicável: a
 * segunda rodada não cria pessoa nem liga linha. "Sem pessoa" conta os clientes e participantes
 * que não viraram pessoa (sem documento ou fora do formato). "Sem par" é a linha que aponta para
 * cliente ou participante e continua sem pessoa: cadastro apagado, documento fora do formato ou
 * cadastro de outra conta.
 *
 *   php artisan pessoas:absorver-legado --dry-run   # faz tudo numa transação e desfaz no fim
 *   php artisan pessoas:absorver-legado
 */
class AbsorverLegadoPessoasCommand extends Command
{
    protected $signature = 'pessoas:absorver-legado'
        .' {--dry-run : faz tudo numa transação e desfaz no fim, com as contagens reais}';

    protected $description = 'Cria as pessoas de clientes e participantes antigos e liga a elas as linhas dependentes';

    private const ALVO_CLIENTE = "CASE WHEN alvo_tipo = 'cliente' THEN alvo_id END";

    private const ALVO_PARTICIPANTE = "CASE WHEN alvo_tipo = 'participante' THEN alvo_id END";

    /**
     * As 14 tabelas dos gatilhos `<tabela>_ligar_pessoa`, com o cliente, o participante e a conta
     * que vão para `oficialdata_pessoa_do_legado`. Sem conta na tabela, vale a do cadastro, como
     * no gatilho.
     */
    private const TABELAS = [
        'consulta_resultados' => ['cliente_id', 'participante_id', 'NULL'],
        'consulta_lote_participantes' => ['NULL', 'participante_id', 'NULL'],
        'certidoes' => ['cliente_id', 'participante_id', 'user_id'],
        'certidao_pedidos' => ['cliente_id', 'participante_id', 'user_id'],
        'processos' => ['cliente_id', 'participante_id', 'user_id'],
        'monitoramento_consultas' => ['cliente_id', 'participante_id', 'user_id'],
        'alertas' => ['cliente_id', 'participante_id', 'user_id'],
        'bens_encontrados' => ['cliente_id', 'participante_id', 'user_id'],
        'monitoramento_assinaturas' => ['cliente_id', 'participante_id', 'user_id'],
        'vigilancias_parte' => ['cliente_id', 'participante_id', 'user_id'],
        'calculos_atualizacao' => ['cliente_id', 'NULL', 'user_id'],
        'calculos_custo_processo' => ['cliente_id', 'NULL', 'user_id'],
        'consulta_pendencias' => [self::ALVO_CLIENTE, self::ALVO_PARTICIPANTE, 'user_id'],
        'relatorio_pedidos' => [self::ALVO_CLIENTE, self::ALVO_PARTICIPANTE, 'user_id'],
    ];

    public function handle(): int
    {
        $ensaio = (bool) $this->option('dry-run');

        if ($ensaio) {
            DB::beginTransaction();
        }
        try {
            $linhas = $this->absorver();
        } finally {
            if ($ensaio) {
                DB::rollBack();
            }
        }

        foreach ($linhas as $linha) {
            $this->line($linha);
        }
        if ($ensaio) {
            $this->info('Ensaio: tudo foi desfeito, nada ficou gravado.');
        }

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function absorver(): array
    {
        $antes = DB::table('pessoas')->count();

        // Cliente primeiro: ele manda na pessoa do mesmo documento.
        DB::statement('SELECT oficialdata_pessoa_de_cliente(id) FROM clientes ORDER BY id');
        DB::statement('SELECT oficialdata_pessoa_de_participante(id) FROM participantes ORDER BY id');

        // Cadastro sem pessoa na conta com o documento dele: sem documento ou fora do formato
        // (ou erro na função, que fica no log do PostgreSQL). Participante com o documento de
        // um cliente da conta fica na pessoa do cliente e não é contado.
        $linhas = [];
        foreach (['clientes', 'participantes'] as $cadastros) {
            $semPessoa = DB::selectOne(<<<SQL
                SELECT count(*) AS n
                  FROM {$cadastros} AS x
                 WHERE NOT EXISTS (SELECT 1 FROM pessoas AS p
                                    WHERE p.user_id = x.user_id AND p.documento = oficialdata_doc_pessoa(x.documento))
                SQL, [], false)->n;
            $linhas[] = "{$cadastros}: sem pessoa {$semPessoa}";
        }

        // Escrever só pessoa_id não dispara os gatilhos `<tabela>_ligar_pessoa` (UPDATE OF das
        // colunas de alvo e de conta).
        $contagens = [];
        foreach (self::TABELAS as $tabela => [$cliente, $participante, $conta]) {
            $contagem = DB::selectOne(<<<SQL
                WITH linhas AS (
                    UPDATE {$tabela}
                       SET pessoa_id = oficialdata_pessoa_do_legado({$cliente}, {$participante}, {$conta})
                     WHERE pessoa_id IS NULL AND (({$cliente}) IS NOT NULL OR ({$participante}) IS NOT NULL)
                    RETURNING pessoa_id
                )
                SELECT count(pessoa_id) AS ligadas, count(*) - count(pessoa_id) AS sem_par FROM linhas
                SQL, [], false); // Grava: nunca na conexão de leitura.
            $contagens[$tabela] = [(int) $contagem->ligadas, (int) $contagem->sem_par];
        }

        // Resultado sem cadastro: só a pessoa que já existe na conta do lote, pelo documento.
        $chave = Documento::sqlChave('r.alvo_documento');
        $contagens['consulta_resultados'][0] += DB::update(<<<SQL
            UPDATE consulta_resultados AS r
               SET pessoa_id = p.id
              FROM consulta_lotes AS l, pessoas AS p
             WHERE r.pessoa_id IS NULL AND r.cliente_id IS NULL AND r.participante_id IS NULL
               AND l.id = r.consulta_lote_id
               AND p.user_id = l.user_id AND p.documento = {$chave}
            SQL);

        foreach ($contagens as $tabela => [$ligadas, $semPar]) {
            $linhas[] = "{$tabela}: ligadas {$ligadas}, sem par {$semPar}";
        }
        $linhas[] = 'pessoas: criadas '.(DB::table('pessoas')->count() - $antes);

        return $linhas;
    }
}
