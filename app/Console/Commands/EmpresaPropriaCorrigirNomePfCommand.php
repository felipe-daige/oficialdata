<?php

namespace App\Console\Commands;

use App\Actions\Clientes\GarantirEmpresaPropria;
use App\Models\Cliente;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Corrige a empresa própria PF que nasceu com o nome do ESCRITÓRIO no lugar do nome da pessoa.
 *
 * O cadastro antigo gravava o campo "empresa" como nome do cliente próprio mesmo quando o
 * documento era CPF — a dona via "Devecchi Advocacia" com o próprio CPF na lista de alvos e não
 * se reconhecia (2026-10-02). Regra nova em `GarantirEmpresaPropria::nomes()`; isto alinha o
 * que já existia.
 *
 * Só mexe quando o CPF da empresa própria É o do usuário (`cpf` ou `cnpj` da conta): se o
 * documento for de outra pessoa, o nome do usuário estaria errado lá também.
 *
 *   php artisan empresa-propria:corrigir-nome-pf            # ensaio (não grava)
 *   php artisan empresa-propria:corrigir-nome-pf --aplicar
 */
class EmpresaPropriaCorrigirNomePfCommand extends Command
{
    protected $signature = 'empresa-propria:corrigir-nome-pf'
        .' {--user= : restringe a um usuário}'
        .' {--aplicar : grava (sem isto é ENSAIO, só mostra o que faria)}';

    protected $description = 'Empresa própria PF passa a ter o nome da pessoa; o escritório vai para nome fantasia';

    public function handle(): int
    {
        $aplicar = (bool) $this->option('aplicar');
        $corrigidos = 0;

        Cliente::query()
            ->where('is_empresa_propria', true)
            ->where('tipo_pessoa', 'PF')
            ->when($this->option('user'), fn ($q, $u) => $q->where('user_id', (int) $u))
            ->orderBy('id')
            ->each(function (Cliente $cliente) use ($aplicar, &$corrigidos) {
                $user = User::find($cliente->user_id);
                if (! $user || ! in_array($cliente->documento, array_filter([$user->cpf, $user->cnpj]), true)) {
                    return;
                }

                $pessoa = GarantirEmpresaPropria::nomeDaPessoa($user);
                if ($pessoa === '' || mb_strtolower((string) $cliente->nome) === mb_strtolower($pessoa)) {
                    return;
                }

                // Nome antigo que JÁ é a pessoa ("cesar", "DIEGO DE MAGALHAES SIMAS"): nada de
                // escritório para guardar — fica o mais completo dos dois, sem nome fantasia.
                // Medido no ensaio de 2026-10-02: 4 dos 12 eram assim.
                if (self::primeiroNome((string) $cliente->nome) === self::primeiroNome($pessoa)) {
                    $completo = mb_strlen(trim((string) $cliente->nome)) >= mb_strlen($pessoa) ? trim((string) $cliente->nome) : $pessoa;
                    if ($completo === $cliente->nome && $cliente->razao_social === $completo) {
                        return;
                    }
                    $novos = ['nome' => $completo, 'razao_social' => $completo];
                } else {
                    $novos = GarantirEmpresaPropria::nomes('PF', $cliente->nome_fantasia ?: $cliente->nome, $pessoa);
                }
                $this->line(sprintf('cliente #%d (user %d): "%s" → "%s" (fantasia: %s)',
                    $cliente->id, $user->id, $cliente->nome, $novos['nome'], $novos['nome_fantasia'] ?? '—'));

                if ($aplicar) {
                    $cliente->forceFill($novos)->save();
                }
                $corrigidos++;
            });

        $this->info(($aplicar ? 'Corrigidos: ' : 'Seriam corrigidos (ensaio): ').$corrigidos);

        return self::SUCCESS;
    }

    private static function primeiroNome(string $nome): string
    {
        $ascii = \Illuminate\Support\Str::ascii(mb_strtolower(trim($nome)));

        return explode(' ', $ascii)[0] ?? '';
    }
}
