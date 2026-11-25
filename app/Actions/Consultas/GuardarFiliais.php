<?php

namespace App\Actions\Consultas;

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\AtualizarFichaCadastralService;
use App\Services\Investigacao\FichaCadastralPublica;
use App\Support\Cnpj;
use App\Support\Consultas\FichaAlvoDescoberto;
use App\Support\Documento;
use App\Support\PapelParticipante;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Põe na carteira as filiais marcadas, como PARTICIPANTES ligados à empresa: filial não é cliente novo e não
 * gasta o teto de clientes do plano.
 *
 * Vínculo, nesta ordem: Cliente da mesma raiz → Cliente do participante da mesma raiz → a matriz (ou a primeira
 * marcada) vira Cliente por `GuardarCnpjsNaCarteira` → no teto do plano, a empresa própria.
 * docs/produtos/consulta-cnpj/filiais.md
 */
class GuardarFiliais
{
    public const MAX_POR_CHAMADA = 20;

    public function __construct(
        private readonly GuardarCnpjsNaCarteira $carteira,
        private readonly FichaCadastralPublica $fichas,
        private readonly AtualizarFichaCadastralService $ficha,
    ) {}

    /**
     * @param  list<string>  $documentos  todos da mesma raiz
     * @return list<array{documento: string, status: string, item?: array<string, mixed>, motivo?: string}> na ordem pedida
     */
    public function execute(User $user, array $documentos): array
    {
        $docs = array_values(array_unique(array_map(static fn ($d) => Documento::normalizar((string) $d) ?? '', $documentos)));

        if ($docs === [] || count($docs) > self::MAX_POR_CHAMADA) {
            throw new \InvalidArgumentException('Envie de 1 a '.self::MAX_POR_CHAMADA.' CNPJs por chamada.');
        }
        foreach ($docs as $doc) {
            if (! Cnpj::valido($doc) || substr($doc, 0, 8) !== substr($docs[0], 0, 8)) {
                throw new \InvalidArgumentException('Todos os CNPJs precisam ser válidos e da mesma empresa.');
            }
        }

        $raiz = substr($docs[0], 0, 8);
        $saida = $this->existentes($user, $docs);
        $novos = array_values(array_diff($docs, array_keys($saida)));

        if ($novos !== []) {
            $limite = count($novos);
            $fichas = $this->fichas->respostasDeMuitas($novos, $limite);
            [$clienteId, $nomeEmpresa] = $this->empresa($user, $raiz, $novos, $saida);

            foreach (array_diff($novos, array_keys($saida)) as $doc) {
                $saida[$doc] = $this->guardar($user, $doc, $raiz, $fichas[$doc] ?? null, $clienteId, $nomeEmpresa);
            }
        }

        return array_map(static fn (string $doc) => $saida[$doc], $docs);
    }

    /** @param list<string> $docs @return array<string, array<string, mixed>> */
    private function existentes(User $user, array $docs): array
    {
        $saida = [];
        foreach (Participante::where('user_id', $user->id)->whereIn('documento', $docs)->get() as $p) {
            $saida[$p->documento] = $this->pronto($p, 'participante', 'existente');
        }
        foreach (Cliente::where('user_id', $user->id)->whereIn('documento', $docs)->get() as $c) {
            $saida[$c->documento] = $this->pronto($c, 'cliente', 'existente');
        }

        return $saida;
    }

    /**
     * @param  list<string>  $novos
     * @param  array<string, array<string, mixed>>  $saida
     * @return array{0: ?int, 1: ?string} [cliente do vínculo, razão social da empresa]
     */
    private function empresa(User $user, string $raiz, array $novos, array &$saida): array
    {
        $cliente = Cliente::where('user_id', $user->id)->where('documento', 'like', $raiz.'______')->orderBy('documento')->first();
        if ($cliente !== null) {
            return [$cliente->id, $cliente->razao_social ?: $cliente->nome];
        }

        $parente = Participante::where('user_id', $user->id)->where('documento', 'like', $raiz.'______')->orderBy('documento')->first();
        if ($parente !== null) {
            return [$parente->cliente_id ?? $user->empresaPropria()?->id, $parente->razao_social];
        }

        $matriz = Cnpj::daRaiz($raiz);
        $cabeca = in_array($matriz, $novos, true) ? $matriz : $novos[0];
        $r = $this->carteira->execute($user, [$cabeca])[0];
        if ($r['status'] === 'criado') {
            $saida[$cabeca] = $r;

            return [(int) $r['item']['id'], $r['item']['nome'] ?? null];
        }

        return [$user->empresaPropria()?->id, null];
    }

    /** @return array{documento: string, status: string, item?: array<string, mixed>, motivo?: string} */
    private function guardar(User $user, string $doc, string $raiz, ?array $resposta, ?int $clienteId, ?string $nomeEmpresa): array
    {
        if (($resposta['status'] ?? null) === 'nao_encontrado') {
            return ['documento' => $doc, 'status' => 'inexistente', 'motivo' => 'A Receita não encontrou este CNPJ.'];
        }

        $dados = ($resposta['status'] ?? null) === 'sucesso' && is_array($resposta['dados'] ?? null) ? $resposta['dados'] : [];
        // Razão social é da empresa inteira: sem ficha desta filial, vale a da matriz.
        $nome = mb_substr(trim((string) ($dados['razao_social'] ?? $nomeEmpresa ?? '')), 0, 200);

        if ($nome === '' || $clienteId === null) {
            return ['documento' => $doc, 'status' => 'indisponivel', 'motivo' => 'A Receita não respondeu agora. Tente de novo em instantes.'];
        }

        try {
            $participante = DB::transaction(fn () => FichaAlvoDescoberto::criarParticipante(
                $user, 'PJ', $doc, $nome, $clienteId, '', PapelParticipante::PADRAO,
                extraOrigem: ['filial_da_raiz' => $raiz],
            ));
        } catch (UniqueConstraintViolationException) {
            // Dois cliques: o outro pedido já gravou.
            return $this->existentes($user, [$doc])[$doc]
                ?? ['documento' => $doc, 'status' => 'indisponivel', 'motivo' => 'Tente de novo em instantes.'];
        }

        if ($dados !== []) {
            $this->ficha->aplicar($participante, $dados);
        }

        return $this->pronto($participante->refresh(), 'participante', 'criado');
    }

    /** Mesmo item de `GuardarCnpjsNaCarteira`: a tela reusa o "adicionar à relação". */
    private function pronto(Cliente|Participante $alvo, string $tipo, string $status): array
    {
        return ['documento' => $alvo->documento, 'status' => $status, 'item' => [
            'tipo' => $tipo,
            'id' => $alvo->id,
            'documento' => $alvo->documento,
            'tipo_pessoa' => 'PJ',
            'nome' => trim((string) ($alvo->razao_social ?? '')) ?: (trim((string) ($alvo->nome ?? '')) ?: null),
            'uf' => trim((string) ($alvo->uf ?? '')) ?: null,
            'municipio' => trim((string) ($alvo->municipio ?? '')) ?: null,
            'is_empresa_propria' => $tipo === 'cliente' && (bool) ($alvo->is_empresa_propria ?? false),
        ]];
    }
}
