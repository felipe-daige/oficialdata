<?php

namespace App\Services\Relatorios;

use App\Actions\Clientes\GarantirEmpresaPropria;
use App\Models\Cliente;
use App\Models\Participante;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Support\Consultas\FichaAlvoDescoberto;
use App\Support\EscopoConsulta;
use App\Support\PapelParticipante;

/**
 * O alvo dos lotes do relatório: o cadastro da conta (Cliente ou Participante) e o array que o
 * `ProcessarConsultaJob` recebe.
 *
 * Reaproveita o cadastro existente pelo documento — o relatório não pode duplicar o CNPJ que o
 * escritório já acompanha. Sem cadastro, nasce Participante INVESTIGADO ligado à empresa própria,
 * pela mesma porta do titular automático (`FichaAlvoDescoberto`), com a finalidade LGPD gravada.
 */
class AlvoRelatorio
{
    public function __construct(private GarantirEmpresaPropria $empresaPropria) {}

    /** @return array{tipo: string, id: int} */
    public function resolver(User $owner, string $documento, string $tipoPessoa, ?string $nome, string $finalidade): array
    {
        if ($cliente = Cliente::where('user_id', $owner->id)->where('documento', $documento)->first()) {
            return ['tipo' => 'cliente', 'id' => (int) $cliente->id];
        }

        if ($participante = Participante::where('user_id', $owner->id)->where('documento', $documento)->first()) {
            return ['tipo' => 'participante', 'id' => (int) $participante->id];
        }

        $dono = $this->empresaPropria->execute($owner);

        // Conta sem documento próprio não tem empresa própria para ser dona do participante (a FK
        // é obrigatória): o alvo vira Cliente da conta, que não depende de ninguém.
        if ($dono === null) {
            $nomeLimpo = $nome !== null && trim($nome) !== '' ? trim($nome) : null;
            $cliente = Cliente::create([
                'user_id' => $owner->id,
                'tipo_pessoa' => $tipoPessoa,
                'documento' => $documento,
                'nome' => $nomeLimpo,
                'razao_social' => $tipoPessoa === 'PJ' ? $nomeLimpo : null,
                'origem_tipo' => 'MANUAL',
                'origem_ref' => FichaAlvoDescoberto::origemRef($tipoPessoa, $finalidade, null, ['relatorio' => true]),
                'ativo' => true,
            ]);

            return ['tipo' => 'cliente', 'id' => (int) $cliente->id];
        }

        $participante = FichaAlvoDescoberto::criarParticipante(
            $owner,
            $tipoPessoa,
            $documento,
            $nome !== null && trim($nome) !== '' ? trim($nome) : null,
            (int) $dono?->id,
            $finalidade,
            PapelParticipante::INVESTIGADO,
            extraOrigem: ['relatorio' => true],
        );

        return ['tipo' => 'participante', 'id' => (int) $participante->id];
    }

    /**
     * O array de alvo de UM lote. A UF é a do lote (cada UF tem o seu), marcada como ESCOLHIDA
     * para o cadastral da Receita não reescrevê-la dentro do job.
     *
     * @param  array<string, mixed>  $extra  campos a mais (birthdate, nome_busca, municipio)
     * @return array<string, mixed>
     */
    public function montar(RelatorioPedido $pedido, string $uf, array $extra = []): array
    {
        $ident = (array) ($pedido->dados_identificacao ?? []);
        $pf = $pedido->tipo_pessoa === 'PF';
        $nome = (string) ($ident['nome'] ?? $pedido->nome_informado ?? '');
        $uf = strtoupper($uf);

        $municipio = $extra['municipio'] ?? (
            strtoupper((string) ($ident['uf'] ?? '')) === $uf ? ($ident['municipio'] ?? null) : null
        );

        $escopo = array_filter(['uf' => $uf, 'municipio' => $municipio]);

        return array_merge([
            'tipo' => (string) $pedido->alvo_tipo,
            'id' => (int) $pedido->alvo_id,
            'tipo_pessoa' => $pedido->tipo_pessoa,
            'documento' => $pedido->documento,
            'cpf' => $pf ? $pedido->documento : null,
            'cnpj' => $pf ? null : $pedido->documento,
            'uf' => $uf,
            'municipio' => $municipio,
            EscopoConsulta::CHAVE_ESCOLHIDOS => EscopoConsulta::escolhidos($escopo),
            'razao_social' => $pf ? null : ($nome !== '' ? $nome : null),
            'nome' => $nome,
            'birthdate' => (string) ($ident['nascimento_iso'] ?? ''),
            'rg' => (string) ($ident['rg'] ?? ''),
            'rg_digito' => (string) ($ident['rg_digito'] ?? ''),
            'cin_expedicao' => (string) ($ident['cin_expedicao'] ?? ''),
            'genero' => (string) ($ident['genero'] ?? ''),
            'nome_pai' => (string) ($ident['nome_pai'] ?? ''),
            'nome_mae' => (string) ($ident['nome_mae'] ?? ''),
            'data_inicio_atividade' => (string) ($ident['data_inicio_atividade'] ?? ''),
        ], $extra);
    }
}
