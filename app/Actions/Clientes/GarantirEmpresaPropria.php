<?php

namespace App\Actions\Clientes;

use App\Models\Cliente;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Garante que o usuário tenha a "empresa própria" — o cadastro que representa ele mesmo em
 * `clientes` (`is_empresa_propria = true`).
 *
 * Existe como Action, e não só dentro do middleware, porque a empresa própria virou o ÚLTIMO
 * degrau de `ParteDoProcesso`: processo não pode nascer sem pasta, e quando não há cliente nem
 * participante a escolher é aqui que ele aterrissa. O middleware
 * (`EnsureEmpresaPropriaExists`) roda em toda request `web` e não tem com quem falar; quem
 * precisa da empresa própria no instante da decisão chama esta Action direto.
 *
 * 🔴 **Sem documento não existe empresa própria, e isso é do schema, não preguiça.**
 * `clientes.documento` é `NOT NULL` com `UNIQUE (user_id, documento)`. Inventar um documento
 * sintético colidiria com o cadastro real do usuário, envenenaria
 * `EntitlementService::firstOrCreateClienteComCap()` (que casa por documento) e mentiria para o
 * agrupamento da varredura, que consulta a origem PELO documento da parte. Quando não há
 * documento esta Action devolve `null` e quem chamou decide — o caminho interativo pede o
 * cadastro ao usuário, a fila só registra.
 *
 * Medido em 2026-09-15: 38 usuários, 25 com empresa própria. Dos 13 sem, NENHUM tem `cnpj`,
 * 2 têm `cpf` e 11 não têm documento nenhum.
 */
class GarantirEmpresaPropria
{
    /**
     * Devolve a empresa própria do usuário, criando-a quando faltar e houver documento.
     *
     * ⚠️ O fallback para `cpf` conserta um ramo morto: o middleware montava
     * `tipo_pessoa = 'PF'` quando não havia `cnpj`, mas gravava `documento = $user->cnpj` — ou
     * seja, o ramo PF nunca chegou a criar ninguém.
     */
    public function execute(User $user): ?Cliente
    {
        if ($existente = $user->empresaPropria()) {
            return $existente;
        }

        $documento = $user->cnpj ?: $user->cpf;

        if (! $documento) {
            Log::warning('Usuário sem documento (CNPJ/CPF) — empresa própria não criada', [
                'user_id' => $user->id,
            ]);

            return null;
        }

        $tipoPessoa = $user->cnpj ? 'PJ' : 'PF';

        try {
            return DB::transaction(fn () => Cliente::create([
                'user_id' => $user->id,
                'tipo_pessoa' => $tipoPessoa,
                'documento' => $documento,
                'nome' => $user->empresa,
                'razao_social' => $tipoPessoa === 'PJ' ? $user->empresa : null,
                'telefone' => $user->telefone,
                'email' => $user->email,
                'is_empresa_propria' => true,
                'ativo' => true,
            ]));
        } catch (\Throwable $e) {
            // Corrida entre duas requests do mesmo usuário cai na unique `(user_id, documento)`:
            // reler é a resposta certa, não estourar.
            if ($jaCriada = $user->empresaPropria()) {
                return $jaCriada;
            }

            Log::error('Falha ao criar empresa própria', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }
}
