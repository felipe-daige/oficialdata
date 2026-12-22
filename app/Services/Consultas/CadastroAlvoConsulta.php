<?php

namespace App\Services\Consultas;

use App\Models\Cliente;
use App\Models\Investigacao;
use App\Models\Participante;
use App\Models\User;
use App\Services\Clearance\CnpjMascaradoResolver;
use App\Services\PrivCpfDataService;
use App\Support\Cnpj;
use App\Support\Consultas\FichaAlvoDescoberto;
use App\Support\Cpf;
use App\Support\Documento;
use App\Support\VinculoParticipante;
use Illuminate\Support\Facades\DB;

/** Identidade comum à consulta avulsa, ao canvas e ao Estúdio. */
final class CadastroAlvoConsulta
{
    /**
     * Só o documento da investigação pode determinar a raiz. O vínculo do caso
     * anterior à FK é recuperado sem promover nem trocar o dono de um participante.
     *
     * @return array{Cliente|Participante|null, ?string, ?Cliente}
     */
    public function identificar(User $user, string $documento, ?Investigacao $caso, ?string $associacao = null): array
    {
        $chave = ['user_id' => $user->id, 'documento' => $documento];
        $existente = Cliente::where($chave)->first() ?? Participante::where($chave)->first();
        if (! $caso) {
            return [$existente, $associacao, null];
        }

        $raiz = $caso->alvoEhCpfMascarado() ? '' : Documento::normalizar($caso->alvo_documento);
        $principal = $raiz !== '' && $raiz === $documento;
        $clienteRaiz = $principal && $existente instanceof Cliente ? $existente : null;
        if (! $clienteRaiz && $caso->alvo_cliente_id) {
            $clienteRaiz = Cliente::where('user_id', $user->id)->find($caso->alvo_cliente_id);
        }
        if (! $clienteRaiz && $raiz !== '') {
            $clienteRaiz = Cliente::where('user_id', $user->id)->where('documento', $raiz)->first();
        }
        if ($clienteRaiz && $caso->alvo_cliente_id !== $clienteRaiz->id) {
            $caso->forceFill(['alvo_cliente_id' => $clienteRaiz->id])->save();
        }

        return [$existente, $principal ? VinculoParticipante::NOVO_CLIENTE : VinculoParticipante::CLIENTE, $clienteRaiz];
    }

    public function erroFinalidade(string $tipoPessoa, string $finalidade): ?string
    {
        $min = (int) config('advocacia.sensivel.finalidade_min', 10);
        if ($tipoPessoa === 'PF' && mb_strlen($finalidade) < $min) {
            return "Cadastrar uma pessoa física exige declaração de finalidade (mínimo {$min} caracteres), "
                .'base legal LGPD para o tratamento do dado pessoal.';
        }

        return null;
    }

    /** Cria ou promove a raiz e a vincula ao caso na mesma transação. */
    public function criarCliente(
        User $user,
        string $tipoPessoa,
        string $documento,
        ?string $nome,
        string $finalidade,
        ?Investigacao $investigacao = null,
    ): Cliente {
        return DB::transaction(function () use (
            $user,
            $tipoPessoa,
            $documento,
            $nome,
            $finalidade,
            $investigacao,
        ) {
            $clienteCriado = Cliente::create([
                'user_id' => $user->id,
                'tipo_pessoa' => $tipoPessoa,
                'documento' => $documento,
                'nome' => $nome,
                'razao_social' => $tipoPessoa === 'PJ' ? $nome : null,
                'origem_tipo' => $investigacao ? 'INVESTIGACAO' : 'MANUAL',
                'origem_ref' => FichaAlvoDescoberto::origemRef($tipoPessoa, $finalidade, $investigacao),
                'ativo' => true,
            ]);

            if ($investigacao) {
                $investigacao->forceFill(['alvo_cliente_id' => $clienteCriado->id])->save();
            }

            return $clienteCriado;
        });
    }

