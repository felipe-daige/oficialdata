<?php

namespace App\Support;

use App\Models\User;

/**
 * QUEM PEDE a certidão — o dono da conta —, injetado no alvo das fontes que o exigem.
 *
 * 🔴 Fonte única de três pontos que chamam a origem por caminhos diferentes: o
 * `ProcessarConsultaJob` (todo lote), o `consultas:backfill-fonte` (re-execução) e o
 * `consulta:smoke-fonte` (medição). Os três copiavam a leitura de `users.cpf` à mão, e o TRT18
 * trouxe um SEGUNDO campo — o nome do requerente (smoke de 2026-09-11, `606` billable: "'cpf' ou
 * 'cnpj', 'cpf_requerente' e 'nome_requerente' devem ser informado"). Com três cópias, bastava uma
 * esquecer o nome para comprar o mesmo `606`.
 *
 * Não é dado do ALVO: por isso fica fora da allowlist de `_alvo_contexto` e é reinjetado a cada
 * execução, a partir do usuário.
 */
final class SolicitanteConta
{
    /**
     * Preenche `cpf_solicitante`, `nome_solicitante`, `email_solicitante` e
     * `telefone_solicitante` que ainda não vieram no alvo. E-mail e telefone entraram com a CND
     * Municipal de São Bernardo do Campo/SP (2026-09-30), que exige os quatro do requerente.
     *
     * @param  array<string, mixed>  $alvo
     * @return array<string, mixed>
     */
    public static function injetar(array $alvo, ?int $userId): array
    {
        $faltaCpf = empty($alvo['cpf_solicitante']);
        $faltaNome = empty($alvo['nome_solicitante']);
        $faltaEmail = empty($alvo['email_solicitante']);
        $faltaTelefone = empty($alvo['telefone_solicitante']);

        if (($userId ?? 0) <= 0 || (! $faltaCpf && ! $faltaNome && ! $faltaEmail && ! $faltaTelefone)) {
            return $alvo;
        }

        $user = User::query()->whereKey($userId)->first(['id', 'cpf', 'name', 'sobrenome', 'email', 'telefone']);

        if ($user === null) {
            return $alvo;
        }

        if ($faltaCpf && ! empty($user->cpf)) {
            $alvo['cpf_solicitante'] = Cpf::digitos((string) $user->cpf);
        }

        $nome = trim((string) preg_replace('/\s+/', ' ', (string) $user->name.' '.(string) $user->sobrenome));

        if ($faltaNome && $nome !== '') {
            $alvo['nome_solicitante'] = $nome;
        }

        if ($faltaEmail && ! empty($user->email)) {
            $alvo['email_solicitante'] = (string) $user->email;
        }

        $telefone = preg_replace('/\D/', '', (string) $user->telefone);
        if ($faltaTelefone && $telefone !== '') {
            $alvo['telefone_solicitante'] = $telefone;
        }

        return $alvo;
    }
}
