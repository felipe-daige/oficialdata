<?php

namespace App\Console\Commands;

use App\Models\AccountActivityLog;
use App\Support\TrilhaConta;
use Illuminate\Console\Command;

/**
 * Poda a trilha das contas (docs/plataforma/multiusuario.md).
 *
 * `account_activity_logs` ganhou linha por PÁGINA ABERTA quando a trilha deixou de ser só
 * eventos de equipe. Uma conta com 5 pessoas trabalhando o dia inteiro produz milhares de
 * linhas por mês — sem poda, a tabela cresce para sempre e a tela que ela alimenta olha, na
 * pergunta mais longa, 90 dias.
 *
 * ⚠️ **Duas retenções, de propósito.** Navegação e download envelhecem rápido: ninguém pergunta
 * que página alguém abriu há 6 meses. Já os eventos de EQUIPE (convite, papel, remoção, teto de
 * gasto) e de CONSUMO são prova de quem autorizou o quê e de para onde foi o dinheiro — esses
 * ficam muito mais tempo. Podar tudo pela mesma régua apagaria a única evidência de uma troca
 * de permissão contestada.
 */
class PodarTrilhaContaCommand extends Command
{
    protected $signature = 'trilha:podar
        {--dias= : Retenção da navegação em dias (default: trilha.retencao_navegacao_dias)}
        {--dias-auditoria= : Retenção de equipe e consumo (default: trilha.retencao_auditoria_dias)}';

    protected $description = 'Remove registros antigos da trilha de atividade das contas';

    public function handle(): int
    {
        $dias = (int) ($this->option('dias') ?: config('trilha.retencao_navegacao_dias', 120));
        $diasAuditoria = (int) ($this->option('dias-auditoria') ?: config('trilha.retencao_auditoria_dias', 730));

        if ($dias < 1 || $diasAuditoria < 1) {
            $this->error('Retenção precisa ser de pelo menos 1 dia.');

            return self::FAILURE;
        }

        $efemeras = array_merge(
            TrilhaConta::acoesDoGrupo(TrilhaConta::GRUPO_NAVEGACAO),
            TrilhaConta::acoesDoGrupo(TrilhaConta::GRUPO_ARQUIVOS),
            TrilhaConta::acoesDoGrupo(TrilhaConta::GRUPO_DADOS),
        );

        $navegacao = AccountActivityLog::where('created_at', '<', now()->subDays($dias))
            ->whereIn('acao', $efemeras)
            ->delete();

        // Tudo o que não está na lista efêmera cai na régua longa — inclusive ação NOVA ainda
        // não mapeada no vocabulário. É o erro certo de se cometer: guardar demais é caro,
        // apagar cedo demais é irreversível.
        $auditoria = AccountActivityLog::where('created_at', '<', now()->subDays($diasAuditoria))
            ->whereNotIn('acao', $efemeras)
            ->delete();

        $this->info("Trilha podada: {$navegacao} de navegação/arquivo/alteração (> {$dias}d) e {$auditoria} de equipe/consumo (> {$diasAuditoria}d).");

        return self::SUCCESS;
    }
}