    /**
     * Classifica um documento digitado como alvo: normaliza dígitos, deriva o tipo e valida DV +
     * máscara. A MÁSCARA é checada ANTES do DV — a contraparte mascarada (prefixo 00000) tem DV
     * inválido de propósito, então `Cnpj::valido` a rejeitaria como "inválido" e o motivo real se
     * perderia. Fonte única de `resolverAlvo` (1-a-1) e `resolverAlvosEmLote` (massa).
     *
     * @return array{documento: ?string, tipo_pessoa: ?string, motivo: ?string}
     */
    public function classificar(string $bruto): array
    {
        $doc = Documento::normalizar($bruto);
        $len = strlen($doc);

        if ($len === 11) {
            return Cpf::valido($doc)
                ? ['documento' => $doc, 'tipo_pessoa' => 'PF', 'motivo' => null]
                : ['documento' => null, 'tipo_pessoa' => null, 'motivo' => 'CPF inválido'];
        }

        if ($len === 14) {
            if (app(CnpjMascaradoResolver::class)->estaMascarado($doc)) {
                return ['documento' => null, 'tipo_pessoa' => null, 'motivo' => 'Documento mascarado'];
            }

            return Cnpj::valido($doc)
                ? ['documento' => $doc, 'tipo_pessoa' => 'PJ', 'motivo' => null]
                : ['documento' => null, 'tipo_pessoa' => null, 'motivo' => 'CNPJ inválido'];
        }

        return ['documento' => null, 'tipo_pessoa' => null, 'motivo' => 'Nem CPF (11) nem CNPJ (14 dígitos)'];
    }

    /** Consulta em lote sem gravar. A ordem dos documentos é a ordem das fichas na cotação. */
    public function localizarLote(User $user, array $docsValidos, array $invalidos = []): array
    {
        // Match em batch (2 queries de alvos + 1 de perfis PF), não N. Cliente vence participante.
        $clientes = $docsValidos === [] ? collect() : Cliente::where('user_id', $user->id)
            ->whereIn('documento', $docsValidos)->get()->keyBy('documento');
        $participantes = $docsValidos === [] ? collect() : Participante::where('user_id', $user->id)
            ->whereIn('documento', $docsValidos)->get()->keyBy('documento');
        $perfisPf = app(PrivCpfDataService::class)->identidadesConhecidas(
            array_values(array_filter($docsValidos, fn (string $doc) => strlen($doc) === 11)),
        );

        $encontrados = [];
        $naoEncontrados = [];

        foreach ($docsValidos as $doc) {
            $tipoPessoa = strlen($doc) === 11 ? 'PF' : 'PJ';
            $perfilPf = $perfisPf[$doc] ?? [];

            if ($cliente = $clientes->get($doc)) {
                $encontrados[] = $this->itemAlvoLote($cliente, 'cliente', $doc, $tipoPessoa, $perfilPf);
            } elseif ($participante = $participantes->get($doc)) {
                $encontrados[] = $this->itemAlvoLote($participante, 'participante', $doc, $tipoPessoa, $perfilPf);
            } else {
                $naoEncontrados[] = ['documento' => $doc, 'tipo_pessoa' => $tipoPessoa];
            }
        }

        return [
            'success' => true,
            'encontrados' => $encontrados,
            'nao_encontrados' => $naoEncontrados,
            'invalidos' => $invalidos,
            'resumo' => [
                'encontrados' => count($encontrados),
                'nao_encontrados' => count($naoEncontrados),
                'invalidos' => count($invalidos),
            ],
        ];
    }

    private function itemAlvoLote(
        Cliente|Participante $alvo,
        string $tipo,
        string $documento,
        string $tipoPessoa,
        array $perfilPf = [],
    ): array {
        $nome = trim((string) ($alvo->razao_social ?? '')) ?: (trim((string) ($alvo->nome ?? '')) ?: null);

        $item = [
            'tipo' => $tipo,
            'id' => $alvo->id,
            'documento' => $documento,
            'tipo_pessoa' => $tipoPessoa,
            'nome' => $nome,
            // Escopo territorial do cadastro — o default de "onde consultar" no card do alvo.
            'uf' => trim((string) ($alvo->uf ?? '')) ?: null,
            'municipio' => trim((string) ($alvo->municipio ?? '')) ?: null,
            'is_empresa_propria' => $tipo === 'cliente' ? (bool) ($alvo->is_empresa_propria ?? false) : false,
        ];

        if ($tipoPessoa === 'PF') {
            $item['dados_pf'] = (object) ($perfilPf['dados_pf'] ?? []);
            $item['nome_oficial_conhecido'] = (bool) ($perfilPf['nome_oficial_conhecido'] ?? false);
        }

        return $item;
    }
}
