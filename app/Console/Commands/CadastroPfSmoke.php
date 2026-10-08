<?php

namespace App\Console\Commands;

use App\Services\Rpa\RpaClient;
use Illuminate\Console\Command;

/**
 * Consulta a situação cadastral de CPF pelo robô próprio SEM cobrar saldo nem persistir — o gate que
 * decide o flip da fonte `cadastro_pf` para `rpa_cadastro_pf`. Chama o RpaClient direto, fora do
 * pipeline de lote (que é quem cobra e grava). Ver docs/provedores/receita-federal/cadastro-pf.md §Smoke.
 */
class CadastroPfSmoke extends Command
{
    protected $signature = 'cadastro-pf:smoke {cpf} {nascimento : ddmmaaaa}';

    protected $description = 'Consulta a situação cadastral de CPF pelo robô próprio SEM cobrar nem persistir.';

    public function handle(RpaClient $rpa): int
    {
        $r = $rpa->cadastroPfConsultar((string) $this->argument('cpf'), (string) $this->argument('nascimento'));
        $estado = (string) ($r['estado'] ?? '—');

        $this->line("estado: {$estado}");

        foreach (['situacao', 'nome', 'cpf', 'data_nascimento', 'data_inscricao', 'ano_obito', 'codigo_controle', 'arquivo', 'mensagem'] as $campo) {
            if (isset($r[$campo]) && $r[$campo] !== '') {
                $this->line("{$campo}: {$r[$campo]}");
            }
        }

        return in_array($estado, ['SUCESSO', 'NAO_ENCONTRADO'], true) ? self::SUCCESS : self::FAILURE;
    }
}
