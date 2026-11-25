<?php

namespace Tests\Support;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/**
 * Outro escritor da MESMA linha de `consulta_resultados`, intercalado de forma determinística.
 *
 * As fatias da busca nacional rodam em paralelo no mesmo alvo, e há jobs à parte (a imagem da tela
 * no comprovante) gravando na mesma linha. No Postgres, outro processo pode confirmar a escrita
 * dele logo depois de qualquer leitura SEM trava; depois de um `SELECT ... FOR UPDATE`, ele espera
 * o nosso commit. O dublê faz exatamente isso: grava uma chave própria (com `jsonb_set`, como um
 * escritor bem-comportado) depois de cada leitura sem trava da linha, e mais uma quando o código em
 * teste termina. Nenhuma dessas chaves pode sumir.
 */
class EscritorConcorrente
{
    /** @var list<string> */
    public array $gravadas = [];

    private bool $gravando = false;

    private bool $ligado = true;

    private function __construct(private int $resultadoId) {}

    public static function na(int $resultadoId): self
    {
        $escritor = new self($resultadoId);
        DB::listen(fn (QueryExecuted $consulta) => $escritor->depoisDe($consulta->sql));

        return $escritor;
    }

    public function depoisDe(string $sql): void
    {
        $sql = strtolower(ltrim($sql));

        if (! $this->ligado || $this->gravando
            || ! str_starts_with($sql, 'select')
            || ! str_contains($sql, '"consulta_resultados"')
            || str_contains($sql, 'for update')) {
            return;
        }

        $this->gravar();
    }

    /** O código em teste terminou: quem esperava a trava grava agora. */
    public function terminar(): void
    {
        $this->gravar();
        $this->ligado = false;
    }

    private function gravar(): void
    {
        $this->gravando = true;
        $chave = 'outra_fonte_'.(count($this->gravadas) + 1);

        DB::update(
            "UPDATE consulta_resultados SET resultado_dados = jsonb_set(COALESCE(resultado_dados, '{}'::jsonb), ?, ?::jsonb) WHERE id = ?",
            ['{'.$chave.'}', json_encode(['status_consulta' => 'SUCESSO']), $this->resultadoId],
        );

        $this->gravadas[] = $chave;
        $this->gravando = false;
    }
}
