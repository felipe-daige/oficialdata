<?php

namespace App\Actions\Consultas;

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Services\Clearance\CnpjMascaradoResolver;
use App\Services\Consultas\AtualizarFichaCadastralService;
use App\Services\Entitlements\EntitlementService;
use App\Services\Investigacao\FichaCadastralPublica;
use App\Support\Cnpj;
use App\Support\Documento;
use Illuminate\Support\Facades\DB;

/**
 * Guarda CNPJs fora da carteira como CLIENTE, sem perguntar: a etapa Alvos
 * (`/app/consultas/alvos`) pedia "como guardar" documento a documento, inclusive numa lista colada
 * de centenas. Pedido do Felipe em 2026-10-06: CNPJ novo vira cliente sozinho, com os dados da
 * Receita.
 *
 * - **Só CNPJ.** CPF segue o formulário de sempre: criar pessoa física exige finalidade declarada
 *   (LGPD, `ConsultaController::guardFinalidadePf`), e a Receita não publica ficha de CPF.
 * - **Nome vem da ficha pública** (`FichaCadastralPublica`: minhareceita, grátis, cache de
 *   12 h). Sem ficha não se cria: cliente anônimo era o defeito que fez o nome virar obrigatório
 *   (2026-08-20). Origem fora do ar devolve `indisponivel`, para tentar de novo; CNPJ que a
 *   Receita não conhece devolve `inexistente`.
 * - **Teto do plano** pelo chokepoint `EntitlementService::firstOrCreateClienteComCap`: no limite
 *   o CNPJ volta como `limite`, sem estourar.
 * - **Lote pequeno por chamada** (`MAX_POR_CHAMADA`): quem tem lista grande chama várias vezes, em
 *   série (o front faz isso). Cada chamada faz no máximo esse tanto de idas novas à origem, em
 *   paralelo — o mesmo desenho que o canvas da investigação usa para não sobrecarregar a minhareceita.
 * - Quem já está na carteira (cliente ou participante) volta como está: não duplica nem promove.
 */
class GuardarCnpjsNaCarteira
{
    public const MAX_POR_CHAMADA = 20;

    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly FichaCadastralPublica $fichas,
        private readonly AtualizarFichaCadastralService $ficha,
        private readonly CnpjMascaradoResolver $mascara,
    ) {}

    /**
     * @param  list<string>  $documentos
     * @return list<array{documento: string, status: string, item?: array<string,mixed>, motivo?: string}>
     */
    public function execute(User $user, array $documentos): array
    {
        $resultados = [];
        $novos = [];

        foreach ($documentos as $bruto) {
            $doc = Documento::normalizar((string) $bruto);
            if ($doc === '' || array_key_exists($doc, $resultados)) {
                continue;
            }

            $resultados[$doc] = match (true) {
                strlen($doc) === 11 => $this->recusa($doc, 'pf', 'CPF entra pelo formulário: é preciso declarar a finalidade.'),
                strlen($doc) !== 14, $this->mascara->estaMascarado($doc), ! Cnpj::valido($doc) => $this->recusa($doc, 'invalido', 'CNPJ inválido.'),
                default => null,
            };

            if ($resultados[$doc] === null) {
                $novos[] = $doc;
            }
        }

        if (count($resultados) > self::MAX_POR_CHAMADA) {
            throw new \InvalidArgumentException('No máximo '.self::MAX_POR_CHAMADA.' documentos por chamada.');
        }

        // Quem já está na carteira não vai à Receita. Cliente vence participante (mesma
        // precedência do `resolverAlvosEmLote`).
        if ($novos !== []) {
            $clientes = Cliente::where('user_id', $user->id)->whereIn('documento', $novos)->get()->keyBy('documento');
            $participantes = Participante::where('user_id', $user->id)->whereIn('documento', $novos)->get()->keyBy('documento');

            foreach ($novos as $i => $doc) {
                $existente = $clientes->get($doc) ?? $participantes->get($doc);
                if ($existente !== null) {
                    $resultados[$doc] = ['documento' => $doc, 'status' => 'existente',
                        'item' => $this->item($existente, $clientes->has($doc) ? 'cliente' : 'participante', $doc)];
                    unset($novos[$i]);
                }
            }
        }

        $novos = array_values($novos);

        if ($novos !== []) {
            $limite = count($novos);
            $fichas = $this->fichas->respostasDeMuitas($novos, $limite);

            foreach ($novos as $doc) {
                $resultados[$doc] = $this->guardar($user, $doc, $fichas[$doc] ?? null);
            }
        }

        return array_values($resultados);
    }

    /** @return array{documento: string, status: string, item?: array<string,mixed>, motivo?: string} */
    private function guardar(User $user, string $doc, ?array $resposta): array
    {
        $status = (string) ($resposta['status'] ?? 'indisponivel');

        if ($status === 'nao_encontrado') {
            return $this->recusa($doc, 'inexistente', 'A Receita não encontrou este CNPJ.');
        }

        $dados = $status === 'sucesso' && is_array($resposta['dados'] ?? null) ? $resposta['dados'] : [];
        $nome = mb_substr(trim((string) ($dados['razao_social'] ?? '')), 0, 200);

        if ($nome === '') {
            return $this->recusa($doc, 'indisponivel', 'A Receita não respondeu agora. Tente de novo em instantes.');
        }

        $cliente = DB::transaction(fn () => $this->entitlements->firstOrCreateClienteComCap($user->id, $doc, [
            'tipo_pessoa' => 'PJ',
            'nome' => $nome,
            'razao_social' => $nome,
            'origem_tipo' => 'MANUAL',
            'origem_ref' => ['fonte' => 'consulta_alvo_lote', 'criado_em' => now()->toIso8601String()],
            'ativo' => true,
        ]));

        if ($cliente === null) {
            return $this->recusa($doc, 'limite', 'Seu plano chegou ao limite de clientes.');
        }

        // Mesmo mapeador ficha → cadastro da camada de consultas e do canvas (endereço, situação,
        // CNAE, regime): um segundo mapeador divergiria do primeiro no dia em que a RFB mudasse.
        $this->ficha->aplicar($cliente, $dados);

        return ['documento' => $doc, 'status' => 'criado', 'item' => $this->item($cliente->refresh(), 'cliente', $doc)];
    }

    /** Mesmo shape do item de `ConsultaController::resolverAlvosEmLote`: o front reusa o "add chip". */
    private function item(Cliente|Participante $alvo, string $tipo, string $doc): array
    {
        return [
            'tipo' => $tipo,
            'id' => $alvo->id,
            'documento' => $doc,
            'tipo_pessoa' => 'PJ',
            'nome' => trim((string) ($alvo->razao_social ?? '')) ?: (trim((string) ($alvo->nome ?? '')) ?: null),
            'uf' => trim((string) ($alvo->uf ?? '')) ?: null,
            'municipio' => trim((string) ($alvo->municipio ?? '')) ?: null,
            'is_empresa_propria' => $tipo === 'cliente' && (bool) ($alvo->is_empresa_propria ?? false),
        ];
    }

    /** @return array{documento: string, status: string, motivo: string} */
    private function recusa(string $doc, string $status, string $motivo): array
    {
        return ['documento' => $doc, 'status' => $status, 'motivo' => $motivo];
    }
}
