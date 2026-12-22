<?php

namespace App\Services\Investigacao;

use App\Support\Documento;
use App\Support\TelefoneBr;
use Illuminate\Support\Facades\DB;

final class DonosDosAlvos
{
    private const FONTES = ['telefone' => 'titular_telefone', 'placa' => 'confirmacao_veicular'];

    private function valor(string $tipo, ?string $dado): string
    {
        return $tipo === 'telefone' ? TelefoneBr::canonico($dado)
            : strtoupper(str_replace([' ', '-'], '', (string) $dado));
    }

    /** A consulta pode ter entrado no acervo antes do cadastro do alvo. */
    public function aoGuardar(int $conta, object $alvo): void
    {
        $fonte = self::FONTES[$alvo->tipo] ?? null;
        if (! $fonte) {
            return;
        }

        $telefone = $alvo->tipo === 'telefone';
        $campo = $telefone ? 'titular_documento' : 'proprietario_documento';
        $origens = DB::table('pessoa_origens as o')
            ->join('pessoas as p', fn ($j) => $j->on('p.id', 'o.pessoa_id')->on('p.user_id', 'o.user_id'))
            ->join('consulta_resultados as r', DB::raw('r.id::text'), 'o.referencia')
            ->join('consulta_lotes as l', fn ($j) => $j->on('l.id', 'r.consulta_lote_id')->on('l.user_id', 'o.user_id'))
            ->where(['o.user_id' => $conta, 'o.tipo' => 'vinculo', 'o.fonte' => $fonte, 'r.status' => 'sucesso',
                'o.papel' => $telefone ? 'Titular indicado' : 'Proprietário'])
            ->whereNull('o.investigacao_id')
            ->selectRaw("o.pessoa_id, p.documento, r.resultado_dados #>> ?::text[] titular,
                coalesce(nullif(r.resultado_dados #>> ?::text[], ''), r.resultado_dados #>> ?::text[]) dado",
                ["{{$fonte},{$campo}}", "{{$fonte},{$alvo->tipo}}", "{_alvo_contexto,{$alvo->tipo}}"])
            ->orderByDesc('r.id')->cursor();

        foreach ($origens as $origem) {
            if ($this->valor($alvo->tipo, $origem->dado) === $alvo->valor
                && Documento::normalizar($origem->titular) === $origem->documento) {
                DB::table('alvos')->where(['user_id' => $conta, 'id' => $alvo->id])->update(['pessoa_id' => $origem->pessoa_id]);

                return;
            }
        }
    }

    /** O bloco já está em ordem de resultado. Usar o último dono confirmado por chave. */
    public function aoSincronizar(int $conta, array $registros): bool
    {
        $donos = [];
        foreach ($registros as $r) {
            if (! isset($r['alvo'])) {
                continue;
            }

            $tipo = array_search($r['fonte'], self::FONTES, true);
            $valor = $this->valor($tipo, $r['alvo']);
            $donos[$tipo.':'.$valor] = ['tipo' => $tipo, 'valor' => $valor, 'documento' => $r['documento']];
        }

        return $donos && DB::affectingStatement(<<<'SQL'
            UPDATE alvos a SET pessoa_id = p.id
            FROM jsonb_to_recordset(?::jsonb) AS d(tipo text, valor text, documento text)
            JOIN pessoas p ON p.documento = d.documento
            WHERE a.user_id = ? AND p.user_id = a.user_id
                AND a.tipo = d.tipo AND a.valor = d.valor AND a.pessoa_id IS DISTINCT FROM p.id
            SQL, [json_encode(array_values($donos), JSON_THROW_ON_ERROR), $conta]) > 0;
    }
}
