<?php

namespace App\Services\Investigacao;

use App\Models\User;
use App\Services\Consultas\Fontes\CadastroFonte;
use App\Services\Consultas\Providers\MinhaReceitaProvider;
use App\Services\PricingCatalogService;
use App\Services\Publico\ConsultaCnpjPublicaService;
use App\Support\Cnpj;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;

final class ComplementarCnpjEstudio
{
    public function __construct(
        private MinhaReceitaProvider $provider,
        private CadastroFonte $cadastro,
        private ConsultaCnpjPublicaService $publica,
        private PricingCatalogService $pricing,
    ) {}

    /**
     * Executado após a transação, só para a ficha nova do cadastro individual.
     *
     * A ficha pública que a prévia da gaveta já leu vem do cache e não conta nas grátis do dia. Sem
     * cache, a busca na origem conta 1. Com as grátis esgotadas a ficha nasce sem nome, sem chamar a
     * origem e sem cobrar.
     */
    public function executar(User $ator, int $conta, int $id, string $cnpj): array
    {
        $falha = ['socios' => [], 'aviso' => 'Não foi possível obter a razão social e os sócios. A ficha foi criada sem nome.'];
        $guardada = $this->publica->doCache($cnpj);
        $origem = ($guardada['status'] ?? null) !== 'sucesso';
        if (! $origem) {
            $raw = $guardada['dados'];
        } elseif (! $this->pricing->gratuitaEstudioLiberada($ator, $cnpj)) {
            return ['socios' => [], 'aviso' => PricingCatalogService::mensagemGratisEsgotado($this->pricing->gratuitoCapStatus($ator)['limite'])];
        } else {
            try {
                $resposta = $this->provider->consultar('', ['cnpj' => $cnpj, 'reserva' => false]);
            } catch (ConnectionException) {
                return $falha;
            }
            $raw = $resposta->raw;
            if ($resposta->status !== 'sucesso'
                || (isset($raw['cnpj']) && (! is_string($raw['cnpj']) || Cnpj::normalizar($raw['cnpj']) !== $cnpj))) {
                return $falha;
            }
        }

        $nome = is_string($raw['razao_social'] ?? null) ? trim($raw['razao_social']) : '';
        if ($nome === '') {
            return $falha;
        }
        if ($origem) {
            $this->pricing->contarGratuitaEstudio($ator, $cnpj);
        }

        // Não sobrescrever um nome que chegou pelo acervo durante a requisição.
        DB::table('pessoas')->where(['user_id' => $conta, 'id' => $id, 'documento' => $cnpj])
            ->whereNull('nome')->update(['nome' => $nome]);

        $qsa = array_values(array_filter(is_array($raw['qsa'] ?? null) ? $raw['qsa'] : [], 'is_array'));
        // O cache guarda o quadro já normalizado pela mesma `CadastroFonte`.
        $socios = $origem ? $this->cadastro->normalizar(['qsa' => $qsa])['qsa'] : $qsa;

        return ['socios' => array_map(fn ($socio) => [
            'nome' => $socio['nome'] ?? null,
            'documento_ou_mascara' => $socio['cpf_cnpj'] ?? null,
            'tipo' => $socio['tipo'] ?? null,
            'qualificacao' => $socio['qualificacao'] ?? null,
        ], $socios)];
    }
}
